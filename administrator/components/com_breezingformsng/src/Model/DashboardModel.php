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

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Vcmb\Component\BreezingformsNG\Administrator\Service\NgExtensions;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

final class DashboardModel extends BaseDatabaseModel
{
    /**
     * @return list<array<string, mixed>>
     */
    public function getInstalledPluginRows(): array
    {
        $db = $this->getDatabase();
        $type = 'plugin';
        $namePattern = '%BreezingForms%';
        $elementPattern = '%breezingforms%';
        $compatElement = 'bfcompat';
        $query = $db->createQuery()
            ->select([
                $db->quoteName('extension_id'),
                $db->quoteName('name'),
                $db->quoteName('element'),
                $db->quoteName('folder'),
                $db->quoteName('enabled'),
                $db->quoteName('manifest_cache'),
            ])
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = :type')
            ->where(
                '('
                . $db->quoteName('element') . ' LIKE :elementPattern'
                . ' OR ' . $db->quoteName('element') . ' = :compatElement'
                . ' OR ' . $db->quoteName('folder') . ' LIKE :folderPattern'
                . ' OR ' . $db->quoteName('name') . ' LIKE :namePattern'
                . ')'
            )
            ->order([$db->quoteName('folder') . ' ASC', $db->quoteName('element') . ' ASC'])
            ->bind(':type', $type)
            ->bind(':elementPattern', $elementPattern)
            ->bind(':folderPattern', $elementPattern)
            ->bind(':compatElement', $compatElement)
            ->bind(':namePattern', $namePattern);

        return $db->setQuery($query)->loadAssocList() ?: [];
    }

    public function isInstalledPlugin(int $extensionId): bool
    {
        if ($extensionId <= 0) {
            return false;
        }

        foreach ($this->getInstalledPluginRows() as $row) {
            if (Cast::int($row['extension_id'] ?? 0) === $extensionId) {
                return true;
            }
        }

        return false;
    }

    /**
     * True for the site module of the package: the only module whose state BFNG changes.
     */
    public function isPackageModule(int $extensionId): bool
    {
        foreach ($this->getBreezingFormsExtensionRows() as $row) {
            if (Cast::int($row['extension_id'] ?? 0) === $extensionId) {
                return ($row['type'] ?? '') === 'module' && NgExtensions::owns(
                    'module',
                    Cast::string($row['element'] ?? ''),
                    '',
                    Cast::int($row['client_id'] ?? 0)
                );
            }
        }

        return false;
    }

    /**
     * Extensions of BreezingForms NG and the former BreezingForms. Joomla templates can share the site name.
     *
     * @return list<array<string, mixed>>
     */
    public function getBreezingFormsExtensionRows(): array
    {
        $db = $this->getDatabase();
        $namePattern = '%BreezingForms%';
        $elementPattern = '%breezingforms%';
        $compatElement = 'bfcompat';
        $excludedType = 'template';
        $query = $db->createQuery()
            ->select([
                $db->quoteName('extension_id'),
                $db->quoteName('name'),
                $db->quoteName('type'),
                $db->quoteName('element'),
                $db->quoteName('folder'),
                $db->quoteName('client_id'),
                $db->quoteName('enabled'),
                $db->quoteName('manifest_cache'),
            ])
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' <> :excludedType')
            ->where(
                '('
                . $db->quoteName('element') . ' LIKE :elementPattern'
                . ' OR ' . $db->quoteName('element') . ' = :compatElement'
                . ' OR ' . $db->quoteName('folder') . ' LIKE :folderPattern'
                . ' OR ' . $db->quoteName('name') . ' LIKE :namePattern'
                . ')'
            )
            ->order([
                $db->quoteName('type') . ' ASC',
                $db->quoteName('folder') . ' ASC',
                $db->quoteName('element') . ' ASC',
            ])
            ->bind(':elementPattern', $elementPattern)
            ->bind(':folderPattern', $elementPattern)
            ->bind(':compatElement', $compatElement)
            ->bind(':excludedType', $excludedType)
            ->bind(':namePattern', $namePattern);

        return $db->setQuery($query)->loadAssocList() ?: [];
    }
}
