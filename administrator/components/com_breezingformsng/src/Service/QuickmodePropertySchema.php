<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * Storage contract for editor properties, independent of code permissions.
 * HTML controls and existing forms use strings, numbers, booleans and null.
 * Composite properties must opt into an explicit schema; unknown properties
 * and translation keys cannot introduce arrays or objects by default.
 * Tree containers (attributes, data, children) are not business properties.
 */
final class QuickmodePropertySchema
{
    /** The same node contract at the editor-save and package-import boundaries. */
    public static function assertTree(mixed $node): void
    {
        if (
            !is_array($node)
            || !is_array($node['attributes'] ?? null)
            || !is_string($node['attributes']['id'] ?? null)
            || !is_array($node['properties'] ?? null)
        ) {
            throw new \UnexpectedValueException('QuickMode tree node has an invalid shape.');
        }

        /** @var array<string, mixed> $properties */
        $properties = $node['properties'];
        self::assertProperties($properties);

        if (!array_key_exists('children', $node)) {
            return;
        }

        if (!is_array($node['children']) || !array_is_list($node['children'])) {
            throw new \UnexpectedValueException('QuickMode tree children must be a list.');
        }

        foreach ($node['children'] as $child) {
            self::assertTree($child);
        }
    }

    /** @param array<string, mixed> $properties */
    public static function assertProperties(array $properties): void
    {
        if (array_is_list($properties) || !in_array($properties['type'] ?? null, ['root', 'page', 'section', 'element'], true)) {
            throw new \UnexpectedValueException('Editor properties must describe a known node type.');
        }

        foreach ($properties as $key => $value) {
            if ($key === 'validityPages') {
                if (($properties['type'] ?? '') !== 'page' || !is_array($value) || !array_is_list($value)) {
                    throw new \UnexpectedValueException('Invalid page validity list.');
                }
                foreach ($value as $condition) {
                    if (!is_string($condition) || !in_array($condition, ['before', 'after', 'full'], true)) {
                        throw new \UnexpectedValueException('Invalid page validity condition.');
                    }
                }
                continue;
            }
            if ($value !== null && !is_scalar($value)) {
                throw new \UnexpectedValueException('An element text value must be scalar.');
            }
        }
    }
}
