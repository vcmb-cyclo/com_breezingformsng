<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Date\Date;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Model\RecordModel;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Imports the records of a CSV file into a form. The file has the layout the
 * CSV export writes: the fixed columns of a record, then one column per form
 * element, named after the element.
 */
final class RecordImporter
{
    private ?string $error = null;

    /** @var list<string> */
    private array $ignoredColumns = [];

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly RecordModel $model,
        private readonly User $user,
    ) {
    }

    /**
     * @return int The number of records imported.
     */
    public function import(int $formId, string $file, string $encoding = '0'): int
    {
        $this->error = null;
        $this->ignoredColumns = [];

        if ($formId < 1) {
            $this->error = 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_FORM_MISSING';
            return 0;
        }
        if (!is_file($file) || !is_readable($file)) {
            $this->error = 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_FILE_UNREADABLE';
            return 0;
        }

        $db = $this->db;
        $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['title', 'name']))
                ->from($db->quoteName('#__facileforms_forms'))
                ->where($db->quoteName('id') . ' = ' . $formId)
        );
        $form = $db->loadObject();

        if ($form === null) {
            $this->error = 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_FORM_MISSING';
            return 0;
        }

        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            $this->error = 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_FILE_UNREADABLE';
            return 0;
        }

        if ($encoding !== '0') {
            $content = stream_get_contents($handle);
            fclose($handle);
            if ($content === false) {
                $this->error = 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_FILE_UNREADABLE';
                return 0;
            }

            try {
                $converted = @iconv($encoding, 'UTF-8//TRANSLIT', $content);
            } catch (\ValueError) {
                $converted = false;
            }

            if ($converted === false) {
                $this->error = 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_ENCODING_FAILED';
                return 0;
            }

            $handle = @fopen('php://temp', 'w+b');
            if ($handle === false) {
                $this->error = 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_TEMP_FAILED';
                return 0;
            }
            if (fwrite($handle, $converted) !== strlen($converted) || !rewind($handle)) {
                fclose($handle);
                $this->error = 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_TEMP_FAILED';
                return 0;
            }
        }

        $config = $this->model->getExportConfig();
        $delimiter = stripslashes((string) $config->csvdelimiter);
        $enclosure = stripslashes((string) $config->csvquote);
        $delimiter = strlen($delimiter) === 1 ? $delimiter : ';';
        $enclosure = strlen($enclosure) === 1 ? $enclosure : '"';
        $header = fgetcsv($handle, null, $delimiter, $enclosure, '');

        if (!is_array($header) || count($header) < 2) {
            fclose($handle);
            $this->error = $header === false
                ? 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_EMPTY'
                : 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_HEADER_INVALID';
            return 0;
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $header = array_map(static fn ($value): string => trim((string) $value), $header);
        $normalizedHeader = array_map('strtolower', $header);
        $elements = $this->model->getEditableElements($formId);
        $elementsByName = [];

        foreach ($elements as $element) {
            $elementsByName[(string) $element['name']] = $element;
            $elementsByName[strtolower((string) $element['name'])] = $element;
        }

        $fixedHeaders = [
            'id', 'submitted', 'form', 'name', 'bf_form_name', 'title', 'bf_form_title',
            'ip', 'browser', 'opsys', 'provider', 'viewed', 'exported', 'state', 'archived',
            'user_id', 'username', 'user_full_name', 'paypal_tx_id', 'paypal_payment_date',
            'paypal_testaccount', 'paypal_download_tries', 'double_opt_in', 'opted',
        ];
        foreach ($header as $index => $fieldName) {
            if (
                !in_array($normalizedHeader[$index], $fixedHeaders, true)
                && !isset($elementsByName[$fieldName])
                && !isset($elementsByName[strtolower($fieldName)])
            ) {
                $this->ignoredColumns[] = $fieldName;
            }
        }
        $identity = $this->user;
        $valueAt = static function (array $row, array $keys, string $key, mixed $default = ''): mixed {
            $index = array_search($key, $keys, true);
            return $index === false ? $default : ($row[$index] ?? $default);
        };
        $decodeCell = static fn (mixed $value): string => (int) $config->cellnewline === 0
            ? Cast::string($value)
            : str_replace('\\n', "\n", Cast::string($value));
        $imported = 0;
        $db->transactionStart();

        try {
            while (($row = fgetcsv($handle, null, $delimiter, $enclosure, '')) !== false) {
                if ($row === [null] || !array_filter($row, static fn ($value): bool => trim((string) $value) !== '')) {
                    continue;
                }

                $submitted = trim(Cast::string($valueAt($row, $normalizedHeader, 'submitted', '')));
                $paymentDate = trim(Cast::string($valueAt($row, $normalizedHeader, 'paypal_payment_date', '')));
                $record = (object) [
                    'submitted' => preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $submitted)
                        ? $submitted
                        : (new Date())->toSql(),
                    'form' => $formId,
                    'title' => $decodeCell($valueAt($row, $normalizedHeader, 'bf_form_title', $form->title)),
                    'name' => (string) $form->name,
                    'ip' => Cast::string($valueAt($row, $normalizedHeader, 'ip', '')),
                    'browser' => $decodeCell($valueAt($row, $normalizedHeader, 'browser', '')),
                    'opsys' => Cast::string($valueAt($row, $normalizedHeader, 'opsys', '')),
                    'provider' => Cast::string($valueAt($row, $normalizedHeader, 'provider', '')),
                    'viewed' => (int) (bool) $valueAt($row, $normalizedHeader, 'viewed', 0),
                    'exported' => (int) (bool) $valueAt($row, $normalizedHeader, 'exported', 0),
                    'state' => RecordState::fromImport(
                        $valueAt($row, $normalizedHeader, 'state', null),
                        $valueAt($row, $normalizedHeader, 'archived', null)
                    ),
                    'user_id' => Cast::int($valueAt($row, $normalizedHeader, 'user_id', $identity->id)),
                    'username' => Cast::string($valueAt($row, $normalizedHeader, 'username', $identity->username)),
                    'user_full_name' => Cast::string($valueAt($row, $normalizedHeader, 'user_full_name', $identity->name)),
                    'paypal_tx_id' => Cast::string($valueAt($row, $normalizedHeader, 'paypal_tx_id', '')),
                    'paypal_payment_date' => preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $paymentDate)
                        ? $paymentDate
                        : '1970-01-01 00:00:00',
                    'paypal_testaccount' => (int) (bool) $valueAt($row, $normalizedHeader, 'paypal_testaccount', 0),
                    'paypal_download_tries' => Cast::int($valueAt($row, $normalizedHeader, 'paypal_download_tries', 0)),
                    'opted' => (int) (bool) $valueAt(
                        $row,
                        $normalizedHeader,
                        'double_opt_in',
                        $valueAt($row, $normalizedHeader, 'opted', 0)
                    ),
                ];
                $db->insertObject('#__facileforms_records', $record, 'id');
                $recordId = $record instanceof \stdClass ? (int) $record->id : 0;

                foreach ($header as $index => $fieldName) {
                    if (in_array($normalizedHeader[$index], $fixedHeaders, true)) {
                        continue;
                    }

                    $element = $elementsByName[$fieldName] ?? $elementsByName[strtolower($fieldName)] ?? null;

                    if ($element === null) {
                        continue;
                    }

                    $value = $decodeCell($row[$index] ?? '');
                    if (in_array((string) $element['type'], ['Checkbox', 'Checkbox Group', 'Select List'], true)) {
                        $value = str_replace('|', "\n", $value);
                    }
                    $this->model->saveElementValue($recordId, $element, $value);
                }

                $imported++;
            }

            $db->transactionCommit();
        } catch (\Throwable $exception) {
            $db->transactionRollback();
            throw $exception;
        } finally {
            fclose($handle);
        }

        if ($imported === 0) {
            $this->error = 'COM_BREEZINGFORMSNG_RECORDS_IMPORT_EMPTY';
        }

        return $imported;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    /** @return list<string> */
    public function getIgnoredColumns(): array
    {
        return $this->ignoredColumns;
    }
}
