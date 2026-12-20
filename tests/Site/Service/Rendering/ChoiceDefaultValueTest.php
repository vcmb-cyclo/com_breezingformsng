<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\ChoiceDefaultValue;

final class ChoiceDefaultValueTest extends TestCase
{
    public function testMultipleDefaultsReplaceFlagsRatherThanAddingToThem(): void
    {
        self::assertSame("0;First;1\n1;Second;2\n1;Third;3", ChoiceDefaultValue::apply("1;First;1\n0;Second;2\n0;Third;3", '2; 3', true));
    }

    public function testEmptyAndUnmatchedValuesPreserveElementDefaults(): void
    {
        $options = "1;First;1\n0;Second;2";
        self::assertSame($options, ChoiceDefaultValue::apply($options, '', true));
        self::assertSame($options, ChoiceDefaultValue::apply($options, 'unknown', true));
        self::assertSame("0;First;1\n1;Second;2", ChoiceDefaultValue::apply($options, 'unknown;2', true));
    }

    public function testRadioSelectsOnlyOneAndMatchesExactValuesIncludingZeroAndAccents(): void
    {
        self::assertSame("1;Zero;0\n0;Détente;Détente", ChoiceDefaultValue::apply("0;Zero;0\n1;Détente;Détente", '0;Détente', false));
        self::assertSame("0;First;10\n1;Détente;Détente", ChoiceDefaultValue::apply("1;First;10\n0;Détente;Détente", 'Détente', false));
    }
}
