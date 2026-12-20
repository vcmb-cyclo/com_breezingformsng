<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Utilities\ArrayHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Model\FormModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\FormOptionsModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\LegacyConversionModel;
use Vcmb\Component\BreezingformsNG\Administrator\Service\LegacyFormConversionException;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AjaxStateService;
use Vcmb\Component\BreezingformsNG\Administrator\Service\ActionLogger;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormVersioning;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ValidityPeriod;

/** @property CMSApplication $app */
class FormsController extends AdminController
{
    private const LIST_URL = 'index.php?option=com_breezingformsng&view=forms';

    protected $text_prefix = 'COM_BREEZINGFORMSNG';

    /**
     * @param array<string, mixed> $config
     */
    public function getModel($name = 'Form', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }

    /**
     * @param array<string, string> $urlparams
     */
    public function display($cachable = false, $urlparams = []): static
    {
        $this->app->getInput()->set('view', 'forms');
        return parent::display($cachable, $urlparams);
    }

    public function edit(): void
    {
        $input    = $this->app->getInput();
        $id       = $input->getInt('id', 0);
        $pkg      = $input->getString('pkg', '');
        $advanced = $input->getBool('advanced', false);

        // A new form opens in the editor too: its row is only created by the first save.
        if ($id <= 0 || !$advanced) {
            $this->app->redirect(Route::_(
                'index.php?option=com_breezingformsng&task=quickmode.display&form=' . $id . '&pkg=' . rawurlencode($pkg),
                false
            ));
            return;
        }

        $this->app->redirect(Route::_(
            'index.php?option=com_breezingformsng&view=forms&layout=edit&id=' . $id . '&pkg=' . rawurlencode($pkg)
                . '&advanced=1',
            false
        ));
    }

    public function save(): void
    {
        $app   = $this->app;
        $input = $app->getInput();

        if (!$this->checkToken()) {
            $app->enqueueMessage(Text::_('JINVALID_TOKEN'), 'error');
            $app->redirect(Route::_(self::LIST_URL, false));
            return;
        }

        $data = $this->postedOptions();

        try {
            $id = $this->storeOptions($data);
            $pkg = (string) ($data['package'] ?? $this->getOptionsModel()->getForm($id)->package ?? '');
            // Set by the QuickMode "Options" tab's own form (bfOptionsForm) so
            // the redirect lands back on that tab instead of the default one.
            $returnTab = $input->post->getCmd('return_tab', '');
            $app->redirect(Route::_(
                'index.php?option=com_breezingformsng&task=quickmode.display&form=' . $id
                . ($pkg !== '' ? '&pkg=' . rawurlencode($pkg) : '')
                . ($returnTab === 'options' ? '#fragment-3' : ''),
                false
            ));
        } catch (\Throwable $e) {
            $app->enqueueMessage($e->getMessage(), 'error');
            $id  = (int) ($data['id'] ?? 0);
            $pkg = (string) ($data['package'] ?? '');
            $app->redirect(Route::_(
                'index.php?option=com_breezingformsng&view=forms&layout=edit&id=' . $id . '&pkg=' . rawurlencode($pkg),
                false
            ));
        }
    }

    /**
     * Saves the QuickMode "Options" tab, posted by quickmode-app.js right after
     * the tree. Answers without a redirect: followed by the browser, it would
     * show the messages of this save in a response nobody reads. The page shows
     * them when it reloads, or the message of this answer after a failure.
     */
    public function saveOptions(): void
    {
        $app = $this->app;
        ob_start();

        if (!$this->checkToken('post', false)) {
            $this->answerOptionsSave(Text::_('JINVALID_TOKEN'));

            return;
        }

        try {
            $this->storeOptions($this->postedOptions());
        } catch (\Throwable $e) {
            if ($e instanceof NotAllowed) {
                $app->setHeader('status', (string) ($e->getCode() ?: 403), true);
            }

            $this->answerOptionsSave($e->getMessage());

            return;
        }

        $app->getSession()->set('application.queue', $app->getMessageQueue());
        $this->answerOptionsSave();
    }

