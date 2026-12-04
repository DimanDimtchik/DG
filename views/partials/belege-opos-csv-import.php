<?php
/**
 * BI8c — Offene Posten aus Struktur-CSV (Lexoffice/sevDesk): Upload, Vorschau, Entwürfe.
 *
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var bool $isDienstleistungenFocus
 * @var array<string, mixed>|null $oposCsvPreview
 * @var bool $oposCsvNeedsTreatAll
 * @var bool $oposCsvHasPending
 */
$canEdit = (bool) ($canEdit ?? false);
$dbConnected = (bool) ($dbConnected ?? false);
$isDienstleistungenFocus = (bool) ($isDienstleistungenFocus ?? false);
$preview = is_array($oposCsvPreview ?? null) ? $oposCsvPreview : null;
$needsTreatAll = !empty($oposCsvNeedsTreatAll)
    || (!empty($preview['needs_treat_all_as_open']));
$hasPending = !empty($oposCsvHasPending);

if (!$canEdit || !$dbConnected || $isDienstleistungenFocus) {
    return;
}

$stats = is_array($preview['stats'] ?? null) ? $preview['stats'] : [];
$previewOk = !empty($preview['ok']);
$previewRows = is_array($preview['rows'] ?? null) ? $preview['rows'] : [];
?>
<section class="dg-panel" id="dg-belege-opos-csv-import">
  <h2>Offene Posten aus CSV</h2>
  <p class="dg-muted">
    Export offener Rechnungen aus Lexoffice oder sevDesk (CSV oder Excel).
    Pro Zeile entsteht ein Beleg-Entwurf — ohne automatische Buchung und ohne neuen Kontakt.
    Danach <?= View::escape(VoucherOposCsvImportService::userPhraseReviewDrafts()) ?>.
    Die CSV ersetzt kein PDF-Original.
  </p>

  <form class="dg-form" method="post" action="/app?page=buchhaltung-belege" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="crm_opos_csv_preview" value="1">
    <div class="dg-form-grid">
      <label class="dg-field">
        <span>CSV- oder Excel-Datei</span>
        <input
          type="file"
          name="opos_csv_file"
          accept="<?= View::escape(VoucherOposCsvImportService::acceptAttribute()) ?>"
          <?= $hasPending && $needsTreatAll ? '' : 'required' ?>
        >
      </label>
      <label class="dg-field dg-field--checkbox">
        <label class="dg-checkbox">
          <input type="checkbox" name="treat_all_as_open" value="1"<?= $needsTreatAll ? ' checked' : '' ?>>
          Alle Zeilen als offen behandeln
        </label>
      </label>
    </div>
    <p class="dg-field-hint">
      Nur nötig, wenn der Export keine Status-Spalte hat. Bezahlt und storniert werden sonst ausgefiltert.
      <?php if ($hasPending && $needsTreatAll) : ?>
        Die letzte Datei liegt noch bereit — Checkbox setzen und erneut Vorschau laden genügt.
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
          <?= (int) ($stats['creatable'] ?? 0) ?> übernehmbar,
          <?= (int) ($stats['skipped'] ?? 0) ?> übersprungen
          <?php if ((int) ($stats['duplicates'] ?? 0) > 0) : ?>
            (davon <?= (int) $stats['duplicates'] ?> mit vorhandener Belegnummer)
          <?php endif; ?>.
        </p>

        <?php if ($previewRows !== []) : ?>
          <div class="dg-table-wrap">
            <table class="dg-table">
              <thead>
                <tr>
                  <th>Zeile</th>
                  <th>Status</th>
                  <th>Belegnr.</th>
                  <th>Datum</th>
                  <th>Kontakt</th>
                  <th>Brutto</th>
                  <th>Hinweis</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($previewRows as $row) :
                    if (!is_array($row)) {
                        continue;
                    }
                    $canCreate = !empty($row['can_create']);
                    $status = $canCreate
                        ? 'Übernehmen'
                        : (string) ($row['create_block_reason'] ?? $row['skip_reason'] ?? 'Übersprungen');
                    $gross = $row['gross_amount'] ?? null;
                    $grossLabel = $gross === null ? '—' : number_format((float) $gross, 2, ',', '.') . ' €';
                    $hints = [];
                    if (!empty($row['gaps']) && is_array($row['gaps'])) {
                        $hints[] = 'Lücken: ' . implode(', ', array_map('strval', $row['gaps']));
                    }
                    $contactHint = trim((string) ($row['contact_match_hint'] ?? ''));
                    if ($contactHint !== '') {
                        $hints[] = $contactHint;
                    }
                    $accountHint = trim((string) ($row['account_hint'] ?? ''));
                    if ($accountHint !== '') {
                        $hints[] = $accountHint;
                    }
                    foreach (is_array($row['hints'] ?? null) ? $row['hints'] : [] as $h) {
                        $h = trim((string) $h);
                        if ($h !== '') {
                            $hints[] = $h;
                        }
                    }
                    ?>
                  <tr>
                    <td><?= (int) ($row['line'] ?? 0) ?></td>
                    <td><?= View::escape($status) ?></td>
                    <td><?= View::escape((string) ($row['invoice_number'] ?? '—')) ?></td>
                    <td><?= View::escape((string) ($row['voucher_date'] ?? '—')) ?></td>
                    <td><?= View::escape((string) ($row['contact_name'] ?? '—')) ?></td>
                    <td><?= View::escape($grossLabel) ?></td>
                    <td><?= View::escape($hints !== [] ? implode(' · ', $hints) : '—') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <?php if ((int) ($stats['creatable'] ?? 0) > 0) : ?>
          <form class="dg-form" method="post" action="/app?page=buchhaltung-belege">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="crm_opos_csv_commit" value="1">
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary">
                <?= (int) $stats['creatable'] ?> Entwurf<?= ((int) $stats['creatable'] === 1) ? '' : 'e' ?> anlegen
              </button>
            </div>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>
