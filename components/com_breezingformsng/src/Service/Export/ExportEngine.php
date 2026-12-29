<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2008-2020 by Markus Bopp
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Export;

\defined('_JEXEC') or die;

use DateTimeZone;
use Exception;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ValidityGate;
use Vcmb\Component\BreezingformsNG\Site\Table\RecordTable;
use Vcmb\Component\BreezingformsNG\Site\Table\SubrecordTable;
use HTML_facileFormsProcessor;
use Throwable;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Joomla\Event\EventInterface;
use Joomla\CMS\Uri\Uri;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\IntegratorRuntime;
use Vcmb\Component\BreezingformsNG\Site\Service\Notification\TemplateFileResolver;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\File;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\Filesystem\Path;
use Joomla\CMS\Environment\Browser;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Mail\MailerFactoryInterface;
use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
use CB\Component\Contentbuilderng\Administrator\Extension\ContentbuilderngComponent;
use CB\Component\Contentbuilderng\Administrator\Service\ArticleService;
use CB\Component\Contentbuilderng\Administrator\Service\ListSupportService;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use Vcmb\Component\BreezingformsNG\Administrator\Service\PdfDocument;
use Vcmb\Component\BreezingformsNG\Administrator\Service\PdfFontDirectoryScanner;
use Vcmb\Component\BreezingformsNG\Administrator\Service\CsvCellSanitizer;
use Vcmb\Component\BreezingformsNG\Site\Service\Notification\MailSender;
use Vcmb\Component\BreezingformsNG\Site\Service\Runtime\SubmissionTimestampFormatter;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\ContentBuilderInstallation;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\ContentBuilderRecordCleanup;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\IntegrationOutboxWriter;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\SubmissionIntegrationEventFactory;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Database logging, mailing primitives and PDF/CSV/XML exports.
 */
final class ExportEngine
{
    private ?MailSender $mailSenderService = null;
    private ?SubmissionTimestampFormatter $submissionTimestampFormatterService = null;

    /** @return array<int, array<int, mixed>> */
    private function savedRows(): array
    {
        return $this->processor->savedata ?? [];
    }

    public function __construct(
        private readonly HTML_facileFormsProcessor $processor,
        private readonly MailerFactoryInterface $mailerFactory,
        private readonly CacheControllerFactoryInterface $cacheControllerFactory,
        private readonly ?IntegrationOutboxWriter $integrationOutboxWriter = null,
        private readonly ?SubmissionIntegrationEventFactory $integrationEventFactory = null,
    ) {
    }

