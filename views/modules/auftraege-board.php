<?php
/**
 * Board der Auftragsbearbeitung. Spalten sind Bearbeitungsstände.
 * Standwechsel an der Karte per Button. Derselbe Wechsel wie an der Akte.
 *
 * @var list<array<string, mixed>> $orderJobList
 * @var list<string> $orderJobBoardColumns
 * @var bool $orderJobOwnOnly
 * @var bool $orderJobOwnLocked
 * @var array{type: string, message: string}|null $flash
 * @var bool $dbConnected
 */
$rows = is_array($orderJobList ?? null) ? $orderJobList : [];
$columns = OrderJobService::boardCatalogColumns();
$grouped = OrderJobService::groupJobsForBoard($rows, $columns);
$statusLabels = OrderJobService::catalogStatusLabels();
$ownOnly = !empty($orderJobOwnOnly);
$ownLocked = !empty($orderJobOwnLocked);
$fmtDate = static function (string $iso): string {
    return View::formatDateLabel($iso);
};

CrmAppScreen::make(
    'auftraege-board',
    OrderUiText::shown('Board'),
    OrderUiText::shown('Aufträge nach Bearbeitungsstand. Der Stand wechselt per Button. Der Belegstatus bleibt unverändert.'),
    [
        CrmAppSection::make('dg-auftraege-board', OrderUiText::shown('Board'), static function () use (
            $grouped,
            $columns,
            $statusLabels,
            $ownOnly,
            $ownLocked,
            $fmtDate,
            $dbConnected
        ): void {
            if (empty($dbConnected)) {
                echo '<div class="dg-flash dg-flash--warning">' . OrderUiText::e('Datenbank nicht verbunden.') . ' '
                    . '<a href="' . View::escape(SettingsRegistry::tabUrl('datenbank')) . '">' . OrderUiText::e('Einstellungen → Datenbank') . '</a></div>';
                return;
            }
            if ($ownLocked || $ownOnly) {
                echo '<p class="dg-field-hint">' . OrderUiText::e('Es werden nur eigene Aufträge angezeigt.') . '</p>';
            }
            echo '<p class="dg-field-hint">' . OrderUiText::e('Der Belegstatus in der Buchhaltung bleibt unverändert. Der Wechsel bucht nicht.') . '</p>';
            if ($columns === []) {
                echo '<div class="dg-flash dg-flash--info">' . OrderUiText::e('Keine Board-Spalte ist ausgewählt.') . ' '
                    . OrderUiText::e('Die Spalten stehen in den Einstellungen unter Auftragsbearbeitung.') . '</div>';
                return;
            }
            ?>
      <div class="dg-grid">
            <?php foreach ($columns as $columnKey) : ?>
              <?php
                $columnRows = is_array($grouped[$columnKey] ?? null) ? $grouped[$columnKey] : [];
                $columnLabel = (string) ($statusLabels[$columnKey] ?? OrderJobService::catalogStatusLabel((string) $columnKey));
              ?>
        <section class="dg-panel">
          <h2 class="dg-subsection-title"><?= View::escape(OrderUiText::shown($columnLabel)) ?> (<?= count($columnRows) ?>)</h2>
              <?php if ($columnRows === []) : ?>
          <p class="dg-muted"><?= OrderUiText::e('Keine Aufträge.') ?></p>
              <?php else : ?>
          <div class="dg-stack dg-stack--tight">
                <?php foreach ($columnRows as $row) : ?>
                  <?php
                    $jobId = (int) ($row['id'] ?? 0);
                    $number = trim((string) ($row['number'] ?? ''));
                    $customer = trim((string) ($row['customer'] ?? ''));
                    $owner = trim((string) ($row['owner'] ?? ''));
                    $title = trim((string) ($row['title'] ?? ''));
                    $fromStatus = (string) ($row['fulfillment_status'] ?? '');
                    $nextStatuses = $jobId > 0
                        ? OrderJobService::nextStatusLabels($fromStatus)
                        : [];
                    $acceptanceBlocksChange = $jobId > 0 && OrderJobService::acceptanceBlocksChange($jobId);
                    $signatureBlocksClose = $jobId > 0 && OrderJobAcceptanceService::blocksClose($jobId);
                    if ($jobId > 0) {
                        $nextStatuses = OrderJobService::nextStatusLabelsForJob($jobId, $fromStatus);
                    }
                  ?>
            <article class="dg-panel dg-panel--nested">
              <p><strong><?= View::escape($number !== '' ? $number : '—') ?></strong></p>
                  <?php if ($title !== '') : ?>
              <p><?= View::escape($title) ?></p>
                  <?php endif; ?>
              <p><?= View::escape($customer !== '' ? $customer : '—') ?></p>
              <p class="dg-muted">
                <?= OrderUiText::e('Frist') ?> <?= View::escape($fmtDate((string) ($row['due_date'] ?? ''))) ?>
                · <?= View::escape($owner !== '' ? $owner : '—') ?>
              </p>
                  <?php if ($jobId > 0) : ?>
              <div class="dg-btn-row">
                <a class="dg-button dg-button--small" href="/app?page=auftrag&amp;id=<?= $jobId ?>"><?= OrderUiText::e('Öffnen') ?></a>
              </div>
                  <?php endif; ?>
                  <?php if ($acceptanceBlocksChange) : ?>
              <p class="dg-field-hint dg-field-hint--warn"><?= View::escape(OrderUiText::shown(OrderJobService::acceptanceBlockMessage())) ?> <?= OrderUiText::e('Abbruch bleibt möglich.') ?></p>
                  <?php elseif ($signatureBlocksClose) : ?>
              <p class="dg-field-hint dg-field-hint--warn"><?= View::escape(OrderUiText::shown(OrderJobService::signatureBlockMessage())) ?> <?= OrderUiText::e('Abbruch bleibt möglich.') ?></p>
                  <?php endif; ?>
                  <?php if ($jobId > 0 && $nextStatuses !== []) : ?>
              <form class="dg-form" method="post" action="/app?page=auftraege-board">
                <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                <input type="hidden" name="id" value="<?= $jobId ?>">
                <input type="hidden" name="order_job_status_save" value="1">
                <div class="dg-form-actions">
                    <?php foreach ($nextStatuses as $nextKey => $nextLabel) : ?>
                  <button type="submit" class="dg-button dg-button--small" name="fulfillment_status" value="<?= View::escape((string) $nextKey) ?>"><?= View::escape(OrderUiText::shown((string) $nextLabel)) ?></button>
                    <?php endforeach; ?>
                </div>
              </form>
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
            'label' => OrderUiText::shown('Zur Liste'),
            'href' => '/app?page=auftraege',
        ],
    ],
    $flash ?? null
)->render();
