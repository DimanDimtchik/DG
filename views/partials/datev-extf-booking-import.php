<?php
/**
 * DATEV EXTF Buchungsstapel: Upload + Vorschau (kein Journal-Write).
 *
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array<string, mixed>|null $datevExtfPreview
 * @var bool $datevExtfHasPending
 * @var int $datevExportYear
 */
$canEdit = (bool) ($canEdit ?? false);
$dbConnected = (bool) ($dbConnected ?? false);
$preview = is_array($datevExtfPreview ?? null) ? $datevExtfPreview : null;
$hasPending = !empty($datevExtfHasPending);

if (!$canEdit || !$dbConnected) {
    return;
}

$stats = is_array($preview['stats'] ?? null) ? $preview['stats'] : [];
$meta = is_array($preview['meta'] ?? null) ? $preview['meta'] : [];
$expected = is_array($preview['expected'] ?? null) ? $preview['expected'] : DatevExportSettings::config();
$previewOk = !empty($preview['ok']);
$previewRows = is_array($preview['rows'] ?? null) ? $preview['rows'] : [];
$warnings = is_array($preview['warnings'] ?? null) ? $preview['warnings'] : [];
$year = (int) ($datevExportYear ?? (int) date('Y'));
$formAction = '/app?page=buchhaltung-steuerberater-export&year=' . $year;

$matchLabel = static function (?bool $match): string {
    if ($match === true) {
        return 'stimmt überein';
    }
    if ($match === false) {
        return 'weicht ab';
    }

    return 'nicht geprüft';
};

