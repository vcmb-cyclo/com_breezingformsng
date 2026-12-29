<?php

declare(strict_types=1);

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormFactoryInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormAccessSettings;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Administrator\Model\PackageTransferModel;
use Vcmb\Component\BreezingformsNG\Site\Service\Notification\MailTemplateResolver;

/**
 * The "advanced options" settings block (General/Email/Scripts/Pieces/
 * MailChimp/Salesforce/Dropbox) of the editor (`task=quickmode.display`).
 */
final class FormsAdvancedOptionsHtml
{
    /** @return array<string, int|string> */
    public static function indicatorValues(\stdClass $form): array
    {
        $values = [];
        foreach (['script1', 'script2', 'piece1', 'piece2', 'piece3', 'piece4'] as $slot) {
            $values[$slot . 'cond'] = (int) ($form->{$slot . 'cond'} ?? 0);
            $values[$slot . 'code'] = (string) ($form->{$slot . 'code'} ?? '');
        }

        return $values;
    }

    /** @return array{visible: bool, warning: bool, details: string} */
    public static function executionIndicator(\stdClass $form, string $type): array
    {
        $slots = $type === 'P'
            ? ['piece1' => 'PIECE_BEFORE', 'piece2' => 'PIECE_AFTER', 'piece3' => 'PIECE_BEGIN_SUBMIT', 'piece4' => 'PIECE_END_SUBMIT']
            : ['script1' => 'SCRIPT_INIT', 'script2' => 'SCRIPT_SUBMITTED'];
        $visible = false;
        $warning = false;
        $details = [];
        foreach ($slots as $slot => $label) {
            $condition = (int) ($form->{$slot . 'cond'} ?? 0);
            $hidden = $condition !== 2 && trim((string) ($form->{$slot . 'code'} ?? '')) !== '';
            $states = [];
            if ($condition > 0) {
                $key = $condition === 1
                    ? ($type === 'P' ? 'LIBRARY_PIECE_ACTIVE' : 'LIBRARY_ACTIVE')
                    : ($type === 'P' ? 'CUSTOM_PIECE_ACTIVE' : 'CUSTOM_ACTIVE');
                $states[] = Text::_('COM_BREEZINGFORMSNG_QM_INDICATOR_' . $key);
            }
            if ($hidden) {
                $states[] = Text::_('COM_BREEZINGFORMSNG_QM_INDICATOR_CUSTOM_INACTIVE');
            }
            if ($states !== []) {
                $details[] = Text::_('COM_BREEZINGFORMSNG_FORMS_' . $label) . ': ' . implode('; ', $states);
            }
            $visible = $visible || $condition > 0 || $hidden;
            $warning = $warning || $hidden;
        }

        return ['visible' => $visible, 'warning' => $warning, 'details' => implode('; ', $details)];
    }

    /** Render one state badge, retaining an empty hidden span for live updates. */
    public static function executionBadge(\stdClass $form, string $type): string
    {
        $state = self::executionIndicator($form, $type);
        $id = $type === 'P' ? 'bfFormPieceBadge' : 'bfFormScriptBadge';

        return ' <span id="' . $id . '" class="bfng-tab-count' . ($state['warning'] ? ' bfng-indicator-warning' : '')
            . '" title="' . htmlspecialchars($state['details'], ENT_QUOTES, 'UTF-8') . '"'
            . ($state['visible'] ? '' : ' hidden') . '>' . $type . ($state['warning'] ? '!' : '') . '</span>';
    }

