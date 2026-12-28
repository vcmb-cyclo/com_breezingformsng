<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\PackageSecrets;

final class PackageSecretsTest extends TestCase
{
    /** @return array<string, mixed> */
    private function form(string $credential): array
    {
        $stripe = ['type' => 'element', 'bfType' => 'bfStripe', 'bfName' => 'pay',
            'secretKey' => $credential, 'publishableKey' => $credential, 'webhookSecret' => $credential,
            'amount' => '12.50'];
        $paypal = ['type' => 'element', 'bfType' => 'bfPayPal', 'bfName' => 'paypal',
            'business' => $credential, 'token' => $credential, 'testBusiness' => $credential, 'testToken' => $credential];

        return [
            'name' => 'contact', 'title' => 'Contact', 'mailchimp_api_key' => $credential,
            'salesforce_token' => $credential, 'salesforce_username' => $credential,
            'salesforce_password' => $credential, 'dropbox_email' => $credential, 'dropbox_password' => $credential,
            'template_code' => base64_encode(json_encode(['children' => [
                ['properties' => $stripe], ['properties' => $paypal],
                ['properties' => ['bfType' => 'bfTextfield', 'bfName' => 'message', 'password' => true, 'value' => 'Keep']],
            ]], JSON_THROW_ON_ERROR)),
            'template_areas' => json_encode([['elements' => [
                ['bfType' => 'Stripe', 'name' => 'pay', 'options' => $stripe],
                ['bfType' => 'PayPal', 'name' => 'paypal', 'options' => $paypal],
            ]]], JSON_THROW_ON_ERROR),
        ];
    }

    public function testExportRemovesCredentialsFromColumnsAndBothEditorRepresentations(): void
    {
        $form = $this->form('source-credential-marker');
        $export = PackageSecrets::apply($form);
        self::assertArrayNotHasKey('mailchimp_api_key', $export);
        self::assertArrayNotHasKey('salesforce_password', $export);
        self::assertArrayNotHasKey('dropbox_password', $export);
        self::assertStringNotContainsString('source-credential-marker', json_encode($export));
        $tree = json_decode(base64_decode($export['template_code']), true);
        self::assertSame('', $tree['children'][0]['properties']['secretKey']);
        self::assertSame('12.50', $tree['children'][0]['properties']['amount']);
        self::assertTrue($tree['children'][2]['properties']['password']);
        self::assertSame('Keep', $tree['children'][2]['properties']['value']);
        self::assertSame('source-credential-marker', $form['mailchimp_api_key']);
        self::assertSame($export, PackageSecrets::apply($export));
    }

    public function testLegacyPackageCannotReplaceOrEraseTheTargetCredentials(): void
    {
        $source = $this->form('foreign-credential-marker');
        $target = $this->form('target-credential-marker');
        $import = PackageSecrets::apply($source, $target);

        self::assertArrayNotHasKey('salesforce_token', $import);
        self::assertSame('target-credential-marker', array_replace($target, $import)['mailchimp_api_key']);
        self::assertStringNotContainsString('foreign-credential-marker', json_encode($import));
        $tree = json_decode(base64_decode($import['template_code']), true);
        self::assertSame('target-credential-marker', $tree['children'][0]['properties']['secretKey']);
        $areas = json_decode($import['template_areas'], true);
        self::assertSame('target-credential-marker', $areas[0]['elements'][1]['options']['testToken']);
    }

    public function testRedactedExportPreservesTargetCredentialsWhenImportedBack(): void
    {
        $target = $this->form('target-credential-marker');
        $export = PackageSecrets::apply($target);
        $import = PackageSecrets::apply($export, $target);

        self::assertSame($target, array_replace($target, $import));
    }

    public function testFieldOrderAndForeignIdsDoNotChooseTheCredentials(): void
    {
        $source = $this->form('foreign-credential-marker');
        $target = $this->form('target-credential-marker');
        $tree = json_decode(base64_decode($source['template_code']), true);
        $tree['children'] = array_reverse($tree['children']);
        $tree['children'][2]['properties']['dbId'] = 9999;
        $source['template_code'] = base64_encode(json_encode($tree));
        $import = PackageSecrets::apply($source, $target);
        $tree = json_decode(base64_decode($import['template_code']), true);

        self::assertSame('target-credential-marker', $tree['children'][2]['properties']['secretKey']);
        self::assertSame(9999, $tree['children'][2]['properties']['dbId']);
    }

    public function testRenamedOrDifferentPaymentFieldsDoNotInheritAnotherFieldsCredentials(): void
    {
        $source = $this->form('foreign-credential-marker');
        $tree = json_decode(base64_decode($source['template_code']), true);
        $tree['children'][0]['properties']['bfName'] = 'another_payment';
        $tree['children'][1]['properties']['bfName'] = 'pay';
        $source['template_code'] = base64_encode(json_encode($tree));
        $import = PackageSecrets::apply($source, $this->form('target-credential-marker'));
        $tree = json_decode(base64_decode($import['template_code']), true);

        self::assertSame('', $tree['children'][0]['properties']['secretKey']);
        self::assertSame('', $tree['children'][1]['properties']['token']);
    }

