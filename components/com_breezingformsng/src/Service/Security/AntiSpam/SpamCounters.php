<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Security\AntiSpam;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class SpamCounters
{
    public function __construct(private DatabaseInterface $db)
    {
    }

    private function increment(int $bucket, int $form, string $key): int
    {
        $table = $this->db->quoteName('#__bfng_spam_counts');
        $where = 'bucket = ' . $bucket . ' AND form_id = ' . $form
            . ' AND counter_key = ' . $this->db->quote($key);
        $this->db->setQuery('INSERT INTO ' . $table . ' (bucket, form_id, counter_key, hits) VALUES ('
            . $bucket . ', ' . $form . ', ' . $this->db->quote($key) . ', 1) ON DUPLICATE KEY UPDATE hits = hits + 1')->execute();

        return (int) $this->db->setQuery('SELECT hits FROM ' . $table . ' WHERE ' . $where)->loadResult();
    }

    public function filter(int $form, int $limit, string $address, string $secret, ?string $reason): ?string
    {
        $now = time();
        if ($reason === null && $limit > 0 && $address !== '') {
            $hour = intdiv($now, 3600) * 3600;
            $key = hash_hmac('sha256', $hour . ':' . $form . ':' . $address, $secret);
            if ($this->increment($hour, $form, $key) > $limit) {
                $reason = 'rate_limited';
            }
        }
        if ($reason !== null) {
            $this->increment(intdiv($now, 60) * 60, $form, $reason);
        }
        if (random_int(1, 50) === 1) {
            $this->db->setQuery('DELETE FROM ' . $this->db->quoteName('#__bfng_spam_counts')
                . ' WHERE bucket < ' . ($now - 86400) . ' LIMIT 500')->execute();
        }

        return $reason;
    }

    /** @return list<int> */
    public function totals(): array
    {
        $query = $this->db->createQuery()
            ->select(['counter_key', 'SUM(hits) AS total'])
            ->from($this->db->quoteName('#__bfng_spam_counts'))
            ->where('bucket >= ' . (time() - 86400))
            ->where('CHAR_LENGTH(counter_key) < 64')
            ->group('counter_key');
        $counts = $this->db->setQuery($query)->loadAssocList('counter_key', 'total');

        return [(int) array_sum($counts), (int) ($counts['rate_limited'] ?? 0), (int) ($counts['honeypot'] ?? 0)];
    }
}
