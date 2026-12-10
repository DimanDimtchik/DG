<?php
declare(strict_types=1);

/**
 * Online-Buchung: Leistungsauswahl nach Kalender-Bereich (Akkordeon-Abschnitte).
 */
define('DG_ROOT', dirname(__DIR__));
require_once DG_ROOT . '/src/autoload.php';

$failures = 0;
function assertTrue(bool $ok, string $msg): void
{
    global $failures;
    if ($ok) {
        echo "OK  $msg\n";
        return;
    }
    $failures++;
    echo "FAIL $msg\n";
}

$areas = [
    ['id' => 1, 'name' => 'Gesicht', 'is_active' => 1, 'sort_order' => 1],
    ['id' => 2, 'name' => 'Körper', 'is_active' => 1, 'sort_order' => 2],
    ['id' => 3, 'name' => 'Inaktiv', 'is_active' => 0, 'sort_order' => 3],
];

$booking = [
    ['id' => 10, 'title' => 'Facial', 'area_id' => 1, 'sort_order' => 2, 'work_minutes' => 60, 'price_gross' => 80, 'price_label' => '80,00 €'],
    ['id' => 11, 'title' => 'Peeling', 'area_id' => 1, 'sort_order' => 1, 'work_minutes' => 30, 'price_gross' => 40, 'price_label' => '40,00 €'],
    ['id' => 12, 'title' => 'Massage', 'area_id' => 2, 'sort_order' => 1, 'work_minutes' => 45, 'price_gross' => 55, 'price_label' => '55,00 €'],
];

$sections = CalendarArticleRepository::bookingServiceSections($booking, $areas);
assertTrue(count($sections) === 2, 'zwei Bereichs-Abschnitte');
assertTrue(($sections[0]['key'] ?? '') === 'area-1' && ($sections[0]['title'] ?? '') === 'Gesicht', 'erster Bereich Gesicht');
assertTrue(($sections[1]['key'] ?? '') === 'area-2' && ($sections[1]['title'] ?? '') === 'Körper', 'zweiter Bereich Körper');
assertTrue(count($sections[0]['items']) === 2, 'Gesicht: 2 Leistungen');
assertTrue(($sections[0]['items'][0]['title'] ?? '') === 'Peeling', 'Sortierung nach sort_order');
assertTrue(count($sections) >= 2, 'Akkordeon-Schwelle (≥2) erreicht');

$flat = CalendarArticleRepository::bookingServiceSections([
    ['id' => 1, 'title' => 'Beratung', 'area_id' => 0, 'sort_order' => 1, 'work_minutes' => 15],
], $areas);
assertTrue(count($flat) === 1 && ($flat[0]['title'] ?? '') === 'Leistungen', 'ohne Bereich: ein Abschnitt Leistungen');
assertTrue(count($flat) < 2, 'ein Abschnitt → kein Akkordeon');

$orphan = CalendarArticleRepository::bookingServiceSections([
    ['id' => 1, 'title' => 'Alt', 'area_id' => 3, 'sort_order' => 1, 'work_minutes' => 20],
], $areas);
assertTrue(count($orphan) === 1 && ($orphan[0]['key'] ?? '') === 'services', 'inaktiver Bereich → Fallback Leistungen');

$empty = CalendarArticleRepository::bookingServiceSections([], $areas);
assertTrue($empty === [], 'leere Buchungsauswahl → keine Abschnitte');

if ($failures > 0) {
    echo "FAILED: $failures\n";
    exit(1);
}
echo "ALL OK\n";
