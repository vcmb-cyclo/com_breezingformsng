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
use Vcmb\Component\BreezingformsNG\Site\Service\Submission\PayPalPayment;
use Joomla\Http\Http;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * PayPal payment callbacks: IPN notification, return-URL confirmation,
 * paid-file download and the connect interstitial message.
 */
final class PayPalCallback
{
    public function __construct(
        private readonly CMSApplication $application,
        private readonly PaymentFormLoader $paymentFormLoader,
        private readonly PaymentRecordService $paymentRecordService,
        private readonly RedirectHelper $redirectHelper,
        private readonly PaymentDownloadService $paymentDownloadService,
        private readonly Http $http,
    ) {
    }

    public function confirmIpn(): void
    {
        $input = $this->application->getInput();
        $form = $this->paymentFormLoader->load($input->getInt('form_id', -1));
        if ($form === null) {
            $this->application->setHeader('status', '200', true);
            $this->application->close();

            return;
        }

        $areas = $this->paymentFormLoader->decodeAreas($form);
        if ($areas === null) {
            $this->application->setHeader('status', '200', true);
            $this->application->close();

            return;
        }

        foreach ($areas as $area) {
            $elements = is_array($area) && is_array($area['elements'] ?? null) ? $area['elements'] : [];
            foreach ($elements as $element) {
                if (is_array($element) && ($element['internalType'] ?? null) == 'bfPayPal') {
                    /** @var array<string, mixed> $options */
                    $options = is_array($element['options'] ?? null) ? $element['options'] : [];

                    $auth_token = $options['token'];
                    $business = Cast::string($options['business'] ?? '');
                    $paypal = 'https://www.paypal.com';
                    if ($options['testaccount']) {
                        $paypal = 'https://www.sandbox.paypal.com';
                        $auth_token = $options['testToken'];
                        $business = Cast::string($options['testBusiness'] ?? '');
                    }

                    $req = 'cmd=_notify-validate';

                    $tx_token = $input->getString('txn_id', '0');
                    foreach ($input->post->getArray() as $key => $value) {
                        if (is_array($value)) {
                            continue;
                        }

                        $value = urlencode(stripslashes(Cast::string($value)));
                        $req .= "&$key=$value";
                    }

                    $verification = $this->requestVerification($paypal, $req);

                    $recordId = $input->getInt('record_id', -1);

                    if ($verification === 'VERIFIED') {
                        $record = $this->paymentRecordService->find($recordId);
                        $payment = new PayPalPayment();
                        $expected = $payment->verify(
                            (string) $input->post->getString('custom', ''),
                            $recordId,
                            Cast::string($this->application->get('secret'))
                        );

                        // Only a completed payment for this record, of the amount the
                        // server asked for, is recorded: PayPal also notifies pending
                        // payments and refunds, and any genuine notification can be
                        // sent again to another record.
                        if (
                            $record !== null
                            && $record->paypal_tx_id === ''
                            && $input->post->getString('payment_status', '') === 'Completed'
                            && $expected !== null
                            && $payment->isReceiver(
                                $business,
                                $input->post->getString('receiver_email', ''),
                                $input->post->getString('receiver_id', '')
                            )
                            && $payment->matches(
                                $expected,
                                $input->post->getString('mc_gross', ''),
                                $input->post->getString('mc_currency', '')
                            )
                        ) {
                            $paypalTxId = 'PayPal: ' . $tx_token . ' (VALID)';
                            $paymentDate = date('Y-m-d H:i:s');
                            $testaccount = $options['testaccount'] ? 1 : 0;

                            // Atomic: of two simultaneous notifications only one records the
                            // payment and runs the success script and the notifications.
                            $stored = $this->paymentRecordService->storeTransactionOnce(
                                $recordId,
                                $paypalTxId,
                                $paymentDate,
                                $testaccount
                            );

                            if ($stored) {
                                // trigger a script after succeeded payment?
                                if (file_exists(JPATH_SITE . '/bf_paypalipn_success.php')) {
                                    require_once(JPATH_SITE . '/bf_paypalipn_success.php');
                                }

                                // send mail after succeeded payment?
                                if (isset($options['sendNotificationAfterPayment']) && $options['sendNotificationAfterPayment']) {
                                    \bf_sendNotificationByPaymentCache($input->getInt('form_id', -1), $recordId, 'admin');
                                    \bf_sendNotificationByPaymentCache($input->getInt('form_id', -1), $recordId, 'mailback');
                                }
                            }
                        } elseif ($record !== null && $record->paypal_tx_id === '' && $input->post->getString('payment_status', '') === 'Completed') {
                            Log::add(
                                'PayPal notification for record ' . $recordId . ' ignored: its receiver, amount, currency or signature is not the expected one.',
                                Log::WARNING,
                                'com_breezingformsng'
                            );
                        }
                    } elseif ($verification === 'INVALID') {
                        // Anyone can post a notification that PayPal calls invalid: it
                        // must not change a record, or block the real payment.
                        Log::add(
                            'PayPal notification for record ' . $recordId . ' refused: PayPal does not know it.',
                            Log::WARNING,
                            'com_breezingformsng'
                        );
                    }

                    $this->application->setHeader('status', '200', true);

                    break;
                }
            }
        }
    }

