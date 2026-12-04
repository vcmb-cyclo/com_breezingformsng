<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\User;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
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

    public function testUserValueReturnsWhitelistedUserProperty(): void
    {
        $user = new class () {
            /** @var array<string, string> */
            private array $values = [
                'id' => '42',
                'name' => 'Ada Lovelace',
                'username' => 'ada',
                'email' => 'ada@example.test',
            ];

            public function get(string $property, string $default): string
            {
                return $this->values[$property] ?? $default;
            }
        };

        $this->assertSame('ada@example.test', $this->userValue($user, 'email'));
    }

    public function testUserValueRejectsPropertyOutsideAllowlist(): void
    {
        $user = new class () {
            public function get(string $property, string $default): string
            {
                return 'secret';
            }
        };

        $this->assertSame('', $this->userValue($user, 'password'));
    }

    private function stringValue(mixed $value): string
    {
        return $this->resolverMethod('stringValue')->invoke(null, $value);
    }

    private function userValue(object $user, string $property): string
    {
        return $this->resolverMethod('userValue')->invoke(null, $user, $property);
    }

    private function resolverMethod(string $name): ReflectionMethod
    {
        return new ReflectionMethod(UserValueResolver::class, $name);
    }
}
