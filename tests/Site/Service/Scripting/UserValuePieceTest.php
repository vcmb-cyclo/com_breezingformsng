<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Scripting;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Scripting\Repository;
use Vcmb\Component\BreezingformsNG\Site\Service\Scripting\ScriptingEngine;
use Vcmb\Component\BreezingformsNG\Site\Service\Scripting\ScriptingRuntime;
use Vcmb\Component\BreezingformsNG\Site\Service\Scripting\StoredCode;
use Vcmb\Component\BreezingformsNG\Site\Service\Scripting\StoredPhpExecutor;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UserValuePieceTest extends TestCase
{
    public function testElementValueReusesTheExactPieceLoadedByTheLibrary(): void
    {
        $code = 'function gn_get_vcmb_nom() { return "DUPONT"; }';
        [$engine, $processor] = $this->engine('gn_get_vcmb_nom', $code, 125);
        (new \ReflectionProperty(\HTML_facileFormsProcessor::class, 'scriptingEngineService'))->setValue($processor, $engine);
        $processor->execPieceByName('gn_get_vcmb_nom');
        self::assertSame('DUPONT', $processor->execPiece('return gn_get_vcmb_nom();', 'NOM', 'e', 1, null));
        self::assertSame('DUPONT', $processor->execPiece(
            'return UserValueResolver::current("piece.gn_get_vcmb_nom");',
            'NOM',
            'e',
            1,
            null
        ));

        [$other] = $this->engine('gn_get_vcmb_nom', $code, 126);
        self::assertSame('', $other->userValueFromPiece('gn_get_vcmb_nom'));
    }

    public function testInvalidPhpGivesAnEmptyValueWithoutAMessage(): void
    {
        [$engine, $processor] = $this->engine('bfng_value_invalid', 'function bfng_value_invalid( {');

        self::assertSame('', $engine->userValueFromPiece('bfng_value_invalid'));
        self::assertSame([], $processor->app->messages);
    }

    public function testAnErrorWhileLoadingGivesAnEmptyValueWithoutAMessage(): void
    {
        [$engine, $processor] = $this->engine('bfng_value_error', 'throw new \\Error("load failed");');

        self::assertSame('', $engine->userValueFromPiece('bfng_value_error'));
        self::assertSame([], $processor->app->messages);
    }

    public function testAnExceptionInTheFunctionGivesAnEmptyValueWithoutAMessage(): void
    {
        [$engine, $processor] = $this->engine(
            'bfng_value_throw',
            'function bfng_value_throw() { throw new \\RuntimeException("call failed"); }'
        );

        self::assertSame('', $engine->userValueFromPiece('bfng_value_throw'));
        self::assertSame([], $processor->app->messages);
    }

    public function testAPartiallyLoadedPieceIsNotTrustedOnTheNextCall(): void
    {
        [$engine, $processor] = $this->engine(
            'bfng_value_partial',
            'function bfng_value_partial() { return "partial"; } throw new \\Error("load failed");'
        );

        self::assertSame('', $engine->userValueFromPiece('bfng_value_partial'));
        self::assertSame('', $engine->userValueFromPiece('bfng_value_partial'));
        self::assertSame([], $processor->app->messages);
    }

    public function testAnUnrelatedUserFunctionIsNeverCalled(): void
    {
        (new StoredPhpExecutor())->execute(new class {
        }, 'function bfng_value_collision() { return "unrelated"; }');
        [$engine] = $this->engine('bfng_value_collision', 'function bfng_value_collision() { return "selected"; }');

        self::assertSame('', $engine->userValueFromPiece('bfng_value_collision'));
    }

    public function testTheSamePieceCanBeReusedAcrossFormsWithoutRedeclaration(): void
    {
        $code = 'function bfng_value_repeat() { return "selected"; }';
        [$first] = $this->engine('bfng_value_repeat', $code);
        [$second] = $this->engine('bfng_value_repeat', $code);

        self::assertSame('selected', $first->userValueFromPiece('bfng_value_repeat'));
        self::assertSame('selected', $first->userValueFromPiece('bfng_value_repeat'));
        self::assertSame('selected', $second->userValueFromPiece('bfng_value_repeat'));
    }

    public function testADifferentPieceOrChangedCodeCannotReuseALoadedFunction(): void
    {
        $code = 'function bfng_value_changed() { return "first"; }';
        [$first] = $this->engine('bfng_value_changed', $code);
        self::assertSame('first', $first->userValueFromPiece('bfng_value_changed'));

        [$otherPiece] = $this->engine('bfng_value_changed', $code, 2);
        self::assertSame('', $otherPiece->userValueFromPiece('bfng_value_changed'));

        [$changedCode] = $this->engine('bfng_value_changed', 'function bfng_value_changed() { return "changed"; }');
        self::assertSame('', $changedCode->userValueFromPiece('bfng_value_changed'));
    }

    public function testANativeFunctionIsNeverCalled(): void
    {
        [$engine] = $this->engine('phpinfo', 'throw new \\Error("must not load");');

        self::assertSame('', $engine->userValueFromPiece('phpinfo'));
    }

    public function testFunctionNameCollisionsAreCaseInsensitive(): void
    {
        (new StoredPhpExecutor())->execute(new class {
        }, 'function BFNG_VALUE_CASE() { return "unrelated"; }');
        [$engine] = $this->engine('bfng_value_case', 'function bfng_value_case() { return "selected"; }');

        self::assertSame('', $engine->userValueFromPiece('bfng_value_case'));
    }

    /**
     * Exercise the real engine, runtime and PHP executor. Only the processor's
     * application/preparation and the repository's already-read row are supplied.
     *
     * @return array{ScriptingEngine, \HTML_facileFormsProcessor}
     */
    private function engine(string $name, string $code, int $id = 1): array
    {
        if (!defined('JPATH_ADMINISTRATOR')) {
            define('JPATH_ADMINISTRATOR', __DIR__ . '/../../../../administrator');
        }
        require_once __DIR__ . '/../../../../components/com_breezingformsng/src/Support/processor_facade.php';
        require_once __DIR__ . '/../Rendering/QuickMode/joomla-text-stub.php';

        $processor = new class extends \HTML_facileFormsProcessor {
            public function __construct()
            {
            }

            public function prepareEvalCode(&$code, $name, $type, $id, $pane): bool
            {
                return true;
            }

            public function traceEval($name): void
            {
            }
        };
        $processor->app = new class {
            /** @var list<string> */
            public array $messages = [];

            public function enqueueMessage(string $message, string $type): void
            {
                $this->messages[] = $message;
            }

            public function getConfig(): object
            {
                return new class {
                    public function get(string $key, mixed $default): mixed
                    {
                        return $default;
                    }
                };
            }
        };
        $repository = (new \ReflectionClass(Repository::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($repository, 'found'))->setValue($repository, [
            'piece-name:' . $name => new StoredCode($id, $name, $code),
            'piece-name-type:User Value:' . $name => new StoredCode($id, $name, $code),
        ]);
        $runtime = (new \ReflectionClass(ScriptingRuntime::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($runtime, 'repository'))->setValue($runtime, $repository);
        (new \ReflectionProperty($runtime, 'phpExecutor'))->setValue($runtime, new StoredPhpExecutor());
        $engine = new ScriptingEngine($processor);
        (new \ReflectionProperty($engine, 'scriptingRuntimeService'))->setValue($engine, $runtime);

        return [$engine, $processor];
    }
}