    private function answerOptionsSave(?string $error = null): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->sendHeaders();
        echo new JsonResponse(null, $error, $error !== null, true);
        $this->app->close();
    }

    /**
     * @return array<string, mixed>
     */
    private function postedOptions(): array
    {
        $input = $this->app->getInput();

        $data = $input->post->getArray([
            'id'                       => 'INT',
            'package'                  => 'STRING',
            'title'                    => 'STRING',
            'name'                     => 'STRING',
            'description'              => 'STRING',
            'class1'                   => 'STRING',
            'width'                    => 'INT',
            'widthmode'                => 'INT',
            'height'                   => 'INT',
            'heightmode'               => 'INT',
            'pages'                    => 'INT',
            'published'                => 'INT',
            'ordering'                 => 'INT',
            'prevmode'                 => 'INT',
            'prevwidth'                => 'INT',
            'autoheight'               => 'INT',
            'emailntf'                 => 'INT',
            'emaillog'                 => 'INT',
            'emailxml'                 => 'INT',
            'dblog'                    => 'INT',
            'emailadr'                 => 'STRING',
            'custom_mail_subject'      => 'STRING',
            'alt_mailfrom'             => 'STRING',
            'alt_fromname'             => 'STRING',
            'email_type'               => 'INT',
            'email_custom_html'        => 'INT',
            'mb_emailntf'              => 'INT',
            'mb_emaillog'              => 'INT',
            'mb_emailxml'              => 'INT',
            'mb_custom_mail_subject'   => 'STRING',
            'mb_alt_mailfrom'          => 'STRING',
            'mb_alt_fromname'          => 'STRING',
            'mb_email_type'            => 'INT',
            'mb_email_custom_html'     => 'INT',
            'script1cond'              => 'INT',
            'script1id'                => 'INT',
            'script2cond'              => 'INT',
            'script2id'                => 'INT',
            'piece1cond'               => 'INT',
            'piece1id'                 => 'INT',
            'piece2cond'               => 'INT',
            'piece2id'                 => 'INT',
            'piece3cond'               => 'INT',
            'piece3id'                 => 'INT',
            'piece4cond'               => 'INT',
            'piece4id'                 => 'INT',
            'mailchimp_email_field'    => 'STRING',
            'mailchimp_checkbox_field' => 'STRING',
            'mailchimp_api_key'        => 'STRING',
            'mailchimp_list_id'        => 'STRING',
            'mailchimp_double_optin'   => 'INT',
            'mailchimp_mergevars'      => 'STRING',
            'mailchimp_text_html_mobile_field' => 'STRING',
            'mailchimp_send_errors'    => 'INT',
            'mailchimp_default_type'   => 'CMD',
            'mailchimp_delete_member'  => 'INT',
            'mailchimp_unsubscribe_field' => 'STRING',
            'salesforce_token'         => 'STRING',
            'salesforce_username'      => 'STRING',
            'salesforce_password'      => 'STRING',
            'salesforce_type'          => 'STRING',
            'salesforce_enabled'       => 'INT',
            'dropbox_email'            => 'STRING',
            'dropbox_password'         => 'STRING',
            'dropbox_folder'           => 'STRING',
            'dropbox_submission_enabled' => 'INT',
            'dropbox_reset_auth'       => 'INT',
        ]);

        // Only when the screen sends them: an empty list is not an absent one.
        if ($input->post->exists('salesforce_fields')) {
            $data['salesforce_fields'] = implode(',', array_filter(
                $input->post->get('salesforce_fields', [], 'array'),
                static fn($value): bool => is_string($value) && $value !== ''
            ));
        }
        if ($input->post->exists('dropbox_submission_types')) {
            $data['dropbox_submission_types'] = implode(',', array_intersect(
                $input->post->get('dropbox_submission_types', [], 'array'),
                ['pdf', 'csv', 'xml']
            ));
        }

        $id = (int) ($data['id'] ?? 0);
        if ($id > 0 && $data['salesforce_password'] === '') {
            $data['salesforce_password'] = (string) ($this->getOptionsModel()->getForm($id)->salesforce_password ?? '');
        }
        if (!empty($data['dropbox_reset_auth'])) {
            $data['dropbox_email'] = '';
            $data['dropbox_password'] = '';
        }
        unset($data['dropbox_reset_auth']);

        foreach (['piece1code', 'piece2code', 'piece3code', 'piece4code',
                  'script1code', 'script2code',
                  'email_custom_template', 'mb_email_custom_template'] as $field) {
            $data[$field] = $input->post->get($field, null, 'raw');
        }

        return $data;
    }

    /**
     * Stores the posted options and the version of the form, with the message
     * of the save in the queue.
     *
     * @param array<string, mixed> $data
     *
     * @return int The form id
     */
    private function storeOptions(array $data): int
    {
        $app = $this->app;
        $id  = (int) ($data['id'] ?? 0);
        $this->assertFormEditPermission($id);

        if (
            $id > 0 && isset($data['dblog'])
            && ValidityPeriod::limitWithoutRecords(
                (string) ($this->getOptionsModel()->getForm($id)->template_code ?? ''),
                (int) $data['dblog']
            )
        ) {
            throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_VALIDITY_LIMIT_NEEDS_RECORDS'));
        }

        if ($id > 0) {
            $formModel = $this->getFormModel();

            if (!$formModel->checkout($id)) {
                throw new \RuntimeException(Text::sprintf(
                    'JLIB_APPLICATION_ERROR_CHECKOUT_FAILED',
                    Text::_('JERROR_AN_ERROR_HAS_OCCURRED')
                ));
            }

            // A form without versions keeps the state it had before this save.
            (new FormVersioning(Factory::getContainer()->get(DatabaseInterface::class), $formModel))->keepOrigin($id);
        }

        $optionsModel = $this->getOptionsModel();
        $id           = $optionsModel->saveForm($data);

        if ($optionsModel->getIgnoredCodeColumns() !== []) {
            $app->enqueueMessage(Text::_('COM_BREEZINGFORMSNG_FORM_CODE_NOT_SAVED'), 'warning');
        }

        // The note typed for this save, kept with the version it creates (the history column holds 255 characters).
        $versionNote = trim((string) $this->input->post->getString('version_note', ''));

        try {
            (new FormVersioning(Factory::getContainer()->get(DatabaseInterface::class), $this->getFormModel()))
                ->record($id, mb_substr($versionNote, 0, 255));
        } catch (\Throwable $e) {
            $app->enqueueMessage(Text::sprintf('COM_BREEZINGFORMSNG_FORM_VERSION_NOT_KEPT', $e->getMessage()), 'warning');
        }
        $title = trim((string) ($data['title'] ?? ''));
        $app->enqueueMessage(
            $title !== ''
                ? Text::sprintf('COM_BREEZINGFORMSNG_FORM_SAVE_SUCCESS', $title)
                : Text::_('JLIB_APPLICATION_SAVE_SUCCESS'),
            'message'
        );

        return $id;
    }

    private function assertFormEditPermission(int $id): void
    {
        $user = $this->app->getIdentity();
        $action = $id > 0 ? 'core.edit' : 'core.create';

        if ($user === null || !$user->authorise($action, 'com_breezingformsng')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        if ($id > 0) {
            $form = $this->getOptionsModel()->getForm($id);

            if ($form === null || (int) $form->published === -2) {
                throw new NotAllowed(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'), 403);
            }
        }
    }

    public function cancel(): void
    {
        $this->checkToken();

        $id = $this->input->getInt('id', 0);

        if ($id > 0) {
            $form = $this->getOptionsModel()->getForm($id);

            // The advanced options page locks only when it saves. Joomla
            // returns 0 (falsey) when checkin() sees no lock.
            if ($form === null || (int) ($form->checked_out ?? 0) > 0) {
                $model = $this->getFormModel();

                // Joomla refuses it when someone else holds the lock and the user cannot manage check-in.
                if ($model->checkin($id) === false) {
                    $this->app->enqueueMessage(Text::sprintf('JLIB_APPLICATION_ERROR_CHECKIN_FAILED', $model->getError()), 'error');
                }
            }
        }

        $this->app->redirect(Route::_(self::LIST_URL, false));
    }

    /** Turns the debug mode of the checked forms on. */
    public function debugOn(): void
    {
        $this->setCheckedDebugMode(1);
    }

    /** Turns the debug mode of the checked forms off. */
    public function debugOff(): void
    {
        $this->setCheckedDebugMode(0);
    }

    private function setCheckedDebugMode(int $state): void
    {
        $this->checkToken();

        $ids = array_values(array_filter(ArrayHelper::toInteger((array) $this->input->get('cid', [], 'array'))));

        // Every form is checked before the first one is written: a trashed form refuses the whole selection.
        foreach ($ids as $id) {
            $this->assertFormEditPermission($id);
        }

        if ($ids === []) {
            $this->setMessage(Text::_($this->text_prefix . '_NO_ITEM_SELECTED'), 'warning');
        } else {
            foreach ($ids as $id) {
                $this->getOptionsModel()->setDebugMode($id, $state);
            }

            $this->setMessage(Text::plural(
                $state === 1 ? 'COM_BREEZINGFORMSNG_FORMS_N_DEBUG_ON' : 'COM_BREEZINGFORMSNG_FORMS_N_DEBUG_OFF',
                count($ids)
            ));
        }

        $this->setRedirect(Route::_(self::LIST_URL, false));
    }

    public function copy(): void
    {
        $this->checkToken();

        // A copy is a new form: it takes the permission to create one.
        $user = $this->app->getIdentity();
        if ($user === null || !$user->authorise('core.create', 'com_breezingformsng')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $ids = ArrayHelper::toInteger((array) $this->input->get('cid', [], 'array'));

        if ($ids === []) {
            $this->setMessage(Text::_($this->text_prefix . '_NO_ITEM_SELECTED'), 'warning');
        } else {
            $this->setMessage(Text::plural('COM_BREEZINGFORMSNG_FORMS_N_COPIED', $this->getFormModel()->copy($ids)));
        }

        $this->setRedirect(Route::_(self::LIST_URL, false));
    }

    public function convertLegacy(): void
    {
        $this->checkToken();

        $user = $this->app->getIdentity();
        if (!$user || !$user->authorise('core.create', 'com_breezingformsng')
            || !$user->authorise('core.edit', 'com_breezingformsng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $ids = array_values(array_unique(array_filter(ArrayHelper::toInteger((array) $this->input->post->get('cid', [], 'array')))));

        if (count($ids) !== 1 || $ids[0] <= 0) {
            $this->setMessage(Text::_('COM_BREEZINGFORMSNG_FORMS_CONVERT_SELECT_ONE'), 'warning');
            $this->setRedirect(Route::_(self::LIST_URL, false));
            return;
        }

        // The existing toolbar task first opens a read-only report. Only the
        // explicit confirmation from that report creates the copy.
        if ($this->input->post->getInt('confirm_conversion', 0) !== 1) {
            $this->setRedirect(Route::_(self::LIST_URL . '&layout=conversion&id=' . $ids[0], false));
            return;
        }

        try {
            $model = $this->factory->createModel('LegacyConversion', 'Administrator', ['ignore_request' => true]);
            if (!$model instanceof LegacyConversionModel) {
                throw new \RuntimeException('Could not create conversion model');
            }
            $model->convert($ids[0]);
            $this->setMessage(Text::_('COM_BREEZINGFORMSNG_FORMS_CONVERT_SUCCESS'));
        } catch (\DomainException $exception) {
            $key = match ($exception->getMessage()) {
                'unsupported_type' => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_UNSUPPORTED_TYPE',
                'unsupported_scripts' => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_UNSUPPORTED_SCRIPTS',
                'invalid_element' => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_INVALID_ELEMENT',
                'invalid_form' => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_INVALID_FORM',
                'unsupported_templates' => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_UNSUPPORTED_TEMPLATES',
                default => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_UNSUPPORTED_OPTIONS',
            };
            $message = Text::_($key);
            if ($exception instanceof LegacyFormConversionException) {
                $message .= ' ' . Text::sprintf(
                    'COM_BREEZINGFORMSNG_FORMS_CONVERT_ELEMENT_DETAIL',
                    htmlspecialchars($exception->elementName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    htmlspecialchars($exception->elementType, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    $exception->elementId
                );
            }
            $this->setMessage($message, 'warning');
        } catch (\Throwable) {
            $this->setMessage(Text::_('COM_BREEZINGFORMSNG_FORMS_CONVERT_FAILED'), 'error');
        }

        $this->setRedirect(Route::_(self::LIST_URL, false));
    }

    /**
     * Permanent deletion, only of forms already in the trash. The "trash" task
     * is the native AdminController one (published = -2, with its token, ACL
     * and checked-out rules in the model).
     */
    #[\Override]
    public function delete(): void
    {
        $this->checkToken();

        $ids = array_filter((array) $this->input->get('cid', [], 'int'));

        if ($ids !== [] && $this->notTrashed($ids) !== []) {
            $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'), 'error');
            $this->setRedirect(Route::_(self::LIST_URL, false));

            return;
        }

        parent::delete();
    }

    /**
     * @param  int[]  $ids
     *
     * @return int[] The ids that are not trashed, a missing form included.
     */
    private function notTrashed(array $ids): array
    {
        $ids = array_values(array_unique(ArrayHelper::toInteger($ids)));
        $db  = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__facileforms_forms'))
            ->where($db->quoteName('published') . ' = -2')
            ->whereIn($db->quoteName('id'), $ids);
        $trashed = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);

        return array_values(array_diff($ids, $trashed));
    }

    public function setPublished(): void
    {
        $this->setAjaxState('published');
    }

    public function setDebug(): void
    {
        $this->setAjaxState('debug');
    }

    private function setAjaxState(string $property): void
    {
        $app = $this->app;

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        if (!$this->checkToken('post')) {
            $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
            echo new JsonResponse(AjaxStateService::error(Text::_('JINVALID_TOKEN')));
            $app->close();
        }

        $user = $app->getIdentity();
        $action = $property === 'debug' ? 'core.edit' : 'core.edit.state';

        if ($user === null || !$user->authorise($action, 'com_breezingformsng')) {
            $app->setHeader('status', '403', true);
            $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
            $app->sendHeaders();
            echo new JsonResponse(AjaxStateService::error(Text::_(
                $property === 'debug'
                    ? 'JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'
                    : 'JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'
            )));
            $app->close();
        }

        $input = $app->getInput();
        $id    = $input->post->getInt('id', 0);
        $state = AjaxStateService::normalizeState($input->post->getInt('state', 0));

        if ($id <= 0) {
            $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
            echo new JsonResponse(AjaxStateService::error(Text::_('JERROR_AN_ERROR_HAS_OCCURRED')));
            $app->close();
        }

        // The publication is part of the revision the editor saves against: it gets both.
        $revision = [];

        if ($property === 'debug') {
            try {
                $this->assertFormEditPermission($id);
                $this->getOptionsModel()->setDebugMode($id, $state);
            } catch (NotAllowed $exception) {
                $app->setHeader('status', (string) ($exception->getCode() ?: 403), true);
                $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
                $app->sendHeaders();
                echo new JsonResponse(AjaxStateService::error($exception->getMessage()));
                $app->close();
            }
        } else {
            $model = $this->getFormModel();
            $pks = [$id];

            // A trashed form is restored from the list toolbar, never by the toggle.
            if ($this->isTrashed($id)) {
                $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
                echo new JsonResponse(AjaxStateService::error(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED')));
                $app->close();
            }

            $before = $this->revisionOf($id);

            if (!$model->publish($pks, $state)) {
                $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
                echo new JsonResponse(AjaxStateService::error((string) $model->getError()));
                $app->close();
            }

            $revision = ['Revision' => [$before, $this->revisionOf($id)]];
        }

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        echo new JsonResponse(AjaxStateService::success($state) + $revision);
        $app->close();
    }

    private function revisionOf(int $id): string
    {
        $form = $this->getOptionsModel()->getForm($id);

        return $form === null ? '' : FormOptionsModel::quickmodeRevision($form);
    }

    private function isTrashed(int $id): bool
    {
        return $this->notTrashed([$id]) === [];
    }

    protected function postDeleteHook(BaseDatabaseModel $model, $id = null)
    {
        $deleted = ArrayHelper::toInteger((array) $id);

        if ($deleted !== []) {
            (new ActionLogger($this->app))->log(ActionLogger::DELETED, ActionLogger::FORM, $deleted);
        }
    }

    private function getFormModel(): FormModel
    {
        $model = $this->getModel();

        if (!$model instanceof FormModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return $model;
    }

    private function getOptionsModel(): FormOptionsModel
    {
        $model = $this->getModel('FormOptions');

        if (!$model instanceof FormOptionsModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return $model;
    }
}
