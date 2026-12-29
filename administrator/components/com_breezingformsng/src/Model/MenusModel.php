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

class MenusModel extends ListModel
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] ??= ['published'];

        parent::__construct($config, $factory);
    }

    #[\Override]
    protected function getStoreId($id = '')
    {
        $id .= ':' . Cast::string($this->getState('filter.search'));
        $id .= ':' . Cast::string($this->getState('filter.published'));

        return parent::getStoreId($id);
    }

    /**
     * Top level items first, each level in its saved order.
     */
    #[\Override]
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName([
                'menus.id', 'menus.package', 'menus.parent', 'menus.ordering',
                'menus.published', 'menus.title', 'menus.name', 'menus.page',
                'menus.checked_out', 'menus.checked_out_time',
            ]))
            ->select($db->quoteName('parents.title', 'parent_title'))
            ->select($db->quoteName('editor.name', 'editor'))
            ->from($db->quoteName('#__facileforms_compmenus', 'menus'))
            ->join(
                'LEFT',
                $db->quoteName('#__facileforms_compmenus', 'parents'),
                $db->quoteName('parents.id') . ' = ' . $db->quoteName('menus.parent')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__users', 'editor'),
                $db->quoteName('editor.id') . ' = ' . $db->quoteName('menus.checked_out')
            )
            ->order([$db->quoteName('menus.parent') . ' ASC', $db->quoteName('menus.ordering') . ' ASC']);

        $published = Cast::string($this->getState('filter.published'));

        if (is_numeric($published)) {
            $published = (int) $published;
            $query->where($db->quoteName('menus.published') . ' = :published')
                ->bind(':published', $published, ParameterType::INTEGER);
        }

        $search = trim(Cast::string($this->getState('filter.search')));

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(
                '(' . $db->quoteName('menus.title') . ' LIKE :searchTitle'
                . ' OR ' . $db->quoteName('menus.name') . ' LIKE :searchName)'
            )
                ->bind(':searchTitle', $like)
                ->bind(':searchName', $like);
        }

        return $query;
    }
}
