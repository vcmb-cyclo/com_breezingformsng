<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

namespace Vcmb\Component\BreezingformsNG\Administrator\Model;

\defined('_JEXEC') or die;

class ScriptModel extends PackageItemModel
{
    #[\Override]
    protected function namedByIdentifier(): bool
    {
        return true;
    }

    /**
     * Script types with the language key of their name.
     */
    public const array TYPES = [
        'Untyped' => 'COM_BREEZINGFORMSNG_SCRIPTS_UNTYPED',
        'Element Init' => 'COM_BREEZINGFORMSNG_SCRIPTS_ELEMENTINIT',
        'Element Action' => 'COM_BREEZINGFORMSNG_SCRIPTS_ELEMENTACTION',
        'Element Validation' => 'COM_BREEZINGFORMSNG_SCRIPTS_ELEMENTVALID',
        'Form Init' => 'COM_BREEZINGFORMSNG_SCRIPTS_FORMINIT',
        'Form Submitted' => 'COM_BREEZINGFORMSNG_SCRIPTS_FORMSUBMIT',
    ];

    /**
     * Number of forms that run this script, on the form itself or on one of its elements.
     */
    public function countForms(int $scriptId): int
    {
        if ($scriptId < 1) {
            return 0;
        }

        $db = $this->getDatabase();
        $formIds = [];

        foreach ([['#__facileforms_forms', 'id', ['script1id', 'script2id']], ['#__facileforms_elements', 'form', ['script1id', 'script2id', 'script3id']]] as [$table, $formColumn, $columns]) {
            $or = [];

            foreach ($columns as $column) {
                $or[] = $db->quoteName($column) . ' = :scriptId';
            }

            $query = $db->getQuery(true)
                ->select('DISTINCT ' . $db->quoteName($formColumn))
                ->from($db->quoteName($table))
                ->where('(' . implode(' OR ', $or) . ')')
                ->bind(':scriptId', $scriptId, \Joomla\Database\ParameterType::INTEGER);
            $db->setQuery($query);

            foreach ($db->loadColumn() as $formId) {
                $formIds[(int) $formId] = true;
            }
        }

        return \count($formIds);
    }
}
