<?php
declare(strict_types=1);

/**
 * AP2a Guard: UI/POST-Hooks für Aktivierung von Eigenschaftsgruppen.
 *
 * Usage: php bin/article-properties-ap2a-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

function assertAp2a(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$view = (string) file_get_contents(DG_ROOT . '/views/settings/tab-calendar-articles.php');
foreach ([
    'Eigenschaftsgruppen',
    'article_property_group_activate',
    'article_property_group_deactivate',
    'Noch keine Eigenschaftsgruppen vorhanden',
] as $needle) {
    assertAp2a(str_contains($view, $needle), 'View enthält ' . $needle);
}

$index = (string) file_get_contents(DG_ROOT . '/index.php');
foreach ([
    "isset(\$_POST['article_property_group_activate'])",
    "isset(\$_POST['article_property_group_deactivate'])",
    "ArticlePropertyRepository::setGroupActive",
    "Gruppe aktiviert.",
    "Gruppe deaktiviert.",
] as $needle) {
    assertAp2a(str_contains($index, $needle), 'Index enthält ' . $needle);
}

$settings = (string) file_get_contents(DG_ROOT . '/src/Settings/SettingsRegistry.php');
assertAp2a(str_contains($settings, 'article_property_group_activate'), 'SettingsRegistry kennt Aktivierung');
assertAp2a(str_contains($settings, 'article_property_group_deactivate'), 'SettingsRegistry kennt Deaktivierung');

if (!Database::isConfigured()) {
    echo "SKIP: Live-Toggle (keine DB-Konfiguration in dieser Umgebung)\n";
    exit(0);
}

MigrationRunner::runPending();
$code = 'ap2a_' . bin2hex(random_bytes(3));
$groupId = ArticlePropertyRepository::saveGroup([
    'code' => $code,
    'label' => 'Selftest AP2a',
]);
assertAp2a($groupId > 0, 'Testgruppe angelegt');

ArticlePropertyRepository::setGroupActive($groupId, true);
$group = ArticlePropertyRepository::findGroup($groupId);
assertAp2a($group !== null && !empty($group['instance_active']), 'Aktivierung speicherbar');

ArticlePropertyRepository::setGroupActive($groupId, false);
$group = ArticlePropertyRepository::findGroup($groupId);
assertAp2a($group !== null && empty($group['instance_active']), 'Deaktivierung speicherbar');

$deleted = ArticlePropertyRepository::deleteGroup($groupId);
assertAp2a(!empty($deleted['ok']), 'Testgruppe löschbar');

echo "AP2a Selftest: Hooks + Live-Toggle OK\n";
