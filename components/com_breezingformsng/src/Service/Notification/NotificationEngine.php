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

namespace Vcmb\Component\BreezingformsNG\Site\Service\Notification;

\defined('_JEXEC') or die;

use HTML_facileFormsProcessor;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Event;
use Joomla\Event\EventInterface;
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
use Joomla\CMS\Log\Log;
use Vcmb\Component\BreezingformsNG\Site\Service\Export\ExportEngine;
use Vcmb\Component\BreezingformsNG\Site\Service\QuickMode\TranslationResolver;
use Vcmb\Component\BreezingformsNG\Site\Service\Runtime\SubmissionTimestampFormatter;
use CB\Component\Contentbuilderng\Administrator\Helper\ContentbuilderngHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
use CB\Component\Contentbuilderng\Administrator\Service\ArticleService;
use CB\Component\Contentbuilderng\Administrator\Service\ListSupportService;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Admin/mailback notifications and translations.
 */
final class NotificationEngine
{
    private ?TranslationResolver $quickModeTranslationResolverService = null;
    private ?SubmissionTimestampFormatter $notificationTimestampFormatterService = null;
    private ?MailTemplateResolver $mailTemplateResolverService = null;

    public function __construct(
        private readonly HTML_facileFormsProcessor $processor,
        private readonly ExportEngine $exportEngine
    )
    {
    }

