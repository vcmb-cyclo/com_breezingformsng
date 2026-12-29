<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

class FormsModel extends ListModel
{
    private const array SORTS = [
        'id', 'title', 'name', 'category_title', 'pages', 'debug_mode', 'published', 'ordering', 'modified',
        'modified_by', 'created', 'created_by',
    ];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] ??= [...self::SORTS, 'category_id'];

        parent::__construct($config, $factory);
    }

    private function db(): DatabaseInterface
    {
        return $this->getDatabase();
    }

    #[\Override]
    protected function populateState($ordering = 'ordering', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);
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
        $db = $this->db();
        $editor = $db->createQuery()
            ->select($db->quoteName('editor.name'))
            ->from($db->quoteName('#__users', 'editor'))
            ->where($db->quoteName('editor.id') . ' = ' . $db->quoteName('#__facileforms_forms.checked_out'));
        $query = $db->createQuery()
            ->select($db->quoteName([
                'id', 'title', 'name', 'package', 'pages', 'debug_mode', 'published', 'ordering', 'modified',
                'modified_by', 'created', 'created_by', 'checked_out', 'checked_out_time',
            ]))
            ->select('(' . $editor . ') AS ' . $db->quoteName('editor'))
            // Sub-queries keep the unqualified columns of the form unambiguous.
            ->select('(' . $db->createQuery()
                ->select($db->quoteName('category.title'))
                ->from($db->quoteName('#__categories', 'category'))
                ->where($db->quoteName('category.id') . ' = ' . $db->quoteName('#__facileforms_forms.catid'))
                . ') AS ' . $db->quoteName('category_title'))
            // Only a flag: the processed template of a legacy form can be large.
            ->select('CASE WHEN TRIM(' . $db->quoteName('template_code_processed') . ") = 'QuickMode' THEN 1 ELSE 0 END AS "
                . $db->quoteName('is_quickmode'))
            ->from($db->quoteName('#__facileforms_forms'));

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
            // Trashed forms show only in the trash filter or with "All".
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

        $ordering = Cast::string($this->getState('list.ordering', 'ordering'));
        $ordering = in_array($ordering, self::SORTS, true) ? $ordering : 'ordering';
        $direction = strtoupper(Cast::string($this->getState('list.direction', 'ASC'))) === 'DESC' ? 'DESC' : 'ASC';

        return $query->order($db->quoteName($ordering) . ' ' . $direction . ', ' . $db->quoteName('id') . ' DESC');
    }

    /**
     * @return list<\stdClass>
     */
    public function getScripts(string $type): array
    {
        $db = $this->db();
        $q  = $db->createQuery()
            ->select($db->quoteName(['id', 'package', 'name', 'title', 'description']))
            ->select("CONCAT(" . $db->quoteName('package') . ", '::', " . $db->quoteName('name') . ") AS text")
            ->from($db->quoteName('#__facileforms_scripts'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('type') . ' = ' . $db->quote($type))
            ->order('text, ' . $db->quoteName('id') . ' DESC');

        return $db->setQuery($q)->loadObjectList() ?: [];
    }

    /**
     * @return list<\stdClass>
     */
    public function getPieces(string $type): array
    {
        $db = $this->db();
        $q  = $db->createQuery()
            ->select($db->quoteName(['id', 'package', 'name', 'title', 'description']))
            ->select("CONCAT(" . $db->quoteName('package') . ", '::', " . $db->quoteName('name') . ") AS text")
            ->from($db->quoteName('#__facileforms_pieces'))
            ->where($db->quoteName('published') . ' = 1')
            ->where($db->quoteName('type') . ' = ' . $db->quote($type))
            ->order('text, ' . $db->quoteName('id') . ' DESC');

        return $db->setQuery($q)->loadObjectList() ?: [];
    }
}
