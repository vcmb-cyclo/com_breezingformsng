<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook;

\defined('_JEXEC') or die;

/** Rejects webhook destinations which could reach the local network. */
final class WebhookUrlPolicy
{
    /** @var \Closure(string): list<string> */
    private \Closure $resolver;

    /** @param null|callable(string): list<string> $resolver */
    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver instanceof \Closure
            ? $resolver
            : static function (string $host): array {
                $ipv4 = gethostbynamel($host) ?: [];
                $records = dns_get_record($host, DNS_AAAA);
                $ipv6 = [];
                foreach (is_array($records) ? $records : [] as $record) {
                    if (is_string($record['ipv6'] ?? null)) {
                        $ipv6[] = $record['ipv6'];
                    }
                }

                return array_values(array_unique(array_merge($ipv4, $ipv6)));
            };
    }

    public function assertAllowed(string $url): void
    {
        if (preg_match('/[\r\n]/', $url) === 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new \InvalidArgumentException('Webhook URL is invalid.');
        }

        $parts = parse_url($url);
        if (
            !is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || !isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
            || (($parts['port'] ?? 443) !== 443)
        ) {
            throw new \InvalidArgumentException('Webhook URL must use HTTPS on port 443 without credentials or a fragment.');
        }

        $host = (string) $parts['host'];
        if ($host === '' || strtolower($host) === 'localhost') {
            throw new \InvalidArgumentException('Webhook host is not allowed.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $addresses = [$host];
        } else {
            $addresses = ($this->resolver)($host);
            if ($addresses === []) {
                throw new \InvalidArgumentException('Webhook host could not be resolved.');
            }
        }

        foreach ($addresses as $address) {
            if (!is_string($address) || !$this->isPublicAddress($address)) {
                throw new \InvalidArgumentException('Webhook host resolves to a forbidden address.');
            }
        }
    }

    private function isPublicAddress(string $address): bool
    {
        return filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}