    /**
     * @param array<string, mixed>|null $cbResult
     * @return mixed
     */
    public function logToDatabase($cbResult = null)
    {
        // CONTENTBUILDER
        global $ff_config;
        if ($this->processor->dying) {
            return;
        }

        $cbResult ??= [];
        $cbFrontend = !empty($cbResult['frontend']);
        $cbSettings = is_array($cbResult['data'] ?? null) ? $cbResult['data'] : [];
        /** @var \CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_breezingformsng|\CB\Component\Contentbuilderng\Administrator\types\contentbuilderng_com_contentbuilderng|null $cbForm */
        $cbForm = $cbResult['form'] ?? null;
        $user = $this->processor->app->getIdentity()
            ?? throw new \RuntimeException('The current user is not loaded.');

        $record = new RecordTable($this->processor->database);
        $record->submitted = $this->processor->submitted;
        $record->form = $this->processor->form;
        $record->title = $this->processor->formrow->title;
        $record->name = $this->processor->formrow->name;
        $record->ip = $this->processor->ip;
        $record->browser = $this->processor->browser;
        $record->opsys = $this->processor->opsys;
        $record->provider = $this->processor->provider;
        $record->viewed = 0;
        $record->exported = 0;
        $record->state = 1;
        if ($user->get('id', 0) > 0) {
            $record->user_id = $user->get('id', 0);
            $record->username = $user->get('username', '');
            $record->user_full_name = $user->get('name', '');
        } else {
            $record->user_id = $user->get('id', 0);
            $record->username = '-';
            $record->user_full_name = '-';
        }
        // CONTENTBUILDER WILL TAKE OVER SAVING/UPDATE IF EXISTS
        $cbFileFields = array();
        if (!is_object($cbForm)) {
            $replacedUserId = $this->processor->editable && $this->processor->editable_override
                ? Cast::int($user->get('id', 0))
                : null;

            if (!$this->storeRecordWithValues($record, $replacedUserId)) {
                return;
            }

            $record_return = $record->id;
        } else {
            $this->processor->record_id = $record->id;
        }

        $names = array();
        if (count($this->processor->savedata ?? [])) {
            $cbData = array();

            // CONTENTBUILDER file deletion/upgrade
            if (is_object($cbForm)) {
                $db = $this->processor->database;
                $cbFormIdInput = $this->processor->app->getInput()->getInt('cb_form_id', 0);
                $cbFormQuery = $db->createQuery()
                    ->select('SQL_CALC_FOUND_ROWS *')
                    ->from($db->quoteName('#__contentbuilderng_forms'))
                    ->where($db->quoteName('id') . ' = :cbFormIdInput')
                    ->where($db->quoteName('published') . ' = 1')
                    ->bind(':cbFormIdInput', $cbFormIdInput, ParameterType::INTEGER);
                $db->setQuery($cbFormQuery);
                $_settings = $db->loadObject() ?? new \stdClass();

                $_record = $cbForm->getRecord(
                    $this->processor->app->getInput()->getInt('record_id', 0),
                    $_settings->published_only,
                    $cbFrontend
                        ? ($_settings->own_only_fe ? Cast::int($user->get('id', 0)) : -1)
                        : ($_settings->own_only ? Cast::int($user->get('id', 0)) : -1),
                    true
                );
                foreach (is_array($_record) ? $_record : [] as $_rec) {
                    /** @var \stdClass $_rec */
                    $_files_deleted = array();
                    $recElementId = Cast::string($_rec->recElementId);
                    if ($_rec->recType == 'File Upload') {
                        $_array = (array) $this->processor->app->getInput()->get(
                            'cb_delete_' . $recElementId,
                            [],
                            'array'
                        );
                        foreach ($_array as $_key => $_arr) {
                            if ($_arr == 1) {
                                $_values = explode("\n", Cast::string($_rec->recValue));
                                if (isset($_values[$_key])) {
                                    if (str_starts_with(strtolower($_values[$_key]), '{cbsite}')) {
                                        $_values[$_key] = str_replace(
                                            array('{cbsite}', '{CBSite}'),
                                            array(JPATH_SITE, JPATH_SITE),
                                            $_values[$_key]
                                        );
                                    }
                                    if (file_exists($_values[$_key])) {
                                        File::delete($_values[$_key]);
                                    }
                                    if (!isset($_files_deleted[$recElementId])) {
                                        $_files_deleted[$recElementId] = array();
                                    }
                                    $_files_deleted[$recElementId][] = $_key;
                                }
                            }
                        }

                        if (
                            isset($_files_deleted[$recElementId])
                            && is_array($_files_deleted[$recElementId])
                            && count($_files_deleted[$recElementId])
                        ) {
                            foreach ($this->savedRows() as $_i => $data) {
                                if ($data[_FF_DATA_ID] == $recElementId) {
                                    $_is_values = explode("\n", Cast::string($_rec->recValue));
                                    $_j = 0;
                                    foreach ($_is_values as $_is_value) {
                                        if (!in_array($_j, $_files_deleted[$recElementId])) {
                                            $data[_FF_DATA_VALUE] = Cast::string($data[_FF_DATA_VALUE])
                                                . $_is_value . "\n";
                                        }
                                        $_j++;
                                    }
                                    $this->processor->savedata[$_i][_FF_DATA_VALUE] = rtrim(Cast::string($data[_FF_DATA_VALUE]));
                                    break;
                                }
                            }
                        } else {
                            $next = count($this->processor->savedata ?? []);
                            $this->processor->savedata[$next] = array();
                            $this->processor->savedata[$next][_FF_DATA_ID] = $_rec->recElementId;
                            $this->processor->savedata[$next][_FF_DATA_NAME] = $_rec->recName;
                            $this->processor->savedata[$next][_FF_DATA_TITLE] = strip_tags(
                                Cast::string($_rec->recTitle)
                            );
                            $this->processor->savedata[$next][_FF_DATA_TYPE] = $_rec->recType;
                            $this->processor->savedata[$next][_FF_DATA_VALUE] = '';
                            $_is_values = explode("\n", Cast::string($_rec->recValue));
                            foreach ($_is_values as $_is_value) {
                                $this->processor->savedata[$next][_FF_DATA_VALUE] .= $_is_value . "\n";
                            }
                            $this->processor->savedata[$next][_FF_DATA_VALUE] = rtrim(
                                $this->processor->savedata[$next][_FF_DATA_VALUE]
                            );
                        }
                    }
                }
            }
            // CONTENTBUILDER WILL TAKE OVER SAVING/UPDATE IF EXISTS
            foreach (is_object($cbForm) ? ($this->processor->savedata ?? []) : [] as $data) {
                $cbNonEditableFields = ListSupportService::createFromRuntimeContext()
                    ->getListNonEditableElements(Cast::int($cbSettings['id'] ?? 0));

                if (!in_array($data[_FF_DATA_ID], $cbNonEditableFields)) {
                    $fieldId = Cast::string($data[_FF_DATA_ID]);
                    switch ($data[_FF_DATA_TYPE]) {
                        case 'Checkbox':
                        case 'Checkbox Group':
                        case 'Radio Button':
                        case 'Radio Group':
                        case 'Select List':
                            $choices = $cbData[$fieldId] ?? [];
                            $choices = is_array($choices) ? $choices : [];
                            $choices[] = $data[_FF_DATA_VALUE];
                            $cbData[$fieldId] = $choices;
                            break;
                        case 'File Upload':
                            if (!isset($cbData[$fieldId])) {
                                $cbData[$fieldId] = '';
                                $cbFileFields[] = $data[_FF_DATA_ID];
                            }
                            $cbData[$fieldId] = Cast::string($cbData[$fieldId])
                                . Cast::string($data[_FF_DATA_VALUE]) . "\n";
                            break;
                        default:
                            $cbData[$fieldId] = $data[_FF_DATA_VALUE];
                    }
                }
            } // foreach
            // CONTENTBUILDER BEGIN
            if (is_object($cbForm)) {
                PluginHelper::importPlugin('contentbuilderng_submit');

                $is15 = false;

                $values = array();
                $allElements = $cbForm->getAllElements();
                /** @var array<int|string, mixed> $names */
                $names = is_array($allElements) ? $allElements : [];

                foreach ($names as $id => $name) {
                    if (isset($cbData[$id])) {
                        if (in_array($id, $cbFileFields) && trim(Cast::string($cbData[$id])) == '') {
                            $values[$id] = '';
                        } elseif (in_array($id, $cbFileFields) && trim(Cast::string($cbData[$id])) != '') {
                            $values[$id] = trim(Cast::string($cbData[$id]));
                        } else {
                            $values[$id] = $cbData[$id];
                        }
                    }
                }

                $dispatcher = $this->processor->app->getDispatcher();
                $dispatcher->dispatch('onBeforeSubmit', new Event('onBeforeSubmit', array(
                    $this->processor->app->getInput()->getInt('cb_record_id', 0),
                    $cbForm,
                    $values
                )));

                $record_return = $cbForm->saveRecord(
                    $this->processor->app->getInput()->getInt('cb_record_id', 0),
                    $values
                );
                $recordId = is_int($record_return) ? $record_return : Cast::string($record_return);

                $db = $this->processor->database;
                $cbFormIdInput = $this->processor->app->getInput()->getInt('cb_form_id', 0);
                $cbFormQuery = $db->createQuery()
                    ->select('SQL_CALC_FOUND_ROWS *')
                    ->from($db->quoteName('#__contentbuilderng_forms'))
                    ->where($db->quoteName('id') . ' = :cbFormIdInput')
                    ->where($db->quoteName('published') . ' = 1')
                    ->bind(':cbFormIdInput', $cbFormIdInput, ParameterType::INTEGER);
                $db->setQuery($cbFormQuery);
                /** @var \stdClass|null $cbData */
                $cbData = $db->loadObject();

                if ($record_return) {
                    $this->processor->record_id = $recordId;

                    $sef = '';
                    $ignore_lang_code = '*';
                    if (!empty($cbSettings['default_lang_code_ignore'])) {
                        $langSef = trim($this->processor->app->getInput()->getCmd('lang', ''));
                        $langQuery = $db->createQuery()
                            ->select($db->quoteName('lang_code'))
                            ->from($db->quoteName('#__languages'))
                            ->where($db->quoteName('published') . ' = 1')
                            ->where($db->quoteName('sef') . ' = :langSef')
                            ->bind(':langSef', $langSef, ParameterType::STRING);
                        $db->setQuery($langQuery);
                        $ignore_lang_code = $db->loadResult();
                        if (!$ignore_lang_code) {
                            $ignore_lang_code = '*';
                        }

                        $sef = trim($this->processor->app->getInput()->getCmd('lang', ''));
                        if ($ignore_lang_code == '*') {
                            $sef = '';
                        }
                        if ($ignore_lang_code == '*') {
                            $sef = '';
                        }
                    } else {
                        $defaultLangCode = Cast::string($cbSettings['default_lang_code'] ?? '');
                        $sefQuery = $db->createQuery()
                            ->select($db->quoteName('sef'))
                            ->from($db->quoteName('#__languages'))
                            ->where($db->quoteName('published') . ' = 1')
                            ->where($db->quoteName('lang_code') . ' = :defaultLangCode')
                            ->bind(':defaultLangCode', $defaultLangCode, ParameterType::STRING);
                        $db->setQuery($sefQuery);
                        $sef = $db->loadResult();
                    }

                    $language = !empty($cbSettings['default_lang_code_ignore'])
                        ? $ignore_lang_code
                        : ($cbSettings['default_lang_code'] ?? null);
                    $res = $db->loadResult();
                    $last_update = new \Joomla\CMS\Date\Date();
                    $last_update = $last_update->toSql();
                    if (!$res) {
                        $is_future = 0;
                        $created_up = (new \Joomla\CMS\Date\Date())->toSql();
                        if (intval($cbData?->default_publish_up_days) != 0) {
                            $is_future = 1;
                            $date = new \Joomla\CMS\Date\Date(
                                (string) strtotime('now +' . intval($cbData?->default_publish_up_days) . ' days')
                            );
                            $created_up = $date->toSql();
                        }
                        $created_down = '0000-00-00 00:00:00';
                        if (intval($cbData?->default_publish_down_days) != 0) {
                            $date = new \Joomla\CMS\Date\Date(
                                (string) strtotime(
                                    $created_up . ' +' . intval($cbData?->default_publish_down_days) . ' days'
                                )
                            );
                            $created_down = $date->toSql();
                        }

                        $langSessionId = $this->processor->app->getSession()->getId();
                        $langType = 'com_breezingformsng';
                        $langPublished = $cbData?->auto_publish && !$is_future ? 1 : 0;
                        $langReferenceId = $cbForm->getReferenceId();
                        $langSefTrimmed = trim((string) $sef);
                        $insertRecordQuery = $db->createQuery()
                            ->insert($db->quoteName('#__contentbuilderng_records'))
                            ->columns($db->quoteName([
                                'session_id', 'type', 'last_update', 'is_future', 'lang_code', 'sef',
                                'published', 'record_id', 'reference_id', 'publish_up', 'publish_down',
                            ]))
                            ->values(
                                ':langSessionId, :langType, :lastUpdate2, :isFuture, :language, :langSefTrimmed,'
                                . ' :langPublished, :recordReturn, :langReferenceId, :createdUp, :createdDown'
                            )
                            ->bind(':langSessionId', $langSessionId, ParameterType::STRING)
                            ->bind(':langType', $langType, ParameterType::STRING)
                            ->bind(':lastUpdate2', $last_update, ParameterType::STRING)
                            ->bind(':isFuture', $is_future, ParameterType::INTEGER)
                            ->bind(':language', $language, ParameterType::STRING)
                            ->bind(':langSefTrimmed', $langSefTrimmed, ParameterType::STRING)
                            ->bind(':langPublished', $langPublished, ParameterType::INTEGER)
                            ->bind(':recordReturn', $record_return, ParameterType::STRING)
                            ->bind(':langReferenceId', $langReferenceId, ParameterType::STRING)
                            ->bind(':createdUp', $created_up, ParameterType::STRING)
                            ->bind(':createdDown', $created_down, ParameterType::STRING);
                        $db->setQuery($insertRecordQuery);
                        $db->execute();
                    } else {
                        $langType = 'com_breezingformsng';
                        $langReferenceId = $cbForm->getReferenceId();
                        $langSefTrimmed = trim((string) $sef);
                        $updateRecordQuery = $db->createQuery()
                            ->update($db->quoteName('#__contentbuilderng_records'))
                            ->set($db->quoteName('last_update') . ' = :lastUpdate2')
                            ->set($db->quoteName('lang_code') . ' = :language')
                            ->set($db->quoteName('sef') . ' = :langSefTrimmed')
                            ->set($db->quoteName('edited') . ' = ' . $db->quoteName('edited') . ' + 1')
                            ->where($db->quoteName('type') . ' = :langType')
                            ->where($db->quoteName('reference_id') . ' = :langReferenceId')
                            ->where($db->quoteName('record_id') . ' = :recordReturn')
                            ->bind(':lastUpdate2', $last_update, ParameterType::STRING)
                            ->bind(':language', $language, ParameterType::STRING)
                            ->bind(':langSefTrimmed', $langSefTrimmed, ParameterType::STRING)
                            ->bind(':langType', $langType, ParameterType::STRING)
                            ->bind(':langReferenceId', $langReferenceId, ParameterType::STRING)
                            ->bind(':recordReturn', $record_return, ParameterType::STRING);
                        $db->setQuery($updateRecordQuery);
                        $db->execute();
                    }
                }

                $article_id = 0;

                // creating the article
                if (is_object($cbData) && $cbData->create_articles) {
                    $this->processor->app->getInput()->set('cb_category_id', null);
                    $this->processor->app->getInput()->set('cb_controller', null);

                    if (
                        $this->processor->app->isClient('site')
                        && $this->processor->app->getInput()->getInt('Itemid', 0)
                    ) {
                        $menu = $this->processor->app->getMenu();
                        $item = $menu->getActive();
                        if (is_object($item)) {
                            $this->processor->app->getInput()->set(
                                'cb_category_id',
                                $item->getParams()->get('cb_category_id', null)
                            );
                            $this->processor->app->getInput()->set(
                                'cb_controller',
                                $item->getParams()->get('cb_controller', null)
                            );
                        }
                    }

                    $cbData->page_title = $cbData->use_view_name_as_title ? $cbData->name : $cbForm->getPageTitle();
                    $cbData->labels = $cbForm->getElementLabels();
                    $ids = array();
                    foreach (is_array($cbData->labels) ? $cbData->labels : [] as $reference_id => $label) {
                        $ids[] = $reference_id;
                    }
                    $cbData->labels = array();
                    if (count($ids)) {
                        $cbFormIdForLabels = $this->processor->app->getInput()->getInt('cb_form_id', 0);
                        $labelsQuery = $db->createQuery()
                            ->select('DISTINCT ' . $db->quoteName('label') . ', ' . $db->quoteName('reference_id'))
                            ->from($db->quoteName('#__contentbuilderng_elements'))
                            ->where($db->quoteName('form_id') . ' = :cbFormIdForLabels')
                            ->whereIn($db->quoteName('reference_id'), $ids, ParameterType::STRING)
                            ->where($db->quoteName('published') . ' = 1')
                            ->order($db->quoteName('ordering'))
                            ->bind(':cbFormIdForLabels', $cbFormIdForLabels, ParameterType::INTEGER);
                        $db->setQuery($labelsQuery);
                        $rows = $db->loadAssocList();
                        $ids = array();
                        foreach ($rows as $row) {
                            $ids[] = $row['reference_id'];
                        }
                    }
                    $cbData->items = $cbForm->getRecord(
                        $recordId,
                        $cbData->published_only,
                        $cbFrontend
                            ? ($cbData->own_only_fe ? Cast::int($user->get('id', 0)) : -1)
                            : ($cbData->own_only ? Cast::int($user->get('id', 0)) : -1),
                        true
                    );
                    if (!is_countable($cbData->items) || !count($cbData->items)) {
                        throw new Exception(Text::_('COM_CONTENTBUILDERNG_RECORD_NOT_FOUND'), 404);
                    }
                    $config = array();
                    foreach ($this->savedRows() as $data) {
                        if ($data[_FF_DATA_NAME] == 'cb_article_category_id') {
                            $config['bf_catid'] = intval(Cast::int($data[_FF_DATA_VALUE]));
                            break;
                        }
                    }
                    $full = false;
                    $contentBuilder = $this->processor->app->bootComponent('com_contentbuilderng');
                    if (!$contentBuilder instanceof ContentbuilderngComponent) {
                        throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }
                    $articleService = $contentBuilder->getContainer()->get(ArticleService::class);
                    if (!$articleService instanceof ArticleService) {
                        throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
                    }
                    $article_id = $articleService
                        ->createArticle(
                            $this->processor->app->getInput()->getInt('cb_form_id', 0),
                            Cast::int($recordId),
                            is_array($cbData->items) ? $cbData->items : [],
                            $ids,
                            $cbData->title_field,
                            $cbForm->getRecordMetadata($recordId),
                            $config,
                            $full,
                            true,
                            $this->processor->app->getInput()->get('cb_category_id', null, 'string')
                        );

                    $cacheFactory = $this->cacheControllerFactory;
                    $cache = $cacheFactory->createCacheController('callback', ['defaultgroup' => 'com_content']);
                    $cache->clean();
                    $cache = $cacheFactory->createCacheController(
                        'callback',
                        ['defaultgroup' => 'com_contentbuilderng']
                    );
                    $cache->clean();
                }

                $dispatcher = $this->processor->app->getDispatcher();
                $dispatcher->dispatch('onAfterSubmit', new Event(
                    'onAfterSubmit',
                    array(
                        $record_return,
                        $article_id,
                        $cbForm,
                        $values
                    )
                ));
            }
            // CONTENTBUILDER END
        }

        $integrate = new IntegratorRuntime((int) $this->processor->form, $this->processor->database);
        if (count($this->processor->savedata ?? [])) {
            foreach ($this->processor->savedata ?? [] as $data) {
                $integrate->field($data);
            }
        }
        $integrate->commit();

        if (isset($record_return)) {
            return $record_return;
        }
    }

