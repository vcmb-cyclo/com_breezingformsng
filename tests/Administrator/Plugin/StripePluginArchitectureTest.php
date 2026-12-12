<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Plugin;

use PHPUnit\Framework\TestCase;

final class StripePluginArchitectureTest extends TestCase
{
    private const ROOT = __DIR__;

    public function testStripeAddonManifestAndInstallerRegistrationArePresent(): void
    {
        $manifest = $this->read(
            'administrator/components/com_breezingformsng/plugins/breezingforms_addons/stripe/stripe.xml'
        );
        $installer = $this->read('script.php');

        self::assertStringContainsString('group="breezingforms_addons"', $manifest);
        self::assertStringContainsString('plugin="stripe"', $manifest);
        self::assertStringContainsString(
            '<namespace path="src">Vcmb\\Plugin\\BreezingformsAddons\\Stripe</namespace>',
            $manifest
        );
        self::assertStringContainsString(
            "\$plugins['breezingforms_addons'] = ['mailchimp', 'salesforce', 'dropbox', 'stripe'];",
            $installer
        );
    }

    public function testStripePluginRegistersTheCommonProviderContract(): void
    {
        $extension = $this->read(
            'administrator/components/com_breezingformsng/plugins/breezingforms_addons/stripe/src/Extension/Stripe.php'
        );
        $provider = $this->read(
            'administrator/components/com_breezingformsng/plugins/breezingforms_addons/stripe/'
            . 'src/Service/StripePaymentProvider.php'
        );

        self::assertStringContainsString('PaymentProvidersEvent::NAME', $extension);
        self::assertStringContainsString('PaymentProviderRegistry', $extension);
        self::assertStringContainsString('PaymentCheckoutProviderInterface', $provider);
        self::assertStringContainsString('PaymentWebhookProviderInterface', $provider);
        self::assertStringContainsString('$session->metadata[\'form_id\']', $provider);
        self::assertStringContainsString('$context->formId', $provider);
    }

    public function testCorePaymentPathsDoNotLoadTheStripeSdkDirectly(): void
    {
        foreach (
            [
                'components/com_breezingformsng/src/Service/Submission/SubmissionEngine.php',
                'components/com_breezingformsng/src/Service/Callback/StripeCallback.php',
            ] as $path
        ) {
            $source = $this->read($path);

            self::assertStringNotContainsString('StripeClient', $source, $path);
            self::assertStringNotContainsString('VendorHelper::load', $source, $path);
        }
    }

    private function read(string $path): string
    {
        $contents = file_get_contents(dirname(self::ROOT, 3) . '/' . $path);

        self::assertIsString($contents);

        return $contents;
    }
}
