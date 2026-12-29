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

use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Table\Category;
use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Files forms, scripts and pieces in Joomla categories. No item is ever
 * deleted, and a filed item is only moved when its category is gone.
 *
 * The installer requires this file on its own: keep it free of other classes
 * of the component.
 */
final class CategoryFiler
{
    /** Table of the items, by category extension. */
    private const LISTS = [
        'com_breezingformsng' => '#__facileforms_forms',
        'com_breezingformsng.scripts' => '#__facileforms_scripts',
        'com_breezingformsng.pieces' => '#__facileforms_pieces',
    ];

    /** Package identifier of the standard library. */
    private const STANDARD_PACKAGE = 'FF';

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * Files the items that have no category yet under the category of their
     * package, named after the package title, or its identifier when it has
     * none. Items of no package go to "Uncategorised". The package of the
     * standard library carries a file name as title: it gets its own.
     */
    public function fileByPackage(string $uncategorisedTitle, string $standardLibraryTitle): void
    {
        $db = $this->db;

        foreach (self::LISTS as $extension => $table) {
            // New items go to this one, even on a site where nothing is left to file.
            $default = $this->findOrCreate($extension, 'uncategorised', $uncategorisedTitle);
            $query = $db->createQuery()
                ->select('DISTINCT ' . $db->quoteName('package'))
                ->from($db->quoteName($table))
                ->where($db->quoteName('catid') . ' = 0');

            foreach ($db->setQuery($query)->loadColumn() ?: [] as $package) {
                $package = (string) $package;
                $category = $default;

                if (trim($package) !== '') {
                    $query = $db->createQuery()
                        ->select($db->quoteName('title'))
                        ->from($db->quoteName('#__facileforms_packages'))
                        ->where($db->quoteName('id') . ' = :id')
                        ->bind(':id', $package);
                    $title = $package === self::STANDARD_PACKAGE
                        ? $standardLibraryTitle
                        : trim((string) $db->setQuery($query)->loadResult());
                    // The alias comes from the identifier: renaming the category does not duplicate it.
                    $category = $this->findOrCreate(
                        $extension,
                        OutputFilter::stringURLSafe(Cast::string($package)) ?: 'package-' . hash('xxh128', Cast::string($package)),
                        $title !== '' ? $title : trim(Cast::string($package))
                    );
                }

                $query = $db->createQuery()
                    ->update($db->quoteName($table))
                    ->set($db->quoteName('catid') . ' = ' . $category)
                    ->where($db->quoteName('catid') . ' = 0')
                    ->where($db->quoteName('package') . ' = :package')
                    ->bind(':package', $package);
                $db->setQuery($query)->execute();
            }
        }
    }

    /** Moves the items of deleted categories to "Uncategorised". */
    public function refileOrphans(string $extension, string $uncategorisedTitle): void
    {
        $table = self::LISTS[$extension] ?? null;

        if ($table === null) {
            return;
        }

        $db = $this->db;
        $default = $this->findOrCreate($extension, 'uncategorised', $uncategorisedTitle);
        $categories = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = ' . $db->quote($extension));
        $query = $db->createQuery()
            ->update($db->quoteName($table))
            ->set($db->quoteName('catid') . ' = ' . $default)
            // 0 is left to the filing by package.
            ->where($db->quoteName('catid') . ' > 0')
            ->where($db->quoteName('catid') . ' NOT IN (' . $categories . ')');
        $db->setQuery($query)->execute();
    }

    /** The id of the category with this alias, created at the root when missing. */
    private function findOrCreate(string $extension, string $alias, string $title): int
    {
        $db = $this->db;
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = :extension')
            ->where($db->quoteName('alias') . ' = :alias')
            ->bind(':extension', $extension)
            ->bind(':alias', $alias);
        $id = (int) $db->setQuery($query)->loadResult();

        if ($id > 0) {
            return $id;
        }

        $category = new Category($db);
        $category->setLocation(1, 'last-child');
        $data = [
            'extension' => $extension,
            'title' => $title,
            'alias' => $alias,
            'description' => '',
            'published' => 1,
            'access' => 1,
            'params' => '{}',
            'metadata' => '{}',
            'language' => '*',
        ];

        if (
            !$category->bind($data) || !$category->check() || !$category->store()
            || !$category->rebuildPath($category->id)
        ) {
            throw new \RuntimeException('Unable to create the category "' . Cast::string($alias) . '".');
        }

        return (int) $category->id;
    }
}