    /**
     * @return array<string, int>
     */
    public static function countEntries(\stdClass $f): array
    {
        $countConfigured = static function (array $values): int {
            return count(array_filter($values, static fn ($value): bool => $value !== null && $value !== '' && $value !== 0 && $value !== '0'));
        };

        // The Email tab holds two sets of settings, shown as two sub-tabs: the notification sent to the administrator
        // and the confirmation sent to the user. The tab counts both.
        $emailAdmin = $countConfigured([
            $f->emailntf ?? 0, $f->emailadr ?? '', $f->custom_mail_subject ?? '', $f->alt_mailfrom ?? '',
            $f->alt_fromname ?? '', $f->emailxml ?? 0, $f->email_type ?? 0,
        ]);
        $emailUser = $countConfigured([
            $f->mb_emailntf ?? 0, $f->mb_custom_mail_subject ?? '', $f->mb_alt_mailfrom ?? '',
            $f->mb_alt_fromname ?? '', $f->mb_emailxml ?? 0, $f->mb_email_type ?? 0,
        ]);

        return [
            // "General" only counts the storing of the submissions.
            'general' => $countConfigured([$f->dblog ?? 0]),
            'email' => $emailAdmin + $emailUser,
            'email-admin' => $emailAdmin,
            'email-user' => $emailUser,
            'scripts' => (int) ((int) ($f->script1cond ?? 0) > 0) + (int) ((int) ($f->script2cond ?? 0) > 0),
            'php-pieces' => (int) ((int) ($f->piece1cond ?? 0) > 0) + (int) ((int) ($f->piece2cond ?? 0) > 0)
                + (int) ((int) ($f->piece3cond ?? 0) > 0) + (int) ((int) ($f->piece4cond ?? 0) > 0),
            'mailchimp' => $countConfigured([
                $f->mailchimp_api_key ?? '', $f->mailchimp_list_id ?? '', $f->mailchimp_email_field ?? '',
                $f->mailchimp_checkbox_field ?? '', $f->mailchimp_unsubscribe_field ?? '',
                $f->mailchimp_text_html_mobile_field ?? '', $f->mailchimp_mergevars ?? '',
            ]),
            'salesforce' => $countConfigured([
                $f->salesforce_enabled ?? 0, $f->salesforce_token ?? '', $f->salesforce_username ?? '',
                $f->salesforce_type ?? '', $f->salesforce_fields ?? '',
            ]),
            'dropbox' => $countConfigured([
                $f->dropbox_email ?? '', $f->dropbox_password ?? '', $f->dropbox_folder ?? '',
                $f->dropbox_submission_enabled ?? 0,
            ]),
        ];
    }

    /**
     * @param array<int, \stdClass> $list
     */
    public static function bfSel(array $list, string $name, int $current, string $extra = ''): string
    {
        $out = '<select class="form-select" data-bf-library name="' . htmlspecialchars($name) . '" ' . $extra . '>';
        $out .= '<option value="0">' . htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_FORMS_NONE')) . '</option>';
        foreach ($list as $item) {
            $sel  = (int) $item->id === (int) $current ? ' selected' : '';
            $out .= '<option value="' . (int) $item->id . '"' . $sel
                . ' data-bf-description="' . htmlspecialchars((string) ($item->description ?? '')) . '"'
                . self::libraryKeyAttributes($item) . '>'
                . htmlspecialchars(self::libraryTitle($item)) . '</option>';
        }
        $out .= '</select>';

        return $out;
    }

    /** The title says what the function does; without a distinct title, "package::name" leads. */
    public static function libraryTitle(\stdClass $item): string
    {
        $title = trim((string) ($item->title ?? ''));

        return $title === '' || $title === (string) ($item->name ?? '') ? (string) $item->text : $title;
    }

    /**
     * "package::name" tells which function it is: second line of the entry (shown under the
     * title) and searchable. Nothing when the title is already that name.
     */
    private static function libraryKeyAttributes(\stdClass $item): string
    {
        if (self::libraryTitle($item) === (string) $item->text) {
            return '';
        }

        return ' data-label-description="' . htmlspecialchars(htmlspecialchars((string) $item->text)) . '"'
            . ' data-custom-properties="' . htmlspecialchars((string) json_encode(['key' => (string) $item->text])) . '"';
    }

    /**
     * Library pieces the form keeps by id and that are no longer in their
     * list (deleted, reimported, unpublished or of another type): they are
     * not run.
     *
     * @param array<int, array<int, \stdClass>> $piecesByIndex pieces offered for piece1 to piece4
     * @return array<int, int> missing piece id (0 when none is chosen), by piece index
     */
    public static function missingPieces(\stdClass $f, array $piecesByIndex): array
    {
        $missing = [];

        foreach ($piecesByIndex as $index => $pieces) {
            $pieceId = (int) ($f->{'piece' . $index . 'id'} ?? 0);
            $listedIds = array_map(static fn (object $piece): int => (int) $piece->id, $pieces);

            if ((int) ($f->{'piece' . $index . 'cond'} ?? 0) === 1 && !in_array($pieceId, $listedIds, true)) {
                $missing[$index] = $pieceId;
            }
        }

        return $missing;
    }

