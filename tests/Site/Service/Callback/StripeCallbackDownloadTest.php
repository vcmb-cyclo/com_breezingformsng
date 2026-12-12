<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Callback;

require_once __DIR__ . '/../Rendering/QuickMode/joomla-text-stub.php';
require_once __DIR__ . '/../Rendering/QuickMode/joomla-uri-stub.php';

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\PaymentRecordService;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\StripeCallback;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentResult;

if (!interface_exists(DatabaseInterface::class)) {
    eval('namespace Joomla\\Database; interface DatabaseInterface {}');
}

if (!class_exists(ParameterType::class)) {
    eval(
        'namespace Joomla\\Database;'
        . ' final class ParameterType { public const INTEGER = 1; public const STRING = 2; }'
    );
}

final class StripeCallbackDownloadTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPaidReturnRendersDownloadForTheVerifiedTransaction(): void
    {
        define('JPATH_SITE', dirname(__DIR__, 4));
        $database = new class implements DatabaseInterface {
            public PaymentDownloadQueryDouble $query;
            public bool $committed = false;

            public function createQuery(): PaymentDownloadQueryDouble
            {
                return $this->query = new PaymentDownloadQueryDouble();
            }

            public function quoteName(string $name): string
            {
                return $name;
            }

            public function setQuery(object $query): void
            {
            }

            public function execute(): bool
            {
                return true;
            }

            public function getAffectedRows(): int
            {
                return 1;
            }

            public function transactionStart(): void
            {
            }

            public function transactionCommit(): void
            {
                $this->committed = true;
            }

            public function transactionRollback(): void
            {
            }
        };
        $reflection = new \ReflectionClass(StripeCallback::class);
        $callback = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('database')->setValue($callback, $database);
        $reflection->getProperty('paymentRecordService')->setValue($callback, new PaymentRecordService($database));
        $result = new PaymentResult(PaymentResult::CONFIRMED, 'Stripe: pi_verified', metadata: [
            'payment_date' => '2026-12-13 12:00:00',
            'test_account' => 1,
        ]);

        ob_start();
        try {
            $reflection->getMethod('completeProviderReturn')->invoke(
                $callback,
                ['downloadableFile' => true, 'downloadTries' => 3],
                4,
                12,
                $result
            );
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertTrue($database->committed);
        self::assertSame('Stripe: pi_verified', $database->query->bindings[':paymentTransaction']);
        self::assertSame('12', $database->query->bindings[':recordId']);
        self::assertSame(1, preg_match('/href="([^"]+)"/', $html, $matches));
        parse_str((string) parse_url(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), PHP_URL_QUERY), $query);
        self::assertSame('4', $query['form']);
        self::assertSame('12', $query['record_id']);
        self::assertSame('pi_verified', $query['token']);
        self::assertSame($result->transactionId, 'Stripe: ' . $query['token']);
    }
}
