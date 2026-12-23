<?php
declare(strict_types=1);

/**
 * Baut den Hilfe-Katalog aus allen sichtbaren Feldern der CRM-Masken.
 * Usage: php bin/hilfe-katalog-bauen.php
 */
require dirname(__DIR__) . '/bootstrap.php';

$fields = HelpFieldScanner::scan();
HelpFieldScanner::writeCatalog($fields, DG_ROOT . '/locales');
echo 'Einträge: ' . count($fields) . "\n";
