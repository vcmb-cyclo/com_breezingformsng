<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Site\Service\Callback;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Vcmb\Component\BreezingformsNG\Site\Service\Support\RedirectHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentProviderRegistry;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentWebhookContext;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentWebhookProviderInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentResult;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentReturnContext;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentReturnProviderInterface;

/**
 * Stripe payment callbacks: checkout confirmation and paid-file download.
 */
final class StripeCallback
{
    public function __construct(
        private readonly CMSApplication $application,
        private readonly DatabaseInterface $database,
        private readonly PaymentFormLoader $paymentFormLoader,
        private readonly PaymentRecordService $paymentRecordService,
        private readonly RedirectHelper $redirectHelper,
        private readonly PaymentDownloadService $paymentDownloadService,
        private readonly ?PaymentProviderRegistry $paymentProviderRegistry = null,
    ) {
    }

    public function confirm(): void
    {
        $input = $this->application->getInput();
        $formId = $input->getInt('form_id', 0);
        $recordId = $input->getInt('record_id', 0);
        $form = $this->paymentFormLoader->load($formId);

        if ($form === null) {
            $this->redirectHelper->to(Uri::root(), Text::_('COM_BREEZINGFORMSNG_FORM_DOES_NOT_EXIST'));
            $this->application->close();
            return;
        }

        $areas = $this->paymentFormLoader->decodeAreas($form);
        $options = $this->stripeOptions($areas);
        $provider = $this->paymentProviderRegistry?->forElementType('bfStripe');

        if (!$provider instanceof PaymentReturnProviderInterface || $options === null) {
            $msg = Text::_('COM_BREEZINGFORMSNG_STRIPE_CHECKOUT_FAILED');
            require_once JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php';
            return;
        }

        $result = $provider->confirmReturn(new PaymentReturnContext(
            $formId,
            $recordId,
            $input->getString('session_id', ''),
            $input->getString('token', ''),
            $options,
        ));

        if ($result->status === PaymentResult::PENDING) {
            $this->redirectHelper->to(Uri::root(), Text::_('COM_BREEZINGFORMSNG_STRIPE_PAYMENT_PENDING'));
            return;
        }

        if ($result->status !== PaymentResult::CONFIRMED) {
            $msg = Text::_('COM_BREEZINGFORMSNG_STRIPE_SESSION_UNVERIFIED');
            require_once JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php';
            return;
        }

        $this->completeProviderReturn($options, $formId, $recordId, $result);
    }

    /**
     * Records a Checkout payment from Stripe's signed webhook, so that a payment
     * is kept even when the customer never comes back to the site.
     */
    public function webhook(): void
    {
        $input = $this->application->getInput();
        $formId = $input->getInt('form_id', 0);
        $form = $this->paymentFormLoader->load($formId);
        $options = $this->stripeOptions($form === null ? null : $this->paymentFormLoader->decodeAreas($form));
        $provider = $this->paymentProviderRegistry?->forElementType('bfStripe');

        if ($options === null) {
            $this->respondToWebhook(400, 'Stripe form element is unavailable.');
            return;
        }

        if (!$provider instanceof PaymentWebhookProviderInterface) {
            $this->respondToWebhook(503, 'Stripe provider is unavailable.');
            return;
        }

        $result = $provider->handleWebhook(new PaymentWebhookContext(
            $formId,
            (string) file_get_contents('php://input'),
            $input->server->getString('HTTP_STRIPE_SIGNATURE', ''),
            $options,
        ));

        if ($result->status === PaymentResult::IGNORED) {
            $this->respondToWebhook(200);
            return;
        }

        if ($result->status !== PaymentResult::CONFIRMED) {
            $this->respondToWebhook(400, 'Stripe webhook verification failed.');
            return;
        }

        $recordId = self::integerValue($result->metadata['record_id'] ?? null, 0);
        $transaction = (string) ($result->transactionId ?? '');
        $paymentDate = self::stringValue($result->metadata['payment_date'] ?? null, '');
        $testAccount = self::integerValue($result->metadata['test_account'] ?? null, 1);

        if ($recordId < 1 || $transaction === '' || $paymentDate === '') {
            $this->respondToWebhook(400, 'Stripe webhook result was incomplete.');
            return;
        }

        $this->database->transactionStart();
        try {
            $recordedNow = $this->paymentRecordService->storeTransactionOnce(
                $recordId,
                $transaction,
                $paymentDate,
                $testAccount
            );
            if ($recordedNow && file_exists(JPATH_SITE . '/bf_stripe_success.php')) {
                require_once JPATH_SITE . '/bf_stripe_success.php';
            }
            $this->database->transactionCommit();
        } catch (\Throwable) {
            $this->database->transactionRollback();
            $this->respondToWebhook(500, 'Could not record Stripe payment.');
            return;
        }

        if (!empty($options['sendNotificationAfterPayment'])) {
            try {
                if (
                    !bf_sendNotificationByPaymentCache($formId, $recordId, 'admin')
                    || !bf_sendNotificationByPaymentCache($formId, $recordId, 'mailback')
                ) {
                    $this->respondToWebhook(500, 'Could not send payment notification.');
                    return;
                }
            } catch (\Throwable) {
                $this->respondToWebhook(500, 'Could not send payment notification.');
                return;
            }
        }

        $this->respondToWebhook(200);
    }

