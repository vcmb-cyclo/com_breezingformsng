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

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * List of the integrator rules.
 */
class IntegratorRulesModel extends ListModel implements ListPositionInterface
{
    use ListPositionTrait;

    private const SORTS = [
        'rules.id', 'rules.name', 'rules.type', 'forms.name', 'rules.reference_table', 'rules.published',
        'rules.created', 'rules.created_by', 'rules.modified', 'rules.modified_by',
    ];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] ??= [...self::SORTS, 'published'];

        parent::__construct($config, $factory);
    }

    #[\Override]
    protected function populateState($ordering = 'rules.name', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);
    }

    #[\Override]
    protected function getPositionIdColumn(): string
    {
        return 'rules.id';
    }

    #[\Override]
    protected function getStoreId($id = '')
    {
        $id .= ':' . Cast::string($this->getState('filter.search'));
        $id .= ':' . Cast::string($this->getState('filter.published'));

        return parent::getStoreId($id);
    }

    #[\Override]
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName([
                'rules.id', 'rules.name', 'rules.type', 'rules.published',
                'rules.created', 'rules.created_by', 'rules.modified', 'rules.modified_by',
            ]))
            ->select('CONCAT(' . $db->quote($db->getPrefix()) . ', ' . $db->quoteName('rules.reference_table') . ') AS ' . $db->quoteName('reference_table'))
            ->select($db->quoteName('forms.name', 'form_name'))
            ->from($db->quoteName('#__facileforms_integrator_rules', 'rules'))
            ->join(
                'INNER',
                $db->quoteName('#__facileforms_forms', 'forms'),
                $db->quoteName('rules.form_id') . ' = ' . $db->quoteName('forms.id')
            );

        $published = Cast::string($this->getState('filter.published'));

        if (is_numeric($published)) {
            $published = (int) $published;
            $query->where($db->quoteName('rules.published') . ' = :published')
                ->bind(':published', $published, ParameterType::INTEGER);
        } elseif ($published !== '*') {
            // As in Joomla, the trash is hidden unless it is asked for.
            $trashed = IntegratorModel::TRASHED;
            $query->where($db->quoteName('rules.published') . ' > :trashed')
                ->bind(':trashed', $trashed, ParameterType::INTEGER);
        }

        $search = trim(Cast::string($this->getState('filter.search')));

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(
                '(' . $db->quoteName('rules.name') . ' LIKE :searchRule'
                . ' OR ' . $db->quoteName('forms.name') . ' LIKE :searchForm'
                . ' OR ' . $db->quoteName('rules.reference_table') . ' LIKE :searchTable)'
            )
                ->bind(':searchRule', $like)
                ->bind(':searchForm', $like)
                ->bind(':searchTable', $like);
        }

        $ordering = Cast::string($this->getState('list.ordering', 'rules.name'));
        $ordering = in_array($ordering, self::SORTS, true) ? $ordering : 'rules.name';
        $direction = strtoupper(Cast::string($this->getState('list.direction', 'ASC'))) === 'DESC' ? 'DESC' : 'ASC';

        return $query->order($db->quoteName($ordering) . ' ' . $direction . ', ' . $db->quoteName('rules.id') . ' ASC');
    }
}