    /**
     * @return null|void
     */
    function sendEmailNotification()
    {
        global $ff_config;

        if ($this->processor->dying)
            return;


        $from = $this->processor->formrow->alt_mailfrom != '' ? $this->processor->formrow->alt_mailfrom : $this->processor->app->get('mailfrom');
        $fromname = $this->processor->formrow->alt_fromname != '' ? $this->processor->formrow->alt_fromname : $this->processor->app->get('fromname');
        if ($this->processor->formrow->emailntf == 2)
            $recipient = $this->processor->formrow->emailadr;
        else
            $recipient = $ff_config->emailadr;

        $parsedRecipients = NotificationRecipients::parse((string) $recipient);
        $cleaned_recipients = $parsedRecipients['recipients'];
        $alt_sender = $parsedRecipients['sender'];

        /*
          $customSender = false;
          $sender = $this->processor->app->getInput()->get('mailbackSender', array(), 'string');

          for ($i = 0; $i < $this->processor->rowcount; $i++) {
          $row = $this->processor->rows[$i];
          $mb = (array) $this->processor->app->getInput()->get('ff_nm_' . $row->name, [], 'string');
          if ($row->mailback == 1) {
          $mbCnt = count($mb);
          for ($x = 0; $x < $mbCnt; $x++) {
          if (isset($mb[$x]) && trim($mb[$x]) != '' && bf_is_email(trim($mb[$x]))) {

          if (isset($sender[$row->name]) && !$customSender) {
          $alt_sender = trim($mb[$x]);
          $customSender = true;
          }
          }
          }
          }
          } */

        $recipients = $cleaned_recipients;
        $recipientsSize = count($recipients);

        if ($recipientsSize === 0) {
            // No recipient is set (the form uses the default address and the configuration has none): the
            // submission is kept and nothing is sent; mailing a placeholder would fail every submission.
            Log::add('The administrator notification of form ' . (int) $this->processor->form
                . ' has no recipient.', Log::WARNING, 'com_breezingformsng');

            return;
        }

        // dynamic receipients
        $all_recipients = array();
        for ($i = 0; $i < $recipientsSize; $i++) {
            if (bf_startsWith(trim($recipients[$i]), '{') && bf_endsWith(trim($recipients[$i]), '}')) {
                $from_ = trim($recipients[$i]);
                $from_ = trim($from_, '{}');
                $froms = explode(':', $from_);
                $field = $froms[0];

                if (count($this->processor->maildata ?? [])) {
                    foreach ($this->processor->maildata ?? [] as $DATA) {
                        $dataName = $DATA[_FF_DATA_NAME] ?? null;
                        $dataValue = $DATA[_FF_DATA_VALUE] ?? null;
                        if (!is_string($dataName) || !is_string($dataValue)) {
                            continue;
                        }

                        if (strtolower($dataName) == strtolower($field)) {
                            if (isset($froms[1])) {
                                $valuepairs = explode(',', $froms[1]);
                                foreach ($valuepairs as $valuepair) {
                                    $keyval = explode('>', trim($valuepair));
                                    $key = trim($keyval[0]);
                                    if (isset($keyval[1])) {
                                        $value = trim($keyval[1]);
                                        $value_exploded = explode("|", $value);

                                        if ($DATA[_FF_DATA_TYPE] == 'Checkbox Group') {

                                            $data_value = explode(', ', strtolower($dataValue));

                                            if (in_array(strtolower($key), $data_value)) {
                                                foreach ($value_exploded as $value2) {
                                                    $all_recipients[] = trim($value2);
                                                    unset($recipients[$i]);
                                                }
                                            }
                                        } else {

                                            if (strtolower($key) == strtolower($dataValue)) {
                                                foreach ($value_exploded as $value2) {
                                                    $all_recipients[] = trim($value2);
                                                    unset($recipients[$i]);
                                                }
                                                break;
                                            }
                                        }
                                    }
                                }
                            } else {
                                $all_recipients[] = $dataValue;
                                unset($recipients[$i]);
                            }
                            break;
                        }
                    }
                }
            }
        }

        if (count($all_recipients)) {
            $recipients = array_merge($all_recipients, $recipients);
            $recipientsSize = count($recipients);
        }

        $subject = Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMRECRECEIVED');
        if ($this->processor->formrow->custom_mail_subject != '') {
            $subject = (string) $this->processor->formrow->custom_mail_subject;
        }
        $body = '';
        $isHtml = false;

        $user = $this->processor->app->getIdentity()
            ?? throw new \RuntimeException('The current user is not loaded.');

        if ($this->processor->formrow->email_type == 0) {

            $template = $this->mailTemplateResolver()->resolve(
                JPATH_SITE . '/media/breezingforms/mailtpl',
                (string) $this->processor->formrow->name,
                '',
                'mailtpl'
            );
            $tplFile = $template['file'];
            $foundTpl = $tplFile !== '';
            $isHtml = $template['isHtml'];

            if ($foundTpl) {

                $NL = nl();

                $PROCESS_RECORDSAVEDID = '';
                $RECORD_ID = '';

                if ($this->processor->record_id != '') {
                    $PROCESS_RECORDSAVEDID = Text::_('COM_BREEZINGFORMSNG_PROCESS_RECORDSAVEDID');
                    $RECORD_ID = $this->processor->record_id;
                }

                $PROCESS_FORMID = Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMID');
                $FORM = $this->processor->form;

                $PROCESS_FORMTITLE = Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMTITLE');
                $TITLE = $this->processor->formrow->title;

                $PROCESS_FORMNAME = Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMNAME');
                $NAME = $this->processor->formrow->name;

                $PROCESS_SUBMITTEDAT = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTEDAT');

                $SUBMITTED = $this->formattedNotificationTimestamp();

                $PROCESS_SUBMITTERIP = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERIP');
                $IP = $this->processor->ip;

                $PROCESS_PROVIDER = Text::_('COM_BREEZINGFORMSNG_PROCESS_PROVIDER');
                $PROVIDER = $this->processor->provider;

                $PROCESS_BROWSER = Text::_('COM_BREEZINGFORMSNG_PROCESS_BROWSER');
                $BROWSER = $this->processor->browser;

                $PROCESS_OPSYS = Text::_('COM_BREEZINGFORMSNG_PROCESS_OPSYS');
                $OPSYS = $this->processor->opsys;

                $PROCESS_SUBMITTERID = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERID');
                $SUBMITTERID = 0;

                $PROCESS_SUBMITTERUSERNAME = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERUSERNAME');
                $SUBMITTERUSERNAME = '-';

                $PROCESS_SUBMITTERFULLNAME = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERFULLNAME');
                $SUBMITTERFULLNAME = '-';

                if ($user->get('id', 0) > 0) {
                    $SUBMITTERID = $user->get('id', 0);
                    $SUBMITTERUSERNAME = $user->get('username', '');
                    $SUBMITTERFULLNAME = $user->get('name', '');
                }

                $MAILDATA = array();
                if (count($this->processor->maildata ?? [])) {
                    foreach ($this->processor->maildata ?? [] as $DATA) {
                        $subject = str_replace('{' . Cast::string($DATA[_FF_DATA_NAME]) . ':label}', strip_tags(Cast::string($DATA[_FF_DATA_TITLE])), $subject);
                        $subject = str_replace('{' . Cast::string($DATA[_FF_DATA_NAME]) . ':title}', strip_tags(Cast::string($DATA[_FF_DATA_TITLE])), $subject);
                        $subject = str_replace('{' . Cast::string($DATA[_FF_DATA_NAME]) . ':value}', Cast::string($DATA[_FF_DATA_VALUE]), $subject);
                        $subject = str_replace('{' . Cast::string($DATA[_FF_DATA_NAME]) . '}', Cast::string($DATA[_FF_DATA_VALUE]), $subject);
                        $MAILDATA[] = $DATA;
                    }
                }

                ob_start();
                include($tplFile);
                $body = ob_get_contents();
                ob_end_clean();
            } else {
                // fallback if no template exists

                $submitted = $this->formattedNotificationTimestamp();

                if ($this->processor->record_id != '')
                    $body .= Text::_('COM_BREEZINGFORMSNG_PROCESS_RECORDSAVEDID') . " " . $this->processor->record_id . nl() . nl();
                $body .= Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMID') . ": " . Cast::string($this->processor->form) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMTITLE') . ": " . Cast::string($this->processor->formrow->title) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMNAME') . ": " . Cast::string($this->processor->formrow->name) . nl() . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTEDAT') . ": " . Cast::string($submitted) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERIP') . ": " . Cast::string($this->processor->ip) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERID') . ": " . Cast::string($user->get('id', 0)) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERUSERNAME') . ": " . Cast::string($user->get('username', '')) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERFULLNAME') . ": " . Cast::string($user->get('name', '')) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_PROVIDER') . ": " . Cast::string($this->processor->provider) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_BROWSER') . ": " . Cast::string($this->processor->browser) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_OPSYS') . ": " . Cast::string($this->processor->opsys) . nl() . nl();
                if (count($this->processor->maildata ?? [])) {
                    foreach ($this->processor->maildata ?? [] as $data) {
                        $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':label}', strip_tags(Cast::string($data[_FF_DATA_TITLE])), $subject);
                        $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':title}', strip_tags(Cast::string($data[_FF_DATA_TITLE])), $subject);
                        $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':value}', Cast::string($data[_FF_DATA_VALUE]), $subject);
                        $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . '}', Cast::string($data[_FF_DATA_VALUE]), $subject);
                        $body .= strip_tags(Cast::string($data[_FF_DATA_TITLE])) . ": " . Cast::string($data[_FF_DATA_VALUE]) . nl();
                    }
                }
            }
        } else {

            $body = (string) $this->processor->formrow->email_custom_template;

            $RECORD_ID = '';
            if ($this->processor->record_id != '') {
                $RECORD_ID = (string) $this->processor->record_id;
            }

            $FORM = (string) $this->processor->form;
            $TITLE = (string) $this->processor->formrow->title;
            $FORMNAME = (string) $this->processor->formrow->name;
            $SUBMITTED = $this->formattedNotificationTimestamp();

            $IP = $this->processor->ip ?? '';
            $PROVIDER = $this->processor->provider ?? '';
            $BROWSER = $this->processor->browser ?? '';
            $OPSYS = $this->processor->opsys ?? '';
            $SUBMITTERID = '0';
            $SUBMITTERUSERNAME = '-';
            $SUBMITTERFULLNAME = '-';
            if ($user->get('id', 0) > 0) {
                $SUBMITTERID = Cast::string($user->get('id', 0));
                $SUBMITTERUSERNAME = $user->get('username', '');
                $SUBMITTERFULLNAME = $user->get('name', '');
            }

            $body = str_replace('{BF_RECORD_ID:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_RECORDSAVEDID'), $body);
            $body = str_replace('{BF_RECORD_ID:value}', MailTemplateValue::escape((string) $RECORD_ID, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_FORM_ID:label}', Text::_('Form ID'), $body);
            $body = str_replace('{BF_FORM_ID:value}', MailTemplateValue::escape((string) $this->processor->form_id, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_FORM:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMID'), $body);
            $body = str_replace('{BF_FORM:value}', MailTemplateValue::escape((string) $FORM, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_TITLE:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMTITLE'), $body);
            $body = str_replace('{BF_TITLE:value}', MailTemplateValue::escape((string) $TITLE, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_FORMNAME:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMNAME'), $body);
            $body = str_replace('{BF_FORMNAME:value}', MailTemplateValue::escape((string) $FORMNAME, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_SUBMITTED:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTEDAT'), $body);
            $body = str_replace('{BF_SUBMITTED:value}', MailTemplateValue::escape((string) $SUBMITTED, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_IP:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERIP'), $body);
            $body = str_replace('{BF_IP:value}', MailTemplateValue::escape((string) $IP, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_PROVIDER:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_PROVIDER'), $body);
            $body = str_replace('{BF_PROVIDER:value}', MailTemplateValue::escape((string) $PROVIDER, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_BROWSER:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_BROWSER'), $body);
            $body = str_replace('{BF_BROWSER:value}', MailTemplateValue::escape((string) $BROWSER, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_OPSYS:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_OPSYS'), $body);
            $body = str_replace('{BF_OPSYS:value}', MailTemplateValue::escape((string) $OPSYS, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_SUBMITTERID:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERID'), $body);
            $body = str_replace('{BF_SUBMITTERID:value}', MailTemplateValue::escape((string) $SUBMITTERID, (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_SUBMITTERUSERNAME:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERUSERNAME'), $body);
            $body = str_replace('{BF_SUBMITTERUSERNAME:value}', MailTemplateValue::escape(Cast::string($SUBMITTERUSERNAME), (bool) $this->processor->formrow->email_custom_html), $body);

            $body = str_replace('{BF_SUBMITTERFULLNAME:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERFULLNAME'), $body);
            $body = str_replace('{BF_SUBMITTERFULLNAME:value}', MailTemplateValue::escape(Cast::string($SUBMITTERFULLNAME), (bool) $this->processor->formrow->email_custom_html), $body);

            if (count($this->processor->savedata ?? [])) {
                foreach ($this->processor->savedata ?? [] as $data) {

                    $regex = "/([\{]hide " . Cast::string($data[_FF_DATA_NAME]) . "[\}])(.*)([\{][\/]hide[\}])/isU";

                    if ($data[_FF_DATA_VALUE] == '') {
                        $body = preg_replace($regex, "", $body) ?? '';
                    } else {
                        $body = preg_replace($regex, '$2', $body) ?? '';
                    }

                    if ($data[_FF_DATA_VALUE] == '') {
                        $subject = preg_replace($regex, "", $subject) ?? '';
                    } else {
                        $subject = preg_replace($regex, '$2', $subject) ?? '';
                    }
                }
            }

            if (count($this->processor->maildata ?? [])) {
                foreach ($this->processor->maildata ?? [] as $data) {

                    $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':label}', strip_tags(Cast::string($data[_FF_DATA_TITLE])), $subject);
                    $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':title}', strip_tags(Cast::string($data[_FF_DATA_TITLE])), $subject);
                    $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':value}', Cast::string($data[_FF_DATA_VALUE]), $subject);
                    $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . '}', Cast::string($data[_FF_DATA_VALUE]), $subject);
                    $body = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':label}', strip_tags(Cast::string($data[_FF_DATA_TITLE])), $body);
                    $body = MailTemplateValue::replace(
                        $body,
                        Cast::string($data[_FF_DATA_NAME]),
                        Cast::string($data[_FF_DATA_VALUE]),
                        (bool) $this->processor->formrow->email_custom_html
                    );
                }
            }

            $body = preg_replace("/{([a-zA-Z0-9_\-])*:(label|value)}/", '', $body) ?? '';

            if ($this->processor->formrow->email_custom_html) {
                $isHtml = true;
            }
        }

        $attachment = NULL;
        if ($this->processor->formrow->emailxml > 0 && $this->processor->formrow->emailxml < 3) {
            $attachment = $this->exportEngine->expxml();
            if ($this->processor->status != _FF_STATUS_OK)
                return;
        } else if ($this->processor->formrow->emailxml == 3) {
            $attachment = $this->exportEngine->expcsv();
            if ($this->processor->status != _FF_STATUS_OK)
                return;
        } else if ($this->processor->formrow->emailxml == 4) {
            $attachment = $this->exportEngine->exppdf();
            if ($this->processor->status != _FF_STATUS_OK)
                return;
        }

        $sender = (array) $this->processor->app->getInput()->get('mailbackSender', array(), 'string');
        for ($i = 0; $i < $this->processor->rowcount; $i++) {
            $row = ($this->processor->rows ?? [])[$i];
            $mb = (array) $this->processor->app->getInput()->get('ff_nm_' . $row->name, [], 'string');
            if ($row->mailback == 1) {
                $mbCnt = count($mb);
                for ($x = 0; $x < $mbCnt; $x++) {
                    if (isset($mb[$x]) && trim(Cast::string($mb[$x])) != '' && bf_is_email(trim(Cast::string($mb[$x])))) {
                        if (isset($sender[Cast::string($row->name)])) {
                            $from = trim(Cast::string($mb[$x]));
                            //$fromname = trim($mb[$x]);
                            break;
                        }
                    }
                }
            }
        }

        // dynamic mailfroms

        if (bf_startsWith(trim(Cast::string($from)), '{') && bf_endsWith(trim(Cast::string($from)), '}')) {
            $from_ = trim(Cast::string($from));
            $from_ = trim(Cast::string($from_), '{}');
            $froms = explode(':', $from_);
            $field = $froms[0];
            if (count($this->processor->maildata ?? [])) {
                foreach ($this->processor->maildata ?? [] as $DATA) {
                    if (strtolower(Cast::string($DATA[_FF_DATA_NAME])) == strtolower(Cast::string($field))) {
                        if (isset($froms[1])) {
                            $valuepairs = explode(',', $froms[1]);
                            foreach ($valuepairs as $valuepair) {
                                $keyval = explode('>', trim($valuepair));
                                $key = trim($keyval[0]);
                                if (isset($keyval[1])) {
                                    $value = trim($keyval[1]);

                                    if ($DATA[_FF_DATA_TYPE] == 'Checkbox Group') {

                                        $data_value = explode(', ', strtolower(Cast::string($DATA[_FF_DATA_VALUE])));

                                        if (in_array(strtolower($key), $data_value)) {
                                            $from = $value;
                                        }
                                    } else {

                                        if (
                                            strtolower(Cast::string($key))
                                            == strtolower(Cast::string($DATA[_FF_DATA_VALUE]))
                                        ) {
                                            $from = $value;
                                            break;
                                        }
                                    }
                                }
                            }
                        } else {
                            $from = $DATA[_FF_DATA_VALUE];
                        }
                        break;
                    }
                }
            }
        }

        if (bf_startsWith(trim(Cast::string($fromname)), '{') && bf_endsWith(trim(Cast::string($fromname)), '}')) {
            $fromname_ = trim(Cast::string($fromname));
            $fromname_ = trim(Cast::string($fromname_), '{}');
            $froms = explode(':', $fromname_);
            $field = $froms[0];
            if (count($this->processor->maildata ?? [])) {
                foreach ($this->processor->maildata ?? [] as $DATA) {
                    if (strtolower(Cast::string($DATA[_FF_DATA_NAME])) == strtolower(Cast::string($field))) {

                        if (isset($froms[1])) {
                            $valuepairs = explode(',', $froms[1]);
                            foreach ($valuepairs as $valuepair) {
                                $keyval = explode('>', trim($valuepair));
                                $key = trim($keyval[0]);
                                if (isset($keyval[1])) {
                                    $value = trim($keyval[1]);

                                    if ($DATA[_FF_DATA_TYPE] == 'Checkbox Group') {

                                        $data_value = explode(', ', strtolower(Cast::string($DATA[_FF_DATA_VALUE])));

                                        if (
                                            strtolower(Cast::string($key))
                                            == strtolower(Cast::string($DATA[_FF_DATA_VALUE]))
                                        ) {
                                            $fromname = $value;
                                        }
                                    } else {
                                        if (
                                            strtolower(Cast::string($key))
                                            == strtolower(Cast::string($DATA[_FF_DATA_VALUE]))
                                        ) {
                                            $fromname = $value;
                                            break;
                                        }
                                    }
                                }
                            }
                        } else {
                            $fromname = $DATA[_FF_DATA_VALUE];
                        }
                        break;
                    }
                }
            }
        }

        /** @var list<string> $signatures */
        $signatures = array();

        $attachToAdminMail = (array) $this->processor->app->getInput()->get('attachToAdminMail', array(), 'string');
        if (count($this->processor->maildata ?? [])) {
            foreach ($this->processor->maildata ?? [] as $data) {
                if (isset($attachToAdminMail[Cast::string($data[_FF_DATA_NAME])])) {
                    if (isset($data[_FF_DATA_FILE_SERVERPATH])) {
                        $testEx = explode("\n", trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH])));
                        $cntTestEx = count($testEx);
                        if ($cntTestEx > 1) {
                            for ($ex = 0; $ex < $cntTestEx; $ex++) {

                                if (strpos(strtolower($testEx[$ex]), '{cbsite}') === 0) {
                                    $testEx[$ex] = str_replace(array('{cbsite}', '{CBSite}'), array(JPATH_SITE, JPATH_SITE), $testEx[$ex]);
                                }

                                if (strpos(strtolower($testEx[$ex]), '{site}') === 0) {
                                    $testEx[$ex] = str_replace(array('{site}', '{site}'), array(JPATH_SITE, JPATH_SITE), $testEx[$ex]);
                                }

                                if (!is_array($attachment) && $attachment != '') {
                                    $attachment = array_merge(array(trim($testEx[$ex])), array($attachment));
                                } else if (is_array($attachment)) {
                                    $attachment = array_merge(array(trim($testEx[$ex])), $attachment);
                                } else {
                                    $attachment = trim($testEx[$ex]);
                                }
                            }
                        } else {

                            if (strpos(strtolower(trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH]))), '{cbsite}') === 0) {
                                $data[_FF_DATA_FILE_SERVERPATH] = str_replace(array('{cbsite}', '{CBSite}'), array(JPATH_SITE, JPATH_SITE), trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH])));
                            }

                            if (strpos(strtolower(trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH]))), '{site}') === 0) {
                                $data[_FF_DATA_FILE_SERVERPATH] = str_replace(array('{site}', '{site}'), array(JPATH_SITE, JPATH_SITE), trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH])));
                            }

                            if (!is_array($attachment) && $attachment != '') {
                                $attachment = array_merge(array(trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH]))), array($attachment));
                            } else if (is_array($attachment)) {
                                $attachment = array_merge(array(trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH]))), $attachment);
                            } else {
                                $attachment = trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH]));
                            }
                        }
                    }
                }

                if ($data[_FF_DATA_TYPE] == 'Signature' && $this->processor->formrow->emailxml != 4) {

                    $signatures[] = JPATH_SITE . '/media/breezingforms/signatures/' . Cast::string($data[_FF_DATA_VALUE]);
                }
            }
        }

        if (is_array($attachment) && count($signatures) > 0) {

            $attachment = array_merge($attachment, $signatures);
        } else if (!is_array($attachment) && count($signatures) > 0) {
            $attachment = array_merge(array($attachment), $signatures);
        }

        if (!$this->processor->sendNotificationAfterPayment) {
            for ($i = 0; $i < $recipientsSize; $i++) {
                $this->exportEngine->sendMail($from, $fromname, $recipients[$i], $subject, $body, $attachment, $isHtml, null, null, $alt_sender);
            }
        } else {

            $this->paymentCache()->store(
                (int) $this->processor->form,
                (int) $this->processor->record_id,
                'admin',
                array(
                    'from' => $from,
                    'fromname' => $fromname,
                    'recipients' => $recipients,
                    'subject' => $subject,
                    'body' => $body,
                    'attachment' => $attachment,
                    'isHtml' => $isHtml,
                    'alt_sender' => $alt_sender
                )
            );
        }
    }

    // sendEmailNotification

    /**
     * @return string|void
     */
    function getFormTitleTranslated()
    {
        if (trim((string) $this->processor->formrow->template_code_processed) == 'QuickMode') {
            $dataObject = json_decode(bf_b64dec($this->processor->formrow->template_code), true);
            $default = ComponentHelper::getParams('com_languages')->get('site');

            if (!is_array($dataObject)) {
                return '';
            }

            $language = $this->processor->app->getLanguage()
                ?? throw new \RuntimeException('The application language is not loaded.');

            return $this->quickModeTranslationResolver()->formTitle(
                $dataObject,
                $language->getTag(),
                (string) $default
            );
        }
    }

    /**
     * @param string $field
     * @param mixed $name
     * @param mixed $res
     * @param mixed $dataObject
     * @param int $childrenLength
     *
     * @return null|void
     */
    function getFieldTranslated($field, $name, &$res, $dataObject = null, $childrenLength = 0)
    {

        if (count(LanguageHelper::getLanguages()) == 1) {
            return;
        }

        if (trim((string) $this->processor->formrow->template_code_processed) != 'QuickMode') {
            return;
        }

        if ($dataObject === null && $childrenLength == 0) {
            $dataObject = json_decode(bf_b64dec($this->processor->formrow->template_code), true);
        }

        if (!is_array($dataObject)) {
            return;
        }

        $default = ComponentHelper::getParams('com_languages')->get('site');
        $language = $this->processor->app->getLanguage()
            ?? throw new \RuntimeException('The application language is not loaded.');
        $translation = $this->quickModeTranslationResolver()->field(
            $dataObject,
            (string) $field,
            Cast::string($name),
            $language->getTag(),
            (string) $default
        );

        if ($translation !== null) {
            $res = $translation;
        }
    }

    private function paymentCache(): PaymentNotificationCache
    {
        return PaymentNotificationCache::fromTemporaryPath(Cast::string($this->processor->app->get('tmp_path')));
    }

    private function quickModeTranslationResolver(): TranslationResolver
    {
        return $this->quickModeTranslationResolverService ??= new TranslationResolver();
    }

    private function formattedNotificationTimestamp(): string
    {
        return $this->notificationTimestampFormatter()->format(
            (string) $this->processor->submitted,
            Cast::string($this->processor->app->get('offset'))
        )->submittedAt;
    }

    private function notificationTimestampFormatter(): SubmissionTimestampFormatter
    {
        return $this->notificationTimestampFormatterService ??= new SubmissionTimestampFormatter();
    }

    /**
     * @return null|void
     */
    function sendMailbackNotification()
    {
        global $ff_config;

        /** @var list<string> $signatures */
        $signatures = array();

        if ($this->processor->dying)
            return;
        $from = $this->processor->formrow->mb_alt_mailfrom != '' ? $this->processor->formrow->mb_alt_mailfrom : $this->processor->app->get('mailfrom');
        $fromname = $this->processor->formrow->mb_alt_fromname != '' ? $this->processor->formrow->mb_alt_fromname : $this->processor->app->get('fromname');

        $_senders = '';
        if ($this->processor->formrow->emailntf == 2)
            $_senders = $this->processor->formrow->emailadr;
        else
            $_senders = $ff_config->emailadr;

        $_senders = explode(';', $_senders);

        $alt_sender = '';
        foreach ($_senders as $_sender) {

            $test = explode(':', $_sender);
            if (count($test) == 2 && strtolower(trim($test[0])) == 'sender') {
                $alt_sender = trim($test[1]);
            }
        }

        $accept = (array) $this->processor->app->getInput()->get('mailbackConnectWith', array(), 'string');
        $sender = (array) $this->processor->app->getInput()->get('mailbackSender', array(), 'string');
        $attachToUserMail = (array) $this->processor->app->getInput()->get('attachToUserMail', array(), 'string');

        $mailbackfiles = array();
        $recipients = array();
        for ($i = 0; $i < $this->processor->rowcount; $i++) {
            $row = ($this->processor->rows ?? [])[$i];
            $mb = (array) $this->processor->app->getInput()->get('ff_nm_' . $row->name, [], 'string');
            if ($row->mailback == 1) {
                $mbCnt = count($mb);
                for ($x = 0; $x < $mbCnt; $x++) {
                    if (isset($mb[$x]) && trim(Cast::string($mb[$x])) != '' && bf_is_email(trim(Cast::string($mb[$x])))) {
                        $yesno = array('false', '');
                        $checked = array('');
                        $acceptKey = Cast::string($row->name);
                        if (isset($accept[$acceptKey])) {
                            $yesno = explode('_', Cast::string($accept[$acceptKey]));
                            $checked = Cast::string(
                                $this->processor->app->getInput()->get('ff_nm_' . ($yesno[1] ?? ''), '', 'string')
                            );
                        }

                        //if (isset($sender[$row->name]) && !$customSender) {
                        //    $from = trim($mb[$x]);
                        //    $fromname = trim($mb[$x]);
                        //    $customSender = true;
                        //}
                        if (!isset($accept[$acceptKey]) || ($yesno[0] == 'true' && ($checked[0] ?? '') != '')) {
                            $recipients[] = trim(Cast::string($mb[$x]));
                            if (!isset($mailbackfiles[trim(Cast::string($mb[$x]))]))
                                $mailbackfiles[trim(Cast::string($mb[$x]))] = array();
                            if (count($this->processor->maildata ?? [])) {
                                foreach ($this->processor->maildata ?? [] as $data) {
                                    if (isset($data[_FF_DATA_FILE_SERVERPATH])) {
                                        if (isset($attachToUserMail[Cast::string($data[_FF_DATA_NAME])])) {
                                            $testEx = explode("\n", trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH])));
                                            $cntTestEx = count($testEx);
                                            if ($cntTestEx > 1) {
                                                for ($ex = 0; $ex < $cntTestEx; $ex++) {

                                                    if (strpos(strtolower(trim($testEx[$ex])), '{cbsite}') === 0) {
                                                        $testEx[$ex] = str_replace(array('{cbsite}', '{CBSite}'), array(JPATH_SITE, JPATH_SITE), trim($testEx[$ex]));
                                                    }

                                                    if (strpos(strtolower(trim($testEx[$ex])), '{site}') === 0) {
                                                        $testEx[$ex] = str_replace(array('{site}', '{site}'), array(JPATH_SITE, JPATH_SITE), trim($testEx[$ex]));
                                                    }

                                                    $mailbackfiles[trim(Cast::string($mb[$x]))][] = trim(
                                                        Cast::string($testEx[$ex])
                                                    );
                                                }
                                            } else {

                                                if (strpos(strtolower(trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH]))), '{cbsite}') === 0) {
                                                    $data[_FF_DATA_FILE_SERVERPATH] = str_replace(array('{cbsite}', '{CBSite}'), array(JPATH_SITE, JPATH_SITE), trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH])));
                                                }

                                                if (strpos(strtolower(trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH]))), '{site}') === 0) {
                                                    $data[_FF_DATA_FILE_SERVERPATH] = str_replace(array('{site}', '{site}'), array(JPATH_SITE, JPATH_SITE), trim(Cast::string($data[_FF_DATA_FILE_SERVERPATH])));
                                                }

                                                $mailbackfiles[trim(Cast::string($mb[$x]))][] = trim(
                                                    Cast::string($data[_FF_DATA_FILE_SERVERPATH])
                                                );
                                            }
                                        }
                                    }
                                }
                            }
                            $mailbackFile = (new MailbackAttachmentPolicy(JPATH_SITE . '/media'))->resolve((string) $row->mailbackfile);
                            if ($mailbackFile !== null) {
                                $mailbackfiles[trim(Cast::string($mb[$x]))][] = $mailbackFile;
                            }
                        }
                    }
                }
            }
        }

        $recipientsSize = count($recipients);

        $subject = Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMRECRECEIVED');
        if ($this->processor->formrow->mb_custom_mail_subject != '') {
            $subject = (string) $this->processor->formrow->mb_custom_mail_subject;
        }

        $body = '';
        $isHtml = false;
        $filter = array();

        $areas = json_decode((string) $this->processor->formrow->template_areas, true);
        if (trim((string) $this->processor->formrow->template_code_processed) == 'QuickMode' && is_array($areas)) {
            foreach ($areas as $area) { // don't worry, size is only 1 in QM
                if (is_array($area) && is_array($area['elements'] ?? null)) {
                    foreach ($area['elements'] as $element) {
                        if (
                            is_array($element)
                            && isset($element['hideInMailback'])
                            && $element['hideInMailback']
                            && isset($element['name'])
                        ) {
                            $filter[] = $element['name'];
                        }
                    }
                }
                break; // just in case
            }
        }

        // dynamic mailfroms

        if (bf_startsWith(trim(Cast::string($from)), '{') && bf_endsWith(trim(Cast::string($from)), '}')) {
            $from_ = trim(Cast::string($from));
            $from_ = trim(Cast::string($from_), '{}');
            $froms = explode(':', $from_);
            $field = $froms[0];
            if (count($this->processor->maildata ?? [])) {
                foreach ($this->processor->maildata ?? [] as $DATA) {
                    if (!in_array($DATA[_FF_DATA_NAME], $filter)) {
                        if (strtolower(Cast::string($DATA[_FF_DATA_NAME])) == strtolower(Cast::string($field))) {
                            if (isset($froms[1])) {
                                $valuepairs = explode(',', $froms[1]);
                                foreach ($valuepairs as $valuepair) {
                                    $keyval = explode('>', trim($valuepair));
                                    $key = trim($keyval[0]);
                                    if (isset($keyval[1])) {
                                        $value = trim($keyval[1]);

                                        if ($DATA[_FF_DATA_TYPE] == 'Checkbox Group') {

                                            $data_value = explode(', ', strtolower(Cast::string($DATA[_FF_DATA_VALUE])));

                                            if (in_array(strtolower($key), $data_value)) {
                                                $from = $value;
                                            }
                                        } else {

                                            if (
                                                strtolower(Cast::string($key))
                                                == strtolower(Cast::string($DATA[_FF_DATA_VALUE]))
                                            ) {
                                                $from = $value;
                                                break;
                                            }
                                        }
                                    }
                                }
                            } else {
                                $from = $DATA[_FF_DATA_VALUE];
                            }
                            break;
                        }
                    }
                }
            }
        }

        if (bf_startsWith(trim(Cast::string($fromname)), '{') && bf_endsWith(trim(Cast::string($fromname)), '}')) {
            $fromname_ = trim(Cast::string($fromname));
            $fromname_ = trim(Cast::string($fromname_), '{}');
            $froms = explode(':', $fromname_);
            $field = $froms[0];
            if (count($this->processor->maildata ?? [])) {
                foreach ($this->processor->maildata ?? [] as $DATA) {
                    if (!in_array($DATA[_FF_DATA_NAME], $filter)) {
                        if (strtolower(Cast::string($DATA[_FF_DATA_NAME])) == strtolower(Cast::string($field))) {
                            if (isset($froms[1])) {
                                $valuepairs = explode(',', $froms[1]);
                                foreach ($valuepairs as $valuepair) {
                                    $keyval = explode('>', trim($valuepair));
                                    $key = trim($keyval[0]);
                                    if (isset($keyval[1])) {
                                        $value = trim($keyval[1]);
                                        if ($DATA[_FF_DATA_TYPE] == 'Checkbox Group') {

                                            $data_value = explode(', ', strtolower(Cast::string($DATA[_FF_DATA_VALUE])));

                                            if (in_array(strtolower($key), $data_value)) {
                                                $fromname = $value;
                                            }
                                        } else {
                                            if (
                                                strtolower(Cast::string($key))
                                                == strtolower(Cast::string($DATA[_FF_DATA_VALUE]))
                                            ) {
                                                $fromname = $value;
                                                break;
                                            }
                                        }
                                    }
                                }
                            } else {
                                $fromname = $DATA[_FF_DATA_VALUE];
                            }
                            break;
                        }
                    }
                }
            }
        }

        $user = $this->processor->app->getIdentity()
            ?? throw new \RuntimeException('The current user is not loaded.');

        if ($this->processor->formrow->mb_email_type == 0) {

            $template = $this->mailTemplateResolver()->resolve(
                JPATH_SITE . '/media/breezingforms/mailtpl',
                (string) $this->processor->formrow->name,
                '_mailback',
                'mailbacktpl'
            );
            $tplFile = $template['file'];
            $foundTpl = $tplFile !== '';
            $isHtml = $template['isHtml'];

            if ($foundTpl) {

                $NL = nl();

                $PROCESS_RECORDSAVEDID = '';
                $RECORD_ID = '';

                if ($this->processor->record_id != '') {
                    $PROCESS_RECORDSAVEDID = Text::_('COM_BREEZINGFORMSNG_PROCESS_RECORDSAVEDID');
                    $RECORD_ID = $this->processor->record_id;
                }

                $PROCESS_FORMID = Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMID');
                $FORM = $this->processor->form;

                $PROCESS_FORMTITLE = Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMTITLE');

                $form_title_translated = $this->getFormTitleTranslated();
                $TITLE = $form_title_translated != '' ? $form_title_translated : $this->processor->formrow->title;

                $PROCESS_FORMNAME = Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMNAME');
                $NAME = $this->processor->formrow->name;

                $PROCESS_SUBMITTEDAT = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTEDAT');
                $SUBMITTED = $this->formattedNotificationTimestamp();

                $PROCESS_SUBMITTERIP = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERIP');
                $IP = $this->processor->ip;

                $PROCESS_PROVIDER = Text::_('COM_BREEZINGFORMSNG_PROCESS_PROVIDER');
                $PROVIDER = $this->processor->provider;

                $PROCESS_BROWSER = Text::_('COM_BREEZINGFORMSNG_PROCESS_BROWSER');
                $BROWSER = $this->processor->browser;

                $PROCESS_OPSYS = Text::_('COM_BREEZINGFORMSNG_PROCESS_OPSYS');
                $OPSYS = $this->processor->opsys;

                $PROCESS_SUBMITTERID = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERID');
                $SUBMITTERID = 0;

                $PROCESS_SUBMITTERUSERNAME = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERUSERNAME');
                $SUBMITTERUSERNAME = '-';

                $PROCESS_SUBMITTERFULLNAME = Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERFULLNAME');
                $SUBMITTERFULLNAME = '-';

                if ($user->get('id', 0) > 0) {
                    $SUBMITTERID = $user->get('id', 0);
                    $SUBMITTERUSERNAME = $user->get('username', '');
                    $SUBMITTERFULLNAME = $user->get('name', '');
                }

                $MAILDATA = array();
                if (count($this->processor->maildata ?? [])) {
                    foreach ($this->processor->maildata ?? [] as $DATA) {
                        if (!in_array($DATA[_FF_DATA_NAME], $filter)) {
                            $trans_title = '';
                            $this->getFieldTranslated('label', $DATA[_FF_DATA_NAME], $trans_title);
                            $subject = str_replace('{' . Cast::string($DATA[_FF_DATA_NAME]) . ':label}', Cast::string($trans_title != '' ? $trans_title : strip_tags(Cast::string($DATA[_FF_DATA_TITLE]))), $subject);
                            $subject = str_replace('{' . Cast::string($DATA[_FF_DATA_NAME]) . ':title}', Cast::string($trans_title != '' ? $trans_title : strip_tags(Cast::string($DATA[_FF_DATA_TITLE]))), $subject);
                            $subject = str_replace('{' . Cast::string($DATA[_FF_DATA_NAME]) . ':value}', Cast::string($DATA[_FF_DATA_VALUE]), $subject);
                            $subject = str_replace('{' . Cast::string($DATA[_FF_DATA_NAME]) . '}', Cast::string($DATA[_FF_DATA_VALUE]), $subject);
                            $DATA[_FF_DATA_TITLE] = $trans_title != '' ? $trans_title : strip_tags(Cast::string($DATA[_FF_DATA_TITLE]));
                            $MAILDATA[] = $DATA;

                            if ($DATA[_FF_DATA_TYPE] == 'Signature' && $this->processor->formrow->mb_emailxml != 4) {

                                $signatures[] = JPATH_SITE . '/media/breezingforms/signatures/' . Cast::string($DATA[_FF_DATA_VALUE]);
                            }
                        }
                    }
                }

                ob_start();
                include($tplFile);
                $body = ob_get_contents();
                ob_end_clean();
            } else {
                // fallback if no template exists

                if ($this->processor->record_id != '')
                    $body .= Text::_('COM_BREEZINGFORMSNG_PROCESS_RECORDSAVEDID') . " " . $this->processor->record_id . nl() . nl();

                $form_title_translated = $this->getFormTitleTranslated();

                $submitted = $this->formattedNotificationTimestamp();

                $body .= Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMID') . ": " . Cast::string($this->processor->form) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMTITLE') . ": " . (Cast::string($form_title_translated != '' ? $form_title_translated : $this->processor->formrow->title)) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMNAME') . ": " . Cast::string($this->processor->formrow->name) . nl() . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTEDAT') . ": " . Cast::string($submitted) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERIP') . ": " . Cast::string($this->processor->ip) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERID') . ": " . Cast::string($user->get('id', 0)) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERUSERNAME') . ": " . Cast::string($user->get('username', '')) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERFULLNAME') . ": " . Cast::string($user->get('name', '')) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_PROVIDER') . ": " . Cast::string($this->processor->provider) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_BROWSER') . ": " . Cast::string($this->processor->browser) . nl() .
                    Text::_('COM_BREEZINGFORMSNG_PROCESS_OPSYS') . ": " . Cast::string($this->processor->opsys) . nl() . nl();
                if (count($this->processor->maildata ?? [])) {
                    foreach ($this->processor->maildata ?? [] as $data) {
                        $trans_title = '';
                        $this->getFieldTranslated('label', $data[_FF_DATA_NAME], $trans_title);
                        $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':label}', Cast::string($trans_title != '' ? $trans_title : strip_tags(Cast::string($data[_FF_DATA_TITLE]))), $subject);
                        $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':title}', Cast::string($trans_title != '' ? $trans_title : strip_tags(Cast::string($data[_FF_DATA_TITLE]))), $subject);
                        $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':value}', Cast::string($data[_FF_DATA_VALUE]), $subject);
                        $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . '}', Cast::string($data[_FF_DATA_VALUE]), $subject);
                        if (!in_array($data[_FF_DATA_NAME], $filter)) {
                            $body .= strip_tags(Cast::string($data[_FF_DATA_TITLE])) . ": " . Cast::string($data[_FF_DATA_VALUE]) . nl();
                        }

                        if ($data[_FF_DATA_TYPE] == 'Signature' && $this->processor->formrow->mb_emailxml != 4) {

                            $signatures[] = JPATH_SITE . '/media/breezingforms/signatures/' . Cast::string($data[_FF_DATA_VALUE]);
                        }
                    }
                }
            }
        } else {

            $body = (string) $this->processor->formrow->mb_email_custom_template;

            $RECORD_ID = '';
            if ($this->processor->record_id != '') {
                $RECORD_ID = (string) $this->processor->record_id;
            }

            $FORM = (string) $this->processor->form;

            $form_title_translated = $this->getFormTitleTranslated();

            $TITLE = $form_title_translated != '' ? $form_title_translated : (string) $this->processor->formrow->title;
            $FORMNAME = (string) $this->processor->formrow->name;
            $SUBMITTED = $this->formattedNotificationTimestamp();

            $IP = $this->processor->ip ?? '';
            $PROVIDER = $this->processor->provider ?? '';
            $BROWSER = $this->processor->browser ?? '';
            $OPSYS = $this->processor->opsys ?? '';
            $SUBMITTERID = '0';
            $SUBMITTERUSERNAME = '-';
            $SUBMITTERFULLNAME = '-';
            if ($user->get('id', 0) > 0) {
                $SUBMITTERID = Cast::string($user->get('id', 0));
                $SUBMITTERUSERNAME = $user->get('username', '');
                $SUBMITTERFULLNAME = $user->get('name', '');
            }

            $body = str_replace('{BF_RECORD_ID:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_RECORDSAVEDID'), $body);
            $body = str_replace('{BF_RECORD_ID:value}', MailTemplateValue::escape((string) $RECORD_ID, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_FORM_ID:label}', Text::_('Form ID'), $body);
            $body = str_replace('{BF_FORM_ID:value}', MailTemplateValue::escape((string) $this->processor->form_id, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_FORM:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMID'), $body);
            $body = str_replace('{BF_FORM:value}', MailTemplateValue::escape((string) $FORM, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_TITLE:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMTITLE'), $body);
            $body = str_replace('{BF_TITLE:value}', MailTemplateValue::escape((string) $TITLE, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_FORMNAME:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_FORMNAME'), $body);
            $body = str_replace('{BF_FORMNAME:value}', MailTemplateValue::escape((string) $FORMNAME, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_SUBMITTED:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTEDAT'), $body);
            $body = str_replace('{BF_SUBMITTED:value}', MailTemplateValue::escape((string) $SUBMITTED, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_IP:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERIP'), $body);
            $body = str_replace('{BF_IP:value}', MailTemplateValue::escape((string) $IP, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_PROVIDER:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_PROVIDER'), $body);
            $body = str_replace('{BF_PROVIDER:value}', MailTemplateValue::escape((string) $PROVIDER, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_BROWSER:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_BROWSER'), $body);
            $body = str_replace('{BF_BROWSER:value}', MailTemplateValue::escape((string) $BROWSER, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_OPSYS:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_OPSYS'), $body);
            $body = str_replace('{BF_OPSYS:value}', MailTemplateValue::escape((string) $OPSYS, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_SUBMITTERID:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERID'), $body);
            $body = str_replace('{BF_SUBMITTERID:value}', MailTemplateValue::escape((string) $SUBMITTERID, (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_SUBMITTERUSERNAME:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERUSERNAME'), $body);
            $body = str_replace('{BF_SUBMITTERUSERNAME:value}', MailTemplateValue::escape(Cast::string($SUBMITTERUSERNAME), (bool) $this->processor->formrow->mb_email_custom_html), $body);

            $body = str_replace('{BF_SUBMITTERFULLNAME:label}', Text::_('COM_BREEZINGFORMSNG_PROCESS_SUBMITTERFULLNAME'), $body);
            $body = str_replace('{BF_SUBMITTERFULLNAME:value}', MailTemplateValue::escape(Cast::string($SUBMITTERFULLNAME), (bool) $this->processor->formrow->mb_email_custom_html), $body);

            if (count($this->processor->savedata ?? [])) {
                foreach ($this->processor->savedata ?? [] as $data) {

                    $regex = "/([\{]hide " . Cast::string($data[_FF_DATA_NAME]) . "[\}])(.*)([\{][\/]hide[\}])/isU";

                    if ($data[_FF_DATA_VALUE] == '') {
                        $body = preg_replace($regex, "", $body) ?? '';
                    } else {
                        $body = preg_replace($regex, '$2', $body) ?? '';
                    }

                    if ($data[_FF_DATA_VALUE] == '') {
                        $subject = preg_replace($regex, "", $subject) ?? '';
                    } else {
                        $subject = preg_replace($regex, '$2', $subject) ?? '';
                    }
                }
            }

            if (count($this->processor->maildata ?? [])) {
                foreach ($this->processor->maildata ?? [] as $data) {

                    $trans_title = '';
                    $this->getFieldTranslated('label', $data[_FF_DATA_NAME], $trans_title);
                    $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':label}', Cast::string($trans_title != '' ? $trans_title : strip_tags(Cast::string($data[_FF_DATA_TITLE]))), $subject);
                    $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':title}', Cast::string($trans_title != '' ? $trans_title : strip_tags(Cast::string($data[_FF_DATA_TITLE]))), $subject);
                    $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':value}', Cast::string($data[_FF_DATA_VALUE]), $subject);
                    $subject = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . '}', Cast::string($data[_FF_DATA_VALUE]), $subject);
                    if (!in_array($data[_FF_DATA_NAME], $filter)) {
                        $body = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':label}', Cast::string($trans_title != '' ? $trans_title : strip_tags(Cast::string($data[_FF_DATA_TITLE]))), $body);
                        $body = MailTemplateValue::replace(
                            $body,
                            Cast::string($data[_FF_DATA_NAME]),
                            Cast::string($data[_FF_DATA_VALUE]),
                            (bool) $this->processor->formrow->mb_email_custom_html
                        );
                    } else {
                        $body = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':label}', '', $body);
                        $body = str_replace('{' . Cast::string($data[_FF_DATA_NAME]) . ':value}', '', $body);
                    }

                    if ($data[_FF_DATA_TYPE] == 'Signature' && $this->processor->formrow->mb_emailxml != 4) {

                        $signatures[] = JPATH_SITE . '/media/breezingforms/signatures/' . Cast::string($data[_FF_DATA_VALUE]);
                    }
                }
            }

            $body = preg_replace("/{([a-zA-Z0-9_\-])*:(label|value)}/", '', $body) ?? '';

            if ($this->processor->formrow->mb_email_custom_html) {
                $isHtml = true;
            }
        }

        $attachment = NULL;
        if ($this->processor->formrow->mb_emailxml > 0 && $this->processor->formrow->mb_emailxml < 3) {
            $attachment = $this->exportEngine->expxml($filter, true, true);
            if ($this->processor->status != _FF_STATUS_OK)
                return;
        } else if ($this->processor->formrow->mb_emailxml == 3) {
            $attachment = $this->exportEngine->expcsv($filter, true);
            if ($this->processor->status != _FF_STATUS_OK)
                return;
        } else if ($this->processor->formrow->mb_emailxml == 4) {
            $attachment = $this->exportEngine->exppdf($filter, true, true);
            if ($this->processor->status != _FF_STATUS_OK)
                return;
        }

        if (!$this->processor->sendNotificationAfterPayment) {
            for ($i = 0; $i < $recipientsSize; $i++) {
                if (isset($mailbackfiles[$recipients[$i]])) {
                    if (!is_array($attachment) && $attachment != '') {
                        $attachment = array_merge($mailbackfiles[$recipients[$i]], array($attachment));
                    } else if (is_array($attachment)) {
                        $attachment = array_merge($mailbackfiles[$recipients[$i]], $attachment);
                    } else {
                        $attachment = $mailbackfiles[$recipients[$i]];
                    }
                }

                if (is_array($attachment) && count($signatures) > 0) {

                    $attachment = array_merge($attachment, $signatures);
                } else if (!is_array($attachment) && count($signatures) > 0) {
                    $attachment = array_merge(array($attachment), $signatures);
                }

                $this->exportEngine->sendMail($from, $fromname, $recipients[$i], $subject, $body, $attachment, $isHtml, null, null, $alt_sender);
            }
        } else {

            for ($i = 0; $i < $recipientsSize; $i++) {
                if (isset($mailbackfiles[$recipients[$i]])) {
                    if (!is_array($attachment) && $attachment != '') {
                        $attachment = array_merge($mailbackfiles[$recipients[$i]], array($attachment));
                    } else if (is_array($attachment)) {
                        $attachment = array_merge($mailbackfiles[$recipients[$i]], $attachment);
                    } else {
                        $attachment = $mailbackfiles[$recipients[$i]];
                    }
                }
            }

            if (is_array($attachment) && count($signatures) > 0) {

                $attachment = array_merge($attachment, $signatures);
            } else if (!is_array($attachment) && count($signatures) > 0) {
                $attachment = array_merge(array($attachment), $signatures);
            }

            $this->paymentCache()->store(
                (int) $this->processor->form,
                (int) $this->processor->record_id,
                'mailback',
                array(
                    'from' => $from,
                    'fromname' => $fromname,
                    'recipients' => $recipients,
                    'subject' => $subject,
                    'body' => $body,
                    'attachment' => $attachment,
                    'isHtml' => $isHtml,
                    'alt_sender' => $alt_sender
                )
            );
        }

        $this->processor->mailbackRecipients = $recipients;
    }

    private function mailTemplateResolver(): MailTemplateResolver
    {
        return $this->mailTemplateResolverService ??= new MailTemplateResolver();
    }
}