    public function confirm(): void
    {
        $input = $this->application->getInput();
        $form = $this->paymentFormLoader->load($input->getInt('form_id', -1));
        if ($form === null) {
            $this->redirectHelper->to(Uri::root(), Text::_('COM_BREEZINGFORMSNG_FORM_DOES_NOT_EXIST'));
            $this->application->close();

            return;
        }

        $areas = $this->paymentFormLoader->decodeAreas($form);
        if ($areas === null) {
            $this->redirectHelper->to(Uri::root(), Text::_('COM_BREEZINGFORMSNG_COULD_NOT_FIND_PAYPAL_DATA'));
            $this->application->close();

            return;
        }

        foreach ($areas as $area) {
            $elements = is_array($area) && is_array($area['elements'] ?? null) ? $area['elements'] : [];
            foreach ($elements as $element) {
                if (is_array($element) && ($element['internalType'] ?? null) == 'bfPayPal') {
                    /** @var array<string, mixed> $options */
                    $options = is_array($element['options'] ?? null) ? $element['options'] : [];

                    $auth_token = $options['token'];
                    $paypal = 'https://www.paypal.com';
                    if ($options['testaccount']) {
                        $paypal = 'https://www.sandbox.paypal.com';
                        $auth_token = $options['testToken'];
                    }

                    $req = 'cmd=_notify-synch';

                    $tx_token = $input->getString('tx', '0');
                    $req .= "&tx=" . urlencode(Cast::string($tx_token)) . "&at=" . urlencode(Cast::string($auth_token));

                    $lines = explode("\n", $this->requestVerification($paypal, $req));
                    $keyarray = array();

                    if (strcmp($lines[0], "SUCCESS") == 0) {
                        for ($i = 1; $i < count($lines); $i++) {
                            if ($lines[$i] != "") {
                                [$key, $val] = array_pad(explode('=', $lines[$i], 2), 2, '');
                                $keyarray[urldecode($key)] = urldecode($val);
                            }
                        }

                        $payment = new PayPalPayment();
                        $expected = $payment->verify(
                            (string) ($keyarray['custom'] ?? ''),
                            $input->getInt('record_id', -1),
                            Cast::string($this->application->get('secret'))
                        );

                        // The amount and currency are the ones the server signed for this
                        // record, whatever the browser sent to PayPal.
                        if (!$payment->isCompleted((string) ($keyarray['payment_status'] ?? ''))) {
                            $success = false;
                            // Nothing is stored and nothing is granted until PayPal reports it completed.
                            $msg = Text::_(
                                $payment->isPending((string) ($keyarray['payment_status'] ?? ''))
                                    ? 'COM_BREEZINGFORMSNG_PAYMENT_PENDING'
                                    : 'JERROR_AN_ERROR_HAS_OCCURRED'
                            );
                            require_once(JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php');
                        } elseif ($expected === null || !$payment->matches($expected, (string) ($keyarray['mc_gross'] ?? ''), (string) ($keyarray['mc_currency'] ?? ''))) {
                            $success = false;
                            $msg = Text::_('COM_BREEZINGFORMSNG_PAYMENT_AMOUNT_CURRENCY_INVALID');
                            require_once(JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php');
                        } else {
                            $recordId = $input->getInt('record_id', -1);
                            $record = $this->paymentRecordService->find($recordId);

                            if ($record === null) {
                                $success = false;
                                $msg = Text::_('COM_BREEZINGFORMSNG_PAYMENT_RECORD_NOT_FOUND');
                                require_once(JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php');
                            } elseif ($record->paypal_tx_id === '') {
                                $paypalTxId = 'PayPal: ' . $tx_token;
                                $paymentDate = date('Y-m-d H:i:s', (int) strtotime($keyarray["payment_date"]));
                                $testaccount = $options['testaccount'] ? 1 : 0;
                                $this->paymentRecordService->storeTransaction(
                                    $recordId,
                                    $paypalTxId,
                                    $paymentDate,
                                    $testaccount
                                );

                                // trigger a script after succeeded payment?
                                if (file_exists(JPATH_SITE . '/bf_paypal_success.php')) {
                                    require_once(JPATH_SITE . '/bf_paypal_success.php');
                                }

                                // send mail after succeeded payment?
                                if (isset($options['sendNotificationAfterPayment']) && $options['sendNotificationAfterPayment']) {
                                    \bf_sendNotificationByPaymentCache($input->getInt('form_id', -1), $input->getInt('record_id', -1), 'admin');
                                    \bf_sendNotificationByPaymentCache($input->getInt('form_id', -1), $input->getInt('record_id', -1), 'mailback');
                                }

                                if ($options['downloadableFile']) {
                                    $record_id = $input->getInt('record_id', -1);
                                    $tries = $options['downloadTries'];
                                    $form_id = $input->getInt('form_id', -1);
                                    require_once(JPATH_SITE . '/components/com_breezingformsng/downloadtpl/download.php');
                                } else {
                                    if ($options['thankYouPage'] != '') {
                                        $this->redirectHelper->to(Cast::string($options['thankYouPage']));
                                    } else {
                                        $this->redirectHelper->to(Uri::root(), Text::_('COM_BREEZINGFORMSNG_THANK_YOU_FOR_PAYING_WITH_PAYPAL'));
                                    }
                                }

                                $success = true;
                            } else {
                                if ($options['downloadableFile']) {
                                    $record_id = $input->getInt('record_id', -1);
                                    $tries = $options['downloadTries'];
                                    $form_id = $input->getInt('form_id', -1);
                                    require_once(JPATH_SITE . '/components/com_breezingformsng/downloadtpl/download.php');
                                } else {
                                    if ($options['useIpn']) {
                                        if ($options['thankYouPage'] != '') {
                                            $this->redirectHelper->to(Cast::string($options['thankYouPage']));
                                        } else {
                                            $this->redirectHelper->to(Uri::root(), Text::_('COM_BREEZINGFORMSNG_THANK_YOU_FOR_PAYING_WITH_PAYPAL'));
                                        }
                                    } else {
                                        $success = false;
                                        $msg = Text::_('COM_BREEZINGFORMSNG_PAYMENT_TRANSACTION_ALREADY_PROCESSED');
                                        require_once(JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php');
                                    }
                                }
                            }
                        }
                    } elseif (strcmp($lines[0], "FAIL") == 0) {
                        $success = false;
                        $msg = Text::_('COM_BREEZINGFORMSNG_PAYMENT_VERIFICATION_FAILED');
                        require_once(JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php');
                    } else {
                        $success = false;
                        $msg = Text::_('COM_BREEZINGFORMSNG_PAYMENT_VERIFICATION_EMPTY');
                        require_once(JPATH_SITE . '/components/com_breezingformsng/downloadtpl/error.php');
                    }

                    break;
                }
            }
        }
    }

    public function download(): void
    {
        $this->paymentDownloadService->download(
            'bfPayPal',
            'COM_BREEZINGFORMSNG_COULD_NOT_FIND_PAYPAL_DATA',
            'tx',
            'PayPal',
            true
        );
    }

    public function connectMessage(): void
    {
        echo '<div class="payPalConnectMsg"><div class="paymentConnectMsg">'
            . htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_PLEASE_WAIT_REQUEST'), ENT_QUOTES, 'UTF-8')
            . '</div></div>';
    }

    private function requestVerification(string $paypalUrl, string $body): string
    {
        try {
            $response = $this->http->post(
                $paypalUrl . '/cgi-bin/webscr',
                $body,
                ['Content-Type' => 'application/x-www-form-urlencoded'],
            );

            return trim((string) $response->getBody());
        } catch (\RuntimeException) {
            return '';
        }
    }
}
