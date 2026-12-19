<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

require_once __DIR__ . '/../Site/Service/Rendering/QuickMode/joomla-text-stub.php';

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\FormsAdvancedOptionsHtml;

final class FormExecutionIndicatorsTest extends TestCase
{
    public function testEverySlotAndModePreservesDataAndHiddenCodePrecedence(): void
    {
        foreach (['script1', 'script2', 'piece1', 'piece2', 'piece3', 'piece4'] as $slot) {
            foreach ([0, 1, 2] as $condition) {
                foreach (['', " \t\n", 'hidden <code>'] as $code) {
                    $form = (object) [$slot . 'cond' => $condition, $slot . 'code' => $code];
                    $before = clone $form;
                    $type = str_starts_with($slot, 'piece') ? 'P' : 'S';
                    $state = FormsAdvancedOptionsHtml::executionIndicator($form, $type);
                    $warning = $condition !== 2 && trim($code) !== '';
                    self::assertSame($warning, $state['warning']);
                    self::assertSame($condition > 0 || $warning, $state['visible']);
                    if ($condition === 1 && $warning) {
                        self::assertStringContainsString('LIBRARY_', $state['details']);
                        self::assertStringContainsString('CUSTOM_INACTIVE', $state['details']);
                    }
                    $badge = FormsAdvancedOptionsHtml::executionBadge($form, $type);
                    self::assertStringContainsString('>' . $type . ($warning ? '!' : '') . '</span>', $badge);
                    self::assertEquals($before, $form);
                    $seed = FormsAdvancedOptionsHtml::indicatorValues($form);
                    self::assertCount(12, $seed);
                    self::assertSame($condition, $seed[$slot . 'cond']);
                    self::assertSame($code, $seed[$slot . 'code']);
                }
            }
        }
    }
}
