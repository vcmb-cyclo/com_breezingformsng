<?php

/** Example only: not registered or shipped as an active migration. */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Example;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\Migration;

final class ExampleComplementaryMigration implements Migration
{
    private const KEY = 'example_default';

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    public function id(): string
    {
        return '9.0.0.example_default';
    }

    public function version(): string
    {
        return '9.0.0';
    }

    public function description(): string
    {
        return 'Add a default option without changing an existing value';
    }

    public function runOnFreshInstall(): bool
    {
        return true;
    }

    public function preconditions(): void
    {
        if (!in_array($this->db->getPrefix() . 'facileforms_config', $this->db->getTableList(), true)) {
            throw new \RuntimeException('Required configuration table is missing.');
        }
    }

    public function up(): void
    {
        if ($this->verify()) {
            return;
        }

        $id = self::KEY;
        $value = '0';
        $query = $this->db->createQuery()
            ->insert($this->db->quoteName('#__facileforms_config'))
            ->columns($this->db->quoteName(['id', 'value']))
            ->values(':id, :value')
            ->bind(':id', $id, ParameterType::STRING)
            ->bind(':value', $value, ParameterType::STRING);
        $this->db->setQuery($query)->execute();
    }

    public function verify(): bool
    {
        $id = self::KEY;
        $query = $this->db->createQuery()
            ->select('COUNT(*)')
            ->from($this->db->quoteName('#__facileforms_config'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::STRING);

        return (int) $this->db->setQuery($query)->loadResult() === 1;
    }
}
