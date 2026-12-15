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

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\Debug\FormDebugBar;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\Debug\FormDebugBarBuilder;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\Debug\FormDebugContext;

final class FormDebugBarTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheBarCannotBorrowAnAdministratorIdentityFromThePreviewUrl(): void
    {
        $processor = new class {
            public object $app;
            public int $form = 133;
            public object $formrow;
        };
        class_alias($processor::class, 'HTML_facileFormsProcessor');
        $processor->formrow = (object) ['debug_mode' => 1];
        $processor->app = new class {
            public ?object $identity = null;

            public function getIdentity(): ?object
            {
                return $this->identity;
            }

            public function isClient(string $client): bool
            {
                return $client === 'site';
            }

            public function getInput(): never
            {
                throw new \LogicException('The preview URL must not supply an administrator identity.');
            }
        };

        self::assertNull(FormDebugBar::start($processor, []));

        $processor->app->identity = new class {
            public function authorise(string $action): bool
            {
                return false;
            }
        };
        self::assertNull(FormDebugBar::start($processor, []));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSaveUrlRoutesTheActualPageLanguageWithoutHtmlEscaping(): void
    {
        class_alias(DebugBarRouteStub::class, 'Joomla\\CMS\\Router\\Route');

        $method = new \ReflectionMethod(FormDebugBar::class, 'saveUrl');
        self::assertSame('/fr/debug-save', $method->invoke(null, 'fr-FR'));
        self::assertSame([
            'site',
            'index.php?option=com_breezingformsng&task=fielddebug.save&format=json&lang=fr-FR',
            false,
        ], DebugBarRouteStub::$arguments);
    }

    /** @return array<string, array{mixed, bool, bool, bool}> */
    public static function activationCases(): array
    {
        return [
            'enabled for a Super User on the site' => [1, true, true, true],
            'column read as a string' => ['1', true, true, true],
            'debug mode off' => [0, true, true, false],
            'column absent' => [null, true, true, false],
            'administrator application' => [1, false, true, false],
            'any other visitor' => [1, true, false, false],
        ];
    }

    #[DataProvider('activationCases')]
    public function testActivationNeedsDebugModeSiteAndSuperUser(
        mixed $debugMode,
        bool $site,
        bool $superUser,
        bool $expected
    ): void {
        self::assertSame($expected, FormDebugContext::isActive($debugMode, $site, $superUser));
    }

    public function testOnlyAnInstalledThemeCanBeRequested(): void
    {
        $themes = FormDebugContext::installedThemes(__DIR__ . '/../../../../media/com_breezingformsng/themes');

        self::assertContains('vcmb_j5', $themes);
        self::assertSame('vcmb_j5', FormDebugContext::requestedTheme('vcmb_j5', $themes));

        foreach (['', 'unknown', '..', '../themes', 'vcmb_j5/img'] as $requested) {
            self::assertNull(FormDebugContext::requestedTheme($requested, $themes), $requested);
        }
    }

    public function testFieldsAreCollectedFromTheTreeWithoutTheirValues(): void
    {
        $tree = ['properties' => ['type' => 'root'], 'children' => [
            ['properties' => ['type' => 'section'], 'children' => [
                ['properties' => [
                    'type' => 'element',
                    'dbId' => '12',
                    'bfName' => 'Email',
                    'bfType' => 'bfTextfield',
                    'label' => 'E-mail',
                    'required' => true,
                    'value' => 'secret',
                    'validationCondition' => 2,
                    'validationFunctionName' => 'ff_Email_validation',
                ]],
            ]],
        ]];

        self::assertSame(
            [[
                'id' => 12,
                'name' => 'Email',
                'type' => 'bfTextfield',
                'editorType' => 'Text',
                'label' => 'E-mail',
                'required' => true,
                'validation' => 'ff_Email_validation',
                'customValidation' => true,
                'parent' => '0.0',
            ]],
            FormDebugContext::fields($tree)
        );
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function editorTypeCases(): array
    {
        return [
            'plain text' => [['bfType' => 'bfTextfield'], 'Text'],
            'password' => [['bfType' => 'bfTextfield', 'password' => true], 'Password'],
            'text preset' => [['bfType' => 'bfTextfield', 'widget' => 'phone'], 'Phone'],
            'consent' => [['bfType' => 'bfCheckbox', 'widget' => 'consent'], 'Consent'],
            'slider' => [['bfType' => 'bfNumberInput', 'range' => true], 'Slider'],
            'other type' => [['bfType' => 'bfRadioGroup'], 'RadioGroup'],
            'no type' => [[], ''],
        ];
    }

    /** @param array<string, mixed> $properties */
    #[DataProvider('editorTypeCases')]
    public function testAFieldHasTheTypeThatTheEditorShows(array $properties, string $expected): void
    {
        self::assertSame($expected, FormDebugContext::editorType($properties));
    }

    public function testTypeNamesAreThoseOfTheEditor(): void
    {
        $layout = (string) file_get_contents(
            __DIR__ . '/../../../../administrator/components/com_breezingformsng'
            . '/layouts/quickmode/properties_element.php'
        );
        preg_match_all("/'bfElementType(\\w+)' => Text::_\\('(COM_BREEZINGFORMSNG_\\w+)'\\)/", $layout, $types);

        self::assertCount(28, $types[1]);

        foreach ($types[1] as $index => $type) {
            self::assertSame($types[2][$index], FormDebugContext::typeLabelKey($type), $type);
        }

        self::assertSame('', FormDebugContext::typeLabelKey('Slider'));
    }

    public function testBootstrapRenderersOfferTheShippedThemeAndNoTheme(): void
    {
        self::assertSame(['none', 'carte'], FormDebugContext::bootstrapThemes(__DIR__ . '/missing'));
    }

    public function testAnUnavailableStoredThemeIsShownAsNoTheme(): void
    {
        self::assertSame('a', FormDebugContext::appliedTheme(null, 'a', ['a', 'b']));
        self::assertSame('b', FormDebugContext::appliedTheme('b', 'a', ['a', 'b']));
        self::assertSame('none', FormDebugContext::appliedTheme(null, 'gone', ['a']));
    }

    public function testClassicThemesAreOfferedInTheirOwnGroup(): void
    {
        $choices = FormDebugContext::classicChoices(['vcmb_j6']);

        self::assertSame(['classic.vcmb_j6'], $choices);
        self::assertTrue(FormDebugContext::isClassicChoice($choices[0]));
        self::assertSame('vcmb_j6', FormDebugContext::themeName($choices[0]));
        self::assertSame('carte', FormDebugContext::themeName('carte'));

        $html = $this->build([['theme' => 'carte', 'url' => '/a'], ['theme' => $choices[0], 'url' => '/b']]);

        self::assertStringContainsString(
            '<optgroup label="Classic"><option value="/b">vcmb_j6</option></optgroup></select>',
            $html
        );
    }

    public function testOnlyKnownColorModesAreAccepted(): void
    {
        self::assertSame('dark', FormDebugContext::colorMode('dark'));
        self::assertSame('auto', FormDebugContext::colorMode('<script>'));
    }

    public function testBarEscapesDataAndSelectsTheAppliedTheme(): void
    {
        $html = $this->build([['theme' => 'a', 'url' => '/f?x=1&y="'], ['theme' => 'b', 'url' => '/f']]);

        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('<option value="/f?x=1&amp;y=&quot;" selected>a</option>', $html);
        self::assertStringContainsString('>b *</option>', $html);
        self::assertStringContainsString('<a href="/f?c=dark" title="COM_BREEZINGFORMSNG_DEBUG_BAR_COLOR_DARK"', $html);
        self::assertStringContainsString('aria-current="true"', $html);
        self::assertStringContainsString('<code>ff_Email_validation</code>', $html);
        self::assertStringContainsString('<td><code>12</code></td><td><code>Email</code></td>', $html);
        self::assertStringContainsString(
            '<button type="button" class="bfng-debug__sort" data-bfng-debug-sort',
            $html
        );
        self::assertStringContainsString('42&nbsp;ms', $html);
        self::assertStringContainsString('<td>JYES</td>', $html);
        self::assertStringContainsString(
            'data-bfng-save-url="/s?a=1&amp;b=2" data-bfng-token="abc" data-bfng-revision="def"',
            $html
        );
        self::assertStringContainsString(
            'data-bfng-id="12" data-bfng-parent="0.0" data-bfng-type="Email"'
            . ' data-bfng-type-name="Adresse &lt;e-mail&gt;" data-bfng-edit="{&quot;label&quot;:&quot;&lt;b&gt;',
            $html
        );
    }

    public function testHelpIsAButtonWithItsOwnTooltip(): void
    {
        $html = $this->build([]);

        self::assertStringContainsString(
            '<button type="button" class="bfng-debug__help" aria-label="COM_BREEZINGFORMSNG_DEBUG_BAR_HELP">',
            $html
        );
        self::assertStringContainsString(
            '<span class="bfng-debug__tooltip" aria-hidden="true">COM_BREEZINGFORMSNG_DEBUG_BAR_HELP</span></span>',
            $html
        );
    }

    public function testABarCanBeClosedUntilThePageIsLoadedAgain(): void
    {
        self::assertStringContainsString(
            '<button type="button" class="bfng-debug__close" data-bfng-debug-close'
            . ' title="COM_BREEZINGFORMSNG_DEBUG_BAR_CLOSE" aria-label="COM_BREEZINGFORMSNG_DEBUG_BAR_CLOSE">',
            $this->build([])
        );
    }

    public function testFieldNamesAreShownUnlessTheAddressHidesThem(): void
    {
        self::assertTrue(FormDebugContext::showFieldNames(''));
        self::assertTrue(FormDebugContext::showFieldNames('unknown'));
        self::assertFalse(FormDebugContext::showFieldNames('0'));

        $html = $this->build([]);

        self::assertStringContainsString('data-bfng-debug-names="1"', $html);
        self::assertStringContainsString(
            '<input type="checkbox" data-bfng-debug-names-url="/f?n=0" checked> '
            . 'COM_BREEZINGFORMSNG_DEBUG_BAR_SHOW_FIELD_NAMES',
            $html
        );
    }

    public function testBarHasNoThemeListWhenTheRendererCannotChangeIt(): void
    {
        self::assertStringNotContainsString('<select', $this->build([]));
    }

    /** @param list<array{theme: string, url: string}> $options */
    private function build(array $options): string
    {
        return (new FormDebugBarBuilder(static fn (string $key): string => $key))->build([
            'formId' => 7,
            'formName' => '<script>',
            'account' => 'Admin (admin, #1)',
            'renderer' => 'Classic',
            'configuredTheme' => 'b',
            'appliedTheme' => 'a',
            'renderTime' => 42,
            'themeOptions' => $options,
            'colorMode' => 'dark',
            'colorOptions' => [['mode' => 'dark', 'url' => '/f?c=dark']],
            'fieldNames' => true,
            'fieldNamesUrl' => '/f?n=0',
            'save' => ['url' => '/s?a=1&b=2', 'token' => 'abc', 'revision' => 'def', 'language' => 'zz-ZZ'],
            'fields' => [[
                'id' => 12,
                'name' => 'Email',
                'type' => 'bfTextfield',
                'editorType' => 'Email',
                'typeName' => 'Adresse <e-mail>',
                'label' => 'E-mail',
                'required' => true,
                'validation' => 'ff_Email_validation',
                'customValidation' => false,
                'parent' => '0.0',
                'edit' => ['label' => '<b>E-mail</b>'],
            ]],
        ]);
    }
}

// phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses -- Isolated router double for the test above.
final class DebugBarRouteStub
{
    /** @var array{string, string, bool} */
    public static array $arguments;

    public static function link(string $client, string $url, bool $xhtml): string
    {
        self::$arguments = [$client, $url, $xhtml];

        return '/fr/debug-save';
    }
}
