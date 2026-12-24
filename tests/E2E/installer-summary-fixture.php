<?php

/**
 * Fixtures used only by the dedicated disposable GitHub installer journey.
 *
 * @package BreezingFormsNG
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('BFNG_INSTALLER_JOURNEY') !== '1') {
    exit(1);
}

require '/var/www/html/configuration.php';

$directory = '/var/www/html/tmp/bfng-summary-fixtures';
$url = 'http://127.0.0.1/tmp/bfng-summary-fixtures';
$config = new JConfig();
$db = new mysqli($config->host, $config->user, $config->password, $config->db);
$prefix = $config->dbprefix;
$package = new ZipArchive();
$package->open('/tmp/com_breezingformsng.zip');
$manifest = simplexml_load_string((string) $package->getFromName('breezingformsng.xml'));
$package->close();
$version = (string) $manifest->version;

if (in_array($argv[1] ?? '', ['pure', 'assert-pure'], true)) {
    $selector = "type = 'plugin' AND ((folder = 'behaviour' AND element IN ('compat', 'compat6')) OR (folder = 'system' AND element = 'bfcompat'))";

    if ($argv[1] === 'pure') {
        $db->query("UPDATE {$prefix}extensions SET enabled = 0 WHERE {$selector}");
    }

    $states = $db->query("SELECT folder, element, enabled FROM {$prefix}extensions WHERE {$selector}")->fetch_all(MYSQLI_ASSOC);

    foreach ($states as $state) {
        if ((int) $state['enabled'] !== 0) {
            throw new RuntimeException('Compatibility must be disabled: ' . $state['folder'] . '/' . $state['element']);
        }
    }

    echo json_encode($states, JSON_THROW_ON_ERROR);
    exit;
}

if (($argv[1] ?? '') === 'prepare') {
    if (!is_dir($directory)) {
        mkdir($directory, 0755, true);
    }

    copy('/tmp/com_breezingformsng.zip', $directory . '/bfng.zip');
    $module = new ZipArchive();
    $module->open($directory . '/probe.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $module->addFromString('mod_bfngsummaryprobe.xml', '<?xml version="1.0"?><extension type="module" client="site" method="upgrade">'
        . '<name>BFNG Summary Probe</name><version>1.0.0</version><description>CI installer fixture</description>'
        . '<files><filename module="mod_bfngsummaryprobe">mod_bfngsummaryprobe.php</filename></files></extension>');
    $module->addFromString('mod_bfngsummaryprobe.php', "<?php\ndefined('_JEXEC') or die;\n");
    $module->close();

    foreach ([['bfng', 'com_breezingformsng', 'component', $version], ['probe', 'mod_bfngsummaryprobe', 'module', '1.0.0']] as [$file, $element, $type, $release]) {
        file_put_contents($directory . '/' . $file . '.xml', '<?xml version="1.0"?><updates><update>'
            . '<name>' . $element . '</name><element>' . $element . '</element><type>' . $type . '</type>'
            . '<version>' . $release . '</version><client>site</client><downloads><downloadurl type="full" format="zip">'
            . $url . '/' . $file . '.zip</downloadurl></downloads><tags><tag>stable</tag></tags>'
            . '<targetplatform name="joomla" version="6.*"/><php_minimum>8.4</php_minimum></update></updates>');
    }

    echo $version;
    exit;
}

if (($argv[1] ?? '') !== 'updates') {
    exit(1);
}

$ids = [];
$elements = ($argv[2] ?? '') === 'grouped'
    ? [['bfng', 'com_breezingformsng', 'component', $version], ['probe', 'mod_bfngsummaryprobe', 'module', '1.0.0']]
    : [['bfng', 'com_breezingformsng', 'component', $version]];

foreach ($elements as [$file, $element, $type, $release]) {
    $extension = $db->query("SELECT extension_id FROM {$prefix}extensions WHERE element = '{$element}' AND type = '{$type}'")->fetch_assoc();

    if ($extension === null) {
        throw new RuntimeException('The fixture extension is not installed: ' . $element);
    }

    $extensionId = (int) $extension['extension_id'];
    $details = $url . '/' . $file . '.xml';
    $statement = $db->prepare("INSERT INTO {$prefix}updates (name, element, type, version, detailsurl, infourl, description, data, extension_id, update_site_id, client_id) VALUES (?, ?, ?, ?, ?, '', '', '', ?, 0, 0)");
    $statement->bind_param('sssssi', $element, $element, $type, $release, $details, $extensionId);
    $statement->execute();
    $ids[] = $db->insert_id;
}

echo json_encode($ids, JSON_THROW_ON_ERROR);