$formatMoney = static function ($value): string {
    if ($value === null || $value === '') {
        return '—';
    }

    return number_format((float) $value, 2, ',', '.') . ' €';
};
?>
<section class="dg-panel" id="dg-datev-extf-booking-import">
  <h2 class="dg-subsection-title">DATEV-Buchungsstapel prüfen</h2>
  <p class="dg-muted">
    EXTF-Buchungsstapel (CSV) hochladen und prüfen — Berater-/Mandantennummer und Kontenrahmen.
    <?= View::escape(DatevExtfBookingImportService::userPhrasePreviewOnly()) ?>
    <?= View::escape(DatevExtfBookingImportService::userHintMissingReceipts()) ?>
  </p>

  <form class="dg-form" method="post" action="<?= View::escape($formAction) ?>" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="crm_datev_extf_preview" value="1">
    <div class="dg-form-grid">
      <label class="dg-field">
        <span>DATEV-Buchungsstapel (CSV/TXT)</span>
        <input
          type="file"
          name="datev_extf_file"
          accept="<?= View::escape(DatevExtfBookingImportService::acceptAttribute()) ?>"
          required
        >
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-steuerberater-export';
        $helpFieldTab = '';
        $helpFieldName = 'datev_extf_file';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
    </div>
    <p class="dg-field-hint">
      Berater-Nr. Einstellung: <?= View::escape((string) ($expected['consultant_number'] ?? '')) ?: '—' ?>
      · Mandanten-Nr. Einstellung: <?= View::escape((string) ($expected['client_number'] ?? '')) ?: '—' ?>
      <?php if ($hasPending) : ?>
        · Letzte Datei liegt noch bereit — neue Datei ersetzt die Vorschau.
      <?php endif; ?>
    </p>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--secondary">Vorschau anzeigen</button>
    </div>
  </form>

  <?php if ($preview !== null) : ?>
    <div class="dg-stack dg-mt-4">
      <?php if (!$previewOk) : ?>
        <p class="dg-flash dg-flash--error">
          <?= View::escape((string) ($preview['error'] ?? 'Vorschau fehlgeschlagen.')) ?>
        </p>
      <?php else : ?>
        <p class="dg-muted">
          Datei <?= View::escape((string) ($preview['filename'] ?? '')) ?>:
          <?= (int) ($stats['total'] ?? 0) ?> Zeilen,
          <?= (int) ($stats['candidates'] ?? 0) ?> prüfbar,
          <?= (int) ($stats['skipped'] ?? 0) ?> übersprungen.
          Soll <?= View::escape($formatMoney($stats['sum_soll'] ?? 0)) ?>,
          Haben <?= View::escape($formatMoney($stats['sum_haben'] ?? 0)) ?>
          <?php if (empty($stats['balanced'])) : ?>
            (ungleich)
          <?php endif; ?>.
        </p>

        <p class="dg-field-hint">
          Datei Berater <?= View::escape((string) ($meta['consultant_number'] ?? '')) ?: '—' ?>
          (<?= View::escape($matchLabel(isset($preview['consultant_match']) ? (bool) $preview['consultant_match'] : null)) ?>)
          · Mandant <?= View::escape((string) ($meta['client_number'] ?? '')) ?: '—' ?>
          (<?= View::escape($matchLabel(isset($preview['client_match']) ? (bool) $preview['client_match'] : null)) ?>)
          <?php if (!empty($meta['period_from']) || !empty($meta['period_to'])) : ?>
            · Zeitraum <?= View::escape(View::formatDateDeLabel((string) ($meta['period_from'] ?? ''))) ?>
            bis <?= View::escape(View::formatDateDeLabel((string) ($meta['period_to'] ?? ''))) ?>
          <?php endif; ?>
          <?php if ((int) ($stats['account_gaps'] ?? 0) > 0 || (int) ($stats['contra_gaps'] ?? 0) > 0) : ?>
            · Kontenlücken: Konto <?= (int) ($stats['account_gaps'] ?? 0) ?>,
            Gegenkonto <?= (int) ($stats['contra_gaps'] ?? 0) ?>
          <?php endif; ?>
          <?php if ((int) ($stats['unknown_tax_keys'] ?? 0) > 0) : ?>
            · unbekannte BU-Schlüssel: <?= (int) $stats['unknown_tax_keys'] ?>
          <?php endif; ?>
        </p>

        <?php foreach ($warnings as $warning) :
            $warning = trim((string) $warning);
            if ($warning === '') {
                continue;
            }
            ?>
          <p class="dg-flash dg-flash--warning"><?= View::escape($warning) ?></p>
        <?php endforeach; ?>

        <?php if ($previewRows !== []) : ?>
          <div class="dg-table-wrap">
            <table class="dg-table">
              <thead>
                <tr>
                  <th>Zeile</th>
                  <th>Status</th>
                  <th>Datum</th>
                  <th>S/H</th>
                  <th>Betrag</th>
                  <th>Konto</th>
                  <th>Gegenkonto</th>
                  <th>BU</th>
                  <th>Belegfeld</th>
                  <th>Text</th>
                  <th>Hinweis</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($previewRows as $row) :
                    if (!is_array($row)) {
                        continue;
                    }
                    $sideCode = (string) ($row['side_code'] ?? '');
                    $amountLabel = $formatMoney($row['amount'] ?? null);
                    $accountLabel = (string) ($row['account_number'] ?? '—');
                    if (($row['account_exists'] ?? null) === false) {
                        $accountLabel .= ' (fehlt)';
                    }
                    $contraLabel = (string) ($row['contra_account'] ?? '—');
                    if (($row['contra_exists'] ?? null) === false) {
                        $contraLabel .= ' (fehlt)';
                    }
                    $taxLabel = (string) ($row['tax_key'] ?? '—');
                    if (($row['tax_key_known'] ?? null) === false) {
                        $taxLabel .= ' (?)';
                    }
                    $hints = [];
                    foreach (is_array($row['hints'] ?? null) ? $row['hints'] : [] as $h) {
                        $h = trim((string) $h);
                        if ($h !== '') {
                            $hints[] = $h;
                        }
                    }
                    if (!empty($row['gaps']) && is_array($row['gaps'])) {
                        $hints[] = 'Lücken: ' . implode(', ', array_map('strval', $row['gaps']));
                    }
                    ?>
                  <tr>
                    <td><?= (int) ($row['line'] ?? 0) ?></td>
                    <td><?= View::escape((string) ($row['preview_status'] ?? '—')) ?></td>
                    <td><?= View::escape(View::formatDateDeLabel((string) ($row['posting_date'] ?? ''))) ?></td>
                    <td><?= View::escape($sideCode !== '' ? $sideCode : '—') ?></td>
                    <td><?= View::escape($amountLabel) ?></td>
                    <td><?= View::escape($accountLabel) ?></td>
                    <td><?= View::escape($contraLabel) ?></td>
                    <td><?= View::escape($taxLabel) ?></td>
                    <td><?= View::escape((string) ($row['document_field1'] ?? '—')) ?></td>
                    <td><?= View::escape((string) ($row['description'] ?? '—')) ?></td>
                    <td><?= View::escape($hints !== [] ? implode(' · ', $hints) : '—') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <?php
          $commitPlan = DatevExtfBookingImportService::buildCommitPlan($preview);
          $commitOk = !empty($commitPlan['ok']);
          $commitStats = is_array($commitPlan['stats'] ?? null) ? $commitPlan['stats'] : [];
          $needMismatch = !empty($commitPlan['requires_mismatch_confirm']);
          $needDuplicate = !empty($commitPlan['requires_duplicate_confirm']);
          $blockReasons = is_array($commitPlan['block_reasons'] ?? null) ? $commitPlan['block_reasons'] : [];
        ?>

        <?php if ($blockReasons !== []) : ?>
          <?php foreach ($blockReasons as $reason) :
              $reason = trim((string) $reason);
              if ($reason === '') {
                  continue;
              }
              ?>
            <p class="dg-flash dg-flash--warning"><?= View::escape($reason) ?></p>
          <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($commitOk) : ?>
          <form class="dg-form" method="post" action="<?= View::escape($formAction) ?>">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="crm_datev_extf_commit" value="1">
            <p class="dg-muted">
              <?= (int) ($commitStats['commitable'] ?? 0) ?> Zeilen als manuellen Buchungsstapel übernehmen
              (Soll <?= View::escape($formatMoney($commitStats['sum_soll'] ?? 0)) ?>,
              Haben <?= View::escape($formatMoney($commitStats['sum_haben'] ?? 0)) ?>).
              <?= (int) ($commitStats['skipped'] ?? 0) ?> Zeilen bleiben außen vor.
              Danach unter „Manuelle Buchungen“ prüfbar.
            </p>
            <?php if ($needMismatch) : ?>
              <label class="dg-field dg-field--checkbox">
                <label class="dg-checkbox">
                  <input type="checkbox" name="confirm_mismatch" value="1" required>
                  Berater-/Mandantennummer weicht ab — trotzdem übernehmen
                </label>
              </label>
                  <?php
                  $helpFieldPage = 'buchhaltung-steuerberater-export';
                  $helpFieldTab = '';
                  $helpFieldName = 'confirm_mismatch';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
            <?php endif; ?>
            <?php if ($needDuplicate) : ?>
              <label class="dg-field dg-field--checkbox">
                <label class="dg-checkbox">
                  <input type="checkbox" name="confirm_duplicate" value="1" required>
                  Gleicher Stapel wurde schon übernommen — trotzdem erneut übernehmen
                </label>
              </label>
                  <?php
                  $helpFieldPage = 'buchhaltung-steuerberater-export';
                  $helpFieldTab = '';
                  $helpFieldName = 'confirm_duplicate';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
            <?php endif; ?>
            <p class="dg-field-hint">
              <?= View::escape(DatevExtfBookingImportService::userHintMissingReceipts()) ?>
            </p>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary">
                <?= View::escape(DatevExtfBookingImportService::userPhraseCommitConfirm()) ?>
              </button>
              <a class="dg-button dg-button--ghost" href="/app?page=buchhaltung-manuelle-buchung&amp;year=<?= (int) $year ?>">
                Manuelle Buchungen öffnen
              </a>
            </div>
          </form>
        <?php else : ?>
          <p class="dg-field-hint">
            Übernahme erst möglich, wenn Soll/Haben der gültigen Zeilen ausgeglichen sind und die Konten im Kontenrahmen stehen.
          </p>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
