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

namespace Vcmb\Component\BreezingformsNG\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Versioning\VersionableModelInterface;
use Joomla\CMS\Versioning\VersionableModelTrait;
use Joomla\Database\ParameterType;
use Joomla\Utilities\ArrayHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormContentSummary;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormVersioning;
use Vcmb\Component\BreezingformsNG\Site\Service\Submission\SofortOnlyFormDetector;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * List actions on forms: publish, delete, copy and reorder. The form itself
 * is edited in QuickMode, its options through FormOptionsModel.
 *
 * Its versions use the Joomla 6 version history of models, as articles do:
 * AdminModel::delete() deletes the history of a deleted form, and
 * FormVersioning stores a version after each save.
 */
class FormModel extends AdminModel implements VersionableModelInterface
{
    use VersionableModelTrait {
        saveHistory as private saveModelHistory;
    }

    /** @var string */
    public $typeAlias = FormVersioning::TYPE_ALIAS;

    private const INTEGER_COLUMNS = [
        'autoheight', 'ordering', 'published', 'debug_mode', 'runmode',
        'width', 'widthmode', 'height', 'heightmode', 'pages',
        'emailntf', 'mb_emailntf', 'emaillog', 'mb_emaillog',
        'emailxml', 'mb_emailxml', 'email_type', 'mb_email_type',
        'email_custom_html', 'mb_email_custom_html', 'dblog',
        'script1cond', 'script2cond', 'piece1cond', 'piece2cond',
        'piece3cond', 'piece4cond', 'prevmode', 'double_opt',
        'mailchimp_double_optin', 'mailchimp_send_errors',
        'mailchimp_delete_member', 'salesforce_enabled',
        'dropbox_submission_enabled',
    ];

