<?php

declare(strict_types=1);

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses

namespace Joomla\Database {
    interface DatabaseInterface
    {
    }
    final class ParameterType
    {
        public const INTEGER = 1;
        public const STRING = 2;
    }
}

namespace Joomla\CMS\MVC\Model {
    class BaseDatabaseModel
    {
        public function getCurrentUser(): object
        {
            return (object) ['username' => 'test'];
        }
    }
}

namespace Joomla\CMS\Date {
    final class Date
    {
        public function toSql(): string
        {
            return '2026-01-01 00:00:00';
        }
    }
}

namespace {
    define('_JEXEC', 1);

    final class TestQuery
    {
        /** @var array<string, mixed> */
        public array $bindings = [];
        public string $operation = '';

        public function bind(string $name, mixed &$value, mixed $type = null): self
        {
            $this->bindings[$name] = &$value;

            return $this;
        }

        public function __call(string $name, array $arguments): self
        {
            if (in_array($name, ['insert', 'update'], true)) {
                $this->operation = $name;
            }

            return $this;
        }
    }

    final class TestDatabase implements \Joomla\Database\DatabaseInterface
    {
        private TestQuery $query;

        public function createQuery(): TestQuery
        {
            return new TestQuery();
        }

        public function quoteName(string|array $name): string|array
        {
            return $name;
        }

        public function setQuery(TestQuery $query): self
        {
            $this->query = $query;

            return $this;
        }

        public function execute(): void
        {
            throw new \RuntimeException(json_encode([$this->query->operation, $this->query->bindings], JSON_THROW_ON_ERROR));
        }

        public function loadResult(): string
        {
            return '';
        }

        /** No category on this fake site. */
        public function loadColumn(): array
        {
            return [];
        }

        public function loadObjectList(): array
        {
            return (int) $GLOBALS['argv'][1] > 0 ? [(object) ['id' => 7]] : [];
        }
    }

    require dirname(__DIR__, 3) . '/administrator/components/com_breezingformsng/src/Helper/Cast.php';
    require dirname(__DIR__, 3) . '/components/com_breezingformsng/src/Service/Submission/SofortOnlyFormDetector.php';
    require dirname(__DIR__, 3) . '/administrator/components/com_breezingformsng/src/Service/Categories/FormCategory.php';
    require dirname(__DIR__, 3) . '/administrator/components/com_breezingformsng/src/Model/QuickmodeModel.php';
    $class = new \ReflectionClass(\Vcmb\Component\BreezingformsNG\Administrator\Model\QuickmodeModel::class);
    $model = $class->newInstanceWithoutConstructor();
    $class->getProperty('db')->setValue($model, new TestDatabase());
    $method = $class->getMethod('save2');
    try {
        $method->invoke($model, (int) $argv[1], '', '', '', base64_encode('{"properties":{}}'), [], 1, 1, $argv[2] ?? '');
        throw new \LogicException('Expected to capture the first form write.');
    } catch (\RuntimeException $e) {
        echo $e->getMessage();
    }
}
