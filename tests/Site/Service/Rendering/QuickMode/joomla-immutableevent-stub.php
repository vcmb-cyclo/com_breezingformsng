<?php

declare(strict_types=1);

namespace Joomla\CMS\Event;

if (!class_exists(AbstractImmutableEvent::class, false)) {
    class AbstractImmutableEvent
    {
        /** @param array<string, mixed> $arguments */
        public function __construct(
            private readonly string $name,
            private readonly array $arguments = []
        ) {
        }

        public function getArgument(string $name, mixed $default = null): mixed
        {
            return $this->arguments[$name] ?? $default;
        }
    }
}
