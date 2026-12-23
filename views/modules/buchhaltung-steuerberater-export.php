<?php
/**
 * @var int $datevExportYear
 * @var list<int> $datevExportYears
 * @var array{consultant_number: string, client_number: string} $datevExportSettings
 * @var bool $dbConnected
 * @var bool $canEdit
 * @var array<string, mixed>|null $datevExtfPreview
 * @var bool $datevExtfHasPending
 * @var array{type: string, message: string}|null $flash
 */
$year = (int) ($datevExportYear ?? (int) date('Y'));
$years = $datevExportYears ?? [(int) date('Y')];
$settings = $datevExportSettings ?? DatevExportSettings::forForm();
$configured = DatevExportSettings::isConfigured();
$canEdit = (bool) ($canEdit ?? false);
$base = '/app?page=buchhaltung-steuerberater-export&year=' . (int) $year;
?>
<div class="dg-wrap dg-buchhaltung-steuerberater-export">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= AccountingUiText::e('Steuerberater-Export') ?></h1>
    <p class="dg-lead"><?= AccountingUiText::e('DATEV, Agenda, Addison — Buchungsstapel, Stammdaten und Belege.') ?></p>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= AccountingUiText::e('Datenbank nicht verbunden.') ?></div>
  <?php endif; ?>

  <?php if (!$configured) : ?>
    <div class="dg-flash dg-flash--warning">
      Berater- und Mandantennummer fehlen.
      <a href="<?= View::escape(SettingsRegistry::tabUrl('chart-of-accounts')) ?>"><?= AccountingUiText::e('In den Einstellungen pflegen') ?></a>
    </div>
  <?php endif; ?>

  <form class="dg-panel dg-ledger-filters" method="get" action="/app">
    <input type="hidden" name="page" value="buchhaltung-steuerberater-export">
    <label class="dg-field">
      <span><?= AccountingUiText::e('Geschäftsjahr') ?></span>
      <select name="year" onchange="this.form.submit()">
        <?php foreach ($years as $y) : ?>
          <option value="<?= (int) $y ?>"<?= $year === (int) $y ? ' selected' : '' ?>><?= (int) $y ?></option>
        <?php endforeach; ?>
      </select>
    </label>
      <?php
      $helpFieldPage = 'buchhaltung-steuerberater-export';
      $helpFieldTab = '';
      $helpFieldName = 'year';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
  </form>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('Buchungsstapel') ?></h2>
    <p class="dg-field-hint">
      Berater-Nr.: <?= View::escape((string) ($settings['consultant_number'] ?? '')) ?: '—' ?>
      &middot; Mandanten-Nr.: <?= View::escape((string) ($settings['client_number'] ?? '')) ?: '—' ?>
      &middot; Inkl. Belege, manuelle Buchungen und GuV-Abschluss
    </p>
    <div class="dg-form-actions">
      <a class="dg-button dg-button--primary" href="<?= View::escape($base . '&download=datev') ?>"<?= !$configured ? ' aria-disabled="true"' : '' ?>><?= AccountingUiText::e('DATEV EXTF (700/21)') ?></a>
      <a class="dg-button" href="<?= View::escape($base . '&download=agenda') ?>"><?= AccountingUiText::e('Agenda CSV') ?></a>
      <a class="dg-button" href="<?= View::escape($base . '&download=addison') ?>"<?= !$configured ? ' aria-disabled="true"' : '' ?>><?= AccountingUiText::e('Addison (DATEV-kompatibel)') ?></a>
    </div>
  </section>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('Stammdaten &amp; Belege') ?></h2>
    <div class="dg-form-actions">
      <a class="dg-button" href="<?= View::escape($base . '&download=stammdaten') ?>"<?= !$configured ? ' aria-disabled="true"' : '' ?>><?= AccountingUiText::e('Kontenbeschriftungen (EXTF)') ?></a>
      <a class="dg-button" href="<?= View::escape($base . '&download=personen') ?>"><?= AccountingUiText::e('Personenkonten CSV') ?></a>
      <a class="dg-button" href="<?= View::escape($base . '&download=belege') ?>"<?= !$configured ? ' aria-disabled="true"' : '' ?>><?= AccountingUiText::e('ZIP mit Belegbildern') ?></a>
      <a class="dg-button dg-button--primary" href="<?= View::escape($base . '&download=paket') ?>"<?= !$configured ? ' aria-disabled="true"' : '' ?>><?= AccountingUiText::e('Komplett-Paket (ZIP)') ?></a>
    </div>
    <p class="dg-field-hint"><?= AccountingUiText::e('Agenda und Addison importieren über Transfer → DATEV-Import-Assistent in der Kanzlei-Software.') ?></p>
  </section>

  <?php
    View::partial('partials/datev-extf-booking-import', [
        'canEdit' => $canEdit,
        'dbConnected' => $dbConnected,
        'datevExportYear' => $year,
        'datevExtfPreview' => $datevExtfPreview ?? null,
        'datevExtfHasPending' => !empty($datevExtfHasPending),
    ]);
  ?>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('GoBD-Prüferexport') ?></h2>
    <p class="dg-field-hint">
      Maschinenlesbarer Zeitraumexport (Journal, Belegindex, Konten, USt-Versteuerung) inkl. Manifest-Hash —
      zur Vorlage bei Betriebsprüfung. Enthält auch die Verfahrensdokumentation-Vorlagen (FiBu + Registerkasse).
    </p>
    <div class="dg-form-actions">
      <a class="dg-button dg-button--primary" href="<?= View::escape($base . '&download=gobd') ?>"><?= AccountingUiText::e('GoBD-Prüferexport (ZIP)') ?></a>
    </div>
  </section>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('Verfahrensdokumentation') ?></h2>
    <p class="dg-field-hint">
      Vorlagen zum Ausfüllen (Platzhalter Firma, Verantwortliche, Backup). Kein Versand an Behörden —
      nur Download für Akte und Prüfung. Registerkasse-Baustein ergänzt die FiBu-Vorlage.
    </p>
    <div class="dg-form-actions">
      <a class="dg-button dg-button--primary" href="<?= View::escape($base . '&download=verfahrensdoku') ?>"><?= AccountingUiText::e('Beide Vorlagen (ZIP)') ?></a>
      <a class="dg-button" href="<?= View::escape($base . '&download=verfahrensdoku-fibu') ?>"><?= AccountingUiText::e('FiBu-Vorlage') ?></a>
      <a class="dg-button" href="<?= View::escape($base . '&download=verfahrensdoku-kasse') ?>"><?= AccountingUiText::e('Baustein Registerkasse') ?></a>
    </div>
  </section>
</div>