    public function testNewFormsHaveNoImportedCredentialsAndCustomCodeIsNotRewritten(): void
    {
        $source = $this->form('foreign-credential-marker');
        $source['template_code'] = base64_encode('<div>Classic template</div>');
        $source['script1code'] = '// Custom code is not an integration option';
        $import = PackageSecrets::apply($source);

        self::assertSame($source['template_code'], $import['template_code']);
        self::assertSame($source['script1code'], $import['script1code']);
        self::assertStringNotContainsString('foreign-credential-marker', json_encode($import));
        self::assertSame('', array_replace(['mailchimp_api_key' => ''], $import)['mailchimp_api_key']);
    }

    public function testUnnamedPaymentFieldsAreStillRedacted(): void
    {
        $source = $this->form('foreign-credential-marker');
        $tree = json_decode(base64_decode($source['template_code']), true);
        unset($tree['children'][0]['properties']['bfName']);
        $source['template_code'] = base64_encode(json_encode($tree));
        $export = PackageSecrets::apply($source);
        $tree = json_decode(base64_decode($export['template_code']), true);

        self::assertSame('', $tree['children'][0]['properties']['secretKey']);
    }

    public function testConflictingTargetCredentialsAreRejectedInsteadOfChoosingOne(): void
    {
        $target = $this->form('target-credential-marker');
        $tree = json_decode(base64_decode($target['template_code']), true);
        $duplicate = $tree['children'][0];
        $duplicate['properties']['secretKey'] = 'another-target-marker';
        $tree['children'][] = $duplicate;
        $target['template_code'] = base64_encode(json_encode($tree));

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Stripe:pay');
        PackageSecrets::apply($this->form('foreign-credential-marker'), $target);
    }

    public function testRenamedPaymentFieldsAreReportedAsLostOnlyWhenTheTargetHoldsCredentials(): void
    {
        $target = $this->form('target-credential-marker');
        $incoming = $this->form('');
        $tree = json_decode(base64_decode($incoming['template_code']), true);
        $tree['children'][0]['properties']['bfName'] = 'renamed';
        $incoming['template_code'] = base64_encode(json_encode($tree));

        self::assertSame(['Stripe:pay'], PackageSecrets::lostFields($incoming, $target));
        self::assertSame([], PackageSecrets::lostFields($this->form(''), $target));
        self::assertSame([], PackageSecrets::lostFields($incoming, $this->form('')));
    }

    /** @return array<string, mixed> */
    private function captchaForm(string $privateKey): array
    {
        $captcha = ['type' => 'element', 'bfType' => 'bfReCaptcha', 'bfName' => 'captcha', 'pubkey' => 'public-site-key', 'privkey' => $privateKey];

        return [
            'name' => 'contact',
            'template_code' => base64_encode(json_encode(['children' => [['properties' => $captcha]]], JSON_THROW_ON_ERROR)),
            'template_areas' => json_encode([['elements' => [
                ['bfType' => 'ReCaptcha', 'name' => 'captcha', 'pubkey' => 'public-site-key', 'privkey' => $privateKey],
            ]]], JSON_THROW_ON_ERROR),
        ];
    }

    public function testTheCaptchaPrivateKeyLeavesNoPackageButTheSiteKeyTravels(): void
    {
        $export = PackageSecrets::apply($this->captchaForm('source-private-key'));

        self::assertStringNotContainsString('source-private-key', json_encode($export));
        $tree = json_decode(base64_decode($export['template_code']), true);
        self::assertSame('', $tree['children'][0]['properties']['privkey']);
        self::assertSame('public-site-key', $tree['children'][0]['properties']['pubkey']);
        $areas = json_decode($export['template_areas'], true);
        self::assertSame('', $areas[0]['elements'][0]['privkey']);
        self::assertSame('public-site-key', $areas[0]['elements'][0]['pubkey']);
    }

    public function testTheCaptchaPrivateKeyOfTheTargetSurvivesAnImport(): void
    {
        $import = PackageSecrets::apply($this->captchaForm('foreign-private-key'), $this->captchaForm('target-private-key'));

        self::assertStringNotContainsString('foreign-private-key', json_encode($import));
        $tree = json_decode(base64_decode($import['template_code']), true);
        self::assertSame('target-private-key', $tree['children'][0]['properties']['privkey']);
        $areas = json_decode($import['template_areas'], true);
        self::assertSame('target-private-key', $areas[0]['elements'][0]['privkey']);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function replacementsThatDropTheEditorTrees(): iterable
    {
        yield 'empty code and areas' => [['template_code' => '', 'template_areas' => '']];
        yield 'classic code' => [['template_code' => base64_encode('print "hello";'), 'template_areas' => 'not json']];
    }

    /** @param array<string, mixed> $replacement */
    #[\PHPUnit\Framework\Attributes\DataProvider('replacementsThatDropTheEditorTrees')]
    public function testReplacingTheTreesWithEmptyOrNonJsonContentReportsTheLostCredentials(array $replacement): void
    {
        $target = $this->form('target-credential-marker');

        self::assertSame(
            ['Stripe:pay', 'PayPal:paypal'],
            PackageSecrets::lostFields($replacement + ['name' => 'contact'], $target)
        );
    }

    public function testColumnsThePackageDoesNotCarryReportNothing(): void
    {
        self::assertSame([], PackageSecrets::lostFields(['name' => 'contact'], $this->form('target-credential-marker')));
    }
}
