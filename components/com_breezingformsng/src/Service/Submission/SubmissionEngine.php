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

namespace Vcmb\Component\BreezingformsNG\Site\Service\Submission;

\defined('_JEXEC') or die;

use Exception;
use HTML_facileFormsProcessor;
use Joomla\CMS\Filter\InputFilter;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Joomla\CMS\Uri\Uri;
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
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ValidityGate;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ValidityLock;
use Vcmb\Component\BreezingformsNG\Site\Event\AfterSubmitEvent;
use Vcmb\Component\BreezingformsNG\Site\Event\SubmissionArtifactsEvent;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\RecaptchaVerifier;
use Vcmb\Component\BreezingformsNG\Site\Service\Export\ExportEngine;
use Vcmb\Component\BreezingformsNG\Site\Service\Notification\NotificationEngine;
use Vcmb\Component\BreezingformsNG\Site\Service\Runtime\SubmissionTimestampFormatter;
use Vcmb\Component\BreezingformsNG\Site\Service\Scripting\ScriptingEngine;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\CaptchaCodeStore;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\QuickModeThankYouPage;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\TemporaryUploadDirectory;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\UploadedFilesColumns;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\FlashUploadFileMatcher;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\FilemaskFilename;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\UploadError;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\UploadExtensionPolicy;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\UploadDirectoryProtection;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\UploadRuntime;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\HtmlSanitizer;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\RobotCheckStore;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\AntiSpam\AntiSpamPolicy;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\AntiSpam\SessionAntiSpamGuard;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentContext;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentCheckoutProviderInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentProviderRegistry;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentResult;
use Vcmb\Component\BreezingformsNG\Site\Service\Widget\ConsentProof;
use Vcmb\Component\BreezingformsNG\Site\Service\Widget\WidgetValueValidator;
use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
use CB\Component\Contentbuilderng\Administrator\Service\ArticleService;
use CB\Component\Contentbuilderng\Administrator\Service\ListSupportService;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Submit data collection, submission pipeline and HTML sanitizing.
 */
final class SubmissionEngine
{
    private ?SubmissionTimestampFormatter $uploadTimestampFormatterService = null;
    private ?HtmlSanitizer $htmlSanitizerService = null;
    private ?FlashUploadFileMatcher $flashUploadFileMatcherService = null;
    private ?UploadRuntime $uploadRuntimeService = null;
    /** @var list<array{path: string, name: string}> */
    private array $submissionArtifacts = [];

    public function __construct(
        private readonly HTML_facileFormsProcessor $processor,
        private readonly MailerFactoryInterface $mailerFactory,
        private readonly RecaptchaVerifier $recaptchaVerifier,
        private readonly ScriptingEngine $scriptingEngine,
        private readonly ExportEngine $exportEngine,
        private readonly NotificationEngine $notificationEngine,
        private readonly PaymentProviderRegistry $paymentProviderRegistry,
    ) {
    }

    /**
     * @param string $filename
     * @param string $userfile_name
     * @param string $destpath
     * @param mixed $timestamp
     * @param mixed $useUrl
     * @param mixed $useUrlDownloadDirectory
     * @param mixed $resize_target_width
     * @param mixed $resize_target_height
     * @param mixed $resize_type
     * @param mixed $resize_bgcolor
     * @param mixed $field_name
     * @return array{default: string, server: string}|''
     */
    public function saveUpload(
        $filename,
        $userfile_name,
        $destpath,
        $timestamp,
        $useUrl = false,
        $useUrlDownloadDirectory = '',
        $resize_target_width = 0,
        $resize_target_height = 0,
        $resize_type = '',
        $resize_bgcolor = '#ffffff',
        $field_name = ''
    ) {
        global $mosConfig_fileperms;

        if ($this->processor->dying) {
            return '';
        }

        $identity = $this->processor->app->getIdentity()
            ?? throw new \RuntimeException('The current user is not loaded.');
        $filemode = isset($mosConfig_fileperms)
            ? ($mosConfig_fileperms === '' ? null : (int) octdec($mosConfig_fileperms))
            : 0644;
        $result = $this->uploadRuntime()->store(
            (string) $filename,
            (string) $userfile_name,
            (string) $destpath,
            $this->processor->findtags ?? [],
            $this->processor->replacetags ?? [],
            $this->processor->rows ?? [],
            self::stringValue($this->processor->submitted),
            self::stringValue($this->processor->app->get('offset')),
            [
                'username' => $identity->username,
                'id' => $identity->id,
                'name' => $identity->name,
            ],
            (bool) $this->processor->app->getSession()->get('bfFileUploadOverride', true),
            $filemode,
            (bool) $useUrl,
            self::integerValue($resize_target_width),
            self::integerValue($resize_target_height),
            self::stringValue($resize_type),
            $resize_bgcolor === null ? null : self::stringValue($resize_bgcolor)
        );

        if ($result->error !== null) {
            $this->processor->status = _FF_STATUS_UPLOAD_FAILED;
            $this->processor->message = Text::_(match ($result->error) {
                UploadError::DirectoryMissing => 'COM_BREEZINGFORMSNG_PROCESS_DIRNOTEXISTS',
                UploadError::FileExists => 'COM_BREEZINGFORMSNG_PROCESS_FILEEXISTS',
                UploadError::MoveFailed => 'COM_BREEZINGFORMSNG_PROCESS_FILEMOVEFAILED',
                UploadError::ChmodFailed => 'COM_BREEZINGFORMSNG_PROCESS_FILECHMODFAILED',
            });

            return '';
        }

        return ['default' => $result->path, 'server' => $result->serverPath];
    }

    /** @var array<int|string, mixed>|null The template areas, decoded once for the widget checks of a submission. */
    private ?array $widgetAreas = null;

    /**
     * Refuses the submission when a QuickMode widget field (phone, date and time, country) holds a malformed
     * value. The submitted value is never logged or put in the message.
     */
    private function refuseInvalidWidgetValue(string $elementName): bool
    {
        if (trim((string) $this->processor->formrow->template_code_processed) !== 'QuickMode') {
            return false;
        }

        $templateAreas = (string) $this->processor->formrow->template_areas;
        // Most forms hold no widget: they skip the decoding altogether.
        if (!str_contains($templateAreas, '"widget"')) {
            return false;
        }

        $areas = $this->widgetAreas;
        if ($areas === null) {
            $decodedAreas = json_decode($templateAreas, true);

            if (!is_array($decodedAreas)) {
                return false;
            }

            $this->widgetAreas = $decodedAreas;
            $areas = $decodedAreas;
        }

        $rawValues = $this->processor->app->getInput()->post->get('ff_nm_' . $elementName, [], 'array');
        $values = is_array($rawValues) ? $rawValues : [];
        $error = (new WidgetValueValidator())->validateAreas($areas, $elementName, $values);
        if ($error === null) {
            return false;
        }

        /** @psalm-suppress UndefinedConstant Defined by processor_facade.php at runtime. */
        $this->processor->status = _FF_STATUS_FILE_EXTENSION_NOT_ALLOWED;
        $this->processor->message = Text::_($error);

        return true;
    }

    /**
     * @param array<mixed> $tree The QuickMode structure of the form.
     *
     * @return string|null The message to show when a required select, radio or number field has no answer.
     */
    private function unansweredRequiredField(array $tree): ?string
    {
        $input = $this->processor->app->getInput();
        $missing = (new RequiredAnswerValidator())->firstUnanswered(
            $tree,
            static fn (string $name): array => array_values(array_map(
                static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
                is_array($raw = $input->post->get('ff_nm_' . $name, [], 'array')) ? $raw : []
            ))
        );

        if ($missing === null) {
            return null;
        }

        $message = '';
        $this->processor->getFieldTranslated('validationMessage', $missing['name'], $message);
        $message = self::stringValue($message) !== '' ? self::stringValue($message) : $missing['message'];

        return trim($message) !== ''
            ? $message
            : Text::sprintf('COM_BREEZINGFORMSNG_REQUIRED_ANSWER_MISSING', $missing['label']);
    }

    /**
     * The values of a consent box are replaced by the proof of the consent; any other box keeps its own.
     *
     * @param array<int|string, string> $values
     *
     * @return array<int|string, string>
     */
    private function consentValues(string $elementName, string $title, array $values): array
    {
        $options = (new WidgetValueValidator())->elementOptions(
            self::stringValue($this->processor->formrow->template_areas),
            $elementName,
            'consent'
        );

        if ($options === null) {
            return $values;
        }

        $text = '';
        // Sites with several languages keep the text the visitor read.
        $this->processor->getFieldTranslated('consentText', $elementName, $text);
        // Without a text of its own, the box was accepted next to its label.
        $accepted = self::stringValue($text) !== ''
            ? self::stringValue($text)
            : self::stringValue($options['text'] ?? null);
        $accepted = $accepted !== '' ? $accepted : $title;
        $now = new \DateTimeImmutable('now');

        return array_map(
            static fn (string $value): string => ConsentProof::value(
                $value,
                Text::_('COM_BREEZINGFORMSNG_CONSENT_PROOF'),
                $accepted,
                self::stringValue($options['url'] ?? null),
                $now
            ),
            $values
        );
    }

    /**
     * Stops the submission unless every anti-robot element of the form got the answer to a
     * challenge of this session. The stored form says which elements: leaving one out changes nothing.
     */
    private function checkRobotAnswers(): void
    {
        $names = (new WidgetValueValidator())->elementNames(
            (string) ($this->processor->formrow->template_areas ?? ''),
            'robot'
        );

        foreach ($names as $name) {
            $answer = $this->processor->app->getInput()->post->get('ff_nm_' . $name, [], 'array');
            $store = new RobotCheckStore($this->processor->app->getSession());

            if (!$store->accept(self::stringValue(\is_array($answer) ? reset($answer) : ''))) {
                /** @psalm-suppress UndefinedConstant Defined by processor_facade.php at runtime. */
                $this->processor->status = _FF_STATUS_CAPTCHA_FAILED;
                exit;
            }
        }
    }

    public function measureTime(): float
    {
        $time = explode(' ', microtime());

        return ((float) $time[0] + (float) $time[1]) / 1000;
    }

