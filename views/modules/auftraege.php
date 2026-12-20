<?php
/**
 * Liste der Auftragsbearbeitung.
 *
 * @var list<array<string, mixed>> $orderJobList
 * @var string $orderJobStatusFilter
 * @var bool $orderJobOwnOnly
 * @var bool $orderJobOwnLocked
 * @var array{type: string, message: string}|null $flash
 * @var bool $dbConnected
 */
$rows = is_array($orderJobList ?? null) ? $orderJobList : [];
$statusFilter = OrderJobService::normalizeStatusFilter((string) ($orderJobStatusFilter ?? ''));
$ownOnly = !empty($orderJobOwnOnly);
$ownLocked = !empty($orderJobOwnLocked);
$statusLabels = OrderJobService::statusLabels();
$fmtDate = static function (string $iso): string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) !== 1) {
        return $iso !== '' ? $iso : '—';
    }

    return $m[3] . '.' . $m[2] . '.' . $m[1];
};
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header">
    <div>
      <h1 class="dg-page-title">Aufträge</h1>
      <p class="dg-lead">Bearbeitungsstand, Frist und Zuständigkeit der Aufträge.</p>
    </div>
  </header>

  <?php if (empty($dbConnected)) : ?>
    <div class="dg-flash dg-flash--warning">
      Datenbank nicht verbunden.
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>">Einstellungen → Datenbank</a>
    </div>
  <?php else : ?>
    <section class="dg-panel">
      <form class="dg-form" method="get" action="/app">
        <input type="hidden" name="page" value="auftraege">
        <?php if ($ownLocked) : ?>
          <input type="hidden" name="eigene" value="1">
        <?php endif; ?>
        <div class="dg-form-grid">
          <label class="dg-field">
            <span>Stand</span>
            <select name="status">
              <option value="">Alle</option>
              <?php foreach ($statusLabels as $key => $label) : ?>
                <option value="<?= View::escape($key) ?>"<?= $statusFilter === $key ? ' selected' : '' ?>><?= View::escape($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="dg-field dg-field--checkbox">
            <span>
              <input
                type="checkbox"
                name="eigene"
                value="1"
                <?= $ownOnly ? ' checked' : '' ?>
                <?= $ownLocked ? ' disabled' : '' ?>
              >
              Eigene
            </span>
          </label>
        </div>
        <?php if ($ownLocked) : ?>
          <p class="dg-field-hint">Es werden nur eigene Aufträge angezeigt.</p>
        <?php endif; ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary">Filtern</button>
        </div>
      </form>

      <div class="dg-table-wrap dg-mt-4">
        <table class="dg-table">
          <thead>
            <tr>
              <th>Nummer</th>
              <th>Kunde</th>
              <th>Stand</th>
              <th>Frist</th>
              <th>Verantwortlich</th>
              <th>Aktion</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($rows === []) : ?>
              <tr>
                <td colspan="6" class="dg-table__empty">Keine Aufträge.</td>
              </tr>
            <?php else : ?>
              <?php foreach ($rows as $row) : ?>
                <?php
                  $jobId = (int) ($row['id'] ?? 0);
                  $number = trim((string) ($row['number'] ?? ''));
                  $customer = trim((string) ($row['customer'] ?? ''));
                  $owner = trim((string) ($row['owner'] ?? ''));
                  $statusLabel = trim((string) ($row['status_label'] ?? ''));
                ?>
                <tr>
                  <td><?= View::escape($number !== '' ? $number : '—') ?></td>
                  <td><?= View::escape($customer !== '' ? $customer : '—') ?></td>
                  <td><?= View::escape($statusLabel !== '' ? $statusLabel : '—') ?></td>
                  <td><?= View::escape($fmtDate((string) ($row['due_date'] ?? ''))) ?></td>
                  <td><?= View::escape($owner !== '' ? $owner : '—') ?></td>
                  <td class="dg-table__actions">
                    <div class="dg-table__actions-group">
                      <?php if ($jobId > 0) : ?>
                        <a class="dg-button dg-button--small" href="/app?page=auftrag&amp;id=<?= $jobId ?>">Öffnen</a>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>
</div>
