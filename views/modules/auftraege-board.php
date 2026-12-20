<?php
/**
 * Board der Auftragsbearbeitung. Spalten sind Bearbeitungsstände.
 * Noch kein Standwechsel an der Karte.
 *
 * @var list<array<string, mixed>> $orderJobList
 * @var list<string> $orderJobBoardColumns
 * @var bool $orderJobOwnOnly
 * @var bool $orderJobOwnLocked
 * @var array{type: string, message: string}|null $flash
 * @var bool $dbConnected
 */
$rows = is_array($orderJobList ?? null) ? $orderJobList : [];
$columns = OrderFulfillmentSettings::normalizeBoardColumns($orderJobBoardColumns ?? null);
$grouped = OrderJobService::groupJobsForBoard($rows, $columns);
$statusLabels = OrderJobService::statusLabels();
$ownOnly = !empty($orderJobOwnOnly);
$ownLocked = !empty($orderJobOwnLocked);
$fmtDate = static function (string $iso): string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) !== 1) {
        return $iso !== '' ? $iso : '—';
    }

    return $m[3] . '.' . $m[2] . '.' . $m[1];
};

CrmAppScreen::make(
    'auftraege-board',
    'Board',
    'Aufträge nach Bearbeitungsstand. Der Belegstatus bleibt unverändert.',
    [
        CrmAppSection::make('dg-auftraege-board', 'Board', static function () use (
            $grouped,
            $columns,
            $statusLabels,
            $ownOnly,
            $ownLocked,
            $fmtDate,
            $dbConnected
        ): void {
            if (empty($dbConnected)) {
                echo '<div class="dg-flash dg-flash--warning">Datenbank nicht verbunden. '
                    . '<a href="' . View::escape(SettingsRegistry::tabUrl('datenbank')) . '">Einstellungen → Datenbank</a></div>';
                return;
            }
            if ($ownLocked || $ownOnly) {
                echo '<p class="dg-field-hint">Es werden nur eigene Aufträge angezeigt.</p>';
            }
            if ($columns === []) {
                echo '<div class="dg-flash dg-flash--info">Keine Board-Spalte ist ausgewählt. '
                    . 'Die Spalten stehen in den Einstellungen unter Auftragsbearbeitung.</div>';
                return;
            }
            ?>
      <div class="dg-grid">
            <?php foreach ($columns as $columnKey) : ?>
              <?php
                $columnRows = is_array($grouped[$columnKey] ?? null) ? $grouped[$columnKey] : [];
                $columnLabel = (string) ($statusLabels[$columnKey] ?? $columnKey);
              ?>
        <section class="dg-panel">
          <h2 class="dg-subsection-title"><?= View::escape($columnLabel) ?> (<?= count($columnRows) ?>)</h2>
              <?php if ($columnRows === []) : ?>
          <p class="dg-muted">Keine Aufträge.</p>
              <?php else : ?>
          <div class="dg-stack dg-stack--tight">
                <?php foreach ($columnRows as $row) : ?>
                  <?php
                    $jobId = (int) ($row['id'] ?? 0);
                    $number = trim((string) ($row['number'] ?? ''));
                    $customer = trim((string) ($row['customer'] ?? ''));
                    $owner = trim((string) ($row['owner'] ?? ''));
                    $title = trim((string) ($row['title'] ?? ''));
                  ?>
            <article class="dg-panel dg-panel--nested">
              <p><strong><?= View::escape($number !== '' ? $number : '—') ?></strong></p>
                  <?php if ($title !== '') : ?>
              <p><?= View::escape($title) ?></p>
                  <?php endif; ?>
              <p><?= View::escape($customer !== '' ? $customer : '—') ?></p>
              <p class="dg-muted">
                Frist <?= View::escape($fmtDate((string) ($row['due_date'] ?? ''))) ?>
                · <?= View::escape($owner !== '' ? $owner : '—') ?>
              </p>
                  <?php if ($jobId > 0) : ?>
              <div class="dg-btn-row">
                <a class="dg-button dg-button--small" href="/app?page=auftrag&amp;id=<?= $jobId ?>">Öffnen</a>
              </div>
                  <?php endif; ?>
            </article>
                <?php endforeach; ?>
          </div>
              <?php endif; ?>
        </section>
            <?php endforeach; ?>
      </div>
            <?php
        }, count($rows), true),
    ],
    [
        [
            'label' => 'Zur Liste',
            'href' => '/app?page=auftraege',
        ],
    ],
    $flash ?? null
)->render();
