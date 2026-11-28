<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

/**
 * Makes the submissions of a form with a record limit wait for each other, from the check of the
 * free places to the stored record: a submission refused for lack of a place has then uploaded no
 * file and run no piece. A named lock of the database server, released when the object goes away
 * and, should the request stop, when its connection closes.
 */
final class ValidityLock
{
    private bool $held = true;

    private function __construct(private readonly DatabaseInterface $database, private readonly string $name)
    {
    }

    /**
     * @param int $timeout Seconds to wait for the submission being processed
     *
     * @return self|null Null when another submission still holds the form
     */
    public static function acquire(DatabaseInterface $database, int $formId, int $timeout = 30): ?self
    {
        // One server can host several sites: the prefix tells their forms apart. 64 characters at most.
        $name = 'bfng:' . substr(hash('sha256', (string) $database->getPrefix()), 0, 16) . ':' . $formId;
        $query = $database->createQuery()
            ->select('GET_LOCK(' . $database->quote($name) . ', ' . $timeout . ')');

        return (int) $database->setQuery($query)->loadResult() === 1 ? new self($database, $name) : null;
    }

    public function release(): void
    {
        if (!$this->held) {
            return;
        }

        $this->held = false;
        $query = $this->database->createQuery()
            ->select('RELEASE_LOCK(' . $this->database->quote($this->name) . ')');
        $this->database->setQuery($query)->loadResult();
    }

    public function __destruct()
    {
        $this->release();
    }
}