    /*
     * https://stackoverflow.com/questions/4356289/php-random-string-generator/31107425#31107425
     */

    public function randomString(
        int $length,
        string $keyspace = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'
    ): string {
        $pieces = [];
        $max = mb_strlen($keyspace, '8bit') - 1;
        for ($i = 0; $i < $length; ++$i) {
            $pieces[] = $keyspace[random_int(0, $max)];
        }
        return implode('', $pieces);
    }

    // logToDatabase

    /**
     * Saves the record, its ContentBuilder NG link and its values in one
     * transaction: one commit instead of one per value, no partial record, and
     * the replaced records are kept when the new one cannot be saved.
     *
     * @param int|null $replacedUserId User whose records of this form are replaced.
     */
    private function storeRecordWithValues(RecordTable $record, ?int $replacedUserId = null): bool
    {
        $db = $this->processor->database;
        // Built before the transaction: a table reads its columns when created.
        $subrecord = new SubrecordTable($db);

        $cleanup = $replacedUserId === null ? null : new ContentBuilderRecordCleanup(
            $db,
            $this->processor->app,
            $this->cacheControllerFactory
        );
        $articleIds = [];
        $gate = new ValidityGate();
        $limit = $this->processor->runmode === _FF_RUNMODE_PREVIEW ? 0 : $gate->limit($this->processor);

        $stored = (new DatabaseTransaction($db))->run(function () use (
            $db,
            $record,
            $subrecord,
            $cleanup,
            $replacedUserId,
            $gate,
            $limit,
            &$articleIds
        ): bool {
            if ($cleanup !== null) {
                $articleIds = $this->deleteReplacedRecords($cleanup, (int) $replacedUserId);
            }

            // Counted once the replaced records are gone: replacing one takes no new place.
            if ($limit > 0 && $gate->records($db, (int) $this->processor->form) >= $limit) {
                /** @psalm-suppress UndefinedConstant Defined by processor_facade.php at runtime. */
                $this->processor->status = _FF_STATUS_VALIDITY_CLOSED;
                $this->processor->message = $gate->fullMessage($this->processor);

                return false;
            }

            if (!$record->store()) {
                $this->processor->status = _FF_STATUS_SAVERECORD_FAILED;
                $this->processor->message = Text::_('COM_BREEZINGFORMSNG_PROCESS_SAVERECFAILED');

                return false;
            }

            if ($record->id && ContentBuilderInstallation::isInstalled()) {
                $this->linkContentBuilderRecord($db, $record->id);
            }

            $subrecord->record = $record->id;

            // The files of one upload element are stored as a single value.
            $uploads = [];
            foreach ($this->processor->savedata ?? [] as $data) {
                if ($data[_FF_DATA_TYPE] == 'File Upload') {
                    $uploadId = Cast::string($data[_FF_DATA_ID]);
                    $uploads[$uploadId] = ($uploads[$uploadId] ?? '') . Cast::string($data[_FF_DATA_VALUE]) . "\n";
                }
            }

            $storedUploads = [];
            foreach ($this->processor->savedata ?? [] as $data) {
                $elementId = Cast::string($data[_FF_DATA_ID]);
                if (isset($storedUploads[$elementId])) {
                    continue;
                }

                $subrecord->id = null;
                $subrecord->element = $elementId;
                $subrecord->name = Cast::string($data[_FF_DATA_NAME]);
                $subrecord->title = strip_tags(Cast::string($data[_FF_DATA_TITLE]));
                $subrecord->type = Cast::string($data[_FF_DATA_TYPE]);
                $subrecord->value = isset($uploads[$elementId])
                    ? trim($uploads[$elementId])
                    : Cast::string($data[_FF_DATA_VALUE]);

                if (!$subrecord->store()) {
                    $this->processor->status = _FF_STATUS_SAVESUBRECORD_FAILED;
                    $this->processor->message = Text::_('COM_BREEZINGFORMSNG_PROCESS_SAVESUBFAILED');

                    return false;
                }

                if ($data[_FF_DATA_TYPE] == 'File Upload') {
                    $storedUploads[$elementId] = true;
                }
            }

            $this->processor->record_id = $record->id;

            $outboxWriter = $this->integrationOutboxWriter();
            if ($outboxWriter->hasEnabledAction((int) $this->processor->form, 'form.submitted')) {
                $outboxWriter->enqueue($this->integrationEventFactory()->create(
                    (int) $this->processor->form,
                    (string) $this->processor->formrow->name,
                    (int) $record->id,
                    (string) $this->processor->submitted,
                    array_values((array) $this->processor->savedata),
                    Cast::string($this->processor->app->get('offset', 'UTC')),
                ));
            }

            return true;
        });

        if ($stored && $cleanup !== null) {
            try {
                $cleanup->deleteArticles($articleIds);
            } catch (Throwable $exception) {
                // The new record is saved: the submission goes on.
                Log::add(
                    'Articles of replaced records were not deleted (' . implode(', ', $articleIds) . '): '
                    . $exception->getMessage(),
                    Log::WARNING,
                    'com_breezingformsng'
                );
            }
        }

        return $stored;
    }

