<?php

/**
 * @package   BreezingFormsNG
 * @author    Markus Bopp
 * @link      http://breezings.vcmb.fr
 * @copyright Copyright (C) 2008-2020 Markus Bopp
 * @copyright Copyright (C) 2024-2026 XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\Filesystem\File;
use Joomla\Filesystem\Exception\FilesystemException;
use Joomla\CMS\Factory;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Filesystem\Folder;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Table\Menu;
use Vcmb\Component\BreezingformsNG\Administrator\Service\LibraryImportSummary;
use Vcmb\Component\BreezingformsNG\Administrator\Service\InstallSummary;
use Vcmb\Component\BreezingformsNG\Administrator\Service\LegacyUploadFolderCleanup;
use Vcmb\Component\BreezingformsNG\Administrator\Service\UploadFolderReprotection;
use Joomla\CMS\Uri\Uri;

Log::addLogger(
    [
        'text_file' => 'breezingforms_install.log',
        'text_entry_format' => '{DATETIME}\t{PRIORITY}\t{MESSAGE}',
        'text_file_path'     => JPATH_ADMINISTRATOR . '/logs'
    ],
    Log::ALL,
    ['com_breezingformsng.install']
);


// Logs de démarrage
Log::add('[OK] BreezingformsNG installation/update started.', Log::INFO, 'com_breezingformsng.install');
Log::add('PHP Version: ' . PHP_VERSION . '.', Log::INFO, 'com_breezingformsng.install');
Log::add('Joomla Version : ' . JVERSION . '.', Log::INFO, 'com_breezingformsng.install');
Log::add('User Agent: ' . (is_string($_SERVER['HTTP_USER_AGENT'] ?? null) ? $_SERVER['HTTP_USER_AGENT'] : 'CLI') . '.', Log::INFO, 'com_breezingformsng.install');

class com_breezingformsngInstallerScript implements InstallerScriptInterface
{
    private const TARGET_COMPONENT = 'com_breezingformsng';
    private const MINIMUM_PHP = '8.4';
    private const MINIMUM_JOOMLA = '6.0';
    // SHA-256 of every shipped version of the generic PDF templates that
    // media/breezingforms/pdftpl no longer uses, line endings normalised to
    // LF and trailing whitespace removed. Both footers always had the same
    // content.
    private const STOCK_GENERIC_PDF_FOOTERS = [
        '5428c72dac8015058c5a745f9044afb4294c6acb2e0d8e17ab21e399e98de82a',
        '62427a65323562fa77a23ed0de268736886bc7d3f47f14a366190799787192f0',
        '9ee06e901666534231c5c9e5dafca18fa311a1bb67b51ebeb4d6b0cec77e2505',
        'ad53e551963ddcaf8eef6dc5cfdd22dcdfa0bfbf931a16767caf379222c7d238',
        'c42aac9997ce93b8472df2ad7a2029c751dfb904a63d0a00d417caa465905e9d',
        'fa11de00d14e58218ad5c904cb248f3d459462d031a774ce101e671a5630a0fa',
    ];
    private const STOCK_GENERIC_PDF_TEMPLATES = [
        'export_header_pdf.php' => [
            '67771e09be2d09e625db4f11d0d6d6ce90e15d2fbc52635c41ad220d3532c990',
            'a28df7b87a9bfd7dc80e839ea29bf5619927c6f6386bc2f4a22b26db5e3fdbe7',
            'be8e0dedbed4fec232fc77fdc2199c58c8efdc247668ab312168c60b081286ed',
            'ee1c9a42d6805274fed6ddbb07f108eb2f9ea389048c0f4e04ff5d2eab5a8d45',
        ],
        'export_footer_pdf.php' => self::STOCK_GENERIC_PDF_FOOTERS,
        'pdf_attachment_header.php' => [
            '15cc955a0e89adc30bde85dbb96cfac49ff9db275907997c6956e66cb34fe3a4',
            '5b8ec60953da69a17c2c61d27f67113b6e6649b8599529c65f62f93c31fcdd4a',
            '5e64d445a8e3d3a67d7b301e71f59e0239e26b1bc6cf2daeb73b20ba9ee33b1f',
            '8ef950acb2bf26760d3c62836cee24c029d1e73852c39833a8ebfd9f1575f2bb',
        ],
        'pdf_attachment_footer.php' => self::STOCK_GENERIC_PDF_FOOTERS,
    ];
    private const LEGACY_COMPONENT_ALIASES = [
        'breezingforms',
        'com_breezingforms',
        'com_breezingformsng',
    ];

    /** @var float */
    private $installStartedAt = 0.0;
    /** @var string */
    private $incomingPackageVersion = '';
    /** @var string */
    private $currentInstalledVersion = '0.0.0';

    /** Schema version of the installed component, read before the SQL updates run. */
    private string $schemaVersionBeforeUpdate = '';
    /** @var bool */
    private $utf8mb4SupportChecked = false;
    /** @var bool */
    private $utf8mb4Supported = false;
    /** @var string */
    private $utf8mb4Collation = 'utf8mb4_general_ci';

    /** Collation used by the database audit for newly created text columns. */
    private string $auditTextCollation = 'utf8mb4_unicode_ci';
    /** @var bool */
    private $utf8mb4CheckPerformed = false;
    /** @var bool */
    private $utf8mb4CapabilityAnnounced = false;
    /** @var bool */
    private $criticalFailureDetected = false;
    /** @var list<string> */
    private $criticalFailureMessages = [];
    /** @var bool */
    private $logRotationChecked = false;

    public function __construct()
    {
        $this->installStartedAt = microtime(true);
        $this->applyJoomlaTimezoneForLogging();
        $this->currentInstalledVersion = $this->getCurrentInstalledVersion();
    }

    /**
     * Sets PHP's default timezone to the site's configured one, once, so
     * that Joomla's own Log::add() calls (including the bootstrap ones at
     * the top of this file, executed before this class even exists) and
     * any other date()-based code in this request use the correct offset,
     * not just this script's own custom log line.
     */
    private function applyJoomlaTimezoneForLogging(): void
    {
        try {
            $offset = (string) Factory::getApplication()->get('offset', 'UTC');
            new \DateTimeZone($offset !== '' ? $offset : 'UTC');
            date_default_timezone_set($offset !== '' ? $offset : 'UTC');
        } catch (\Throwable) {
            // Leave PHP's default timezone untouched if it can't be resolved.
        }
    }

    private static function getDatabase(): DatabaseInterface
    {
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        if (!$database instanceof DatabaseInterface) {
            throw new \UnexpectedValueException('The Joomla database service is unavailable.');
        }

        return $database;
    }

    /**
     * Translated installer message with an untranslated-fallback sprintf,
     * matching this project's rule of routing user-facing strings through
     * translation keys even in the installer script.
     *
     * @param string|int|float ...$args
     */
    private function installerText(string $key, string $fallback, ...$args): string
    {
        try {
            $translated = $args === [] ? Text::_($key) : Text::sprintf($key, ...$args);
        } catch (\Throwable) {
            $translated = $key;
        }

        return $translated === $key ? sprintf($fallback, ...$args) : $translated;
    }

    private function checkRequirements(): bool
    {
        if (!version_compare(PHP_VERSION, self::MINIMUM_PHP, '>=')) {
            $this->log(
                $this->installerText(
                    'COM_BREEZINGFORMSNG_INSTALLER_ERROR_PHP_REQUIRES',
                    'PHP %s is too old. Requires PHP %s or later.',
                    PHP_VERSION,
                    self::MINIMUM_PHP
                ),
                Log::ERROR
            );

            return false;
        }

        if (defined('JVERSION') && !version_compare(JVERSION, self::MINIMUM_JOOMLA, '>=')) {
            $this->log(
                $this->installerText(
                    'COM_BREEZINGFORMSNG_INSTALLER_ERROR_JOOMLA_REQUIRES',
                    'Joomla %s is too old. Requires Joomla %s or later.',
                    JVERSION,
                    self::MINIMUM_JOOMLA
                ),
                Log::ERROR
            );

            return false;
        }

        return true;
    }

    private function checkInstalledFilePermissionsBeforeCopy(): bool
    {
        $paths = $this->getInstalledWritableCheckPaths();
        $blocked = [];

        foreach ($paths as $path) {
            if (!file_exists($path)) {
                continue;
            }

            $blocked = array_merge($blocked, $this->collectNonWritablePaths($path, 25 - count($blocked)));

            if (count($blocked) >= 25) {
                break;
            }
        }

        if ($blocked === []) {
            $this->log('Existing BreezingForms NG files are writable for this update.');

            return true;
        }

        $sample = array_slice($blocked, 0, 10);
        $lines = array_map(
            static fn(string $path): string => '<li><code>'
                . htmlspecialchars($path, ENT_QUOTES, 'UTF-8')
                . '</code></li>',
            $sample
        );
        $remaining = max(0, count($blocked) - count($sample));

        if ($remaining > 0) {
            $lines[] = '<li>... +' . $remaining . ' more</li>';
        }

        $this->log(
            'BreezingForms NG update cannot copy files because some installed files or directories'
            . ' are not writable by Joomla.'
            . '<br>Fix ownership/permissions before reinstalling.'
            . '<br>Examples of blocked paths:<ul>' . implode('', $lines) . '</ul>',
            Log::ERROR
        );

        return false;
    }

    /**
     * @return list<string>
     */
    private function getInstalledWritableCheckPaths(): array
    {
        return [
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng',
            JPATH_ROOT . '/components/com_breezingformsng',
            JPATH_ROOT . '/media/com_breezingformsng',
        ];
    }

    /**
     * @return list<string>
     */
    private function collectNonWritablePaths(string $path, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        if (!is_writable($path)) {
            return [$path];
        }

        if (!is_dir($path)) {
            return [];
        }

        $blocked = [];

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item) {
                $itemPath = $item instanceof \SplFileInfo ? $item->getPathname() : '';

                if ($itemPath !== '' && !is_writable($itemPath)) {
                    $blocked[] = $itemPath;

                    if (count($blocked) >= $limit) {
                        break;
                    }
                }
            }
        } catch (\Throwable) {
            if (!is_readable($path)) {
                $blocked[] = $path;
            }
        }

        return $blocked;
    }

    private function detectUtf8mb4Support(): void
    {
        if ($this->utf8mb4SupportChecked) {
            return;
        }

        $db = self::getDatabase();

        try {
            $db->setQuery("SHOW CHARACTER SET LIKE 'utf8mb4'");
            $charset = $db->loadAssoc();
            $this->utf8mb4Supported = is_array($charset) && !empty($charset);

            if ($this->utf8mb4Supported) {
                $db->setQuery("SHOW COLLATION WHERE Charset = 'utf8mb4'");
                $collations = (array) $db->loadAssocList();
                $available = [];

                foreach ($collations as $collation) {
                    if (!empty($collation['Collation'])) {
                        $available[] = (string) $collation['Collation'];
                    }
                }

                foreach (['utf8mb4_unicode_ci', 'utf8mb4_general_ci'] as $preferredCollation) {
                    if (in_array($preferredCollation, $available, true)) {
                        $this->utf8mb4Collation = $preferredCollation;
                        break;
                    }
                }

                if (!in_array($this->utf8mb4Collation, $available, true) && !empty($available)) {
                    $this->utf8mb4Collation = $available[0];
                }

                foreach (['utf8mb4_0900_ai_ci', 'utf8mb4_unicode_520_ci', 'utf8mb4_unicode_ci'] as $candidate) {
                    if (in_array($candidate, $available, true)) {
                        $this->auditTextCollation = $candidate;
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->utf8mb4Supported = false;
            $this->log('Unable to detect utf8mb4 support on this database server: ' . $e->getMessage(), Log::WARNING);
        }

        $this->utf8mb4SupportChecked = true;
    }

    private function announceUtf8mb4Capability(): void
    {
        if ($this->utf8mb4CapabilityAnnounced) {
            return;
        }

        $this->detectUtf8mb4Support();

        if ($this->utf8mb4Supported) {
            $message = 'utf8mb4 support detected on the database server.'
                . ' BreezingForms tables will be checked and converted when needed.';
            $this->log($message . ' Target collation: ' . $this->utf8mb4Collation . '.');
        } else {
            $message = 'utf8mb4 is not available on the database server.'
                . ' BreezingForms cannot auto-convert its text columns to utf8mb4 on this installation.';
            $this->announce($message, 'warning', Log::WARNING);
        }

        $this->utf8mb4CapabilityAnnounced = true;
    }

    /**
     * @return list<string>
     */
    private function getBreezingFormsTables(DatabaseInterface $db): array
    {
        $prefix = $db->getPrefix();
        $tables = [];

        foreach ($db->getTableList() as $tableName) {
            if (strpos($tableName, $prefix . 'facileforms_') === 0) {
                $tables[] = $tableName;
            }
        }

        sort($tables);

        return $tables;
    }

    /**
     * @param list<string> $tables
     * @return array<string, list<string>>
     */
    private function getUtf8mb4NonCompliantTables(DatabaseInterface $db, array $tables): array
    {
        if (empty($tables)) {
            return [];
        }

        $quotedTables = array_map([$db, 'quote'], $tables);

        $tableQuery = $db->createQuery()
            ->select([
                $db->quoteName('TABLE_NAME'),
                $db->quoteName('TABLE_COLLATION'),
            ])
            ->from($db->quoteName('information_schema.TABLES'))
            ->where($db->quoteName('TABLE_SCHEMA') . ' = DATABASE()')
            ->where($db->quoteName('TABLE_NAME') . ' IN (' . implode(',', $quotedTables) . ')');

        $db->setQuery($tableQuery);
        $tableRows = (array) $db->loadAssocList();

        $columnQuery = $db->createQuery()
            ->select([
                $db->quoteName('TABLE_NAME'),
                $db->quoteName('COLUMN_NAME'),
                $db->quoteName('CHARACTER_SET_NAME'),
                $db->quoteName('COLLATION_NAME'),
            ])
            ->from($db->quoteName('information_schema.COLUMNS'))
            ->where($db->quoteName('TABLE_SCHEMA') . ' = DATABASE()')
            ->where($db->quoteName('TABLE_NAME') . ' IN (' . implode(',', $quotedTables) . ')')
            ->where($db->quoteName('CHARACTER_SET_NAME') . ' IS NOT NULL');

        $db->setQuery($columnQuery);
        $columnRows = (array) $db->loadAssocList();

        $issues = [];

        foreach ($tableRows as $row) {
            $tableName = (string) ($row['TABLE_NAME'] ?? '');
            $tableCollation = (string) ($row['TABLE_COLLATION'] ?? '');

            if ($tableName !== '' && strpos($tableCollation, 'utf8mb4_') !== 0) {
                $issues[$tableName][] = 'table collation=' . ($tableCollation !== '' ? $tableCollation : 'none');
            }
        }

        foreach ($columnRows as $row) {
            $tableName = (string) ($row['TABLE_NAME'] ?? '');
            $columnName = (string) ($row['COLUMN_NAME'] ?? '');
            $charset = (string) ($row['CHARACTER_SET_NAME'] ?? '');
            $collation = (string) ($row['COLLATION_NAME'] ?? '');

            if ($tableName === '' || $columnName === '') {
                continue;
            }

            if ($charset !== 'utf8mb4' || strpos($collation, 'utf8mb4_') !== 0) {
                $issues[$tableName][] = $columnName
                    . '=' . ($charset !== '' ? $charset : 'none')
                    . '/' . ($collation !== '' ? $collation : 'none');
            }
        }

        return $issues;
    }

    /**
     * Legacy BreezingForms installs can still carry MyISAM tables (1000-byte
     * key limit) or InnoDB tables using the old Antelope row format
     * (767-byte limit). A blind CONVERT TO CHARACTER SET utf8mb4 then fails
     * on any single-column index over a varchar(255) column, since utf8mb4
     * needs up to 4 bytes/char (255 * 4 = 1020 bytes). Move the table to
     * InnoDB/DYNAMIC first, then shrink oversized index prefixes to 191
     * characters (191 * 4 = 764 bytes), which fits under every limit above.
     */
    private function prepareTableForUtf8mb4Conversion(DatabaseInterface $db, string $tableName): void
    {
        $db->setQuery(
            $db->createQuery()
                ->select([$db->quoteName('ENGINE'), $db->quoteName('ROW_FORMAT')])
                ->from($db->quoteName('information_schema.TABLES'))
                ->where($db->quoteName('TABLE_SCHEMA') . ' = DATABASE()')
                ->where($db->quoteName('TABLE_NAME') . ' = ' . $db->quote($tableName))
        );
        $tableInfo = (array) $db->loadAssoc();
        $engine = strtoupper((string) ($tableInfo['ENGINE'] ?? ''));
        $rowFormat = strtoupper((string) ($tableInfo['ROW_FORMAT'] ?? ''));

        if ($engine !== 'INNODB' || !in_array($rowFormat, ['DYNAMIC', 'COMPRESSED'], true)) {
            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName($tableName) . ' ENGINE=InnoDB, ROW_FORMAT=DYNAMIC'
            )->execute();
            $this->log('Moved table ' . $tableName . ' to ENGINE=InnoDB ROW_FORMAT=DYNAMIC before utf8mb4 conversion.');
        }

        $this->shrinkOversizedIndexes($db, $tableName);
    }

    private function shrinkOversizedIndexes(DatabaseInterface $db, string $tableName): void
    {
        $db->setQuery(
            $db->createQuery()
                ->select([
                    $db->quoteName('s.INDEX_NAME'),
                    $db->quoteName('s.SEQ_IN_INDEX'),
                    $db->quoteName('s.COLUMN_NAME'),
                    $db->quoteName('s.NON_UNIQUE'),
                    $db->quoteName('s.SUB_PART'),
                    $db->quoteName('c.CHARACTER_MAXIMUM_LENGTH'),
                ])
                ->from($db->quoteName('information_schema.STATISTICS', 's'))
                ->join(
                    'INNER',
                    $db->quoteName('information_schema.COLUMNS', 'c') .
                    ' ON ' . $db->quoteName('c.TABLE_SCHEMA') . ' = ' . $db->quoteName('s.TABLE_SCHEMA') .
                    ' AND ' . $db->quoteName('c.TABLE_NAME') . ' = ' . $db->quoteName('s.TABLE_NAME') .
                    ' AND ' . $db->quoteName('c.COLUMN_NAME') . ' = ' . $db->quoteName('s.COLUMN_NAME')
                )
                ->where($db->quoteName('s.TABLE_SCHEMA') . ' = DATABASE()')
                ->where($db->quoteName('s.TABLE_NAME') . ' = ' . $db->quote($tableName))
                ->where($db->quoteName('s.INDEX_NAME') . ' != ' . $db->quote('PRIMARY'))
                ->where($db->quoteName('s.INDEX_TYPE') . ' != ' . $db->quote('FULLTEXT'))
                ->order([$db->quoteName('s.INDEX_NAME'), $db->quoteName('s.SEQ_IN_INDEX')])
        );

        $rows = (array) $db->loadAssocList();
        $indexes = [];

        foreach ($rows as $row) {
            $indexName = (string) ($row['INDEX_NAME'] ?? '');
            $columnName = (string) ($row['COLUMN_NAME'] ?? '');

            if ($indexName === '' || $columnName === '') {
                continue;
            }

            $indexes[$indexName]['unique'] = ((int) ($row['NON_UNIQUE'] ?? 1)) === 0;
            $indexes[$indexName]['columns'][] = [
                'name' => $columnName,
                'subPart' => $row['SUB_PART'] !== null ? (int) $row['SUB_PART'] : null,
                'maxLength' => $row['CHARACTER_MAXIMUM_LENGTH'] !== null
                    ? (int) $row['CHARACTER_MAXIMUM_LENGTH']
                    : null,
            ];
        }

        foreach ($indexes as $indexName => $index) {
            $needsShrinking = false;
            $columnDefinitions = [];

            foreach ($index['columns'] as $column) {
                if ($column['subPart'] === null && $column['maxLength'] !== null && $column['maxLength'] > 191) {
                    $needsShrinking = true;
                    $columnDefinitions[] = $db->quoteName($column['name']) . '(191)';
                } elseif ($column['subPart'] !== null) {
                    $columnDefinitions[] = $db->quoteName($column['name']) . '(' . $column['subPart'] . ')';
                } else {
                    $columnDefinitions[] = $db->quoteName($column['name']);
                }
            }

            if (!$needsShrinking) {
                continue;
            }

            $keyword = $index['unique'] ? 'UNIQUE KEY' : 'KEY';

            // A single multi-clause ALTER TABLE (rather than a separate DROP
            // INDEX followed by its own ADD KEY) is one DDL operation: if the
            // ADD half fails (e.g. a future UNIQUE KEY whose 191-char prefix
            // collides between existing rows), the whole statement is
            // rejected and the index is never dropped in the first place.
            $db->setQuery(
                'ALTER TABLE ' . $db->quoteName($tableName)
                . ' DROP INDEX ' . $db->quoteName($indexName)
                . ', ADD ' . $keyword . ' ' . $db->quoteName($indexName)
                . ' (' . implode(',', $columnDefinitions) . ')'
            )->execute();

            $this->log(
                'Shrunk index ' . $indexName . ' on ' . $tableName .
                ' to fit utf8mb4 key length limits (191-character prefix on oversized text columns).'
            );
        }
    }

    private function ensureUtf8mb4Columns(): void
    {
        if ($this->utf8mb4CheckPerformed) {
            return;
        }

        $this->detectUtf8mb4Support();
        $this->utf8mb4CheckPerformed = true;

        if (!$this->utf8mb4Supported) {
            return;
        }

        // ENGINE=InnoDB conversion rebuilds the whole table and can outlast the
        // default PHP execution time limit on large record tables; a timeout here
        // is a fatal error that bypasses the per-table try/catch below.
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $db = self::getDatabase();
        $tables = $this->getBreezingFormsTables($db);

        if (empty($tables)) {
            $this->log('No BreezingForms NG tables found yet for utf8mb4 verification.', Log::INFO);
            return;
        }

        $issues = $this->getUtf8mb4NonCompliantTables($db, $tables);

        if (empty($issues)) {
            $this->log('BreezingForms NG utf8mb4 check: all existing component tables already use utf8mb4.');
            return;
        }

        $converted = [];
        $failed = [];

        foreach ($issues as $tableName => $tableIssues) {
            try {
                $this->prepareTableForUtf8mb4Conversion($db, $tableName);

                $db->setQuery(
                    'ALTER TABLE ' . $db->quoteName($tableName) .
                    ' CONVERT TO CHARACTER SET utf8mb4 COLLATE ' . $this->utf8mb4Collation
                )->execute();

                $converted[] = $tableName;
                $this->log(
                    'Converted table ' . $tableName . ' to utf8mb4/' . $this->utf8mb4Collation .
                    '. Previous issues: ' . implode(', ', $tableIssues)
                );
            } catch (\Throwable $e) {
                $failed[] = $tableName;
                $message = 'Failed to convert table ' . $tableName . ' to utf8mb4: ' . $e->getMessage();
                $this->announce($message, 'error', Log::ERROR);
            }
        }

        if (!empty($converted)) {
            $message = 'BreezingForms utf8mb4 correction applied on ' . count($converted)
                . ' table(s): ' . implode(', ', $converted) . '.';
            $this->announce($message, 'warning', Log::INFO);
        }

        if (empty($failed)) {
            $this->log('BreezingForms utf8mb4 verification completed successfully.');
        }
    }

    /**
     * Free-text form/element content authored before the NG migration -
     * custom "thank you" redirect URLs, PayPal/Stripe
     * return URLs, custom init/action/validation code - can hardcode
     * `option=com_breezingforms`, the pre-NG component name. That
     * component no longer exists, so any such stored link now 404s with
     * "Composant introuvable". Rewrite it to `com_breezingformsng`
     * wherever it appears, without touching content that already says
     * `com_breezingformsng` (a blind str_replace('com_breezingforms',
     * 'com_breezingformsng', ...) would double-migrate that to
     * "com_breezingformsngng").
     */
    private function migrateLegacyComponentOptionReferences(): void
    {
        $db = self::getDatabase();
        $prefix = $db->getPrefix();
        $tables = self::getTableFields($db->getTableList());

        $elementsTable = $prefix . 'facileforms_elements';
        $formsTable = $prefix . 'facileforms_forms';
        $scriptsTable = $prefix . 'facileforms_scripts';
        $piecesTable = $prefix . 'facileforms_pieces';

        if (isset($tables[$elementsTable])) {
            $this->migrateLegacyOptionInPlainColumns(
                $db,
                $elementsTable,
                ['data1', 'data2', 'data3', 'script1code', 'script2code', 'script3code', 'script3msg', 'mailbackfile']
            );
        }

        if (isset($tables[$formsTable])) {
            $this->migrateLegacyOptionInFormTrees($db, $formsTable);
            // template_areas is the *compiled*, plain-JSON copy of the QuickMode tree
            // that site-side callbacks (e.g. StripeCallback::confirm() via
            // PaymentFormLoader::decodeAreas()) actually read from at runtime -
            // template_code (handled above) only feeds the admin QuickMode editor.
            // template_code_processed is the classic (non-QuickMode) builder's
            // equivalent compiled copy. script*code/piece*code are the form-level
            // custom init/action/validation/piece code, executed at runtime the
            // same way as their per-element counterparts above.
            $this->migrateLegacyOptionInPlainColumns(
                $db,
                $formsTable,
                [
                    'template_areas', 'template_code_processed',
                    'script1code', 'script2code',
                    'piece1code', 'piece2code', 'piece3code', 'piece4code',
                ]
            );
        }

        // Scripts and Pieces are reusable code snippets, independent of any one
        // form, executed at runtime wherever a form references them - the same
        // kind of free-text content that can hardcode the pre-NG option value.
        if (isset($tables[$scriptsTable])) {
            $this->migrateLegacyOptionInPlainColumns($db, $scriptsTable, ['code']);
        }

        if (isset($tables[$piecesTable])) {
            $this->migrateLegacyOptionInPlainColumns($db, $piecesTable, ['code']);
        }
    }

    /**
     * Rewrites legacy option=com_breezingforms references found in a set of
     * plain-text columns (i.e. not base64-encoded) of the given table.
     *
     * @param list<string> $columns
     */
    private function migrateLegacyOptionInPlainColumns(DatabaseInterface $db, string $table, array $columns): void
    {
        $query = $db->createQuery()
            ->select(array_merge([$db->quoteName('id')], array_map([$db, 'quoteName'], $columns)))
            ->from($db->quoteName($table));
        $rows = (array) $db->setQuery($query)->loadAssocList();

        $updatedRows = 0;

        foreach ($rows as $row) {
            $changes = [];

            foreach ($columns as $column) {
                $original = (string) ($row[$column] ?? '');

                if ($original === '' || strpos($original, 'com_breezingforms') === false) {
                    continue;
                }

                $rewritten = preg_replace('/com_breezingforms(?!ng)/', 'com_breezingformsng', $original);

                if ($rewritten !== $original) {
                    $changes[$column] = $rewritten;
                }
            }

            if ($changes === []) {
                continue;
            }

            $update = $db->createQuery()->update($db->quoteName($table));

            foreach ($changes as $column => $value) {
                $update->set($db->quoteName($column) . ' = :' . $column)
                    ->bind(':' . $column, $changes[$column], ParameterType::STRING);
            }

            $id = (int) $row['id'];
            $update->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);
            $db->setQuery($update)->execute();
            $updatedRows++;
        }

        if ($updatedRows > 0) {
            $this->log(
                "Rewrote legacy option=com_breezingforms references in {$updatedRows} {$table} row(s)."
            );
        }
    }

    private function migrateLegacyOptionInFormTrees(DatabaseInterface $db, string $table): void
    {
        $query = $db->createQuery()
            ->select([$db->quoteName('id'), $db->quoteName('template_code')])
            ->from($db->quoteName($table));
        $rows = (array) $db->setQuery($query)->loadAssocList();

        $updatedRows = 0;

        foreach ($rows as $row) {
            $encoded = (string) ($row['template_code'] ?? '');

            if ($encoded === '') {
                continue;
            }

            $decoded = base64_decode($encoded, true);

            if ($decoded === false || strpos($decoded, 'com_breezingforms') === false) {
                continue;
            }

            $rewritten = preg_replace('/com_breezingforms(?!ng)/', 'com_breezingformsng', $decoded);

            // On a PCRE error, keep the stored form instead of writing it empty.
            if ($rewritten === null || $rewritten === $decoded) {
                continue;
            }

            $newEncoded = base64_encode($rewritten);
            $id = (int) $row['id'];
            $update = $db->createQuery()
                ->update($db->quoteName($table))
                ->set($db->quoteName('template_code') . ' = :templateCode')
                ->bind(':templateCode', $newEncoded, ParameterType::STRING)
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);
            $db->setQuery($update)->execute();
            $updatedRows++;
        }

        if ($updatedRows > 0) {
            $this->log(
                "Rewrote legacy option=com_breezingforms references in "
                . "{$updatedRows} facileforms_forms.template_code row(s)."
            );
        }
    }

    private function getTextCollationClause(): string
    {
        $this->detectUtf8mb4Support();

        if (!$this->utf8mb4Supported) {
            return '';
        }

        return ' COLLATE ' . $this->auditTextCollation;
    }

    private function migrateLegacyConfig(): void
    {
        $admPath = JPATH_ADMINISTRATOR . '/components/com_breezingformsng';

        require_once $admPath . '/src/Model/ConfigModel.php';

        try {
            $migrated = (new \Vcmb\Component\BreezingformsNG\Administrator\Model\ConfigModel())->migrateFromLegacy();
        } catch (\Throwable $e) {
            $this->log('Legacy config migration failed: ' . $e->getMessage(), Log::WARNING);
            return;
        }

        if ($migrated !== []) {
            $this->log('Legacy config migrated to component params: ' . implode(', ', $migrated));
        }
    }

    private function importStandardLibrary(): void
    {
        $admPath = JPATH_ADMINISTRATOR . '/components/com_breezingformsng';
        $xmlFile = $admPath . '/packages/stdlib.english.xml';

        if (!File::exists($xmlFile)) {
            $this->log("Standard library package not found: {$xmlFile}", Log::WARNING);
            return;
        }

        require_once $admPath . '/src/Model/ImportModel.php';
        /** @psalm-suppress MissingFile The installer resolves this path from JPATH_ADMINISTRATOR at runtime. */
        require_once $admPath . '/src/Service/LibraryImportSummary.php';

        // The language files of this version are copied by now, but the strings read earlier in the request are
        // those of the previous one: read them again, or the notes and the summary would show raw language keys.
        try {
            Factory::getApplication()->getLanguage()->load('com_breezingformsng', JPATH_ADMINISTRATOR, null, true);
        } catch (\Throwable $e) {
            $this->log('The language file of the component could not be read again: ' . $e->getMessage(), Log::WARNING);
        }

        $importer = new \Vcmb\Component\BreezingformsNG\Administrator\Model\ImportModel();
        $importer->reinstallOnlyIfChanged = true;
        $importer->incomingVersion = $this->incomingPackageVersion;

        try {
            $importer->import($xmlFile, $this->packageItemModel('Script'), $this->packageItemModel('Piece'));
        } catch (\Throwable $e) {
            $this->log('Standard library import failed. ' . $e->getMessage(), Log::ERROR);
            $this->announce('BreezingForms standard pieces import failed: ' . $e->getMessage(), 'error', Log::ERROR);
            return;
        }

        $this->log(
            'Standard library imported successfully: ' .
            count($importer->scripts) . ' script(s), ' .
            count($importer->pieces) . ' piece(s).'
        );

        $this->announceImportedLibraryChanges($importer);
    }

    /**
     * The names of the standard library (FF) belong to it: a copy made by an earlier import of a package
     * that carried its own is replaced by the library item, in the forms that use it. A copy whose code
     * was edited stays, and is reported. Idempotent, and nothing changes without the backup on disk.
     */
    private function consolidateStandardLibraryCopies(): void
    {
        $servicePath = JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/Service/';

        try {
            /** @psalm-suppress MissingFile The installer resolves this path from JPATH_ADMINISTRATOR at runtime. */
            require_once $servicePath . 'PackageTemplateCode.php';
            /** @psalm-suppress MissingFile The installer resolves this path from JPATH_ADMINISTRATOR at runtime. */
            require_once $servicePath . 'StandardLibraryCopyCleaner.php';

            $backup = rtrim((string) Factory::getApplication()->get('log_path'), '/\\') . '/bfng-library-copies-' . gmdate('Ymd-His') . '.json';
            $result = (new \Vcmb\Component\BreezingformsNG\Administrator\Service\StandardLibraryCopyCleaner())->run(self::getDatabase(), $backup);
        } catch (\Throwable $e) {
            // Nothing was changed: the copies stay, and the audit lists them.
            $this->log('Copies of the standard library were not consolidated. ' . $e->getMessage(), Log::WARNING);

            return;
        }

        $edited = $result['edited'];

        if ($result['deleted'] > 0) {
            $this->log('Copies of the standard library replaced by its items: ' . $result['deleted'] . '. Backup: ' . $result['backup']);
            $this->announce(
                $this->installerText(
                    'COM_BREEZINGFORMSNG_INSTALL_STANDARD_LIBRARY_COPIES_MERGED',
                    'Copies of standard scripts and pieces replaced by the standard library (%1$d). Backup: %2$s',
                    $result['deleted'],
                    basename($result['backup'])
                ),
                'warning',
                Log::INFO
            );
        }

        if ($edited !== []) {
            $this->log('Copies of the standard library kept, their code differs: ' . implode(', ', $edited), Log::WARNING);
            $this->announce(
                $this->installerText(
                    'COM_BREEZINGFORMSNG_INSTALL_STANDARD_LIBRARY_COPIES_EDITED',
                    'Copies of standard scripts kept because their code differs from the standard library (%1$d): %2$s',
                    count($edited),
                    implode(', ', $edited)
                ),
                'warning',
                Log::WARNING
            );
        }
    }

    private function announceImportedLibraryChanges(object $importer): void
    {
        $parts = LibraryImportSummary::parts(
            $importer,
            fn(string $key, int $count, string $names): string => $this->installerText(
                $key,
                LibraryImportSummary::FALLBACKS[$key] ?? $key,
                $count,
                $names
            )
        );

        if ($parts === []) {
            return;
        }

        $changes = 'COM_BREEZINGFORMSNG_INSTALL_STANDARD_LIBRARY_CHANGES';

        $this->announce(
            $this->installerText($changes, LibraryImportSummary::FALLBACKS[$changes], implode(' | ', $parts)),
            'warning',
            Log::INFO
        );
    }

    /**
     * @param mixed $parent
     */
    private function getIncomingVersion($parent): string
    {
        if (is_object($parent) && method_exists($parent, 'getManifest')) {
            $manifest = $parent->getManifest();

            if ($manifest instanceof \SimpleXMLElement) {
                $version = trim((string) ($manifest->version ?? ''));

                if ($version !== '') {
                    return $version;
                }
            }
        }

        $installer = is_object($parent) && method_exists($parent, 'getParent')
            ? $parent->getParent()
            : null;
        $manifest = $installer instanceof Installer
            ? $installer->getManifest()
            : null;

        return $manifest && isset($manifest->version) ? trim((string) $manifest->version) : '';
    }

    private function getLogTimestamp(): string
    {
        try {
            $offset = (string) Factory::getApplication()->get('offset', 'UTC');
            $date   = new \DateTime('now', new \DateTimeZone($offset !== '' ? $offset : 'UTC'));

            return $date->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return date('Y-m-d H:i:s');
        }
    }

    private function rotateLogIfNeeded(string $logPath): void
    {
        // Checked once per installer run (mirrors cbng's boot-time check),
        // rather than re-stat'ing the log file on every single log() call.
        if ($this->logRotationChecked) {
            return;
        }
        $this->logRotationChecked = true;

        $maxBytes = 1024 * 1024;

        try {
            if (!is_file($logPath) || filesize($logPath) < $maxBytes) {
                return;
            }

            $rotatedPath = $logPath . '.' . date('Y-m-d_His') . '.bak';
            @rename($logPath, $rotatedPath);

            $keepFiles = 10;
            $rotatedFiles = glob($logPath . '.*.bak') ?: [];
            sort($rotatedFiles);

            $excess = count($rotatedFiles) - $keepFiles;

            for ($i = 0; $i < $excess; $i++) {
                @unlink($rotatedFiles[$i]);
            }
        } catch (\Throwable) {
            // Best-effort log rotation only.
        }
    }

    /**
     * Everything is written to the install log file. Only warnings, errors,
     * [OK] results and explicitly announced messages reach the administrator
     * screen, so the page lists what changed instead of every internal step.
     */
    private function log(string $message, int $priority = Log::INFO, bool $display = false): void
    {
        if ($priority === Log::ERROR) {
            $this->criticalFailureDetected = true;
            $normalized = trim(strip_tags($message));

            if ($normalized !== '' && !in_array($normalized, $this->criticalFailureMessages, true)) {
                $this->criticalFailureMessages[] = $normalized;
            }
        }

        $message = $this->prefixMessage($message, $priority);
        Log::add($message, $priority, 'com_breezingformsng.install');

        $logPath = JPATH_ADMINISTRATOR . '/logs/breezingforms_install2.log';

        if (!Folder::exists(dirname($logPath))) {
            Folder::create(dirname($logPath));
        }

        $this->rotateLogIfNeeded($logPath);

        $timestamp = $this->getLogTimestamp();
        $line = "[{$timestamp}] [] {$message}" . PHP_EOL;

        file_put_contents($logPath, $line, FILE_APPEND | LOCK_EX);

        if ($priority === Log::INFO && !$display && !str_starts_with($message, '[OK] ')) {
            return;
        }

        try {
            $type = match ($priority) {
                Log::ERROR => 'error',
                Log::WARNING => 'warning',
                default => 'message',
            };

            Factory::getApplication()->enqueueMessage($this->formatInstallMessageForDisplay($message), $type);
        } catch (\Throwable) {
        }
    }

    private function announce(string $message, string $type = 'message', int $priority = Log::INFO): void
    {
        $this->log($message, $priority, true);
    }

    private function resetCriticalFailures(): void
    {
        $this->criticalFailureDetected = false;
        $this->criticalFailureMessages = [];
    }

    private function hasCriticalFailure(): bool
    {
        return $this->criticalFailureDetected;
    }

    private function getCriticalFailureSummary(int $max = 3): string
    {
        if ($this->criticalFailureMessages === []) {
            return '';
        }

        $messages = array_slice($this->criticalFailureMessages, 0, $max);
        $summary = implode(' | ', $messages);
        $remaining = count($this->criticalFailureMessages) - count($messages);

        if ($remaining > 0) {
            $summary .= ' | +' . $remaining . ' more';
        }

        return $summary;
    }

    private function prefixMessage(string $message, int $priority = Log::INFO): string
    {
        if (preg_match('/^\[(OK|INFO|WARNING|ERROR)\]\s/u', $message)) {
            return $message;
        }

        return match ($priority) {
            Log::ERROR => '[ERROR] ' . $message,
            Log::WARNING => '[WARNING] ' . $message,
            default => '[INFO] ' . $message,
        };
    }

    private function formatInstallMessageForDisplay(string $message): string
    {
        return str_replace(
            ['[OK]', '[INFO]', '[WARNING]', '[ERROR]'],
            [
                '<span style="color:#198754;font-weight:700;" aria-hidden="true">&#10003;</span>',
                '<span style="color:#0d6efd;font-weight:700;" aria-hidden="true">&#9432;</span>',
                '<span style="color:#fd7e14;font-weight:700;" aria-hidden="true">&#9888;</span>',
                '<span style="color:#dc3545;font-weight:700;" aria-hidden="true">&#10060;</span>',
            ],
            $message
        );
    }

    private function getDatabaseRuntimeLabel(): string
    {
        try {
            $db = self::getDatabase();
            $serverType = (string) $db->getServerType();
            $version = trim((string) $db->getVersion());
            $prefix = (string) $db->getPrefix();

            $this->checkDatabaseSessionCharset($db);

            return trim($serverType . ' ' . $version) . ($prefix !== '' ? ' (prefix: ' . $prefix . ')' : '');
        } catch (\Throwable $e) {
            $this->log('Unable to detect database runtime information: ' . $e->getMessage(), Log::WARNING);
            return 'unknown';
        }
    }

    /**
     * Complements the existing table/column utf8mb4 conversion logic: even
     * with every table and column correctly converted, data can still be
     * mangled on write/read if the DB *connection itself* isn't negotiating
     * utf8mb4 (e.g. a driver/config defaulting the session to latin1).
     */
    private function checkDatabaseSessionCharset(DatabaseInterface $db): void
    {
        try {
            $db->setQuery('SELECT @@character_set_connection, @@collation_connection');
            $row = $db->loadAssoc() ?: [];
            $charset = strtolower((string) ($row['@@character_set_connection'] ?? ''));
            $collation = (string) ($row['@@collation_connection'] ?? '');

            if ($charset !== '' && $charset !== 'utf8mb4') {
                $this->log(
                    "Database session charset is '{$charset}' (collation '{$collation}'), not utf8mb4 - "
                    . 'the connection may not be negotiating utf8mb4 even if tables/columns are converted.',
                    Log::WARNING
                );
            }
        } catch (\Throwable) {
            // Best-effort diagnostic only; not every driver exposes these session variables.
        }
    }

    /**
     * Joomla keeps each language file it has read, parsed, in JPATH_CACHE/language, under the path of the file and
     * its modification time. The entries of the files of this component, of its plugins and of its module are
     * removed: those of a path that no longer exists (a renamed extension, the temporary folder of an earlier
     * installation) are never read again, and the others are read again from the files. Exactly these files.
     */
    private function purgeLanguageCache(string $context): void
    {
        $removed = 0;

        $files = glob(JPATH_CACHE . '/language/*breezingforms*.php');

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            try {
                if (is_file($file) && @unlink($file)) {
                    $removed++;
                }
            } catch (\Throwable) {
                // Best-effort cache cleanup.
            }
        }

        if ($removed > 0) {
            $this->log("Language cache cleared ({$removed} file(s)) during {$context}.");
        }
    }

    private function purgeCaches(string $context = 'install'): void
    {
        $autoloadFiles = [
            JPATH_ADMINISTRATOR . '/cache/autoload_psr4.php',
            JPATH_ADMINISTRATOR . '/cache/autoload_classmap.php',
            JPATH_ADMINISTRATOR . '/cache/autoload_namespaces.php',
        ];

        $deleted = 0;

        foreach ($autoloadFiles as $file) {
            try {
                if (is_file($file) && @unlink($file)) {
                    $deleted++;
                }
            } catch (\Throwable) {
                // Best-effort cache cleanup.
            }
        }

        if ($deleted > 0) {
            $this->log("Autoload cache cleared ({$deleted} file(s)) during {$context}.");
        }

        try {
            $app = Factory::getApplication();
            if (method_exists($app, 'createExtensionNamespaceMap')) {
                $app->createExtensionNamespaceMap();
                $this->log("Extension namespace map rebuilt during {$context}.");
            }
        } catch (\Throwable) {
            // Without this, a stale in-memory namespace map from earlier in
            // the same installer request could fail to autoload classes
            // that were just added/renamed by this same install/update.
        }

        // com_modules holds the list of the modules of a page: after a module is renamed it names the old one.
        $this->purgeLanguageCache($context);

        $cacheGroups = ['_system', 'com_installer', 'com_plugins', 'com_modules', 'com_breezingformsng'];

        try {
            $cacheFactory = Factory::getContainer()->get(CacheControllerFactoryInterface::class);

            if ($cacheFactory instanceof CacheControllerFactoryInterface) {
                foreach ($cacheGroups as $group) {
                    try {
                        // The cache folder of the site (JPATH_CACHE, the administrator's one), not JPATH_ROOT/cache.
                        $cacheFactory->createCacheController('callback', [
                            'defaultgroup' => $group,
                            'cachebase' => JPATH_CACHE,
                        ])->clean();
                    } catch (\Throwable) {
                        // Continue with the remaining cache groups.
                    }
                }
            }

            $this->log("Joomla cache cleaned (best-effort) during {$context}.");
        } catch (\Throwable $e) {
            $this->log("Joomla cache cleanup failed during {$context}: " . $e->getMessage(), Log::WARNING);
        }

        try {
            if (function_exists('opcache_reset')) {
                @opcache_reset();
                $this->log("OPcache reset attempted during {$context}.");
            }
        } catch (\Throwable) {
            // Best-effort OPcache reset.
        }
    }

    /**
     * @param mixed $parent
     */
    private function verifyInstalledExtensionConsistency($parent): void
    {
        $requiredFiles = [
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/services/provider.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/Extension/BreezingFormsNGComponent.php',
            JPATH_SITE . '/components/com_breezingformsng/breezingformsng.php',
        ];

        foreach ($requiredFiles as $requiredFile) {
            if (!is_file($requiredFile)) {
                $this->log(
                    'Installed files inconsistent: required file missing after copy: ' . $requiredFile
                    . '. The package files were not deployed correctly - reinstall the package.',
                    Log::ERROR
                );

                return;
            }
        }

        $expectedVersion = $this->getIncomingVersion($parent);

        if ($expectedVersion === '') {
            $this->log('Installed files consistency: package version unknown, version check skipped.');

            return;
        }

        $installedVersion = $this->getCurrentInstalledVersion();

        if ($installedVersion !== '0.0.0' && $installedVersion !== $expectedVersion) {
            $this->log(
                'Installed files inconsistent: extension manifest cache reports version "' . $installedVersion
                . '" but the installed package is "' . $expectedVersion
                . '". The package files may not have been deployed correctly.',
                Log::ERROR
            );

            return;
        }

        $this->log('Installed files consistency verified.');
    }

    /**
     * @return string
     */
    private function getCurrentInstalledVersion()
    {
        $db = self::getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('manifest_cache'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_breezingformsng'));

        $db->setQuery($query);
        $manifest = $db->loadResult();

        $version = '0.0.0';

        if (is_string($manifest) && $manifest !== '') {
            $decoded = json_decode($manifest, true);

            if (is_array($decoded) && is_string($decoded['version'] ?? null)) {
                $version = $decoded['version'];
            }
        }

        return $version;
    }

    private function installModules(): void
    {
        $path = JPATH_ADMINISTRATOR . '/components/com_breezingformsng/modules/mod_breezingformsng';
        $installer = new Installer();
        $installer->setDatabase(self::getDatabase());

        if (!$installer->install($path)) {
            $this->announce('Failed to install BreezingForms NG module.', 'error', Log::ERROR);
        }
    }

    /**
     * The module and the content plugin were renamed (mod_breezingforms to mod_breezingformsng, content/breezingforms
     * to content/breezingformsng) so that they no longer share their names with the former BreezingForms. The
     * folders that carried the old names in the component are removed first: the plugin installer takes every
     * bundled plugin folder it finds, and would install the old plugin again. Exactly these two folders.
     */
    private function removeRenamedBundleFolders(): void
    {
        $base = JPATH_ADMINISTRATOR . '/components/com_breezingformsng';

        foreach ([$base . '/modules/mod_breezingforms', $base . '/plugins/breezingforms'] as $directory) {
            if (!Folder::exists($directory)) {
                continue;
            }

            if (Folder::delete($directory)) {
                $this->log('Obsolete directory removed: ' . basename($directory));
            } else {
                $this->log('Unable to remove the obsolete directory ' . $directory . '.', Log::WARNING);
            }
        }
    }

    /**
     * Moves what the administrator set on the renamed module and content plugin to the new ones, then uninstalls
     * the old registrations. Idempotent: nothing is done once the old registration is gone, and nothing is moved
     * while the new one is missing.
     */
    private function migrateRenamedExtensions(): void
    {
        try {
            $this->migrateRenamedModule();
            $this->migrateRenamedContentPlugin();
        } catch (\Throwable $exception) {
            // The old registration stays and the database audit lists it: nothing is lost.
            $this->log('Unable to migrate the renamed extensions: ' . $exception->getMessage(), Log::WARNING);
        }
    }

    private function getExtensionId(string $type, string $element, string $folder = '', int $clientId = 0): int
    {
        $db = self::getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('element') . ' = :element')
            ->where($db->quoteName('folder') . ' = :folder')
            ->where($db->quoteName('client_id') . ' = :clientId')
            ->bind(':type', $type)
            ->bind(':element', $element)
            ->bind(':folder', $folder)
            ->bind(':clientId', $clientId, ParameterType::INTEGER);

        return (int) $db->setQuery($query)->loadResult();
    }

    private function uninstallReplacedExtension(string $type, int $extensionId, string $label): void
    {
        $installer = new Installer();
        $installer->setDatabase(self::getDatabase());

        if ($installer->uninstall($type, $extensionId)) {
            $this->log("The replaced {$label} was uninstalled.", Log::INFO);

            return;
        }

        $this->log("The replaced {$label} could not be uninstalled; the database audit lists it.", Log::WARNING);
    }

    private function migrateRenamedModule(): void
    {
        $oldId = $this->getExtensionId('module', 'mod_breezingforms');

        if ($oldId <= 0) {
            return;
        }

        if ($this->getExtensionId('module', 'mod_breezingformsng') <= 0) {
            $this->log('The module mod_breezingformsng is not registered: the old module is kept.', Log::WARNING);

            return;
        }

        // The instances placed in the site keep their position, parameters and menu assignments. They are
        // renamed before the old module is uninstalled: Joomla deletes the instances of an uninstalled module.
        $db = self::getDatabase();
        $db->setQuery(
            $db->createQuery()
                ->update($db->quoteName('#__modules'))
                ->set($db->quoteName('module') . ' = ' . $db->quote('mod_breezingformsng'))
                ->where($db->quoteName('module') . ' = ' . $db->quote('mod_breezingforms'))
                ->where($db->quoteName('client_id') . ' = 0')
        )->execute();
        $moved = $db->getAffectedRows();
        $this->log('Module instances moved to mod_breezingformsng: ' . $moved . '.', Log::INFO, true);
        $this->removeDuplicateModulePlaceholders();
        $this->uninstallReplacedExtension('module', $oldId, 'module mod_breezingforms');
    }

    /**
     * Joomla creates one unpublished, unplaced instance named after the module each time a module is installed:
     * the old module left one, the new module made another. Only untouched placeholders are counted (no position,
     * unpublished, no parameters, still named after the module), and the first one stays. A draft the administrator
     * named is theirs.
     */
    private function removeDuplicateModulePlaceholders(): void
    {
        $db = self::getDatabase();
        $ids = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__modules'))
                ->where($db->quoteName('module') . ' = ' . $db->quote('mod_breezingformsng'))
                ->where($db->quoteName('client_id') . ' = 0')
                ->whereIn(
                    $db->quoteName('title'),
                    array_values(array_unique([
                        'MOD_BREEZINGFORMSNG',
                        'MOD_BREEZINGFORMS',
                        Text::_('MOD_BREEZINGFORMSNG'),
                        'BreezingForms NG',
                        'BreezingForms',
                    ])),
                    ParameterType::STRING
                )
                ->where($db->quoteName('position') . ' = ' . $db->quote(''))
                ->where($db->quoteName('published') . ' = 0')
                ->where($db->quoteName('params') . ' IN (' . $db->quote('') . ', ' . $db->quote('{}') . ')')
                ->order($db->quoteName('id') . ' ASC')
        )->loadColumn();
        $duplicates = array_map('intval', array_slice($ids, 1));

        if ($duplicates === []) {
            return;
        }

        foreach (['#__modules_menu' => 'moduleid', '#__modules' => 'id'] as $table => $column) {
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName($table))
                    ->whereIn($db->quoteName($column), $duplicates)
            )->execute();
        }

        $this->log('Duplicate module placeholders removed: ' . count($duplicates) . '.', Log::INFO, true);
    }

    private function migrateRenamedContentPlugin(): void
    {
        $oldId = $this->getExtensionId('plugin', 'breezingforms', 'content');
        $newId = $this->getExtensionId('plugin', 'breezingformsng', 'content');

        if ($oldId <= 0) {
            return;
        }

        if ($newId <= 0) {
            $this->log('The plugin content/breezingformsng is not registered: the old plugin is kept.', Log::WARNING);

            return;
        }

        // Its state and its settings: a plugin the administrator turned off stays off.
        $db = self::getDatabase();
        $old = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['enabled', 'access', 'ordering', 'params']))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('extension_id') . ' = ' . $oldId)
        )->loadAssoc();

        if (is_array($old)) {
            $params = trim((string) ($old['params'] ?? ''));
            $query = $db->createQuery()
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = ' . (int) $old['enabled'])
                ->set($db->quoteName('access') . ' = ' . (int) $old['access'])
                ->set($db->quoteName('ordering') . ' = ' . (int) $old['ordering'])
                ->where($db->quoteName('extension_id') . ' = ' . $newId);

            if ($params !== '' && $params !== '{}') {
                $query->set($db->quoteName('params') . ' = ' . $db->quote($params));
            }

            $db->setQuery($query)->execute();
        }

        $this->uninstallReplacedExtension('plugin', $oldId, 'plugin content/breezingforms');
    }

    private function installPlugins(): void
    {
        $basePath = JPATH_ADMINISTRATOR . '/components/com_breezingformsng/plugins';

        if (!Folder::exists($basePath)) {
            $this->log('Plugins directory not found – skipping plugin installation.', Log::WARNING);
            return;
        }

        $db = self::getDatabase();
        $query = $db->createQuery()
            ->select(['folder', 'element', 'enabled'])
            ->from($db->quoteName('#__extensions'))
            ->where('type = ' . $db->quote('plugin'));
        $existingPlugins = [];
        foreach ($db->setQuery($query)->loadObjectList() as $plugin) {
            $existingPlugins[$plugin->folder][$plugin->element] = (int) $plugin->enabled;
        }

        $pluginDirectories = [];
        foreach (Folder::folders($basePath) as $folder) {
            $folderPath = $basePath . '/' . $folder;
            $manifests = glob($folderPath . '/*.xml');
            if ($manifests !== false && $manifests !== []) {
                $pluginDirectories[] = ['folder' => $folder, 'path' => $folderPath];
                continue;
            }

            // Addon groups may contain several plugin directories.
            foreach (Folder::folders($folderPath) as $plugin) {
                $pluginPath = $folderPath . '/' . $plugin;
                $manifests = glob($pluginPath . '/*.xml');
                if ($manifests !== false && $manifests !== []) {
                    $pluginDirectories[] = ['folder' => $plugin, 'path' => $pluginPath];
                }
            }
        }

        if ($pluginDirectories === []) {
            return;
        }

        $installedFolders = [];

        foreach ($pluginDirectories as $pluginDirectory) {
            $folder = $pluginDirectory['folder'];
            $this->log("Installing plugin from folder: {$folder}");

            // Installer keeps manifest state; use a fresh instance for every
            // bundled extension so each plugin receives its own database row.
            $installer = new Installer();
            $installer->setDatabase(self::getDatabase());

            if ($installer->install($pluginDirectory['path'])) {
                $installedFolders[] = $folder;
                $this->log("Plugin {$folder} installed successfully.", Log::INFO);
            } else {
                $this->announce("Failed to install BreezingForms plugin: {$folder}", 'error', Log::ERROR);
            }
        }

        if ($installedFolders !== []) {
            $this->announce(
                'BreezingForms plugins installed or updated: ' . implode(', ', $installedFolders) . '.'
            );
        }

        // Preserve existing plugin states; disable optional integrations on a fresh install.
        $standardDb = self::getDatabase();
        $disabledByDefault = [
            'breezingforms_addons' => ['salesforce', 'dropbox'],
        ];

        foreach ($this->getPlugins() as $folder => $plugins) {
            foreach ($plugins as $plugin) {
                $query = $standardDb->createQuery()
                    ->update('#__extensions')
                    ->set('enabled = ' . ($existingPlugins[$folder][$plugin] ?? (in_array($plugin, $disabledByDefault[$folder] ?? [], true) ? 0 : 1)))
                    ->where('type = ' . $standardDb->quote('plugin'))
                    ->where('element = ' . $standardDb->quote($plugin))
                    ->where('folder = ' . $standardDb->quote($folder));

                $standardDb->setQuery($query)->execute();
                if (!isset($existingPlugins[$folder][$plugin])) {
                    $this->log("Plugin {$plugin} " . (($disabledByDefault[$folder] ?? []) !== [] && in_array($plugin, $disabledByDefault[$folder], true) ? 'disabled' : 'enabled') . '.');
                }
            }
        }
    }

    private function removeOldUpdateSite(): void
    {
        $db = self::getDatabase();

        $query = $db->createQuery()
            ->select('update_site_id')
            ->from('#__update_sites')
            ->where('name = ' . $db->quote('BreezingForms Free'))
            ->where('type = ' . $db->quote('extension'));

        $db->setQuery($query);
        $siteId = $db->loadResult();

        if ($siteId) {
            foreach (['#__update_sites', '#__update_sites_extensions', '#__updates'] as $table) {
                $query = $db->createQuery()
                    ->delete($db->quoteName($table))
                    ->where($db->quoteName('update_site_id') . ' = ' . (int) $siteId);
                $db->setQuery($query)->execute();
            }

            $this->log('Old BreezingForms Free update site removed.');
        }
    }

    private function cleanupOldConfig(): void
    {
        $oldConfig = JPATH_SITE . '/media/breezingforms/facileforms.config.php';
        if (File::exists($oldConfig) && File::delete($oldConfig)) {
            $this->log('Old config file removed: facileforms.config.php');
        }
    }

    private function cleanupComponentLogFile(): void
    {
        $logFile = JPATH_ADMINISTRATOR . '/logs/com_breezingformsng.log';

        if (!is_file($logFile)) {
            return;
        }

        try {
            if (File::delete($logFile)) {
                $this->log('Component log file removed: com_breezingformsng.log');
            }
        } catch (\Throwable $e) {
            $this->log('Unable to remove component log file during uninstall: ' . $e->getMessage(), Log::WARNING);
        }
    }

    private function copyComponentImageAssets(): void
    {
        $sourceImages = JPATH_SITE . '/media/com_breezingformsng/images/site';
        $targetRoot = JPATH_SITE . '/images';
        $directories = ['icons', 'galerie/breezingforms'];

        if (!Folder::exists($sourceImages)) {
            $this->log("Component image directory not found: {$sourceImages}. Skipping copy.");
            return;
        }

        $copiedTotal = 0;

        foreach ($directories as $directory) {
            $sourceDir = $sourceImages . '/' . $directory;
            if (!Folder::exists($sourceDir)) {
                continue;
            }

            $relativeCounter = 0;
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($sourceDir, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                    continue;
                }

                $relativePath = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($sourceImages))), '/');
                if ($relativePath === '') {
                    continue;
                }

                $targetPath = $targetRoot . '/' . $relativePath;
                $targetDir = dirname($targetPath);

                if (!Folder::exists($targetDir)) {
                    Folder::create($targetDir);
                }

                if (!@copy($file->getPathname(), $targetPath)) {
                    $this->log("Failed to copy component image '{$relativePath}' into /images.", Log::WARNING);
                    continue;
                }

                $relativeCounter++;
            }

            if ($relativeCounter > 0) {
                $copiedTotal += $relativeCounter;
                $this->log("Copied {$relativeCounter} file(s) from '{$directory}' into /images.");
            }
        }

        if ($copiedTotal > 0) {
            $this->announce("Copied {$copiedTotal} sample image file(s) into /images.");
        }
    }

    /**
     * @return list<string>
     */
    private function buildMenuLinkOptionWhereClauses(DatabaseInterface $db, string $option): array
    {
        $quotedOption = $db->quote('%option=' . $option . '%');

        return [
            $db->quoteName('link') . ' LIKE ' . $quotedOption,
            $db->quoteName('params') . ' LIKE ' . $db->quote('%"option":"' . $option . '"%'),
        ];
    }

    /**
     * Lists the component in Joomla's User Actions Log. On first registration
     * it is also added to the logged extensions; afterwards that setting
     * belongs to the administrator.
     */
    private function registerActionLogExtension(): void
    {
        $db = self::getDatabase();
        $extension = 'com_breezingformsng';

        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__action_logs_extensions'))
            ->where($db->quoteName('extension') . ' = ' . $db->quote($extension));

        if ((int) $db->setQuery($query)->loadResult() > 0) {
            return;
        }

        $query = $db->createQuery()
            ->insert($db->quoteName('#__action_logs_extensions'))
            ->columns($db->quoteName('extension'))
            ->values($db->quote($extension));
        $db->setQuery($query)->execute();

        $query = $db->createQuery()
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_actionlogs'));
        $params = json_decode((string) $db->setQuery($query)->loadResult(), true);
        $params = is_array($params) ? $params : [];
        $loggable = (array) ($params['loggable_extensions'] ?? []);

        if (!in_array($extension, $loggable, true)) {
            $loggable[] = $extension;
            $params['loggable_extensions'] = array_values($loggable);

            $query = $db->createQuery()
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = ' . $db->quote(json_encode($params, JSON_THROW_ON_ERROR)))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_actionlogs'));
            $db->setQuery($query)->execute();
        }

        $this->log('Component registered in the User Actions Log.');
    }

    private function unregisterActionLogExtension(): void
    {
        $db = self::getDatabase();

        $query = $db->createQuery()
            ->delete($db->quoteName('#__action_logs_extensions'))
            ->where($db->quoteName('extension') . ' = ' . $db->quote('com_breezingformsng'));
        $db->setQuery($query)->execute();
    }

    /**
     * Declares the forms, scripts and pieces to the Joomla content history,
     * which keeps their versions (Versions button of their editors).
     */
    private function registerContentTypes(): void
    {
        $db = self::getDatabase();
        $common = [
            'dbtable' => '#__ucm_content',
            'key' => 'ucm_id',
            'type' => 'Corecontent',
            'prefix' => 'Joomla\\CMS\\Table\\',
            'config' => 'array()',
        ];
        $mappings = [
            'core_content_item_id' => 'id',
            'core_title' => 'title',
            'core_state' => 'published',
            'core_alias' => 'name',
            'core_body' => 'description',
            'core_created_time' => 'created',
            'core_modified_time' => 'modified',
        ];
        $codeItemHistory = [
            'hideFields' => ['checked_out', 'checked_out_time'],
            'ignoreChanges' => ['modified', 'modified_by', 'checked_out', 'checked_out_time'],
            'convertToInt' => [],
            'displayLookup' => [],
        ];
        $types = [
            'com_breezingformsng.form' => [
                'BreezingForms NG Form', '#__facileforms_forms', 'FormTable', [
                    'formFile' => 'administrator/components/com_breezingformsng/forms/formhistory.xml',
                    // template_code cannot be read: form_content shows the fields.
                    'hideFields' => ['checked_out', 'checked_out_time', 'version', 'template_code', 'template_areas'],
                    // As for articles, the history compares the content, version left out.
                    // template_areas is rebuilt by QuickMode at each save.
                    'ignoreChanges' => [
                        'modified',
                        'modified_by',
                        'checked_out',
                        'checked_out_time',
                        'version',
                        'ordering',
                        'template_areas',
                        // Derived from template_code: the same form adds no version.
                        'form_content',
                    ],
                    'convertToInt' => [],
                    'displayLookup' => [],
                ],
            ],
            'com_breezingformsng.script' => [
                'BreezingForms NG Script', '#__facileforms_scripts', 'ScriptTable',
                ['formFile' => 'administrator/components/com_breezingformsng/forms/script.xml'] + $codeItemHistory,
            ],
            'com_breezingformsng.piece' => [
                'BreezingForms NG Piece', '#__facileforms_pieces', 'PieceTable',
                ['formFile' => 'administrator/components/com_breezingformsng/forms/piece.xml'] + $codeItemHistory,
            ],
            // The rows of the items and criteria are kept as JSON texts.
            'com_breezingformsng.integrator' => [
                'BreezingForms NG Integrator rule', '#__facileforms_integrator_rules', 'IntegratorTable',
                ['formFile' => ''] + $codeItemHistory,
            ],
        ];

        foreach ($types as $alias => [$title, $dbTable, $tableClass, $historyOptions]) {
            $values = [
                'type_title' => $title,
                'rules' => '',
                'router' => '',
                'table' => json_encode([
                    'special' => [
                        'dbtable' => $dbTable,
                        'key' => 'id',
                        'type' => $tableClass,
                        'prefix' => 'Vcmb\\Component\\BreezingformsNG\\Site\\Table\\',
                        'config' => 'array()',
                    ],
                    'common' => $common,
                ]),
                'field_mappings' => json_encode(['common' => $mappings, 'special' => []]),
                'content_history_options' => json_encode($historyOptions),
            ];

            $query = $db->createQuery()
                ->select($db->quoteName('type_id'))
                ->from($db->quoteName('#__content_types'))
                ->where($db->quoteName('type_alias') . ' = ' . $db->quote($alias));
            $typeId = (int) $db->setQuery($query)->loadResult();

            if ($typeId > 0) {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__content_types'))
                    ->where($db->quoteName('type_id') . ' = ' . $typeId);

                foreach ($values as $column => $value) {
                    $query->set($db->quoteName($column) . ' = ' . $db->quote((string) $value));
                }
            } else {
                $query = $db->createQuery()
                    ->insert($db->quoteName('#__content_types'))
                    ->columns($db->quoteName(['type_alias', ...array_keys($values)]))
                    ->values(implode(',', array_map(
                        static fn ($value): string => $db->quote((string) $value),
                        [$alias, ...array_values($values)]
                    )));
            }

            $db->setQuery($query)->execute();
        }

        $this->log('Form, script, piece and Integrator rule content types registered for the version history.');
    }

    /**
     * The Versionable behaviour plugin reads Enable Versions from the stored
     * options, where a missing value means off: store the defaults of
     * config.xml until an administrator saves the options.
     */
    private function setVersionHistoryDefaults(): void
    {
        $db = self::getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_breezingformsng'));
        $params = json_decode((string) $db->setQuery($query)->loadResult(), true);
        $params = is_array($params) ? $params : [];

        if (!array_key_exists('save_history', $params)) {
            $params['save_history'] = 1;
            $params['history_limit'] = $params['history_limit'] ?? 10;

            $query = $db->createQuery()
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = ' . $db->quote((string) json_encode($params)))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_breezingformsng'));
            $db->setQuery($query)->execute();
            $this->log('Version history enabled with its default options.');
        }

        // The components were loaded when this request started, before a
        // first installation of this one, and Joomla keeps them in its
        // _system cache: the versions stored by the installation read its
        // options from a fresh load.
        Factory::getContainer()->get(CacheControllerFactoryInterface::class)
            ->createCacheController('callback', ['defaultgroup' => '_system'])
            ->clean();
        (new class () extends ComponentHelper {
            public static function reset(): void
            {
                static::$components = [];
            }
        })::reset();
    }

    /**
     * Gives each form, script and piece without versions its version of
     * origin, kept forever: a form at version 0 goes to 1.
     */
    private function keepVersionOrigins(): void
    {
        $db = self::getDatabase();

        try {
            $tables = [
                'Form' => '#__facileforms_forms',
                'Script' => '#__facileforms_scripts',
                'Piece' => '#__facileforms_pieces',
            ];

            foreach ($tables as $name => $table) {
                $model = $this->componentModel($name);
                $ids = \Vcmb\Component\BreezingformsNG\Administrator\Service\VersionOrigin::missing(
                    $db,
                    'com_breezingformsng.' . strtolower($name),
                    array_values(array_map('intval', $db->setQuery(
                        $db->createQuery()->select($db->quoteName('id'))->from($db->quoteName($table))
                    )->loadColumn()))
                );

                foreach ($ids as $id) {
                    if ($model instanceof \Vcmb\Component\BreezingformsNG\Administrator\Model\FormModel) {
                        (new \Vcmb\Component\BreezingformsNG\Administrator\Service\FormVersioning($db, $model))
                            ->keepOrigin($id);
                    } elseif ($model instanceof \Vcmb\Component\BreezingformsNG\Administrator\Model\PackageItemModel) {
                        $model->keepOrigin($id);
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->log('Versions of origin not kept in the history: ' . $e->getMessage(), Log::WARNING);

            return;
        }

        $this->log('Versions of origin kept in the history.');
    }

    /**
     * The model of the scripts or of the pieces, which keeps their versions.
     */
    private function packageItemModel(
        string $name
    ): \Vcmb\Component\BreezingformsNG\Administrator\Model\PackageItemModel {
        $model = $this->componentModel($name);

        if (!$model instanceof \Vcmb\Component\BreezingformsNG\Administrator\Model\PackageItemModel) {
            throw new \RuntimeException('No ' . $name . ' model.');
        }

        return $model;
    }

    /**
     * A model of the component being installed. A first installation runs
     * before Joomla knows the namespace of the component: it is declared here.
     */
    private function componentModel(string $name): object
    {
        \JLoader::registerNamespace(
            'Vcmb\\Component\\BreezingformsNG\\Administrator',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src'
        );
        \JLoader::registerNamespace(
            'Vcmb\\Component\\BreezingformsNG\\Site',
            JPATH_SITE . '/components/com_breezingformsng/src'
        );

        $component = Factory::getApplication()->bootComponent('com_breezingformsng');

        if (!$component instanceof \Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface) {
            throw new \RuntimeException('The component has no MVC factory.');
        }

        $model = $component->getMVCFactory()->createModel($name, 'Administrator', ['ignore_request' => true]);

        if (!\is_object($model)) {
            throw new \RuntimeException('No ' . $name . ' model.');
        }

        return $model;
    }

    private function unregisterContentTypes(): void
    {
        $db = self::getDatabase();
        $aliases = [
            'com_breezingformsng.form',
            'com_breezingformsng.script',
            'com_breezingformsng.piece',
            'com_breezingformsng.integrator',
        ];

        foreach ($aliases as $alias) {
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName('#__history'))
                    ->where($db->quoteName('item_id') . ' LIKE ' . $db->quote($alias . '.%'))
            )->execute();
        }

        $db->setQuery(
            $db->createQuery()
                ->delete($db->quoteName('#__content_types'))
                ->whereIn($db->quoteName('type_alias'), $aliases, ParameterType::STRING)
        )->execute();
    }

    private function removeBreezingFormsMenuEntries(): void
    {
        $db = self::getDatabase();
        $conditions = [];

        foreach (self::LEGACY_COMPONENT_ALIASES as $alias) {
            $conditions = array_merge($conditions, $this->buildMenuLinkOptionWhereClauses($db, $alias));
        }

        if ($conditions === []) {
            return;
        }

        try {
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName('#__menu'))
                    ->where($db->quoteName('client_id') . ' = 1')
                    ->where('(' . implode(' OR ', $conditions) . ')')
            );
            $db->execute();
            $this->log('BreezingForms admin menu entries removed (best-effort).');
        } catch (\Throwable $e) {
            $this->log('Unable to remove BreezingForms admin menu entries: ' . $e->getMessage(), Log::WARNING);
        }
    }

    /**
     * @param array<int|string> $extensionIds
     */
    private function cleanupExtensionReferences(array $extensionIds): void
    {
        $extensionIds = array_values(
            array_filter(array_map('intval', $extensionIds), static fn(int $id): bool => $id > 0)
        );

        if ($extensionIds === []) {
            return;
        }

        $db = self::getDatabase();
        $ids = implode(',', $extensionIds);

        foreach (['#__schemas', '#__update_sites_extensions'] as $table) {
            try {
                $db->setQuery(
                    $db->createQuery()
                        ->delete($db->quoteName($table))
                        ->where($db->quoteName('extension_id') . ' IN (' . $ids . ')')
                );
                $db->execute();
            } catch (\Throwable $e) {
                $this->log(
                    "Unable to clean {$table} for BreezingForms legacy extension rows: " . $e->getMessage(),
                    Log::WARNING
                );
            }
        }
    }

    private function getComponentExtensionId(string $element): int
    {
        $db = self::getDatabase();

        try {
            $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('extension_id'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                    ->where($db->quoteName('element') . ' = ' . $db->quote($element))
                    ->where($db->quoteName('client_id') . ' = 1')
            );

            return (int) $db->loadResult();
        } catch (\Throwable $e) {
            $this->log("Unable to inspect component extension row {$element}: " . $e->getMessage(), Log::WARNING);
            return 0;
        }
    }

    /**
     * An earlier migration renamed com_breezingforms to com_breezingformsng
     * in menu links on every update, leaving com_breezingformsngngng... and
     * menu items that lead to "Component not found".
     */
    private function repairRepeatedMenuComponentSuffix(): void
    {
        $db = self::getDatabase();
        $pattern = 'option=' . self::TARGET_COMPONENT . '(ng)+';
        $replacement = 'option=' . self::TARGET_COMPONENT;

        try {
            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__menu'))
                    ->set(
                        $db->quoteName('link')
                        . ' = REGEXP_REPLACE(' . $db->quoteName('link') . ', :pattern, :replacement)'
                    )
                    ->where($db->quoteName('link') . ' REGEXP :match')
                    ->bind(':pattern', $pattern)
                    ->bind(':replacement', $replacement)
                    ->bind(':match', $pattern)
            );
            $db->execute();

            $repaired = (int) $db->getAffectedRows();

            if ($repaired > 0) {
                $this->log("Repaired the component name in {$repaired} Joomla menu link(s).");
            }
        } catch (\Throwable $e) {
            $this->log('Unable to repair the component name in Joomla menu links: ' . $e->getMessage(), Log::WARNING);
        }
    }

    private function normalizeJoomlaComponentReferences(): void
    {
        $db = self::getDatabase();
        $targetElement = self::TARGET_COMPONENT;
        $this->repairRepeatedMenuComponentSuffix();
        $targetId = $this->getComponentExtensionId($targetElement);

        if ($targetId <= 0) {
            $this->log('BFNG component row not found; Joomla component reference normalization skipped.', Log::WARNING);
            return;
        }

        foreach (['breezingforms', 'com_breezingforms'] as $legacyElement) {
            $legacyId = $this->getComponentExtensionId($legacyElement);

            try {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('component_id') . ' = ' . (int) $targetId)
                    ->set(
                        $db->quoteName('link') . ' = REPLACE(' . $db->quoteName('link')
                        . ', ' . $db->quote('option=' . $legacyElement)
                        . ', ' . $db->quote('option=' . $targetElement) . ')'
                    )
                    ->set(
                        $db->quoteName('params') . ' = REPLACE(' . $db->quoteName('params')
                        . ', ' . $db->quote('"option":"' . $legacyElement . '"')
                        . ', ' . $db->quote('"option":"' . $targetElement . '"') . ')'
                    )
                    ->where(
                        '('
                        . $db->quoteName('link') . ' LIKE ' . $db->quote('%option=' . $legacyElement . '%')
                        . ' OR ' . $db->quoteName('params')
                        . ' LIKE ' . $db->quote('%"option":"' . $legacyElement . '"%')
                        . ')'
                    );

                if ($legacyElement === 'com_breezingforms') {
                    $query->where(
                        $db->quoteName('link') . ' NOT LIKE ' . $db->quote('%option=' . $targetElement . '%')
                    );
                    $query->where(
                        $db->quoteName('params') . ' NOT LIKE ' . $db->quote('%"option":"' . $targetElement . '"%')
                    );
                }

                $db->setQuery($query);
                $db->execute();

                $updated = (int) $db->getAffectedRows();
                if ($updated > 0) {
                    $this->log(
                        "Normalized {$updated} Joomla menu row(s) from {$legacyElement} to {$targetElement}.",
                        Log::INFO,
                        true
                    );
                }
            } catch (\Throwable $e) {
                $this->log(
                    "Unable to normalize Joomla menu links for {$legacyElement}: " . $e->getMessage(),
                    Log::WARNING
                );
            }

            if ($legacyId > 0) {
                try {
                    $db->setQuery(
                        $db->createQuery()
                            ->update($db->quoteName('#__menu'))
                            ->set($db->quoteName('component_id') . ' = ' . (int) $targetId)
                            ->where($db->quoteName('component_id') . ' = ' . (int) $legacyId)
                    );
                    $db->execute();
                } catch (\Throwable $e) {
                    $this->log(
                        "Unable to remap Joomla menu component_id for {$legacyElement}: " . $e->getMessage(),
                        Log::WARNING
                    );
                }
            }

            $this->normalizeComponentAssetName($legacyElement, $targetElement);
        }

        $this->normalizeJoomlaMenuIdentity($targetId);
    }

    private function normalizeJoomlaMenuIdentity(int $targetId): void
    {
        $db = self::getDatabase();
        $oldTitleBase = 'COM_' . 'BREEZINGFORMS';
        $newTitleBase = 'COM_BREEZINGFORMSNG';
        $oldAliasBase = 'com-breezingforms';
        $newAliasBase = 'com-breezingformsng';

        try {
            $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName([
                        'id', 'parent_id', 'language', 'title', 'alias', 'path', 'link', 'params',
                    ]))
                    ->from($db->quoteName('#__menu'))
                    ->where($db->quoteName('client_id') . ' = 1')
                    ->where(
                        '('
                        . $db->quoteName('title') . ' LIKE ' . $db->quote($oldTitleBase . '%')
                        . ' OR ' . $db->quoteName('alias') . ' LIKE ' . $db->quote('%' . $oldAliasBase . '%')
                        . ' OR ' . $db->quoteName('path') . ' LIKE ' . $db->quote('%' . $oldAliasBase . '%')
                        . ' OR ' . $db->quoteName('link') . ' LIKE ' . $db->quote('%option=breezingforms%')
                        . ' OR ' . $db->quoteName('link') . ' LIKE ' . $db->quote('%option=com_breezingforms%')
                        . ' OR ' . $db->quoteName('link')
                        . ' LIKE ' . $db->quote('%option=' . self::TARGET_COMPONENT . '%')
                        . ')'
                    )
            );

            $rows = $db->loadObjectList() ?: [];
            $updated = 0;
            $removedIds = [];

            foreach ($rows as $row) {
                if (in_array((int) $row->id, $removedIds, true)) {
                    continue;
                }

                $title = (string) ($row->title ?? '');
                $alias = (string) ($row->alias ?? '');
                $path = (string) ($row->path ?? '');
                $link = (string) ($row->link ?? '');
                $params = (string) ($row->params ?? '');

                if ($title === $oldTitleBase) {
                    $title = $newTitleBase;
                } elseif (str_starts_with($title, $oldTitleBase . '_')) {
                    $title = $newTitleBase . substr($title, strlen($oldTitleBase));
                }

                $alias = preg_replace('/com-breezingforms(?:ng)*/', $newAliasBase, $alias) ?? $alias;
                $path = preg_replace('/com-breezingforms(?:ng)*/', $newAliasBase, $path) ?? $path;
                $link = preg_replace(
                    '/option=com_breezingforms(?:ng)*/',
                    'option=' . self::TARGET_COMPONENT,
                    $link
                ) ?? $link;
                $link = str_replace('option=breezingforms', 'option=' . self::TARGET_COMPONENT, $link);
                $params = preg_replace(
                    '/"option":"com_breezingforms(?:ng)*"/',
                    '"option":"' . self::TARGET_COMPONENT . '"',
                    $params
                ) ?? $params;
                $params = str_replace('"option":"breezingforms"', '"option":"' . self::TARGET_COMPONENT . '"', $params);

                // Remove a legacy entry only when the conflicting sibling is
                // the corresponding BFNG entry and the legacy branch contains
                // no custom menu items.
                $collision = $alias !== (string) $row->alias
                    ? $this->menuAliasCollision($db, $row, $alias)
                    : null;

                if ($collision !== null) {
                    $branchIds = $this->menuBranchIds($db, (int) $row->id);

                    if (
                        (int) $collision->component_id !== $targetId
                        || (string) $collision->title !== $title
                        || (string) $collision->link !== $link
                        || !$this->isLegacyBreezingFormsMenuBranch($db, $branchIds)
                    ) {
                        $this->log(
                            'Preserved administration menu entry ' . (int) $row->id
                            . " ({$row->alias}): {$alias} is already used by another entry"
                            . ' or the branch contains custom items.',
                            Log::WARNING
                        );

                        continue;
                    }

                    $menu = new Menu($db);

                    if (!$menu->delete((int) $row->id, true)) {
                        throw new \RuntimeException('Legacy menu entry ' . (int) $row->id . ' could not be removed.');
                    }

                    $removedIds = array_merge($removedIds, $branchIds);
                    $this->log(
                        'Removed legacy administration menu entry ' . (int) $row->id
                        . " ({$row->alias}) duplicating {$alias}."
                    );

                    continue;
                }

                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__menu'))
                        ->set($db->quoteName('component_id') . ' = ' . (int) $targetId)
                        ->set($db->quoteName('title') . ' = ' . $db->quote($title))
                        ->set($db->quoteName('alias') . ' = ' . $db->quote($alias))
                        ->set($db->quoteName('path') . ' = ' . $db->quote($path))
                        ->set($db->quoteName('link') . ' = ' . $db->quote($link))
                        ->set($db->quoteName('params') . ' = ' . $db->quote($params))
                        ->where($db->quoteName('id') . ' = ' . (int) $row->id)
                );
                $db->execute();
                $updated += (int) $db->getAffectedRows();
            }

            if ($updated > 0) {
                $this->log(
                    "Normalized {$updated} Joomla administration menu identity row(s) for "
                    . self::TARGET_COMPONENT . '.'
                );
            }
        } catch (\Throwable $e) {
            $this->log('Unable to normalize Joomla administration menu identity: ' . $e->getMessage(), Log::WARNING);
        }
    }

    /**
     * @param \stdClass $row
     * @return ?\stdClass
     */
    private function menuAliasCollision(DatabaseInterface $db, object $row, string $alias): ?object
    {
        $id = (int) $row->id;
        $parentId = (int) $row->parent_id;
        $language = (string) $row->language;

        return $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['component_id', 'title', 'link']))
                ->from($db->quoteName('#__menu'))
                ->where($db->quoteName('client_id') . ' = 1')
                ->where($db->quoteName('parent_id') . ' = :parentId')
                ->where($db->quoteName('alias') . ' = :alias')
                ->where($db->quoteName('language') . ' = :language')
                ->where($db->quoteName('id') . ' <> :id')
                ->bind(':parentId', $parentId, ParameterType::INTEGER)
                ->bind(':alias', $alias)
                ->bind(':language', $language)
                ->bind(':id', $id, ParameterType::INTEGER)
        )->loadObject() ?: null;
    }

    /**
     * A custom child must not be removed with a legacy component menu branch.
     *
     * @param int[] $branchIds
     */
    private function isLegacyBreezingFormsMenuBranch(DatabaseInterface $db, array $branchIds): bool
    {
        $rows = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName(['title', 'link']))
                ->from($db->quoteName('#__menu'))
                ->whereIn($db->quoteName('id'), $branchIds)
        )->loadObjectList() ?: [];

        foreach ($rows as $row) {
            if (
                !str_starts_with((string) $row->title, 'COM_BREEZINGFORMS')
                || !preg_match(
                    '/(?:[?&]|^)option=(?:breezingforms|com_breezingforms(?:ng)?)(?:&|$)/',
                    (string) $row->link
                )
            ) {
                return false;
            }
        }

        return count($rows) === count($branchIds);
    }

    /**
     * @return array<int, int>
     */
    private function menuBranchIds(DatabaseInterface $db, int $rootId): array
    {
        $ids = [$rootId];

        for ($parents = [$rootId]; $parents !== [];) {
            $parents = array_map('intval', $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__menu'))
                    ->whereIn($db->quoteName('parent_id'), $parents)
            )->loadColumn());
            $ids = array_merge($ids, $parents);
        }

        return $ids;
    }

    private function normalizeComponentAssetName(string $legacyElement, string $targetElement): void
    {
        $db = self::getDatabase();

        try {
            $db->setQuery(
                $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__assets'))
                    ->where($db->quoteName('name') . ' = ' . $db->quote($targetElement))
            );
            $targetExists = (int) $db->loadResult() > 0;

            if ($targetExists) {
                return;
            }

            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__assets'))
                    ->set($db->quoteName('name') . ' = ' . $db->quote($targetElement))
                    ->set($db->quoteName('title') . ' = ' . $db->quote('COM_BREEZINGFORMSNG'))
                    ->where($db->quoteName('name') . ' = ' . $db->quote($legacyElement))
            );
            $db->execute();

            if ((int) $db->getAffectedRows() > 0) {
                $this->log("Normalized Joomla asset from {$legacyElement} to {$targetElement}.");
            }
        } catch (\Throwable $e) {
            $this->log("Unable to normalize Joomla asset {$legacyElement}: " . $e->getMessage(), Log::WARNING);
        }
    }

    private function resolveMenuAlias(int $parentId, string $preferredAlias): string
    {
        $db = self::getDatabase();
        $alias = $preferredAlias;
        $suffix = 2;

        while (true) {
            $db->setQuery(
                $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__menu'))
                    ->where($db->quoteName('client_id') . ' = 1')
                    ->where($db->quoteName('parent_id') . ' = ' . (int) $parentId)
                    ->where($db->quoteName('alias') . ' = ' . $db->quote($alias))
            );

            if ((int) $db->loadResult() === 0) {
                return $alias;
            }

            $alias = $preferredAlias . '-' . $suffix;
            $suffix++;
        }
    }

    /**
     * The #__menu root row (id=1) is the anchor every nested-set menu
     * computation below relies on (reading its rgt to compute new lft/rgt
     * values). Rather than guessing at a repair insert for a core Joomla
     * table, just detect a missing/corrupt root and skip the menu-repair
     * routines entirely when it can't be trusted.
     */
    private function ensureAdminMenuRootNodeExists(): bool
    {
        try {
            $db = self::getDatabase();
            $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName(['id', 'lft', 'rgt']))
                    ->from($db->quoteName('#__menu'))
                    ->where($db->quoteName('id') . ' = 1')
            );
            $root = $db->loadAssoc();

            if ($root === null) {
                $this->log(
                    '#__menu root node (id=1) is missing;'
                    . ' skipping admin menu repair to avoid computing invalid nested-set values.',
                    Log::WARNING
                );
                return false;
            }

            if ((int) $root['rgt'] <= (int) $root['lft']) {
                $this->log(
                    '#__menu root node (id=1) has invalid lft/rgt values; skipping admin menu repair.',
                    Log::WARNING
                );
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            $this->log('Unable to verify #__menu root node: ' . $e->getMessage(), Log::WARNING);
            return false;
        }
    }

    private function ensureAdministrationMainMenuEntry(): void
    {
        $db = self::getDatabase();
        $componentId = $this->getComponentExtensionId(self::TARGET_COMPONENT);

        if ($componentId <= 0) {
            $this->log('Cannot ensure BFNG admin menu entry: component row is missing.', Log::WARNING);
            return;
        }

        try {
            $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName(['id', 'alias', 'path']))
                    ->from($db->quoteName('#__menu'))
                    ->where($db->quoteName('client_id') . ' = 1')
                    ->where($db->quoteName('parent_id') . ' = 1')
                    ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                    ->where(
                        '('
                        . $db->quoteName('component_id') . ' = ' . (int) $componentId
                        . ' OR ' . $db->quoteName('link')
                        . ' LIKE ' . $db->quote('index.php?option=' . self::TARGET_COMPONENT . '%')
                        . ')'
                    )
                    ->order($db->quoteName('id') . ' ASC')
            );
            $mainRows = $db->loadAssocList() ?: [];

            if ($mainRows !== []) {
                $mainId = (int) $mainRows[0]['id'];
                $alias = trim((string) ($mainRows[0]['alias'] ?? ''));
                $path = trim((string) ($mainRows[0]['path'] ?? ''));

                if ($alias === '') {
                    $alias = $this->resolveMenuAlias(1, 'breezingformsng');
                }

                if ($path === '') {
                    $path = $alias;
                }

                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__menu'))
                        ->set($db->quoteName('title') . ' = ' . $db->quote('COM_BREEZINGFORMSNG'))
                        ->set($db->quoteName('alias') . ' = ' . $db->quote($alias))
                        ->set($db->quoteName('path') . ' = ' . $db->quote($path))
                        ->set($db->quoteName('link') . ' = ' . $db->quote('index.php?option=' . self::TARGET_COMPONENT))
                        ->set($db->quoteName('type') . ' = ' . $db->quote('component'))
                        ->set($db->quoteName('published') . ' = 1')
                        ->set($db->quoteName('component_id') . ' = ' . (int) $componentId)
                        ->set($db->quoteName('client_id') . ' = 1')
                        ->where($db->quoteName('id') . ' = ' . (int) $mainId)
                );
                $db->execute();
                $this->log('BFNG administration component menu entry checked and updated.');
                return;
            }

            $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName(['id', 'rgt']))
                    ->from($db->quoteName('#__menu'))
                    ->where($db->quoteName('id') . ' = 1')
            );
            $root = $db->loadAssoc() ?: [];
            $rootId = (int) ($root['id'] ?? 1);
            $rootRgt = (int) ($root['rgt'] ?? 0);

            if ($rootRgt <= 0) {
                $this->log('Cannot recreate BFNG admin menu entry: invalid root menu boundary.', Log::WARNING);
                return;
            }

            $alias = $this->resolveMenuAlias($rootId, 'breezingformsng');

            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('rgt') . ' = ' . $db->quoteName('rgt') . ' + 2')
                    ->where($db->quoteName('rgt') . ' >= ' . (int) $rootRgt)
            );
            $db->execute();

            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('lft') . ' = ' . $db->quoteName('lft') . ' + 2')
                    ->where($db->quoteName('lft') . ' > ' . (int) $rootRgt)
            );
            $db->execute();

            $columns = [
                'menutype',
                'title',
                'alias',
                'note',
                'path',
                'link',
                'type',
                'published',
                'parent_id',
                'level',
                'component_id',
                'checked_out',
                'checked_out_time',
                'browserNav',
                'access',
                'img',
                'template_style_id',
                'params',
                'lft',
                'rgt',
                'home',
                'language',
                'client_id',
            ];

            $values = [
                $db->quote('main'),
                $db->quote('COM_BREEZINGFORMSNG'),
                $db->quote($alias),
                $db->quote(''),
                $db->quote($alias),
                $db->quote('index.php?option=' . self::TARGET_COMPONENT),
                $db->quote('component'),
                1,
                $rootId,
                1,
                $componentId,
                0,
                'NULL',
                0,
                1,
                $db->quote('class:component'),
                0,
                $db->quote(''),
                $rootRgt,
                $rootRgt + 1,
                0,
                $db->quote('*'),
                1,
            ];

            $db->setQuery(
                $db->createQuery()
                    ->insert($db->quoteName('#__menu'))
                    ->columns($db->quoteName($columns))
                    ->values(implode(', ', $values))
            );
            $db->execute();

            $this->log('BFNG administration component menu entry recreated.');
        } catch (\Throwable $e) {
            $this->log('Unable to ensure BFNG administration menu entry: ' . $e->getMessage(), Log::WARNING);
        }
    }

    /** Forms, scripts and pieces without a category are filed by package: see CategoryFiler. */
    /** Preserve existing public forms while allowing categories and forms to restrict submissions. */
    private function setFormAccessDefaults(): void
    {
        $asset = new \Joomla\CMS\Table\Asset(self::getDatabase());
        if (!$asset->loadByName(self::TARGET_COMPONENT)) {
            throw new \RuntimeException('The BreezingForms component asset is missing.');
        }
        $rules = json_decode((string) $asset->rules, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($rules)) {
            $rules = [];
        }
        if (!isset($rules['breezingformsng.upload']) && !isset($rules['breezingformsng.pay'])) {
            $rules['breezingformsng.upload'] = [1 => true];
            $rules['breezingformsng.pay'] = [1 => true];
            $asset->rules = json_encode($rules, JSON_THROW_ON_ERROR);
            if (!$asset->check() || !$asset->store()) {
                throw new \RuntimeException('Unable to initialise frontend submission permissions.');
            }
        }
    }

    private function migratePackagesToCategories(): void
    {
        try {
            /** @psalm-suppress MissingFile The installer resolves this path from JPATH_ADMINISTRATOR at runtime. */
            require_once JPATH_ADMINISTRATOR . '/components/' . self::TARGET_COMPONENT
                . '/src/Service/Categories/CategoryFiler.php';
            // Names are stored: take the administrator language of the site, not the one of the installer (en-GB in CLI).
            $language = Factory::getContainer()->get(\Joomla\CMS\Language\LanguageFactoryInterface::class)
                ->createLanguage((string) \Joomla\CMS\Component\ComponentHelper::getParams('com_languages')
                    ->get('administrator', 'en-GB'));
            // The strings of the version being installed are not loaded yet: without this the key would be stored.
            $language->load(self::TARGET_COMPONENT, JPATH_ADMINISTRATOR, null, true)
                || $language->load(self::TARGET_COMPONENT, JPATH_ADMINISTRATOR . '/components/' . self::TARGET_COMPONENT);
            (new \Vcmb\Component\BreezingformsNG\Administrator\Service\Categories\CategoryFiler(self::getDatabase()))
                ->fileByPackage(
                    $language->_('COM_BREEZINGFORMSNG_UNCATEGORISED'),
                    $language->_('COM_BREEZINGFORMSNG_STANDARD_LIBRARY_CATEGORY')
                );
        } catch (\Throwable $e) {
            $this->log('Unable to file the items under categories: ' . $e->getMessage(), Log::WARNING);
        }
    }

    private function ensureAdministrationSubmenuEntries(): void
    {
        $db = self::getDatabase();
        $componentId = $this->getComponentExtensionId(self::TARGET_COMPONENT);

        if ($componentId <= 0) {
            $this->log('Cannot ensure BFNG admin submenu entries: component row is missing.', Log::WARNING);
            return;
        }

        try {
            $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName(['id', 'alias', 'path']))
                    ->from($db->quoteName('#__menu'))
                    ->where($db->quoteName('client_id') . ' = 1')
                    ->where($db->quoteName('parent_id') . ' = 1')
                    ->where($db->quoteName('link') . ' = ' . $db->quote('index.php?option=' . self::TARGET_COMPONENT))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                    ->order($db->quoteName('id') . ' ASC')
            );
            $parent = $db->loadAssoc() ?: [];
            $parentId = (int) ($parent['id'] ?? 0);

            if ($parentId <= 0) {
                $this->log('Cannot ensure BFNG admin submenu entries: parent menu entry is missing.', Log::WARNING);
                return;
            }

            $parentPath = trim((string) ($parent['path'] ?? ''));

            if ($parentPath === '') {
                $parentPath = trim((string) ($parent['alias'] ?? 'breezingformsng'));
            }

            $items = [
                ['COM_BREEZINGFORMSNG_MANAGE_RECORDS', 'breezingformsng-records', 'view=records', []],
                [
                    'COM_BREEZINGFORMSNG_MANAGE_FORMS',
                    'breezingformsng-forms',
                    'view=forms',
                    [
                        'menu-quicktask' => 'index.php?option=' . self::TARGET_COMPONENT . '&task=forms.edit',
                        'menu-quicktask-title' => 'COM_BREEZINGFORMSNG_MENUS_NEW_FORM',
                        'menu-quicktask-icon' => 'plus',
                    ],
                ],
                [
                    'COM_BREEZINGFORMSNG_LIST_CATEGORIES',
                    'breezingformsng-categories',
                    'index.php?option=com_categories&view=categories&extension=' . self::TARGET_COMPONENT,
                    [
                        'menu-quicktask' => 'index.php?option=com_categories&task=category.add&extension=' . self::TARGET_COMPONENT,
                        'menu-quicktask-title' => 'COM_BREEZINGFORMSNG_MENUS_NEW_CATEGORY',
                        'menu-quicktask-icon' => 'plus',
                    ],
                ],
                [
                    'COM_BREEZINGFORMSNG_CONFIGURATION',
                    'breezingformsng-configuration',
                    'view=dashboard',
                    [],
                ],
            ];

            $checked = 0;

            foreach ($items as [$title, $alias, $route, $params]) {
                $link = str_starts_with($route, 'index.php?')
                    ? $route
                    : 'index.php?option=' . self::TARGET_COMPONENT . '&' . $route;

                $db->setQuery(
                    $db->createQuery()
                        ->select($db->quoteName('id'))
                        ->from($db->quoteName('#__menu'))
                        ->where($db->quoteName('client_id') . ' = 1')
                        ->where(
                            '('
                            . $db->quoteName('link') . ' = ' . $db->quote($link)
                            . ' OR ' . $db->quoteName('title') . ' = ' . $db->quote($title)
                            . ')'
                        )
                        ->order($db->quoteName('id') . ' ASC')
                );
                $menuId = (int) $db->loadResult();

                $menu = new Menu($db);

                if ($menuId > 0) {
                    $menu->load($menuId);
                }

                $menu->setLocation($parentId, 'last-child');

                $data = [
                    'menutype' => 'main',
                    'title' => $title,
                    'alias' => $alias,
                    'note' => '',
                    'path' => $parentPath . '/' . $alias,
                    'link' => $link,
                    'type' => 'component',
                    'published' => 1,
                    'parent_id' => $parentId,
                    'level' => 2,
                    'component_id' => $componentId,
                    'checked_out' => 0,
                    'checked_out_time' => null,
                    'browserNav' => 0,
                    'access' => 1,
                    'img' => 'class:component',
                    'template_style_id' => 0,
                    'params' => $params,
                    'home' => 0,
                    'language' => '*',
                    'client_id' => 1,
                ];

                if (!$menu->bind($data) || !$menu->check() || !$menu->store()) {
                    $this->log('Unable to ensure BFNG admin submenu entry ' . $title . '.', Log::WARNING);
                    continue;
                }

                $checked++;
            }

            $query = $db->createQuery()
                ->delete($db->quoteName('#__menu'))
                ->where($db->quoteName('client_id') . ' = 1')
                ->where(
                    $db->quoteName('alias')
                    . ' IN ('
                    . $db->quote('breezingformsng-import-export')
                    . ', '
                    . $db->quote('breezingformsng-packages')
                    . ', '
                    . $db->quote('breezingformsng-about')
                    . ')'
                );
            $db->setQuery($query)->execute();

            // Scripts, Pieces and Integrator moved to the dashboard: drop the entries (and their "+") of earlier versions.
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName('#__menu'))
                    ->where($db->quoteName('client_id') . ' = 1')
                    ->where($db->quoteName('parent_id') . ' = ' . $parentId)
                    ->where(
                        $db->quoteName('alias')
                        . ' IN ('
                        . $db->quote('breezingformsng-scripts')
                        . ', '
                        . $db->quote('breezingformsng-pieces')
                        . ', '
                        . $db->quote('breezingformsng-integrator')
                        . ')'
                    )
            )->execute();

            $this->log('BFNG administration submenu entries checked: ' . $checked . ' item(s).');
        } catch (\Throwable $e) {
            $this->log('Unable to ensure BFNG administration submenu entries: ' . $e->getMessage(), Log::WARNING);
        }
    }

    private function migrateLegacyBreezingFormsName(): void
    {
        if ($this->getComponentExtensionId(self::TARGET_COMPONENT) > 0) {
            $this->normalizeJoomlaComponentReferences();
            return;
        }

        $db = self::getDatabase();

        foreach (['com_breezingforms', 'breezingforms'] as $legacyElement) {
            $legacyId = $this->getComponentExtensionId($legacyElement);

            if ($legacyId <= 0) {
                continue;
            }

            try {
                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('element') . ' = ' . $db->quote(self::TARGET_COMPONENT))
                        ->set($db->quoteName('name') . ' = ' . $db->quote(self::TARGET_COMPONENT))
                        ->where($db->quoteName('extension_id') . ' = ' . (int) $legacyId)
                );
                $db->execute();
                $this->log(
                    "Migrated legacy BreezingForms extension row from {$legacyElement} to "
                    . self::TARGET_COMPONENT . '.'
                );
            } catch (\Throwable $e) {
                $this->log(
                    "Unable to migrate legacy BreezingForms extension row {$legacyElement}: " . $e->getMessage(),
                    Log::WARNING
                );
                continue;
            }

            $this->normalizeComponentAssetName($legacyElement, self::TARGET_COMPONENT);
            $this->normalizeJoomlaComponentReferences();
            return;
        }
    }

    private function deduplicateBreezingFormsComponentRows(): void
    {
        $db = self::getDatabase();

        try {
            $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName(['extension_id', 'enabled', 'manifest_cache', 'params']))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                    ->where($db->quoteName('element') . ' = ' . $db->quote(self::TARGET_COMPONENT))
                    ->where($db->quoteName('client_id') . ' = 1')
                    ->order($db->quoteName('extension_id') . ' DESC')
            );
            $rows = $db->loadAssocList() ?: [];
        } catch (\Throwable $e) {
            $this->log('Unable to inspect BreezingForms component extension rows: ' . $e->getMessage(), Log::WARNING);
            return;
        }

        if (count($rows) <= 1) {
            return;
        }

        $ids = array_values(array_filter(
            array_map(static fn(array $row): int => (int) ($row['extension_id'] ?? 0), $rows),
            static fn(int $id): bool => $id > 0
        ));

        if (count($ids) <= 1) {
            return;
        }

        $menuRefs = array_fill_keys($ids, 0);

        try {
            $db->setQuery(
                $db->createQuery()
                    ->select([$db->quoteName('component_id'), 'COUNT(1) AS refs'])
                    ->from($db->quoteName('#__menu'))
                    ->where($db->quoteName('client_id') . ' = 1')
                    ->where($db->quoteName('component_id') . ' IN (' . implode(',', $ids) . ')')
                    ->group($db->quoteName('component_id'))
            );
            foreach (($db->loadAssocList() ?: []) as $row) {
                $componentId = (int) ($row['component_id'] ?? 0);
                if ($componentId > 0) {
                    $menuRefs[$componentId] = (int) ($row['refs'] ?? 0);
                }
            }
        } catch (\Throwable $e) {
            $this->log('Unable to inspect BreezingForms menu references: ' . $e->getMessage(), Log::WARNING);
        }

        $keepId = 0;
        $bestScore = [-1, -1, -1, -1, -1];
        $configurationRow = [];
        $bestConfigurationScore = [-1, -1, -1, -1];

        foreach ($rows as $row) {
            $id = (int) ($row['extension_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }

            $manifest = json_decode((string) ($row['manifest_cache'] ?? ''), true);
            $isNg = is_array($manifest)
                && stripos(
                    (is_string($manifest['authorUrl'] ?? null) ? $manifest['authorUrl'] : '') . ' '
                    . (is_string($manifest['name'] ?? null) ? $manifest['name'] : ''),
                    'breezingforms-ng'
                ) !== false ? 1 : 0;
            $enabled = (int) ($row['enabled'] ?? 0);
            $refs = (int) ($menuRefs[$id] ?? 0);
            $configurationScore = [$isNg, $enabled, $refs, $id];
            if ($configurationRow === [] || $configurationScore > $bestConfigurationScore) {
                $configurationRow = $row;
                $bestConfigurationScore = $configurationScore;
            }

            // Preflight can rename the legacy row after Joomla has already
            // selected an install route. Keep the new row Joomla just stored,
            // including its manifest, namespace and schema registration.
            $isIncoming = $this->incomingPackageVersion !== ''
                && is_array($manifest)
                && ($manifest['version'] ?? '') === $this->incomingPackageVersion ? 1 : 0;
            $score = [$isIncoming, $isNg, $enabled, $refs, $id];

            if ($keepId === 0 || $score > $bestScore) {
                $keepId = $id;
                $bestScore = $score;
            }
        }

        if ($keepId <= 0) {
            return;
        }

        if ((int) ($configurationRow['extension_id'] ?? 0) !== $keepId) {
            foreach ($rows as $row) {
                if ((int) ($row['extension_id'] ?? 0) !== $keepId) {
                    continue;
                }

                $currentParams = json_decode((string) ($row['params'] ?? ''), true);
                $preservedParams = json_decode((string) ($configurationRow['params'] ?? ''), true);
                $params = json_encode(array_replace(
                    is_array($currentParams) ? $currentParams : [],
                    is_array($preservedParams) ? $preservedParams : []
                ), JSON_THROW_ON_ERROR);

                try {
                    $db->setQuery(
                        $db->createQuery()
                            ->update($db->quoteName('#__extensions'))
                            ->set($db->quoteName('params') . ' = :params')
                            ->where($db->quoteName('extension_id') . ' = :extensionId')
                            ->bind(':params', $params)
                            ->bind(':extensionId', $keepId, ParameterType::INTEGER)
                    )->execute();
                } catch (\Throwable $e) {
                    $this->log(
                        'Unable to preserve BreezingForms component parameters: ' . $e->getMessage(),
                        Log::ERROR
                    );
                    return;
                }

                break;
            }
        }

        $removeIds = array_values(array_filter($ids, static fn(int $id): bool => $id !== $keepId));
        if ($removeIds === []) {
            return;
        }

        try {
            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('component_id') . ' = ' . (int) $keepId)
                    ->where($db->quoteName('component_id') . ' IN (' . implode(',', $removeIds) . ')')
            );
            $db->execute();
        } catch (\Throwable $e) {
            $this->log(
                'Unable to remap BreezingForms menu entries to BFNG component row: ' . $e->getMessage(),
                Log::WARNING
            );
        }

        $this->cleanupExtensionReferences($removeIds);

        try {
            $db->setQuery(
                $db->createQuery()
                    ->delete($db->quoteName('#__extensions'))
                    ->where($db->quoteName('extension_id') . ' IN (' . implode(',', $removeIds) . ')')
            );
            $db->execute();
            $this->log(
                'Deduplicated BreezingForms component rows: kept extension_id ' . $keepId
                . ', removed ' . count($removeIds) . ' stale row(s).'
            );
        } catch (\Throwable $e) {
            $this->log(
                'Unable to remove stale BreezingForms component extension rows: ' . $e->getMessage(),
                Log::WARNING
            );
        }
    }

    private function removeLegacyBreezingFormsComponentRows(): void
    {
        $db = self::getDatabase();
        $targetId = $this->getComponentExtensionId(self::TARGET_COMPONENT);

        if ($targetId <= 0) {
            $this->log('BFNG component row not found; legacy BreezingForms cleanup skipped.', Log::WARNING);
            return;
        }

        foreach (['breezingforms', 'com_breezingforms'] as $legacyElement) {
            $legacyId = $this->getComponentExtensionId($legacyElement);

            if ($legacyId <= 0) {
                continue;
            }

            try {
                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__menu'))
                        ->set($db->quoteName('component_id') . ' = ' . (int) $targetId)
                        ->set(
                            $db->quoteName('link') . ' = REPLACE(' . $db->quoteName('link')
                            . ', ' . $db->quote('option=' . $legacyElement)
                            . ', ' . $db->quote('option=' . self::TARGET_COMPONENT) . ')'
                        )
                        ->where($db->quoteName('component_id') . ' = ' . (int) $legacyId)
                );
                $db->execute();
            } catch (\Throwable $e) {
                $this->log(
                    "Unable to remap legacy BreezingForms menus for {$legacyElement}: " . $e->getMessage(),
                    Log::WARNING
                );
            }

            $this->cleanupExtensionReferences([$legacyId]);

            try {
                $db->setQuery(
                    $db->createQuery()
                        ->delete($db->quoteName('#__extensions'))
                        ->where($db->quoteName('extension_id') . ' = ' . (int) $legacyId)
                );
                $db->execute();
                $this->log("Legacy BreezingForms component row removed safely: {$legacyElement} (id {$legacyId}).");
            } catch (\Throwable $e) {
                $this->log(
                    "Unable to remove legacy BreezingForms component row {$legacyElement}: " . $e->getMessage(),
                    Log::WARNING
                );
            }
        }
    }

    private function removeLegacyBreezingFormsComponentDirectories(): void
    {
        $directories = [
            JPATH_ADMINISTRATOR . '/components/com_breezingforms',
            JPATH_SITE . '/components/com_breezingforms',
            JPATH_SITE . '/media/com_breezingforms',
            JPATH_ROOT . '/api/components/com_breezingforms',
        ];

        foreach ($directories as $directory) {
            if (!Folder::exists($directory)) {
                continue;
            }

            try {
                if (Folder::delete($directory)) {
                    $this->log('Removed legacy BreezingForms directory: ' . $directory);
                }
            } catch (\Throwable $e) {
                $this->log(
                    'Unable to remove legacy BreezingForms directory ' . $directory . ': ' . $e->getMessage(),
                    Log::WARNING
                );
            }
        }
    }

    private function migrateStaleMenuLinks(): void
    {
        $db = self::getDatabase();

        $replacements = [
            'index.php?option=' . self::TARGET_COMPONENT . '&act=about'
                => 'index.php?option=' . self::TARGET_COMPONENT . '&task=dashboard.display&view=dashboard',
            'index.php?option=' . self::TARGET_COMPONENT . '&task=integrate.display&view=integrate'
                => 'index.php?option=' . self::TARGET_COMPONENT . '&view=integrator',
            'index.php?option=' . self::TARGET_COMPONENT . '&act=integrate'
                => 'index.php?option=' . self::TARGET_COMPONENT . '&view=integrator',
            'index.php?option=' . self::TARGET_COMPONENT . '&act=managerecs'
                => 'index.php?option=' . self::TARGET_COMPONENT . '&view=records',
            'index.php?option=' . self::TARGET_COMPONENT . '&act=manageforms'
                => 'index.php?option=' . self::TARGET_COMPONENT . '&view=forms',
        ];

        foreach ($replacements as $oldLink => $newLink) {
            try {
                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__menu'))
                        ->set($db->quoteName('link') . ' = ' . $db->quote($newLink))
                        ->where($db->quoteName('client_id') . ' = 1')
                        ->where($db->quoteName('link') . ' = ' . $db->quote($oldLink))
                );
                $db->execute();
                $updated = (int) $db->getAffectedRows();

                if ($updated > 0) {
                    $this->log("[OK] Migrated {$updated} menu link(s): {$oldLink} → {$newLink}");
                }
            } catch (\Throwable $e) {
                $this->log("Unable to migrate menu link {$oldLink}: " . $e->getMessage(), Log::WARNING);
            }
        }
    }

    /**
     * The menu sync created administrator entries with an act=run link, which
     * no route renders any more: they opened an empty page. Children go first,
     * and an entry added by hand under one of them moves up instead of going.
     */
    private function removeAdminRunMenuEntries(): void
    {
        $db = self::getDatabase();
        $linkPattern = 'index.php?option=' . self::TARGET_COMPONENT . '&act=run%';

        try {
            $query = $db->createQuery()
                ->select($db->quoteName(['id', 'title', 'link']))
                ->from($db->quoteName('#__menu'))
                ->where($db->quoteName('client_id') . ' = 1')
                ->where($db->quoteName('link') . ' LIKE :linkPattern')
                ->order($db->quoteName('lft') . ' DESC')
                ->bind(':linkPattern', $linkPattern);
            $rows = $db->setQuery($query)->loadObjectList() ?: [];

            foreach ($rows as $row) {
                $menu = new Menu($db);

                if (!$menu->delete((int) $row->id, false)) {
                    throw new \RuntimeException('Menu entry ' . (int) $row->id . ' could not be removed.');
                }

                $this->log("[OK] Removed administrator menu entry {$row->id} ({$row->title}): {$row->link}");
            }
        } catch (\Throwable $e) {
            $this->log('Unable to remove act=run administrator menu entries: ' . $e->getMessage(), Log::WARNING);
        }
    }

    /**
     * The form's run-mode option is gone, so a form saved as "Backend only" (1)
     * would stay off the site with no setting to change it. It stays off the
     * site as an unpublished form, which the administrator can publish. Other
     * values already show on the site and are left as they are.
     */
    private function retireBackendOnlyForms(): void
    {
        $db = self::getDatabase();

        try {
            $query = $db->createQuery()
                ->select($db->quoteName(['id', 'name', 'published']))
                ->from($db->quoteName('#__facileforms_forms'))
                ->where($db->quoteName('runmode') . ' = 1');
            $forms = $db->setQuery($query)->loadObjectList() ?: [];

            foreach ($forms as $form) {
                $formId = (int) $form->id;
                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__facileforms_forms'))
                        ->set($db->quoteName('published') . ' = 0')
                        ->set($db->quoteName('runmode') . ' = 0')
                        ->where($db->quoteName('id') . ' = :id')
                        ->bind(':id', $formId, ParameterType::INTEGER)
                )->execute();
                // Enough to restore the row by hand: runmode 1 and this published value.
                $this->log(
                    "[WARNING] Form {$formId} ({$form->name}) was saved as \"Backend only\": it is now unpublished"
                    . " (published was {$form->published}). Publish it to show it on the site.",
                    Log::WARNING
                );
            }
        } catch (\Throwable $e) {
            $this->log('Unable to retire backend-only forms: ' . $e->getMessage(), Log::WARNING);
        }
    }

    /**
     * PDF generation now uses the native tc-lib-pdf API. Customisations
     * written for the former TCPDF API are not executed safely anymore, so
     * list them for the administrator instead of letting the next form
     * submission fail.
     */
    private function reportLegacyPdfCustomisations(): void
    {
        $templateDirectory = JPATH_SITE . '/media/breezingforms/pdftpl';
        $documentMethods = $this->pdfDocumentMethods();
        $legacyTemplates = [];
        $ignoredTemplates = [];

        foreach (glob($templateDirectory . '/*.php') ?: [] as $path) {
            $name = basename($path);

            if (isset(self::STOCK_GENERIC_PDF_TEMPLATES[$name])) {
                // Unmodified copies are deleted; customised ones are kept for
                // the administrator to move to a supported template.
                $source = rtrim(str_replace("\r\n", "\n", (string) file_get_contents($path)));
                if (in_array(hash('sha256', $source), self::STOCK_GENERIC_PDF_TEMPLATES[$name], true)) {
                    // A read-only media folder must not abort the update:
                    // the template is then reported like a customised one.
                    try {
                        File::delete($path);
                        $this->log('Unmodified generic PDF template removed: ' . $name);
                        continue;
                    } catch (FilesystemException $e) {
                        $this->log(
                            'Unable to remove unmodified generic PDF template ' . $name . ': ' . $e->getMessage(),
                            Log::WARNING
                        );
                    }
                }

                $ignoredTemplates[] = $name;
                continue;
            }

            if ($documentMethods === null) {
                continue;
            }

            // Header and footer templates run inside the document; body
            // templates run inside the exporter and receive it as $pdf.
            $missing = self::undefinedPdfTemplateCalls(
                (string) file_get_contents($path),
                $documentMethods,
                preg_match('/_(?:header|footer)(?:_pdf)?\.php$/', $name) === 1
            );
            if ($missing !== []) {
                $legacyTemplates[] = $name . ' (' . implode(', ', $missing) . ')';
            }
        }

        $legacyFonts = array_map('basename', glob($templateDirectory . '/fonts/*.php') ?: []);

        $warnings = [
            [
                $legacyTemplates,
                'COM_BREEZINGFORMSNG_INSTALLER_WARNING_PDF_LEGACY_TEMPLATES',
                'These PDF templates still call the former TCPDF API and will fail when a PDF is generated. '
                    . 'Adapt them to tc-lib-pdf (page numbers are available in the pdfPageNumber and '
                    . 'pdfPageCount variables): %s',
            ],
            [
                $ignoredTemplates,
                'COM_BREEZINGFORMSNG_INSTALLER_WARNING_PDF_IGNORED_TEMPLATES',
                'These generic PDF templates in media/breezingforms/pdftpl are no longer used and can be '
                    . 'deleted. Move any customisation to a form-specific template, or to '
                    . 'export_custom_header_pdf.php or export_custom_footer_pdf.php for exports: %s',
            ],
            [
                $legacyFonts,
                'COM_BREEZINGFORMSNG_INSTALLER_WARNING_PDF_LEGACY_FONTS',
                'These TCPDF font definitions in media/breezingforms/pdftpl/fonts are no longer loaded and '
                    . 'Verdana is used instead. Provide the fonts as TTF files: %s',
            ],
            [
                $this->findStoredCodeUsingBfpdf(),
                'COM_BREEZINGFORMSNG_INSTALLER_WARNING_PDF_BFPDF_CODE',
                'This stored code uses BFPDF, which now relies on tc-lib-pdf. BFPDF keeps AddPage(), '
                    . 'SetFont(), writeHTML(), writeHTMLCell(), lastPage(), Output(); calls to the other '
                    . 'former TCPDF methods must be adapted: %s',
            ],
        ];

        foreach ($warnings as [$items, $key, $fallback]) {
            if ($items === []) {
                continue;
            }

            sort($items);
            $list = implode(', ', array_map(
                static fn (string $item): string => htmlspecialchars($item, ENT_QUOTES, 'UTF-8'),
                $items
            ));
            $this->log($this->installerText($key, $fallback, $list), Log::WARNING);
        }
    }

    /** @return list<string> */
    private function findStoredCodeUsingBfpdf(): array
    {
        $db = self::getDatabase();
        $tables = $db->getTableList();
        $prefix = $db->getPrefix();
        $sources = [
            'facileforms_forms' => [
                'script1code',
                'script2code',
                'piece1code',
                'piece2code',
                'piece3code',
                'piece4code',
            ],
            'facileforms_elements' => ['script1code', 'script2code', 'script3code'],
            'facileforms_scripts' => ['code'],
            'facileforms_pieces' => ['code'],
        ];
        $found = [];

        foreach ($sources as $table => $columns) {
            if (!in_array($prefix . $table, $tables, true)) {
                continue;
            }

            $query = $db->createQuery()
                ->select($db->quoteName(['id', 'name']))
                ->from($db->quoteName('#__' . $table))
                ->where(
                    array_map(
                        static fn (string $column): string => $db->quoteName($column) . ' LIKE '
                            . $db->quote('%BFPDF%'),
                        $columns
                    ),
                    'OR'
                );

            foreach ($db->setQuery($query)->loadObjectList() as $row) {
                $found[] = $table . ' #' . (int) $row->id . ' (' . $row->name . ')';
            }
        }

        return $found;
    }

    /**
     * Methods of the installed PdfDocument, which PDF templates reach through
     * $this and $pdf; null when the class cannot be loaded.
     *
     * @return list<string>|null
     */
    private function pdfDocumentMethods(): ?array
    {
        $namespace = 'Vcmb\\Component\\BreezingformsNG\\Administrator\\';
        $class = $namespace . 'Service\\PdfDocument';
        $component = JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/';

        try {
            // Never redeclare a class already loaded in this request.
            if (!class_exists($namespace . 'Helper\\VendorHelper', false)) {
                require_once $component . 'Helper/VendorHelper.php';
            }
            if (!class_exists($class, false)) {
                require_once $component . 'Service/PdfDocument.php';
            }

            return array_map(
                static fn (\ReflectionMethod $method): string => $method->getName(),
                (new \ReflectionClass($class))->getMethods()
            );
        } catch (\Throwable $e) {
            $this->log('Unable to check the PDF templates: ' . $e->getMessage(), Log::WARNING);

            return null;
        }
    }

    /**
     * Methods a PDF template calls on the document that it does not provide:
     * through $pdf, and through $this when the template runs inside the
     * document. PHP method names are case-insensitive.
     *
     * @param list<string> $documentMethods
     *
     * @return list<string>
     */
    private static function undefinedPdfTemplateCalls(
        string $source,
        array $documentMethods,
        bool $insideDocument
    ): array {
        $receiver = $insideDocument ? '(?:this|pdf)' : 'pdf';
        preg_match_all('/\$' . $receiver . '\s*->\s*(\w+)\s*\(/', $source, $calls);
        $known = array_flip(array_map('strtolower', $documentMethods));
        $missing = [];

        foreach ($calls[1] as $method) {
            $key = strtolower($method);
            if (!isset($known[$key])) {
                $missing[$key] ??= $method;
            }
        }

        return array_values($missing);
    }

    private function cleanupLegacyBreezingFormsAfterInstall(): void
    {
        $this->normalizeJoomlaComponentReferences();

        if ($this->ensureAdminMenuRootNodeExists()) {
            // Before the main entry is ensured: a level 1 act=run row would be
            // taken for it and rewritten.
            $this->removeAdminRunMenuEntries();
            $this->ensureAdministrationMainMenuEntry();
            $this->migrateStaleMenuLinks();
            $this->ensureAdministrationSubmenuEntries();
        }
        $this->deduplicateBreezingFormsComponentRows();
        $this->removeLegacyBreezingFormsComponentRows();
        $this->removeLegacyBreezingFormsComponentDirectories();
        $this->removeObsoleteSystemPlugin();
        $this->removeObsoleteComponentFiles();
        $this->removeObsoleteCaptchaLibrary();
        $this->migrateLegacyThemeMedia();
        $this->log(
            'Legacy BreezingForms component cleanup completed in safe mode; uninstall hooks intentionally skipped.'
        );
    }

    /**
     * Remove the CAPTCHA library of earlier versions, Securimage, replaced by gregwar/captcha: exactly its own
     * folder under the component's vendor directory, and the folder of its publisher once nothing else is in it.
     */
    private function removeObsoleteCaptchaLibrary(): void
    {
        $directory = JPATH_ADMINISTRATOR
            . '/components/com_breezingformsng/vendor/bgli100/securimage';

        if (!is_link($directory) && !Folder::exists($directory)) {
            return;
        }

        try {
            // Remove a deployment symlink itself, never the directory it targets.
            $deleted = is_link($directory) ? File::delete($directory) : Folder::delete($directory);

            if (!$deleted) {
                $this->log(Text::sprintf('JLIB_FILESYSTEM_ERROR_FOLDER_DELETE', $directory), Log::ERROR);
                return;
            }

            $publisher = dirname($directory);

            if (!is_link($publisher) && is_dir($publisher) && scandir($publisher) === ['.', '..']) {
                @rmdir($publisher);
            }

            $this->log('Removed the obsolete CAPTCHA library (Securimage).');
        } catch (FilesystemException | \UnexpectedValueException $e) {
            $this->log(
                $e->getMessage(),
                Log::ERROR
            );
        }
    }

    /**
     * Themes moved from media/breezingforms to media/com_breezingformsng. The
     * shipped themes of the old location are renamed to <name>-old; any other
     * theme folder (a customer's own theme) is moved. Nothing is deleted.
     */
    private function migrateLegacyThemeMedia(): void
    {
        $legacyRoot = JPATH_SITE . '/media/breezingforms';
        $newRoot = JPATH_SITE . '/media/com_breezingformsng';
        $shipped = [
            'themes' => ['aqua', 'breeze', 'default', 'glossy_blue', 'glossy_gray', 'qmtheme', 'vcmb_j5', 'vcmb_j5b', 'vcmb_j6'],
            'themes-bootstrap5' => ['vcmb_j5b'],
        ];

        foreach ($shipped as $group => $names) {
            $source = $legacyRoot . '/' . $group;

            if (is_link($source) || !is_dir($source)) {
                continue;
            }

            foreach (scandir($source) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $path = $source . '/' . $entry;

                try {
                    // Already set aside by an earlier installation.
                    if (str_ends_with($entry, '-old')) {
                        continue;
                    }

                    if (in_array($entry, $names, true)) {
                        // Same files as the shipped theme: nothing to set aside.
                        if ($this->sameDirectoryContent($path, $newRoot . '/' . $group . '/' . $entry)) {
                            continue;
                        }

                        $aside = $path . '-old';

                        if (file_exists($aside) || is_link($aside)) {
                            $this->log('Shipped theme kept in its old location, ' . $aside . ' already exists: ' . $path, Log::WARNING);
                            continue;
                        }

                        if (!@rename($path, $aside)) {
                            $this->log('Unable to rename the obsolete theme: ' . $path, Log::ERROR);
                            continue;
                        }

                        $this->log('Obsolete theme renamed: ' . $path . ' -> ' . $aside);
                        continue;
                    }

                    if (is_link($path) || !is_dir($path)) {
                        continue;
                    }

                    $target = $newRoot . '/' . $group . '/' . $entry;

                    if (file_exists($target)) {
                        $this->log('Custom theme kept in its old location, the new one already exists: ' . $path, Log::WARNING);
                        continue;
                    }

                    if (!Folder::create($newRoot . '/' . $group) || !@rename($path, $target)) {
                        $this->log(Text::sprintf('JLIB_FILESYSTEM_ERROR_FOLDER_DELETE', $path), Log::ERROR);
                        continue;
                    }

                    $this->log('Custom theme moved: ' . $path . ' -> ' . $target);
                } catch (FilesystemException | \UnexpectedValueException $e) {
                    $this->log($e->getMessage(), Log::ERROR);
                }
            }
        }
    }

    /**
     * True when both folders hold the same files with the same contents.
     */
    private function sameDirectoryContent(string $first, string $second): bool
    {
        if (!is_dir($first) || !is_dir($second)) {
            return false;
        }

        $list = static function (string $root): array {
            $files = [];
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );

            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $files[substr($file->getPathname(), \strlen($root))] = hash_file('sha256', $file->getPathname());
                }
            }

            ksort($files);

            return $files;
        };

        try {
            return $list($first) === $list($second);
        } catch (\UnexpectedValueException) {
            return false;
        }
    }

    private function removeObsoleteSystemPlugin(): void
    {
        $db = self::getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('sysbreezingforms'));
        $extensionId = (int) $db->setQuery($query)->loadResult();

        if ($extensionId > 0) {
            $installer = new Installer();
            $installer->setDatabase($db);
            $installer->uninstall('plugin', $extensionId);
            $this->log('Obsolete sysbreezingforms plugin removed.');
        }
    }

    /**
     * Files shipped by earlier NG releases and replaced since; Joomla does
     * not delete removed package files on update.
     */
    private function removeObsoleteComponentFiles(): void
    {
        $obsolete = [
            JPATH_SITE . '/components/com_breezingformsng/router.php',
            JPATH_SITE . '/components/com_breezingformsng/facileforms.xml.php',
            JPATH_SITE . '/components/com_breezingformsng/legacy/processor/bfProcessorUploads.php',
            JPATH_SITE . '/components/com_breezingformsng/legacy/processor/bfProcessorCodeTools.php',
            JPATH_SITE . '/components/com_breezingformsng/legacy/processor/bfProcessorScripting.php',
            JPATH_SITE . '/components/com_breezingformsng/legacy/processor/bfProcessorExports.php',
            JPATH_SITE . '/components/com_breezingformsng/legacy/processor/bfProcessorNotifications.php',
            JPATH_SITE . '/components/com_breezingformsng/legacy/processor/bfProcessorSubmission.php',
            JPATH_SITE . '/components/com_breezingformsng/legacy/processor/bfProcessorRendering.php',
            JPATH_SITE . '/components/com_breezingformsng/legacy/Conf.php',
            JPATH_SITE . '/components/com_breezingformsng/legacy/tables.php',
            JPATH_SITE . '/components/com_breezingformsng/legacy/functions.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Table/RuntimeTables.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Integration/DropboxUploader.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/crosstec/classes/BFFactory.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/crosstec/classes/BFIntegrate.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/crosstec/classes/BFJoomlaConfig.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/crosstec/classes/BFPDF.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/crosstec/classes/BFRequest.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/crosstec/classes/BFText.php',
            JPATH_SITE . '/media/com_breezingformsng/images/site/captcha/securimage_show.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/images/captcha/securimage_show.php',
            // This generic Joomla 3 PDF template is superseded by the
            // packaged administrator template. Keep user-specific templates.
            JPATH_SITE . '/media/breezingforms/pdftpl/export_pdf.php',
            JPATH_SITE . '/media/breezingforms/pdftpl/pdf_attachment.php',
            JPATH_SITE . '/media/breezingforms/downloadtpl/download.php',
            JPATH_SITE . '/media/breezingforms/downloadtpl/sofort_download.php',
            JPATH_SITE . '/media/breezingforms/downloadtpl/sofort_success.php',
            // Sofort was discontinued by Klarna and removed from the component.
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Callback/SofortCallback.php',
            JPATH_SITE . '/components/com_breezingformsng/downloadtpl/sofort_download.php',
            JPATH_SITE . '/components/com_breezingformsng/downloadtpl/sofort_success.php',
            JPATH_SITE . '/media/com_breezingformsng/images/quickmode/icon_sofort.png',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/themes/quickmode/i/icon_sofort.png',
            JPATH_SITE . '/media/breezingforms/downloadtpl/stripe_download.php',
            JPATH_SITE . '/media/breezingforms/downloadtpl/error.php',
            JPATH_SITE . '/language/fr-FR/fr-FR.com_breezingforms.ini',
            JPATH_SITE . '/language/en-GB/en-GB.com_breezingforms.ini',
            JPATH_ADMINISTRATOR . '/language/fr-FR/fr-FR.com_breezingforms.ini',
            JPATH_ADMINISTRATOR . '/language/fr-FR/fr-FR.com_breezingforms.sys.ini',
            JPATH_ADMINISTRATOR . '/language/en-GB/en-GB.com_breezingforms.sys.ini',
            JPATH_ADMINISTRATOR . '/language/en-GB/en-GB.com_breezingforms.ini',
            JPATH_SITE . '/components/com_breezingformsng/facileforms.class.php',
            JPATH_SITE . '/components/com_breezingformsng/facileforms.process.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/sql/create_sql.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/Helper/LegacyClassLoader.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/jq.js',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/jq.min.legacy.js',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/jq.min.js',
            JPATH_SITE . '/components/com_breezingformsng/src/Helper/legacy/route.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/Model/LegacyPackageModel.php',
            // Manifest renamed to breezingformsng.xml, the name Joomla resolves
            // for a component (element without its com_ prefix).
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/com_breezingformsng.xml',
            // Files a release shipped and a later one dropped. Joomla leaves them
            // in place on update, since their folder is still in the manifest.
            // Administration classes and layouts replaced by the native MVC.
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/Model/PackageModel.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/Service/PieceManager.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/Service/ScriptManager.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/View/Pieces/Renderer.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/View/Scripts/Renderer.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/tmpl/menus/edit.php',
            // The options screen of a form, replaced by the "General" tab and its neighbours in the editor.
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/tmpl/forms/edit.php',
            JPATH_SITE . '/media/com_breezingformsng/css/admin/forms-edit.css',
            // Renamed package-management layout. Joomla leaves the old file in
            // place during updates although the replacement is shipped as update.php.
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/tmpl/packages/delete.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/tmpl/records/csvimport.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/tmpl/records/edit.php',
            // Libraries removed from the administration.
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/crosstec/classes/BFQuickModeMobile.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/crosstec/constants.php',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/jquery.validationEngine-en.js',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/jquery.validationEngine.js',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/jq-ui.min.js',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/plugins/json.js',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/plugins/md5.js',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/tooltip.js',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/validationEngine.jquery.css',
            // Site classes merged or replaced.
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderChoiceHydrationScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderEditableRecordScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderFileHydrationScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderFileUploadScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderFlashUploadValidationBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderFormAssociationLoader.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/ContentBuilderFormDataLoader.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderReadonlyScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderSelectHydrationScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderSignatureScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderTechnicalFieldsBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/'
                . 'ContentBuilderValueHydrationScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/FormClosingMarkupBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/FormModeFinalizationBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/FormOpeningMarkupBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/FormOptionalContextFieldsBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QueryListNavigationBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QueryListPaginationTailBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QueryListRowsRefreshBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/MobileRenderer.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/QuickModeCheckboxBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModePaymentImageBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadFileAddedHandlerBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadQueueEntryScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadBasePathBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadCancelScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadCompletedScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadConfigurationBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadEntryCallbacksBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadProgressScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadQueueItemMarkupBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadThumbnailScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Rendering/QuickMode/'
                . 'QuickModeUploadValidationScriptBuilder.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Upload/PaymentCacheCleaner.php',
            JPATH_SITE . '/components/com_breezingformsng/src/Service/Upload/TemporaryUploadFileCleaner.php',
            // Libraries removed from the site.
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/jq.mobile.min.js',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/jquery.validationEngine-en.js',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/jquery.validationEngine.js',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/jq-ui.min.js',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/expressInstall.swf',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/plupload/Moxie.swf',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/plupload/moxie.js',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/plupload/plupload.js',
            JPATH_SITE . '/media/com_breezingformsng/js/site/quickmode-plupload-compat.js',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/tooltip.css',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/tooltip.js',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/validationEngine.jquery.css',
            JPATH_SITE . '/components/com_breezingformsng/libraries/js/overlib_mini.js',
            JPATH_SITE . '/components/com_breezingformsng/libraries/js/sweetalert.min.js',
            // Theme files no longer shipped.
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/ajax-loader.gif',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/ajax-loader.png',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/cancel.png',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/img/icon_info_old.png',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/jq.mobile.1.4.5.icons.min.css',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/jq.mobile.1.4.5.min.css',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/jq.mobile.min.css',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/mobile-system.css',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/system.ie6.css',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/system.ie7.css',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/system.ie.css',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/upload.png',
            // Media files no longer shipped.
            // Font Awesome 4.7.0: nothing loaded it, Joomla provides Font Awesome 6.
            JPATH_SITE . '/media/com_breezingformsng/font-awesome/css/font-awesome.css',
            JPATH_SITE . '/media/com_breezingformsng/font-awesome/css/font-awesome.min.css',
            JPATH_SITE . '/media/com_breezingformsng/font-awesome/fonts/FontAwesome.otf',
            JPATH_SITE . '/media/com_breezingformsng/font-awesome/fonts/fontawesome-webfont.eot',
            JPATH_SITE . '/media/com_breezingformsng/font-awesome/fonts/fontawesome-webfont.svg',
            JPATH_SITE . '/media/com_breezingformsng/font-awesome/fonts/fontawesome-webfont.ttf',
            JPATH_SITE . '/media/com_breezingformsng/font-awesome/fonts/fontawesome-webfont.woff',
            JPATH_SITE . '/media/com_breezingformsng/font-awesome/fonts/fontawesome-webfont.woff2',
            JPATH_SITE . '/media/com_breezingformsng/images/site/captcha/AHGBold.ttf',
            JPATH_SITE . '/media/com_breezingformsng/images/site/captcha/LICENSE.txt',
            JPATH_SITE . '/media/com_breezingformsng/images/site/captcha/README.FONT.txt',
            JPATH_SITE . '/media/com_breezingformsng/images/site/captcha/securimage.php',
            JPATH_SITE . '/media/com_breezingformsng/images/site/captcha/words/words.txt',
            JPATH_SITE . '/media/com_breezingformsng/js/admin/admin-sort.js',
            JPATH_SITE . '/media/com_breezingformsng/js/admin/pieces-list.js',
            JPATH_SITE . '/media/com_breezingformsng/js/admin/scripts-list.js',
            JPATH_SITE . '/media/com_breezingformsng/js/site/quickmode-calendar-mobile.js',
            JPATH_SITE . '/media/com_breezingformsng/js/site/quickmode-core-helpers-mobile.js',
            JPATH_SITE . '/media/com_breezingformsng/js/site/quickmode-flash-upload-mobile.js',
            JPATH_SITE . '/media/com_breezingformsng/js/site/quickmode-post-init-mobile.js',
            JPATH_SITE . '/media/com_breezingformsng/js/site/quickmode-recaptcha-invisible-mobile.js',
        ];

        foreach ($obsolete as $file) {
            if (File::exists($file) && File::delete($file)) {
                $this->log('Obsolete file removed: ' . basename($file));
            }
        }

        // Folders left empty by the files above: a folder holding anything else
        // (a file a site added) is kept.
        foreach (['css', 'fonts', ''] as $subfolder) {
            $directory = JPATH_SITE . '/media/com_breezingformsng/font-awesome' . ($subfolder === '' ? '' : '/' . $subfolder);
            if (is_dir($directory) && count(scandir($directory)) === 2 && rmdir($directory)) {
                $this->log('Obsolete empty directory removed: ' . $directory);
            }
        }

        $obsoleteDirectories = [
            // Composer no longer installs the TCPDF compatibility package.
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/vendor/tecnickcom/tcpdf',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/dropbox',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/mailchimp',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/recaptcha',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/salesforce',
            // jsTree 0.9.8 + its bundled jQuery 1.3.2 clone, replaced by the
            // native jsTree 3.x vendored under libraries/jquery/jstree3.
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/jtree',
            // Unused CodeMirror 5 modes; the forms use Joomla's CodeMirror editor.
            JPATH_SITE . '/components/com_breezingformsng/libraries/codemirror',
            // The QuickMode save cache lives under media/breezingforms.
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/ajax_cache',
            // Folders a release shipped and a later one dropped. The six classic
            // skins formerly under themes/quickmode are left alone: a site may
            // have customised them before they moved to media/com_breezingformsng/themes.
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/themes/easymode',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/securimage',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/wz_dragdrop',
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/plugins/sysbreezingforms',
            JPATH_SITE . '/components/com_breezingformsng/legacy',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/jtable',
            JPATH_SITE . '/components/com_breezingformsng/libraries/jquery/ladda',
            JPATH_SITE . '/components/com_breezingformsng/src/Helper',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode-bootstrap4',
            JPATH_SITE . '/components/com_breezingformsng/themes/quickmode/images',
        ];

        foreach ($obsoleteDirectories as $directory) {
            if (Folder::exists($directory) && Folder::delete($directory)) {
                $this->log('Obsolete directory removed: ' . basename($directory));
            }
        }

        $this->removeLegacyUploadFragments();
    }

    /**
     * Releases up to 6.1.0-RC07 list the upload folder in their manifest: Joomla would delete
     * it, files of the site included, before this script can look into it. It is moved aside
     * for the copy of the files; when that fails, the update is refused.
     */
    private function setAsideLegacyUploadFolder(InstallerAdapter $adapter): void
    {
        try {
            /** @psalm-suppress MissingFile The class comes from the package being installed. */
            require_once $adapter->getParent()->getPath('source')
                . '/administrator/components/com_breezingformsng/src/Service/LegacyUploadFolderCleanup.php';

            $installed = JPATH_ADMINISTRATOR . '/components/com_breezingformsng';

            if (!LegacyUploadFolderCleanup::isListedByInstalledManifest($installed)) {
                return;
            }

            [$directory, $aside] = $this->legacyUploadFolderPaths();

            // A folder an interrupted update left aside comes back first.
            LegacyUploadFolderCleanup::restore($directory, $aside);

            if (!LegacyUploadFolderCleanup::setAside($directory, $aside)) {
                $this->log(
                    'The update is stopped: ' . $directory . ' could not be moved to ' . $aside
                    . ', and Joomla would delete it. Check the permissions of both paths.',
                    Log::ERROR,
                    true
                );
            }
        } catch (\Throwable $e) {
            $message = 'The update is stopped: the old upload folder could not be protected: ';
            $this->log($message . $e->getMessage(), Log::ERROR, true);
        }
    }

    private function restoreLegacyUploadFolder(): void
    {
        [$directory, $aside] = $this->legacyUploadFolderPaths();

        if (!is_dir($aside)) {
            return;
        }

        try {
            if (!class_exists(LegacyUploadFolderCleanup::class, false)) {
                $service = '/components/com_breezingformsng/src/Service/LegacyUploadFolderCleanup.php';
                /** @psalm-suppress MissingFile The installer resolves this path from JPATH_ADMINISTRATOR at runtime. */
                require_once JPATH_ADMINISTRATOR . $service;
            }

            if (!LegacyUploadFolderCleanup::restore($directory, $aside)) {
                $message = 'The old upload folder is still in ' . $aside . ': move its files back by hand.';
                $this->log($message, Log::WARNING, true);
            }
        } catch (\Throwable $e) {
            $this->log('The old upload folder is still in ' . $aside . ': ' . $e->getMessage(), Log::WARNING, true);
        }
    }

    /** @return array{string, string} The old upload folder, and where it waits during an update. */
    private function legacyUploadFolderPaths(): array
    {
        $component = JPATH_SITE . '/components/com_breezingformsng';

        return [$component . '/uploads', $component . '/uploads-kept-during-update'];
    }

    /**
     * Writes the missing guard files in the upload folders the file upload elements already name, so
     * that files sent before 6.1.5 are not left open. Nothing existing is replaced.
     */
    private function protectExistingUploadFolders(): void
    {
        try {
            $service = '/components/com_breezingformsng/src/Service/UploadFolderReprotection.php';
            $protection = '/components/com_breezingformsng/src/Service/Upload/UploadDirectoryProtection.php';

            /** @psalm-suppress MissingFile The installer resolves these paths at runtime. */
            require_once JPATH_ADMINISTRATOR . $service;
            /** @psalm-suppress MissingFile The installer resolves these paths at runtime. */
            require_once JPATH_SITE . $protection;

            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select('DISTINCT ' . $db->quoteName('data1'))
                ->from($db->quoteName('#__facileforms_elements'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('File Upload'))
                ->where($db->quoteName('data1') . " <> ''");
            $destinations = array_values(array_map('strval', (array) $db->setQuery($query)->loadColumn()));

            /** @psalm-suppress InternalClass, InternalMethod The class is installed with the component. */
            $result = UploadFolderReprotection::protect(
                $destinations,
                JPATH_SITE,
                (string) ComponentHelper::getParams('com_breezingformsng')
                    ->get('uploads', '{mospath}/media/breezingforms/uploads')
            );

            $this->log(sprintf(
                'Upload folders: %d protected; %d depend on form values and are protected by their next upload.',
                $result['protected'],
                $result['tokenized']
            ));
        } catch (\Throwable $e) {
            $this->log('The existing upload folders could not be protected: ' . $e->getMessage(), Log::WARNING, true);
        }
    }

    /**
     * Uploads are staged in Joomla's temporary folder now. The folder earlier versions used may
     * also hold files of the site: only the fragments of unfinished uploads are removed.
     */
    private function removeLegacyUploadFragments(): void
    {
        [$directory] = $this->legacyUploadFolderPaths();

        if (!is_dir($directory)) {
            return;
        }

        try {
            if (!class_exists(LegacyUploadFolderCleanup::class, false)) {
                $service = '/components/com_breezingformsng/src/Service/LegacyUploadFolderCleanup.php';
                /** @psalm-suppress MissingFile The installer resolves this path from JPATH_ADMINISTRATOR at runtime. */
                require_once JPATH_ADMINISTRATOR . $service;
            }

            $result = LegacyUploadFolderCleanup::clean($directory);

            $this->log(sprintf(
                'Old upload folder: %d temporary file(s) removed; %s.',
                $result['removed'],
                $result['kept'] ? 'the folder is kept' : 'the empty folder is removed'
            ));

            foreach ($result['failed'] as $path) {
                $this->log('Old upload folder: could not remove ' . $path, Log::WARNING);
            }
        } catch (\Throwable $e) {
            $this->log('The old upload folder could not be cleaned: ' . $e->getMessage(), Log::WARNING);
        }
    }


    /**
     * method to install the component
     *
     * @return bool
     */
    #[\Override]
    public function install(InstallerAdapter $adapter): bool
    {
        $this->log('Fresh installation of BreezingForms.');

        return true;
    }
    /**
     * method to update the component
     *
     * @return bool
     */
    #[\Override]
    public function update(InstallerAdapter $adapter): bool
    {
        $this->log('Updating BreezingForms from version ' . $this->currentInstalledVersion . '.');
        $this->ensureUtf8mb4Columns();
        $this->migrateLegacyComponentOptionReferences();

        $this->migrateDatabase();
        $this->migrateMissingFormNames();
        $this->convertRecordModifiedDatesToUtc();

        return true;
    }

    private function getInstalledSchemaVersion(): string
    {
        $db = self::getDatabase();
        $component = self::TARGET_COMPONENT;
        $query = $db->createQuery()
            ->select($db->quoteName('schemas.version_id'))
            ->from($db->quoteName('#__schemas', 'schemas'))
            ->join(
                'INNER',
                $db->quoteName('#__extensions', 'extensions'),
                'extensions.extension_id = schemas.extension_id'
            )
            ->where($db->quoteName('extensions.type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('extensions.element') . ' = :element')
            ->bind(':element', $component, ParameterType::STRING);

        return (string) $db->setQuery($query)->loadResult();
    }

    /**
     * Releases up to 6.1.0-RC07 stored the modification date of a record in
     * the site time zone, while its submission date has always been UTC. Both
     * are UTC now; convert the stored values once, on the update that brings
     * the 6.1.2-2026-10-23 schema version. The work is atomic and resumable, see
     * RecordModifiedDateConverter.
     */
    private function convertRecordModifiedDatesToUtc(): void
    {
        if ($this->schemaVersionBeforeUpdate === '') {
            return;
        }

        $servicePath = JPATH_ADMINISTRATOR . '/components/com_breezingformsng/src/Service/';
        require_once $servicePath . 'RecordModifiedDateStore.php';
        require_once $servicePath . 'DatabaseRecordModifiedDateStore.php';
        require_once $servicePath . 'RecordModifiedDateConverter.php';

        $siteTimezone = new \DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC'));
        $converter = new \Vcmb\Component\BreezingformsNG\Administrator\Service\RecordModifiedDateConverter(
            new \Vcmb\Component\BreezingformsNG\Administrator\Service\DatabaseRecordModifiedDateStore(
                self::getDatabase()
            )
        );
        $count = $converter->convert(
            $siteTimezone,
            version_compare($this->schemaVersionBeforeUpdate, '6.1.2-2026-10-23', '<')
        );

        if ($count > 0) {
            $this->log(
                'Converted the modification date of ' . $count . ' record(s) from '
                . $siteTimezone->getName() . ' to UTC.'
            );
        }
    }

    private function migrateDatabase(): void
    {
        $db = self::getDatabase();
        $textCollationClause = $this->getTextCollationClause();
        $auditCollation = $this->utf8mb4Supported ? $this->auditTextCollation : null;
        $tables = self::getTableFields($db->getTableList());
        $prefix = $db->getPrefix();

        $recordsTable = $prefix . 'facileforms_records';
        $formsTable   = $prefix . 'facileforms_forms';
        $scriptsTable = $prefix . 'facileforms_scripts';
        $piecesTable  = $prefix . 'facileforms_pieces';
        $packagesTable = $prefix . 'facileforms_packages';
        $rulesTable   = $prefix . 'facileforms_integrator_rules';

        foreach ([$recordsTable, $formsTable, $scriptsTable, $piecesTable, $packagesTable, $rulesTable] as $tableName) {
            if (isset($tables[$tableName])) {
                $tables[$tableName] = $db->setQuery(
                    'SHOW FULL COLUMNS FROM ' . $db->quoteName($tableName)
                )->loadObjectList('Field');
            }
        }
        // The tables read above now give one SHOW FULL COLUMNS object per column.
        /** @var array<string, array<string, \stdClass>> $tables */

        $db->setQuery('CREATE TABLE IF NOT EXISTS ' . $db->quoteName('#__bfng_spam_counts') . ' (
            bucket BIGINT UNSIGNED NOT NULL,
            form_id INT UNSIGNED NOT NULL,
            counter_key VARCHAR(64) CHARACTER SET ascii NOT NULL,
            hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (bucket, form_id, counter_key)
        ) ENGINE=InnoDB')->execute();

        // Additive and replayable: existing forms inherit their category without changing stored data.
        if (isset($tables[$formsTable])) {
            if (!isset($tables[$formsTable]['access'])) {
                $db->setQuery('ALTER TABLE ' . $db->quoteName($formsTable)
                    . " ADD `access` INT UNSIGNED NOT NULL DEFAULT '0'")->execute();
            }
            if (!isset($tables[$formsTable]['bf_mode'])) {
                $db->setQuery('ALTER TABLE ' . $db->quoteName($formsTable)
                    . " ADD bf_mode VARCHAR(12) NOT NULL DEFAULT 'inherit'")->execute();
            }
            if (!isset($tables[$formsTable]['acl_rules'])) {
                $db->setQuery('ALTER TABLE ' . $db->quoteName($formsTable)
                    . ' ADD `acl_rules` TEXT DEFAULT NULL')->execute();
            }
        }

        // Joomla category of a form, a script or a piece. 0 = not filed yet. Replayable.
        foreach ([$formsTable, $scriptsTable, $piecesTable] as $filedTable) {
            if (isset($tables[$filedTable]) && !isset($tables[$filedTable]['catid'])) {
                $db->setQuery(
                    "ALTER TABLE `{$filedTable}` ADD `catid` INT UNSIGNED NOT NULL DEFAULT '0' AFTER `package`,"
                    . ' ADD KEY `idx_catid` (`catid`)'
                )->execute();
                $this->log("Added column catid to {$filedTable}.");
            }
        }

        if (isset($tables[$packagesTable])) {
            $columns = $tables[$packagesTable];

            // The creation date was free text: every value that is no real
            // date (empty, malformed, 2024-02-31...) becomes NULL before the
            // column turns into a DATETIME, so the conversion cannot fail.
            if (
                isset($columns['created'])
                && !self::columnDefinitionMatches($columns['created'], 'datetime', true, null)
            ) {
                $db->setQuery(
                    "ALTER TABLE `{$packagesTable}` MODIFY `created` VARCHAR(20) NULL DEFAULT NULL"
                )->execute();
                $rows = $db->setQuery(
                    "SELECT `id`, `created` FROM `{$packagesTable}` WHERE `created` IS NOT NULL"
                )->loadObjectList();

                foreach ($rows as $row) {
                    $created = self::normaliseSqlDate((string) $row->created);

                    if ($created !== $row->created) {
                        $packageId = (string) $row->id;
                        $query = $db->createQuery()
                            ->update($db->quoteName($packagesTable))
                            ->set($db->quoteName('created') . ' = ' . ($created === null ? 'NULL' : ':created'))
                            ->where($db->quoteName('id') . ' = :id')
                            ->bind(':id', $packageId, ParameterType::STRING);

                        if ($created !== null) {
                            $query->bind(':created', $created, ParameterType::STRING);
                        }

                        $db->setQuery($query)->execute();
                    }
                }

                $db->setQuery("ALTER TABLE `{$packagesTable}` MODIFY `created` DATETIME NULL DEFAULT NULL")->execute();
                $this->log('Updated created column definition in facileforms_packages.');
            }

            $packageAuditColumns = [
                'created_by'  => "VARCHAR(255){$textCollationClause} NOT NULL DEFAULT '' AFTER `created`",
                'modified'    => "DATETIME NULL DEFAULT NULL AFTER `created_by`",
                'modified_by' => "VARCHAR(255){$textCollationClause} NOT NULL DEFAULT '' AFTER `modified`",
            ];

            foreach ($packageAuditColumns as $col => $def) {
                if (!isset($columns[$col])) {
                    $db->setQuery("ALTER TABLE `{$packagesTable}` ADD `{$col}` {$def}")->execute();
                    $this->log("Added column {$col} to facileforms_packages.");
                }
            }
        }

        // The date of a transfer claim, which lets the old ones be pruned. Rows that exist
        // when the column is added take the date of the update. Replayable.
        $transferTable = $prefix . 'facileforms_transfer_operations';

        if (isset($tables[$transferTable]) && !isset($tables[$transferTable]['created'])) {
            $db->setQuery(
                "ALTER TABLE `{$transferTable}` ADD `created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP"
            )->execute();
            $this->log('Added column created to facileforms_transfer_operations.');
        }

        if (isset($tables[$recordsTable])) {
            $columns = $tables[$recordsTable];

            $recordAuditColumns = [
                'modified'        => "DATETIME NULL DEFAULT NULL AFTER `submitted`",
                'modified_by'     => "VARCHAR(255){$textCollationClause} NOT NULL DEFAULT '' AFTER `modified`",
                'modified_user_id' => "INT(11) NOT NULL DEFAULT '0' AFTER `modified_by`",
            ];

            foreach ($recordAuditColumns as $col => $def) {
                if (!isset($columns[$col])) {
                    $db->setQuery("ALTER TABLE `{$recordsTable}` ADD `{$col}` {$def}")->execute();
                    $this->log("Added column {$col} to facileforms_records.");
                }
            }

            $newColumns = [
                'opted'     => "TINYINT(1) NOT NULL DEFAULT '0' AFTER `paypal_download_tries`",
                'opt_ip'    => "VARCHAR(255) NOT NULL DEFAULT '' AFTER `opted`",
                'opt_date'  => "DATETIME NULL DEFAULT NULL AFTER `opt_ip`",
                'opt_token' => "VARCHAR(255) NOT NULL DEFAULT '' AFTER `opt_date`",
            ];

            foreach ($newColumns as $col => $def) {
                if (!isset($columns[$col])) {
                    $db->setQuery("ALTER TABLE `{$recordsTable}` ADD `{$col}` {$def}, ADD INDEX (`{$col}`)")->execute();
                    $this->log("Added column {$col} to facileforms_records.");
                }
            }

            if (
                isset($columns['opt_date'])
                && !self::columnDefinitionMatches($columns['opt_date'], 'datetime', true, null)
            ) {
                $db->setQuery("ALTER TABLE `{$recordsTable}` MODIFY `opt_date` DATETIME NULL DEFAULT NULL")->execute();
                $this->log('Updated opt_date column definition in facileforms_records.');
            }

            if (isset($columns['ip'])) {
                if (!self::columnDefinitionMatches($columns['ip'], 'varchar(45)', false, '')) {
                    $db->setQuery(
                        "ALTER TABLE `{$recordsTable}` MODIFY `ip` VARCHAR(45) NOT NULL DEFAULT ''"
                    )->execute();
                    $this->log('Updated ip column definition in facileforms_records.');
                }
            }

            if (isset($columns['browser'])) {
                $browserType = strtolower((string) $columns['browser']->Type);
                if (strpos($browserType, 'text') === false) {
                    $db->setQuery("ALTER TABLE `{$recordsTable}` MODIFY `browser` TEXT NOT NULL")->execute();
                    $this->log('Updated browser column definition in facileforms_records.');
                }
            }

            // The archived flag (0/1) became the Joomla publication state:
            // 1 published, 2 archived, -2 trashed. Each step can be replayed.
            if (!isset($columns['state'])) {
                $db->setQuery(
                    "ALTER TABLE `{$recordsTable}` ADD `state` TINYINT NOT NULL DEFAULT '1' AFTER `exported`,"
                    . " ADD INDEX (`state`)"
                )->execute();
                $this->log('Added column state to facileforms_records.');
            }

            if (isset($columns['archived'])) {
                $db->setQuery(
                    "UPDATE `{$recordsTable}` SET `state` = 2 WHERE `archived` = 1 AND `state` = 1"
                )->execute();
                $db->setQuery("ALTER TABLE `{$recordsTable}` DROP `archived`")->execute();
                $this->log('Moved the archived flag of facileforms_records to the state column.');
            }
        }

        if (isset($tables[$formsTable])) {
            $columns = $tables[$formsTable];

            if (!isset($columns['debug_mode'])) {
                $db->setQuery(
                    "ALTER TABLE `{$formsTable}` ADD `debug_mode` TINYINT(1) NOT NULL DEFAULT '0' AFTER `published`"
                )->execute();
                $this->log('Added column debug_mode to facileforms_forms.');
            }

            if (!isset($columns['version'])) {
                $db->setQuery(
                    "ALTER TABLE `{$formsTable}` ADD `version` INT UNSIGNED NOT NULL DEFAULT '0' AFTER `debug_mode`"
                )->execute();
                $this->log('Added column version to facileforms_forms.');
            }

            $newFormColumns = [
                'double_opt' => "TINYINT(1) NOT NULL DEFAULT '0' AFTER `filter_state`",
                'opt_mail'   => "VARCHAR(128) NOT NULL DEFAULT '' AFTER `double_opt`",
            ];

            foreach ($newFormColumns as $col => $def) {
                if (!isset($columns[$col])) {
                    $db->setQuery("ALTER TABLE `{$formsTable}` ADD `{$col}` {$def}, ADD INDEX (`{$col}`)")->execute();
                    $this->log("Added column {$col} to facileforms_forms.");
                }
            }

            $auditFormColumns = [
                'created'     => "DATETIME NULL DEFAULT CURRENT_TIMESTAMP AFTER `filter_state`",
                'modified'    => "DATETIME NULL DEFAULT NULL AFTER `created`",
                'created_by'  => "VARCHAR(255){$textCollationClause} NOT NULL DEFAULT '' AFTER `modified`",
                'modified_by' => "VARCHAR(255){$textCollationClause} NOT NULL DEFAULT '' AFTER `created_by`"
            ];

            foreach ($auditFormColumns as $col => $def) {
                if (!isset($columns[$col])) {
                    $db->setQuery("ALTER TABLE `{$formsTable}` ADD `{$col}` {$def}")->execute();
                    $this->log("Added column {$col} to facileforms_forms.");
                }
            }

            if (
                isset($columns['created_by'])
                && !self::columnDefinitionMatches($columns['created_by'], 'varchar(255)', false, '', $auditCollation)
            ) {
                $db->setQuery(
                    "ALTER TABLE `{$formsTable}` MODIFY `created_by` VARCHAR(255){$textCollationClause}"
                    . " NOT NULL DEFAULT ''"
                )->execute();
                $this->log("Updated created_by column definition in facileforms_forms.");
            }
            if (
                isset($columns['modified_by'])
                && !self::columnDefinitionMatches($columns['modified_by'], 'varchar(255)', false, '', $auditCollation)
            ) {
                $db->setQuery(
                    "ALTER TABLE `{$formsTable}` MODIFY `modified_by` VARCHAR(255){$textCollationClause}"
                    . " NOT NULL DEFAULT ''"
                )->execute();
                $this->log("Updated modified_by column definition in facileforms_forms.");
            }
        }

        $auditColumns = [
            'created'     => "DATETIME NULL DEFAULT NULL AFTER `code`",
            'created_by'  => "VARCHAR(255){$textCollationClause} NOT NULL DEFAULT '' AFTER `created`",
            'modified'    => "DATETIME NULL DEFAULT NULL AFTER `created_by`",
            'modified_by' => "VARCHAR(255){$textCollationClause} NOT NULL DEFAULT '' AFTER `modified`",
        ];

        if (isset($tables[$scriptsTable])) {
            $columns = $tables[$scriptsTable];

            if (!isset($columns['unit_tests'])) {
                $db->setQuery("ALTER TABLE `{$scriptsTable}` ADD `unit_tests` LONGTEXT NULL AFTER `code`")->execute();
                $this->log('Added column unit_tests to facileforms_scripts.');
            }
        }

        if (isset($tables[$piecesTable])) {
            $columns = $tables[$piecesTable];

            if (!isset($columns['unit_tests'])) {
                $db->setQuery("ALTER TABLE `{$piecesTable}` ADD `unit_tests` LONGTEXT NULL AFTER `code`")->execute();
                $this->log('Added column unit_tests to facileforms_pieces.');
            }
        }

        // Joomla check-out of the items while they are edited.
        foreach (
            [$formsTable, $prefix . 'facileforms_compmenus', $scriptsTable, $piecesTable, $recordsTable] as $tableName
        ) {
            if (!isset($tables[$tableName]) || isset($tables[$tableName]['checked_out'])) {
                continue;
            }

            $db->setQuery(
                "ALTER TABLE `{$tableName}` ADD `checked_out` INT UNSIGNED NULL DEFAULT NULL,"
                . " ADD `checked_out_time` DATETIME NULL DEFAULT NULL, ADD INDEX `idx_checkout` (`checked_out`)"
            )->execute();
            $this->log("Added the check-out columns to {$tableName}.");
        }

        foreach ([$scriptsTable, $piecesTable] as $tableName) {
            if (!isset($tables[$tableName])) {
                continue;
            }

            $columns = $tables[$tableName];
            foreach ($auditColumns as $col => $def) {
                if (!isset($columns[$col])) {
                    $db->setQuery("ALTER TABLE `{$tableName}` ADD `{$col}` {$def}")->execute();
                    $this->log("Added column {$col} to {$tableName}.");
                }
            }

            if (
                isset($columns['created_by'])
                && !self::columnDefinitionMatches($columns['created_by'], 'varchar(255)', false, '', $auditCollation)
            ) {
                $db->setQuery(
                    "ALTER TABLE `{$tableName}` MODIFY `created_by` VARCHAR(255){$textCollationClause}"
                    . " NOT NULL DEFAULT ''"
                )->execute();
                $this->log("Updated created_by column definition in {$tableName}.");
            }
            if (
                isset($columns['modified_by'])
                && !self::columnDefinitionMatches($columns['modified_by'], 'varchar(255)', false, '', $auditCollation)
            ) {
                $db->setQuery(
                    "ALTER TABLE `{$tableName}` MODIFY `modified_by` VARCHAR(255){$textCollationClause}"
                    . " NOT NULL DEFAULT ''"
                )->execute();
                $this->log("Updated modified_by column definition in {$tableName}.");
            }
        }

        // Integrator rules gained the same audit columns; existing rules keep
        // them empty, the editor shows them as unknown.
        if (isset($tables[$rulesTable])) {
            $ruleAuditColumns = [
                'created'     => "DATETIME NULL DEFAULT NULL AFTER `finalize_code`",
                'created_by'  => "VARCHAR(255){$textCollationClause} NOT NULL DEFAULT '' AFTER `created`",
                'modified'    => "DATETIME NULL DEFAULT NULL AFTER `created_by`",
                'modified_by' => "VARCHAR(255){$textCollationClause} NOT NULL DEFAULT '' AFTER `modified`",
            ];

            foreach ($ruleAuditColumns as $col => $def) {
                if (!isset($tables[$rulesTable][$col])) {
                    $db->setQuery("ALTER TABLE `{$rulesTable}` ADD `{$col}` {$def}")->execute();
                    $this->log("Added column {$col} to facileforms_integrator_rules.");
                }
            }

            foreach (['created_by', 'modified_by'] as $col) {
                if (
                    isset($tables[$rulesTable][$col])
                    && !self::columnDefinitionMatches($tables[$rulesTable][$col], 'varchar(255)', false, '', $auditCollation)
                ) {
                    $db->setQuery(
                        "ALTER TABLE `{$rulesTable}` MODIFY `{$col}` VARCHAR(255){$textCollationClause} NOT NULL DEFAULT ''"
                    )->execute();
                    $this->log("Updated {$col} column definition in facileforms_integrator_rules.");
                }
            }
        }

        // The administrator's comment on a rule.
        if (isset($tables[$rulesTable]) && !isset($tables[$rulesTable]['comment'])) {
            $db->setQuery("ALTER TABLE `{$rulesTable}` ADD `comment` TEXT{$textCollationClause} NULL AFTER `name`")->execute();
            $this->log('Added column comment to facileforms_integrator_rules.');
        }

        foreach ([$packagesTable => ['created_by', 'modified_by'], $recordsTable => ['modified_by']] as $table => $names) {
            foreach ($names as $col) {
                if (
                    isset($tables[$table][$col])
                    && !self::columnDefinitionMatches($tables[$table][$col], 'varchar(255)', false, '', $auditCollation)
                ) {
                    $db->setQuery(
                        "ALTER TABLE `{$table}` MODIFY `{$col}` VARCHAR(255){$textCollationClause} NOT NULL DEFAULT ''"
                    )->execute();
                    $this->log("Updated {$col} column definition in {$table}.");
                }
            }
        }

        $this->migrateElementData1FunctionNames();
        $this->migrateQuickmodeFunctionNames();
        $this->migrateQuickmodeIconPaths();

        $this->log('BreezingForms database update completed.');
    }

    /**
     * Same check as the component's SqlDate service, which the installer
     * cannot rely on loading: "Y-m-d H:i:s" for a real date, else null.
     */
    private static function normaliseSqlDate(string $value): ?string
    {
        $value = trim($value);

        foreach (['Y-m-d H:i:s', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);

            if ($date !== false && $date->format($format) === $value && (int) $date->format('Y') >= 1000) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    /**
     * @param \stdClass $column
     */
    private static function columnDefinitionMatches(
        object $column,
        string $type,
        bool $nullable,
        ?string $default,
        ?string $collation = null
    ): bool {
        return strtolower($column->Type) === $type
            && ($column->Null === 'YES') === $nullable
            && $column->Default === $default
            && ($collation === null || $column->Collation === $collation);
    }

    /** Fill the technical form name from its title when older data left it empty. */
    private function migrateMissingFormNames(): void
    {
        $db = self::getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'name', 'title', 'package']))
            ->from($db->quoteName('#__facileforms_forms'))
            ->order($db->quoteName('id'));
        $rows = $db->setQuery($query)->loadAssocList() ?: [];
        $used = [];
        $count = 0;

        foreach ($rows as $row) {
            $package = (string) ($row['package'] ?? '');
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '') {
                $used[strtolower($package) . "\0" . strtolower($name)] = true;
            }
        }

        foreach ($rows as $row) {
            if (trim((string) ($row['name'] ?? '')) !== '') {
                continue;
            }

            $id = (int) ($row['id'] ?? 0);
            $name = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', trim((string) ($row['title'] ?? ''))), '_'));
            if ($name === '') {
                continue;
            }

            $package = (string) ($row['package'] ?? '');
            $base = $name;
            $suffix = 0;
            while (isset($used[strtolower($package) . "\0" . $name])) {
                $suffix++;
                $name = $base . '_' . $suffix;
            }

            $update = $db->createQuery()
                ->update($db->quoteName('#__facileforms_forms'))
                ->set($db->quoteName('name') . ' = :name')
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':name', $name, ParameterType::STRING)
                ->bind(':id', $id, ParameterType::INTEGER);
            $db->setQuery($update)->execute();
            $used[strtolower($package) . "\0" . $name] = true;
            $count++;
        }

        if ($count > 0) {
            $this->log('Filled the name of ' . $count . ' form(s) from their title.');
        }
    }

    private function migrateQuickmodeIconPaths(): void
    {
        $db = self::getDatabase();
        $formsTable = $db->getPrefix() . 'facileforms_forms';

        if (!in_array($formsTable, $db->getTableList(), true)) {
            return;
        }

        $db->setQuery(
            "SELECT `id`, `template_code` FROM `{$formsTable}`" .
            " WHERE `template_code` IS NOT NULL AND `template_code` != ''"
        );
        $rows = $db->loadObjectList();

        if (empty($rows)) {
            return;
        }

        $updated = 0;

        foreach ($rows as $row) {
            $json = base64_decode((string) $row->template_code, true);

            if ($json === false || $json === '') {
                continue;
            }

            // Replace any full path ending with /icon_*.png by just the filename.
            // Works regardless of component name (com_breezingforms, com_facileforms, etc.)
            // or URL format (absolute, relative, with or without protocol/host).
            $fixed = preg_replace(
                '/"icon":"[^"]*\/(icon_[^"\/]+\.png)"/',
                '"icon":"$1"',
                $json
            );

            if ($fixed === null || $fixed === $json) {
                continue;
            }

            try {
                $db->setQuery(
                    "UPDATE `{$formsTable}` SET `template_code` = " .
                    $db->quote(base64_encode($fixed)) .
                    " WHERE `id` = " . (int) $row->id
                )->execute();
                $updated++;
            } catch (\Throwable $e) {
                $this->log(
                    "Unable to migrate quickmode icon paths for form {$row->id}: " . $e->getMessage(),
                    Log::WARNING
                );
            }
        }

        if ($updated > 0) {
            $this->announce("[OK] Migrated quickmode icon paths in {$updated} form(s).", 'message', Log::INFO);
        } else {
            $this->log('Quickmode icon paths: no migration needed.');
        }
    }

    /**
     * QuickMode rebuilds the elements of a form from its template code on
     * every save: the gn_vcmb_ to gn_get_vcmb_ renaming of the element
     * fields has to be made there too, or the next save brings the old
     * function names back.
     */
    private function migrateQuickmodeFunctionNames(): void
    {
        $db = self::getDatabase();
        $formsTable = $db->getPrefix() . 'facileforms_forms';

        if (!in_array($formsTable, $db->getTableList(), true)) {
            return;
        }

        $db->setQuery(
            "SELECT `id`, `template_code` FROM `{$formsTable}`" .
            " WHERE `template_code` IS NOT NULL AND `template_code` != ''"
        );
        $updated = 0;

        foreach ($db->loadObjectList() as $row) {
            $json = base64_decode((string) $row->template_code, true);

            if ($json === false || !str_contains($json, 'gn_vcmb_')) {
                continue;
            }

            try {
                $db->setQuery(
                    "UPDATE `{$formsTable}` SET `template_code` = " .
                    $db->quote(base64_encode(str_replace('gn_vcmb_', 'gn_get_vcmb_', $json))) .
                    " WHERE `id` = " . (int) $row->id
                )->execute();
                $updated++;
            } catch (\Throwable $e) {
                $this->log(
                    "Unable to migrate gn_vcmb_ function names in the quickmode code of form {$row->id}: "
                    . $e->getMessage(),
                    Log::WARNING
                );
            }
        }

        try {
            $db->setQuery(
                "UPDATE `{$formsTable}` SET `template_areas` = REPLACE(`template_areas`, 'gn_vcmb_', 'gn_get_vcmb_')" .
                " WHERE `template_areas` LIKE '%gn\\_vcmb\\_%'"
            )->execute();
        } catch (\Throwable $e) {
            $this->log(
                'Unable to migrate gn_vcmb_ function names in the quickmode areas: ' . $e->getMessage(),
                Log::WARNING
            );
        }

        if ($updated > 0) {
            $this->announce(
                "[OK] Migrated gn_vcmb_* → gn_get_vcmb_* in the quickmode code of {$updated} form(s).",
                'message',
                Log::INFO
            );
        }
    }

    private function migrateElementData1FunctionNames(): void
    {
        $db = self::getDatabase();
        $elementsTable = $db->getPrefix() . 'facileforms_elements';

        if (!in_array($elementsTable, $db->getTableList(), true)) {
            return;
        }

        $existingColumns = array_keys($db->getTableColumns($elementsTable, true));
        $candidates = ['data1', 'data2', 'data3', 'data4', 'data5',
                       'data6', 'data7', 'data8', 'data9', 'data10'];
        $columns = array_intersect($candidates, $existingColumns);

        if (empty($columns)) {
            return;
        }

        $totalUpdated = 0;

        foreach ($columns as $col) {
            try {
                $db->setQuery(
                    "UPDATE `{$elementsTable}`" .
                    " SET `{$col}` = REPLACE(`{$col}`, 'gn_vcmb_', 'gn_get_vcmb_')" .
                    " WHERE `{$col}` LIKE '%gn\\_vcmb\\_%'"
                )->execute();

                $updated = (int) $db->getAffectedRows();
                $totalUpdated += $updated;

                if ($updated > 0) {
                    $this->log("Migrated gn_vcmb_ → gn_get_vcmb_ in {$col}: {$updated} element(s) updated.");
                }
            } catch (\Throwable $e) {
                $this->log("Unable to migrate gn_vcmb_ function names in {$col}: " . $e->getMessage(), Log::WARNING);
            }
        }

        if ($totalUpdated > 0) {
            $this->announce(
                "[OK] Migrated {$totalUpdated} element field(s): gn_vcmb_* → gn_get_vcmb_*.",
                'message',
                Log::INFO
            );
        } else {
            $this->log('No gn_vcmb_ function references found in element fields – migration skipped.');
        }
    }

    /**
     * method to uninstall the component
     *
     * @return bool
     */
    #[\Override]
    public function uninstall(InstallerAdapter $adapter): bool
    {
        $db = self::getDatabase();

        $installer = new Installer();
        $installer->setDatabase($db);

        foreach ($this->getPlugins() as $folder => $plugins) {
            foreach ($plugins as $plugin) {
                $query = $db->createQuery()
                    ->select($db->quoteName('extension_id'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('element') . ' = ' . $db->quote($plugin))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote($folder));
                $id = (int) $db->setQuery($query)->loadResult();

                if ($id > 0) {
                    $installer->uninstall('plugin', $id);
                }
            }
        }

        $query = $db->createQuery()
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('module'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('mod_breezingformsng'))
            ->where($db->quoteName('client_id') . ' = 0');
        $moduleId = (int) $db->setQuery($query)->loadResult();

        if ($moduleId > 0) {
            $installer->uninstall('module', $moduleId);
        }

        $this->cleanupOldConfig();
        $this->cleanupComponentLogFile();
        $this->removeBreezingFormsMenuEntries();
        $this->log('BreezingForms uninstallation completed.');

        return true;
    }

    /**
     * method to run before an install/update/uninstall method
     *
     * @return bool
     */

    #[\Override]
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        $this->resetCriticalFailures();

        $type = strtolower((string) $type);
        $this->incomingPackageVersion = $this->getIncomingVersion($adapter);

        if (!$this->checkRequirements()) {
            return false;
        }

        if (in_array($type, ['install', 'update', 'discover_install'], true)) {
            if (!$this->checkInstalledFilePermissionsBeforeCopy()) {
                return false;
            }

            $this->purgeCaches('preflight:' . $type);
            $this->migrateLegacyBreezingFormsName();
        }

        $this->currentInstalledVersion = $this->getCurrentInstalledVersion();

        if ($type === 'update') {
            $this->schemaVersionBeforeUpdate = $this->getInstalledSchemaVersion();
        }

        $this->announce(
            '[INFO] BreezingForms ' . strtoupper($type) . ' | '
            . htmlspecialchars($this->currentInstalledVersion, ENT_QUOTES, 'UTF-8') . ' → '
            . htmlspecialchars(
                $this->incomingPackageVersion !== '' ? $this->incomingPackageVersion : 'unknown',
                ENT_QUOTES,
                'UTF-8'
            )
            . ' | Joomla ' . htmlspecialchars(defined('JVERSION') ? JVERSION : 'unknown', ENT_QUOTES, 'UTF-8')
            . ' | PHP ' . htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8')
            . ' | DB ' . htmlspecialchars($this->getDatabaseRuntimeLabel(), ENT_QUOTES, 'UTF-8') . '.',
            'message',
            Log::INFO
        );
        $this->log("Preflight executed for action: {$type}");

        if (in_array($type, ['install', 'update', 'discover_install'], true)) {
            $this->announceUtf8mb4Capability();
        }

        // Last, so that a refused update leaves the folder where it is.
        if ($type === 'update' && !$this->hasCriticalFailure()) {
            $this->setAsideLegacyUploadFolder($adapter);
        }

        return !$this->hasCriticalFailure();
    }
    /**
     * method to run after an install/update/uninstall method
     *
     * @return bool
     */
    #[\Override]
    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        $type = strtolower((string) $type);

        // First: a later step may fail, and the folder of the site must be back before that.
        if (in_array($type, ['install', 'update', 'discover_install'], true)) {
            $this->restoreLegacyUploadFolder();
        }

        // === LOG POUR DÉBOGAGE ===
        $this->log('Postflight installation method call, parameter : ' . $type . '.');
        $this->log('Current version in manifest_cache : ' . $this->getCurrentInstalledVersion() . '.');

        if (in_array($type, ['install', 'update', 'discover_install'], true)) {
            $this->ensureUtf8mb4Columns();
            // update() already calls this for a genuine extension update, but a
            // fresh install()/discover_install can still run over facileforms_*
            // tables preserved from a pre-NG install (CREATE TABLE IF NOT EXISTS
            // never drops them), so it needs the same cleanup. Idempotent - only
            // rewrites rows that still contain the literal old reference.
            $this->migrateLegacyComponentOptionReferences();
            $this->migrateAdminDashboardMenuLink();
            // A first NG installation can reuse BF Pro tables. The install SQL
            // preserves them, so apply the same migrations as an NG update.
            if ($type !== 'update') {
                $this->migrateDatabase();
            }
            $this->migrateMissingFormNames();
            $this->migrateLegacyConfig();
            $this->retireBackendOnlyForms();
            // The forms, scripts and pieces taken over keep their state as
            // their version of origin before the standard library updates them.
            $this->registerContentTypes();
            $this->setVersionHistoryDefaults();
            $this->keepVersionOrigins();
            $this->importStandardLibrary();
            // After the import: the library is the current one when the copies are pointed to it.
            $this->consolidateStandardLibraryCopies();
            // Once the library is in place, so that its scripts and pieces are filed too.
            $this->migratePackagesToCategories();
            $this->setFormAccessDefaults();
            $this->copyComponentImageAssets();
            $this->removeRenamedBundleFolders();
            $this->protectExistingUploadFolders();
            $this->installPlugins();
            $this->installModules();
            $this->migrateRenamedExtensions();
            $this->registerActionLogExtension();
            $this->cleanupLegacyBreezingFormsAfterInstall();
            $this->reportLegacyPdfCustomisations();
            $this->removeOldUpdateSite();
            $this->cleanupOldConfig();
            $this->purgeCaches('postflight:' . $type);
            $this->verifyInstalledExtensionConsistency($adapter);
        } elseif ($type === 'uninstall') {
            $this->removeBreezingFormsMenuEntries();
            $this->unregisterActionLogExtension();
            $this->unregisterContentTypes();
            $this->cleanupOldConfig();
            $this->cleanupComponentLogFile();
            $this->purgeCaches('postflight:' . $type);
        }

        $durationSeconds = max(0.0, microtime(true) - $this->installStartedAt);
        $actionLabel = strtoupper((string) $type);
        $packageVersion = $this->incomingPackageVersion !== ''
            ? $this->incomingPackageVersion
            : $this->getIncomingVersion($adapter);
        $finishedWithFailure = $this->hasCriticalFailure();
        $finishMessage = ($finishedWithFailure ? '[ERROR] BreezingForms ' : '[OK] BreezingForms ')
            . $actionLabel
            . ($finishedWithFailure ? ' finished with critical issue(s).' : ' finished successfully.')
            . ' ' . htmlspecialchars($this->currentInstalledVersion, ENT_QUOTES, 'UTF-8') . ' → '
            . htmlspecialchars($packageVersion !== '' ? $packageVersion : 'unknown', ENT_QUOTES, 'UTF-8')
            . ' | duration: ' . number_format($durationSeconds, 2, '.', '') . ' s.';

        $this->announce(
            $finishMessage,
            $finishedWithFailure ? 'error' : 'message',
            $finishedWithFailure ? Log::ERROR : Log::INFO
        );

        if ($finishedWithFailure) {
            $summary = $this->getCriticalFailureSummary();
            $this->log(
                'BreezingForms installation/update process finished with critical issue(s)'
                . ($summary !== '' ? ': ' . $summary : '.'),
                Log::ERROR
            );

            // Actually fail the installer instead of silently reporting success -
            // logging alone left Joomla showing "Installation Successful" even
            // when a critical step failed.
            throw new \RuntimeException(
                'BreezingForms NG postflight failed' . ($summary !== '' ? ': ' . $summary : '.')
            );
        }

        $this->log('BreezingForms installation/update process finished successfully.');

        if (in_array($type, ['install', 'update', 'discover_install'], true)) {
            $this->showInstallSummary($adapter, $packageVersion);
        }

        return true;
    }

    /** Keep the existing administrator submenu entry on the canonical Dashboard route. */
    private function migrateAdminDashboardMenuLink(): void
    {
        $db = self::getDatabase();
        $componentId = $this->getComponentExtensionId(self::TARGET_COMPONENT);

        if ($componentId <= 0) {
            $this->log('BFNG component row not found; administrator menu link migration skipped.', Log::WARNING);
            return;
        }

        $oldLink = 'index.php?option=' . self::TARGET_COMPONENT . '&view=packages';
        $newLink = 'index.php?option=' . self::TARGET_COMPONENT . '&view=dashboard';

        try {
            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__menu'))
                    ->set($db->quoteName('link') . ' = ' . $db->quote($newLink))
                    ->where($db->quoteName('client_id') . ' = 1')
                    ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                    ->where($db->quoteName('component_id') . ' = ' . (int) $componentId)
                    ->where($db->quoteName('link') . ' = ' . $db->quote($oldLink))
            );
            $db->execute();
            $updated = (int) $db->getAffectedRows();

            if ($updated > 0) {
                $this->log("Updated {$updated} BFNG administrator menu link(s) to the Dashboard.");
            }
        } catch (\Throwable $exception) {
            $this->log('Unable to update the BFNG administrator menu link: ' . $exception->getMessage(), Log::WARNING);
        }
    }

    /**
     * Deliver the summary through Joomla's message queue so it survives redirects and
     * subsequent installations in a grouped update. Never write HTML to CLI/JSON responses.
     */
    private function showInstallSummary(InstallerAdapter $adapter, string $version): void
    {
        try {
            $app = Factory::getApplication();

            if (!$app->isClient('administrator') || $app->getInput()->getCmd('format', 'html') !== 'html') {
                return;
            }

            $component = JPATH_ADMINISTRATOR . '/components/com_breezingformsng';
            /** @psalm-suppress MissingFile The installer resolves this path from JPATH_ADMINISTRATOR at runtime. */
            require_once $component . '/src/Service/InstallSummary.php';
            $language = $app->getLanguage();
            // The strings of this version: the ones read earlier in the request are those of the previous one.
            $language->load('com_breezingformsng', JPATH_ADMINISTRATOR, null, true);

            $changelog = $adapter->getParent()->getPath('source') . '/com_breezingformsng_changelog.xml';
            $media = Uri::root(true) . '/media/com_breezingformsng';
            $index = 'index.php?option=com_breezingformsng&view=';

            $summary = InstallSummary::render(
                $version,
                $this->installedExtensionStates(),
                is_file($changelog)
                    ? InstallSummary::releaseNotes((string) file_get_contents($changelog), $version)
                    : [],
                static fn (string $key): string => Text::_($key),
                [
                    'logo' => $media . '/images/bf_logo.png',
                    'forms' => $index . 'forms',
                    'samples' => $index . 'packages',
                    'site' => 'https://breezingforms-ng.vcmb.fr',
                    'support' => 'https://github.com/vcmb-cyclo/com_breezingformsng/issues',
                ]
            );
            $app->enqueueMessage($summary, 'message');
            $this->log('Installation summary queued for version ' . $version . '.', Log::INFO);
        } catch (\Throwable $e) {
            $this->log('The installation summary could not be shown: ' . $e->getMessage(), Log::WARNING);
            Factory::getApplication()->enqueueMessage(Text::_('COM_BREEZINGFORMSNG_INSTALL_SUMMARY_UNAVAILABLE'), 'warning');
        }
    }

    /**
     * @return list<array{name: string, enabled: bool}> The module and the plugins of the package
     */
    private function installedExtensionStates(): array
    {
        $db = self::getDatabase();
        $wanted = ['module::mod_breezingformsng'];

        foreach ($this->getPlugins() as $folder => $elements) {
            foreach ($elements as $element) {
                $wanted[] = 'plugin:' . $folder . ':' . $element;
            }
        }

        $query = $db->createQuery()
            ->select($db->quoteName(['type', 'folder', 'element', 'name', 'enabled']))
            ->from($db->quoteName('#__extensions'))
            ->whereIn($db->quoteName('type'), ['module', 'plugin'], ParameterType::STRING)
            ->order($db->quoteName(['type', 'folder', 'element']));
        $language = Factory::getApplication()->getLanguage();
        $states = [];

        foreach ($db->setQuery($query)->loadObjectList() as $extension) {
            if (!in_array($extension->type . ':' . $extension->folder . ':' . $extension->element, $wanted, true)) {
                continue;
            }

            $plugin = $extension->type === 'plugin';
            $file = $plugin
                ? 'plg_' . $extension->folder . '_' . $extension->element
                : (string) $extension->element;
            $language->load($file . '.sys', JPATH_ADMINISTRATOR)
                || $language->load(
                    $file . '.sys',
                    $plugin
                        ? JPATH_PLUGINS . '/' . $extension->folder . '/' . $extension->element
                        : JPATH_SITE . '/modules/' . $extension->element
                );
            // The module carries the bare name of the component: say what it is.
            $name = Text::_((string) $extension->name);
            $states[] = [
                'name' => $plugin ? $name : Text::sprintf('COM_BREEZINGFORMSNG_INSTALL_SUMMARY_MODULE', $name),
                'enabled' => (int) $extension->enabled === 1,
            ];
        }

        return $states;
    }

    /**
     * @return array<string, list<string>>
     */
    private function getPlugins(): array
    {
        $plugins = array();
        $plugins['system'] = array();
        $plugins['system'][] = 'bfcompat';
        $plugins['content'] = ['breezingformsng'];
        $plugins['breezingforms_addons'] = ['mailchimp', 'salesforce', 'dropbox', 'stripe'];
        $plugins['privacy'] = ['breezingformsng'];
        $plugins['webservices'] = ['breezingformsng'];
        return $plugins;
    }

    /**
     * @param string|array<string> $tables
     * @param bool $typeOnly
     * @return array<string, array<string, mixed>>
     */
    public static function getTableFields($tables, $typeOnly = true)
    {
        $results = array();
        settype($tables, 'array');

        $db = self::getDatabase();

        foreach ($tables as $table) {
            $results[$table] = $db->getTableColumns($table, $typeOnly);
        }

        return $results;
    }
}