    /**
     * @param array<string, mixed>|null $cbResult
     * @return string|void
     */
    public function collectSubmitdata($cbResult = null)
    {
        if ($this->processor->dying || $this->processor->submitdata) {
            return;
        }

        $identity = $this->processor->app->getIdentity()
            ?? throw new \RuntimeException('The current user is not loaded.');
        $this->processor->submitdata = array();
        $this->processor->savedata = array();
        $this->processor->maildata = array();
        $this->processor->sfdata = array();
        $this->processor->xmldata = array();
        $names = array();
        if (count($this->processor->rows ?? [])) {
            $time_passed = 0;
            $start_time = $this->measureTime();
            $max_exec_time = ini_get('max_execution_time');
            $max_time = !empty($max_exec_time) ? intval($max_exec_time) / 2 : 15;
            foreach ($this->processor->rows ?? [] as $row) {
                if (!in_array($row->name, $names)) {
                    switch ($row->type) {
                        case 'File Upload':
                            if (!$this->processor->mayUpload) {
                                break;
                            }
                            // CONTENTBUILDER
                            if (
                                $cbResult !== null
                                && is_array($cbResult['data'] ?? null)
                            ) {
                                $rowdata1 = Path::clean(str_replace(
                                    $this->processor->findtags ?? [],
                                    $this->processor->replacetags ?? [],
                                    $row->data1
                                ));
                                UploadDirectoryProtection::ensure(
                                    $rowdata1,
                                    self::booleanValue($cbResult['data']['protect_upload_directory'] ?? false)
                                );
                            }

                            $areas = json_decode((string) $this->processor->formrow->template_areas, true);
                            $useUrl = false;
                            $useUrlDownloadDirectory = '';
                            $resize_target_width = 0;
                            $resize_target_height = 0;
                            $resize_type = '';
                            $resize_bgcolor = '#ffffff';
                            if (
                                trim((string) $this->processor->formrow->template_code_processed) == 'QuickMode'
                                && is_array($areas)
                            ) {
                                foreach ($areas as $area) { // don't worry, size is only 1 in QM
                                    if (!is_array($area) || !is_array($area['elements'] ?? null)) {
                                        continue;
                                    }

                                    foreach ($area['elements'] as $element) {
                                        if (
                                            !is_array($element)
                                            || !is_array($element['options'] ?? null)
                                            || !is_string($element['name'] ?? null)
                                            || trim($element['name']) !== trim($row->name)
                                            || ($element['internalType'] ?? null) !== 'bfFile'
                                        ) {
                                            continue;
                                        }

                                        $options = $element['options'];
                                        $useUrl = is_bool($options['useUrl'] ?? null) && $options['useUrl'];
                                        $useUrlDownloadDirectory = is_string($options['useUrlDownloadDirectory'] ?? null)
                                            ? $options['useUrlDownloadDirectory'] : '';
                                        $resize_target_width = $options['resize_target_width'] ?? 0;
                                        $resize_target_height = $options['resize_target_height'] ?? 0;
                                        $resize_type = is_string($options['resize_type'] ?? null)
                                            ? $options['resize_type'] : '';
                                        $resize_bgcolor = is_string($options['resize_bgcolor'] ?? null)
                                            ? $options['resize_bgcolor'] : '#ffffff';
                                        break;
                                    }
                                    break; // just in case
                                }
                            }

                            $rawUploadFiles = $this->processor->app->getInput()->files->get(
                                'ff_nm_' . $row->name,
                                null,
                                'array'
                            );
                            $uploadfiles = UploadedFilesColumns::fromJoomla(
                                is_array($rawUploadFiles) ? $rawUploadFiles : null
                            );

                            // Every file of the field is checked, not only the first one.
                            $refusedFile = (new UploadExtensionPolicy())->firstRefused(
                                array_values(array_map(
                                    static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
                                    is_array($uploadfiles['name'] ?? null) ? $uploadfiles['name'] : []
                                )),
                                (string) $row->data2
                            );
                            if ($refusedFile !== null) {
                                $this->processor->status = _FF_STATUS_FILE_EXTENSION_NOT_ALLOWED;
                                $this->processor->message = Text::sprintf(
                                    'COM_BREEZINGFORMSNG_UPLOAD_EXTENSION_NOT_ALLOWED_DETAIL',
                                    basename(str_replace('\\', '/', $refusedFile)),
                                    trim((string) $row->data2) !== ''
                                        ? implode(', ', explode(',', strtolower(str_replace(' ', '', trim((string) $row->data2)))))
                                        : Text::_('COM_BREEZINGFORMSNG_UPLOAD_EXTENSION_EXECUTABLE_FILES')
                                );
                                return;
                            }

                            $paths = array();
                            $serverPaths = array();
                            // CONTENTBUILDER
                            $is_relative = array();

                            if ($uploadfiles) {
                                $name = $uploadfiles['name'];
                                $tmp_name = $uploadfiles['tmp_name'];
                                $cnt = count($name);
                                for ($i = 0; $i < $cnt; $i++) {
                                    $path = '';
                                    if ($name[$i] != '') {
                                        $rowpath1 = $row->data1;
                                        //if ($cbResult !== null && isset($cbResult['data'])
                                        //    && $cbResult['data'] != null) {
                                        $rowpath1 = $this->processor->cbCreatePathByTokens(
                                            $rowpath1,
                                            $this->processor->rows ?? [],
                                            $row->name
                                        );
                                        //}

                                        $pathInfo = $this->saveUpload(
                                            self::stringValue($tmp_name[$i]),
                                            bf_sanitizeFilename($name[$i]),
                                            $rowpath1,
                                            $row->flag1,
                                            $useUrl,
                                            $useUrlDownloadDirectory,
                                            $resize_target_width,
                                            $resize_target_height,
                                            $resize_type,
                                            $resize_bgcolor,
                                            $row->name
                                        );
                                        if ($pathInfo === '') {
                                            return;
                                        }
                                        $path = $pathInfo['default'];
                                        $serverPath = $pathInfo['server'];
                                        // ContentBuilder decides by itself (protect_upload_directory) above.
                                        if ($cbResult === null || !isset($cbResult['data']) || $cbResult['data'] == null) {
                                            UploadDirectoryProtection::ensureWithinWebRoot(dirname($serverPath), JPATH_SITE);
                                        }
                                        if ($this->processor->status != _FF_STATUS_OK) {
                                            return;
                                        }
                                        $paths[] = $path;

                                        $serverPaths[] = $serverPath;
                                        $this->processor->submitdata[] = array(
                                            $row->id,
                                            $row->name,
                                            strip_tags($row->title),
                                            $row->type,
                                            $path
                                        );
                                        // CONTENTBUILDER
                                        if (strpos(strtolower($row->data1), '{cbsite}') === 0) {
                                            $is_relative[$serverPath] = true;
                                        }
                                    } // if
                                } // for
                            } // if
                            if ($this->processor->app->getInput()->getString('bfFlashUploadTicket', '') != '') {
                                $rawTickets = $this->processor->app->getSession()->get(
                                    'bfFlashUploadTickets',
                                    array()
                                );
                                $tickets = is_array($rawTickets) ? $rawTickets : [];
                                mt_srand();
                                if (
                                    isset($tickets[$this->processor->app->getInput()->getString(
                                        'bfFlashUploadTicket',
                                        (string) mt_rand(0, mt_getrandmax())
                                    )])
                                ) {
                                    $sourcePath = (new TemporaryUploadDirectory(
                                        self::stringValue($this->processor->app->get('tmp_path'))
                                    ))->path();
                                    if (is_dir($sourcePath) && is_readable($sourcePath)) {
                                        $timezone = self::stringValue($this->processor->app->get('offset'));
                                        $date_stamp = $this->uploadTimestampFormatter()->formatPattern(
                                            self::stringValue($this->processor->submitted),
                                            $timezone,
                                            'Y_m_d_H_i_s'
                                        );
                                        $date_stamp2 = $this->uploadTimestampFormatter()->formatPattern(
                                            self::stringValue($this->processor->submitted),
                                            $timezone,
                                            'Y_m_d'
                                        );

                                        // trying glob instead of readdir()

                                        foreach (
                                            $this->flashUploadFileMatcher()->find(
                                                $sourcePath,
                                                $row->name,
                                                $this->processor->app->getInput()->getString('bfFlashUploadTicket', '')
                                            ) as $flashFile
                                        ) {
                                            $glob_file = $flashFile['path'];

                                            $file = basename($glob_file);

                                            $parts = explode('_', $file);

                                            unset($parts[count($parts) - 1]);
                                            unset($parts[count($parts) - 1]);
                                            unset($parts[count($parts) - 1]);
                                            unset($parts[count($parts) - 1]);
                                            $userfile_name = implode('_', $parts);
                                            $rowpath1 = $row->data1;
                                            //if ($cbResult !== null && isset($cbResult['data'])
                                            //    && $cbResult['data'] != null) {
                                            $rowpath1 = $this->processor->cbCreatePathByTokens(
                                                $rowpath1,
                                                $this->processor->rows ?? [],
                                                $row->name
                                            );
                                            //}
                                            $baseDir = Path::clean(str_replace(
                                                $this->processor->findtags ?? [],
                                                $this->processor->replacetags ?? [],
                                                $rowpath1
                                            ));

                                            // test if there is a filemask and remove it from the basepath
                                            $_baseDir = $baseDir;

                                            $fmtest = str_replace('{filemask:', '', basename($baseDir));
                                            if ($fmtest != basename($baseDir)) {
                                                $baseDir = rtrim(
                                                    rtrim(str_replace(basename($baseDir), '', $baseDir), '/'),
                                                    "\\"
                                                );
                                            }

                                            if ($fmtest != basename($_baseDir)) {
                                                $fm = basename($_baseDir);

                                                foreach ($this->processor->rows ?? [] as $row2) {
                                                    $rawFname = $this->processor->app->getInput()->post->get(
                                                        'ff_nm_' . $row2->name,
                                                        [],
                                                        'raw'
                                                    );
                                                    $permissiveFilter = InputFilter::getInstance([], [], 1, 1);
                                                    $fname = \is_array($rawFname)
                                                    ? array_map(
                                                        static fn (mixed $value): string => self::stringValue(
                                                            $permissiveFilter->clean(self::stringValue($value), 'html')
                                                        ),
                                                        $rawFname
                                                    )
                                                    : [];

                                                    foreach ($fname as $_fname) {
                                                        $fm = str_replace(
                                                            '{filemask:' . strtolower($row2->name) . '}',
                                                            File::makeSafe(self::stringValue(trim(self::stringValue($_fname)))),
                                                            $fm
                                                        );
                                                        // so it works the same like for folders
                                                        $fm = str_replace(
                                                            '{' . strtolower($row2->name) . ':value}',
                                                            File::makeSafe(self::stringValue(trim(self::stringValue($_fname)))),
                                                            $fm
                                                        );
                                                    }
                                                }

                                                $fm = str_replace('{filemask:_separator}', '_', $fm);
                                                $fm = str_replace(
                                                    '{filemask:_username}',
                                                    trim(self::stringValue($identity->username)),
                                                    $fm
                                                );
                                                $fm = str_replace(
                                                    '{filemask:_userid}',
                                                    trim(self::stringValue($identity->id)),
                                                    $fm
                                                );
                                                $fm = str_replace(
                                                    '{filemask:_name}',
                                                    trim(self::stringValue($identity->name)),
                                                    $fm
                                                );
                                                $fm = str_replace('{filemask:_datetime}', trim($date_stamp), $fm);
                                                $fm = str_replace('{filemask:_date}', trim($date_stamp2), $fm);
                                                $fm = str_replace('{filemask:_timestamp}', (string) time(), $fm);
                                                $fm = str_replace(
                                                    '{filemask:_random}',
                                                    (string) random_int(0, mt_getrandmax()),
                                                    $fm
                                                );
                                                $fm = str_replace(
                                                    '{filemask:_filename}',
                                                    trim(basename($userfile_name, '.' . File::getExt($userfile_name))),
                                                    $fm
                                                );
                                                $userfile_name = FilemaskFilename::make(
                                                    $fm,
                                                    File::getExt($userfile_name)
                                                );
                                            }

                                            //if ($row->flag1)
                                            //  $userfile_name = $date_stamp . '_' . $userfile_name;
                                            $path = $baseDir . '/' . $userfile_name;
                                            //if ($row->flag1) $path .= '.'.date('YmdHis');
                                            if (
                                                file_exists($path)
                                                && $this->processor->app->getSession()->get(
                                                    'bfFileUploadOverride',
                                                    true
                                                )
                                            ) {
                                                $rnd = bin2hex(random_bytes(16));
                                                $path = $baseDir . '/' . $rnd . '_' . $userfile_name;
                                                //if ($row->flag1) $path .= '.'.date('YmdHis');
                                                if (file_exists($path)) {
                                                    $this->processor->status = _FF_STATUS_UPLOAD_FAILED;
                                                    $this->processor->message = Text::_(
                                                        'COM_BREEZINGFORMSNG_PROCESS_FILEEXISTS'
                                                    );
                                                    return '';
                                                }
                                            } elseif (
                                                file_exists($path)
                                                && !$this->processor->app->getSession()->get(
                                                    'bfFileUploadOverride',
                                                    true
                                                )
                                            ) {
                                                unlink($path);
                                            }

                                            $allowedExtensions = array_values(array_filter(explode(
                                                ',',
                                                strtolower(str_replace(' ', '', trim((string) $row->data2)))
                                            ), static fn(string $extension): bool => $extension !== ''));

                                            if (!(new UploadExtensionPolicy())->isAccepted($userfile_name, $allowedExtensions)) {
                                                $this->processor->status = _FF_STATUS_FILE_EXTENSION_NOT_ALLOWED;
                                                $this->processor->message = Text::sprintf(
                                                    'COM_BREEZINGFORMSNG_UPLOAD_EXTENSION_NOT_ALLOWED_DETAIL',
                                                    basename(str_replace('\\', '/', $userfile_name)),
                                                    $allowedExtensions !== []
                                                        ? implode(', ', $allowedExtensions)
                                                        : Text::_('COM_BREEZINGFORMSNG_UPLOAD_EXTENSION_EXECUTABLE_FILES')
                                                );
                                            }

                                            if ($this->processor->status != _FF_STATUS_OK) {
                                                return;
                                            }

                                            if (
                                                !is_readable($sourcePath . $file)
                                                || !file_exists($baseDir)
                                                || !is_dir($baseDir)
                                            ) {
                                                $this->processor->status = _FF_STATUS_UPLOAD_FAILED;
                                                $this->processor->message = Text::_(
                                                    'COM_BREEZINGFORMSNG_PROCESS_FILEMOVEFAILED'
                                                );
                                                return;
                                            }

                                            // Apply the same final-directory protection as classic uploads.
                                            if ($cbResult === null || !isset($cbResult['data']) || $cbResult['data'] == null) {
                                                UploadDirectoryProtection::ensureWithinWebRoot(dirname($path), JPATH_SITE);
                                            }

                                            if (!File::copy($sourcePath . $file, $path)) {
                                                $this->processor->status = _FF_STATUS_UPLOAD_FAILED;
                                                $this->processor->message = Text::_(
                                                    'COM_BREEZINGFORMSNG_PROCESS_FILEMOVEFAILED'
                                                );
                                                return;
                                            }
                                            if (!File::delete($sourcePath . $file)) {
                                                $this->processor->status = _FF_STATUS_UPLOAD_FAILED;
                                                $this->processor->message = Text::_(
                                                    'COM_BREEZINGFORMSNG_PROCESS_FILEMOVEFAILED'
                                                );
                                                return;
                                            }

                                            $serverPath = $path;

                                            if ($useUrl) {
                                                $cleaned = str_replace(JPATH_SITE . '/', '', $baseDir);

                                                $path = Uri::root() . rtrim($cleaned, '/') . '/' . basename($path);
                                            }

                                            $paths[] = $path;
                                            $serverPaths[] = $serverPath;
                                            $this->processor->submitdata[] = array(
                                                $row->id,
                                                $row->name,
                                                strip_tags($row->title),
                                                $row->type,
                                                $path
                                            );

                                            // resize if image
                                            // last param = crop or simple. Nothing for exact.
                                            if (self::integerValue($resize_target_height) > 0 && self::integerValue($resize_target_width) > 0) {
                                                $this->uploadRuntime()->resizeFile(
                                                    $serverPath,
                                                    self::integerValue($resize_target_width),
                                                    self::integerValue($resize_target_height),
                                                    $resize_bgcolor,
                                                    $resize_type
                                                );
                                            }

                                            // CONTENTBUILDER
                                            if (strpos(strtolower($row->data1), '{cbsite}') === 0) {
                                                $is_relative[$serverPath] = true;
                                            }
                                        }
                                    }
                                }
                            }
                            if (!count($paths)) {
                                $paths = array();
                            }
                            if ($row->logging == 1) {
                                // db and attachment

                                foreach ($serverPaths as $serverPath) {
                                    if (trim((string) $this->processor->formrow->dropbox_email) !== '') {
                                        $this->registerSubmissionArtifact($serverPath);
                                    }

                                    // CONTENTBUILDER: to keep the relative path with prefix
                                    $savedata_path = $serverPath;
                                    foreach ($this->processor->findtags ?? [] as $tag) {
                                        if (strtolower($tag) == '{cbsite}' && isset($is_relative[$serverPath])) {
                                            $savedata_path = Path::clean(str_replace(
                                                array(JPATH_SITE, JPATH_SITE),
                                                array('{cbsite}', '{CBSite}'),
                                                $savedata_path
                                            ));
                                        }
                                    }

                                    if (
                                        ($this->processor->formrow->dblog == 1 && $savedata_path != '')
                                        || $this->processor->formrow->dblog == 2
                                        || ($cbResult != null && $cbResult['record'] != null)
                                    ) {
                                        $this->processor->savedata[] = array(
                                            $row->id,
                                            $row->name,
                                            strip_tags($row->title),
                                            $row->type,
                                            $savedata_path
                                        );
                                    }
                                }

                                foreach ($paths as $path) {
                                    if (
                                        (
                                            ($this->processor->formrow->emaillog == 1 && $this->processor->trim($path))
                                            || $this->processor->formrow->emaillog == 2
                                        ) && (
                                            $this->processor->formrow->emailxml == 1
                                            || $this->processor->formrow->emailxml == 2
                                            || $this->processor->formrow->emailxml == 3
                                            || $this->processor->formrow->emailxml == 4
                                        )
                                    ) {
                                        $this->processor->xmldata[] = array(
                                            $row->id,
                                            $row->name,
                                            strip_tags($row->title),
                                            $row->type,
                                            $path
                                        );
                                    }
                                    if (
                                        (
                                            ($this->processor->formrow->emaillog == 1 && $this->processor->trim($path))
                                            || $this->processor->formrow->mb_emaillog == 2
                                        ) && (
                                            $this->processor->formrow->mb_emailxml == 1
                                            || $this->processor->formrow->mb_emailxml == 2
                                            || $this->processor->formrow->mb_emailxml == 3
                                            || $this->processor->formrow->mb_emailxml == 4
                                        )
                                    ) {
                                        $this->processor->mb_xmldata[] = array(
                                            $row->id,
                                            $row->name,
                                            strip_tags($row->title),
                                            $row->type,
                                            $path
                                        );
                                    }
                                } // foreach

                                if (!count($paths)) {
                                    if (
                                        ($this->processor->formrow->dblog == 1) ||
                                        $this->processor->formrow->dblog == 2
                                    ) {
                                        $this->processor->savedata[] = array(
                                            $row->id,
                                            $row->name,
                                            strip_tags($row->title),
                                            $row->type,
                                            ''
                                        );
                                    }
                                    if (
                                        $this->processor->formrow->emaillog == 2 && (
                                            $this->processor->formrow->emailxml == 1
                                            || $this->processor->formrow->emailxml == 2
                                            || $this->processor->formrow->emailxml == 3
                                            || $this->processor->formrow->emailxml == 4
                                        )
                                    ) {
                                        $this->processor->xmldata[] = array(
                                            $row->id,
                                            $row->name,
                                            strip_tags($row->title),
                                            $row->type,
                                            ''
                                        );
                                    }
                                    if (
                                        $this->processor->formrow->mb_emaillog == 2 && (
                                            $this->processor->formrow->mb_emailxml == 1
                                            || $this->processor->formrow->mb_emailxml == 2
                                            || $this->processor->formrow->mb_emailxml == 3
                                            || $this->processor->formrow->mb_emailxml == 4
                                        )
                                    ) {
                                        $this->processor->mb_xmldata[] = array(
                                            $row->id,
                                            $row->name,
                                            strip_tags($row->title),
                                            $row->type,
                                            ''
                                        );
                                    }
                                }
                                // mail
                                $paths = implode(nl(), $paths);
                                $serverPaths = implode(nl(), $serverPaths);

                                if ($this->processor->trim($paths)) {
                                    $this->processor->sfdata[] = array(
                                        $row->id,
                                        $row->name,
                                        strip_tags($row->title),
                                        $row->type,
                                        $paths,
                                        $serverPaths
                                    );
                                }

                                if (
                                    ($this->processor->formrow->emaillog == 1 && $this->processor->trim($paths)) ||
                                    $this->processor->formrow->emaillog == 2
                                ) {
                                    $this->processor->maildata[] = array(
                                        $row->id,
                                        $row->name,
                                        strip_tags($row->title),
                                        $row->type,
                                        $paths,
                                        $serverPaths
                                    );
                                }
                            } // if
                            break;
                        case 'Text':
                        case 'Textarea':
                        case 'Checkbox':
                        case 'Radio Button':
                        case 'Select List':
                        case 'Query List':
                        case 'Radio Group':
                        case 'Checkbox Group':
                        case 'Number Input':
                        case 'Calendar':
                        case 'Hidden Input':
                        case 'Signature':
                            if ($row->type === 'Text' && $this->refuseInvalidWidgetValue((string) $row->name)) {
                                return;
                            }

                            if ($row->logging == 1) {
                                $rawValues = $this->processor->app->getInput()->post->get(
                                    "ff_nm_" . $row->name,
                                    [''],
                                    'raw'
                                );
                                $permissiveFilter = InputFilter::getInstance([], [], 1, 1);
                                $values = \is_array($rawValues)
                                    ? array_map(
                                        static fn (mixed $value): string => self::stringValue(
                                            $permissiveFilter->clean(self::stringValue($value), 'html')
                                        ),
                                        $rawValues
                                    )
                                    : [''];

                                if ($row->type == 'Textarea') {
                                    require_once(
                                        JPATH_SITE
                                        . '/administrator/components/com_breezingformsng'
                                        . '/libraries/crosstec/functions/helpers.php'
                                    );

                                    if (
                                        trim((string) $this->processor->formrow->template_code_processed) == 'QuickMode'
                                    ) {
                                        $decodedData = json_decode(
                                            bf_b64dec($this->processor->formrow->template_code),
                                            true
                                        );
                                        $dataObject = is_array($decodedData) ? $decodedData : [];
                                        $qmelement = $this->uploadRuntime()->findQuickModeElement(
                                            $dataObject,
                                            $row->name
                                        );

                                        if (
                                            $qmelement !== null
                                            && is_array($qmelement['properties'] ?? null)
                                            && ($qmelement['properties']['is_html'] ?? false) === true
                                        ) {
                                            $rawValues = $this->processor->app->getInput()->post->get(
                                                "ff_nm_" . $row->name,
                                                [''],
                                                'raw'
                                            );
                                            $permissiveFilter = InputFilter::getInstance([], [], 1, 1);
                                            $values = \is_array($rawValues)
                                                ? array_map(
                                                    static fn (mixed $value): string => self::stringValue(
                                                        $permissiveFilter->clean(self::stringValue($value), 'html')
                                                    ),
                                                    $rawValues
                                                )
                                                : [''];

                                            $html_value_cnt = count($values);

                                            for ($html_i = 0; $html_i < $html_value_cnt; $html_i++) {
                                                //$values[$html_i] =
                                                //    $this->processor->removeDangerousHtml($values[$html_i]);

                                                /*
                                                  $input = $this->processor->app->getInput();
                                                  $input->set('cbCleanVar', $values[$html_i]);
                                                  $values[$html_i] = $input->getHtml('cbCleanVar'); */

                                                $values[$html_i] = $permissiveFilter->clean(
                                                    self::stringValue($values[$html_i]),
                                                    'html'
                                                );
                                            }
                                        }
                                    }
                                }

                                $sigValues = '';

                                if ($row->type === 'Checkbox') {
                                    $values = $this->consentValues(
                                        self::stringValue($row->name),
                                        self::stringValue($row->title),
                                        array_map(
                                            static fn (mixed $value): string => self::stringValue($value),
                                            $values
                                        )
                                    );
                                }

                                foreach ($values as $value) {
                                    if ($row->type == 'Signature' && $value != '') {
                                        if (!is_dir(JPATH_SITE . '/media/breezingforms/signatures/')) {
                                            Folder::create(JPATH_SITE . '/media/breezingforms/signatures/');
                                            $def = '';
                                            File::write(
                                                JPATH_SITE . '/media/breezingforms/signatures/index.html',
                                                $def
                                            );
                                        }
                                        // Signatures are read from disk (PDF, e-mails, editing), never by URL: deny direct access.
                                        UploadDirectoryProtection::ensure(JPATH_SITE . '/media/breezingforms/signatures', true);
                                        $sig_decoded = bf_b64dec($value);
                                        if (!(new SignatureImagePolicy())->isStorable($sig_decoded)) {
                                            // Not a PNG of a reasonable size: nothing is written under a ".png" name.
                                            $value = '';
                                        } else {
                                            $sig_file = JPATH_SITE . '/media/breezingforms/signatures/'
                                                . $row->name . '-' . hash('sha256', self::stringValue($value)) . '.png';
                                            File::write($sig_file, $sig_decoded);
                                            $value = basename($sig_file);

                                            $sigValues .= $value;

                                            if (trim((string) $this->processor->formrow->dropbox_email) !== '') {
                                                $this->registerSubmissionArtifact($sig_file);
                                            }
                                        }
                                    }

                                    // for db
                                    if (
                                        ($this->processor->formrow->dblog == 1 && $value != '')
                                        || $this->processor->formrow->dblog == 2
                                        || ($cbResult != null && $cbResult['record'] != null)
                                    ) {
                                        $this->processor->savedata[] = array(
                                            $row->id,
                                            $row->name,
                                            strip_tags($row->title),
                                            $row->type,
                                            $value
                                        );
                                    }

                                    // CONTENTBUILDER
                                    $loadData = true;
                                    switch ($row->type) {
                                        case 'Checkbox':
                                        case 'Checkbox Group':
                                        case 'Radio Button':
                                        case 'Radio Group':
                                        case 'Select List':
                                            if ($value == 'cbGroupMark') {
                                                $loadData = false;
                                            }
                                            break;
                                    }

                                    if ($loadData) {
                                        // submitdata
                                        if ($this->processor->trim($value) != '') {
                                            $this->processor->submitdata[] = array(
                                                $row->id,
                                                $row->name,
                                                strip_tags($row->title),
                                                $row->type,
                                                $value
                                            );
                                        }

                                        if (
                                            (
                                                $this->processor->formrow->emaillog == 1
                                                && $this->processor->trim($value) != ''
                                            )
                                            || $this->processor->formrow->emaillog == 2 && ((
                                                $this->processor->formrow->emailxml == 1
                                                || $this->processor->formrow->emailxml == 2
                                                || $this->processor->formrow->emailxml == 3
                                                || $this->processor->formrow->emailxml == 4
                                            ))
                                        ) {
                                            $this->processor->xmldata[] = array(
                                                $row->id,
                                                $row->name,
                                                strip_tags($row->title),
                                                $row->type,
                                                $value
                                            );
                                        }
                                        if (
                                            (
                                                $this->processor->formrow->mb_emaillog == 1
                                                && $this->processor->trim($value) != ''
                                            )
                                            || $this->processor->formrow->mb_emaillog == 2 && ((
                                                $this->processor->formrow->mb_emailxml == 1
                                                || $this->processor->formrow->mb_emailxml == 2
                                                || $this->processor->formrow->mb_emailxml == 3
                                                || $this->processor->formrow->mb_emailxml == 4
                                            ))
                                        ) {
                                            $this->processor->mb_xmldata[] = array(
                                                $row->id,
                                                $row->name,
                                                strip_tags($row->title),
                                                $row->type,
                                                $value
                                            );
                                        }
                                    }
                                } // foreach
                                // for mail

                                $sfvalues = $values;

                                if ($row->type == 'Signature') {
                                    $values = $sigValues;
                                    $sfvalues = $sigValues;
                                } elseif ($row->type == 'Textarea') {
                                    $values = implode(nl(), array_map(self::stringValue(...), $values));
                                    $sfvalues = implode(nl(), array_map(self::stringValue(...), $sfvalues));
                                } else {
                                    // CONTENTBUILDER
                                    $useNewValues = false;
                                    $newValues = array();
                                    $sfnewValues = array();

                                    foreach ($values as $value) {
                                        switch ($row->type) {
                                            case 'Checkbox':
                                            case 'Checkbox Group':
                                            case 'Radio Button':
                                            case 'Radio Group':
                                            case 'Select List':
                                                if ($value != 'cbGroupMark') {
                                                    $newValues[] = $value;
                                                    $sfnewValues[] = $value;
                                                } else {
                                                    $useNewValues = true;
                                                }
                                                break;
                                        }
                                    }

                                    if ($useNewValues) {
                                        $values = implode(', ', array_map(self::stringValue(...), $newValues));
                                        $sfvalues = implode(';', array_map(self::stringValue(...), $sfnewValues));
                                    } else {
                                        $values = implode(', ', array_map(self::stringValue(...), $values));
                                        $sfvalues = implode(';', array_map(self::stringValue(...), $sfvalues));
                                    }
                                }

                                if ($this->processor->trim($sfvalues)) {
                                    $this->processor->sfdata[] = array(
                                        $row->id,
                                        $row->name,
                                        strip_tags($row->title),
                                        $row->type,
                                        $sfvalues
                                    );
                                }

                                if (
                                    ($this->processor->formrow->emaillog == 1 && $this->processor->trim($values)) ||
                                    $this->processor->formrow->emaillog == 2
                                ) {
                                    $this->processor->maildata[] = array(
                                        $row->id,
                                        $row->name,
                                        strip_tags($row->title),
                                        $row->type,
                                        $values
                                    );
                                }
                            } // if logging
                            break;
                        default:
                            ;
                    } // switch
                    $names[] = $row->name;
                } // if
                            $time_passed = $this->measureTime();
                if (($time_passed - $start_time) > $max_time) {
                    //break;
                }
            } // for
        }
    }

