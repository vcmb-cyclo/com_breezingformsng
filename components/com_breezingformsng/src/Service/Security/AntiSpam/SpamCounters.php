<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Security\AntiSpam;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

final class SpamCounters
{
    private const int DAY = 86400;
    private const int HISTORY = 30 * self::DAY;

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
                . ' WHERE bucket < ' . ($now - self::DAY)
                . ' AND (CHAR_LENGTH(counter_key) = 64 OR bucket < ' . ($now - self::HISTORY) . ') LIMIT 500')->execute();
        }

        return $reason;
    }

    /** @return array{int, int, int} Blocked attempts over the last 24 hours, 7 days and 30 days. */
    public function rollingTotals(): array
    {
        $now = intdiv(time(), 60) * 60;
        $query = $this->db->createQuery()
            ->select([
                'SUM(CASE WHEN bucket > ' . ($now - self::DAY) . ' THEN hits ELSE 0 END)',
                'SUM(CASE WHEN bucket > ' . ($now - 7 * self::DAY) . ' THEN hits ELSE 0 END)',
                'SUM(hits)',
            ])
            ->from($this->db->quoteName('#__bfng_spam_counts'))
            ->where('bucket > ' . ($now - self::HISTORY))
            ->where('bucket <= ' . $now)
            ->where('CHAR_LENGTH(counter_key) < 64');
        $row = $this->db->setQuery($query)->loadRow();

        if (!is_array($row)) {
            return [0, 0, 0];
        }

        return [Cast::int($row[0] ?? 0), Cast::int($row[1] ?? 0), Cast::int($row[2] ?? 0)];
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
