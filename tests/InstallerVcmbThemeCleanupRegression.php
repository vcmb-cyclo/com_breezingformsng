<?php

/**
 * Run with Joomla's vendor autoloader and a non-root user:
 * php tests/InstallerVcmbThemeCleanupRegression.php /var/www/html/libraries/vendor/autoload.php
 */

declare(strict_types=1);

require $argv[1];

use Joomla\Filesystem\Folder;

$source = file_get_contents(__DIR__ . '/../script.php');
$start = strpos($source, '    private function removeObsoleteVcmbJ5bTheme(): void');
$end = strpos($source, '    private function removeObsoleteSystemPlugin(): void', $start);
$method = substr($source, $start, $end - $start);
$method = str_replace('private function', 'public function', $method);
$method = str_replace('Log::ERROR', '3', $method);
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
$root = sys_get_temp_dir() . '/bfng-vcmb-theme-cleanup-' . bin2hex(random_bytes(6));
define('JPATH_ROOT', $root);
define('JPATH_SITE', $root);
define('JPATH_ADMINISTRATOR', $root . '/administrator');
$vendor = JPATH_ADMINISTRATOR . '/components/com_breezingformsng/vendor';
$library = $root . '/media/breezingforms/themes/vcmb_j5b';
$protected = [
    $vendor . '/gregwar/captcha/src/Gregwar/Captcha/Font/captcha0.ttf' => 'New VCMB theme',
    $vendor . '/autoload.php' => 'Composer autoloader',
    $vendor . '/phpoffice/phpspreadsheet/src/PhpSpreadsheet/Spreadsheet.php' => 'XLSX export',
    JPATH_ADMINISTRATOR . '/components/com_breezingformsng/config.php' => 'Configuration',
    $root . '/media/com_breezingformsng/images/bfng-easter-egg-2026.webp' => 'Easter Egg',
    $root . '/media/breezingforms/themes/vcmb_j5/theme.css' => 'Retained VCMB theme',
    $root . '/media/breezingforms/themes/custom/theme.css' => 'Custom theme',
    $root . '/forms/example.php' => 'Form data',
    $root . '/sessions/example' => 'Session data',
];
$populate = static function () use ($library): void {
    mkdir($library . '/img', 0755, true);
    file_put_contents($library . '/theme.css', 'Old theme');
    file_put_contents($library . '/img/cancel.png', 'Old image');
};

try {
    foreach ($protected as $file => $content) {
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }
        file_put_contents($file, $content);
    }

    // Fresh installation, or an installation already cleaned: nothing to do.
    $runner->removeObsoleteVcmbJ5bTheme();
    $assert($runner->logs === [], 'A missing theme directory must be a no-op.');

    $populate();
    $runner->removeObsoleteVcmbJ5bTheme();
    $assert(!is_dir($library), 'The obsolete VCMB theme must be removed recursively.');
    $assert(count($runner->logs) === 1 && $runner->logs[0][1] !== 3, 'Successful removal must be logged.');
    $runner->removeObsoleteVcmbJ5bTheme();
    $assert(count($runner->logs) === 1, 'Reinstallation must remain idempotent.');

    // A neighbouring custom theme keeps its folder.
    $populate();
    mkdir(dirname($library) . '/other', 0755);
    file_put_contents(dirname($library) . '/other/keep.php', 'Another package');
    $runner->removeObsoleteVcmbJ5bTheme();
    $assert(!is_dir($library), 'The obsolete theme must be removed.');
    $assert(is_file(dirname($library) . '/other/keep.php'), 'A neighbouring custom theme must be kept.');
    Folder::delete(dirname($library) . '/other');

    // Permission failure is genuine only when the harness runs as non-root.
    $populate();
    chmod($library, 0555);
    $runner->removeObsoleteVcmbJ5bTheme();
    $assert(is_file($library . '/theme.css'), 'Run this test as non-root to reproduce a genuine deletion failure.');
    $last = $runner->logs[array_key_last($runner->logs)];
    $assert($last[1] === 3 && $last[0] !== '', 'A native deletion failure must be logged as an error.');
    chmod($library, 0755);
    $runner->removeObsoleteVcmbJ5bTheme();
    $assert(!is_dir($library), 'Removal must succeed once target permissions are corrected.');

    // A deployment symlink must never cause deletion outside the exact target.
    symlink($vendor . '/gregwar', $library);
    $runner->removeObsoleteVcmbJ5bTheme();
    $assert(!is_link($library), 'A theme symlink itself must be removed.');

    foreach ($protected as $file => $content) {
        $assert(is_file($file) && file_get_contents($file) === $content, 'Protected asset changed: ' . $file);
    }
} finally {
    if (is_dir($library) && !is_link($library)) {
        chmod($library, 0755);
    }
    if (is_dir($root)) {
        Folder::delete($root);
    }
}

echo "PASS: cleanup of the obsolete VCMB theme, missing-directory no-op, reinstall, sibling themes, failure reporting, symlink safety and protected assets preserved.\n";
