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
     * The requested category when it is one of the list, else a published one,
     * Uncategorised first (the site refuses a form whose category is unpublished
     * or missing); 0 when the site has none.
     */
    public function resolve(int $catid): int
    {
        $extension = $this->extension;
        $fallback = 'uncategorised';
        $db = $this->db;
        $order = 'CASE WHEN ' . $db->quoteName('id') . ' = :requested THEN 0 WHEN '
            . $db->quoteName('alias') . ' = :fallback THEN 1 ELSE 2 END';
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = :extension')
            ->where('(' . $db->quoteName('id') . ' = :catid OR ' . $db->quoteName('published') . ' = 1)')
            ->order($order)
            ->order($db->quoteName('lft'))
            ->bind(':extension', $extension)
            ->bind(':catid', $catid, ParameterType::INTEGER)
            ->bind(':requested', $catid, ParameterType::INTEGER)
            ->bind(':fallback', $fallback);
        $found = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);

        return $found[0] ?? 0;
    }
}
