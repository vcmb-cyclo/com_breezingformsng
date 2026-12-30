<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\User;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\User\UserValueExpression;

if (!defined('_JEXEC')) {
    define('_JEXEC', 1);
}

final class UserValueExpressionTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function keys(): iterable
    {
        yield 'identity' => ['user.email'];
        yield 'profile' => ['profile.postal_code'];
        yield 'date and time' => ['date.datetime'];
        yield 'custom field' => ['field.civilite'];
        yield 'piece function' => ['piece.gn_get_vcmb_prenom'];
    }

    #[DataProvider('keys')]
    public function testTheCallTheEditorWritesIsBuiltAndReadBack(string $key): void
    {
        $expression = UserValueExpression::forKey($key);

        self::assertSame('<?php return UserValueResolver::current("' . $key . '"); ?>', $expression);
        self::assertSame($key, UserValueExpression::keyOf($expression));
    }

    /** @return iterable<string, array{string}> */
    public static function unknownKeys(): iterable
    {
        yield 'unknown user property' => ['user.password'];
        yield 'unknown profile key' => ['profile.secret'];
        yield 'empty custom field' => ['field.'];
        yield 'quote' => ['field.a"b'];
        yield 'code' => ['field.a"); system("id'];
        yield 'empty' => [''];
        yield 'empty piece' => ['piece.'];
        yield 'piece starting with a digit' => ['piece.1abc'];
        yield 'piece with a dash' => ['piece.gn-get'];
        yield 'namespaced function' => ['piece.Foo\\bar'];
        yield 'static method' => ['piece.Foo::bar'];
    }

    #[DataProvider('unknownKeys')]
    public function testAKeyTheEditorDoesNotProposeIsRefused(string $key): void
    {
        self::assertFalse(UserValueExpression::isKey($key));
        $this->expectException(\InvalidArgumentException::class);

        UserValueExpression::forKey($key);
    }

    /** @return iterable<string, array{string}> */
    public static function otherValues(): iterable
    {
        yield 'plain text' => ['Hello'];
        yield 'raw variant' => ['<?php return UserValueResolver::current("field.civilite", true); ?>'];
        yield 'other code' => ['<?php echo 1; ?>'];
        yield 'code around the call' => ['x <?php return UserValueResolver::current("user.id"); ?>'];
        yield 'unknown key' => ['<?php return UserValueResolver::current("user.password"); ?>'];
    }

    #[DataProvider('otherValues')]
    public function testAnyOtherStoredValueIsNotRecognised(string $value): void
    {
        self::assertNull(UserValueExpression::keyOf($value));
    }

    public function testOnlyACustomFieldNeedsToBeLookedUp(): void
    {
        self::assertSame('civilite', UserValueExpression::customFieldName('field.civilite'));
        self::assertNull(UserValueExpression::customFieldName('user.id'));
    }

    public function testOnlyAPieceKeyGivesAFunctionName(): void
    {
        self::assertSame('gn_get_vcmb_nom', UserValueExpression::pieceName('piece.gn_get_vcmb_nom'));
        self::assertNull(UserValueExpression::pieceName('field.nom'));
        self::assertNull(UserValueExpression::pieceName('piece.a b'));
    }
}