    /**
     * The last place of a limited form was taken while this submission was being processed.
     */
    private function lastPlaceWasTaken(): bool
    {
        /** @psalm-suppress UndefinedConstant Defined by processor_facade.php at runtime. */
        return $this->processor->status === _FF_STATUS_VALIDITY_CLOSED;
    }

    private function flashUploadFileMatcher(): FlashUploadFileMatcher
    {
        return $this->flashUploadFileMatcherService ??= new FlashUploadFileMatcher();
    }

    // collectSubmitdata

    /**
     * @return null|void
     */
    public function submit()
    {
        if ($this->processor->runmode !== _FF_RUNMODE_PREVIEW) {
            $access = new \Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess($this->processor->database);
            $formRow = $this->processor->formrow;
            $access->assertCanOpen($formRow, $this->processor->app->getIdentity());
            if (
                \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::token((int) $formRow->id) === ''
                && \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::resolve($formRow->bf_mode, $access->categories((int) $formRow->catid)) !== 'direct'
            ) {
                throw new \Joomla\CMS\Access\Exception\NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            $input = $this->processor->app->getInput();
            if (
                (!$this->processor->mayPay && $input->getString('ff_payment_method', '') !== '')
                || (!$this->processor->mayUpload && $input->files->getArray() !== [])
            ) {
                throw new \Joomla\CMS\Access\Exception\NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
        }
        global $ff_config, $ff_comsite, $ff_mossite, $ff_otherparams;

        if (trim((string) $this->processor->formrow->template_code_processed) !== 'QuickMode') {
            echo '<div class="alert alert-warning">' . Text::_('COM_BREEZINGFORMSNG_QUICKMODE_ONLY') . '</div>';
            return;
        }

        // Sofort was removed: a form that took no other payment must not be
        // accepted unpaid until its payment is set up again.
        if (
            (new SofortOnlyFormDetector())->requiresReplacementPayment(
                (string) $this->processor->formrow->template_areas
            )
        ) {
            Log::add(
                'Form ' . (int) $this->processor->form . ' was not submitted: Sofort is its only payment element.',
                Log::WARNING,
                'com_breezingformsng'
            );
            echo '<div class="alert alert-warning" data-bfng-refusal>'
                . Text::_('COM_BREEZINGFORMSNG_SOFORT_FORM_UNAVAILABLE')
                . '</div>';
            return;
        }

        // CONTENTBUILDER BEGIN
        $cbRecordId = 0;
        $cbEmailNotifications = false;
        $cbEmailUpdateNotifications = false;
        $cbResult = $this->processor->cbCheckPermissions();
        $cbData = $cbResult['data'] ?? null;
        if (is_array($cbData) && self::booleanValue($cbData['email_notifications'] ?? false)) {
            if (!$this->processor->app->getInput()->getInt('cb_record_id', 0)) {
                $cbEmailNotifications = true;
            } else {
                $cbEmailNotifications = false;
            }
        }
        if (is_array($cbData) && self::booleanValue($cbData['email_update_notifications'] ?? false)) {
            if ($this->processor->app->getInput()->getInt('cb_record_id', 0)) {
                $cbEmailUpdateNotifications = true;
            } else {
                $cbEmailUpdateNotifications = false;
            }
        }
        if ($cbData === null) {
            $cbEmailNotifications = true;
            $cbEmailUpdateNotifications = true;
        }
        // CONTENTBUILDER END
        if (!$this->processor->okrun) {
            return;
        }

        $metadata = json_decode(bf_b64dec((string) $this->processor->formrow->template_code), true);
        $antiSpam = AntiSpamPolicy::fromProperties(
            is_array($metadata) && is_array($metadata['properties'] ?? null) ? $metadata['properties'] : []
        );
        $antiSpamGuard = new SessionAntiSpamGuard($this->processor->app->getSession());
        $editing = is_object($cbResult['form'] ?? null)
            && $this->processor->app->getInput()->getInt('cb_record_id', 0) > 0;

        if ($this->processor->runmode !== _FF_RUNMODE_PREVIEW && !$editing) {
            $input = $this->processor->app->getInput();
            $ticket = $input->getString('bfng_antispam_ticket', '');
            $website = $input->getString(SessionAntiSpamGuard::honeypotName($ticket), '');
            $antiSpamRefusal = $antiSpamGuard->refusal(
                (int) $this->processor->form,
                $ticket,
                $website !== '' ? $website : $input->getString('bfng_antispam_website', ''),
                $antiSpam
            );

            $app = $this->processor->app;
            if ($antiSpamRefusal !== null || ($antiSpam->hasRateLimit() && ($app->getIdentity()->guest ?? true))) {
                $antiSpamRefusal = (new \Vcmb\Component\BreezingformsNG\Site\Service\Security\AntiSpam\SpamCounters(
                    $this->processor->database
                ))->filter(
                    (int) $this->processor->form,
                    $antiSpam->maxSubmissions,
                    $input->server->getString('REMOTE_ADDR', ''),
                    Cast::string($app->get('secret')),
                    $antiSpamRefusal
                );
            }

            if ($antiSpamRefusal !== null) {
                if ($antiSpamRefusal === 'honeypot' && $antiSpam->honeypotReply !== '') {
                    echo '<div class="alert alert-success" role="status" data-bfng-notice>'
                        . htmlspecialchars($antiSpam->honeypotReply, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</div>';
                    return;
                }

                echo '<div class="alert alert-warning" role="alert" data-bfng-refusal>'
                    . Text::_('COM_BREEZINGFORMSNG_ANTISPAM_REFUSED') . '</div>';
                return;
            }
        }

        // A required field left unanswered, before anything is stored, uploaded or mailed. ContentBuilder
        // disables the fields a user may not edit, so its forms are left to the browser.
        if (!$this->processor->app->getInput()->getInt('cb_form_id', 0) && is_array($metadata)) {
            $unanswered = $this->unansweredRequiredField($metadata);

            if ($unanswered !== null) {
                echo '<div class="alert alert-warning" role="alert">'
                    . nl2br(htmlspecialchars($unanswered, ENT_QUOTES, 'UTF-8')) . '</div>';
                return;
            }
        }

        // The validity period, before anything is stored, uploaded or mailed.
        $gate = new ValidityGate();
        $lock = null;

        // With a record limit, the submissions wait for each other until the record is stored:
        // one refused for lack of a place has uploaded no file and run no piece.
        if ($this->processor->runmode !== _FF_RUNMODE_PREVIEW && !$editing && $gate->limit($this->processor) > 0) {
            $lock = ValidityLock::acquire($this->processor->database, (int) $this->processor->form);

            if ($lock === null) {
                echo '<div class="alert alert-warning" role="alert" data-bfng-refusal>'
                    . htmlspecialchars(ValidityGate::message('busy'), ENT_QUOTES, 'UTF-8') . '</div>';
                return;
            }
        }

        $refusal = $this->processor->runmode === _FF_RUNMODE_PREVIEW ? null : $gate->refusal($this->processor, $editing);

        if ($refusal !== null) {
            echo '<div class="alert alert-warning" role="alert" data-bfng-refusal>'
                . nl2br(htmlspecialchars($refusal, ENT_QUOTES, 'UTF-8')) . '</div>';
            return;
        }

        ob_start();
        $this->processor->record_id = '';
        $this->processor->status = _FF_STATUS_OK;
        $this->processor->message = '';
        $this->processor->sendNotificationAfterPayment = false;
        $this->submissionArtifacts = [];

        // The robot checks and the captcha come before anything is written: a robot that fails leaves no file.
        $this->checkRobotAnswers();

        $routingTree = json_decode((string) base64_decode((string) $this->processor->formrow->template_code), true);
        $elementRows = QuickModeThankYouPage::inputRows(
            is_array($routingTree) ? $routingTree : [],
            array_values($this->processor->rows ?? [])
        );
        foreach ($elementRows as $row) {
            if ($row->type == "Captcha") {
                $captchaCodes = new CaptchaCodeStore($this->processor->app->getSession());
                if (!$captchaCodes->matches($this->processor->app->getInput()->getString('bfCaptchaEntry', ''), true)) {
                    $this->processor->status = _FF_STATUS_CAPTCHA_FAILED;
                    exit;
                }
                break;
            } elseif ($row->type == "ReCaptcha") {
                    $areas = json_decode((string) $this->processor->formrow->template_areas, true);

                foreach (is_array($areas) ? $areas : [] as $area) {
                    if (!is_array($area) || !is_array($area['elements'] ?? null)) {
                        continue;
                    }

                    foreach ($area['elements'] as $element) {
                        if (
                            !is_array($element) || ($element['bfType'] ?? null) !== 'ReCaptcha'
                            || ($element['name'] ?? '') !== $row->name
                        ) {
                            continue;
                        }

                        try {
                            $verified = $this->recaptchaVerifier->verify(
                                is_string($element['privkey'] ?? null) ? $element['privkey'] : '',
                                $this->processor->app->getInput()->getString('g-recaptcha-response', ''),
                                $this->processor->app->getInput()->server->getString('REMOTE_ADDR', '')
                            );
                        } catch (\Throwable) {
                            $verified = false;
                        }

                        if (!$verified) {
                            $this->processor->status = _FF_STATUS_CAPTCHA_FAILED;
                            exit;
                        }

                        break;
                    }
                }

                break;
            }
        }


        // handle Begin Submit piece
        $this->collectSubmitdata($cbResult);



            $areas = json_decode((string) $this->processor->formrow->template_areas, true);

        if (is_array($areas)) {
            switch ($this->processor->app->getInput()->getString('ff_payment_method', '')) {
                case 'Stripe':
                case 'PayPal':
                    foreach ($areas as $area) {
                        if (!is_array($area) || !is_array($area['elements'] ?? null)) {
                            continue;
                        }

                        foreach ($area['elements'] as $element) {
                            if (
                                !is_array($element)
                                || !in_array($element['internalType'] ?? null, ['bfStripe', 'bfPayPal'], true)
                                || !is_array($element['options'] ?? null)
                            ) {
                                continue;
                            }

                            $options = $element['options'];
                            if (
                                    isset($options['sendNotificationAfterPayment'])
                                    && $options['sendNotificationAfterPayment']
                            ) {
                                $this->processor->sendNotificationAfterPayment = true;
                            }
                        }
                    }
            }
        }
            $code = '';

        switch ($this->processor->formrow->piece3cond) {
            case 1: // library
                $piece3id = (int) $this->processor->formrow->piece3id;
                $query = $this->processor->database->createQuery()
                    ->select(['name', 'code'])
                    ->from($this->processor->database->quoteName('#__facileforms_pieces'))
                    ->where($this->processor->database->quoteName('id') . ' = :piece3id')
                    ->where($this->processor->database->quoteName('published') . ' = 1')
                    ->bind(':piece3id', $piece3id, ParameterType::INTEGER);
                $this->processor->database->setQuery($query);
                $rows = $this->processor->database->loadObjectList();
                if (is_array($rows) && isset($rows[0]) && $rows[0] instanceof \stdClass) {
                    echo self::stringValue($this->scriptingEngine->execPiece(
                        $rows[0]->code,
                        Text::_('COM_BREEZINGFORMSNG_PROCESS_BSPIECE') . " " . self::stringValue($rows[0]->name ?? null),
                        'p',
                        $this->processor->formrow->piece3id,
                        null
                    ));
                } elseif ($this->processor->app->getConfig()->get('debug', false)) {
                    $this->processor->app->enqueueMessage(
                        Text::sprintf(
                            'COM_BREEZINGFORMSNG_PROCESS_PIECE_NOT_FOUND',
                            Text::_('COM_BREEZINGFORMSNG_PROCESS_BSPIECE'),
                            $piece3id
                        ),
                        'error'
                    );
                }
                break;
            case 2: // custom code
                echo self::stringValue($this->scriptingEngine->execPiece(
                    self::stringValue($this->processor->formrow->piece3code),
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_BSPIECEC'),
                    'f',
                    $this->processor->form,
                    3
                ));
                break;
            default:
                break;
        } // switch
        if ($this->processor->bury()) {
            return;
        }

        // After the Begin Submit piece, which can compute the amount, and before
        // anything is stored or sent: a refused amount leaves no record.
        if ($this->payPalSelectionIsRefused()) {
            Log::add(
                'Form ' . (int) $this->processor->form . ' was not submitted: the PayPal choice is not one the form offers.',
                Log::WARNING,
                'com_breezingformsng'
            );
            echo '<div class="alert alert-warning" data-bfng-refusal>'
                . Text::_('COM_BREEZINGFORMSNG_STRIPE_AMOUNT_INVALID')
                . '</div>';
            return;
        }

        if ($this->stripeFieldAmountIsRefused()) {
            Log::add(
                'Form ' . (int) $this->processor->form . ' was not submitted: the Stripe amount is empty, invalid or not offered by the form.',
                Log::WARNING,
                'com_breezingformsng'
            );
            echo '<div class="alert alert-warning" data-bfng-refusal>'
                . Text::_('COM_BREEZINGFORMSNG_STRIPE_AMOUNT_INVALID')
                . '</div>';
            return;
        }

        if ($this->processor->status == _FF_STATUS_OK) {
            if (!$this->processor->formrow->published) {
                $this->processor->status = _FF_STATUS_UNPUBLISHED;
            } else {
                if ($this->processor->status == _FF_STATUS_OK) {
                    if ($this->processor->formrow->dblog > 0) {
                        $cbRecordId = $this->exportEngine->logToDatabase($cbResult);
                    }

                    // The place is taken: the mails do not make the next submission wait.
                    $lock?->release();

                    if ($this->lastPlaceWasTaken()) {
                        echo '<div class="alert alert-warning" role="alert" data-bfng-refusal>'
                            . nl2br(htmlspecialchars((string) $this->processor->message, ENT_QUOTES, 'UTF-8'))
                            . '</div>';
                        return;
                    }

                    if ($this->processor->runmode !== _FF_RUNMODE_PREVIEW && !$editing) {
                        $antiSpamGuard->recordSubmission((int) $this->processor->form, $antiSpam);
                    }

                    if ($this->processor->status == _FF_STATUS_OK) {
                        if (
                            $this->processor->formrow->emailntf > 0
                            && ($cbEmailNotifications || $cbEmailUpdateNotifications)
                        ) { // CONTENTBUILDER
                            $this->notificationEngine->sendEmailNotification();
                        }
                        if (
                            $this->processor->formrow->mb_emailntf > 0
                            && ($cbEmailNotifications || $cbEmailUpdateNotifications)
                        ) { // CONTENTBUILDER
                            $this->notificationEngine->sendMailbackNotification();
                        }

                        // Generate configured submission exports for integration listeners.
                        if ($this->processor->formrow->dropbox_submission_enabled) {
                            if ($this->processor->formrow->dropbox_email) {
                                try {
                                    $submissionExportTypes = explode(
                                        ',',
                                        (string) $this->processor->formrow->dropbox_submission_types
                                    );
                                    foreach ($submissionExportTypes as $submissionExportType) {
                                        $submissionExportFile = '';
                                        switch ($submissionExportType) {
                                            case 'pdf':
                                                $submissionExportFile = $this->exportEngine->exppdf();
                                                break;
                                            case 'csv':
                                                $submissionExportFile = $this->exportEngine->expcsv();
                                                break;
                                            case 'xml':
                                                $submissionExportFile = $this->exportEngine->expxml();
                                                break;
                                        }
                                        if ($submissionExportFile != '') {
                                            $this->registerSubmissionArtifact($submissionExportFile);
                                        }
                                    }
                                } catch (Exception $e) {
                                }
                            }
                        }


                        PluginHelper::importPlugin('breezingforms_addons');
                        $dispatcher = $this->processor->app->getDispatcher();
                        $dispatcher->dispatch(SubmissionArtifactsEvent::NAME, new SubmissionArtifactsEvent(
                            (int) $this->processor->form,
                            (string) $this->processor->formrow->name,
                            (int) $this->processor->record_id,
                            $this->submissionArtifacts
                        ));

                        PluginHelper::importPlugin('breezingforms_addons');
                        $dispatcher->dispatch(AfterSubmitEvent::NAME, new AfterSubmitEvent(
                            (int) $this->processor->form,
                            (string) $this->processor->formrow->name,
                            (int) $this->processor->record_id,
                            array_values((array) $this->processor->submitdata),
                            array_values((array) $this->processor->maildata),
                            array_values((array) $this->processor->sfdata)
                        ));
                        $dispatcher->dispatch('onPropertiesExecute', new Event(
                            'onPropertiesExecute',
                            array(
                                $this
                            )
                        ));

                        $rawTickets = $this->processor->app->getSession()->get('bfFlashUploadTickets', array());
                        $tickets = is_array($rawTickets) ? $rawTickets : [];
                        mt_srand();
                        if (
                            isset($tickets[$this->processor->app->getInput()->getString(
                                'bfFlashUploadTicket',
                                (string) mt_rand(0, mt_getrandmax())
                            )])
                        ) {
                            unset($tickets[$this->processor->app->getInput()->getString('bfFlashUploadTicket', '')]);
                            $this->processor->app->getSession()->set('bfFlashUploadTickets', $tickets);
                        }
                    }
                } // if
            } // if
        } // if
            // handle End Submit piece
            // DOUBLE OPT-IN

        if ($this->processor->formrow->double_opt) {
            $uri = Uri::getInstance();
            $domainAddress = $uri->toString(array('scheme', 'host', 'port', 'path'));

            /** @var Mail $mailer */
            $mailer = $this->mailerFactory->createMailer();
            $config = $this->processor->app->getConfig();

            $recipient = '';
            $email_field_name = $this->processor->formrow->opt_mail;

            // getting the email address from the form based on the setting in admin
            foreach ($this->processor->submitdata ?? [] as $data) {
                if ($data[_FF_DATA_NAME] == $email_field_name) {
                    $recipient = $data[_FF_DATA_VALUE];
                    break;
                }
            }

            if (bf_is_email($recipient)) {
                $formValue = $this->processor->form;
                $existsQuery = $this->processor->database->createQuery()
                    ->select('s.record')
                    ->from($this->processor->database->quoteName('#__facileforms_subrecords', 's'))
                    ->from($this->processor->database->quoteName('#__facileforms_records', 'r'))
                    ->where('r.form = :formValue')
                    ->where('r.id = s.record')
                    ->where($this->processor->database->quoteName('s.name') . ' = :emailFieldName')
                    ->where($this->processor->database->quoteName('s.value') . ' = :recipient')
                    ->where($this->processor->database->quoteName('r.opted') . ' = 1')
                    ->bind(':formValue', $formValue, ParameterType::STRING)
                    ->bind(':emailFieldName', $email_field_name, ParameterType::STRING)
                    ->bind(':recipient', $recipient, ParameterType::STRING);
                $this->processor->database->setQuery($existsQuery);
                $exists = $this->processor->database->loadResult();

                if (!$exists) {
                    $mailer->addRecipient($recipient);
                    $sender = array(
                        $config->get('mailfrom'),
                        $config->get('fromname')
                    );

                    $lastID = $this->processor->record_id;
                    $token = $this->exportEngine->randomString(20);
                    $optToken = bf_b64enc($token);
                    $updateQuery = $this->processor->database->createQuery()
                        ->update($this->processor->database->quoteName('#__facileforms_records'))
                        ->set($this->processor->database->quoteName('opt_token') . ' = :optToken')
                        ->where($this->processor->database->quoteName('id') . ' = :lastID')
                        ->bind(':optToken', $optToken, ParameterType::STRING)
                        ->bind(':lastID', $lastID, ParameterType::STRING);
                    $this->processor->database->setQuery($updateQuery);
                    $this->processor->database->execute();

                    $opt_in_link = $domainAddress . '?option=com_breezingformsng&opt_in=true&id=' . self::integerValue($lastID)
                        . '&' . 'token=' . bf_b64enc($token);
                    $opt_out_link = $domainAddress . '?option=com_breezingformsng&opt_out=true&id=' . self::integerValue($lastID)
                        . '&' . 'token=' . bf_b64enc($token);

                    $message = Text::_('COM_BREEZINGFORMSNG_FORMS_DOUBLE_OPT_EMAIL_TEXT');
                    $message .= '<a href="' . $opt_in_link . '">'
                        . Text::_('COM_BREEZINGFORMSNG_FORMS_DOUBLE_OPT_VERIFY_HERE') . '</a>';
                    $message .= Text::_('COM_BREEZINGFORMSNG_FORMS_DOUBLE_OPT_OUT_EMAIL_TEXT');
                    $message .= '<a href="' . $opt_out_link . '">'
                        . Text::_('COM_BREEZINGFORMSNG_FORMS_DOUBLE_OPT_UNVERIFY_HERE') . '</a>';
                    $message .= Text::_('COM_BREEZINGFORMSNG_FORMS_DOUBLE_OPT_EMAIL_TEXT_FOOTER');

                    $body = $message;
                    $mailer->isHtml(true);
                    $mailer->setSubject(Text::_('COM_BREEZINGFORMSNG_FORMS_DOUBLE_OPT_EMAIL_SUBJECT'));
                    $mailer->setBody($body);
                    $mailer->setSender($sender);
                    $mailer->send();
                }
            }
        }

            // DOUBLE OPT-INT END

            $maxIdQuery = $this->processor->database->createQuery()
                ->select('MAX(id)')
                ->from($this->processor->database->quoteName('#__facileforms_records'));
            $this->processor->database->setQuery($maxIdQuery);
            $lastid = $this->processor->database->loadResult();
            $session = $this->processor->app->getSession();
            $session->set('virtuemart_bf_id', $lastid);

            $code = '';
        switch ($this->processor->formrow->piece4cond) {
            case 1: // library
                $piece4id = (int) $this->processor->formrow->piece4id;
                $query = $this->processor->database->createQuery()
                    ->select(['name', 'code'])
                    ->from($this->processor->database->quoteName('#__facileforms_pieces'))
                    ->where($this->processor->database->quoteName('id') . ' = :piece4id')
                    ->where($this->processor->database->quoteName('published') . ' = 1')
                    ->bind(':piece4id', $piece4id, ParameterType::INTEGER);
                $this->processor->database->setQuery($query);
                $rows = $this->processor->database->loadObjectList();
                if (is_array($rows) && isset($rows[0]) && $rows[0] instanceof \stdClass) {
                    echo self::stringValue($this->scriptingEngine->execPiece(
                        $rows[0]->code,
                        Text::_('COM_BREEZINGFORMSNG_PROCESS_ESPIECE') . " " . self::stringValue($rows[0]->name ?? null),
                        'p',
                        $this->processor->formrow->piece4id,
                        null
                    ));
                } elseif ($this->processor->app->getConfig()->get('debug', false)) {
                    $this->processor->app->enqueueMessage(
                        Text::sprintf(
                            'COM_BREEZINGFORMSNG_PROCESS_PIECE_NOT_FOUND',
                            Text::_('COM_BREEZINGFORMSNG_PROCESS_ESPIECE'),
                            $piece4id
                        ),
                        'error'
                    );
                }
                break;
            case 2: // custom code
                echo self::stringValue($this->scriptingEngine->execPiece(
                    self::stringValue($this->processor->formrow->piece4code),
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_ESPIECEC'),
                    'f',
                    $this->processor->form,
                    3
                ));
                break;
            default:
                break;
        } // switch

        if ($this->processor->bury()) {
            return;
        }
        switch ($this->processor->status) {
            case _FF_STATUS_OK:
                $message = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITSUCCESS');
                break;
            case _FF_STATUS_UNPUBLISHED:
                $message = Text::_('COM_BREEZINGFORMSNG_PROCESS_UNPUBLISHED');
                break;
            case _FF_STATUS_SAVERECORD_FAILED:
                $message = Text::_('COM_BREEZINGFORMSNG_PROCESS_SAVERECFAILED');
                break;
            case _FF_STATUS_SAVESUBRECORD_FAILED:
                $message = Text::_('COM_BREEZINGFORMSNG_PROCESS_SAVESUBFAILED');
                break;
            case _FF_STATUS_UPLOAD_FAILED:
                $message = Text::_('COM_BREEZINGFORMSNG_PROCESS_UPLOADFAILED');
                break;
            case _FF_STATUS_SENDMAIL_FAILED:
                $message = Text::_('COM_BREEZINGFORMSNG_PROCESS_SENDMAILFAILED');
                break;
            case _FF_STATUS_ATTACHMENT_FAILED:
                $message = Text::_('COM_BREEZINGFORMSNG_PROCESS_ATTACHMTFAILED');
                break;
            case _FF_STATUS_CAPTCHA_FAILED:
                $message = Text::_('COM_BREEZINGFORMSNG_CAPTCHA_ENTRY_FAILED');
                break;
            case _FF_STATUS_FILE_EXTENSION_NOT_ALLOWED:
                // The detailed message names the file and the allowed extensions.
                $message = $this->processor->message !== '' ? '' : Text::_('COM_BREEZINGFORMSNG_FILE_EXTENSION_NOT_ALLOWED');
                break;
            default:
                $message = '';
                // custom piece status and message
                break;
        } // switch
        // built in PayPal action
        $paymentAction = false;

        if ($this->processor->formrow->template_code != '') {
            $areas = json_decode((string) $this->processor->formrow->template_areas, true);
            $head = json_decode(bf_b64dec($this->processor->formrow->template_code), true);

            if (is_array($areas)) {
                $paymentAction = true;

                switch ($this->processor->app->getInput()->getString('ff_payment_method', '')) {
                    case 'Stripe':
                        foreach ($areas as $area) {
                            if (!is_array($area) || !is_array($area['elements'] ?? null)) {
                                continue;
                            }

                            foreach ($area['elements'] as $element) {
                                if (
                                    !is_array($element)
                                    || ($element['internalType'] ?? null) !== 'bfStripe'
                                    || !is_array($element['options'] ?? null)
                                ) {
                                    continue;
                                }

                                $options = $element['options'];
                                $rawPpselect = $this->processor->app->getInput()->get(
                                    'ff_nm_bfPaymentSelect',
                                    [],
                                    'string'
                                );
                                $ppselect = is_array($rawPpselect) ? $rawPpselect : [];
                                if ($ppselect !== []) {
                                    $ppselected = explode(
                                        '|',
                                        is_string($ppselect[0] ?? null) ? $ppselect[0] : ''
                                    );
                                    if (count($ppselected) === 4) {
                                        $options['amount'] = (float) $ppselected[2] + (float) $ppselected[3];
                                    }
                                }

                                $currency = $this->stripeAmount()->currency($options);
                                $options['amount'] = $this->stripeAmount()->comesFromField($options)
                                    ? (int) $this->stripeFieldAmount($options)
                                    : $this->stripeAmount()->fixedToMinorUnits($options['amount'], $currency);

                                $this->processor->app->getSession()->set(
                                    'bf_stripe_last_payment_amount' . $this->processor->record_id,
                                    $options['amount']
                                );

                                $emailField = self::stringValue($options['emailfield'] ?? null);
                                $rawEmail = $emailField === '' ? [] : $this->processor->app->getInput()->get(
                                    'ff_nm_' . $emailField,
                                    '',
                                    'string'
                                );
                                $options['email'] = $emailField === ''
                                    ? ''
                                    : strtolower(self::stringValue(is_array($rawEmail) ? ($rawEmail[0] ?? null) : $rawEmail));
                                $returnUrl = Uri::root()
                                    . 'index.php?option=com_breezingformsng&confirmStripe=true&form_id='
                                    . $this->processor->form . '&record_id=' . $this->processor->record_id;
                                $options['successUrl'] = $returnUrl . '&session_id={CHECKOUT_SESSION_ID}';
                                $options['cancelUrl'] = $options['successUrl'];
                                $options['excludedPaymentMethods'] = (new StripePaymentMethods())->excluded($options);
                                $provider = $this->paymentProviderRegistry->forElementType('bfStripe');

                                if (!$provider instanceof PaymentCheckoutProviderInterface) {
                                    $msg = Text::_('COM_BREEZINGFORMSNG_STRIPE_CHECKOUT_FAILED');
                                    require JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php';
                                    break 3;
                                }

                                $result = $provider->createCheckout(new PaymentContext(
                                    (int) $this->processor->form,
                                    (int) $this->processor->record_id,
                                    self::stringValue($element['id'] ?? $element['name'] ?? 'stripe'),
                                    self::stringValue($options['amount']),
                                    $currency,
                                    $options,
                                ));
                                $checkoutUrl = (string) ($result->metadata['checkout_url'] ?? '');
                                if ($result->status !== PaymentResult::CREATED || $checkoutUrl === '') {
                                    $msg = Text::_('COM_BREEZINGFORMSNG_STRIPE_CHECKOUT_FAILED');
                                    require JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php';
                                    break 3;
                                }

                                $this->processor->app->redirect($checkoutUrl, 303);
                                break 3;
                            }
                        }

                        break;
                    case 'PayPal':
                        foreach ($areas as $area) {
                            if (!is_array($area) || !is_array($area['elements'] ?? null)) {
                                continue;
                            }

                            foreach ($area['elements'] as $element) {
                                if (
                                    !is_array($element)
                                    || ($element['internalType'] ?? null) !== 'bfPayPal'
                                    || !is_array($element['options'] ?? null)
                                ) {
                                    continue;
                                }

                                    $options = $element['options'];

                                    $business = self::stringValue($options['business'] ?? null);
                                    $paypal = 'https://www.paypal.com';

                                if (($options['testaccount'] ?? false) === true) {
                                    $paypal = 'https://www.sandbox.paypal.com';
                                    $business = self::stringValue($options['testBusiness'] ?? null);
                                }

                                    $returnurl = htmlentities(
                                        Uri::root()
                                        . "index.php?option=com_breezingformsng&confirmPayPal=true&form_id="
                                        . $this->processor->form . "&record_id=" . $this->processor->record_id
                                    );
                                    // $cancelurl = htmlentities(
                                    //     Uri::root() . "index.php?msg=" . Text::_('Transaction Cancelled')
                                    // );
                                    $cancelurl = self::stringValue($options['cancelURL'] ?? null);

                                    $html = '';
                                if (!$this->processor->inline) {
                                    $html .= '<html><head><meta charset="UTF-8"></head><body>';
                                }

                                    HTMLHelper::_('bootstrap.modal');

                                    $payPal = new PayPalPayment();
                                    $selection = $this->payPalSelection($payPal);
                                    $fixed = $payPal->fromOptions($options);
                                    // The server decides what is paid: a choice the form
                                    // offers, or the amount the element is set to.
                                if ($selection !== null) {
                                    $options['itemname'] = $selection['itemname'];
                                    $options['itemnumber'] = $selection['itemnumber'];
                                    $options['shipping'] = $selection['shipping'] ?? self::stringValue($options['shipping'] ?? null, '0');
                                }
                                    $options['amount'] = $selection['amount'] ?? $fixed['amount'];
                                    $options['tax'] = $selection['tax'] ?? $fixed['tax'];
                                    $options['currencyCode'] = $selection['currencyCode'] ?? $fixed['currencyCode'];
                                    $custom = $payPal->sign(
                                        (int) $this->processor->record_id,
                                        self::stringValue($options['amount'] ?? null),
                                        self::stringValue($options['tax'] ?? null),
                                        self::stringValue($options['currencyCode'] ?? null),
                                        self::stringValue($this->processor->app->get('secret'))
                                    );

                                    $html .= "<form name=\"ff_submitform\" action=\""
                                        . $paypal . "/cgi-bin/webscr\" method=\"post\" accept-charset=\"UTF-8\">";
                                    $html .= "<input type=\"hidden\" name=\"cmd\" value=\"_xclick\"/>";
                                    $html .= "<input type=\"hidden\" name=\"business\" value=\"" . $business . "\"/>";
                                    $html .= "<input type=\"hidden\" name=\"item_name\" value=\""
                                        . htmlspecialchars(self::stringValue($options['itemname'] ?? null), ENT_QUOTES, 'UTF-8') . "\"/>";
                                    $html .= "<input type=\"hidden\" name=\"item_number\" value=\""
                                        . htmlspecialchars(self::stringValue($options['itemnumber'] ?? null), ENT_QUOTES, 'UTF-8') . "\"/>";
                                    $html .= "<input type=\"hidden\" name=\"amount\" value=\""
                                        . self::stringValue($options['amount'] ?? null) . "\"/>";
                                    $html .= "<input type=\"hidden\" name=\"tax\" value=\""
                                        . self::stringValue($options['tax'] ?? null) . "\"/>";
                                    $html .= "<input type=\"hidden\" name=\"custom\" value=\""
                                        . htmlspecialchars($custom, ENT_QUOTES, 'UTF-8') . "\"/>";
                                    $html .= "<input type=\"hidden\" name=\"no_shipping\" value=\""
                                        . (self::integerValue($options['shipping'] ?? null) === 1 ? 0 : 1) . "\"/>";
                                    $html .= "<input type=\"hidden\" name=\"no_note\" value=\"1\"/>";
                                if ($options['useIpn']) {
                                    $html .= "<input type=\"hidden\" name=\"notify_url\" value=\""
                                        . htmlentities(
                                            Uri::root()
                                            . "index.php?option=com_breezingformsng"
                                            . "&confirmPayPalIpn=true&raw=true&form_id="
                                            . $this->processor->form . "&record_id=" . $this->processor->record_id
                                        ) . "\"/>";
                                    if (($options['testaccount'] ?? false) === true) {
                                        $html .= "<input type=\"hidden\" name=\"test_ipn\" value=\"1\"/>";
                                    }

                                    $html .= "<input type=\"hidden\" name=\"return\" value=\""
                                        . $returnurl . "\"/>";
                                } else {
                                    $html .= "<input type=\"hidden\" name=\"notify_url\" value=\""
                                        . $returnurl . "\"/>";
                                    $html .= "<input type=\"hidden\" name=\"return\" value=\""
                                        . $returnurl . "\"/>";
                                }

                                    $html .= "<input type=\"hidden\" name=\"cancel_return\" value=\""
                                        . $cancelurl . "\"/>";
                                    $html .= "<input type=\"hidden\" name=\"rm\" value=\"2\"/>";
                                    $html .= "<input type=\"hidden\" name=\"lc\" value=\""
                                        . self::stringValue($options['locale'] ?? null) . "\"/>";
                                    $html .= "<input type=\"hidden\" name=\"currency_code\" value=\""
                                        . strtoupper(self::stringValue($options['currencyCode'] ?? null)) . "\"/>";

                                if (!$this->processor->inline) {
                                    $html .= "</form></body></html>";
                                }

                                    $html .= '<script type="text/javascript"><!--' . nl()
                                        . 'document.ff_submitform.submit();' . nl() . '//--></script>';
                                    echo $html;

                                    break;
                            }
                        }

                        break;

                    default:
                        $paymentAction = false;
                }
            }
        }

        // CONTENTBUILDER
        $cbData = is_array($cbResult['data'] ?? null) ? $cbResult['data'] : null;
        if (
            $this->processor->app->getInput()->get('cb_controller', null, 'string') != 'edit'
            && $cbRecordId
            && is_array($cbData)
            && self::integerValue($cbData['id'] ?? null) > 0
        ) {
            $return = $this->processor->app->getInput()->getString('return', '');
            if ($return) {
                $return = bf_b64dec($return);
                if (Uri::isInternal($return)) {
                    $this->processor->app->redirect($return);
                }
            }

            if (self::booleanValue($cbData['force_login'] ?? false)) {
                $is15 = false;

                $identity = $this->processor->app->getIdentity()
                    ?? throw new \RuntimeException('The current user is not loaded.');
                if (!$identity->id) {
                    $this->processor->app->redirect(Route::_(
                        'index.php?option=com_users&view=login&Itemid='
                            . $this->processor->app->getInput()->getInt('Itemid', 0),
                        false
                    ));
                } else {
                    $this->processor->app->redirect(Route::_(
                        'index.php?option=com_users&view=profile&Itemid='
                            . $this->processor->app->getInput()->getInt('Itemid', 0),
                        false
                    ));
                }
            } elseif (trim(self::stringValue($cbData['force_url'] ?? null)) !== '') {
                $this->processor->app->redirect(trim(self::stringValue($cbData['force_url'] ?? null)));
            }

            $this->processor->app->enqueueMessage(Text::_('COM_CONTENTBUILDERNG_SAVED'), 'success');
            $this->processor->app->redirect(Route::_(
                'index.php?option=com_contentbuilderng&task=details.display&Itemid='
                    . $this->processor->app->getInput()->getInt('Itemid', 0)
                    . '&backtolist=' . $this->processor->app->getInput()->getInt('backtolist', 0)
                    . '&id=' . self::integerValue($cbData['id'] ?? null)
                    . '&record_id=' . self::integerValue($cbRecordId)
                    . '&limitstart=' . $this->processor->app->getInput()->getInt('limitstart', 0)
                    . '&filter_order=' . self::stringValue($this->processor->app->getInput()->getCmd('filter_order', '')),
                false
            ));
        }

        if (!$paymentAction) {
            if (defined('CRBCBF_INLINE')) {
                return;
            }

            if (!defined('VMBFCF_RUNNING')) {
                $ob = 0;
                while (ob_get_level() > 0 && $ob <= 32) {
                    ob_end_clean();
                    $ob++;
                }
                ob_start();
                echo '<!DOCTYPE html>
                    <html>
                    <head></head>
                    <body>';
            }

            if ($message == '') {
                $message = $this->processor->message;
            } else {
                if ($this->processor->message != '') {
                    $message .= ":" . nl() . $this->processor->message;
                }
            } // if

            if (!$this->processor->inline) {
                $url = ($this->processor->inframe)
                    ? $ff_mossite . '/index.php?format=html&tmpl=component'
                    : '';
                echo '<form name="ff_submitform" action="' . $url . '" method="post">' . nl();
            } // if

            echo indentc(1) . '<input type="hidden" name="ff_form" value="'
                . htmlentities((string) $this->processor->form, ENT_QUOTES, 'UTF-8') . '"/>' . nl();
            if ($this->processor->target > 1) {
                echo indentc(1) . '<input type="hidden" name="ff_target" value="'
                    . htmlentities((string) $this->processor->target, ENT_QUOTES, 'UTF-8') . '"/>' . nl();
            }
            if ($this->processor->inframe) {
                echo indentc(1) . '<input type="hidden" name="ff_frame" value="1"/>' . nl();
            }
            if ($this->processor->border) {
                echo indentc(1) . '<input type="hidden" name="ff_border" value="1"/>' . nl();
            }
            if ($this->processor->page != 1) {
                indentc(1) . '<input type="hidden" name="ff_page" value="'
                    . htmlentities((string) $this->processor->page, ENT_QUOTES, 'UTF-8') . '"/>' . nl();
            }
            if ($this->processor->align != 1) {
                echo indentc(1) . '<input type="hidden" name="ff_align" value="'
                    . htmlentities((string) $this->processor->align, ENT_QUOTES, 'UTF-8') . '"/>' . nl();
            }
            if ($this->processor->top != 0) {
                echo indentc(1) . '<input type="hidden" name="ff_top" value="'
                    . htmlentities((string) $this->processor->top, ENT_QUOTES, 'UTF-8') . '"/>' . nl();
            }
            reset($ff_otherparams);
            foreach ($ff_otherparams as $prop => $val) {
                echo indentc(1) . '<input type="hidden" name="'
                    . htmlentities((string) $prop, ENT_QUOTES, 'UTF-8') . '" value="'
                    . htmlentities((string) $val, ENT_QUOTES, 'UTF-8') . '"/>' . nl();
            }

            echo indentc(1) . '<input type="hidden" name="ff_contentid" value="'
                . $this->processor->app->getInput()->getInt('ff_contentid', 0) . '"/>' . nl() .
                indentc(1) . '<input type="hidden" name="ff_applic" value="'
                    . $this->processor->app->getInput()->getWord('ff_applic', '') . '"/>' . nl() .
                indentc(1) . '<input type="hidden" name="ff_record_id" value="'
                    . $this->processor->record_id . '"/>' . nl() .
                indentc(1) . '<input type="hidden" name="ff_module_id" value="'
                    . $this->processor->app->getInput()->getInt('ff_module_id', 0) . '"/>' . nl() .
                indentc(1) . '<input type="hidden" name="ff_status" value="'
                    . htmlentities((string) $this->processor->status, ENT_QUOTES, 'UTF-8') . '"/>' . nl() .
                indentc(1) . '<input type="hidden" name="ff_message" value="'
                    . htmlentities((string) $message, ENT_QUOTES, 'UTF-8') . '"/>' . nl() .
                indentc(1) . '<input type="hidden" name="ff_form_submitted" value="1"/>' . nl();

            if ($this->processor->app->getInput()->getString('tmpl', '') == 'component') {
                echo indentc(1) . '<input type="hidden" name="tmpl" value="component"/>' . nl();
            }
            if ($this->processor->app->getInput()->getInt('cb_form_id', 0)) {
                echo indentc(1) . '<input type="hidden" name="cb_form_id" value="'
                    . $this->processor->app->getInput()->getInt('cb_form_id', 0) . '"/>' . nl();
                if ($this->processor->app->getInput()->getInt('cb_record_id', 0)) {
                    echo indentc(1) . '<input type="hidden" name="cb_record_id" value="'
                        . $this->processor->app->getInput()->getInt('cb_record_id', 0) . '"/>' . nl();
                }
                if ($this->processor->app->getInput()->getBool('cbIsNew', false)) {
                    echo indentc(1) . '<input type="hidden" name="cbIsNew" value="1"/>' . nl();
                }
            }
            if ($this->processor->app->getInput()->getString('return', '') !== '') {
                echo indentc(1) . '<input type="hidden" name="return" value="'
                    . htmlentities(
                        $this->processor->app->getInput()->getString('return', ''),
                        ENT_QUOTES,
                        'UTF-8'
                    ) . '"/>' . nl();
            }
            // TODO: turn off tracing in the options
            if ($this->processor->traceMode & _FF_TRACEMODE_DIRECT) {
                $this->processor->dumpTrace();
                ob_end_flush();
                echo '</pre>';
            } else {
                ob_end_flush();
                $this->processor->dumpTrace();
            } // if
            restore_error_handler();

            if (!$this->processor->inline) {
                echo '</form>' . nl() .
                    '<script type="text/javascript">' . nl() .
                    indentc(1) . '<!--' . nl() .
                    indentc(2) . 'document.ff_submitform.submit();' . nl() .
                    indentc(1) . '// -->' . nl() .
                    '</script>' . nl();
            } // if

            if (!defined('VMBFCF_RUNNING')) {
                // The trace output above already flushed and closed the buffer
                // opened for this page: send a buffer only if one is open again.
                if (ob_get_level() > 0) {
                    echo ob_get_clean();
                }

                echo '</body>
                      </html>';
            }
        }

        $this->processor->app->getSession()->remove(
            'ff_editable_overridePlg'
            . $this->processor->app->getInput()->getInt('ff_contentid', 0)
            . $this->processor->form_id
        );
        $this->processor->app->getSession()->remove(
            'ff_editablePlg'
            . $this->processor->app->getInput()->getInt('ff_contentid', 0)
            . $this->processor->form_id
        );
        $this->processor->app->getSession()->set(
            'ff_editableMod'
            . $this->processor->app->getInput()->getInt('ff_module_id', 0)
            . $this->processor->form_id,
            0
        );
        $this->processor->app->getSession()->set(
            'ff_editable_overrideMod'
            . $this->processor->app->getInput()->getInt('ff_module_id', 0)
            . $this->processor->form_id,
            0
        );

        if (!defined('VMBFCF_RUNNING')) {
            exit;
        }
    }

    private function stripeAmount(): StripeAmount
    {
        return new StripeAmount();
    }

    private static function booleanValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return $value !== 0;
        }

        return is_string($value) && $value !== '' && $value !== '0';
    }

    /** @return array<mixed> */
    private function stripeFieldValue(string $field): array
    {
        $value = $this->processor->app->getInput()->get('ff_nm_' . $field, [], 'array');

        return is_array($value) ? $value : [];
    }

    /** @return list<array<string, mixed>> */
    private function formElements(): array
    {
        $areas = json_decode((string) $this->processor->formrow->template_areas, true);
        $elements = [];

        foreach (is_array($areas) ? $areas : [] as $area) {
            if (!is_array($area) || !is_array($area['elements'] ?? null)) {
                continue;
            }

            foreach ($area['elements'] as $element) {
                if (!is_array($element)) {
                    continue;
                }

                $normalized = [];
                foreach ($element as $key => $value) {
                    if (is_string($key)) {
                        $normalized[$key] = $value;
                    }
                }
                $elements[] = $normalized;
            }
        }

        return $elements;
    }

    /** Whether a list field offers the value: a free field offers anything. */
    private function stripeValueIsOffered(string $field): bool
    {
        foreach ($this->formElements() as $element) {
            if (
                ($element['name'] ?? '') === $field
                && in_array($element['internalType'] ?? '', ['bfSelect', 'bfRadioGroup'], true)
            ) {
                return $this->stripeAmount()->isListed($this->stripeFieldValue($field), self::stringValue($element['data2'] ?? null));
            }
        }

        return true;
    }

    /** @param array<mixed> $options */
    private function stripeFieldAmount(array $options): ?int
    {
        $field = trim(self::stringValue($options['amountField'] ?? null));

        if ($field === '' || !$this->stripeValueIsOffered($field)) {
            return null;
        }

        return $this->stripeAmount()->toMinorUnits($this->stripeFieldValue($field), $this->stripeAmount()->currency($options));
    }

    /**
     * The PayPal choice the payer made, null when the form has none. The choice
     * must be one the list field offers: the browser cannot set its own price.
     *
     * @return array<string, ?string>|null
     */
    private function payPalSelection(PayPalPayment $payPal): ?array
    {
        foreach (PayPalPayment::SELECT_FIELDS as $field) {
            $posted = $this->stripeFieldValue($field);

            if ($posted === []) {
                continue;
            }

            $value = self::stringValue(reset($posted));

            return $this->payPalChoiceIsOffered($field, $posted) ? $payPal->fromSelection($value) : null;
        }

        return null;
    }

    /** @param mixed $posted */
    private function payPalChoiceIsOffered(string $field, $posted): bool
    {
        foreach ($this->formElements() as $element) {
            if (
                ($element['name'] ?? '') === $field
                && in_array($element['internalType'] ?? '', ['bfSelect', 'bfRadioGroup'], true)
            ) {
                return $this->stripeAmount()->isListed($posted, self::stringValue($element['data2'] ?? null));
            }
        }

        return false;
    }

    /** A PayPal payment whose choice is not valid, or not one the form offers. */
    private function payPalSelectionIsRefused(): bool
    {
        if ($this->processor->app->getInput()->getString('ff_payment_method', '') !== 'PayPal') {
            return false;
        }

        $payPal = new PayPalPayment();

        foreach (PayPalPayment::SELECT_FIELDS as $field) {
            $posted = $this->stripeFieldValue($field);

            if ($posted !== []) {
                return !$this->payPalChoiceIsOffered($field, $posted)
                    || $payPal->fromSelection(self::stringValue(reset($posted))) === null;
            }
        }

        return false;
    }

    /** A Stripe payment whose amount is not valid, or not one the form offers. */
    private function stripeFieldAmountIsRefused(): bool
    {
        if ($this->processor->app->getInput()->getString('ff_payment_method', '') !== 'Stripe') {
            return false;
        }

        foreach ($this->formElements() as $element) {
            // The first Stripe element is the one the payment uses.
            if (($element['internalType'] ?? '') === 'bfStripe') {
                $options = (array) ($element['options'] ?? []);

                return $this->stripeAmount()->comesFromField($options)
                    ? $this->stripeFieldAmount($options) === null
                    : $this->stripeFieldValue('bfPaymentSelect') !== [] && !$this->stripeValueIsOffered('bfPaymentSelect');
            }
        }

        return false;
    }

    private function registerSubmissionArtifact(string $localFile): void
    {
        if (is_file($localFile) && is_readable($localFile)) {
            $this->submissionArtifacts[] = [
                'path' => $localFile,
                'name' => basename($localFile),
            ];
        }
    }

    private function uploadTimestampFormatter(): SubmissionTimestampFormatter
    {
        return $this->uploadTimestampFormatterService ??= new SubmissionTimestampFormatter();
    }

    /**
     * @param mixed $value
     * @return string
     */
    public function removeDangerousHtml($value)
    {
        return $this->htmlSanitizer()->sanitize(self::stringValue($value));
    }

    private static function stringValue(mixed $value, string $default = ''): string
    {
        if (is_string($value)) {
            return $value;
        }

        return is_int($value) || is_float($value) || is_bool($value) ? (string) $value : $default;
    }

    private static function integerValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        return is_string($value) && is_numeric($value) ? (int) $value : 0;
    }

    private function uploadRuntime(): UploadRuntime
    {
        return $this->uploadRuntimeService ??= new UploadRuntime($this->processor->app->getInput());
    }

    private function htmlSanitizer(): HtmlSanitizer
    {
        return $this->htmlSanitizerService ??= new HtmlSanitizer();
    }

    // submit
}
