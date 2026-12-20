<?php

declare(strict_types=1);

// phpcs:disable PSR1.Files.SideEffects, PSR1.Classes.ClassDeclaration.MissingNamespace

namespace Joomla\CMS\Language {
    final class Text
    {
        public static function _(string $key): string
        {
            return $key;
        }
    }
}

namespace {
    define('_JEXEC', 1);

    $formId    = (int) $argv[1];
    $published = 1;
    $debugMode = 0;

    require dirname(__DIR__, 3)
        . '/administrator/components/com_breezingformsng/layouts/quickmode/form_state_actions.php';
}
