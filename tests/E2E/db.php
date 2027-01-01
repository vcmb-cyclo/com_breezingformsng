<?php

/**
 * Reads and sets test data in the Joomla of the journeys, inside its container.
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

require '/var/www/html/configuration.php';

$config = new JConfig();
$db = new mysqli($config->host, $config->user, $config->password, $config->db);
$forms = $config->dbprefix . 'facileforms_forms';
$id = (int) ($argv[2] ?? 0);

switch ($argv[1] ?? '') {
    case 'category-items':
        $package = $db->real_escape_string($argv[2] ?? '');
        $items = [];
        foreach (['forms', 'scripts', 'pieces'] as $list) {
            $library = $list === 'forms' ? '' : ', i.type, SHA2(i.code, 256) AS code_hash';
            $items[$list] = $db->query("SELECT i.id, i.name, i.package, i.catid, c.title AS category_title, c.extension{$library} FROM {$config->dbprefix}facileforms_{$list} i LEFT JOIN {$config->dbprefix}categories c ON c.id = i.catid WHERE i.package = '{$package}' ORDER BY i.id")->fetch_all(MYSQLI_ASSOC);
        }
        echo json_encode($items, JSON_THROW_ON_ERROR);
        break;
    case 'category-trash':
        $db->query("UPDATE {$config->dbprefix}categories SET published = -2 WHERE id = {$id} AND extension IN ('com_breezingformsng', 'com_breezingformsng.scripts', 'com_breezingformsng.pieces')");
        break;
    case 'form-history':
        echo json_encode($db->query("SELECT version_id, version_data FROM {$config->dbprefix}history WHERE item_id = 'com_breezingformsng.form.{$id}' ORDER BY version_id DESC")->fetch_all(MYSQLI_ASSOC));
        break;
    case 'history-data':
        // Only historical form fixtures in this disposable Joomla may be changed.
        $statement = $db->prepare("UPDATE {$config->dbprefix}history SET version_data = ? WHERE version_id = ? AND item_id LIKE 'com_breezingformsng.form.%'");
        $versionData = $argv[3];
        $statement->bind_param('si', $versionData, $id);
        $statement->execute();
        break;
    case 'form-elements':
        echo json_encode($db->query("SELECT * FROM {$config->dbprefix}facileforms_elements WHERE form = {$id} ORDER BY id")->fetch_all(MYSQLI_ASSOC));
        break;
    case 'form':
        $form = $db->query("SELECT * FROM {$forms} WHERE id = {$id}")->fetch_assoc();
        $form['records'] = (int) $db->query("SELECT COUNT(*) c FROM {$config->dbprefix}facileforms_records WHERE form = {$id}")->fetch_assoc()['c'];
        $form['history'] = (int) $db->query("SELECT COUNT(*) c FROM {$config->dbprefix}history WHERE item_id = 'com_breezingformsng.form.{$id}'")->fetch_assoc()['c'];
        echo json_encode($form);
        break;
    case 'package-form':
        $package = $db->real_escape_string($argv[2] ?? '');
        echo json_encode($db->query("SELECT id, name, published, runmode FROM {$forms} WHERE package = '{$package}' LIMIT 1")->fetch_assoc());
        break;
    case 'set':
        $db->query("UPDATE {$forms} SET `" . $db->real_escape_string($argv[3]) . "` = '" . $db->real_escape_string($argv[4]) . "' WHERE id = {$id}");
        break;
    case 'plugin':
        // plugin <folder> <element> [enabled]: prints the state, after setting it when given.
        $folder = $db->real_escape_string($argv[2] ?? '');
        $element = $db->real_escape_string($argv[3] ?? '');
        $where = "type = 'plugin' AND folder = '{$folder}' AND element = '{$element}'";
        if (isset($argv[4])) {
            $db->query("UPDATE {$config->dbprefix}extensions SET enabled = " . (int) $argv[4] . " WHERE {$where}");
        }
        echo json_encode($db->query("SELECT enabled FROM {$config->dbprefix}extensions WHERE {$where}")->fetch_assoc());
        break;
    case 'probe-plugin':
        // probe-plugin <element>: a former-BreezingForms-style system plugin, with its files, to uninstall. Prints its id.
        $element = preg_replace('/[^a-z0-9]/', '', strtolower($argv[2] ?? 'breezingformsprobe'));
        $directory = "/var/www/html/plugins/system/{$element}";
        $manifest = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<extension type=\"plugin\" group=\"system\" method=\"upgrade\">\n"
            . "<name>{$element}</name><version>1.0.0</version><description>Probe plugin of the former BreezingForms.</description>\n"
            . "<files><filename plugin=\"{$element}\">{$element}.php</filename></files>\n</extension>\n";
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        file_put_contents("{$directory}/{$element}.xml", $manifest);
        file_put_contents("{$directory}/{$element}.php", "<?php\ndefined('_JEXEC') or die;\n");
        foreach ([$directory, "{$directory}/{$element}.xml", "{$directory}/{$element}.php"] as $path) {
            chown($path, 'www-data');
            chgrp($path, 'www-data');
        }
        $extensions = $config->dbprefix . 'extensions';
        $existing = $db->query("SELECT extension_id FROM {$extensions} WHERE type = 'plugin' AND folder = 'system' AND element = '{$element}'")->fetch_assoc();
        if ($existing === null) {
            $cache = $db->real_escape_string(json_encode(['name' => $element, 'version' => '1.0.0', 'description' => 'Probe plugin of the former BreezingForms.']));
            $db->query("INSERT INTO {$extensions} (name, type, element, folder, client_id, enabled, access, protected, locked, manifest_cache, params, custom_data, ordering, state) VALUES ('{$element}', 'plugin', '{$element}', 'system', 0, 1, 1, 0, 0, '{$cache}', '{}', '', 0, 0)");
            $existing = ['extension_id' => $db->insert_id];
        }
        echo (int) $existing['extension_id'];
        break;
    case 'extension-delete':
        // extension-delete <id>: drops a probe registration left by a failed journey.
        $db->query("DELETE FROM {$config->dbprefix}extensions WHERE extension_id = {$id}");
        break;
    case 'probe-template':
        $element = 'atum_breezingformse2e_' . bin2hex(random_bytes(6));
        $db->query("INSERT INTO {$config->dbprefix}extensions (name, type, element, folder, client_id, enabled, access, protected, locked, manifest_cache, params, custom_data, ordering, state) VALUES ('{$element}', 'template', '{$element}', '', 1, 1, 1, 0, 0, '{}', '{}', '', 0, 0)");
        echo json_encode(['id' => $db->insert_id, 'element' => $element]);
        break;
    case 'extension-exists':
        // extension-exists <id>: 1 when the row is still registered.
        echo (int) $db->query("SELECT COUNT(*) c FROM {$config->dbprefix}extensions WHERE extension_id = {$id}")->fetch_assoc()['c'];
        break;
    case 'sample-form':
        // sample-form <name>: a form with a text element, created once; prints its id.
        $name = $db->real_escape_string($argv[2] ?? '');
        $form = $db->query("SELECT id FROM {$forms} WHERE name = '{$name}'")->fetch_assoc();
        if ($form === null) {
            $category = $db->query("SELECT id FROM {$config->dbprefix}categories WHERE extension = 'com_breezingformsng' AND alias = 'uncategorised' AND published = 1")->fetch_assoc();
            if ($category === null) {
                throw new RuntimeException('The sample form needs the installed Uncategorised category.');
            }
            $categoryId = (int) $category['id'];
            $db->query("INSERT INTO {$forms} (name, title, catid, published, pages, emailadr, mailchimp_api_key) VALUES ('{$name}', 'Sample {$name}', {$categoryId}, 1, 1, 'owner@example.invalid', 'secret-key')");
            $formId = $db->insert_id;
            $db->query("INSERT INTO {$config->dbprefix}facileforms_elements (form, page, ordering, published, name, title, type, data1, data2, data3) VALUES ({$formId}, 1, 1, 1, 'email', 'Email', 'Text', '', '', '')");
            $form = ['id' => $formId];
        }
        echo (int) $form['id'];
        break;
    case 'legacy-fixture':
        // legacy-fixture <mode>: isolated test data, including an old submission.
        $mode = $argv[2] ?? '';
        if (!in_array($mode, ['easy', 'classic', 'unsupported', 'select', 'notifications', 'radio', 'radio-ambiguous'], true)) {
            throw new InvalidArgumentException('Invalid fixture mode');
        }
        $name = 'e2e_legacy_' . bin2hex(random_bytes(6));
        $package = $mode === 'easy' ? 'EasyModeForms' : 'ClassicForms';
        $template = $mode === 'easy' ? '<div>Legacy Easy Mode</div>' : '';
        $template = $db->real_escape_string($template);
        $db->query("INSERT INTO {$forms} (name, title, package, template_code, template_code_processed, template_areas, published, pages, emailntf, emailadr) VALUES ('{$name}', '{$name}', '{$package}', '{$template}', '{$template}', '[]', 1, 1, 0, '')");
        $formId = (int) $db->insert_id;
        $type = match ($mode) {
            'unsupported' => 'Query List',
            'select' => 'Select List',
            'radio', 'radio-ambiguous' => 'Radio Button',
            default => 'Text',
        };
        $elementName = match ($mode) {
            'unsupported' => '<img src=x onerror=alert(1)>',
            'radio', 'radio-ambiguous' => 'contact_method',
            default => 'first_name',
        };
        $elementName = $db->real_escape_string($elementName);
        $data1 = match ($mode) {
            'select' => '1',
            'radio', 'radio-ambiguous' => 'email',
            default => 'initial',
        };
        $data2 = match ($mode) {
            'select' => "0;One;one\n1;Two;two",
            'radio', 'radio-ambiguous' => 'Email',
            default => '',
        };
        $data2 = $db->real_escape_string($data2);
        $checked = in_array($mode, ['radio', 'radio-ambiguous'], true) ? 1 : 0;
        $db->query("INSERT INTO {$config->dbprefix}facileforms_elements (form, page, ordering, published, name, title, type, data1, data2, data3, flag1) VALUES ({$formId}, 1, 1, 1, '{$elementName}', 'First name', '{$type}', '{$data1}', '{$data2}', '', {$checked})");
        if (in_array($mode, ['radio', 'radio-ambiguous'], true)) {
            // More than one selected row makes the legacy choice ambiguous.
            $checkedSecond = $mode === 'radio-ambiguous' ? 1 : 0;
            $db->query("INSERT INTO {$config->dbprefix}facileforms_elements (form, page, ordering, published, name, title, type, data1, data2, data3, flag1) VALUES ({$formId}, 1, 2, 1, 'contact_method', 'First name', 'Radio Button', 'phone', 'Phone', '', {$checkedSecond})");
        }
        if ($mode === 'notifications') {
            // Legacy mode 1 sends to the site address, incompatible with an explicit address.
            $db->query("UPDATE {$forms} SET emailntf = 1, emailadr = 'owner@example.invalid' WHERE id = {$formId}");
        }
        $db->query("INSERT INTO {$config->dbprefix}facileforms_records (form, name, title, browser) VALUES ({$formId}, '{$name}', '{$name}', 'test')");
        echo json_encode(['id' => $formId, 'name' => $name]);
        break;
    case 'legacy-template-create':
    case 'legacy-template-remove':
        // Only touch test-owned names; never remove a runtime template belonging to a user.
        $name = (string) ($argv[2] ?? '');
        if (!preg_match('/^e2e_legacy_[a-f0-9]{12}$/D', $name)) {
            throw new InvalidArgumentException('Invalid fixture name');
        }
        $directory = '/var/www/html/media/breezingforms/mailtpl';
        $path = $directory . '/' . $name . '.html.php';
        if ($argv[1] === 'legacy-template-create') {
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new RuntimeException('Could not create test template directory');
            }
            if (file_exists($path) || file_put_contents($path, '<?php // e2e fixture') === false) {
                throw new RuntimeException('Could not create test template');
            }
        } elseif (is_file($path) && !unlink($path)) {
            throw new RuntimeException('Could not remove test template');
        }
        break;
    case 'access-profiles':
        // On disposable or development installations: give three core groups one access profile each, on top of
        // "Access Administration Interface" and the right to open the component. Author: nothing more; Editor
        // (its child): the code right; Manager (another branch): the configuration right. Returns the exact rules.
        $original = [];
        foreach (['root.1', 'com_breezingformsng'] as $name) {
            $original[$name] = $db->query("SELECT rules FROM {$config->dbprefix}assets WHERE name = '{$name}'")->fetch_assoc()['rules'];
        }
        $root = json_decode($original['root.1'], true, 512, JSON_THROW_ON_ERROR);
        $component = json_decode($original['com_breezingformsng'], true, 512, JSON_THROW_ON_ERROR);
        foreach (['Author', 'Editor', 'Manager'] as $title) {
            $group = (string) $db->query("SELECT id FROM {$config->dbprefix}usergroups WHERE title = '{$title}'")->fetch_assoc()['id'];
            $root['core.login.admin'][$group] = 1;
            $component['core.manage'][$group] = 1;
            if ($title === 'Editor') {
                $component['breezingformsng.code'][$group] = 1;
            }
            if ($title === 'Manager') {
                $component['breezingformsng.configuration'][$group] = 1;
            }
        }
        foreach (['root.1' => $root, 'com_breezingformsng' => $component] as $name => $rules) {
            $json = $db->real_escape_string(json_encode($rules, JSON_THROW_ON_ERROR));
            $db->query("UPDATE {$config->dbprefix}assets SET rules = '{$json}' WHERE name = '{$name}'");
        }
        echo base64_encode(json_encode($original, JSON_THROW_ON_ERROR));
        break;
    case 'access-profiles-restore':
        $original = json_decode((string) base64_decode((string) ($argv[2] ?? ''), true), true, 512, JSON_THROW_ON_ERROR);
        foreach (['root.1', 'com_breezingformsng'] as $name) {
            $json = $db->real_escape_string($original[$name]);
            $db->query("UPDATE {$config->dbprefix}assets SET rules = '{$json}' WHERE name = '{$name}'");
        }
        break;
    case 'legacy-manager-deny':
        // On disposable test installations only, deny create to the Manager
        // group while keeping access to the component. Return the exact rules
        // so the caller can restore them even if the browser assertion fails.
        $asset = $db->query("SELECT rules FROM {$config->dbprefix}assets WHERE name = 'com_breezingformsng'")->fetch_assoc();
        $manager = $db->query("SELECT id FROM {$config->dbprefix}usergroups WHERE title = 'Manager'")->fetch_assoc();
        if ($asset === null || $manager === null) {
            throw new RuntimeException('Missing component asset or Manager group');
        }
        $rules = json_decode($asset['rules'], true, 512, JSON_THROW_ON_ERROR);
        $group = (string) $manager['id'];
        $rules['core.manage'][$group] = 1;
        $rules['core.edit'][$group] = 1;
        $rules['core.create'][$group] = 0;
        $updated = $db->real_escape_string(json_encode($rules, JSON_THROW_ON_ERROR));
        $db->query("UPDATE {$config->dbprefix}assets SET rules = '{$updated}' WHERE name = 'com_breezingformsng'");
        echo base64_encode($asset['rules']);
        break;
    case 'legacy-manager-restore':
        $original = base64_decode((string) ($argv[2] ?? ''), true);
        if ($original === false || !is_array(json_decode($original, true))) {
            throw new InvalidArgumentException('Invalid original access rules');
        }
        $original = $db->real_escape_string($original);
        $db->query("UPDATE {$config->dbprefix}assets SET rules = '{$original}' WHERE name = 'com_breezingformsng'");
        break;
    case 'legacy-snapshot':
        // legacy-snapshot <form-id>: include originals, submissions and all conversion copies.
        $form = $db->query("SELECT * FROM {$forms} WHERE id = {$id}")->fetch_assoc();
        $elements = $db->query("SELECT * FROM {$config->dbprefix}facileforms_elements WHERE form = {$id} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
        $records = $db->query("SELECT * FROM {$config->dbprefix}facileforms_records WHERE form = {$id} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
        $prefix = 'quickmode_' . $id . '_';
        $prefix = $db->real_escape_string($prefix);
        $copies = $db->query("SELECT * FROM {$forms} WHERE LEFT(name, CHAR_LENGTH('{$prefix}')) = '{$prefix}' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
        foreach ($copies as &$copy) {
            $copyId = (int) $copy['id'];
            $copy['elements'] = $db->query("SELECT * FROM {$config->dbprefix}facileforms_elements WHERE form = {$copyId} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
            $copy['records'] = (int) $db->query("SELECT COUNT(*) c FROM {$config->dbprefix}facileforms_records WHERE form = {$copyId}")->fetch_assoc()['c'];
        }
        unset($copy);
        echo json_encode(compact('form', 'elements', 'records', 'copies'));
        break;
    case 'api-token':
        // api-token <username>: gives the user a new Joomla API token, as the User - Joomla API Token plugin does.
        $user = $db->query("SELECT id FROM {$config->dbprefix}users WHERE username = '" . $db->real_escape_string($argv[2] ?? '') . "'")->fetch_assoc();
        $userId = (int) $user['id'];
        $seed = random_bytes(32);
        $profiles = $config->dbprefix . 'user_profiles';
        $db->query("DELETE FROM {$profiles} WHERE user_id = {$userId} AND profile_key LIKE 'joomlatoken.%'");
        $db->query("INSERT INTO {$profiles} (user_id, profile_key, profile_value, ordering) VALUES ({$userId}, 'joomlatoken.token', '" . base64_encode($seed) . "', 1), ({$userId}, 'joomlatoken.enabled', '1', 2)");
        echo base64_encode('sha256:' . $userId . ':' . hash_hmac('sha256', $seed, $config->secret));
        break;
    case 'forms-count':
        // forms-count [package]: how many forms there are, and how many in the package.
        $package = $db->real_escape_string($argv[2] ?? '');
        echo json_encode([
            'all' => (int) $db->query("SELECT COUNT(*) c FROM {$forms}")->fetch_assoc()['c'],
            'package' => (int) $db->query("SELECT COUNT(*) c FROM {$forms} WHERE package = '{$package}'")->fetch_assoc()['c'],
            'elements' => (int) $db->query("SELECT COUNT(*) c FROM {$config->dbprefix}facileforms_elements")->fetch_assoc()['c'],
        ]);
        break;
    case 'record':
        // record <id> | record last <formId>: a record, with its state and payment transaction.
        $records = $config->dbprefix . 'facileforms_records';
        $where = ($argv[2] ?? '') === 'last'
            ? 'form = ' . (int) ($argv[3] ?? 0) . ' ORDER BY id DESC LIMIT 1'
            : "id = {$id}";
        echo json_encode($db->query("SELECT id, form, state, paypal_tx_id FROM {$records} WHERE {$where}")->fetch_assoc());
        break;
    case 'rules-count':
        // rules-count <package>: the Integrator rules of the forms of a package.
        $package = $db->real_escape_string($argv[2] ?? '');
        echo (int) $db->query("SELECT COUNT(*) c FROM {$config->dbprefix}facileforms_integrator_rules r JOIN {$forms} f ON f.id = r.form_id WHERE f.package = '{$package}'")->fetch_assoc()['c'];
        break;
    case 'create-integrator-rule':
        // create-integrator-rule <form id>: a minimal disposable rule for ACL journeys.
        $name = 'e2e_security_' . bin2hex(random_bytes(4));
        $db->query("INSERT INTO {$config->dbprefix}facileforms_integrator_rules (name, form_id, reference_table, type, published) VALUES ('{$name}', {$id}, 'users', 'insert', 1)");
        echo $db->insert_id;
        break;
    case 'integrator-rule-state':
        // integrator-rule-state <rule id>: current state of one disposable rule.
        $ruleId = (int) ($argv[2] ?? 0);
        echo (int) $db->query("SELECT published FROM {$config->dbprefix}facileforms_integrator_rules WHERE id = {$ruleId}")->fetch_assoc()['published'];
        break;
    case 'set-integrator-rule-state':
        // set-integrator-rule-state <rule id> <state>: seed a trashed ACL fixture.
        $ruleId = (int) ($argv[2] ?? 0);
        $state = (int) ($argv[3] ?? 0);
        if (!in_array($state, [-2, 1], true)) {
            throw new RuntimeException('Unsupported fixture state.');
        }
        $db->query("UPDATE {$config->dbprefix}facileforms_integrator_rules SET published = {$state} WHERE id = {$ruleId}");
        break;
    case 'delete-integrator-rule':
        // delete-integrator-rule <rule id>: remove a disposable ACL fixture.
        $ruleId = (int) ($argv[2] ?? 0);
        $db->query("DELETE FROM {$config->dbprefix}facileforms_integrator_rules WHERE id = {$ruleId}");
        break;
    case 'records-count':
        // records-count <form id>
        echo (int) $db->query("SELECT COUNT(*) c FROM {$config->dbprefix}facileforms_records WHERE form = {$id}")->fetch_assoc()['c'];
        break;
    case 'set-payment':
        // set-payment <record id>: a known payment on a disposable test record.
        $records = $config->dbprefix . 'facileforms_records';
        $db->query("UPDATE {$records} SET paypal_tx_id = 'PayPal: e2e-transfer', paypal_payment_date = '2026-01-01 10:00:00', paypal_testaccount = 1, paypal_download_tries = 2 WHERE id = {$id}");
        break;
    case 'add-element':
        // add-element <form id> <name> <title>: a text element at the end of the form; prints its id.
        $elements = $config->dbprefix . 'facileforms_elements';
        $name = $db->real_escape_string($argv[3] ?? '');
        $title = $db->real_escape_string($argv[4] ?? '');
        $db->query("INSERT INTO {$elements} (form, page, ordering, published, name, title, type, data1, data2, data3) VALUES ({$id}, 1, 9, 1, '{$name}', '{$title}', 'Text', '', '', '')");
        echo $db->insert_id;
        break;
    case 'sample-record':
        // sample-record <form id> <element name> <value>: a record with one submitted value; prints its id.
        $name = $db->real_escape_string($argv[3] ?? '');
        $value = $db->real_escape_string($argv[4] ?? '');
        $element = $db->query("SELECT id, title, type FROM {$config->dbprefix}facileforms_elements WHERE form = {$id} AND name = '{$name}'")->fetch_assoc();
        $db->query("INSERT INTO {$config->dbprefix}facileforms_records (submitted, form, title, name, ip, browser, state) VALUES ('2026-01-02 03:04:05', {$id}, 'Sample', 'sample', '127.0.0.1', '', 1)");
        $recordId = $db->insert_id;
        $db->query("INSERT INTO {$config->dbprefix}facileforms_subrecords (record, element, title, name, type, value) VALUES ({$recordId}, {$element['id']}, '{$db->real_escape_string($element['title'])}', '{$name}', '{$element['type']}', '{$value}')");
        echo $recordId;
        break;
    case 'orphan-parents-fixture':
        // orphan-parents-fixture <existing form id>: two missing forms with two elements and records each, and one
        // record of the existing form that must stay. Prints the ids as JSON.
        $prefix = $config->dbprefix;
        $missing = [1999999961, 1999999962];
        $recordIds = [];
        foreach ($missing as $index => $formId) {
            for ($n = 1; $n <= 2; $n++) {
                $db->query("INSERT INTO {$prefix}facileforms_elements (form, page, ordering, published, name, title, type) VALUES ({$formId}, 1, {$n}, 1, 'orphan_{$formId}_{$n}', 'Orphan', 'Text')");
            }
            for ($n = 1; $n <= $index + 1; $n++) {
                $db->query("INSERT INTO {$prefix}facileforms_records (submitted, form, title, name, ip, browser, state) VALUES ('2026-01-02 03:04:05', {$formId}, 'Orphan', 'orphan', '127.0.0.1', '', 1)");
                $recordId = $db->insert_id;
                $db->query("INSERT INTO {$prefix}facileforms_subrecords (record, element, title, name, type, value) VALUES ({$recordId}, 1, 'Orphan', 'orphan_value', 'Text', 'x')");
                $recordIds[$formId][] = $recordId;
            }
        }
        $db->query("INSERT INTO {$prefix}facileforms_records (submitted, form, title, name, ip, browser, state) VALUES ('2026-01-02 03:04:05', {$id}, 'Kept', 'kept', '127.0.0.1', '', 1)");
        $kept = $db->insert_id;
        $db->query("INSERT INTO {$prefix}facileforms_subrecords (record, element, title, name, type, value) VALUES ({$kept}, 1, 'Kept', 'kept_value', 'Text', 'kept')");
        echo json_encode(['forms' => $missing, 'records' => $recordIds, 'kept' => $kept]);
        break;
    case 'orphan-parents-counts':
        // orphan-parents-counts <kept record id>: what is left of the fixture of orphan-parents-fixture.
        $prefix = $config->dbprefix;
        $count = static fn (string $sql): int => (int) $db->query($sql)->fetch_row()[0];
        echo json_encode([
            'elements' => [
                1999999961 => $count("SELECT COUNT(*) FROM {$prefix}facileforms_elements WHERE form = 1999999961"),
                1999999962 => $count("SELECT COUNT(*) FROM {$prefix}facileforms_elements WHERE form = 1999999962"),
            ],
            'records' => [
                1999999961 => $count("SELECT COUNT(*) FROM {$prefix}facileforms_records WHERE form = 1999999961"),
                1999999962 => $count("SELECT COUNT(*) FROM {$prefix}facileforms_records WHERE form = 1999999962"),
            ],
            'trashed' => [
                1999999961 => $count("SELECT COUNT(*) FROM {$prefix}facileforms_records WHERE form = 1999999961 AND state = -2"),
                1999999962 => $count("SELECT COUNT(*) FROM {$prefix}facileforms_records WHERE form = 1999999962 AND state = -2"),
            ],
            'keptState' => $count("SELECT COUNT(*) FROM {$prefix}facileforms_records WHERE id = {$id} AND state = 1"),
            'values' => $count("SELECT COUNT(*) FROM {$prefix}facileforms_subrecords WHERE name = 'orphan_value'"),
            'kept' => $count("SELECT COUNT(*) FROM {$prefix}facileforms_subrecords WHERE record = {$id} AND name = 'kept_value'"),
        ]);
        break;
    case 'orphan-parents-clean':
        // orphan-parents-clean <kept record id>: removes what a failed journey left.
        $prefix = $config->dbprefix;
        $db->query("DELETE FROM {$prefix}facileforms_subrecords WHERE name IN ('orphan_value', 'kept_value')");
        $db->query("DELETE FROM {$prefix}facileforms_records WHERE form IN (1999999961, 1999999962) OR id = {$id}");
        $db->query("DELETE FROM {$prefix}facileforms_elements WHERE form IN (1999999961, 1999999962)");
        break;
    case 'delete-form':
        // delete-form <id>: the form and its elements are gone, its records and their values stay.
        $db->query("DELETE FROM {$config->dbprefix}facileforms_elements WHERE form = {$id}");
        $db->query("DELETE FROM {$forms} WHERE id = {$id}");
        break;
    case 'element-value':
        // element-value <form id> <element name> <value>: the initial value, as the form editor stores it
        // in the element row and in the QuickMode tree.
        $name = (string) ($argv[3] ?? '');
        $value = (string) ($argv[4] ?? '');
        $escapedName = $db->real_escape_string($name);
        $db->query("UPDATE {$config->dbprefix}facileforms_elements SET data1 = '" . $db->real_escape_string($value) . "' WHERE form = {$id} AND name = '{$escapedName}'");
        $tree = json_decode(base64_decode($db->query("SELECT template_code FROM {$forms} WHERE id = {$id}")->fetch_assoc()['template_code']), true);
        $set = static function (array &$node) use (&$set, $name, $value): void {
            if (($node['properties']['bfName'] ?? null) === $name) {
                $node['properties']['value'] = $value;
            }
            foreach ($node['children'] ?? [] as $index => $child) {
                $set($node['children'][$index]);
            }
        };
        $set($tree);
        $db->query("UPDATE {$forms} SET template_code = '" . base64_encode((string) json_encode($tree)) . "' WHERE id = {$id}");
        break;
    case 'form-values':
        // form-values <form id>: every submitted value of the form, in the order stored.
        $rows = $db->query("SELECT s.name, s.value FROM {$config->dbprefix}facileforms_subrecords s JOIN {$config->dbprefix}facileforms_records r ON r.id = s.record WHERE r.form = {$id} ORDER BY s.id")->fetch_all(MYSQLI_ASSOC);
        echo json_encode($rows);
        break;
    case 'subrecords':
        // subrecords <record id>: the submitted values of a record, as name => value.
        $rows = $db->query("SELECT name, value FROM {$config->dbprefix}facileforms_subrecords WHERE record = {$id} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
        echo json_encode(array_column($rows, 'value', 'name'));
        break;
    case 'create-user':
        // create-user <username> <password> <group id>: a user of that group only, created again each time.
        $username = $db->real_escape_string($argv[2] ?? '');
        $hash = $db->real_escape_string(password_hash($argv[3] ?? '', PASSWORD_BCRYPT));
        $users = $config->dbprefix . 'users';
        $map = $config->dbprefix . 'user_usergroup_map';
        $db->query("DELETE FROM {$map} WHERE user_id IN (SELECT id FROM {$users} WHERE username = '{$username}')");
        $db->query("DELETE FROM {$users} WHERE username = '{$username}'");
        $db->query("INSERT INTO {$users} (name, username, email, password, block, sendEmail, registerDate, params, activation, otpKey, otep, authProvider) VALUES ('{$username}', '{$username}', '{$username}@example.invalid', '{$hash}', 0, 0, NOW(), '{}', '', '', '', '')");
        $userId = $db->insert_id;
        $db->query("INSERT INTO {$map} (user_id, group_id) VALUES ({$userId}, " . (int) ($argv[4] ?? 2) . ')');
        echo $userId;
        break;
    case 'api-access':
        // api-access <group id> <0|1>: lets the group log in to the API and hold a Joomla API token.
        $group = (int) ($argv[2] ?? 0);
        $allowed = ($argv[3] ?? '') === '1';
        $assets = $config->dbprefix . 'assets';
        $rules = json_decode($db->query("SELECT rules FROM {$assets} WHERE name = 'root.1'")->fetch_assoc()['rules'], true);
        unset($rules['core.login.api'][$group]);
        if ($allowed) {
            $rules['core.login.api'][$group] = 1;
        }
        $db->query("UPDATE {$assets} SET rules = '" . $db->real_escape_string(json_encode($rules)) . "' WHERE name = 'root.1'");
        $extensions = $config->dbprefix . 'extensions';
        $where = "type = 'plugin' AND folder = 'user' AND element = 'token'";
        $params = json_decode($db->query("SELECT params FROM {$extensions} WHERE {$where}")->fetch_assoc()['params'], true) ?: [];
        $groups = array_diff(array_map('intval', (array) ($params['allowedUserGroups'] ?? [8])), [$group]);
        $params['allowedUserGroups'] = array_values($allowed ? [...$groups, $group] : $groups);
        $db->query("UPDATE {$extensions} SET params = '" . $db->real_escape_string(json_encode($params)) . "' WHERE {$where}");
        echo 'ok';
        break;
    case 'read-component-rules':
        echo $db->query("SELECT rules FROM {$config->dbprefix}assets WHERE name = 'com_breezingformsng'")->fetch_row()[0];
        break;
    case 'component-rules':
        // component-rules <json>: the permissions of the component, as the Permissions tab stores them.
        $db->query("UPDATE {$config->dbprefix}assets SET rules = '" . $db->real_escape_string($argv[2] ?? '{}') . "' WHERE name = 'com_breezingformsng'");
        echo $db->affected_rows >= 0 ? 'ok' : 'failed';
        break;
    case 'audit-orphan-fixture':
        // Only used on a disposable site: two existing records and two missing records.
        $other = (int) ($argv[3] ?? 0);
        $subrecords = $config->dbprefix . 'facileforms_subrecords';
        $rows = [[$id, 0], [$id, 1999999990], [$other, 1999999990], [1999999999, 0], [1999999999, 1999999990]];
        $ids = [];
        foreach ($rows as [$record, $element]) {
            $db->query("INSERT INTO {$subrecords} (record, element, title, name, type, value) VALUES ({$record}, {$element}, 'Audit fixture', 'audit_fixture', 'Text', 'kept')");
            $ids[] = (int) $db->insert_id;
        }
        echo json_encode($ids);
        break;
    case 'subrecords-delete':
        // subrecords-delete <id>...: removes the given rows, so that a journey leaves no fixture behind.
        $subrecords = $config->dbprefix . 'facileforms_subrecords';
        $list = implode(',', array_map('intval', array_slice($argv, 2)));
        if ($list !== '') {
            $db->query("DELETE FROM {$subrecords} WHERE id IN ({$list})");
        }
        break;
    case 'audit-orphan-fixture-rows':
        $subrecords = $config->dbprefix . 'facileforms_subrecords';
        $rows = $db->query("SELECT id FROM {$subrecords} WHERE name = 'audit_fixture' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
        echo json_encode(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        break;
    case 'pay-twice':
        // pay-twice <record id>: the payment storage of the Stripe return and webhook, run twice on a real database.
        // Joomla's framework reuses the name $config: the table prefix is kept first.
        $records = $config->dbprefix . 'facileforms_records';
        define('_JEXEC', 1);
        define('JPATH_BASE', '/var/www/html');
        $_SERVER['HTTP_HOST'] = 'localhost';
        require JPATH_BASE . '/includes/defines.php';
        require JPATH_BASE . '/includes/framework.php';
        require_once JPATH_BASE . '/components/com_breezingformsng/src/Service/Callback/PaymentRecordService.php';
        $service = new \Vcmb\Component\BreezingformsNG\Site\Service\Callback\PaymentRecordService(
            \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class)
        );
        $first = $service->storeTransactionOnce($id, 'Stripe: pi_first', '2026-01-01 10:00:00', 1);
        $second = $service->storeTransactionOnce($id, 'Stripe: pi_replay', '2026-01-02 10:00:00', 1);
        $row = $db->query("SELECT paypal_tx_id, paypal_payment_date FROM {$records} WHERE id = {$id}")->fetch_assoc();
        echo json_encode(['first' => $first, 'second' => $second] + $row);
        break;
    case 'opt-record':
        // opt-record <form id> <token>: a submission waiting for its double opt-in link; an empty token is a record saved without one. Prints its id.
        $db->query("INSERT INTO {$config->dbprefix}facileforms_records (submitted, form, title, name, ip, browser, state, opted, opt_token) VALUES ('2026-01-02 03:04:05', {$id}, 'Opt', 'opt', '127.0.0.1', '', 1, 0, '" . $db->real_escape_string($argv[3] ?? '') . "')");
        echo $db->insert_id;
        break;
    case 'opt-state':
        // opt-state <record id>: what the opt-in or opt-out links did to the record.
        echo json_encode($db->query("SELECT opted, opt_ip, opt_date, opt_token FROM {$config->dbprefix}facileforms_records WHERE id = {$id}")->fetch_assoc());
        break;
    case 'package-code':
        // package-code <package>: the scripts and pieces of a package, and the code columns of its forms.
        $package = $db->real_escape_string($argv[2] ?? '');
        echo json_encode([
            'scripts' => (int) $db->query("SELECT COUNT(*) c FROM {$config->dbprefix}facileforms_scripts WHERE package = '{$package}'")->fetch_assoc()['c'],
            'pieces' => (int) $db->query("SELECT COUNT(*) c FROM {$config->dbprefix}facileforms_pieces WHERE package = '{$package}'")->fetch_assoc()['c'],
            'forms' => $db->query("SELECT name, script1code, script2code, piece1code, piece2code, piece3code, piece4code FROM {$forms} WHERE package = '{$package}'")->fetch_all(MYSQLI_ASSOC),
        ]);
        break;
    case 'scripts-named':
        // scripts-named <name>: every script of this name, with its package, state and code.
        echo json_encode($db->query("SELECT id, package, name, published, code FROM {$config->dbprefix}facileforms_scripts WHERE name = '" . $db->real_escape_string($argv[2] ?? '') . "' ORDER BY id")->fetch_all(MYSQLI_ASSOC));
        break;
    case 'script-set':
        // script-set <id> <column> <value>: one column of one script.
        $db->query("UPDATE {$config->dbprefix}facileforms_scripts SET `" . $db->real_escape_string($argv[3] ?? '') . "` = '" . $db->real_escape_string($argv[4] ?? '') . "' WHERE id = {$id}");
        break;
    case 'script-delete':
        $db->query("DELETE FROM {$config->dbprefix}facileforms_scripts WHERE id = {$id}");
        break;
    case 'script-packages':
        // script-packages <form id>: "package/name" of every script the elements of a form call.
        $scripts = $config->dbprefix . 'facileforms_scripts';
        $rows = $db->query("SELECT DISTINCT CONCAT(s.package, '/', s.name) ref FROM {$config->dbprefix}facileforms_elements e JOIN {$scripts} s ON s.id IN (e.script1id, e.script2id, e.script3id) WHERE e.form = {$id} ORDER BY ref")->fetch_all(MYSQLI_ASSOC);
        echo json_encode(array_column($rows, 'ref'));
        break;
    case 'set-element':
        // set-element <form id> <name> <column> <value>: one column of an element of a disposable form.
        $db->query("UPDATE {$config->dbprefix}facileforms_elements SET `" . $db->real_escape_string($argv[4] ?? '') . "` = '" . $db->real_escape_string($argv[5] ?? '') . "' WHERE form = {$id} AND name = '" . $db->real_escape_string($argv[3] ?? '') . "'");
        break;
    case 'file-field':
        // file-field <form id> <field name> <classic|bootstrap|onepage> <json properties>: the display engine of a
        // disposable QuickMode form and the stored settings of one of its file fields.
        $form = $db->query("SELECT template_code FROM {$forms} WHERE id = {$id}")->fetch_assoc();
        $tree = json_decode(base64_decode($form['template_code']), true, 512, JSON_THROW_ON_ERROR);
        $field = $argv[3] ?? '';
        $engine = $argv[4] ?? 'classic';
        $properties = json_decode($argv[5] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
        $tree['properties']['themebootstrapThemeEngine'] = $engine === 'classic' ? '' : 'bootstrap';
        $tree['properties']['themebootstrapMode'] = $engine === 'onepage';
        $apply = static function (array &$node) use (&$apply, $field, $properties): void {
            if (($node['properties']['bfName'] ?? '') === $field) {
                $node['properties'] = array_merge($node['properties'], $properties);
            }
            foreach ($node['children'] ?? [] as $key => $child) {
                $apply($node['children'][$key]);
            }
        };
        $apply($tree);
        $code = base64_encode(json_encode($tree, JSON_THROW_ON_ERROR));
        $db->query("UPDATE {$forms} SET template_code = '{$code}' WHERE id = {$id}");
        if (isset($properties['allowedFileExtensions'])) {
            $db->query("UPDATE {$config->dbprefix}facileforms_elements SET data2 = '" . $db->real_escape_string($properties['allowedFileExtensions']) . "' WHERE form = {$id} AND name = '" . $db->real_escape_string($field) . "'");
        }
        break;
    case 'script-id':
        // script-id <name>: a script of the library.
        echo (int) $db->query("SELECT id FROM {$config->dbprefix}facileforms_scripts WHERE name = '" . $db->real_escape_string($argv[2] ?? '') . "' LIMIT 1")->fetch_assoc()['id'];
        break;
    case 'element':
        // element <form id> <name>: one element of a form, as stored.
        echo json_encode($db->query("SELECT * FROM {$config->dbprefix}facileforms_elements WHERE form = {$id} AND name = '" . $db->real_escape_string($argv[3] ?? '') . "'")->fetch_assoc());
        break;
    case 'menu-fixture':
        // menu-fixture <title prefix> <count>: site menu items linking a form that is not configured, which the audit reports.
        $menu = $config->dbprefix . 'menu';
        $prefix = $db->real_escape_string((string) ($argv[2] ?? 'E2E menu'));
        $ids = [];
        for ($i = 1; $i <= (int) ($argv[3] ?? 1); $i++) {
            $edge = (int) $db->query("SELECT COALESCE(MAX(rgt), 0) m FROM {$menu}")->fetch_assoc()['m'];
            $alias = strtolower(str_replace(' ', '-', $prefix)) . '-' . $i . '-' . $edge;
            $db->query("INSERT INTO {$menu} (menutype, title, alias, note, path, link, type, published, parent_id, level, component_id, checked_out_time, browserNav, access, img, template_style_id, params, lft, rgt, home, language, client_id) VALUES ('mainmenu', '{$prefix} {$i}', '{$alias}', '', '{$alias}', 'index.php?option=com_breezingformsng&view=form', 'component', 1, 1, 1, 0, NULL, 0, 1, '', 0, '{}', " . ($edge + 1) . ', ' . ($edge + 2) . ", 0, '*', 0)");
            $ids[] = $db->insert_id;
        }
        echo json_encode($ids);
        break;
    case 'menu-published':
        // menu-published <id>: the state of a menu item (-2 is the trash), or "gone".
        $row = $db->query("SELECT published FROM {$config->dbprefix}menu WHERE id = {$id}")->fetch_assoc();
        echo $row === null ? 'gone' : $row['published'];
        break;
    case 'menu-delete':
        // menu-delete <title prefix>: removes the menu items of the fixture for good.
        $db->query("DELETE FROM {$config->dbprefix}menu WHERE title LIKE '" . $db->real_escape_string((string) ($argv[2] ?? '')) . "%'");
        break;
    default:
        exit(1);
}