    private function integrationOutboxWriter(): IntegrationOutboxWriter
    {
        return $this->integrationOutboxWriter ?? new IntegrationOutboxWriter($this->processor->database);
    }

    private function integrationEventFactory(): SubmissionIntegrationEventFactory
    {
        return $this->integrationEventFactory ?? new SubmissionIntegrationEventFactory();
    }

    /**
     * Deletes the records an editable form replaces, within the transaction
     * that saves the new one.
     *
     * @return list<int> The articles to delete after the commit.
     */
    private function deleteReplacedRecords(ContentBuilderRecordCleanup $cleanup, int $userId): array
    {
        $editableFormValue = $this->processor->form;
        $recordsQuery = $this->processor->database->createQuery()
            ->select('id')
            ->from($this->processor->database->quoteName('#__facileforms_records'))
            ->where($this->processor->database->quoteName('form') . ' = :editableFormValue')
            ->where($this->processor->database->quoteName('user_id') . ' = :editableUserId')
            ->where($this->processor->database->quoteName('user_id') . ' <> 0')
            ->bind(':editableFormValue', $editableFormValue, ParameterType::STRING)
            ->bind(':editableUserId', $userId, ParameterType::INTEGER);
        $this->processor->database->setQuery($recordsQuery);
        $records = [];
        $rawRecords = $this->processor->database->loadObjectList();
        if (is_array($rawRecords)) {
            foreach ($rawRecords as $record) {
                if (!is_object($record)) {
                    continue;
                }

                $recordData = get_object_vars($record);
                $recordId = $recordData['id'] ?? null;
                if (is_int($recordId)) {
                    $records[] = ['id' => $recordId];
                    continue;
                }

                if (is_string($recordId) && is_numeric($recordId)) {
                    $records[] = ['id' => (int) $recordId];
                }
            }
        }

        $articleIds = $cleanup->removeData(Cast::int($editableFormValue), array_column($records, 'id'));

        foreach ($records as $record) {
            $recordIdToDelete = $record['id'];
            $delSubrecordsQuery = $this->processor->database->createQuery()
                ->delete($this->processor->database->quoteName('#__facileforms_subrecords'))
                ->where($this->processor->database->quoteName('record') . ' = :recordIdToDelete')
                ->bind(':recordIdToDelete', $recordIdToDelete, ParameterType::INTEGER);
            $this->processor->database->setQuery($delSubrecordsQuery);
            $this->processor->database->execute();
            $delRecordQuery = $this->processor->database->createQuery()
                ->delete($this->processor->database->quoteName('#__facileforms_records'))
                ->where($this->processor->database->quoteName('id') . ' = :recordIdToDelete')
                ->bind(':recordIdToDelete', $recordIdToDelete, ParameterType::INTEGER);
            $this->processor->database->setQuery($delRecordQuery);
            $this->processor->database->execute();
        }

        return $articleIds;
    }

