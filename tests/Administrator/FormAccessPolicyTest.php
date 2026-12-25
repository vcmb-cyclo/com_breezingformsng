<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccessPolicy;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormAccessPackage;

final class FormAccessPolicyTest extends TestCase
{
    public function testModeUsesNearestExplicitChoice(): void
    {
        $path = [['params' => '{"bf_mode":"menu"}'], ['params' => '{"bf_mode":"inherit"}']];
        self::assertSame('menu', \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::resolve('inherit', $path));
        self::assertSame('embed', \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::resolve('embed', $path));
        self::assertSame('direct', \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::resolve('direct', $path));
        self::assertSame('direct', \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::resolve('inherit', []));
        $this->expectException(\InvalidArgumentException::class);
        \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::resolve('unknown', []);
    }

    public function testFormCannotReopenClosedOrPrivateAncestors(): void
    {
        $public = ['published' => 1, 'access' => 1];
        $private = ['published' => 1, 'access' => 2];
        $closed = ['published' => 0, 'access' => 1];
        self::assertTrue(FormAccessPolicy::allows(0, [1], [$public]));
        self::assertFalse(FormAccessPolicy::allows(2, [1], [$public]));
        self::assertFalse(FormAccessPolicy::allows(1, [1], [$private, $public]));
        self::assertTrue(FormAccessPolicy::allows(2, [1, 2], [$private, $public]));
        self::assertFalse(FormAccessPolicy::allows(0, [1, 2], [$closed, $private]));
        self::assertFalse(FormAccessPolicy::allows(0, [1], []));
    }

    public function testDelegatedImportRequiresAnInheritedPublicPolicy(): void
    {
        $public = [['group' => [], 'allow' => true]];
        $policy = ['version' => 1, 'access' => null, 'actions' => [], 'category' => [
            'published' => [1], 'access' => [[[]]], 'actions' => [
                'breezingformsng.upload' => $public,
                'breezingformsng.pay' => $public,
            ],
        ]];
        self::assertTrue(FormAccessPackage::isPublic(json_encode($policy, JSON_THROW_ON_ERROR)));
        $policy['actions']['breezingformsng.viewrecords'] = $public;
        self::assertFalse(FormAccessPackage::isPublic(json_encode($policy, JSON_THROW_ON_ERROR)));
        $policy['actions'] = [];
        $policy['category']['published'] = [0];
        self::assertFalse(FormAccessPackage::isPublic(json_encode($policy, JSON_THROW_ON_ERROR)));
    }
}