    /**
     * @param array<mixed>|null $areas
     * @return array<mixed>|null
     */
    private function stripeOptions(?array $areas): ?array
    {
        foreach ($areas ?? [] as $area) {
            $elements = is_array($area) && is_array($area['elements'] ?? null) ? $area['elements'] : [];

            foreach ($elements as $element) {
                if (
                    is_array($element)
                    && ($element['internalType'] ?? '') === 'bfStripe'
                    && is_array($element['options'] ?? null)
                ) {
                    return $element['options'];
                }
            }
        }

        return null;
    }

    private function respondToWebhook(int $status, string $problem = ''): void
    {
        if ($problem !== '') {
            Log::add('Stripe webhook: ' . $problem, $status >= 500 ? Log::ERROR : Log::WARNING, 'com_breezingformsng');
        }

        $this->application->setHeader('status', (string) $status, true);
        $this->application->sendHeaders();
        $this->application->close();
    }

    /**
     * Complete a verified browser return without exposing provider details to the core.
     *
     * @param array<string, mixed> $options
     */
    private function completeProviderReturn(
        array $options,
        int $formId,
        int $recordId,
        PaymentResult $result
    ): void {
        $transaction = (string) ($result->transactionId ?? '');
        $paymentDate = self::stringValue($result->metadata['payment_date'] ?? null, '');
        $testAccount = self::integerValue($result->metadata['test_account'] ?? null, 1);

        if ($transaction === '' || $paymentDate === '') {
            $msg = Text::_('COM_BREEZINGFORMSNG_STRIPE_SESSION_UNVERIFIED');
            require_once JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php';
            return;
        }

        $this->database->transactionStart();
        try {
            $recordedNow = $this->paymentRecordService->storeTransactionOnce(
                $recordId,
                $transaction,
                $paymentDate,
                $testAccount
            );
            if ($recordedNow && file_exists(JPATH_SITE . '/bf_stripe_success.php')) {
                require_once JPATH_SITE . '/bf_stripe_success.php';
            }
            $this->database->transactionCommit();
        } catch (\Throwable) {
            $this->database->transactionRollback();
            $msg = Text::_('COM_BREEZINGFORMSNG_STRIPE_CHECKOUT_FAILED');
            require_once JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php';
            return;
        }

        if (!empty($options['sendNotificationAfterPayment'])) {
            bf_sendNotificationByPaymentCache($formId, $recordId, 'admin');
            bf_sendNotificationByPaymentCache($formId, $recordId, 'mailback');
        }

        if (!empty($options['downloadableFile'])) {
            $form_id = $formId;
            $record_id = $recordId;
            // The download endpoint adds this prefix back when matching the stored payment.
            $tx_token = substr($transaction, strlen('Stripe: '));
            $tries = self::integerValue($options['downloadTries'] ?? null, 0);
            require_once JPATH_SITE . '/components/com_breezingformsng/downloadtpl/stripe_download.php';
            return;
        }

        $returnMode = self::stringValue($options['thankYouPageMode'] ?? null, '');
        if ($returnMode === 'bf') {
            $page = max(1, self::integerValue($options['thankYouPageNumber'] ?? null, 2));
            $this->redirectHelper->to(
                Uri::root() . 'index.php?option=com_breezingformsng&ff_form=' . $formId . '&ff_page=' . $page
            );
        } elseif (self::stringValue($options['thankYouPage'] ?? null, '') !== '') {
            $this->redirectHelper->to(self::stringValue($options['thankYouPage'] ?? null, ''));
        } else {
            $this->redirectHelper->to(
                Uri::root(),
                Text::_('COM_BREEZINGFORMSNG_THANK_YOU_FOR_PAYING_WITH_STRIPE')
            );
        }
    }

    private static function integerValue(mixed $value, int $default): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        return $default;
    }

    private static function stringValue(mixed $value, string $default): string
    {
        return is_string($value) ? $value : $default;
    }

    public function download(): void
    {
        $this->paymentDownloadService->download(
            'bfStripe',
            'COM_BREEZINGFORMSNG_COULD_NOT_FIND_PAYMENT_DATA',
            'token',
            'Stripe'
        );
    }
}
