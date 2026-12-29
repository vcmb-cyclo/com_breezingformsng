<?php

declare(strict_types=1);

// Isolated transport and runtime doubles; the notification engine itself is real.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses, Squiz.Classes.ValidClassName.NotPascalCase

namespace Joomla\CMS\Language {
    final class Text
    {
        public static function _(string $key): string
        {
            return $key;
        }
    }
    final class LanguageHelper
    {
        public static function getLanguages(): array
        {
            return ['en-GB'];
        }
    }
}

namespace Joomla\CMS\Date {
    final class Date extends \DateTime
    {
        public function format(string $format, bool $local = false): string
        {
            return parent::format($format);
        }

        public function getOffsetFromGMT(): int
        {
            return $this->getOffset();
        }
    }
}

namespace Joomla\CMS\Log {
    final class Log
    {
        public const WARNING = 4;
        public static function add(string $message, int $priority, string $category): void
        {
            $GLOBALS['logs'][] = $message;
        }
    }
}

namespace Vcmb\Component\BreezingformsNG\Site\Service\Export {
    final class ExportEngine
    {
        public array $mails = [];
        public function sendMail(mixed ...$arguments): void
        {
            $this->mails[] = $arguments;
        }
    }
}

namespace {
    // The engine's constructor requires the historical global processor class.
    // phpcs:disable PSR1.Classes.ClassDeclaration.MissingNamespace
    #[\AllowDynamicProperties]
    final class HTML_facileFormsProcessor
    {
    }
    // phpcs:enable PSR1.Classes.ClassDeclaration.MissingNamespace

    function bf_startsWith(string $value, string $prefix): bool
    {
        return str_starts_with($value, $prefix);
    }

    function bf_endsWith(string $value, string $suffix): bool
    {
        return str_ends_with($value, $suffix);
    }

    function bf_is_email(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    define('_JEXEC', 1);
    define('JPATH_SITE', dirname(__DIR__, 5));
    define('_FF_STATUS_OK', 0);
    foreach (['ID', 'NAME', 'TITLE', 'TYPE', 'VALUE', 'FILE_SERVERPATH'] as $index => $name) {
        define('_FF_DATA_' . $name, $index);
    }
    require dirname(__DIR__, 5) . '/vendor/autoload.php';

    $scenario = $argv[1];
    $adminHtml = $argv[2] === '1';
    $visitorHtml = $argv[3] === '1';
    $GLOBALS['logs'] = [];
    $ff_config = (object) ['emailadr' => 'default@example.org'];
    $processor = new HTML_facileFormsProcessor();
    $processor->dying = $scenario === 'dying';
    $processor->form = 7;
    $processor->form_id = 7;
    $processor->record_id = 42;
    $processor->status = _FF_STATUS_OK;
    $processor->submitted = '2026-12-28 12:00:00';
    $processor->ip = '192.0.2.1';
    $processor->provider = 'provider';
    $processor->browser = '<b>visitor-browser</b>';
    $processor->opsys = 'OS';
    $processor->sendNotificationAfterPayment = false;
    $processor->mailbackRecipients = [];
    $processor->formrow = (object) [
        'name' => 'contact', 'title' => 'Contact', 'template_code_processed' => '', 'template_areas' => '[]',
        'alt_mailfrom' => '', 'alt_fromname' => '', 'mb_alt_mailfrom' => '', 'mb_alt_fromname' => '',
        'emailntf' => 2, 'emailadr' => $scenario === 'no-admin-recipient' ? '' : 'admin@example.org',
        'email_type' => 1, 'mb_email_type' => 1, 'emailxml' => 0, 'mb_emailxml' => 0,
        'custom_mail_subject' => 'Admin {message:value}', 'mb_custom_mail_subject' => 'Visitor {message:value}',
        'email_custom_template' => '<p>{message:value}</p>|{BF_BROWSER:value}',
        'mb_email_custom_template' => '<p>{message:value}</p>|{BF_BROWSER:value}',
        'email_custom_html' => $adminHtml, 'mb_email_custom_html' => $visitorHtml,
    ];
    $processor->maildata = [[1, 'message', 'Message', 'Text', '<b>visitor</b>']];
    $processor->savedata = $processor->maildata;
    $processor->rows = [(object) ['name' => 'email', 'mailback' => 1, 'mailbackfile' => '']];
    $processor->rowcount = 1;
    $processor->app = new class ($scenario) {
        public function __construct(private string $scenario)
        {
        }

        public function get(string $key): string
        {
            return ['mailfrom' => 'site@example.org', 'fromname' => 'Site', 'offset' => 'UTC'][$key];
        }
        public function getIdentity(): object
        {
            return new class {
                public int $id = 0;
                public ?string $username = null;
                public ?string $name = null;

                public function get(string $key, mixed $default = null): mixed
                {
                    return $default;
                }
            };
        }
        public function getInput(): object
        {
            return new class ($this->scenario) {
                public function __construct(private string $scenario)
                {
                }

                public function get(string $key, mixed $default = null, string $filter = ''): mixed
                {
                    return $key === 'ff_nm_email'
                        ? [$this->scenario === 'invalid-visitor' ? 'not-an-address' : 'visitor@example.org']
                        : $default;
                }
            };
        }
    };
    $export = new \Vcmb\Component\BreezingformsNG\Site\Service\Export\ExportEngine();
    $engine = new \Vcmb\Component\BreezingformsNG\Site\Service\Notification\NotificationEngine($processor, $export);
    $engine->sendEmailNotification();
    $engine->sendMailbackNotification();
    echo json_encode(['mails' => $export->mails, 'logs' => $GLOBALS['logs']], JSON_THROW_ON_ERROR);
}
