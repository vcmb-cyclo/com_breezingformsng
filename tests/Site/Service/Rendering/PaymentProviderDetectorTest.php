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

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentProviderInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentProviderRegistry;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\PaymentProviderDetector;

final class PaymentProviderDetectorTest extends TestCase
{
    public function testDetectsEachSupportedProvider(): void
    {
        $registry = new PaymentProviderRegistry();
        $registry->register(new class implements PaymentProviderInterface {
            public function id(): string
            {
                return 'stripe';
            }

            public function elementTypes(): array
            {
                return ['bfStripe'];
            }
        });
        $detector = new PaymentProviderDetector($registry);

        foreach (['PayPal', 'bfStripe'] as $type) {
            self::assertTrue($detector->hasSupportedProvider([(object) ['type' => $type]]));
        }
    }

    public function testDisabledStripeProviderIsNotReportedAsSupported(): void
    {
        self::assertFalse((new PaymentProviderDetector(new PaymentProviderRegistry()))->hasSupportedProvider([
            (object) ['type' => 'bfStripe'],
        ]));
    }

    public function testIgnoresUnsupportedAndEmptyRows(): void
    {
        self::assertFalse((new PaymentProviderDetector())->hasSupportedProvider([
            (object) ['type' => 'Text'],
            (object) [],
        ]));
        self::assertFalse((new PaymentProviderDetector())->hasSupportedProvider([]));
    }
}
