<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

/** Integration credentials belong to the receiving site, never to a package. */
final class PackageSecrets
{
    private const FORM_CREDENTIALS = [
        'mailchimp_api_key', 'salesforce_token', 'salesforce_username', 'salesforce_password',
        'dropbox_email', 'dropbox_password',
    ];

    /** Credentials of the editor fields, by field type. The reCAPTCHA site key is public and travels. */
    private const FIELD_CREDENTIALS = [
        'Stripe' => ['secretKey', 'publishableKey', 'webhookSecret'],
        'PayPal' => ['business', 'token', 'testBusiness', 'testToken'],
        'ReCaptcha' => ['privkey'],
    ];

    /**
     * Empty stored data means export or a new form: no credentials may travel in either direction.
     * Existing fields are matched by name and payment type, never by position or foreign database id.
     *
     * @param array<string, mixed> $incoming
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    public static function apply(array $incoming, array $stored = []): array
    {
        foreach (self::FORM_CREDENTIALS as $column) {
            // An UPDATE omitting these columns preserves the receiving site's credentials.
            unset($incoming[$column]);
        }

        foreach (['template_code', 'template_areas'] as $column) {
            if (!is_string($incoming[$column] ?? null) || $incoming[$column] === '') {
                continue;
            }
            $encoded = $column === 'template_code';
            $original = $encoded ? base64_decode($incoming[$column], true) : $incoming[$column];
            $tree = $original === false ? null : json_decode($original, true);
            if (!is_array($tree)) {
                // Classic/EasyMode code is not an editor tree; custom code is outside this policy.
                continue;
            }
            $storedText = is_string($stored[$column] ?? null) ? $stored[$column] : '';
            $storedJson = $encoded ? base64_decode($storedText, true) : $storedText;
            $storedTree = $storedJson === false ? null : json_decode($storedJson, true);
            $credentials = [];
            if (is_array($storedTree)) {
                self::collect($storedTree, $credentials);
            }
            $rewritten = self::rewrite($tree, $credentials);
            if ($rewritten !== $tree) {
                $json = json_encode($rewritten, JSON_THROW_ON_ERROR);
                $incoming[$column] = $encoded ? base64_encode($json) : $json;
            }
        }

        return $incoming;
    }

    /**
     * Fields of the stored form that hold credentials and have no field of the same name and type in the
     * incoming form, or whose tree the package replaces with something that is not one: importing replaces
     * the form, so those credentials are lost.
     *
     * @param array<string, mixed> $incoming
     * @param array<string, mixed> $stored
     * @return list<string> Fields as "Type:name".
     */
    public static function lostFields(array $incoming, array $stored): array
    {
        $lost = [];
        foreach (['template_code', 'template_areas'] as $column) {
            // A column the package does not carry stays as it is; one it carries empty or as code replaces the tree.
            if (!array_key_exists($column, $incoming)) {
                continue;
            }
            $storedTree = self::decode($stored[$column] ?? null, $column === 'template_code');
            if ($storedTree === null) {
                continue;
            }
            $incomingTree = self::decode($incoming[$column], $column === 'template_code');
            $kept = [];
            $held = [];
            self::collect($storedTree, $held);
            if ($incomingTree !== null) {
                self::collect($incomingTree, $kept);
            }
            foreach ($held as $key => $values) {
                if (!isset($kept[$key]) && array_filter($values, static fn (string $value): bool => $value !== '') !== []) {
                    $lost[$key] = $key;
                }
            }
        }

        return array_values($lost);
    }

    /** @return array<mixed>|null The editor tree held in a template column, or null when it holds none. */
    private static function decode(mixed $text, bool $encoded): ?array
    {
        if (!is_string($text) || $text === '') {
            return null;
        }
        $json = $encoded ? base64_decode($text, true) : $text;
        $tree = $json === false ? null : json_decode($json, true);

        return is_array($tree) ? $tree : null;
    }

    /**
     * @param array<mixed> $node
     * @return array{string, string}|null
     */
    private static function identity(array $node): ?array
    {
        $type = $node['bfType'] ?? null;
        if (!is_string($type)) {
            return null;
        }
        $type = str_starts_with($type, 'bf') ? substr($type, 2) : $type;
        $name = $node['bfName'] ?? $node['name'] ?? null;

        return isset(self::FIELD_CREDENTIALS[$type])
            ? [$type, is_string($name) && $name !== '' ? $type . ':' . $name : ''] : null;
    }

    /**
     * @param array<mixed> $node
     * @param array<string, array<string, string>> $credentials
     */
    private static function collect(array $node, array &$credentials): void
    {
        $identity = self::identity($node);
        if ($identity !== null && $identity[1] !== '') {
            [$type, $key] = $identity;
            $values = is_array($node['options'] ?? null) ? $node['options'] : $node;
            $found = [];
            foreach (self::FIELD_CREDENTIALS[$type] as $property) {
                $found[$property] = is_string($values[$property] ?? null) ? $values[$property] : '';
            }
            if (isset($credentials[$key]) && $credentials[$key] !== $found) {
                // The message is the field, so that the administrator can find it.
                throw new \UnexpectedValueException($key);
            }
            $credentials[$key] = $found;
        }
        foreach ($node as $child) {
            if (is_array($child)) {
                self::collect($child, $credentials);
            }
        }
    }

    /**
     * @param array<mixed> $node
     * @param array<string, array<string, string>> $credentials
     * @return array<mixed>
     */
    private static function rewrite(array $node, array $credentials): array
    {
        $identity = self::identity($node);
        if ($identity !== null) {
            [$type, $key] = $identity;
            if (is_array($node['options'] ?? null)) {
                foreach (self::FIELD_CREDENTIALS[$type] as $property) {
                    $node['options'][$property] = $credentials[$key][$property] ?? '';
                }
            } else {
                foreach (self::FIELD_CREDENTIALS[$type] as $property) {
                    $node[$property] = $credentials[$key][$property] ?? '';
                }
            }
        }
        foreach ($node as $key => $child) {
            if (is_array($child)) {
                $node[$key] = self::rewrite($child, $credentials);
            }
        }

        return $node;
    }
}
