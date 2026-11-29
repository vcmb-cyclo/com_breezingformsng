<?php

/** @package BreezingFormsNG */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service\Migration;

/** @psalm-suppress ParadoxicalCondition The installer bootstrap already checks this runtime access guard. */
\defined('_JEXEC') or die;

/** SemVer ordering; build metadata never affects precedence. */
final class SemanticVersion
{
    /** Translate historic RC7 and RC07 manifest notation at the package boundary. */
    public static function packageVersion(string $version): string
    {
        return (string) preg_replace_callback(
            '/-RC([0-9]+)(?=\+|$)/',
            static fn (array $matches): string => '-rc.' . (ltrim($matches[1], '0') ?: '0'),
            $version
        );
    }

    /**
     * The version of the installation being replaced. Older products did not always number
     * their releases this way: an unreadable one counts as the oldest, so that every
     * migration is considered instead of the installation being refused.
     */
    public static function installedVersion(string $version): string
    {
        $candidate = self::packageVersion($version);

        try {
            self::parse($candidate);
        } catch (\InvalidArgumentException) {
            return '0.0.0';
        }

        return $candidate;
    }

    /** @return array{string, string, string, list<string>} */
    private static function parse(string $version): array
    {
        $pattern = '/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)'
            . '(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?'
            . '(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/D';

        if (preg_match($pattern, $version, $parts) !== 1) {
            throw new \InvalidArgumentException('Invalid semantic version: ' . $version);
        }

        $pre = isset($parts[4]) ? explode('.', $parts[4]) : [];

        foreach ($pre as $identifier) {
            if (ctype_digit($identifier) && strlen($identifier) > 1 && $identifier[0] === '0') {
                throw new \InvalidArgumentException('Invalid semantic version: ' . $version);
            }
        }

        return [$parts[1], $parts[2], $parts[3], $pre];
    }

    public static function compare(string $left, string $right): int
    {
        [$lMajor, $lMinor, $lPatch, $lPre] = self::parse($left);
        [$rMajor, $rMinor, $rPatch, $rPre] = self::parse($right);
        $result = 0;

        foreach ([[$lMajor, $rMajor], [$lMinor, $rMinor], [$lPatch, $rPatch]] as [$leftPart, $rightPart]) {
            $result = (strlen($leftPart) <=> strlen($rightPart)) ?: strcmp($leftPart, $rightPart);

            if ($result !== 0) {
                break;
            }
        }

        if ($result !== 0 || ($lPre === [] && $rPre === [])) {
            return $result;
        }

        if ($lPre === [] || $rPre === []) {
            return $lPre === [] ? 1 : -1;
        }

        for ($i = 0; $i < max(count($lPre), count($rPre)); $i++) {
            if (!isset($lPre[$i]) || !isset($rPre[$i])) {
                return isset($lPre[$i]) ? 1 : -1;
            }

            if ($lPre[$i] === $rPre[$i]) {
                continue;
            }

            $lNumeric = ctype_digit($lPre[$i]);
            $rNumeric = ctype_digit($rPre[$i]);

            if ($lNumeric && $rNumeric) {
                return (strlen($lPre[$i]) <=> strlen($rPre[$i])) ?: strcmp($lPre[$i], $rPre[$i]);
            }

            return $lNumeric !== $rNumeric ? ($lNumeric ? -1 : 1) : strcmp($lPre[$i], $rPre[$i]);
        }

        return 0;
    }
}
