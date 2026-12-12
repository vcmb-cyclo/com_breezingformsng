<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Plugin\BreezingformsAddons\Stripe\Service;

use Joomla\CMS\Log\Log;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentCheckoutProviderInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentContext;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentResult;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentReturnContext;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentReturnProviderInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentWebhookContext;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentWebhookProviderInterface;

/** Creates Stripe Checkout sessions for the component payment contract. */
final class StripePaymentProvider implements
    PaymentCheckoutProviderInterface,
    PaymentReturnProviderInterface,
    PaymentWebhookProviderInterface
{
    #[\Override]
    public function id(): string
    {
        return 'stripe';
    }

    /** @return list<string> */
    #[\Override]
    public function elementTypes(): array
    {
        return ['Stripe', 'bfStripe'];
    }

    #[\Override]
    public function createCheckout(PaymentContext $context): PaymentResult
    {
        $secretKey = trim((string) ($context->options['secretKey'] ?? ''));
        $successUrl = (string) ($context->options['successUrl'] ?? '');
        $cancelUrl = (string) ($context->options['cancelUrl'] ?? '');

        if ($secretKey === '' || $successUrl === '' || $cancelUrl === '') {
            return new PaymentResult(PaymentResult::FAILED, messageKey: 'COM_BREEZINGFORMSNG_STRIPE_CHECKOUT_FAILED');
        }

        try {
            \Vcmb\Component\BreezingformsNG\Administrator\Helper\VendorHelper::load();
            $stripe = new \Stripe\StripeClient($secretKey);
            $excluded = array_values(array_filter(
                (array) ($context->options['excludedPaymentMethods'] ?? []),
                static fn(mixed $method): bool => is_string($method) && $method !== ''
            ));
            $parameters = [
                'customer_email' => (string) ($context->options['email'] ?? ''),
                'billing_address_collection' => 'auto',
                'line_items' => [[
                    'price_data' => [
                        'currency' => strtolower($context->currency),
                        'product_data' => ['name' => (string) ($context->options['itemname'] ?? '')],
                        'unit_amount' => (int) $context->amount,
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'client_reference_id' => (string) $context->recordId,
                'metadata' => [
                    'form_id' => (string) $context->formId,
                    'record_id' => (string) $context->recordId,
                ],
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
            ];

            if ($excluded !== []) {
                $parameters['excluded_payment_method_types'] = $excluded;
            }

            $session = $stripe->checkout->sessions->create($parameters);

            return new PaymentResult(
                PaymentResult::CREATED,
                (string) ($session->id ?? ''),
                metadata: ['checkout_url' => (string) ($session->url ?? '')]
            );
        } catch (\Throwable $exception) {
            Log::add('Stripe Checkout session creation failed.', Log::ERROR, 'com_breezingformsng');

            return new PaymentResult(PaymentResult::FAILED, messageKey: 'COM_BREEZINGFORMSNG_STRIPE_CHECKOUT_FAILED');
        }
    }

    #[\Override]
    public function handleWebhook(PaymentWebhookContext $context): PaymentResult
    {
        $secret = trim((string) ($context->options['webhookSecret'] ?? ''));

        if ($secret === '') {
            return new PaymentResult(PaymentResult::FAILED);
        }

        try {
            \Vcmb\Component\BreezingformsNG\Administrator\Helper\VendorHelper::load();
            $event = \Stripe\Webhook::constructEvent($context->payload, $context->signature, $secret);
        } catch (\Throwable) {
            return new PaymentResult(PaymentResult::FAILED);
        }

        $session = $event->data->object ?? null;

        if (!$session instanceof \Stripe\Checkout\Session) {
            return new PaymentResult(PaymentResult::IGNORED);
        }

        $paidEvent = in_array(
            (string) $event->type,
            ['checkout.session.completed', 'checkout.session.async_payment_succeeded'],
            true
        );

        if (!$paidEvent || (string) $session->payment_status !== 'paid') {
            return new PaymentResult(PaymentResult::IGNORED);
        }

        $metadataFormId = isset($session->metadata['form_id']) ? (string) $session->metadata['form_id'] : '';
        $recordId = filter_var(
            $session->client_reference_id,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($metadataFormId !== (string) $context->formId || $recordId === false) {
            return new PaymentResult(PaymentResult::IGNORED);
        }

        $paymentIntentId = $session->payment_intent instanceof \Stripe\PaymentIntent
            ? $session->payment_intent->id
            : (string) $session->payment_intent;

        try {
            $stripe = new \Stripe\StripeClient((string) ($context->options['secretKey'] ?? ''));
            $paymentIntent = $stripe->paymentIntents->retrieve($paymentIntentId, []);
            $stripe->paymentIntents->update($paymentIntent->id, [
                'description' => (string) ($context->options['itemname'] ?? ''),
            ]);
        } catch (\Throwable) {
            return new PaymentResult(PaymentResult::FAILED);
        }

        return new PaymentResult(
            PaymentResult::CONFIRMED,
            'Stripe: ' . strip_tags((string) $paymentIntent->id),
            metadata: [
                'record_id' => (int) $recordId,
                'payment_date' => date('Y-m-d H:i:s', (int) $paymentIntent->created),
                'test_account' => $paymentIntent->livemode ? 0 : 1,
            ]
        );
    }

    #[\Override]
    public function confirmReturn(PaymentReturnContext $context): PaymentResult
    {
        if ($context->sessionId === '') {
            return new PaymentResult(PaymentResult::FAILED);
        }

        $secretKey = trim((string) ($context->options['secretKey'] ?? ''));

        if ($secretKey === '') {
            return new PaymentResult(PaymentResult::FAILED);
        }

        try {
            \Vcmb\Component\BreezingformsNG\Administrator\Helper\VendorHelper::load();
            $stripe = new \Stripe\StripeClient($secretKey);
            $session = $stripe->checkout->sessions->retrieve($context->sessionId, []);
        } catch (\Throwable) {
            return new PaymentResult(PaymentResult::FAILED);
        }

        $metadataFormId = isset($session->metadata['form_id'])
            ? (string) $session->metadata['form_id']
            : '';

        if (
            $metadataFormId !== (string) $context->formId
            || (string) $session->client_reference_id !== (string) $context->recordId
        ) {
            return new PaymentResult(PaymentResult::FAILED);
        }

        if ((string) $session->payment_status !== 'paid' && (string) $session->status !== 'complete') {
            return new PaymentResult(PaymentResult::FAILED);
        }

        if ((string) $session->payment_status !== 'paid') {
            return new PaymentResult(PaymentResult::PENDING);
        }

        $paymentIntentId = $session->payment_intent instanceof \Stripe\PaymentIntent
            ? $session->payment_intent->id
            : (string) $session->payment_intent;

        try {
            $paymentIntent = $stripe->paymentIntents->retrieve($paymentIntentId, []);
            $stripe->paymentIntents->update($paymentIntent->id, [
                'description' => (string) ($context->options['itemname'] ?? ''),
            ]);
        } catch (\Throwable) {
            return new PaymentResult(PaymentResult::FAILED);
        }

        return new PaymentResult(
            PaymentResult::CONFIRMED,
            'Stripe: ' . strip_tags((string) $paymentIntent->id),
            metadata: [
                'payment_date' => date('Y-m-d H:i:s', (int) $paymentIntent->created),
                'test_account' => $paymentIntent->livemode ? 0 : 1,
            ]
        );
    }
}
