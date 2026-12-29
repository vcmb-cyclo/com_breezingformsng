<?php

declare(strict_types=1);

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses

/*
 * Runs QuickmodeController::doAjaxSave() for a new form up to the answer, on
 * stand-ins: prints the "published" state the model is asked to create it with.
 * Argument: the comma-separated actions the user is authorised for.
 */

namespace Joomla\CMS\MVC\Controller {
    class BaseController
    {
        // Declared so that #[\Override] in the component code finds a parent method; never called by the tests.
        public function display($cachable = false, $urlparams = [])
        {
            throw new \LogicException(__METHOD__);
        }

        public function execute($task)
        {
            throw new \LogicException(__METHOD__);
        }

        public function __construct(protected object $app)
        {
        }

        public function checkToken(string $method): void
        {
        }
    }
}

namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryServiceInterface
    {
        public function getMVCFactory(): object;
    }
}

namespace Joomla\CMS {
    final class Factory
    {
        public static function getContainer(): object
        {
            return new class {
                public function get(string $name): object
                {
                    return new class implements \Joomla\Database\DatabaseInterface {
                        public function transactionStart(): void
                        {
                        }

                        public function transactionRollback(): void
                        {
                        }

                        public function transactionCommit(): void
                        {
                        }
                    };
                }
            };
        }
    }
}

namespace Joomla\Database {
    interface DatabaseInterface
    {
    }
}

namespace Joomla\Filesystem {
    final class Path
    {
        public static function clean(string $path): string
        {
            return $path;
        }
    }

    final class Folder
    {
        public static function create(string $path): bool
        {
            return mkdir($path, 0700, true);
        }
    }

    final class File
    {
        public static function write(string $file, string $buffer): bool
        {
            return file_put_contents($file, $buffer) !== false;
        }

        public static function delete(string $file): bool
        {
            return unlink($file);
        }
    }
}

namespace Joomla\CMS\Language {
    final class Text
    {
        public static function _(string $key): string
        {
            return $key;
        }
    }
}

namespace Joomla\CMS\Log {
    final class Log
    {
        public const WARNING = 16;

        public static function add(string $message, int $priority = 0, string $category = ''): void
        {
            fwrite(STDERR, $message);
        }
    }
}

namespace Vcmb\Component\BreezingformsNG\Administrator\Model {
    class QuickmodeModel
    {
        public function save(int $form, array $dataObject, int $published = 1, bool $writeThemeFiles = true, string $initialPackage = ''): int
        {
            fwrite(STDOUT, 'published=' . $published . ';package=' . $initialPackage . ';');

            return 42;
        }

        public function getIgnoredCodeColumns(): array
        {
            return [];
        }
    }

    class FormModel
    {
    }

    class FormOptionsModel
    {
        public function getForm(int $id): ?object
        {
            return null;
        }
    }
}

namespace Vcmb\Component\BreezingformsNG\Administrator\Service {
    final class FormVersioning
    {
        public function __construct(object $db, object $model)
        {
        }

        public function record(int $id, string $note = ''): void
        {
            fwrite(STDOUT, 'note=' . $note . ';');
        }
    }

    final class ContentBuilderFormSync
    {
        public function __construct(object $app, object $db)
        {
        }

        public function sync(int $id): void
        {
        }
    }
}

namespace {
    define('_JEXEC', 1);

    $tmp = sys_get_temp_dir() . '/bfng-new-form-' . getmypid();

    $app = new class ($argv[1], $tmp) implements \Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface {
        public function __construct(private string $rights, private string $tmp)
        {
        }

        public function getInput(): object
        {
            return new class {
                public object $post;

                public function __construct()
                {
                    $this->post = $this;
                }

                public function getInt(string $key, int $default = 0): int
                {
                    return $key === 'chunksLength' ? 1 : $default;
                }

                public function getAlnum(string $key, string $default = ''): string
                {
                    return 'test123';
                }

                public function getString(string $key, string $default = ''): string
                {
                    if ($key === 'initialPackage') {
                        return $GLOBALS['argv'][2] ?? '';
                    }

                    return $key === 'versionNote' ? $default : base64_encode('{"properties":{}}');
                }
            };
        }

        public function getIdentity(): object
        {
            return new class (explode(',', $this->rights)) {
                public function __construct(private array $rights)
                {
                }

                public function authorise(string $action, string $asset): bool
                {
                    return in_array($action, $this->rights, true);
                }
            };
        }

        public function bootComponent(string $name): object
        {
            return $this;
        }

        public function getMVCFactory(): object
        {
            return new class {
                public function createModel(string $name): object
                {
                    $class = 'Vcmb\\Component\\BreezingformsNG\\Administrator\\Model\\' . $name . 'Model';

                    return new $class();
                }
            };
        }

        public function get(string $key): string
        {
            return $this->tmp;
        }

        public function setHeader(string $name, string $value, bool $replace = false): void
        {
        }

        public function sendHeaders(): void
        {
        }

        public function close(): void
        {
            array_map('unlink', glob($this->tmp . '/com_breezingformsng-quickmode/*') ?: []);
            @rmdir($this->tmp . '/com_breezingformsng-quickmode');
            @rmdir($this->tmp);
            exit(0);
        }
    };

    require dirname(__DIR__, 3) . '/administrator/components/com_breezingformsng/src/Helper/Cast.php';
    require dirname(__DIR__, 3)
        . '/administrator/components/com_breezingformsng/src/Controller/QuickmodeController.php';

    $controller = new class ($app) extends \Vcmb\Component\BreezingformsNG\Administrator\Controller\QuickmodeController {
        public function getModel(string $name = ''): object
        {
            return new \Vcmb\Component\BreezingformsNG\Administrator\Model\FormOptionsModel();
        }
    };
    ob_start();
    $controller->doAjaxSave();
}
