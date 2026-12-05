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

    private function resolverMethod(string $name): ReflectionMethod
    {
        return new ReflectionMethod(UserValueResolver::class, $name);
    }
}
