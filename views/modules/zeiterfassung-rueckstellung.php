<?php
/**
 * Z5b/Z5c Rückstellungs-Preview + Buchungsbestätigung.
 *
 * @var array<string, mixed> $timeProvisionPreview
 * @var array<string, mixed>|null $timeProvisionDraft
 * @var int|null $timeProvisionExistingBatchId
 * @var bool $timeProvisionCanBook
 * @var int $timeProvisionYear
 * @var array{type: string, message: string}|null $flash
 */
$preview = is_array($timeProvisionPreview ?? null) ? $timeProvisionPreview : [];
$year = (int) ($timeProvisionYear ?? ($preview['year'] ?? date('Y')));
$timeProvisionRowsPaged = is_array($timeProvisionRowsPaged ?? null) ? $timeProvisionRowsPaged : null;
if ($timeProvisionRowsPaged !== null && isset($timeProvisionRowsPaged['items'])) {
    $rows = $timeProvisionRowsPaged['items'];
    $provRowsTotal = (int) ($timeProvisionRowsPaged['total'] ?? count($rows));
    $provRowsPageNum = (int) ($timeProvisionRowsPaged['page'] ?? 1);
    $provRowsTotalPages = (int) ($timeProvisionRowsPaged['total_pages'] ?? 1);
    $provRowsPerPageKey = (string) ($timeProvisionRowsPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $rows = is_array($preview['rows'] ?? null) ? $preview['rows'] : [];
    $provRowsTotal = count($rows);
    $provRowsPageNum = 1;
    $provRowsTotalPages = 1;
    $provRowsPerPageKey = ListPagination::DEFAULT;
}
$provExtraQuery = ['year' => $year];
$totals = is_array($preview['totals'] ?? null) ? $preview['totals'] : [];
$cfg = is_array($preview['config'] ?? null) ? $preview['config'] : [];
$warnings = is_array($preview['warnings'] ?? null) ? $preview['warnings'] : [];
$draft = is_array($timeProvisionDraft ?? null) ? $timeProvisionDraft : null;
$existingBatch = isset($timeProvisionExistingBatchId) ? (int) $timeProvisionExistingBatchId : 0;
$canBook = !empty($timeProvisionCanBook);
$otOn = !empty($cfg['ot_enabled']);
?>
<div class="dg-wrap dg-zeiterfassung-rueckstellung">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Rückstellungen') ?></h1>
      <p class="dg-lead">Vorschau Urlaub<?= $otOn ? '/Überstunden' : '' ?> · Buchung nur nach Bestätigung</p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="<?= View::escape(SettingsRegistry::tabUrl('zeiterfassung')) ?>"><?= HrUiText::e('Einstellungen') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-urlaub"><?= HrUiText::e('Urlaub') ?></a>
      <a class="dg-button" href="/app?page=buchhaltung-manuelle-buchung&amp;year=<?= (int) $year ?>"><?= HrUiText::e('Manuelle Buchung') ?></a>
    </div>
  </header>

  <section class="dg-panel">
    <form method="get" action="/app" class="dg-form dg-form--inline">
      <input type="hidden" name="page" value="zeiterfassung-rueckstellung">
      <label class="dg-field">
        <span class="dg-field-label"><?= HrUiText::e('Jahr (Stichtag 31.12.)') ?></span>
        <input type="number" name="year" value="<?= (int) $year ?>" min="2000" max="2100" required>
      </label>
      <?php
      $helpFieldPage = 'zeiterfassung-rueckstellung';
      $helpFieldTab = '';
      $helpFieldName = 'year';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <button type="submit" class="dg-button"><?= HrUiText::e('Berechnen') ?></button>
      <a class="dg-button" href="/app?page=zeiterfassung-rueckstellung&amp;year=<?= (int) $year ?>&amp;download=csv"><?= HrUiText::e('CSV Prüfnachweis') ?></a>
    </form>
    <p class="dg-field-hint">
      Formel: Resttage × Tageskostensatz × Sozialfaktor.
      Methode: <?= View::escape((string) ($cfg['cost_method'] ?? '')) ?>
      (Divisor <?= View::escape((string) ($cfg['divisor'] ?? '')) ?>).
      Konten Urlaub: <?= View::escape((string) ($cfg['account_vacation_expense'] ?? '')) ?>
      / <?= View::escape((string) ($cfg['account_vacation_liability'] ?? '')) ?>
      — <strong><?= HrUiText::e('Vorschlag, mit Steuerberater prüfen.') ?></strong>
    </p>
  </section>

  <?php foreach ($warnings as $w) : ?>
    <div class="dg-flash dg-flash--warning"><?= View::escape((string) $w) ?></div>
  <?php endforeach; ?>

  <?php if ($existingBatch > 0) : ?>
    <div class="dg-flash dg-flash--success">
      Für <?= (int) $year ?> bereits gebucht: Batch #<?= $existingBatch ?>.
      <a href="/app?page=buchhaltung-manuelle-buchung&amp;year=<?= (int) $year ?>"><?= HrUiText::e('Zur manuellen Buchung') ?></a>
    </div>
  <?php endif; ?>

  <section class="dg-panel">
    <h2 class="dg-subsection-title">Preview Stichtag <?= View::escape(View::formatDateLabel((string) ($preview['stichtag'] ?? ''))) ?></h2>
    <?php if ($rows === []) : ?>
      <p class="dg-muted"><?= HrUiText::e('Keine Mitarbeiter-Kontakte.') ?></p>
    <?php else : ?>
      <?php
        View::partial('partials/list-per-page', [
            'total' => $provRowsTotal,
            'perPageKey' => $provRowsPerPageKey,
            'listPage' => 'zeiterfassung-rueckstellung',
            'extraQuery' => $provExtraQuery,
        ]);
      ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= HrUiText::e('Mitarbeiter') ?></th>
              <th class="dg-table__num"><?= HrUiText::e('Rest Tage') ?></th>
              <th class="dg-table__num"><?= HrUiText::e('Tageskosten') ?></th>
              <th class="dg-table__num"><?= HrUiText::e('Urlaub €') ?></th>
              <?php if ($otOn) : ?>
                <th class="dg-table__num"><?= HrUiText::e('ÜStd h') ?></th>
                <th class="dg-table__num"><?= HrUiText::e('ÜStd €') ?></th>
              <?php endif; ?>
              <th class="dg-table__num"><?= HrUiText::e('Summe €') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row) : ?>
              <tr>
                <td><?= View::escape((string) ($row['label'] ?? '')) ?></td>
                <td class="dg-table__num"><?= View::escape(number_format((float) ($row['rest_days'] ?? 0), 1, ',', '')) ?></td>
                <td class="dg-table__num"><?= View::escape(number_format((float) ($row['daily_cost'] ?? 0), 2, ',', '')) ?></td>
                <td class="dg-table__num"><?= View::escape(number_format((float) ($row['vacation_amount'] ?? 0), 2, ',', '')) ?></td>
                <?php if ($otOn) : ?>
                  <td class="dg-table__num"><?= View::escape(number_format((float) ($row['ot_hours'] ?? 0), 2, ',', '')) ?></td>
                  <td class="dg-table__num"><?= View::escape(number_format((float) ($row['ot_amount'] ?? 0), 2, ',', '')) ?></td>
                <?php endif; ?>
                <td class="dg-table__num"><?= View::escape(number_format((float) ($row['row_total'] ?? 0), 2, ',', '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <th colspan="3"><?= HrUiText::e('Summe') ?></th>
              <th class="dg-table__num"><?= View::escape(number_format((float) ($totals['vacation'] ?? 0), 2, ',', '')) ?></th>
              <?php if ($otOn) : ?>
                <th></th>
                <th class="dg-table__num"><?= View::escape(number_format((float) ($totals['overtime'] ?? 0), 2, ',', '')) ?></th>
              <?php endif; ?>
              <th class="dg-table__num"><?= View::escape(number_format((float) ($totals['total'] ?? 0), 2, ',', '')) ?></th>
            </tr>
          </tfoot>
        </table>
      </div>
      <?php
        View::partial('partials/list-pagination-nav', [
            'total' => $provRowsTotal,
            'page' => $provRowsPageNum,
            'totalPages' => $provRowsTotalPages,
            'perPageKey' => $provRowsPerPageKey,
            'listPage' => 'zeiterfassung-rueckstellung',
            'extraQuery' => $provExtraQuery,
        ]);
      ?>
    <?php endif; ?>
  </section>

  <?php if ($draft !== null && $existingBatch < 1) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Buchungsentwurf') ?></h2>
      <p>
        Stichtag <?= View::escape(View::formatDateLabel((string) ($draft['batch_date'] ?? ''))) ?> ·
        Urlaub <?= View::escape(number_format((float) ($draft['vacation_amount'] ?? 0), 2, ',', '')) ?> €
        <?php if ((float) ($draft['overtime_amount'] ?? 0) > 0) : ?>
          · Überstunden <?= View::escape(number_format((float) ($draft['overtime_amount'] ?? 0), 2, ',', '')) ?> €
        <?php endif; ?>
        · <strong>Gesamt <?= View::escape(number_format((float) ($draft['total'] ?? 0), 2, ',', '')) ?> €</strong>
      </p>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= HrUiText::e('Konto') ?></th>
              <th><?= HrUiText::e('Seite') ?></th>
              <th class="dg-table__num"><?= HrUiText::e('Betrag') ?></th>
              <th><?= HrUiText::e('Gegenkonto') ?></th>
              <th><?= HrUiText::e('Text') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (($draft['lines'] ?? []) as $line) : ?>
              <?php if (!is_array($line)) {
                  continue;
              } ?>
              <tr>
                <td><?= View::escape((string) ($line['account_number'] ?? '')) ?></td>
                <td><?= View::escape((string) ($line['side'] ?? '') === 'credit' ? HrUiText::e('Haben') : HrUiText::e('Soll')) ?></td>
                <td class="dg-table__num"><?= View::escape(number_format((float) ($line['amount'] ?? 0), 2, ',', '')) ?></td>
                <td><?= View::escape((string) ($line['contra_account'] ?? '')) ?></td>
                <td><?= View::escape((string) ($line['description'] ?? '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($canBook) : ?>
        <form method="post" action="/app?page=zeiterfassung-rueckstellung&amp;year=<?= (int) $year ?>" class="dg-form dg-mt-4"
              onsubmit="return confirm('Rückstellung wirklich in das Journal buchen?');">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="provision_action" value="book">
          <input type="hidden" name="year" value="<?= (int) $year ?>">
          <label class="dg-field dg-field--checkbox">
            <span>
              <input type="checkbox" name="confirm_book" value="1" required>
              <?= HrUiText::e('Ich bestätige Betrag und Konten (Abstimmung mit Steuerberater). Keine stille Cron-Buchung.') ?>
            </span>
          </label>
          <?php
          $helpFieldPage = 'zeiterfassung-rueckstellung';
          $helpFieldTab = '';
          $helpFieldName = 'confirm_book';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Buchung bestätigen') ?></button>
        </form>
      <?php else : ?>
        <p class="dg-muted"><?= HrUiText::e('Buchung erfordert Recht wie bei manuellen Journalbuchungen.') ?></p>
      <?php endif; ?>
    </section>
  <?php elseif ($draft === null && $existingBatch < 1 && (float) ($totals['total'] ?? 0) <= 0) : ?>
    <div class="dg-flash dg-flash--warning"><?= HrUiText::e('Kein Buchungsentwurf — Summe 0 oder Konten unvollständig.') ?></div>
  <?php endif; ?>
</div>
