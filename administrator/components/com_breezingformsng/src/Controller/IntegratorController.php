<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Table\ContentHistory;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Model\IntegratorModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\IntegratorRulesModel;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AreaAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** @property CMSApplication $app */
class IntegratorController extends BaseController
{
    /** Value of the table choice asking for a new table: no table can be named so. */
    public const string NEW_TABLE = '*new*';

    /** User state holding what was typed for a rule whose new table was refused. */
    public const string DRAFT_STATE = 'com_breezingformsng.integrator.draft';

    #[\Override]
    public function execute($task)
    {
        $user = $this->app->getIdentity() ?? throw new \RuntimeException('The current user is not loaded.');
        AreaAccess::assert($user, AreaAccess::CODE);

        return parent::execute($task);
    }

    /**
     * @param array<string, string> $urlparams
     */
    #[\Override]
    public function display($cachable = false, $urlparams = [])
    {
        $input = $this->app->getInput();
        $input->set('view', 'integrator');
        $input->set('layout', 'default');
        return parent::display($cachable, $urlparams);
    }

    public function edit(): void
    {
        $input = $this->app->getInput();
        $input->set('view', 'integrator');
        $input->set('layout', 'edit');
        parent::display();
    }

    /**
     * Opens the rule at a position of the list (the rule screen pagination).
     */
    public function navigate(): void
    {
        $this->checkToken('get');

        $list = $this->factory->createModel('IntegratorRules', 'Administrator');

        if (!$list instanceof IntegratorRulesModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        $targetId = $list->getIdAt($this->input->getInt('itemlimitstart', -1));
        $this->setRedirect($targetId !== null ? $this->editUrl($targetId) : $this->listUrl());
    }

    /**
     * Saves the rule and stays on it.
     */
    public function apply(): void
    {
        $this->checkToken();
        $id = $this->storeRule();
        $this->setRedirect($this->editUrl($id ?? 0));
    }

    /**
     * Saves the rule and goes back to the list.
     */
    public function save(): void
    {
        $this->checkToken();
        $id = $this->storeRule();
        // A refused new table: back to the new rule, with the reason.
        $this->setRedirect($id === null ? $this->editUrl(0) : $this->listUrl());
    }

    /**
     * Restores a version of the rule, its items and criteria included.
     */
    public function loadhistory(): void
    {
        $this->checkToken('get');

        $versions = $this->getIntegratorModel()->versions();

        try {
            $versionId = $this->app->getInput()->getInt('version_id', 0);
            $ruleId = $versions->restore($versionId);
            $this->getIntegratorModel()->touchRule($ruleId);
            $history = new ContentHistory(Factory::getContainer()->get(DatabaseInterface::class));
            $history->load($versionId);
            $this->setMessage(Text::sprintf('JLIB_APPLICATION_SUCCESS_LOAD_HISTORY', (string) $history->save_date));
            $this->setRedirect(Route::_($this->editUrl($ruleId), false));
        } catch (\Throwable $e) {
            $this->setMessage($e->getMessage(), 'error');
            $this->setRedirect(Route::_($this->listUrl(), false));
        }
    }

    /**
     * Permanently deletes rules: only the ones already in the trash.
     */
    public function remove(): void
    {
        $this->checkToken();
        $this->assertPermission('core.delete');
        $ids = (array) $this->app->getInput()->get('cid', [], 'ARRAY');
        $result = $this->getIntegratorModel()->deleteRules($ids);

        if ($result['refused'] !== []) {
            $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'), 'error');
        } elseif ($result['deleted'] !== []) {
            $this->setMessage(Text::plural('COM_BREEZINGFORMSNG_N_ITEMS_DELETED', count($result['deleted'])));
        }

        $this->setRedirect($this->listUrl());
    }

    /**
     * Moves the selected rules to the trash, where they no longer run.
     */
    public function trash(): void
    {
        $this->checkToken();
        $this->assertPermission('core.edit.state');
        $ids = (array) $this->app->getInput()->get('cid', [], 'ARRAY');
        $this->getIntegratorModel()->trashRules($ids);
        $this->setRedirect($this->listUrl());
    }

    public function setPublished(): void
    {
        $this->checkToken();
        $this->assertPermission('core.edit.state');

        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        $input = $this->app->getInput();
        $id    = $input->getInt('id', 0);
        $state = $input->getInt('state', 0);
        if ($id > 0 && in_array($state, [0, 1], true)) {
            $this->getIntegratorModel()->publishRule($id, $state);
        }
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->setBody(json_encode(['Result' => 'OK'], JSON_THROW_ON_ERROR));
        $this->app->close();
    }

    /**
     * Publishes the selected rules; applied to trashed rules, it restores them.
     */
    public function publish(): void
    {
        $this->checkToken();
        $this->assertPermission('core.edit.state');
        $this->changeState(1);
        $this->setRedirect($this->listUrl());
    }

    public function unpublish(): void
    {
        $this->checkToken();
        $this->assertPermission('core.edit.state');
        $this->changeState(0);
        $this->setRedirect($this->listUrl());
    }

    private function changeState(int $state): void
    {
        $input = $this->app->getInput();
        $ids   = array_map(Cast::int(...), (array) $input->get('cid', [], 'ARRAY'));
        $ids[] = $input->getInt('publish_id', 0);
        $ids   = array_unique(array_filter($ids));
        $model = $this->getIntegratorModel();

        foreach ($ids as $id) {
            $model->publishRule($id, $state);
        }

        if ($ids !== []) {
            $key = $state === 1 ? 'COM_BREEZINGFORMSNG_N_ITEMS_PUBLISHED' : 'COM_BREEZINGFORMSNG_N_ITEMS_UNPUBLISHED';
            $this->setMessage(Text::plural($key, count($ids)));
        }
    }

    private function assertPermission(string $action): void
    {
        $user = $this->app->getIdentity() ?? throw new \RuntimeException('The current user is not loaded.');
        AreaAccess::assert($user, $action);
    }

    public function addItem(): void
    {
        $this->checkToken();
        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $model  = $this->getIntegratorModel();
        $model->addItem(
            $ruleId,
            $input->getInt('element_id', 0),
            $input->getString('reference_column', '')
        );
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function removeItem(): void
    {
        $this->checkToken();

        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->removeItem($input->getInt('itemId', 0));
        $this->getIntegratorModel()->touchRule($ruleId);
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function saveCode(): void
    {
        $this->checkToken();
        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->saveCode(
            $input->getInt('itemId', 0),
            $ruleId,
            Cast::string($input->post->getRaw('code'))
        );
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function saveFinalizeCode(): void
    {
        $this->checkToken();
        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->saveFinalizeCode(
            $ruleId,
            Cast::string($input->post->getRaw('finalizeCode'))
        );
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function addCriteria(): void
    {
        $this->checkToken();
        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->addCriteria(
            $ruleId,
            $input->getString('operator', '='),
            $input->getString('reference_column', ''),
            $input->getInt('element_id', 0),
            $input->getString('andor', 'AND')
        );
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function removeCriteria(): void
    {
        $this->checkToken();

        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->removeCriteria($input->getInt('criteriaId', 0));
        $this->getIntegratorModel()->touchRule($ruleId);
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function addCriteriaJoomla(): void
    {
        $this->checkToken();
        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->addCriteriaJoomla(
            $ruleId,
            $input->getString('operator', '='),
            $input->getString('reference_column', ''),
            $input->getString('joomla_object', 'Userid'),
            $input->getString('andor', 'AND')
        );
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function removeCriteriaJoomla(): void
    {
        $this->checkToken();

        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->removeCriteriaJoomla($input->getInt('criteriaId', 0));
        $this->getIntegratorModel()->touchRule($ruleId);
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function addCriteriaFixed(): void
    {
        $this->checkToken();
        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->addCriteriaFixed(
            $ruleId,
            $input->getString('operator', '='),
            $input->getString('reference_column', ''),
            $input->getString('fixed_value', ''),
            $input->getString('andor', 'AND')
        );
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function removeCriteriaFixed(): void
    {
        $this->checkToken();

        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->removeCriteriaFixed($input->getInt('criteriaId', 0));
        $this->getIntegratorModel()->touchRule($ruleId);
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function publishItem(): void
    {
        $this->checkToken();
        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->publishItem($input->getInt('publish_id', 0), 1);
        $this->getIntegratorModel()->touchRule($ruleId);
        $this->setRedirect($this->editUrl($ruleId));
    }

    public function unpublishItem(): void
    {
        $this->checkToken();
        $input  = $this->app->getInput();
        $ruleId = $input->getInt('id', 0);
        $this->getIntegratorModel()->publishItem($input->getInt('publish_id', 0), 0);
        $this->getIntegratorModel()->touchRule($ruleId);
        $this->setRedirect($this->editUrl($ruleId));
    }

    /**
     * Creates the posted rule, or saves the comment and the finalize code of an
     * existing one: its other base data cannot change.
     *
     * @return int|null The id of the rule, null when its new table was refused
     */
    private function storeRule(): ?int
    {
        $input  = $this->app->getInput();
        $model  = $this->getIntegratorModel();
        $id     = $input->getInt('id', 0);
        // Plain text, escaped on output: the string filter would cut at a "<".
        $comment = Cast::string($input->post->getRaw('comment'));

        if ($id <= 0 && $input->post->getString('reference_table', '') === self::NEW_TABLE) {
            return $this->storeRuleWithNewTable($comment);
        }

        if ($id <= 0) {
            return $model->saveRule(
                $input->getString('rule_name', ''),
                $input->getInt('form_id', 0),
                $input->getString('reference_table', ''),
                $input->getString('type', 'insert'),
                $comment
            );
        }

        // Absent when the editor could not be read: the stored code then stays.
        $code = $input->post->getRaw('finalizeCode');
        $model->saveDetails($id, $comment, $code === null ? null : Cast::string($code));

        return $id;
    }

    /**
     * Changing the database schema is left to the Super Users.
     */
    private function storeRuleWithNewTable(string $comment): ?int
    {
        $user = $this->app->getIdentity();

        if ($user === null || !$user->authorise('core.admin')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $input = $this->app->getInput();
        $name = trim($input->post->getString('new_table_name', ''));

        try {
            $created = $this->getIntegratorModel()->createRuleWithNewTable(
                $input->getString('rule_name', ''),
                $input->getInt('form_id', 0),
                $name,
                $input->getString('type', 'insert'),
                $comment
            );
        } catch (\InvalidArgumentException $e) {
            // Shown again once by the new rule screen: nothing has to be retyped.
            $this->app->setUserState(self::DRAFT_STATE, [
                'rule_name' => $input->getString('rule_name', ''),
                'form_id' => $input->getInt('form_id', 0),
                'new_table_name' => $name,
                'type' => $input->getString('type', 'insert') === 'update' ? 'update' : 'insert',
                'comment' => $comment,
            ]);
            $this->app->enqueueMessage(
                Text::sprintf($e->getMessage(), htmlspecialchars($name, ENT_QUOTES, 'UTF-8')),
                'error'
            );

            return null;
        }

        $this->app->enqueueMessage(Text::sprintf(
            'COM_BREEZINGFORMSNG_INTEGRATOR_NEW_TABLE_CREATED',
            $created['table'],
            $created['columns']
        ));

        return $created['id'];
    }

    private function editUrl(int $id): string
    {
        return 'index.php?option=com_breezingformsng&view=integrator&layout=edit&id=' . $id;
    }

    private function listUrl(): string
    {
        return 'index.php?option=com_breezingformsng&view=integrator';
    }

    private function getIntegratorModel(): IntegratorModel
    {
        $component = $this->app->bootComponent('com_breezingformsng');

        if (!$component instanceof MVCFactoryServiceInterface) {
            throw new \RuntimeException('IntegratorModel not found');
        }

        $model = $component->getMVCFactory()
            ->createModel('Integrator', 'Administrator');

        if (!$model instanceof IntegratorModel) {
            throw new \RuntimeException('IntegratorModel not found');
        }

        return $model;
    }
}
