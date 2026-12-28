<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** Builds an editable QuickMode tree without modifying the source records. */
final class LegacyFormConverter
{
    /**
     * Explain unsafe fields before any copy is written. Whole-form validation
     * still decides convertibility, including duplicate names and radio groups.
     *
     * @param array<string, mixed> $form
     * @param list<array<string, mixed>> $elements
     * @return list<array{reason: string, id: int, name: string, type: string}>
     */
    public function inspect(array $form, array $elements): array
    {
        try {
            $this->convert($form, $elements);
            return [];
        } catch (\DomainException $exception) {
            $blockers = [$this->blocker($exception)];
        }

        // A whole-form failure stops at the first field. Report the other
        // individually unsafe fields as well, without inferring their values.
        foreach ($elements as $element) {
            if (($element['type'] ?? '') === 'Radio Button') {
                continue;
            }
            try {
                $this->convert($form, [$element]);
            } catch (\DomainException $exception) {
                $blocker = $this->blocker($exception);
                if ($blocker['id'] !== 0 && !in_array($blocker, $blockers, true)) {
                    $blockers[] = $blocker;
                }
            }
        }

        return $blockers;
    }

    /** @return array{reason: string, id: int, name: string, type: string} */
    private function blocker(\DomainException $exception): array
    {
        return [
            'reason' => $exception->getMessage(),
            'id' => $exception instanceof LegacyFormConversionException ? $exception->elementId : 0,
            'name' => $exception instanceof LegacyFormConversionException ? $exception->elementName : '',
            'type' => $exception instanceof LegacyFormConversionException ? $exception->elementType : '',
        ];
    }

    /**
     * @param array<string, mixed> $form
     * @param list<array<string, mixed>> $elements
     * @return array<string, mixed>
     * @throws \DomainException When an element cannot be safely represented.
     */
    public function convert(array $form, array $elements): array
    {
        $pageCount = Cast::int($form['pages'] ?? 1);
        if ($pageCount < 1 || $pageCount > 100 || $elements === []) {
            throw new \DomainException('invalid_form');
        }

        $title = Cast::string($form['title'] ?? '');
        $root = [
            'attributes' => [
                'class' => 'bfQuickModeRootClass', 'id' => 'bfQuickModeRoot', 'mdata' => '{"type":"root"}',
            ],
            'properties' => [
                'type' => 'root', 'title' => $title, 'name' => Cast::string($form['name'] ?? ''),
                'description' => Cast::string($form['description'] ?? ''),
                'rollover' => true, 'rolloverColor' => '#ffc', 'toggleFields' => '',
                'mailNotification' => (bool) ($form['emailntf'] ?? false),
                'mailRecipient' => Cast::string($form['emailadr'] ?? ''), 'submitInclude' => true,
                'submitLabel' => 'submit', 'cancelInclude' => false, 'cancelLabel' => 'reset',
                'pagingInclude' => true, 'pagingNextLabel' => 'next', 'pagingPrevLabel' => 'back',
                'theme' => 'default', 'themebootstrap' => '', 'themebootstrapbefore' => '',
                'themebootstrapLabelTop' => false, 'themebootstrapThemeEngine' => 'bootstrap',
                'themebootstrapUseHeroUnit' => false, 'themebootstrapUseWell' => false,
                'themebootstrapUseProgress' => false, 'fadeIn' => false, 'lastPageThankYou' => false,
                'submittedScriptCondidtion' => 0, 'submittedScriptCode' => '',
                'useErrorAlerts' => false, 'useDefaultErrors' => true, 'useBalloonErrors' => false,
                'joomlaHint' => false,
            ],
            'state' => 'open', 'data' => ['title' => $title], 'children' => [],
        ];
        for ($page = 1; $page <= $pageCount; $page++) {
            $root['children'][] = [
                'attributes' => ['class' => 'bfQuickModePageClass', 'id' => 'bfQuickModePage' . $page,
                    'mdata' => '{"deletable":true,"type":"page"}'],
                'properties' => [
                    'type' => 'page', 'pageNumber' => $page, 'title' => 'Page ' . $page,
                    'name' => 'page' . $page, 'pageIntro' => '',
                ],
                'state' => 'open', 'data' => ['title' => 'Page ' . $page], 'children' => [],
            ];
        }

        usort($elements, static fn (array $a, array $b): int =>
            [Cast::int($a['page'] ?? 0), Cast::int($a['ordering'] ?? 0), Cast::int($a['id'] ?? 0)]
            <=> [Cast::int($b['page'] ?? 0), Cast::int($b['ordering'] ?? 0), Cast::int($b['id'] ?? 0)]);
        $elements = $this->groupClassicRadios($form, $elements);
        $names = [];
        foreach ($elements as $index => $element) {
            $page = Cast::int($element['page'] ?? 0);
            $name = Cast::string($element['name'] ?? '');
            $nameKey = mb_strtolower($name, 'UTF-8');
            if (
                $page < 1 || $page > $pageCount || $name === '' || isset($names[$nameKey])
                || in_array($nameKey, ['bffakename', 'bffakename2', 'bffakename3', 'bffakename4'], true)
                || Cast::int($element['published'] ?? 0) !== 1
            ) {
                throw new LegacyFormConversionException(
                    'invalid_element',
                    Cast::int($element['id'] ?? 0),
                    $name,
                    Cast::string($element['type'] ?? '')
                );
            }
            $names[$nameKey] = true;
            try {
                $root['children'][$page - 1]['children'][] = $this->convertElement($element, $index + 1);
            } catch (\DomainException $exception) {
                throw new LegacyFormConversionException(
                    $exception->getMessage(),
                    Cast::int($element['id'] ?? 0),
                    $name,
                    Cast::string($element['type'] ?? ''),
                );
            }
        }

        return $root;
    }

