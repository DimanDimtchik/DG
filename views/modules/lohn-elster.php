<?php
/**
 * Lohn L10b — Lohnsteuer ELSTER (Vorschau / Test, kein Live).
 *
 * @var string $payrollElsterMonth YYYY-MM
 * @var array<string, mixed>|null $payrollElsterLsta
 * @var array<string, mixed>|null $payrollElsterLstb
 * @var string $payrollElsterTab lsta|lstb
 * @var string|null $payrollElsterError
 * @var list<array<string, mixed>> $payrollElsterSubmissions
 * @var list<string> $payrollElsterChecklist
 * @var list<string> $payrollElsterGateChecklist
 * @var bool $payrollElsterCanTest
 * @var bool $payrollElsterEricReady
 * @var bool $payrollElsterServerOk
 * @var bool $payrollElsterLstaLive
 * @var array{type: string, message: string}|null $flash
 * @var User|null $user
 */
$month = preg_match('/^\d{4}-\d{2}$/', (string) ($payrollElsterMonth ?? ''))
    ? (string) $payrollElsterMonth
    : date('Y-m');
[$y, $m] = array_map('intval', explode('-', $month));
$tab = (string) ($payrollElsterTab ?? 'lsta');
if (!in_array($tab, ['lsta', 'lstb'], true)) {
    $tab = 'lsta';
}
$lsta = is_array($payrollElsterLsta ?? null) ? $payrollElsterLsta : null;
$lstb = is_array($payrollElsterLstb ?? null) ? $payrollElsterLstb : null;
$error = trim((string) ($payrollElsterError ?? ''));
$subs = is_array($payrollElsterSubmissions ?? null) ? $payrollElsterSubmissions : [];
$checklist = is_array($payrollElsterChecklist ?? null) ? $payrollElsterChecklist : PayrollElsterService::auditorChecklist();
$gateChecklist = is_array($payrollElsterGateChecklist ?? null)
    ? $payrollElsterGateChecklist
    : PayrollElsterService::productionGateChecklist();
