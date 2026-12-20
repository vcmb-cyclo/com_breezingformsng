<?php

declare(strict_types=1);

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
    function nl(): string
    {
        return "\n";
    }

    // The engine requires this legacy class name; both doubles belong to this isolated fixture.
    // phpcs:ignore PSR1.Classes.ClassDeclaration.MultipleClasses, Squiz.Classes.ValidClassName.NotPascalCase
    class HTML_facileFormsProcessor extends \stdClass
    {
    }
    require __DIR__ . '/../../../components/com_breezingformsng/src/Service/Scripting/ScriptingEngine.php';

    $processor = new HTML_facileFormsProcessor();
    $processor->dying = false;
    $processor->findtags = [];
    $processor->replacetags = [];
    $ff_config = (object) ['compress' => false];
    $engine = new \Vcmb\Component\BreezingformsNG\Site\Service\Scripting\ScriptingEngine($processor);
    $xml = simplexml_load_file(
        __DIR__ . '/../../../administrator/components/com_breezingformsng/packages/stdlib.english.xml'
    );
    $script = $xml->xpath('//script[name="ff_getfocus"]')[0];
    $code = preg_replace_callback(
        '/\\\\x([0-9A-Fa-f]{2})/',
        static fn ($match) => chr(hexdec($match[1])),
        (string) $script->code
    );
    $code = str_replace(['\\r', '\\n'], ["\r", "\n"], $code);
    $library = $linked = [];
    $engine->linkcode('ff_getfocus', $library, $linked, $code);
}
