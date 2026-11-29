<?php

/** @package BreezingFormsNG */

declare(strict_types=1);

\defined('_JEXEC') or die;

// The component namespace is not necessarily registered during Joomla installation.
require_once __DIR__ . '/Migration.php';
require_once __DIR__ . '/SensitiveMigration.php';
require_once __DIR__ . '/ReversibleMigration.php';
require_once __DIR__ . '/MigrationStore.php';
require_once __DIR__ . '/SemanticVersion.php';
require_once __DIR__ . '/MigrationRunner.php';
require_once __DIR__ . '/DatabaseMigrationStore.php';
require_once __DIR__ . '/InstallCheckpoint.php';
require_once __DIR__ . '/MigrationRegistry.php';