    /**
     * @param array<string, mixed> $element
     * @return array<string, mixed>
     */
    private function convertElement(array $element, int $number): array
    {
        $types = ['Text' => 'bfTextfield', 'Textarea' => 'bfTextarea', 'Hidden Input' => 'bfHidden',
            'Checkbox' => 'bfCheckbox', 'Select List' => 'bfSelect', '__classic_radio_group' => 'bfRadioGroup'];
        $type = Cast::string($element['type'] ?? '');
        if (!isset($types[$type])) {
            throw new \DomainException('unsupported_type');
        }

        foreach (
            ['script1cond', 'script1id', 'script1code', 'script1flag1', 'script1flag2',
            'script2cond', 'script2id', 'script2code', 'script2flag1', 'script2flag2',
            'script2flag3', 'script2flag4', 'script2flag5',
            'script3cond', 'script3id', 'script3code', 'script3msg'] as $key
        ) {
            if (!empty($element[$key])) {
                throw new \DomainException('unsupported_scripts');
            }
        }
        foreach (['data3', 'class1', 'class2'] as $key) {
            if (isset($element[$key]) && Cast::string($element[$key]) !== '') {
                throw new \DomainException('unsupported_options');
            }
        }
        if (
            !in_array($type, ['Select List', '__classic_radio_group'], true)
            && isset($element['data2']) && Cast::string($element['data2']) !== ''
        ) {
            throw new \DomainException('unsupported_options');
        }
        if ($type !== 'Text' && !empty($element['mailbackfile'])) {
            throw new \DomainException('unsupported_options');
        }
        if (!in_array($type, ['Text', 'Select List'], true) && !empty($element['mailback'])) {
            throw new \DomainException('unsupported_options');
        }
        if (in_array($type, ['Textarea', 'Hidden Input'], true) && !empty($element['flag1'])) {
            throw new \DomainException('unsupported_options');
        }
        // The meaning of flag2 differs between historical editors and types;
        // readonly in QuickMode does not preserve disabled-field submission semantics.
        if (!empty($element['flag2'])) {
            throw new \DomainException('unsupported_options');
        }
        if (str_contains(Cast::string($element['data1'] ?? ''), '<?php')) {
            throw new \DomainException('unsupported_options');
        }

        $id = 'bfLegacyElement' . $number;
        $label = Cast::string($element['title'] ?? '');
        $properties = [
            'type' => 'element', 'bfType' => $types[$type], 'label' => $label,
            'labelPosition' => 'left', 'bfName' => Cast::string($element['name']), 'dbId' => 0,
            'orderNumber' => -1, 'tabIndex' => -1, 'logging' => (bool) ($element['logging'] ?? true),
            'hideLabel' => $type === 'Hidden Input', 'required' => false, 'hint' => '', 'off' => false,
            'readonly' => (bool) ($element['flag2'] ?? false), 'value' => Cast::string($element['data1'] ?? ''),
            'validationCondition' => 0, 'validationId' => 0, 'validationCode' => '',
            'validationMessage' => '',
            'validationFunctionName' => '', 'initCondition' => 0, 'initId' => 0, 'initCode' => '',
            'initFunctionName' => '', 'initFormEntry' => 0, 'initPageEntry' => 0, 'actionCondition' => 0,
            'actionId' => 0, 'actionCode' => '', 'actionFunctionName' => '', 'actionClick' => 0,
            'actionBlur' => 0, 'actionChange' => 0, 'actionFocus' => 0,
            'actionSelect' => 0, 'hideInMailback' => false,
        ];
        if ($type === 'Text') {
            $properties += ['placeholder' => '', 'maxLength' => '', 'size' => '',
                'password' => (bool) ($element['flag1'] ?? false),
                'mailback' => (bool) ($element['mailback'] ?? false), 'mailbackAsSender' => false,
                'mailbackfile' => Cast::string($element['mailbackfile'] ?? '')];
        } elseif ($type === 'Textarea') {
            $properties += ['placeholder' => '', 'is_html' => false, 'width' => '', 'height' => '',
                'maxlength' => 0, 'showMaxlengthCounter' => true];
        } elseif ($type === 'Checkbox') {
            $properties += ['checked' => (bool) ($element['flag1'] ?? false),
                'mailbackAccept' => false, 'mailbackConnectWith' => ''];
        } elseif ($type === 'Select List') {
            $size = Cast::string($element['data1'] ?? '');
            if ($size !== '' && $size !== '1') {
                throw new \DomainException('unsupported_options');
            }
            $properties += ['list' => $this->convertSelectOptions(Cast::string($element['data2'] ?? '')),
                'multiple' => (bool) ($element['flag1'] ?? false),
                'mailback' => (bool) ($element['mailback'] ?? false), 'width' => '', 'height' => ''];
        } elseif ($type === '__classic_radio_group') {
            $properties['hideLabel'] = true;
            $properties['group'] = Cast::string($element['data2']);
            $properties['wrap'] = false;
        }

        return ['attributes' => ['class' => 'bfQuickModeElementClass', 'id' => $id,
            'mdata' => '{"deletable":true,"type":"element"}'],
            'data' => ['title' => $label], 'properties' => $properties];
    }