$canTest = !empty($payrollElsterCanTest);
$ericReady = !empty($payrollElsterEricReady);
$serverOk = !empty($payrollElsterServerOk);
$lstaLive = !empty($payrollElsterLstaLive);
$money = static fn (float $v): string => number_format($v, 2, ',', '.');
$base = '/app?page=lohn-elster&month=' . rawurlencode($month);
?>
<div class="dg-wrap dg-lohn-elster">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Lohnsteuer ELSTER') ?></h1>
      <p class="dg-lead">
        Lohnsteuer-Anmeldung und -bescheinigung aus gesperrten Läufen.
        Getrennt von der UStVA. Live-Senden erst nach Freigabe unter Einstellungen → Lohn.
      </p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="/app?page=lohn-monatslauf&amp;month=<?= View::escape($month) ?>"><?= HrUiText::e('Monatslauf') ?></a>
      <a class="dg-button" href="/app?page=lohn-auswertungen&amp;month=<?= View::escape($month) ?>"><?= HrUiText::e('SV-Portal') ?></a>
      <a class="dg-button" href="<?= View::escape(SettingsRegistry::tabUrl('elster')) ?>"><?= HrUiText::e('ELSTER-Einstellungen') ?></a>
    </div>
  </header>

  <div class="dg-flash dg-flash--warning">
    Derzeit Testmodus: Kontroll-CSV und lokale Vorbereitung.
    Die direkte Übermittlung an das Finanzamt folgt nach Server-Umzug (ERiC).
    <?php if (!$serverOk) : ?>
      · Dieser Server unterstützt die Direktübermittlung noch nicht.
    <?php endif; ?>
  </div>

  <section class="dg-panel">
    <form method="get" action="/app" class="dg-form dg-btn-row">
      <input type="hidden" name="page" value="lohn-elster">
      <label class="dg-field">
        <span><?= HrUiText::e('Monat (LStA)') ?></span>
        <input type="month" name="month" value="<?= View::escape($month) ?>" required>
      </label>
      <?php
      $helpFieldPage = 'lohn-elster';
      $helpFieldTab = '';
      $helpFieldName = 'month';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Anzeigen') ?></button>
    </form>
    <p class="dg-field-hint">
      Testbereit: <?= $ericReady ? 'ja' : 'nein' ?> ·
      Live-Anmeldung: <?= $lstaLive ? 'freigeschaltet' : 'gesperrt' ?>
    </p>
  </section>

  <?php if ($error !== '') : ?>
    <div class="dg-flash dg-flash--warning"><?= View::escape($error) ?></div>
  <?php endif; ?>

  <nav class="dg-toolbar dg-mt-4 dg-mb-4">
    <a class="dg-button<?= $tab === 'lsta' ? ' dg-button--primary' : '' ?>" href="<?= View::escape($base) ?>&amp;tab=lsta"><?= HrUiText::e('LSt-Anmeldung') ?></a>
    <a class="dg-button<?= $tab === 'lstb' ? ' dg-button--primary' : '' ?>" href="<?= View::escape($base) ?>&amp;tab=lstb">Bescheinigung <?= $y ?></a>
  </nav>

  <?php if ($tab === 'lsta' && $lsta !== null) : ?>
    <?php
      $a = is_array($lsta['amounts'] ?? null) ? $lsta['amounts'] : [];
      $warn = is_array($lsta['warnings'] ?? null) ? $lsta['warnings'] : [];
    ?>
    <?php if ($warn !== []) : ?>
      <div class="dg-flash dg-flash--warning">
        <ul><?php foreach ($warn as $w) : ?><li><?= View::escape((string) $w) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <tbody>
          <tr><th><?= HrUiText::e('Steuernummer') ?></th><td><?= View::escape((string) ($lsta['tax_number_est'] ?? '')) ?></td></tr>
          <tr><th><?= HrUiText::e('Finanzamt') ?></th><td><?= View::escape((string) ($lsta['finanzamt_name'] ?? '')) ?> <?= View::escape((string) ($lsta['finanzamt_bufo'] ?? '')) ?></td></tr>
          <tr><th><?= HrUiText::e('Runs') ?></th><td><?= View::escape(implode(', ', is_array($lsta['source_run_ids'] ?? null) ? $lsta['source_run_ids'] : [])) ?></td></tr>
          <tr><th><?= HrUiText::e('LSt') ?></th><td class="dg-table__num"><?= View::escape($money((float) ($a['lst'] ?? 0))) ?> €</td></tr>
          <tr><th><?= HrUiText::e('SolZ') ?></th><td class="dg-table__num"><?= View::escape($money((float) ($a['solz'] ?? 0))) ?> €</td></tr>
          <tr><th><?= HrUiText::e('KiSt') ?></th><td class="dg-table__num"><?= View::escape($money((float) ($a['kst'] ?? 0))) ?> €</td></tr>
          <tr><th><?= HrUiText::e('Flat-LSt (getrennt)') ?></th><td class="dg-table__num"><?= View::escape($money((float) ($a['flat_lst'] ?? 0))) ?> €</td></tr>
          <tr><th><?= HrUiText::e('MA ok') ?></th><td class="dg-table__num"><?= (int) ($a['employee_count'] ?? 0) ?></td></tr>
        </tbody>
      </table>
    </div>
    <div class="dg-toolbar dg-mt-4 dg-mb-4">
      <a class="dg-button dg-button--primary" href="<?= View::escape($base) ?>&amp;tab=lsta&amp;download=csv"><?= HrUiText::e('Kontroll-CSV') ?></a>
      <?php if ($canTest) : ?>
        <form method="post" action="<?= View::escape($base) ?>&amp;tab=lsta" class="dg-form dg-btn-row">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="elster_action" value="lsta_test">
          <input type="hidden" name="month" value="<?= View::escape($month) ?>">
          <label class="dg-field">
            <span><?= HrUiText::e('Begründung (≥10)') ?></span>
            <input type="text" class="dg-input--mid" name="reason" required minlength="10" placeholder="<?= HrUiText::e('Test-Payload LStA geprüft') ?>">
          </label>
          <?php
          $helpFieldPage = 'lohn-elster';
          $helpFieldTab = '';
          $helpFieldName = 'reason';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <button type="submit" class="dg-button"<?= !empty($lsta['can_send_structurally']) ? '' : ' disabled' ?>>
            <?= HrUiText::e('Test-Payload speichern') ?>
          </button>
        </form>
      <?php else : ?>
        <p class="dg-field-hint">Test-Payload speichern: Recht lohn=full erforderlich.</p>
      <?php endif; ?>
      <button type="button" class="dg-button" disabled title="<?= HrUiText::e('Noch nicht freigeschaltet') ?>"><?= HrUiText::e('Live an Finanzamt (gesperrt)') ?></button>
    </div>
  <?php endif; ?>

  <?php if ($tab === 'lstb' && $lstb !== null) : ?>
    <?php
      $rows = is_array($lstb['rows'] ?? null) ? $lstb['rows'] : [];
      $bw = is_array($lstb['warnings'] ?? null) ? $lstb['warnings'] : [];
    ?>
    <?php if ($bw !== []) : ?>
      <div class="dg-flash dg-flash--warning">
        <ul><?php foreach (array_slice($bw, 0, 20) as $w) : ?><li><?= View::escape((string) $w) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>
    <p class="dg-field-hint">
      Eligibel: <?= (int) ($lstb['eligible_count'] ?? 0) ?> ·
      Bescheinigungs-Versand folgt nach Live-Anmeldung (aktuell Vorschau + CSV).
    </p>
    <div class="dg-toolbar dg-mb-4">
      <a class="dg-button dg-button--primary" href="<?= View::escape($base) ?>&amp;tab=lstb&amp;download=csv">Bescheinigungs-CSV <?= $y ?></a>
    </div>
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr><th><?= HrUiText::e('MA') ?></th><th><?= HrUiText::e('IdNr') ?></th><th class="dg-table__num"><?= HrUiText::e('LSt') ?></th><th class="dg-table__num"><?= HrUiText::e('SolZ') ?></th><th class="dg-table__num"><?= HrUiText::e('KiSt') ?></th><th><?= HrUiText::e('Eligibel') ?></th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row) : ?>
            <tr>
              <td><?= View::escape((string) ($row['label'] ?? '')) ?></td>
              <td><code><?= View::escape((string) ($row['tax_id'] ?? '')) ?></code></td>
              <td class="dg-table__num"><?= View::escape($money((float) ($row['lst'] ?? 0))) ?></td>
              <td class="dg-table__num"><?= View::escape($money((float) ($row['solz'] ?? 0))) ?></td>
              <td class="dg-table__num"><?= View::escape($money((float) ($row['kst'] ?? 0))) ?></td>
              <td><?= !empty($row['eligible']) ? 'ja' : 'nein' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <details class="dg-panel dg-mt-4 dg-mb-4">
    <summary><strong><?= HrUiText::e('Betriebsprüfer-Stichprobe') ?></strong></summary>
    <ol>
      <?php foreach ($checklist as $item) : ?>
        <li><?= View::escape((string) $item) ?></li>
      <?php endforeach; ?>
    </ol>
  </details>

  <details class="dg-panel dg-mt-4 dg-mb-4">
    <summary><strong><?= HrUiText::e('Checkliste vor Live-Anmeldung') ?></strong></summary>
    <p class="dg-field-hint">
      Live-Senden bleibt gesperrt, bis alle Punkte erfüllt sind und die Freigabe
      unter Einstellungen → Lohn bewusst gesetzt wurde.
    </p>
    <ol>
      <?php foreach ($gateChecklist as $item) : ?>
        <li><?= View::escape((string) $item) ?></li>
      <?php endforeach; ?>
    </ol>
  </details>

  <?php if ($subs !== []) : ?>
    <h3 class="dg-subsection-title"><?= HrUiText::e('Lohn-ELSTER Abgaben / Tests') ?></h3>
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr><th><?= HrUiText::e('ID') ?></th><th><?= HrUiText::e('Typ') ?></th><th><?= HrUiText::e('Periode') ?></th><th><?= HrUiText::e('Status') ?></th><th><?= HrUiText::e('Test') ?></th><th><?= HrUiText::e('Hinweis') ?></th></tr>
        </thead>
        <tbody>
          <?php foreach ($subs as $s) : ?>
            <tr>
              <td>#<?= (int) ($s['id'] ?? 0) ?></td>
              <td><?= View::escape((string) ($s['form_type'] ?? '')) ?></td>
              <td><?= (int) ($s['period_year'] ?? 0) ?>-<?= sprintf('%02d', (int) ($s['period_month'] ?? 0)) ?></td>
              <td><?= View::escape((string) ($s['status'] ?? '')) ?></td>
              <td><?= !empty($s['test_mode']) ? 'ja' : 'nein' ?></td>
              <td><?= View::escape(mb_substr((string) ($s['response_summary'] ?? ''), 0, 120)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
