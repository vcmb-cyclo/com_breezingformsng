<?php

/**
 * Run with Joomla's vendor autoloader and a non-root user:
 * php tests/InstallerVcmbThemeCleanupRegression.php /var/www/html/libraries/vendor/autoload.php
 */

declare(strict_types=1);

require $argv[1];

use Joomla\Filesystem\Folder;

$source = file_get_contents(__DIR__ . '/../script.php');
$start = strpos($source, '    private function migrateLegacyThemeMedia(): void');
$end = strpos($source, '    private function removeObsoleteSystemPlugin(): void', $start);
$method = substr($source, $start, $end - $start);
$method = str_replace('private function', 'public function', $method);
$method = str_replace(['Log::ERROR', 'Log::WARNING'], ['3', '4'], $method);
$runner = eval('use Joomla\\Filesystem\\File; use Joomla\\Filesystem\\Folder;'
    . 'use Joomla\\Filesystem\\Exception\\FilesystemException;'
    . 'use Joomla\\CMS\\Language\\Text;'
    . 'return new class { public array $logs = [];'
    . 'public function log($message, $priority = 6): void { $this->logs[] = [$message, $priority]; }'
    . $method . '};');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$root = sys_get_temp_dir() . '/bfng-theme-migration-' . bin2hex(random_bytes(6));
define('JPATH_ROOT', $root);
define('JPATH_SITE', $root);
define('JPATH_ADMINISTRATOR', $root . '/administrator');
$old = $root . '/media/breezingforms';
$new = $root . '/media/com_breezingformsng';
$vendor = JPATH_ADMINISTRATOR . '/components/com_breezingformsng/vendor';
$protected = [
    $vendor . '/autoload.php' => 'Composer autoloader',
    $vendor . '/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Spreadsheet.php' => 'XLSX export',
    JPATH_ADMINISTRATOR . '/components/com_breezingformsng/config.php' => 'Configuration',
    $new . '/images/bfng-easter-egg-2026.webp' => 'Easter Egg',
    $new . '/themes/vcmb_j5/theme.css' => 'Shipped theme at its new location',
    $old . '/uploads/file.txt' => 'Uploaded file',
    $old . '/pdftpl/custom.php' => 'PDF template',
    $old . '/mailtpl/custom.php' => 'Mail template',
    $old . '/signatures/sig.png' => 'Signature',
    $root . '/forms/example.php' => 'Form data',
    $root . '/sessions/example' => 'Session data',
];
$populate = static function () use ($old): void {
    foreach (['themes/aqua', 'themes/vcmb_j5', 'themes/vcmb_j5b', 'themes-bootstrap5/vcmb_j5b'] as $theme) {
        mkdir($old . '/' . $theme . '/img', 0755, true);
        file_put_contents($old . '/' . $theme . '/theme.css', 'Old theme');
        file_put_contents($old . '/' . $theme . '/img/cancel.png', 'Old image');
    }
    mkdir($old . '/themes/custom', 0755, true);
    file_put_contents($old . '/themes/custom/theme.css', 'Custom');
    mkdir($old . '/themes-bootstrap5/mine', 0755, true);
    file_put_contents($old . '/themes-bootstrap5/mine/theme.css', 'Mine');
};

try {
    foreach ($protected as $file => $content) {
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }
        file_put_contents($file, $content);
    }

    // Fresh installation, or an installation already migrated: nothing to do.
    $runner->migrateLegacyThemeMedia();
    $assert($runner->logs === [], 'A missing theme directory must be a no-op.');

    $populate();
    $runner->migrateLegacyThemeMedia();
    foreach (['themes/aqua', 'themes/vcmb_j5', 'themes/vcmb_j5b', 'themes-bootstrap5/vcmb_j5b'] as $theme) {
        $assert(!is_dir($old . '/' . $theme), 'A shipped theme must leave its old name: ' . $theme);
        $assert(file_get_contents($old . '/' . $theme . '-old/theme.css') === 'Old theme', 'A shipped theme must be renamed, not deleted: ' . $theme);
        $assert(is_file($old . '/' . $theme . '-old/img/cancel.png'), 'The renamed theme must keep its files: ' . $theme);
    }
    $assert(file_get_contents($new . '/themes/custom/theme.css') === 'Custom', 'A custom theme must be moved.');
    $assert(file_get_contents($new . '/themes-bootstrap5/mine/theme.css') === 'Mine', 'A custom Bootstrap theme must be moved.');
    $assert(!is_dir($old . '/themes/custom') && !is_dir($old . '/themes-bootstrap5/mine'), 'A moved custom theme must leave its old place.');
    $assert(file_get_contents($new . '/themes/vcmb_j5/theme.css') === 'Shipped theme at its new location', 'The shipped theme at its new location must not be touched.');

    // Reinstallation stays idempotent: the -old folders are not moved as custom themes.
    $logs = count($runner->logs);
    $runner->migrateLegacyThemeMedia();
    $assert(count($runner->logs) === $logs, 'Reinstallation must remain idempotent.');
    $assert(!is_dir($new . '/themes/aqua-old'), 'A renamed theme must not be taken for a custom theme.');

    // An existing destination is never overwritten.
    mkdir($old . '/themes/custom', 0755, true);
    file_put_contents($old . '/themes/custom/theme.css', 'Older copy');
    $runner->migrateLegacyThemeMedia();
    $assert(file_get_contents($new . '/themes/custom/theme.css') === 'Custom', 'An existing destination must be kept.');
    $assert(is_file($old . '/themes/custom/theme.css'), 'The source must be kept when the destination exists.');
    $assert($runner->logs[array_key_last($runner->logs)][1] === 4, 'The kept source must be reported as a warning.');

    // A shipped theme whose -old name is taken stays in place and is reported.
    mkdir($old . '/themes/aqua', 0755);
    file_put_contents($old . '/themes/aqua/theme.css', 'Reinstalled');
    $runner->migrateLegacyThemeMedia();
    $assert(file_get_contents($old . '/themes/aqua/theme.css') === 'Reinstalled', 'A theme must not replace an existing -old folder.');
    $assert(file_get_contents($old . '/themes/aqua-old/theme.css') === 'Old theme', 'The existing -old folder must be kept.');
    $assert($runner->logs[array_key_last($runner->logs)][1] === 4, 'The kept theme must be reported as a warning.');
    Folder::delete($old . '/themes');

    // A deployment symlink is renamed itself, its target is never touched.
    mkdir($old . '/themes', 0755, true);
    symlink($vendor, $old . '/themes/aqua');
    $runner->migrateLegacyThemeMedia();
    $assert(!is_link($old . '/themes/aqua') && is_link($old . '/themes/aqua-old'), 'A theme symlink itself must be renamed.');
    $assert(is_file($vendor . '/autoload.php'), 'A symlink target must never be touched.');

    foreach ($protected as $file => $content) {
        $assert(is_file($file) && file_get_contents($file) === $content, 'Protected asset changed: ' . $file);
    }
} finally {
    if (is_dir($root)) {
        Folder::delete($root);
    }
}

echo "PASS: legacy theme migration: shipped themes renamed to -old, custom themes moved, missing-directory no-op, reinstall idempotence, no overwrite, symlink safety, runtime data and protected assets preserved.\n";
