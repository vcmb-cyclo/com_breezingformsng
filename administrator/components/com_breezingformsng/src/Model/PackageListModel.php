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
 * List of the code items kept in packages: scripts and pieces.
 */
abstract class PackageListModel extends ListModel implements ListPositionInterface
{
    use ListPositionTrait;

    abstract protected function getTableName(): string;

    private const SORTS = [
        'id', 'category_title', 'title', 'name', 'type', 'description', 'created', 'created_by', 'modified', 'modified_by',
        'published',
    ];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] ??= [...self::SORTS, 'category_id'];

        parent::__construct($config, $factory);
    }

    #[\Override]
    protected function populateState($ordering = 'name', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);
    }

    #[\Override]
    protected function getPositionIdColumn(): string
    {
        return 'id';
    }

    #[\Override]
    protected function getStoreId($id = '')
    {
        $id .= ':' . Cast::string($this->getState('filter.search'));
        $id .= ':' . Cast::string($this->getState('filter.category_id'));
        $id .= ':' . Cast::string($this->getState('filter.published'));

        return parent::getStoreId($id);
    }

    #[\Override]
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $editor = $db->createQuery()
            ->select($db->quoteName('editor.name'))
            ->from($db->quoteName('#__users', 'editor'))
            ->where($db->quoteName('editor.id') . ' = ' . $db->quoteName($this->getTableName() . '.checked_out'));
        $query = $db->createQuery()
            ->select($db->quoteName([
                'id', 'title', 'name', 'type', 'description', 'created', 'created_by', 'modified',
                'modified_by', 'published', 'checked_out', 'checked_out_time',
            ]))
            ->select('(' . $editor . ') AS ' . $db->quoteName('editor'))
            // Sub-queries keep the unqualified columns of the item unambiguous.
            ->select('(' . $db->createQuery()
                ->select($db->quoteName('category.title'))
                ->from($db->quoteName('#__categories', 'category'))
                ->where($db->quoteName('category.id') . ' = ' . $db->quoteName($this->getTableName() . '.catid'))
                . ') AS ' . $db->quoteName('category_title'))
            ->from($db->quoteName($this->getTableName()));

        $category = Cast::int($this->getState('filter.category_id'));

        if ($category > 0) {
            // The chosen category and everything under it.
            $branch = $db->createQuery()
                ->select($db->quoteName('child.id'))
                ->from($db->quoteName('#__categories', 'child'))
                ->from($db->quoteName('#__categories', 'parent'))
                ->where($db->quoteName('parent.id') . ' = :category')
                ->where($db->quoteName('child.extension') . ' = ' . $db->quoteName('parent.extension'))
                ->where($db->quoteName('child.lft') . ' >= ' . $db->quoteName('parent.lft'))
                ->where($db->quoteName('child.rgt') . ' <= ' . $db->quoteName('parent.rgt'));
            $query->where($db->quoteName('catid') . ' IN (' . $branch . ')')
                ->bind(':category', $category, ParameterType::INTEGER);
        }

        $published = Cast::string($this->getState('filter.published'));

        if (is_numeric($published)) {
            $published = (int) $published;
            $query->where($db->quoteName('published') . ' = :published')
                ->bind(':published', $published, ParameterType::INTEGER);
        } elseif ($published !== '*') {
            // The trash is shown only on request.
            $query->where($db->quoteName('published') . ' >= 0');
        }

        $search = trim(Cast::string($this->getState('filter.search')));

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(
                '(' . $db->quoteName('title') . ' LIKE :searchTitle'
                . ' OR ' . $db->quoteName('name') . ' LIKE :searchName'
                . ' OR ' . $db->quoteName('description') . ' LIKE :searchDescription)'
            )
                ->bind(':searchTitle', $like)
                ->bind(':searchName', $like)
                ->bind(':searchDescription', $like);
        }

        $ordering = Cast::string($this->getState('list.ordering', 'name'));
        $ordering = in_array($ordering, self::SORTS, true) ? $ordering : 'name';
        $direction = strtoupper(Cast::string($this->getState('list.direction', 'ASC'))) === 'DESC' ? 'DESC' : 'ASC';

        return $query->order($db->quoteName($ordering) . ' ' . $direction . ', ' . $db->quoteName('id') . ' DESC');
    }
}