    /** Return the stored library reference so stale selections remain identifiable. */
    public static function missingPieceLabel(\stdClass $form, int $index, int $pieceId): string
    {
        $reference = trim((string) ($form->{'piece' . $index . 'code'} ?? ''));

        return $reference !== '' ? $reference : (string) $pieceId;
    }

    /** Keep an existing template's format when the default email is selected. */
    public static function mailbackHtmlSelection(\stdClass $form): int
    {
        if ((int) ($form->id ?? 0) === 0 && (string) ($form->mb_email_custom_template ?? '') === '') {
            return 1;
        }

        return (int) ($form->mb_email_custom_html ?? 0);
    }

    /** The same choice for the administrator notification. */
    public static function notificationHtmlSelection(\stdClass $form): int
    {
        if ((int) ($form->id ?? 0) === 0 && (string) ($form->email_custom_template ?? '') === '') {
            return 1;
        }

        return (int) ($form->email_custom_html ?? 0);
    }

    /**
     * Elements of the form whose label and value an email template can use.
     *
     * @return array<int, string>
     */
    public static function mailFieldNames(int $formId, int $emailLog): array
    {
        if ($emailLog !== 1 && $emailLog !== 2) {
            return [];
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('name'))
            ->from($db->quoteName('#__facileforms_elements'))
            ->where($db->quoteName('form') . ' = :formId')
            ->where($db->quoteName('logging') . ' = 1')
            ->whereIn(
                $db->quoteName('type'),
                [
                    'File Upload', 'Text', 'Textarea', 'Checkbox', 'Radio Button',
                    'Select List', 'Query List', 'Radio Group', 'Checkbox Group',
                    'Number Input', 'Calendar', 'Hidden Input', 'Signature',
                ],
                ParameterType::STRING
            )
            ->whereNotIn(
                $db->quoteName('name'),
                ['bfFakeName', 'bfFakeName2', 'bfFakeName3', 'bfFakeName4', 'bfFakeName5', 'bfFakeName6'],
                ParameterType::STRING
            )
            ->order($db->quoteName('ordering'))
            ->bind(':formId', $formId, ParameterType::INTEGER);

        return array_map('strval', $db->setQuery($query)->loadColumn());
    }

    /**
     * What the default confirmation email holds, as NotificationEngine builds
     * it: the source of a template file of the site, else the submission
     * details and fields, which is also what the template file shipped gives.
     *
     * @return array{file: string, content: string}
     */
    public static function mailbackDefaultBody(\stdClass $f): array
    {
        return self::defaultBody($f, '_mailback', 'mailbacktpl');
    }

    /**
     * The same for the administrator notification.
     *
     * @return array{file: string, content: string}
     */
    public static function notificationDefaultBody(\stdClass $f): array
    {
        return self::defaultBody($f, '', 'mailtpl');
    }

