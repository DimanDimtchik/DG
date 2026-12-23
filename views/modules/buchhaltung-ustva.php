<?php
/**
 * Umsatzsteuer-Voranmeldung (UStVA) — für Kunden ohne Steuerberater (DIY).
 *
 * @var int $ustvaYear
 * @var int $ustvaMonth
 * @var list<int> $ustvaYears
 * @var array<string, mixed> $ustvaReport
 * @var bool $isDiyMode
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$year = (int) ($ustvaYear ?? (int) date('Y'));
$month = $ustvaMonth ?? null;
$period = $ustvaPeriod ?? AccountingPeriodFilter::fromRequest(['year' => $year, 'month' => $month ?? 0]);
$berichtigung = !empty($ustvaBerichtigung);
$years = $ustvaYears ?? [(int) date('Y')];
$report = $ustvaReport ?? ['positions' => [], 'payable' => 0.0, 'period_label' => ''];
$diy = (bool) ($isDiyMode ?? true);
$elsterReady = ElsterEricClient::isReady();
$fmt = static fn (float $v): string => number_format($v, 2, ',', '.');
$baseUrl = '/app?page=buchhaltung-ustva';
?>
<div class="dg-wrap dg-buchhaltung-ustva">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= AccountingUiText::e('Umsatzsteuer-Voranmeldung') ?></h1>
      <p class="dg-lead">
        Kennziffern für <?= View::escape((string) ($report['period_label'] ?? '')) ?>
        <?php if ($diy) : ?>
          — <strong><?= AccountingUiText::e('DIY-Modus') ?></strong>: ohne Steuerberater selbst in ELSTER übertragen.
        <?php endif; ?>
      </p>
    </div>
    <div class="dg-page-header__actions">
      <?php if ($dbConnected) : ?>
        <a class="dg-button dg-button--primary" href="<?= View::escape($period->appendToUrl($baseUrl . '&download=ustva' . ($berichtigung ? '&berichtigung=1' : ''))) ?>"><?= AccountingUiText::e('ELSTER-CSV') ?></a>
        <a class="dg-button" href="<?= View::escape($period->appendToUrl($baseUrl . '&download=print' . ($berichtigung ? '&berichtigung=1' : ''))) ?>" target="_blank" rel="noopener"><?= AccountingUiText::e('Drucken / PDF') ?></a>
        <a class="dg-button" href="<?= View::escape(ElsterExportService::elsterPortalUrl()) ?>" target="_blank" rel="noopener"><?= AccountingUiText::e('ELSTER öffnen') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if (!$elsterReady && $diy) : ?>
    <div class="dg-flash dg-flash--info">
      Direkte ELSTER-Abgabe (ERiC) folgt nach Server-Umzug —
      <a href="/app?page=einstellungen&amp;tab=elster"><?= AccountingUiText::e('Einstellungen → ELSTER / ERiC') ?></a>.
    </div>
  <?php endif; ?>

  <?php if ($diy) : ?>
    <div class="dg-flash dg-flash--info">
      DIY-Modus: Kennziffern aus Belegen berechnet — manuell in ELSTER übertragen oder CSV an Steuerberater geben.
    </div>
  <?php endif; ?>

  <?php
    $taxation = is_array($report['taxation'] ?? null) ? $report['taxation'] : VatTaxationSettings::summaryForPeriod($year, $month);
  ?>
  <div class="dg-flash dg-flash--info">
    Versteuerung in diesem Zeitraum:
    <strong><?= View::escape((string) ($taxation['label'] ?? 'Soll-Versteuerung')) ?></strong>
    <?php if (($taxation['method'] ?? '') === VatTaxationSettings::METHOD_IST) : ?>
      — Ausgangs-USt nach Zahlungseingang
      <?= !empty($taxation['has_bescheid']) ? '· FA-Bescheid hinterlegt' : '· Hinweis: Bescheid in Firmendaten prüfen' ?>
    <?php else : ?>
      — Ausgangs-USt nach Belegdatum
    <?php endif; ?>
    · <a href="<?= View::escape(SettingsRegistry::tabUrl('firmendaten')) ?>"><?= AccountingUiText::e('Firmeneinstellung') ?></a>
  </div>

  <?php if (!empty($report['is_nullmeldung'])) : ?>
    <div class="dg-flash dg-flash--info"><?= AccountingUiText::e('Nullmeldung möglich — alle Kennziffern im Zeitraum sind null.') ?></div>
  <?php endif; ?>

  <?php if ($berichtigung) : ?>
    <div class="dg-flash dg-flash--warning"><?= AccountingUiText::e('Berichtigungsanzeige — Kennziffern als Korrektur behandeln.') ?></div>
  <?php endif; ?>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= AccountingUiText::e('Datenbank nicht verbunden.') ?></div>
  <?php endif; ?>

  <form class="dg-panel dg-ledger-filters" method="get" action="/app">
    <input type="hidden" name="page" value="buchhaltung-ustva">
    <div class="dg-form-grid dg-form-grid--compact">
      <?php View::render('partials/accounting-period-filter', [
          'period' => $period,
          'pageSlug' => 'buchhaltung-ustva',
          'years' => $years,
      ]); ?>
      <label class="dg-field dg-field--checkbox dg-field--check">
        <span><?= AccountingUiText::e('Berichtigung') ?></span>
        <input type="checkbox" name="berichtigung" value="1"<?= $berichtigung ? ' checked' : '' ?>>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-ustva';
        $helpFieldTab = '';
        $helpFieldName = 'berichtigung';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <div class="dg-field dg-field--actions">
        <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Anzeigen') ?></button>
      </div>
    </div>
  </form>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('Kennziffern') ?></h2>
    <?php if (($report['positions'] ?? []) === []) : ?>
      <p class="dg-muted"><?= AccountingUiText::e('Keine steuerrelevanten Belege im gewählten Zeitraum.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th>KZ</th>
              <th><?= AccountingUiText::e('Bezeichnung') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Netto') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Steuer') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Betrag (ELSTER)') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($report['positions'] as $pos) : ?>
              <tr>
                <td><strong><?= View::escape((string) $pos['kz']) ?></strong></td>
                <td><?= View::escape((string) $pos['label']) ?></td>
                <td class="dg-table__num"><?= (float) ($pos['net'] ?? 0) != 0.0 ? View::escape($fmt((float) $pos['net'])) . ' €' : '—' ?></td>
                <td class="dg-table__num"><?= (float) ($pos['tax'] ?? 0) != 0.0 ? View::escape($fmt((float) $pos['tax'])) . ' €' : '—' ?></td>
                <td class="dg-table__num"><strong><?= View::escape($fmt((float) ($pos['amount'] ?? 0))) ?> €</strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="4"><strong><?= AccountingUiText::e('Verbleibende USt-Vorauszahlung (KZ 37)') ?></strong></td>
              <td class="dg-table__num"><strong><?= View::escape($fmt((float) ($report['payable'] ?? 0))) ?> €</strong></td>
            </tr>
          </tfoot>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('Weitere Schritte') ?></h2>
    <ul>
      <li><a href="/app?page=buchhaltung-auswertungen&year=<?= (int) $year ?>&type=guv"><?= AccountingUiText::e('GuV prüfen') ?></a></li>
      <li><a href="/app?page=buchhaltung-jahresabschluss&year=<?= (int) $year ?>"><?= AccountingUiText::e('Jahresabschluss-Assistent') ?></a></li>
      <li><a href="/app?page=buchhaltung-steuerberater-export&year=<?= (int) $year ?>"><?= AccountingUiText::e('Steuerberater-Export (DATEV/Agenda)') ?></a></li>
      <li><a href="<?= View::escape($baseUrl . '&year=' . $year . '&month=0&download=euer') ?>"><?= AccountingUiText::e('EÜR-CSV für ELSTER') ?></a></li>
    </ul>
  </section>
</div>
