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

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Router\Route;
use Vcmb\Component\BreezingformsNG\Administrator\Model\RecordsModel;

class RecordController extends FormController
{
    #[\Override]
    public function save($key = null, $urlVar = null)
    {
        try {
            return parent::save($key, $urlVar);
        } catch (\OutOfBoundsException $exception) {
            $this->app->setUserState(
                $this->option . '.edit.' . $this->context . '.data',
                $this->input->post->get('jform', [], 'array')
            );
            $this->setMessage(Text::sprintf('JLIB_APPLICATION_ERROR_SAVE_FAILED', $exception->getMessage()), 'error');
            $this->setRedirect(Route::_(
                'index.php?option=' . $this->option . '&view=' . $this->view_item
                    . $this->getRedirectToItemAppend($this->input->getInt('id'), $urlVar ?? 'id'),
                false
            ));

            return false;
        }
    }

    /**
     * Opens the record at a position of the records list (the record screen
     * pagination), checking in the one being left first: a plain record.edit
     * link would keep it checked out. The position travels as recordlimitstart,
     * so that the list keeps its own limitstart.
     */
    public function navigate(): bool
    {
        $this->checkToken('get');

        $currentId = $this->input->getInt('id');
        $listModel = $this->factory->createModel('Records', 'Administrator');
        $targetId = $listModel instanceof RecordsModel
            ? (int) $listModel->getIdAt($this->input->getInt('recordlimitstart', -1))
            : 0;

        if ($targetId <= 0) {
            $this->setRedirect($this->getRedirectUrlToList());

            return false;
        }

        $context = $this->option . '.edit.' . $this->context;

        if ($currentId > 0) {
            if (!$this->attemptCheckin($this->getModel(), $currentId, 'id')) {
                return false;
            }

            $this->releaseEditId($context, $currentId);
            $this->app->setUserState($context . '.data', null);
        }

        $this->input->set('id', $targetId);

        return $this->edit();
    }

    /**
     * Records come from the submitted forms; none is created here.
     *
     * @param  array<string, mixed>  $data
     */
    #[\Override]
    protected function allowAdd($data = [])
    {
        return false;
    }
}
