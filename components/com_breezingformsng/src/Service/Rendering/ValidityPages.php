<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering;

use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\QuickModeThankYouPage;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

\defined('_JEXEC') or die;

/**
 * Takes the pages of the validity period out of a form being displayed: either
 * all of them, so that the navigation never reaches them, or every page but the
 * one shown instead of the closed form. The remaining pages and their elements
 * are numbered again; the stored form is not changed.
 */
final class ValidityPages
{
    /**
     * @param array<string, mixed> $tree  QuickMode tree of the form
     * @param list<int>            $pages Numbers of the pages to keep, in their order
     *
     * @return array{tree: array<string, mixed>, numbers: array<int, int>} The new tree, and old => new page numbers
     */
    public static function keep(array $tree, array $pages): array
    {
        $children = [];
        $numbers = [];
        $thankYouPage = QuickModeThankYouPage::number($tree);

        foreach (\is_array($tree['children'] ?? null) ? $tree['children'] : [] as $child) {
            if (!\is_array($child)) {
                continue;
            }
            $properties = \is_array($child['properties'] ?? null) ? $child['properties'] : [];
            $old = Cast::int($properties['pageNumber'] ?? 0);

            if (!\in_array($old, $pages, true)) {
                continue;
            }

            $new = \count($children) + 1;
            $numbers[$old] = $new;
            $properties['pageNumber'] = $new;
            if ($thankYouPage !== null) {
                $properties['thankYouPage'] = $old === $thankYouPage;
            }
            $child['properties'] = $properties;
            $attributes = \is_array($child['attributes'] ?? null) ? $child['attributes'] : [];
            $attributes['id'] = 'bfQuickModePage' . $new;
            $child['attributes'] = $attributes;
            $children[] = $child;
        }

        $tree['children'] = $children;
        if ($thankYouPage !== null && !isset($numbers[$thankYouPage])) {
            $treeProperties = \is_array($tree['properties'] ?? null) ? $tree['properties'] : [];
            $treeProperties['lastPageThankYou'] = false;
            $tree['properties'] = $treeProperties;
        }

        return ['tree' => $tree, 'numbers' => $numbers];
    }

    /**
     * A page shown instead of the form offers nothing to send or to browse.
     *
     * @param array<string, mixed> $tree
     *
     * @return array<string, mixed>
     */
    public static function withoutActions(array $tree): array
    {
        $properties = \is_array($tree['properties'] ?? null) ? $tree['properties'] : [];
        foreach (
            ['submitInclude', 'cancelInclude', 'pagingInclude', 'lastPageThankYou', 'themebootstrapUseProgress'] as $key
        ) {
            $properties[$key] = false;
        }
        $tree['properties'] = $properties;

        return $tree;
    }

    /**
     * @param array<string, mixed> $tree
     *
     * @return int|null Number of the page shown for a condition, null without one
     */
    public static function pageNumber(array $tree, string $condition): ?int
    {
        return ValidityPeriod::pageFor(
            array_values(array_column(\is_array($tree['children'] ?? null) ? $tree['children'] : [], 'properties')),
            $condition
        );
    }

    /**
     * Numbers of the pages reached by the visitor: those carrying no condition
     * the period sets. A form made of such pages only keeps them all.
     *
     * @param array<string, mixed> $tree
     *
     * @return list<int>
     */
    public static function visible(array $tree, ValidityPeriod $period): array
    {
        $all = [];
        $visible = [];
        $thankYouPage = QuickModeThankYouPage::number($tree);

        foreach (\is_array($tree['children'] ?? null) ? $tree['children'] : [] as $child) {
            $properties = \is_array($child) && \is_array($child['properties'] ?? null) ? $child['properties'] : [];
            $number = Cast::int($properties['pageNumber'] ?? 0);
            $conditions = $properties['validityPages'] ?? [];
            $all[] = $number;

            if ($number === $thankYouPage || !\is_array($conditions) || array_filter($conditions, $period->sets(...)) === []) {
                $visible[] = $number;
            }
        }

        return $visible === [] ? $all : $visible;
    }

    /**
     * The elements of the kept pages, on their new page numbers.
     *
     * @param list<\stdClass>  $rows
     * @param array<int, int>  $numbers Old => new page numbers
     *
     * @return list<\stdClass>
     */
    public static function rows(array $rows, array $numbers): array
    {
        $kept = [];

        foreach ($rows as $row) {
            $old = (int) ($row->page ?? 0);

            if (isset($numbers[$old])) {
                $row = clone $row;
                $row->page = $numbers[$old];
                $kept[] = $row;
            }
        }

        return $kept;
    }

    /**
     * Sends the script written by the editor for a thank-you page to the page
     * that is now the last one. Another script is left as written.
     */
    public static function thankYouScript(string $code, int $lastPage): string
    {
        $pattern = '/^(function ff_\w+_submitted\(status, message\)\{if\(status==0\)\{ff_switchpage\()\d+'
            . '(\);\}else\{alert\(message\);\}\})$/D';

        return preg_replace($pattern, '${1}' . $lastPage . '${2}', $code) ?? $code;
    }
}
