<?php
/**
 * Belege aus Tabelle (CSV/Excel) — Upload → Staging-Summary (Prüflisten folgen).
 *
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var bool $isDienstleistungenFocus
 * @var array<string, mixed>|null $voucherTableImportStaging
 * @var bool $voucherTableImportNeedsTreatAll
 */
$canEdit = (bool) ($canEdit ?? false);
$dbConnected = (bool) ($dbConnected ?? false);
$isDienstleistungenFocus = (bool) ($isDienstleistungenFocus ?? false);
$staging = is_array($voucherTableImportStaging ?? null) ? $voucherTableImportStaging : null;
$needsTreatAll = !empty($voucherTableImportNeedsTreatAll);

if (!$canEdit || !$dbConnected || $isDienstleistungenFocus) {
    return;
}

$summary = is_array($staging['summary'] ?? null) ? $staging['summary'] : [];
$hasStaging = $staging !== null;
$candidates = (int) ($summary['candidates'] ?? 0);
$skipped = (int) ($summary['skipped'] ?? 0);
$total = (int) ($summary['total'] ?? 0);
$gaps = (int) ($summary['gaps'] ?? 0);
$duplicates = (int) ($summary['duplicates'] ?? 0);
$contactHints = (int) ($summary['contact_hints'] ?? 0);
$filename = trim((string) ($staging['filename'] ?? ''));
$gapReviewRows = $hasStaging ? VoucherTableImportService::gapReviewRows($staging) : [];
$pflichtGapCount = count($gapReviewRows);
$conflictReviewRows = $hasStaging ? VoucherTableImportService::numberConflictReviewRows($staging) : [];
$conflictCount = count($conflictReviewRows);
$contactReviewRows = $hasStaging ? VoucherTableImportService::contactReviewRows($staging) : [];
$contactReviewCount = count($contactReviewRows);
$skippedReviewRows = $hasStaging ? VoucherTableImportService::skippedReviewRows($staging) : [];
$skippedReviewCount = count($skippedReviewRows);
$attachmentSummary = $hasStaging
    ? VoucherTableImportService::attachmentSummary($staging)
    : ['matched' => 0, 'unmatched' => 0, 'unmatched_names' => [], 'errors' => []];
$attachmentMatched = (int) ($attachmentSummary['matched'] ?? 0);
$attachmentUnmatched = (int) ($attachmentSummary['unmatched'] ?? 0);
$attachmentUnmatchedNames = is_array($attachmentSummary['unmatched_names'] ?? null)
    ? $attachmentSummary['unmatched_names']
    : [];
$attentionSummary = $hasStaging
    ? VoucherTableImportService::openImportAttentionSummary($staging)
    : null;
