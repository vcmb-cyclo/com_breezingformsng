<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp;

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Reorders the pages of a managed QuickMode tree, or the fields of its pages.
 * Nodes are only moved: none of their settings is rewritten, apart from the
 * positions QuickMode derives from the order.
 *
 * @phpstan-import-type QuickModePage from McpQuickModeTree
 */
final class McpReorder
{
    /**
     * @param list<QuickModePage> $pages
     * @return list<QuickModePage>
     * @throws ToolException
     */
    public static function pages(array $pages, mixed $order): array
    {
        if (!is_array($order) || !array_is_list($order) || !self::isPermutation($order, range(1, count($pages)))) {
            throw new ToolException(sprintf(
                'The page order must list each of the %d existing page numbers exactly once.',
                count($pages)
            ));
        }

        $result = [];
        foreach ($order as $index => $number) {
            $page = $pages[(int) $number - 1];
            $page['attributes']['id'] = 'bfQuickModePage' . ($index + 1);
            $page['properties']['pageNumber'] = $index + 1;
            $result[] = $page;
        }

        return $result;
    }

    /**
     * @param list<QuickModePage> $pages
     * @return list<QuickModePage>
     * @throws ToolException
     */
    public static function fields(array $pages, mixed $orders): array
    {
        if (!is_array($orders) || !array_is_list($orders) || $orders === [] || count($orders) > 20) {
            throw new ToolException('The field order must be a list of 1 to 20 pages with their field names.');
        }

        $done = [];
        foreach ($orders as $order) {
            $number = is_array($order) ? ($order['page'] ?? null) : null;
            if (!is_int($number) || $number < 1 || $number > count($pages) || isset($done[$number])) {
                throw new ToolException('Each field order must identify a different existing page.');
            }
            $done[$number] = true;

            $nodes = [];
            foreach ($pages[$number - 1]['children'] as $node) {
                $nodes[strtolower(Cast::string($node['properties']['bfName']))] = $node;
            }
            $names = $order['fields'] ?? null;
            $keys = is_array($names) && array_is_list($names)
                ? array_map(static fn (mixed $name): string => is_string($name) ? strtolower(trim($name)) : '', $names)
                : null;
            if ($keys === null || !self::isPermutation($keys, array_map('strval', array_keys($nodes)))) {
                throw new ToolException(sprintf(
                    'The field order of page %d must list each of its fields exactly once.',
                    $number
                ));
            }

            $children = [];
            foreach ($keys as $index => $key) {
                $node = $nodes[$key];
                $node['properties']['orderNumber'] = $index + 1;
                $children[] = $node;
            }
            $page = $pages[$number - 1];
            $page['children'] = $children;
            array_splice($pages, $number - 1, 1, [$page]);
        }

        return $pages;
    }

    /**
     * A rule whose tested field was above the field it shows or hides must keep it
     * there: below it, the visitor would see the effect before the question.
     *
     * @param list<QuickModePage> $before
     * @param list<QuickModePage> $after
     * @param array{rules: list<array{target: string, source: string, operator: string, value: string, visible: bool}>,
     *              supported: bool} $visibility
     * @throws ToolException
     */
    public static function assertRulesKept(array $before, array $after, array $visibility): void
    {
        if (!$visibility['supported']) {
            throw new ToolException(
                'This form has visibility rules that MCP cannot read, so it cannot tell whether a reorder keeps them. '
                . 'Reorder it in the QuickMode editor.'
            );
        }

        $old = self::positions($before);
        $new = self::positions($after);
        foreach ($visibility['rules'] as $rule) {
            $source = strtolower($rule['source']);
            $target = strtolower($rule['target']);
            if (($old[$source] ?? 0) < ($old[$target] ?? 0) && ($new[$source] ?? 0) > ($new[$target] ?? 0)) {
                throw new ToolException(sprintf(
                    'This order would invalidate a visibility rule: the field "%s" must stay before "%s".',
                    $rule['source'],
                    $rule['target']
                ));
            }
        }
    }

    /**
     * @param list<QuickModePage> $pages
     * @return array<string, int> Reading position of each field, by lower-case name.
     */
    private static function positions(array $pages): array
    {
        $positions = [];
        $position = 0;
        foreach ($pages as $page) {
            foreach ($page['children'] as $node) {
                $positions[strtolower(Cast::string($node['properties']['bfName']))] = ++$position;
            }
        }

        return $positions;
    }

    /**
     * @param array<mixed> $given
     * @param list<int>|list<string> $expected
     */
    private static function isPermutation(array $given, array $expected): bool
    {
        if (count($given) !== count($expected)) {
            return false;
        }
        foreach ($given as $item) {
            $index = array_search($item, $expected, true);
            if ($index === false) {
                return false;
            }
            unset($expected[$index]);
        }

        return true;
    }
}
