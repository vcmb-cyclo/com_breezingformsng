<?php

declare(strict_types=1);

namespace Joomla\CMS\Application;

if (!class_exists(FakeDispatcher::class, false)) {
    final class FakeDispatcher
    {
        public function dispatch(string $eventName, object $event): object
        {
            return $event;
        }
    }
}
