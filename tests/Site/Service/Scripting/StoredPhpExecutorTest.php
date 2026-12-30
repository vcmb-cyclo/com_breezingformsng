<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Scripting;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Scripting\StoredPhpExecutor;
use Vcmb\Component\BreezingformsNG\Site\Service\User\UserValueResolver;

final class StoredPhpExecutorTest extends TestCase
{
    public function testExecutesWithVariablesAndSuppliedObjectScope(): void
    {
        $scope = new class {
            public string $prefix = 'value';
        };

        $result = (new StoredPhpExecutor())->execute(
            $scope,
            'return $this->prefix . ":" . $value;',
            ['value' => 'processed']
        );

        self::assertSame('value:processed', $result);
    }

    public function testAVariablePassedByReferenceCanBeChanged(): void
    {
        $value = ' Mixed Case ';

        (new StoredPhpExecutor())->execute(new class {
        }, '$value = strtolower(trim($value));', ['value' => &$value]);

        self::assertSame('mixed case', $value);
    }

    public function testAVariablePassedByValueIsLeftAsItIs(): void
    {
        $value = 'kept';

        (new StoredPhpExecutor())->execute(new class {
        }, '$value = "changed";', ['value' => $value]);

        self::assertSame('kept', $value);
    }

    public function testEmptyCodeReturnsNull(): void
    {
        $scope = new class {
        };

        self::assertNull((new StoredPhpExecutor())->execute($scope, 'return null;'));
    }

    public function testExecutesShortUserValueResolverName(): void
    {
        $scope = new class {
        };

        self::assertSame(
            true,
            (new StoredPhpExecutor())->execute($scope, "return is_callable([UserValueResolver::class, 'current']);")
        );
    }

    public function testAPieceValueIsAskedToTheProcessorRunningTheSnippet(): void
    {
        $processor = new class {
            /** @var list<string> */
            public array $asked = [];

            public function userValueFromPiece(string $name): string
            {
                $this->asked[] = $name;

                return 'Jean-Luc';
            }
        };
        $executor = new StoredPhpExecutor();

        self::assertSame(
            'Jean-Luc',
            $executor->executePiece($processor, 'return UserValueResolver::current("piece.gn_get_vcmb_prenom");', 'default', 'e', 1, null)
        );
        self::assertSame(['gn_get_vcmb_prenom'], $processor->asked);

        // Outside a snippet, or in a scope that cannot run pieces, the value is empty.
        self::assertSame('', UserValueResolver::current('piece.gn_get_vcmb_prenom'));
        self::assertSame('', $executor->execute(new class {
        }, 'return UserValueResolver::current("piece.gn_get_vcmb_prenom");'));
    }

    public function testTheBindingOfAnOuterSnippetIsRestoredAfterAnInnerOne(): void
    {
        $executor = new StoredPhpExecutor();
        $outer = new class ($executor) {
            public function __construct(private readonly StoredPhpExecutor $executor)
            {
            }

            public function userValueFromPiece(string $name): string
            {
                return 'outer';
            }

            public function run(): string
            {
                $this->executor->execute(new class {
                }, 'return 1;');

                return UserValueResolver::current('piece.f');
            }
        };

        self::assertSame('outer', $executor->execute($outer, 'return $this->run();'));
    }

    public function testAnErrorInTheSnippetStillRemovesTheBinding(): void
    {
        $processor = new class {
            public function userValueFromPiece(string $name): string
            {
                return 'value';
            }
        };

        try {
            (new StoredPhpExecutor())->execute($processor, 'throw new \RuntimeException("stop");');
            self::fail('The exception is expected.');
        } catch (\RuntimeException) {
        }

        self::assertSame('', UserValueResolver::current('piece.f'));
    }
}
