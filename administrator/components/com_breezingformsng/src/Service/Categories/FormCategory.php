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
 * The Joomla category a form is filed under.
 */
final class FormCategory
{
    public const EXTENSION = 'com_breezingformsng';

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * The requested category when it is one of the forms, else the default
     * one; 0 when the site has none.
     */
    public function resolve(int $catid): int
    {
        $extension = self::EXTENSION;
        $fallback = 'uncategorised';
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__categories'))
            ->where($this->db->quoteName('extension') . ' = :extension')
            ->where(
                '(' . $this->db->quoteName('id') . ' = :catid OR '
                . $this->db->quoteName('alias') . ' = :fallback)'
            )
            ->bind(':extension', $extension)
            ->bind(':catid', $catid, ParameterType::INTEGER)
            ->bind(':fallback', $fallback);
        $found = array_map('intval', $this->db->setQuery($query)->loadColumn() ?: []);

        return \in_array($catid, $found, true) ? $catid : ($found[0] ?? 0);
    }
}