    /**
     * @param int|string $recordId
     */
    private function linkContentBuilderRecord(DatabaseInterface $db, $recordId): void
    {
        $last_update = new \Joomla\CMS\Date\Date();
        $last_update = $last_update->toSql();
        $cbFormValue = $this->processor->form;
        $cbRecordReturn = $recordId;
        $existsQuery = $db->createQuery()
            ->select('id')
            ->from($db->quoteName('#__contentbuilderng_records'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('com_breezingformsng'))
            ->where($db->quoteName('reference_id') . ' = :cbFormValue')
            ->where($db->quoteName('record_id') . ' = :cbRecordReturn')
            ->bind(':cbFormValue', $cbFormValue, ParameterType::STRING)
            ->bind(':cbRecordReturn', $cbRecordReturn, ParameterType::STRING);
        $db->setQuery($existsQuery);
        $res = $db->loadResult();
        if (!$res) {
            $sessionId = $this->processor->app->getSession()->getId();
            $cbType = 'com_breezingformsng';
            $insertQuery = $db->createQuery()
                ->insert($db->quoteName('#__contentbuilderng_records'))
                ->columns($db->quoteName([
                    'session_id',
                    'type',
                    'last_update',
                    'published',
                    'record_id',
                    'reference_id',
                ]))
                ->values(':sessionId, :cbType, :lastUpdate, 0, :cbRecordReturn, :cbFormValue')
                ->bind(':sessionId', $sessionId, ParameterType::STRING)
                ->bind(':cbType', $cbType, ParameterType::STRING)
                ->bind(':lastUpdate', $last_update, ParameterType::STRING)
                ->bind(':cbRecordReturn', $cbRecordReturn, ParameterType::STRING)
                ->bind(':cbFormValue', $cbFormValue, ParameterType::STRING);
            $db->setQuery($insertQuery);
            $db->execute();
        } else {
            $updateQuery = $db->createQuery()
                ->update($db->quoteName('#__contentbuilderng_records'))
                ->set($db->quoteName('last_update') . ' = :lastUpdate')
                ->set($db->quoteName('edited') . ' = ' . $db->quoteName('edited') . ' + 1')
                ->where($db->quoteName('type') . ' = ' . $db->quote('com_breezingformsng'))
                ->where($db->quoteName('reference_id') . ' = :cbFormValue')
                ->where($db->quoteName('record_id') . ' = :cbRecordReturn')
                ->bind(':lastUpdate', $last_update, ParameterType::STRING)
                ->bind(':cbFormValue', $cbFormValue, ParameterType::STRING)
                ->bind(':cbRecordReturn', $cbRecordReturn, ParameterType::STRING);
            $db->setQuery($updateQuery);
            $db->execute();
        }
    }

    /**
     * @param mixed $from
     * @param mixed $fromname
     * @param mixed $recipient
     * @param mixed $subject
     * @param mixed $body
     * @param mixed $attachment
     * @param mixed $html
     * @param mixed $cc
     * @param mixed $bcc
     * @param mixed $alt_sender
     * @return mixed
     */
    public function sendMail(
        $from,
        $fromname,
        $recipient,
        $subject,
        $body,
        $attachment = null,
        $html = null,
        $cc = null,
        $bcc = null,
        $alt_sender = ''
    ) {
        if ($this->processor->dying) {
            return;
        }

        try {
            $this->mailSender()->send(
                Cast::string($from),
                Cast::string($fromname),
                $this->normalizeMailList($recipient),
                Cast::string($subject),
                Cast::string($body),
                $this->normalizeMailList($attachment),
                isset($html) ? (bool) $html : null,
                $this->normalizeMailList($cc),
                $this->normalizeMailList($bcc),
                Cast::string($alt_sender)
            );
        } catch (Throwable $e) {
            $this->processor->status = _FF_STATUS_SENDMAIL_FAILED;
            $this->processor->message = $e->getMessage();
            $this->processor->app->enqueueMessage($this->processor->message, 'error');
        }
    }

    // sendMail

    private function mailSender(): MailSender
    {
        return $this->mailSenderService ??= new MailSender(
            $this->mailerFactory,
            $this->processor->app->getConfig()
        );
    }

    /**
     * @return list<string>
     */
    private function normalizeMailList(mixed $values): array
    {
        if ($values === null || $values === false) {
            return [];
        }

        return array_map(Cast::string(...), is_array($values) ? array_values($values) : [$values]);
    }

    public function endsWith(string $haystack, string $needle): bool
    {
        return str_ends_with($haystack, $needle);
    }

    /**
     * @param array<mixed> $filter
     * @param bool $mailback
     * @param bool $translate
     * @return string
     */
    public function exppdf($filter = [], $mailback = false, $translate = true)
    {
        global $ff_compath;

        $tz = 'UTC';
        $tz = new DateTimeZone(Cast::string($this->processor->app->get('offset')));

        $pdfTemplateDirectory = JPATH_SITE . '/media/breezingforms/pdftpl';
        $pdfFormName = (string) ($this->processor->formrow->name ?? '');

        $file = TemplateFileResolver::resolve($pdfTemplateDirectory, $pdfFormName, '_pdf_attachment.php');
        if ($file === '') {
            $file = JPATH_ADMINISTRATOR . '/components/com_breezingformsng/pdftpl/pdf_attachment.php';
        }

        if ($mailback) {
            $mb_file = TemplateFileResolver::resolve($pdfTemplateDirectory, $pdfFormName, '_pdf_mailback_attachment.php');
            if ($mb_file !== '') {
                $file = $mb_file;
            } else {
                $mb_file = JPATH_SITE . '/media/breezingforms/pdftpl/pdf_mailback_attachment.php';
                if (file_exists($mb_file)) {
                    $file = $mb_file;
                }
            }
        }

        $processed = array();
        $xmldata = array();

        $_xmldata = $this->processor->xmldata ?? [];
        if ($mailback) {
            $_xmldata = $this->processor->mb_xmldata ?? [];
        }

        foreach ($_xmldata as $data) {
            if (!in_array($data[_FF_DATA_NAME], $filter) && !in_array($data[_FF_DATA_NAME], $processed)) {
                if ($translate) {
                    $title_translated = '';
                    $this->processor->getFieldTranslated('label', $data[_FF_DATA_NAME], $title_translated);
                    $data[_FF_DATA_TITLE] = $title_translated != ''
                        ? $title_translated
                        : strip_tags(Cast::string($data[_FF_DATA_TITLE]));
                }
                $xmldata[] = $data;
                //$processed[] = $data[_FF_DATA_NAME];
            }
        }

        $submitted = $this->processor->submitted;
        $timestamp = $this->submissionTimestampFormatter()->format(
            (string) $this->processor->submitted,
            Cast::string($this->processor->app->get('offset'))
        );
        $this->processor->submitted = $timestamp->submittedAt;
        $date_stamp = $timestamp->fileStamp;
        $date_stamp2 = $this->submissionTimestampFormatter()->format(
            (string) $this->processor->submitted,
            Cast::string($this->processor->app->get('offset'))
        )->fileStamp;

        $this->processor->submitted = $submitted;

        $pdf = new PdfDocument();
        $pdf->setMailback($mailback);
        $pdf->setFormName($this->processor->formrow->name ?? '');

        $pdfForm = $this->processor->form;
        $pdfSubmitted = $timestamp->submittedAt;
        $pdfIp = $this->processor->ip;
        $pdfBrowser = $this->processor->browser;
        $pdfOpsys = $this->processor->opsys;

        ob_start();
        require($file);
        $c = (string) ob_get_contents();
        ob_end_clean();

        $active_found = false;
        $ttf_name = '';

        if (is_dir(JPATH_SITE . '/media/breezingforms/pdftpl/fonts/')) {
            $sourcePath = JPATH_SITE . '/media/breezingforms/pdftpl/fonts/';
            foreach ((new PdfFontDirectoryScanner())->scan($sourcePath) as $file) {
                if ($file != "." && $file != ".." && $this->processor->endsWith(strtolower($file), '.ttf')) {
                    $file_sep = explode('.', $file);
                    if (count($file_sep) > 1) {
                        unset($file_sep[count($file_sep) - 1]);
                        $ttf_name = PdfDocument::importTtfFont($sourcePath . $file);
                    }
                }
                if ($this->processor->endsWith(strtolower($file), '_active')) {
                    $active_found = true;
                }
            }
        }

        if ($active_found && $ttf_name !== '') {
            $pdf->selectFont($ttf_name);
        } else {
            PdfDocument::importTtfFont(JPATH_SITE . '/media/com_breezingformsng/fonts/verdana.ttf');
            $pdf->selectFont('verdana');
        }

        if ($pdf->getFooterTemplate() == '') {
            $pdf->setPrintFooter(false);
        } else {
            $pdf->setPrintFooter(true);
        }

        if ($pdf->getHeaderTemplate() == '') {
            $pdf->setPrintHeader(false);
        } else {
            $pdf->setPrintHeader(true);
        }

        $pdf->addDocumentPage();
        $pdf->renderHtml($c);

        $matches_array = array();
        $regex = '<!--(.+?)=(.+?)-->';
        preg_match_all($regex, str_replace(' ', '', $c), $matches_array);

        if (isset($matches_array[1][0]) && trim($matches_array[1][0]) == 'fm' && isset($matches_array[2][0])) {
            $fm = $matches_array[2][0];

            if (str_starts_with(trim($fm), '{mospath}')) {
                $fm = str_replace('{mospath}', $this->processor->mospath ?? '', $fm);
            }

            foreach ($_xmldata as $data) {
                $value = str_replace(
                    array('.', 'ä', 'ü', 'ö', 'Ä', 'Ü', 'Ö', 'ß'),
                    array('_', 'ae', 'ue', 'oe', 'Ae', 'Ue', 'Oe', 'ss'),
                    Cast::string($data[_FF_DATA_VALUE])
                );

                $fm = str_replace(
                    '{' . strtolower(Cast::string($data[_FF_DATA_NAME])) . ':value}',
                    File::makeSafe(trim($value)),
                    $fm
                );
            }

            $user = $this->processor->app->getIdentity()
                ?? throw new \RuntimeException('The current user is not loaded.');
            // An account name may hold "/" or "..": like the field values, it must not leave the upload folder.
            $fm = str_replace('{filemask:_separator}', '_', $fm);
            $fm = str_replace('{filemask:_username}', File::makeSafe(trim(Cast::string($user->get('username')))), $fm);
            $fm = str_replace('{filemask:_userid}', trim(Cast::string($user->get('id'))), $fm);
            $fm = str_replace('{filemask:_name}', File::makeSafe(trim(Cast::string($user->get('name')))), $fm);
            $fm = str_replace('{filemask:_datetime}', trim($date_stamp), $fm);
            $fm = str_replace('{filemask:_date}', trim($date_stamp2), $fm);
            $fm = str_replace('{filemask:_timestamp}', (string) time(), $fm);
            $fm = str_replace('{filemask:_random}', (string) random_int(0, mt_getrandmax()), $fm);
            if ($fm == '') {
                $fm = '__empty__';
            }

            $uploads = $this->processor->uploads . '/';

            $trimmedFilename = trim($fm);
            if (str_starts_with($trimmedFilename, '/') || (($trimmedFilename[1] ?? '') === ':')) {
                $uploads = '';
            }

            $pdfname = $uploads . $fm . '.pdf';

            if (file_exists($pdfname)) {
                $pdfname = $uploads . $fm . '-' . $date_stamp . '-' . random_int(0, mt_getrandmax()) . '.pdf';
            }
        } else {
            $pdfname = $this->processor->uploads . '/ffexport-pdf-' . $date_stamp
                . '-' . random_int(0, mt_getrandmax()) . '.pdf';
        }

        $pdf->saveToFile($pdfname);
        return $pdfname;
    }

    /**
     * @param array<mixed> $filter
     * @param bool $mailback
     * @return string
     */
    public function expcsv($filter = [], $mailback = false)
    {
        global $ff_config;

        $inverted = isset($ff_config->csvinverted) ? $ff_config->csvinverted : false;

        $csvdelimiter = stripslashes($ff_config->csvdelimiter);
        $csvquote = stripslashes($ff_config->csvquote);
        $cellnewline = $ff_config->cellnewline == 0 ? "\n" : "\\n";

        $fields = array();
        $lines = array();

        $lineNum = count($lines);

        $fields['ZZZ_A_FORM'] = true;
        $fields['ZZZ_B_SUBMITTED'] = true;
        $fields['ZZZ_C_IP'] = true;
        $fields['ZZZ_D_BROWSER'] = true;
        $fields['ZZZ_E_OPSYS'] = true;

        $lines[$lineNum]['ZZZ_A_FORM'][] = $this->processor->form;

        $timestamp = $this->submissionTimestampFormatter()->format(
            (string) $this->processor->submitted,
            Cast::string($this->processor->app->get('offset'))
        );
        $submitted = $timestamp->submittedAt;
        $date_stamp = $timestamp->fileStamp;

        $lines[$lineNum]['ZZZ_B_SUBMITTED'][] = $submitted;
        $lines[$lineNum]['ZZZ_C_IP'][] = $this->processor->ip;
        $lines[$lineNum]['ZZZ_D_BROWSER'][] = $this->processor->browser;
        $lines[$lineNum]['ZZZ_E_OPSYS'][] = $this->processor->opsys;

        $xmldata = $this->processor->xmldata ?? [];
        if ($mailback) {
            $xmldata = $this->processor->mb_xmldata ?? [];
        }

        $processed = array();
        if (count($xmldata)) {
            foreach ($xmldata as $data) {
                if (!in_array($data[_FF_DATA_NAME], $filter) && !in_array($data[_FF_DATA_NAME], $processed)) {
                    $fields[strip_tags(Cast::string($data[_FF_DATA_TITLE]))] = true;
                    $lines[$lineNum][strip_tags(Cast::string($data[_FF_DATA_TITLE]))][] = is_array($data[_FF_DATA_VALUE])
                        ? implode('|', array_map(Cast::string(...), $data[_FF_DATA_VALUE]))
                        : $data[_FF_DATA_VALUE];
                    //$processed[] = $data[_FF_DATA_NAME];
                }
            } // foreach
        }

        $head = '';
        ksort($fields);
        $lineLength = count($lines);
        foreach ($fields as $fieldName => $null) {
            if ($inverted == false) {
                $head .= $csvquote . CsvCellSanitizer::neutralizeFormula((string) $fieldName)
                    . $csvquote . $csvdelimiter;
            }
        }

        if ($inverted == false) {
            $head = substr($head, 0, -1) . nl();
        }

        $out = '';
        for ($i = 0; $i < $lineLength; $i++) {
            ksort($lines[$i]);
            foreach ($lines[$i] as $fieldName => $line) {
                if ($inverted == true) {
                    $out .= $csvquote
                        . str_replace(
                            $csvquote,
                            $csvquote . $csvquote,
                            str_replace(
                                "\n",
                                $cellnewline,
                                str_replace("\r", "", CsvCellSanitizer::neutralizeFormula((string) $fieldName))
                            )
                        )
                        . $csvquote . $csvdelimiter;
                }
                $out .= $csvquote
                    . str_replace(
                        $csvquote,
                        $csvquote . $csvquote,
                        str_replace(
                            "\n",
                            $cellnewline,
                            str_replace(
                                "\r",
                                "",
                                CsvCellSanitizer::neutralizeFormula(implode('|', array_map(Cast::string(...), $line)))
                            )
                        )
                    )
                    . $csvquote . $csvdelimiter;

                if ($inverted == true) {
                    $out .= nl();
                }
            }

            if ($inverted == false) {
                $out = substr($out, 0, -1);
                $out .= nl();
            }
        }
        $csvname = $this->processor->uploads . '/ffexport-' . $date_stamp . '-' . random_int(0, mt_getrandmax()) . '.csv';
        File::makeSafe($csvname);
        if (function_exists('mb_convert_encoding')) {
            $to_encoding = 'UTF-16LE';
            $from_encoding = 'UTF-8';
            $chrchr = chr(255) . chr(254) . mb_convert_encoding($head . $out, $to_encoding, $from_encoding);
            if (!File::write($csvname, $chrchr)) {
                $this->processor->status = _FF_STATUS_ATTACHMENT_FAILED;
            } // if
        } else {
            $head_out = $head . $out;
            if (!File::write($csvname, $head_out)) {
                $this->processor->status = _FF_STATUS_ATTACHMENT_FAILED;
            } // if
        }
        return $csvname;
    }

    /**
     * @param array<mixed> $filter
     * @param bool $mailback
     * @param bool $translate
     * @return string
     */
    public function expxml($filter = [], $mailback = false, $translate = false)
    {
        global $ff_compath, $ff_version, $mosConfig_fileperms;

        $timestamp = $this->submissionTimestampFormatter()->format(
            (string) $this->processor->submitted,
            Cast::string($this->processor->app->get('offset'))
        );
        $submitted = $timestamp->submittedAt;
        $date_stamp = $timestamp->fileStamp;
        $date_file = $submitted;

        if ($this->processor->dying) {
            return '';
        }
        $xmlname = $this->processor->uploads . '/ffexport-' . $date_stamp . '-' . random_int(0, mt_getrandmax()) . '.xml';

        $xml = '<?xml version="1.0" encoding="utf-8" ?>' . nl() .
            '<FacileFormsExport type="records" version="' . $ff_version . '">' . nl() .
            indent(1) . '<exportdate>' . $date_file . '</exportdate>' . nl();
        if ($this->processor->record_id != '') {
            $xml .= indent(1) . '<record id="' . $this->processor->record_id . '">' . nl();
        } else {
            $xml .= indent(1) . '<record>' . nl();
        }

        $title_translated = $this->processor->getFormTitleTranslated();

        $xml .= indent(2) . '<submitted>' . $submitted . '</submitted>' . nl() .
            indent(2) . '<form>' . $this->processor->form . '</form>' . nl() .
            indent(2) . '<title>' . htmlspecialchars(
                $title_translated != '' ? $title_translated : ($this->processor->formrow->title ?? ''),
                ENT_QUOTES,
                'UTF-8'
            ) . '</title>' . nl() .
            indent(2) . '<name>' . $this->processor->formrow->name . '</name>' . nl() .
            indent(2) . '<ip>' . $this->processor->ip . '</ip>' . nl() .
            indent(2) . '<browser>' . htmlspecialchars($this->processor->browser ?? '', ENT_QUOTES, 'UTF-8') .
                '</browser>' . nl() .
            indent(2) . '<opsys>'
                . htmlspecialchars($this->processor->opsys ?? '', ENT_QUOTES, 'UTF-8')
                . '</opsys>' . nl() .
            indent(2) . '<provider>' . $this->processor->provider . '</provider>' . nl() .
            indent(2) . '<viewed>0</viewed>' . nl() .
            indent(2) . '<exported>0</exported>' . nl() .
            indent(2) . '<state>1</state>' . nl();
        $processed = array();

        $xmldata = $this->processor->xmldata ?? [];
        if ($mailback) {
            $xmldata = $this->processor->mb_xmldata ?? [];
        }

        if (count($xmldata)) {
            foreach ($xmldata as $data) {
                if ($translate) {
                    $title_translated = '';
                    $this->processor->getFieldTranslated('label', $data[_FF_DATA_NAME], $title_translated);
                }

                if (!in_array($data[_FF_DATA_NAME], $filter) && !in_array($data[_FF_DATA_NAME], $processed)) {
                    $xml .= indent(2) . '<subrecord>' . nl() .
                    Cast::string(indent(3)) . '<element>' . Cast::string($data[_FF_DATA_ID]) . '</element>' . nl() .
                    Cast::string(indent(3)) . '<name>' . Cast::string($data[_FF_DATA_NAME]) . '</name>' . nl() .
                    Cast::string(indent(3)) . '<title>' . htmlspecialchars(
                        Cast::string($title_translated != '' ? $title_translated : strip_tags(Cast::string($data[_FF_DATA_TITLE]))),
                        ENT_QUOTES,
                        'UTF-8'
                    ) . '</title>' . nl() .
                    Cast::string(indent(3)) . '<type>' . Cast::string($data[_FF_DATA_TYPE]) . '</type>' . nl() .
                    Cast::string(indent(3)) . '<value>' . htmlspecialchars(
                        Cast::string(is_array($data[_FF_DATA_VALUE])
                            ? implode('|', array_map(Cast::string(...), $data[_FF_DATA_VALUE]))
                            : $data[_FF_DATA_VALUE]),
                        ENT_QUOTES,
                        'UTF-8'
                    ) . '</value>' . nl() .
                    Cast::string(indent(2)) . '</subrecord>' . nl();
                    //$processed[] = $data[_FF_DATA_NAME];
                }
            } // foreach
        }
        $xml .= indent(1) . '</record>' . nl() .
            '</FacileFormsExport>' . nl();

        File::makeSafe($xmlname);
        if (!File::write($xmlname, $xml)) {
            $this->processor->status = _FF_STATUS_ATTACHMENT_FAILED;
        } // if

        return $xmlname;
    }

    // expxml

    private function submissionTimestampFormatter(): SubmissionTimestampFormatter
    {
        return $this->submissionTimestampFormatterService ??= new SubmissionTimestampFormatter();
    }
}
