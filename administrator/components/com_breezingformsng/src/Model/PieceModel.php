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

use Vcmb\Component\BreezingformsNG\Site\Service\User\UserValueExpression;

class PieceModel extends PackageItemModel
{
    #[\Override]
    protected function namedByIdentifier(): bool
    {
        return true;
    }

    /**
     * Piece types with the language key of their name.
     */
    public const array TYPES = [
        'Untyped' => 'COM_BREEZINGFORMSNG_PIECES_UNTYPED',
        'Before Form' => 'COM_BREEZINGFORMSNG_PIECES_BEFOREFORM',
        'After Form' => 'COM_BREEZINGFORMSNG_PIECES_AFTERFORM',
        'Begin Submit' => 'COM_BREEZINGFORMSNG_PIECES_BEGINSUBMIT',
        'End Submit' => 'COM_BREEZINGFORMSNG_PIECES_ENDSUBMIT',
        UserValueExpression::PIECE_TYPE => 'COM_BREEZINGFORMSNG_PIECES_USERVALUE',
    ];

    /**
     * Number of forms that run this piece, whichever of the four piece slots holds it.
     */
    public function countForms(int $pieceId): int
    {
        if ($pieceId < 1) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__facileforms_forms'));
        $or = [];

        foreach (['piece1id', 'piece2id', 'piece3id', 'piece4id'] as $column) {
            $or[] = $db->quoteName($column) . ' = :pieceId';
        }

        $query->where('(' . implode(' OR ', $or) . ')')
            ->bind(':pieceId', $pieceId, \Joomla\Database\ParameterType::INTEGER);
        $db->setQuery($query);

        return (int) $db->loadResult();
    }
}
