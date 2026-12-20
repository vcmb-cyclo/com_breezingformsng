<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\User;

use ReflectionMethod;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\User\UserValueResolver;

final class UserValueResolverTest extends TestCase
{
    public function testStringValueTrimsScalarValue(): void
    {
        $this->assertSame('Example value', $this->stringValue('  Example value  '));
        $this->assertSame('0', $this->stringValue(0));
    }

    public function testStringValueNormalizesArrayItemsWithSemicolonSeparator(): void
    {
        $this->assertSame('first;second;0', $this->stringValue([' first ', ' second', 0]));
    }

    public function testStringValueReturnsEmptyStringForEmptyArray(): void
    {
        $this->assertSame('', $this->stringValue([]));
    }

    private function stringValue(mixed $value): string
    {
        return $this->resolverMethod('stringValue')->invoke(null, $value);
    }

    public function testRawChoiceValuesRetainCodesWhileTextUsesLabels(): void
    {
        $method = $this->resolverMethod('customFieldOutputValue');
        $field = (object) ['type' => 'checkboxes', 'rawvalue' => ['3', '4', '0'], 'value' => 'Group 3, Group 4, Zero'];
        self::assertSame('3;4;0', $method->invoke(null, $field, true));
        self::assertSame('Group 3, Group 4, Zero', $method->invoke(null, $field));
        $field->rawvalue = '0';
        self::assertSame('0', $method->invoke(null, $field, true));
        $field->rawvalue = [];
        self::assertSame('', $method->invoke(null, $field, true));
    }

    private function resolverMethod(string $name): ReflectionMethod
    {
        return new ReflectionMethod(UserValueResolver::class, $name);
    }

    public function testProfileBirthdayHasNoTimeAndNeverShiftsItsDate(): void
    {
        $method = $this->resolverMethod('profileOutputValue');
        foreach (['1990-03-16 12:02:35', '1990-03-16', '1990-03-16T00:00:00+14:00'] as $value) {
            self::assertSame('1990-03-16', $method->invoke(null, 'dob', $value));
        }
        self::assertSame('', $method->invoke(null, 'dob', null));
        self::assertSame('', $method->invoke(null, 'dob', ''));
        self::assertSame('1990-03-16 12:02:35', $method->invoke(null, 'address1', '1990-03-16 12:02:35'));
    }
}
