<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode;

use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** Resolves the completion page without changing stored page numbers or order. */
final class QuickModeThankYouPage
{
    /** @param array<mixed> $tree */
    public static function number(array $tree): ?int
    {
        $pages = self::pages($tree);
        $properties = is_array($tree['properties'] ?? null) ? $tree['properties'] : [];
        if (empty($properties['lastPageThankYou']) || count($pages) < 2) {
            return null;
        }

        foreach ($pages as $page) {
            if (($page['properties']['thankYouPage'] ?? false) === true) {
                return Cast::int($page['properties']['pageNumber']);
            }
        }

        return Cast::int($pages[count($pages) - 1]['properties']['pageNumber']);
    }

    /**
     * @param array<mixed> $tree
     * @return list<int>
     */
    public static function inputPages(array $tree): array
    {
        $thankYou = self::number($tree);
        $numbers = [];
        foreach (self::pages($tree) as $page) {
            $number = Cast::int($page['properties']['pageNumber']);
            if ($number !== $thankYou) {
                $numbers[] = $number;
            }
        }

        return $numbers;
    }

    /** @param array<mixed> $tree */
    public static function firstInputPage(array $tree): int
    {
        return self::inputPages($tree)[0] ?? 1;
    }

    /** @param array<mixed> $tree */
    public static function previous(array $tree, int $current): ?int
    {
        $pages = self::inputPages($tree);
        $index = array_search($current, $pages, true);

        return $index === false || $index === 0 ? null : $pages[$index - 1];
    }

    /** @param array<mixed> $tree */
    public static function next(array $tree, int $current): ?int
    {
        $pages = self::inputPages($tree);
        $index = array_search($current, $pages, true);

        return $index === false ? null : ($pages[$index + 1] ?? null);
    }

    /**
     * @param array<mixed> $tree
     * @param list<\stdClass> $rows
     * @return list<\stdClass>
     */
    public static function inputRows(array $tree, array $rows): array
    {
        $thankYouPage = self::number($tree);

        return $thankYouPage === null ? $rows : array_values(array_filter(
            $rows,
            static fn (\stdClass $row): bool => (int) $row->page !== $thankYouPage
        ));
    }

    /**
     * @param array<mixed> $tree
     * @return list<array{properties: array<mixed>}>
     */
    private static function pages(array $tree): array
    {
        $pages = [];
        foreach (is_array($tree['children'] ?? null) ? $tree['children'] : [] as $index => $page) {
            if (!is_array($page)) {
                continue;
            }
            $page['properties'] = is_array($page['properties'] ?? null) ? $page['properties'] : [];
            $page['properties']['pageNumber'] = Cast::int($page['properties']['pageNumber'] ?? (Cast::int($index) + 1));
            $pages[] = $page;
        }

        return $pages;
    }
}
