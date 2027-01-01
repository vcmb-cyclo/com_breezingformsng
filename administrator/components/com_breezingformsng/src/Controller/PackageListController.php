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

namespace Vcmb\Component\BreezingformsNG\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Router\Route;
use Joomla\String\Inflector;
use Joomla\Utilities\ArrayHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Model\PackageItemModel;
use Vcmb\Component\BreezingformsNG\Administrator\Service\ActionLogger;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AjaxStateService;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AreaAccess;

/**
 * List actions on the code items kept in packages: scripts and pieces.
 *
 * @property CMSApplication $app
 */
abstract class PackageListController extends AdminController
{
    protected $text_prefix = 'COM_BREEZINGFORMSNG';

    /**
     * The type of the items in the action log.
     */
    abstract protected function logType(): string;

    /**
     * The language key of the message telling how many items were copied.
     */
    abstract protected function copiedMessage(): string;

    /**
     * Every task of the list changes code.
     */
    #[\Override]
    public function execute($task)
    {
        $user = $this->app->getIdentity() ?? throw new \RuntimeException('The current user is not loaded.');

        if (!$user->authorise('core.manage', 'com_breezingformsng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        AreaAccess::assert($user, AreaAccess::CODE);

        return parent::execute($task);
    }

    /**
     * @param string               $name
     * @param string               $prefix
     * @param array<string, mixed> $config
     */
    #[\Override]
    public function getModel($name = '', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name ?: ucfirst(Inflector::singularize($this->view_list)), $prefix, $config);
    }

    /**
     * Publishes, unpublishes or trashes the selection: AdminController maps
     * the tasks publish, unpublish and trash to this method, which checks the
     * token, and the model checks the permission and the checkout of each
     * item. Publishing or unpublishing a trashed item restores it. Deleting
     * for good is the delete task, which the model limits to the trash.
     */
    #[\Override]
    public function publish()
    {
        $ids = ArrayHelper::toInteger((array) $this->input->get('cid', [], 'array'));
        $published = $this->getTask() === 'publish';

        parent::publish();

        if ($ids !== []) {
            (new ActionLogger($this->app))->log(
                $published ? ActionLogger::PUBLISHED : ActionLogger::UNPUBLISHED,
                $this->logType(),
                $ids
            );
        }
    }

    /** Only items already in the trash can be permanently deleted. */
    #[\Override]
    public function delete(): void
    {
        $this->checkToken();

        $ids = array_values(array_filter(ArrayHelper::toInteger((array) $this->input->get('cid', [], 'array'))));
        $model = $this->getModel();

        foreach ($ids as $id) {
            if (!$model instanceof PackageItemModel || !$model->isTrashed($id)) {
                $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'), 'error');
                $this->setRedirect(Route::_('index.php?option=' . $this->option . '&view=' . $this->view_list, false));

                return;
            }
        }

        parent::delete();
    }

    /**
     * Publishes or unpublishes one item from the published icon of the list,
     * by Ajax, as the forms list does.
     */
    public function setPublished(): void
    {
        $id = $this->input->post->getInt('id', 0);
        $state = AjaxStateService::normalizeState($this->input->post->getInt('state', 0));
        $model = $this->getModel();
        $pks = [$id];
        $user = $this->app->getIdentity() ?? throw new \RuntimeException('The current user is not loaded.');

        $error = match (true) {
            !$this->checkToken('post', false) => Text::_('JINVALID_TOKEN'),
            !$user->authorise('core.edit.state', 'com_breezingformsng') => Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'),
            $id <= 0 || !$model instanceof PackageItemModel => Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
            $model->isTrashed($id) => Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'),
            !$model->publish($pks, $state) => (string) $model->getError(),
            default => null,
        };

        if ($error === null) {
            (new ActionLogger($this->app))->log($state === 1 ? ActionLogger::PUBLISHED : ActionLogger::UNPUBLISHED, $this->logType(), [$id]);
        }

        $this->app->mimeType = 'application/json';
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->sendHeaders();
        echo new JsonResponse($error === null ? AjaxStateService::success($state) : AjaxStateService::error($error));
        $this->app->close();
    }

    public function batch(): void
    {
        if (!$this->checkToken('post', false)) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        $user = $this->app->getIdentity();
        if (!$user || !$user->authorise('core.edit', 'com_breezingformsng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->setRedirect(Route::_('index.php?option=com_breezingformsng&view=' . $this->view_list, false));
        $post = $this->input->post;
        $selection = $post->get('cid', [], 'raw');
        $type = $post->get('batch_type', '', 'raw');
        $category = filter_var($post->get('batch_category', 0, 'raw'), FILTER_VALIDATE_INT);

        if (!is_array($selection) || $selection === [] || !is_string($type) || $category === false || $category < 0) {
            $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_INSUFFICIENT_BATCH_INFORMATION'), 'warning');

            return;
        }

        $ids = [];
        foreach ($selection as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0) {
                $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_BATCH_CANNOT_EDIT'), 'warning');

                return;
            }
            $ids[$id] = $id;
        }

        $model = $this->getModel();
        if (!$model instanceof PackageItemModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        try {
            $changed = $model->updateLibraryItems(array_values($ids), $type, $category);
        } catch (\Throwable) {
            $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_BATCH_CANNOT_EDIT'), 'error');

            return;
        }

        if ($changed !== []) {
            (new ActionLogger($this->app))->log(ActionLogger::SAVED, $this->logType(), $changed);
        }

        $this->setMessage(Text::_($changed === [] ? 'COM_BREEZINGFORMSNG_TEST_NO_CHANGES' : 'JLIB_APPLICATION_SUCCESS_BATCH'));
    }

    public function copy(): void
    {
        $this->checkToken();

        // A copy is a new item: it takes the permission to create one.
        $user = $this->app->getIdentity() ?? throw new \RuntimeException('The current user is not loaded.');

        if (!$user->authorise('core.create', 'com_breezingformsng')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $ids = ArrayHelper::toInteger((array) $this->input->get('cid', [], 'array'));
        $model = $this->getModel();

        if (!$model instanceof PackageItemModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        if ($ids === []) {
            $this->setMessage(Text::_($this->text_prefix . '_NO_ITEM_SELECTED'), 'warning');
        } else {
            $copied = $model->copy($ids);
            (new ActionLogger($this->app))->log(ActionLogger::COPIED, $this->logType(), $ids);
            $this->setMessage(Text::plural($this->copiedMessage(), $copied));
        }

        $this->setRedirect(Route::_('index.php?option=com_breezingformsng&view=' . $this->view_list, false));
    }

    #[\Override]
    protected function postDeleteHook(BaseDatabaseModel $model, $id = null)
    {
        $deleted = ArrayHelper::toInteger((array) $id);

        if ($deleted !== []) {
            (new ActionLogger($this->app))->log(ActionLogger::DELETED, $this->logType(), $deleted);
        }
    }
}
