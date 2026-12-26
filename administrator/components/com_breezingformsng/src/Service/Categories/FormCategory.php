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

namespace Vcmb\Component\BreezingformsNG\Administrator\Service\Categories;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The Joomla category a form, a script or a piece is filed under.
 */
final class FormCategory
{
    public const EXTENSION = 'com_breezingformsng';

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly string $extension = self::EXTENSION
    ) {
    }

    /**
     * The requested category when it is one of the list, else the default
     * one; 0 when the site has none.
     */
    public function resolve(int $catid): int
    {
        $extension = $this->extension;
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'alias', 'published']))
            ->from($this->db->quoteName('#__categories'))
            ->where($this->db->quoteName('extension') . ' = :extension')
            ->where(
                '(' . $this->db->quoteName('id') . ' = :catid OR '
                . $this->db->quoteName('published') . ' = 1)'
            )
            ->order($this->db->quoteName('lft'))
            ->bind(':extension', $extension)
            ->bind(':catid', $catid, ParameterType::INTEGER);

        return self::pick($catid, $this->db->setQuery($query)->loadAssocList() ?: []);
    }

    /**
     * The requested category if it exists; otherwise a published one, Uncategorised
     * first: the site refuses a form whose category is unpublished or missing.
     *
     * @param list<array{id: int|string, alias: string, published: int|string}> $categories in tree order
     */
    public static function pick(int $catid, array $categories): int
    {
        $first = 0;
        $uncategorised = null;

        foreach ($categories as $category) {
            $id = (int) $category['id'];

            if ($catid > 0 && $id === $catid) {
                return $id;
            }

            if ((int) $category['published'] !== 1) {
                continue;
            }

            if ($category['alias'] === 'uncategorised') {
                $uncategorised ??= $id;
            }

            $first = $first ?: $id;
        }

        return $uncategorised ?? $first;
    }
}