    /** @return array{file: string, content: string} */
    private static function defaultBody(\stdClass $f, string $suffix, string $defaultName): array
    {
        $template = (new MailTemplateResolver())->resolve(
            JPATH_SITE . '/media/breezingforms/mailtpl',
            (string) ($f->name ?? ''),
            $suffix,
            $defaultName
        );

        if ($template['file'] !== '') {
            // Line endings and the file header differ between released versions.
            $normalize = static fn (string $path): string => trim((string) preg_replace(
                '/^.*?\?>/s',
                '',
                str_replace("\r\n", "\n", (string) @file_get_contents($path)),
                1
            ));
            $source = $normalize($template['file']);

            if ($source !== $normalize(JPATH_ADMINISTRATOR . '/components/com_breezingformsng/mailtpl/' . $defaultName . '.txt.php')) {
                return ['file' => basename($template['file']), 'content' => (string) file_get_contents($template['file'])];
            }
        }

        $lines = [Text::_('COM_BREEZINGFORMSNG_PROCESS_RECORDSAVEDID') . ' …', ''];

        foreach (['FORMID', 'FORMTITLE', 'FORMNAME', 'SUBMITTEDAT', 'SUBMITTERIP', 'SUBMITTERID', 'SUBMITTERUSERNAME', 'SUBMITTERFULLNAME', 'PROVIDER', 'BROWSER', 'OPSYS'] as $key) {
            $lines[] = Text::_('COM_BREEZINGFORMSNG_PROCESS_' . $key) . ': …';
        }

        // The engine fills the fields of both emails from the same data, kept
        // according to the emaillog setting of the administrator notification.
        if ((int) ($f->emaillog ?? 1) > 0) {
            $lines[] = '';
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $formId = (int) ($f->id ?? 0);
            $query = $db->createQuery()
                ->select($db->quoteName('title'))
                ->from($db->quoteName('#__facileforms_elements'))
                ->where($db->quoteName('form') . ' = :formId')
                ->where($db->quoteName('logging') . ' = 1')
                ->order($db->quoteName('ordering'))
                ->bind(':formId', $formId, ParameterType::INTEGER);

            foreach ($db->setQuery($query)->loadColumn() as $title) {
                $lines[] = strip_tags((string) $title) . ': …';
            }
        }

        return ['file' => '', 'content' => implode("\n", $lines)];
    }

    /**
     * Packages a form can be assigned to, with the one it already has,
     * as identifier => label. The label is the package name, followed by
     * its identifier when they differ.
     *
     * @return array<string, string>
     */
    public static function packageNames(string $current): array
    {
        $component = Factory::getApplication()->bootComponent('com_breezingformsng');

        if (!$component instanceof MVCFactoryServiceInterface) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        $model = $component->getMVCFactory()->createModel('PackageTransfer', 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof PackageTransferModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        $packages = [];

        foreach ($model->getPackageProfiles() as $id => $profile) {
            $id = (string) $id;
            $title = trim(Cast::string($profile['title'] ?? ''));
            $name = trim(Cast::string($profile['name'] ?? ''));
            // The title alone: the identifier is kept as the value, not shown.
            $packages[$id] = $title !== '' ? $title : ($name !== '' ? $name : $id);
        }

        if ($current !== '' && !isset($packages[$current])) {
            $packages[$current] = $current;
        }

        natcasesort($packages);

        return $packages;
    }

    /**
     * Button copying the content of the editor it stands above; it belongs in
     * the block of that editor, so that both are shown and hidden together.
     */
    public static function copyCodeButton(string $editorId): string
    {
        $escape = static fn (string $key): string => htmlspecialchars(Text::_($key), ENT_QUOTES, 'UTF-8');

        return '<button type="button" class="btn btn-sm border-0 text-body-secondary ms-auto"'
            . ' data-bf-copy-code="' . htmlspecialchars($editorId, ENT_QUOTES, 'UTF-8') . '"'
            . ' data-copied="' . $escape('COM_BREEZINGFORMSNG_CODE_COPIED') . '"'
            . ' data-failed="' . $escape('COM_BREEZINGFORMSNG_CODE_COPY_FAILED') . '"'
            . ' title="' . $escape('COM_BREEZINGFORMSNG_CODE_COPY') . '"'
            . ' aria-label="' . $escape('COM_BREEZINGFORMSNG_CODE_COPY') . '">'
            . '<span class="fa-regular fa-clone" aria-hidden="true"></span>'
            . '</button>';
    }

    /**
     * @param array<string, mixed> $vars
     */
    public static function render(array $vars): void
    {
        $vars['copyCodeButton'] = static fn (string $editorId): string => self::copyCodeButton($editorId);
        $application = Factory::getApplication();
        $vars['canConfigureAccess'] = $application->getIdentity()?->authorise('core.admin', 'com_breezingformsng') === true;
        if ($vars['canConfigureAccess']) {
            $vars['accessForm'] = (new FormAccessSettings(Factory::getContainer()->get(DatabaseInterface::class)))
                ->form(is_object($vars['f']) ? $vars['f'] : new \stdClass(), Factory::getContainer()->get(FormFactoryInterface::class));
        }
        extract($vars, EXTR_SKIP);

        require JPATH_ADMINISTRATOR . '/components/com_breezingformsng/layouts/forms/advanced_options.php';
    }
}