    private const NULLABLE_INTEGER_COLUMNS = [
        'script1id', 'script2id', 'piece1id', 'piece2id', 'piece3id', 'piece4id',
        'prevwidth',
    ];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null, ?FormFactoryInterface $formFactory = null)
    {
        parent::__construct($config, $factory, $formFactory);

        // As articles, plus template_areas, which QuickMode rebuilds at each save.
        $this->setIgnoreChanges([
            'modified_by', 'modified', 'checked_out', 'checked_out_time', 'version', 'ordering', 'template_areas',
        ]);
    }

    /**
     * As the trait, with the readable content of the form added to the version
     * for the Joomla comparison.
     *
     * @param array<array-key, mixed> $data
     *
     * @return bool
     */
    #[\Override]
    public function saveHistory(array $data, string $context)
    {
        $table = $this->getTable();

        if ($table->load(Cast::int($this->getState($this->getName() . '.id')))) {
            $content = FormContentSummary::fromTemplateCode((string) ($table->template_code ?? ''));

            if ($content !== []) {
                $data[FormContentSummary::FIELD] = $content;
            }
        }

        return $this->saveModelHistory($data, $context);
    }

    /**
     * Marks a restored version as the current one, as loadHistory() does.
     */
    public function markRestoredVersion(int $formId, int $versionId): void
    {
        $this->markVersionAsCurrent($versionId, FormVersioning::TYPE_ALIAS . '.' . $formId);
    }

    /**
     * @param  string                $name
     * @param  string                $prefix
     * @param  array<string, mixed>  $options
     */
    #[\Override]
    public function getTable($name = 'Form', $prefix = 'Site', $options = [])
    {
        return parent::getTable($name, $prefix, $options);
    }

    /**
     * The list actions need no edit form: an empty one fulfils the contract.
     *
     * @param  array<string, mixed>  $data
     * @param  bool                  $loadData
     */
    #[\Override]
    public function getForm($data = [], $loadData = true)
    {
        return $this->getFormFactory()->createForm('com_breezingformsng.form', ['control' => 'jform']);
    }

    /** @param array<int|string, mixed> $pks */
    #[\Override]
    public function publish(&$pks, $value = 1)
    {
        if ((int) $value === 1) {
            $db = $this->getDatabase();
            $detector = new SofortOnlyFormDetector();

            foreach (ArrayHelper::toInteger((array) $pks) as $id) {
                $query = $db->createQuery()
                    ->select($db->quoteName('template_areas'))
                    ->from($db->quoteName('#__facileforms_forms'))
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':id', $id, ParameterType::INTEGER);

                if ($detector->requiresReplacementPayment((string) $db->setQuery($query)->loadResult())) {
                    $this->setError(Text::_('COM_BREEZINGFORMSNG_QM_SOFORT_ONLY_UNPUBLISHED'));

                    return false;
                }
            }
        }

        return parent::publish($pks, $value);
    }

    /** Only forms already in the trash can be permanently deleted. */
    #[\Override]
    protected function canDelete($record)
    {
        return (int) ($record->published ?? 0) === -2 && parent::canDelete($record);
    }

    /**
     * Forms are ordered among the forms of their package.
     */
    /**
     * @param object $table Table or row of the form being reordered.
     */
    #[\Override]
    protected function getReorderConditions($table)
    {
        $db = $this->getDatabase();

        return [$db->quoteName('package') . ' = ' . $db->quote((string) ($table->package ?? ''))];
    }

    /**
     * Move a form relative to the visible filtered list, independently of its package.
     */
    #[\Override]
    public function reorder($pks, $delta = 0)
    {
        $id = (int) (array_values((array) $pks)[0] ?? 0);

        if ($id < 1 || !in_array((int) $delta, [-1, 1], true)) {
            return false;
        }

        $db = $this->getDatabase();
        $db->transactionStart();

        try {
            // Lock all positions before calculating either the visible neighbour or new positions.
            $query = $db->createQuery()
                ->select($db->quoteName(['id', 'ordering']))
                ->from($db->quoteName('#__facileforms_forms'))
                ->order($db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' DESC');
            $rows = $db->setQuery((string) $query . ' FOR UPDATE')->loadObjectList();

            $list = $this->getMVCFactory()->createModel('Forms', 'Administrator', ['ignore_request' => false]);
            if (!$list instanceof FormsModel) {
                throw new \RuntimeException('The forms list model is not available.');
            }
            $list->getState('list.ordering');
            $list->setState('list.ordering', 'ordering');
            $list->setState('list.direction', 'ASC');
            $list->setState('list.start', 0);
            $list->setState('list.limit', 0);
            $visible = array_values(array_map(static fn ($row) => (int) $row->id, $list->getItems() ?: []));
            $index = array_search($id, $visible, true);
            $neighbour = $index === false ? null : ($visible[$index + (int) $delta] ?? null);

            if ($neighbour === null) {
                $db->transactionRollback();
                return false;
            }

            $userId = (int) (Factory::getApplication()->getIdentity()->id ?? 0);
            foreach ([$id, $neighbour] as $selectedId) {
                $table = $this->getTable();
                if (
                    !$table->load($selectedId) || !$this->canEditState($table)
                    || ((int) $table->checked_out > 0 && (int) $table->checked_out !== $userId)
                ) {
                    $db->transactionRollback();
                    return false;
                }
            }

            $positions = [];
            foreach ($rows as $offset => $row) {
                $positions[(int) $row->id] = $offset + 1;
            }
            [$positions[$id], $positions[$neighbour]] = [$positions[$neighbour], $positions[$id]];

            // Normalisation changes the numeric positions of other rows too.
            foreach ($rows as $row) {
                if ((int) $row->ordering === $positions[(int) $row->id]) {
                    continue;
                }
                $table = $this->getTable();
                if (
                    !$table->load((int) $row->id) || !$this->canEditState($table)
                    || ((int) $table->checked_out > 0 && (int) $table->checked_out !== $userId)
                ) {
                    $db->transactionRollback();
                    return false;
                }
            }

            foreach ($rows as $row) {
                $rowId = (int) $row->id;
                $position = $positions[$rowId];
                if ((int) $row->ordering === $position) {
                    continue;
                }
                $update = $db->createQuery()
                    ->update($db->quoteName('#__facileforms_forms'))
                    ->set($db->quoteName('ordering') . ' = :position')
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':position', $position, ParameterType::INTEGER)
                    ->bind(':id', $rowId, ParameterType::INTEGER);
                $db->setQuery($update)->execute();
            }

            $db->transactionCommit();
            $this->cleanCache();
            return true;
        } catch (\Throwable $error) {
            $db->transactionRollback();
            $this->setError($error->getMessage());
            return false;
        }
    }

    /**
     * Deletes the forms with their elements, all of them or none.
     *
     * @param  array<int|string, mixed>  $pks
     */
    #[\Override]
    public function delete(&$pks)
    {
        $ids = array_values(array_unique(ArrayHelper::toInteger((array) $pks)));
        $db = $this->getDatabase();

        $db->transactionStart();

        try {
            if (!parent::delete($ids)) {
                $db->transactionRollback();
                $pks = [];

                return false;
            }

            if ($ids !== []) {
                // Joomla can return true without visiting later IDs when one no longer exists.
                $remaining = (int) $db->setQuery(
                    $db->createQuery()
                        ->select('COUNT(*)')
                        ->from($db->quoteName('#__facileforms_forms'))
                        ->whereIn($db->quoteName('id'), $ids)
                )->loadResult();

                if ($remaining > 0) {
                    $db->transactionRollback();
                    $this->setError(Text::_('JLIB_APPLICATION_ERROR_RECORD'));
                    $pks = [];

                    return false;
                }

                $db->setQuery(
                    $db->createQuery()
                        ->delete($db->quoteName('#__facileforms_elements'))
                        ->whereIn($db->quoteName('form'), $ids)
                )->execute();
            }

            $db->transactionCommit();
        } catch (\Throwable $e) {
            $db->transactionRollback();

            throw $e;
        }

        $pks = $ids;

        return true;
    }

    /**
     * Copies the forms with their elements.
     *
     * @param int[] $ids
     */
    public function copy(array $ids): int
    {
        $db = $this->getDatabase();
        $now = (new Date())->toSql();
        $uid = (string) $this->getCurrentUser()->username;
        $copied = 0;

        foreach ($ids as $id) {
            $query = $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__facileforms_forms'))
                ->where($db->quoteName('id') . ' = :id')
                ->where($db->quoteName('published') . ' >= 0')
                ->bind(':id', $id, ParameterType::INTEGER);
            $source = $db->setQuery($query)->loadObject();

            if ($source === null) {
                continue;
            }

            $data = (array) $source;
            unset($data['id']);
            $data['title'] = 'Copy of ' . $source->title;
            $data['name'] = 'copy_' . $source->name;
            $data['ordering'] = 999999;
            $data['version'] = 0;
            $data['created'] = $now;
            $data['created_by'] = $uid;
            $data['modified'] = $now;
            $data['modified_by'] = $uid;
            $data = $this->normaliseCloneData($data);

            $db->setQuery(
                $db->createQuery()
                    ->insert($db->quoteName('#__facileforms_forms'))
                    ->columns($db->quoteName(array_keys($data)))
                    ->values(implode(',', array_map(
                        static fn($value) => $value === null ? 'NULL' : $db->quote(Cast::string($value)),
                        array_values($data)
                    )))
            )->execute();
            $newId = Cast::int($db->insertid());

            $query = $db->createQuery()
                ->select('*')
                ->from($db->quoteName('#__facileforms_elements'))
                ->where($db->quoteName('form') . ' = :form')
                ->bind(':form', $id, ParameterType::INTEGER);

            foreach ($db->setQuery($query)->loadAssocList() as $element) {
                unset($element['id']);
                $element['form'] = $newId;

                $db->setQuery(
                    $db->createQuery()
                        ->insert($db->quoteName('#__facileforms_elements'))
                        ->columns($db->quoteName(array_map('strval', array_keys($element))))
                        // As for the form above: a NULL stays NULL, which an integer column accepts.
                        ->values(implode(',', array_map(
                            static fn($value) => $value === null ? 'NULL' : $db->quote(Cast::string($value)),
                            array_values($element)
                        )))
                )->execute();
            }

            $table = $this->getTable();
            $table->reorder($this->getReorderConditions($source));
            try {
                (new FormVersioning($db, $this))->record($newId, Text::sprintf('COM_BREEZINGFORMSNG_FORM_VERSION_NOTE_COPY', $source->name));
            } catch (\Throwable $e) {
                // The copy stays: only its first version is missing.
                Log::add($e->getMessage(), Log::WARNING, 'com_breezingformsng');
            }

            $copied++;
        }

        return $copied;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normaliseCloneData(array $data): array
    {
        foreach (self::INTEGER_COLUMNS as $column) {
            if (array_key_exists($column, $data)) {
                $data[$column] = Cast::int($data[$column]);
            }
        }

        foreach (self::NULLABLE_INTEGER_COLUMNS as $column) {
            if (array_key_exists($column, $data)) {
                $data[$column] = $data[$column] === '' || $data[$column] === null
                    ? null
                    : Cast::int($data[$column]);
            }
        }

        return $data;
    }
}