    /**
     * The Classic renderer uses an empty processed template; Easy Mode stores
     * its captions in HTML, so its radios cannot be reconstructed from rows.
     *
     * @param array<string, mixed> $form
     * @param list<array<string, mixed>> $elements
     * @return list<array<string, mixed>>
     */
    private function groupClassicRadios(array $form, array $elements): array
    {
        $result = [];
        for ($i = 0, $count = count($elements); $i < $count; $i++) {
            $first = $elements[$i];
            if (($first['type'] ?? '') === '__classic_radio_group') {
                throw new LegacyFormConversionException(
                    'unsupported_type',
                    Cast::int($first['id'] ?? 0),
                    Cast::string($first['name'] ?? ''),
                    (string) $first['type'],
                );
            }
            if (($first['type'] ?? '') !== 'Radio Button') {
                $result[] = $first;
                continue;
            }
            $name = Cast::string($first['name'] ?? '');
            $page = Cast::int($first['page'] ?? 0);
            $reason = 'unsupported_options';
            $current = $first;
            try {
                if (
                    trim(Cast::string($form['template_code_processed'] ?? '')) !== ''
                    || trim(Cast::string($form['template_code'] ?? '')) !== ''
                    || !in_array(trim(Cast::string($form['template_areas'] ?? '')), ['', '[]', 'null'], true)
                ) {
                    throw new \DomainException($reason);
                }
                $options = [];
                $values = [];
                $checkedCount = 0;
                $logging = Cast::int($first['logging'] ?? 1);
                do {
                    $current = $elements[$i];
                    if (Cast::int($current['published'] ?? 0) !== 1 || Cast::int($current['logging'] ?? 1) !== $logging) {
                        throw new \DomainException($reason);
                    }
                    $value = Cast::string($current['data1'] ?? '');
                    $caption = Cast::string($current['data2'] ?? '');
                    $checked = Cast::string($current['flag1'] ?? '0');
                    if (
                        $value === '' || $value !== trim($value) || $caption === '' || $caption !== trim($caption)
                        || strpbrk($value . $caption, ";\r\n<>") !== false
                        || !in_array($checked, ['0', '1'], true) || isset($values[$value])
                    ) {
                        throw new \DomainException($reason);
                    }
                    $values[$value] = true;
                    $checkedCount += (int) $checked;
                    if ($checkedCount > 1) {
                        throw new \DomainException($reason);
                    }
                    // Reuse the common field checks for scripts, flags and classes.
                    $check = $current;
                    $check['type'] = 'Checkbox';
                    $check['data2'] = '';
                    $this->convertElement($check, $i + 1);
                    $options[] = $checked . ';' . $caption . ';' . $value;
                    $next = $elements[$i + 1] ?? null;
                    if (
                        $next === null || ($next['type'] ?? '') !== 'Radio Button'
                        || Cast::string($next['name'] ?? '') !== $name || Cast::int($next['page'] ?? 0) !== $page
                    ) {
                        break;
                    }
                    $i++;
                } while (true);
                $first['type'] = '__classic_radio_group';
                $first['data1'] = '';
                $first['data2'] = implode("\n", $options);
                $first['flag1'] = 0;
                $result[] = $first;
            } catch (\DomainException $exception) {
                throw new LegacyFormConversionException(
                    $exception->getMessage(),
                    Cast::int($current['id'] ?? 0),
                    Cast::string($current['name'] ?? ''),
                    'Radio Button',
                );
            }
        }
        return $result;
    }

    private function convertSelectOptions(string $source): string
    {
        if ($source === '' || str_contains($source, '<?php')) {
            throw new \DomainException('unsupported_options');
        }

        $options = [];
        foreach (preg_split('/\r\n|\r|\n/', $source) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = explode(';', $line);
            // Classic accepts one and two columns whereas EasyMode ignores them.
            if (count($parts) !== 3) {
                throw new \DomainException('unsupported_options');
            }
            [$selected, $label, $value] = $parts;
            // Empty values and quoted empty values differ between the two modes.
            if ($value === '' || $value === '""' || $value === "''") {
                throw new \DomainException('unsupported_options');
            }
            if (!in_array($selected, ['0', '1'], true) || $value !== trim($value)) {
                throw new \DomainException('unsupported_options');
            }
            $options[] = $selected . ';' . trim($label) . ';' . $value;
        }
        if ($options === []) {
            throw new \DomainException('unsupported_options');
        }
        return implode("\n", $options);
    }
}