$openTotal = (int) ($attentionSummary['open_total'] ?? ($pflichtGapCount + $conflictCount + $contactReviewCount));
?>
<section class="dg-panel" id="dg-belege-table-import">
  <h2><?= AccountingUiText::e('Belege aus Tabelle importieren') ?></h2>
  <p class="dg-muted">
    CSV oder Excel mit offenen Rechnungen (z. B. Lexoffice oder sevDesk).
    Die Datei wird zuerst geprüft — Entwürfe entstehen erst nach den Prüflisten, ohne automatische Buchung und ohne neuen Kontakt.
  </p>

  <form class="dg-form" method="post" action="/app?page=buchhaltung-belege" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="crm_voucher_table_import" value="1">
    <div class="dg-form-grid">
      <label class="dg-field">
        <span><?= AccountingUiText::e('CSV- oder Excel-Datei') ?></span>
        <input
          type="file"
          name="voucher_table_file"
          accept="<?= View::escape(VoucherTableImportService::acceptAttribute()) ?>"
          required
        >
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-belege';
        $helpFieldTab = '';
        $helpFieldName = 'voucher_table_file';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field dg-field--checkbox">
        <label class="dg-checkbox">
          <input type="checkbox" name="treat_all_as_open" value="1"<?= $needsTreatAll ? ' checked' : '' ?>>
          Alle Zeilen als offen behandeln
        </label>
      </label>
          <?php
          $helpFieldPage = 'buchhaltung-belege';
          $helpFieldTab = '';
          $helpFieldName = 'treat_all_as_open';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
    </div>
    <p class="dg-field-hint">
      Nur nötig, wenn der Export keine Status-Spalte hat. Bezahlt und storniert werden sonst ausgefiltert.
    </p>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Tabelle prüfen') ?></button>
    </div>
  </form>

  <?php if ($hasStaging) : ?>
    <div class="dg-stack dg-mt-4">
      <section class="dg-panel dg-panel--notice">
        <h3 class="dg-subsection-title"><?= AccountingUiText::e('Tabelle noch in Prüfung') ?></h3>
        <p class="dg-muted">
          <?php if ($filename !== '') : ?>
            Datei <?= View::escape($filename) ?>:
          <?php endif; ?>
          <?= (int) $candidates ?> Zeile<?= $candidates === 1 ? '' : 'n' ?> in Prüfung,
          <?= (int) $skipped ?> übersprungen
          <?php if ($total > 0) : ?>
            (<?= (int) $total ?> insgesamt)
          <?php endif; ?>.
          <?php if ($openTotal > 0) : ?>
            Offene Prüfpunkte: <?= (int) $openTotal ?>
            (<?php
              $parts = [];
              if ($pflichtGapCount > 0) {
                  $parts[] = $pflichtGapCount . ' Pflichtlücke' . ($pflichtGapCount === 1 ? '' : 'n');
              } elseif ($gaps > 0) {
                  $parts[] = $gaps . ' Lücke' . ($gaps === 1 ? '' : 'n');
              }
              if ($conflictCount > 0) {
                  $parts[] = $conflictCount . ' Nummernkonflikt' . ($conflictCount === 1 ? '' : 'e');
              } elseif ($duplicates > 0) {
                  $parts[] = $duplicates . ' Nummernkonflikt' . ($duplicates === 1 ? '' : 'e');
              }
              if ($contactReviewCount > 0) {
                  $parts[] = $contactReviewCount . ' Kontakt';
              } elseif ($contactHints > 0) {
                  $parts[] = $contactHints . ' Kontakt';
              }
              echo View::escape(implode(', ', $parts));
            ?>).
          <?php else : ?>
            Keine offenen Pflichtprüfungen — freigegebene Zeilen können als Entwürfe gespeichert werden.
          <?php endif; ?>
          <?php if ($attachmentMatched > 0 || $attachmentUnmatched > 0) : ?>
            Anhänge:
            <?= (int) $attachmentMatched ?> zugeordnet
            <?php if ($attachmentUnmatched > 0) : ?>
              , <?= (int) $attachmentUnmatched ?> ohne passende Belegnummer
              <?php if ($attachmentUnmatchedNames !== []) : ?>
                (<?= View::escape(implode(', ', array_slice($attachmentUnmatchedNames, 0, 5))) ?><?= count($attachmentUnmatchedNames) > 5 ? ' …' : '' ?>)
              <?php endif; ?>
            <?php endif; ?>.
          <?php endif; ?>
        </p>
      </section>

      <section class="dg-panel" id="dg-belege-table-import-attachments">
        <h3 class="dg-subsection-title"><?= AccountingUiText::e('PDF-Anhänge zuordnen (optional)') ?></h3>
        <p class="dg-muted">
          Einzeldateien oder ZIP. Der Dateiname muss die Belegnummer enthalten — dann hängt der Anhang am späteren Entwurf.
          Ohne Treffer bleibt ein Hinweis in der Prüfung; der Tabellenimport funktioniert auch ohne Anhänge.
        </p>
        <form class="dg-form" method="post" action="/app?page=buchhaltung-belege" enctype="multipart/form-data">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="crm_voucher_table_import_attachments" value="1">
          <div class="dg-form-grid">
            <label class="dg-field">
              <span><?= AccountingUiText::e('Anhänge (PDF, Bild, XML oder ZIP)') ?></span>
              <input
                type="file"
                name="voucher_table_attachments[]"
                accept="<?= View::escape(VoucherTableImportService::attachmentAcceptAttribute()) ?>"
                multiple
                required
              >
            </label>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'voucher_table_attachments[]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
          </div>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--secondary"><?= AccountingUiText::e('Anhänge zuordnen') ?></button>
          </div>
        </form>
      </section>

      <?php
        View::partial('partials/belege-table-import-gaps', [
            'voucherTableImportGaps' => $gapReviewRows,
            'canEdit' => $canEdit,
        ]);
        View::partial('partials/belege-table-import-conflicts', [
            'voucherTableImportConflicts' => $conflictReviewRows,
            'canEdit' => $canEdit,
        ]);
        View::partial('partials/belege-table-import-contacts', [
            'voucherTableImportContacts' => $contactReviewRows,
            'canEdit' => $canEdit,
        ]);
        View::partial('partials/belege-table-import-skipped', [
            'voucherTableImportSkipped' => $skippedReviewRows,
            'canEdit' => $canEdit,
        ]);
      ?>
      <?php if (
          $pflichtGapCount === 0
          && $conflictCount === 0
          && $contactReviewCount === 0
          && $skippedReviewCount === 0
      ) : ?>
        <p class="dg-muted"><?= AccountingUiText::e('Keine offenen Prüflisten — freigegebene Zeilen werden als Entwürfe gespeichert (ohne Buchung).') ?></p>
      <?php elseif ($pflichtGapCount === 0 && $conflictCount === 0 && $contactReviewCount === 0) : ?>
        <p class="dg-muted"><?= AccountingUiText::e('Übersprungene Zeilen sind sichtbar. Freigegebene Zeilen werden als Entwürfe gespeichert, sobald keine Pflichtprüfungen mehr offen sind.') ?></p>
      <?php endif; ?>
      <form class="dg-form" method="post" action="/app?page=buchhaltung-belege">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="crm_voucher_table_import_discard" value="1">
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--secondary"><?= AccountingUiText::e('Prüfung verwerfen') ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>
</section>
