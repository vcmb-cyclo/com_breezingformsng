<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentContext;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentProviderInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentProviderRegistry;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentResult;

final class PaymentProviderRegistryTest extends TestCase
{
    public function testProviderCanBeResolvedByIdAndElementType(): void
    {
        $provider = new class implements PaymentProviderInterface {
            public function id(): string
            {
                return 'stripe';
            }

            public function elementTypes(): array
            {
                return ['bfStripe'];
            }
        };
        $registry = new PaymentProviderRegistry();

        $registry->register($provider);

        self::assertSame($provider, $registry->get('stripe'));
        self::assertSame($provider, $registry->forElementType('bfStripe'));
        self::assertNull($registry->forElementType('Mollie'));
    }

    public function testPayPalCompatibilityProviderIsAvailableInTheCommonRegistry(): void
    {
        $registry = new PaymentProviderRegistry();

        self::assertSame('paypal', $registry->forElementType('PayPal')?->id());
    }

    public function testDuplicateProviderIdsAreRejected(): void
    {
        $provider = new class implements PaymentProviderInterface {
            public function id(): string
            {
                return 'test';
            }

            public function elementTypes(): array
            {
                return ['bfPayPal'];
            }
        };
        $registry = new PaymentProviderRegistry();
        $registry->register($provider);

        $this->expectException(InvalidArgumentException::class);
        $registry->register($provider);
    }

    public function testPaymentContextRejectsUnnormalisedData(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PaymentContext(1, 2, 'element', '12,50', 'EUR');
    }

    public function testPaymentResultExposesConfirmedState(): void
    {
        self::assertTrue((new PaymentResult(PaymentResult::CONFIRMED, 'Stripe: pi_123'))->isConfirmed());
        self::assertFalse((new PaymentResult(PaymentResult::PENDING))->isConfirmed());
    }
}
