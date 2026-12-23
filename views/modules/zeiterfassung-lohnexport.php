<?php
/**
 * Z6b–Z6f Lohn-Export CSV + DATEV/Lexoffice + Überstunden-Auszahlung + Protokoll.
 *
 * @var string $timePayrollYearMonth
 * @var array{year_month: string, rows: list<array<string, mixed>>, totals: array<string, mixed>, ot_payout_reserve_minutes?: int} $timePayrollDataset
 * @var list<array<string, mixed>> $timePayrollExports
 * @var array{consultant_number: string, client_number: string} $timePayrollDatevSettings
 * @var bool $timePayrollDatevConfigured
 * @var bool $timePayrollAutoDownload
 * @var array{type: string, message: string}|null $flash
 */
$ym = (string) ($timePayrollYearMonth ?? date('Y-m'));
$dataset = is_array($timePayrollDataset ?? null) ? $timePayrollDataset : ['rows' => [], 'totals' => []];
$rows = is_array($dataset['rows'] ?? null) ? $dataset['rows'] : [];
$totals = is_array($dataset['totals'] ?? null) ? $dataset['totals'] : [];
$exports = is_array($timePayrollExports ?? null) ? $timePayrollExports : [];
$datevCfg = is_array($timePayrollDatevSettings ?? null) ? $timePayrollDatevSettings : [];
$datevOk = !empty($timePayrollDatevConfigured);
$autoDl = !empty($timePayrollAutoDownload);
$prev = (new DateTimeImmutable($ym . '-01'))->modify('-1 month')->format('Y-m');
$next = (new DateTimeImmutable($ym . '-01'))->modify('+1 month')->format('Y-m');
$reserveMins = (int) ($dataset['ot_payout_reserve_minutes'] ?? TimeTrackingSettings::otPayoutReserveMinutes());
$reserveHoursLabel = TimeClockService::formatMinutes($reserveMins);
$hasAppliedPayout = false;
$hasEditablePayout = false;
foreach ($rows as $r) {
    if (!empty($r['auszahlung_applied'])) {
        $hasAppliedPayout = true;
    } else {
        $hasEditablePayout = true;
    }
}
?>
<div class="dg-wrap dg-zeiterfassung-lohnexport">
  <?php View::render('partials/flash', compact('flash')); ?>
  <?php if ($autoDl) : ?>
    <iframe
      title="<?= HrUiText::e('Lohn-Export Download') ?>"
      style="position:absolute;width:0;height:0;border:0;overflow:hidden"
      src="/app?page=zeiterfassung-lohnexport&amp;month=<?= View::escape($ym) ?>&amp;fetch_download=1"
    ></iframe>
  <?php endif; ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Lohn-Export') ?></h1>
      <p class="dg-lead"><?= HrUiText::e('CSV / DATEV / Lexoffice · Auszahlungsvorschlag aus Zeitkontoregelung') ?></p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="/app?page=zeiterfassung-monat"><?= HrUiText::e('Monatsblatt') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-team"><?= HrUiText::e('Team heute') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-stundenimport"><?= HrUiText::e('Stunden-Import') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-konto"><?= HrUiText::e('Zeitkonto') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-rueckstellung"><?= HrUiText::e('Rückstellungen') ?></a>
      <a class="dg-button" href="<?= View::escape(SettingsRegistry::tabUrl('zeiterfassung')) ?>"><?= HrUiText::e('Zeitkontoregelung') ?></a>
      <a class="dg-button" href="<?= View::escape(SettingsRegistry::tabUrl('kontenrahmen')) ?>"><?= HrUiText::e('DATEV-Einstellungen') ?></a>
      <a class="dg-button" href="/app?page=kontakte"><?= HrUiText::e('Kontaktakte (PDF)') ?></a>
    </div>
  </header>

  <section class="dg-panel">
    <form method="get" action="/app" class="dg-form dg-form--inline">
      <input type="hidden" name="page" value="zeiterfassung-lohnexport">
      <label class="dg-field">
        <span class="dg-field-label"><?= HrUiText::e('Monat') ?></span>
        <input type="month" name="month" value="<?= View::escape($ym) ?>" required>
      </label>
      <?php
      $helpFieldPage = 'zeiterfassung-lohnexport';
      $helpFieldTab = '';
      $helpFieldName = 'month';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <button type="submit" class="dg-button"><?= HrUiText::e('Anzeigen') ?></button>
      <a class="dg-button" href="/app?page=zeiterfassung-lohnexport&amp;month=<?= View::escape($prev) ?>">←</a>
      <a class="dg-button" href="/app?page=zeiterfassung-lohnexport&amp;month=<?= View::escape($next) ?>">→</a>
      <a class="dg-button" href="/app?page=zeiterfassung-lohnexport&amp;month=<?= View::escape($ym) ?>&amp;download=csv"><?= HrUiText::e('CSV herunterladen') ?></a>
      <?php if ($datevOk) : ?>
        <a class="dg-button dg-button--primary" href="/app?page=zeiterfassung-lohnexport&amp;month=<?= View::escape($ym) ?>&amp;download=datev"><?= HrUiText::e('DATEV Lohn-Zeiten') ?></a>
      <?php else : ?>
        <span class="dg-button dg-button--primary" aria-disabled="true" title="<?= HrUiText::e('Berater-/Mandantennummer setzen') ?>"><?= HrUiText::e('DATEV Lohn-Zeiten') ?></span>
      <?php endif; ?>
      <a class="dg-button" href="/app?page=zeiterfassung-lohnexport&amp;month=<?= View::escape($ym) ?>&amp;download=lexoffice"><?= HrUiText::e('Lexoffice Lohn-Zeiten') ?></a>
    </form>
    <p class="dg-field-hint">
      Berater-Nr.: <?= View::escape((string) ($datevCfg['consultant_number'] ?? '')) ?: '—' ?>
      · Mandanten-Nr.: <?= View::escape((string) ($datevCfg['client_number'] ?? '')) ?: '—' ?>
      <?php if (!$datevOk) : ?>
        — bitte unter <a href="<?= View::escape(SettingsRegistry::tabUrl('kontenrahmen')) ?>"><?= HrUiText::e('Einstellungen → Kontenrahmen') ?></a> pflegen.
      <?php endif; ?>
      DATEV/Lexoffice = CSV-Übergabe (kein Binärformat); mit Steuerberater abstimmen.
      Lohnabrechnungs-PDF vom Berater unter Kontakt → Mitarbeiterdaten als <code>payroll_slip</code> <?= HrUiText::e('ablegen (kein Generieren im CRM).') ?>
    </p>
    <p class="dg-field-hint">
      <strong><?= HrUiText::e('Zeitkontoregelung:') ?></strong> nicht auszahlbar =
      <?= View::escape($reserveHoursLabel) ?> h
      (<a href="<?= View::escape(SettingsRegistry::tabUrl('zeiterfassung')) ?>"><?= HrUiText::e('Einstellungen → HR → Zeiterfassung') ?></a>).
      Vorschlag = max(0, Konto − Reserve); ohne gespeicherten Draft wird der Vorschlag vorausgefüllt.
      Speichern, dann Export — Abbuchung FIFO erst beim Download.
      Spalte „ÜStd“ = Monatsdifferenz Ist−Soll; „Konto“ = aktueller Überstunden-Saldo.
    </p>
  </section>

  <section class="dg-panel">
    <h2 class="dg-subsection-title">Vorschau <?= View::escape($ym) ?></h2>
    <p class="dg-muted"><?= HrUiText::e('Soll/Ist/Pause/ÜStd/Korrektur/Konto/Auszahlung als Stunden:Minuten (intern und DATEV-CSV: Minuten). Lexoffice-CSV: Dezimalstunden.') ?></p>
    <?php if ($rows === []) : ?>
      <p class="dg-muted"><?= HrUiText::e('Keine Mitarbeiter-Kontakte.') ?></p>
    <?php else : ?>
      <form method="post" action="/app?page=zeiterfassung-lohnexport&amp;month=<?= View::escape($ym) ?>" class="dg-form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="payroll_ot_payout_action" value="save">
        <input type="hidden" name="month" value="<?= View::escape($ym) ?>">
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= HrUiText::e('Personalnr.') ?></th>
                <th><?= HrUiText::e('Name') ?></th>
                <th class="dg-table__num" title="<?= HrUiText::e('Geplante Arbeitszeit laut Schicht/Vertrag') ?>"><?= HrUiText::e('Soll') ?></th>
                <th class="dg-table__num" title="<?= HrUiText::e('Tatsächliche Netto-Arbeitszeit') ?>"><?= HrUiText::e('Ist') ?></th>
                <th class="dg-table__num" title="<?= HrUiText::e('Pausen (gestempelt + Zwangspause)') ?>"><?= HrUiText::e('Pause') ?></th>
                <th class="dg-table__num" title="<?= HrUiText::e('Überstunden Monat (Ist − Soll, wenn positiv)') ?>"><?= HrUiText::e('ÜStd') ?></th>
                <th class="dg-table__num"><?= HrUiText::e('Urlaub') ?></th>
                <th class="dg-table__num"><?= HrUiText::e('Krank') ?></th>
                <th class="dg-table__num" title="<?= HrUiText::e('Korrekturbuchungen') ?>"><?= HrUiText::e('Korrektur') ?></th>
                <th class="dg-table__num" title="<?= HrUiText::e('Aktueller Überstunden-Saldo (Zeitkonto)') ?>"><?= HrUiText::e('Konto') ?></th>
                <th class="dg-table__num" title="Zur Auszahlung vorgesehene Zeit (Teilbetrag möglich; Format H:MM)"><?= HrUiText::e('Auszahlung') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $row) :
                  $cid = (int) ($row['contact_id'] ?? 0);
                  $konto = (int) ($row['konto_saldo_minutes'] ?? 0);
                  $payout = (int) ($row['auszahlung_minutes'] ?? 0);
                  $applied = !empty($row['auszahlung_applied']);
                  $appliedMins = $row['auszahlung_applied_minutes'] !== null
                      ? (int) $row['auszahlung_applied_minutes']
                      : null;
                  ?>
                <tr>
                  <td><?= View::escape((string) ($row['personal_number'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($row['name'] ?? '')) ?></td>
                  <td class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes((int) ($row['soll_minutes'] ?? 0))) ?></td>
                  <td class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes((int) ($row['ist_minutes'] ?? 0))) ?></td>
                  <td class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes((int) ($row['pause_minutes'] ?? 0))) ?></td>
                  <td class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes((int) ($row['ueberstunden_minutes'] ?? 0))) ?></td>
                  <td class="dg-table__num"><?= View::escape(number_format((float) ($row['urlaub_tage'] ?? 0), 1, ',', '')) ?></td>
                  <td class="dg-table__num"><?= View::escape(number_format((float) ($row['krank_tage'] ?? 0), 1, ',', '')) ?></td>
                  <td class="dg-table__num"><?= View::escape(TimeClockService::formatSignedCorrection((int) ($row['korrektur_minutes'] ?? 0))) ?></td>
                  <td class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes($konto)) ?></td>
                  <td class="dg-table__num">
                    <?php if ($applied) : ?>
                      <?= View::escape(TimeClockService::formatMinutes($appliedMins ?? $payout)) ?>
                      <span class="dg-muted" title="<?= HrUiText::e('Bereits beim Export vom Konto abgebucht') ?>">✓</span>
                    <?php elseif ($konto < 1) : ?>
                      <input type="hidden" name="auszahlung[<?= $cid ?>]" value="0:00">
                      <span class="dg-muted">0:00</span>
                    <?php else : ?>
                      <?php $suggest = (int) ($row['auszahlung_vorschlag_minutes'] ?? $payout); ?>
                      <input
                        type="text"
                        name="auszahlung[<?= $cid ?>]"
                        value="<?= $payout > 0 ? View::escape(TimeClockService::formatMinutes($payout)) : '' ?>"
                        inputmode="numeric"
                        pattern="^\d+:[0-5]\d$"
                        placeholder="0:00"
                        class="dg-input dg-input--narrow"
                        title="Vorschlag <?= View::escape(TimeClockService::formatMinutes($suggest)) ?> · Max. <?= View::escape(TimeClockService::formatMinutes($konto)) ?> (Konto) · Format H:MM"
                      >
                      <?php
                      $helpFieldPage = 'zeiterfassung-lohnexport';
                      $helpFieldTab = '';
                      $helpFieldName = 'auszahlung[]';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr>
                <th colspan="2"><?= HrUiText::e('Summe') ?></th>
                <th class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes((int) ($totals['soll_minutes'] ?? 0))) ?></th>
                <th class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes((int) ($totals['ist_minutes'] ?? 0))) ?></th>
                <th class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes((int) ($totals['pause_minutes'] ?? 0))) ?></th>
                <th class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes((int) ($totals['ueberstunden_minutes'] ?? 0))) ?></th>
                <th class="dg-table__num"><?= View::escape(number_format((float) ($totals['urlaub_tage'] ?? 0), 1, ',', '')) ?></th>
                <th class="dg-table__num"><?= View::escape(number_format((float) ($totals['krank_tage'] ?? 0), 1, ',', '')) ?></th>
                <th class="dg-table__num"><?= View::escape(TimeClockService::formatSignedCorrection((int) ($totals['korrektur_minutes'] ?? 0))) ?></th>
                <th class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes((int) ($totals['konto_saldo_minutes'] ?? 0))) ?></th>
                <th class="dg-table__num"><?= View::escape(TimeClockService::formatMinutes((int) ($totals['auszahlung_minutes'] ?? 0))) ?></th>
              </tr>
            </tfoot>
          </table>
        </div>
        <?php if ($hasEditablePayout) : ?>
          <p class="dg-toolbar dg-mt-4">
            <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Auszahlung speichern') ?></button>
            <span class="dg-muted"><?= HrUiText::e('Danach Export starten — Abbuchung vom Konto erst beim Download.') ?></span>
          </p>
        <?php endif; ?>
        <?php if ($hasAppliedPayout) : ?>
          <p class="dg-flash dg-flash--info dg-mt-4">
            <?= HrUiText::e('Mindestens eine Auszahlung für diesen Monat wurde bereits beim Export vom Überstundenkonto abgebucht und ist gesperrt.') ?>
          </p>
        <?php endif; ?>
      </form>
    <?php endif; ?>
  </section>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= HrUiText::e('Export-Protokoll') ?></h2>
    <?php if ($exports === []) : ?>
      <p class="dg-muted"><?= HrUiText::e('Noch keine Exporte protokolliert.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= HrUiText::e('Zeit') ?></th>
              <th><?= HrUiText::e('Monat') ?></th>
              <th><?= HrUiText::e('Format') ?></th>
              <th><?= HrUiText::e('Datei') ?></th>
              <th class="dg-table__num"><?= HrUiText::e('Zeilen') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($exports as $ex) : ?>
              <tr>
                <td><?= View::escape(View::formatDateTimeLabel((string) ($ex['created_at'] ?? ''))) ?></td>
                <td><?= View::escape((string) ($ex['year_month'] ?? '')) ?></td>
                <td><?= View::escape((string) ($ex['format'] ?? '')) ?></td>
                <td><?= View::escape((string) ($ex['filename'] ?? '')) ?></td>
                <td class="dg-table__num"><?= (int) ($ex['row_count'] ?? 0) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
