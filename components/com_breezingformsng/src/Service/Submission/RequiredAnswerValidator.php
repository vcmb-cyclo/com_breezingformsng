<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Submission;

use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\QuickModeThankYouPage;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Server-side check of the required select, radio and number fields.
 *
 * Only the fields marked as such are checked: forms made before the marker keep
 * accepting what their scripts allow. The browser alone knows what a visitor
 * saw, so a field that may have been hidden is never demanded.
 *
 * Pure logic, no Joomla dependency.
 */
final class RequiredAnswerValidator
{
    /** QuickMode property asking for the server-side check of a required field. */
    public const MARKER = 'bfngServerRequired';

    /** The element types that can carry the marker. */
    public const TYPES = ['bfSelect', 'bfRadioGroup', 'bfNumberInput', 'bfCheckbox'];

    /** The standard validation of a required checkbox: it must be ticked. */
    public const CHECKBOX_CHECK = 'ff_checked';

    /** The standard validation script that makes a field of this type required. */
    public static function requiredCheck(string $bfType): string
    {
        return $bfType === 'bfCheckbox' ? self::CHECKBOX_CHECK : 'ff_valuenotempty';
    }

    private const RULE = '/^turn (on|off) element (\S+) if (\S+) (is|isnot) (.+)$/D';

    /**
     * @param array<mixed> $tree The QuickMode structure of the form.
     * @param callable(string): list<string> $posted The values posted for a field name.
     * @return array{name: string, label: string, message: string}|null The first required field left unanswered.
     */
    public function firstUnanswered(array $tree, callable $posted): ?array
    {
        $root = \is_array($tree['properties'] ?? null) ? $tree['properties'] : [];
        $pages = \is_array($tree['children'] ?? null) ? array_values(array_filter($tree['children'], 'is_array')) : [];
        // The thank-you page is shown after the submission: nothing on it is posted.
        $thankYouPage = QuickModeThankYouPage::number($tree);
        $rules = \is_string($root['toggleFields'] ?? null) ? $root['toggleFields'] : '';

        // Direct children of a page only: a section can be hidden as a whole.
        foreach ($pages as $index => $page) {
            $pageProperties = \is_array($page['properties'] ?? null) ? $page['properties'] : [];
            $pageNumber = Cast::int($pageProperties['pageNumber'] ?? ($index + 1));
            if ($thankYouPage !== null && $pageNumber === $thankYouPage) {
                continue;
            }
            foreach (\is_array($page['children'] ?? null) ? $page['children'] : [] as $node) {
                if (!\is_array($node)) {
                    continue;
                }
                $properties = \is_array($node['properties'] ?? null) ? $node['properties'] : [];
                $name = \is_string($properties['bfName'] ?? null) ? $properties['bfName'] : '';
                if (
                    $name === '' || !$this->isChecked($properties)
                    || $this->mayBeHidden($rules, $name, $posted)
                    || $this->isAnswered($posted($name))
                ) {
                    continue;
                }

                return [
                    'name' => $name,
                    'label' => \is_string($properties['label'] ?? null) ? $properties['label'] : $name,
                    'message' => \is_string($properties['validationMessage'] ?? null)
                        ? $properties['validationMessage']
                        : '',
                ];
            }
        }

        return null;
    }

    /**
     * The marker alone is not enough: a field made optional again in the editor keeps it.
     *
     * @param array<mixed> $properties
     */
    private function isChecked(array $properties): bool
    {
        return ($properties[self::MARKER] ?? false) === true
            && \in_array($properties['bfType'] ?? '', self::TYPES, true)
            && ($properties['validationFunctionName'] ?? '') === self::requiredCheck((string) $properties['bfType'])
            && Cast::int($properties['validationCondition'] ?? 0) === 1;
    }

    /** @param list<string> $values */
    private function isAnswered(array $values): bool
    {
        foreach ($values as $value) {
            if (trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the visibility rules may have hidden the field. The browser keeps the
     * last state a rule gave, so the posted values prove that the field was shown
     * only when a rule that shows it matches and none that hides it does. A rule
     * this check cannot read counts as hiding.
     *
     * @param callable(string): list<string> $posted
     */
    private function mayBeHidden(string $rules, string $name, callable $posted): bool
    {
        $targeted = false;
        $shown = false;

        foreach (explode("\n", str_replace("\r", '', $rules)) as $line) {
            $line = trim($line);
            if (preg_match('/(?<![A-Za-z0-9_])' . preg_quote($name, '/') . '(?![A-Za-z0-9_])/i', $line) !== 1) {
                continue;
            }
            if (preg_match(self::RULE, $line, $rule) !== 1) {
                return true;
            }
            [, $state, $target, $source, $operator, $value] = $rule;
            if (strcasecmp($target, $name) !== 0) {
                // The field is only the one the rule tests.
                if (strcasecmp($source, $name) === 0) {
                    continue;
                }

                return true;
            }
            if (str_starts_with($value, '!') || str_starts_with($value, '#')) {
                return true;
            }

            $targeted = true;
            $matches = \in_array($value, $posted($source), true) === ($operator === 'is');
            if ($matches && $state === 'off') {
                return true;
            }
            $shown = $shown || $matches;
        }

        return $targeted && !$shown;
    }
}
