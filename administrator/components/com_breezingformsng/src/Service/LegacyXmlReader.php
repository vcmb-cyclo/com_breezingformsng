<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * The one reader of the XML files of BreezingForms and FacileForms: the
 * packages of the standard library and the packages exported by the legacy
 * versions both go through it.
 */
final class LegacyXmlReader
{
    /**
     * Parses an XML document. No network access, and no entity expansion:
     * LIBXML_NOENT is not given.
     *
     * @throws \UnexpectedValueException when the contents are not well-formed XML; the message gives the first error and its line.
     */
    public static function parse(string $contents): \SimpleXMLElement
    {
        $useInternalErrors = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($contents, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($useInternalErrors);

        if ($xml === false) {
            throw new \UnexpectedValueException(
                $errors !== [] ? trim($errors[0]->message) . ' (line ' . $errors[0]->line . ')' : ''
            );
        }

        return $xml;
    }

    /**
     * The text of a node. The legacy exporter stores the values with C-style
     * escapes (\x2C, \n...); a NUL byte, which no value holds, is dropped.
     */
    public static function text(?\SimpleXMLElement $node, string $default = ''): string
    {
        if ($node === null || !isset($node[0])) {
            return $default;
        }

        return str_replace("\0", '', stripcslashes(trim((string) $node)));
    }
}
