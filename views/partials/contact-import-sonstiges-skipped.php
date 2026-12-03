<?php
/**
 * Aus dem Sonstiges-Import ausgelassene Zeilen (wieder aufnehmbar).
 *
 * @var list<array{row: int, display_name: string, customer_number: string, supplier_number: string}> $contactImportSonstigesSkipped
 * @var User|null $user
 */
$skippedRows = is_array($contactImportSonstigesSkipped ?? null) ? $contactImportSonstigesSkipped : [];
if ($skippedRows === []) {
    return;
}
if (!isset($user) || !ContactFileImportService::isAllowed($user)) {
    return;
}
?>
<section class="dg-panel dg-panel--muted dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title">Nicht importiert</h2>
  <p class="dg-muted">
    Diese Zeilen wurden bewusst ausgelassen und werden beim Speichern nicht angelegt.
    „Wieder aufnehmen“ holt sie zurück in die Prüflisten (z. B. Nummernkonflikt).
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_skip_restore" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th>Zeile</th>
            <th>Name</th>
            <th>KdNr</th>
            <th>LiefNr</th>
            <th>Wieder aufnehmen</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($skippedRows as $sr) : ?>
            <?php $rowNum = (int) ($sr['row'] ?? 0); ?>
            <tr>
              <td><?= $rowNum ?></td>
              <td><?= View::escape((string) ($sr['display_name'] ?? '')) ?></td>
              <td><?= View::escape((string) ($sr['customer_number'] ?? '')) ?></td>
              <td><?= View::escape((string) ($sr['supplier_number'] ?? '')) ?></td>
              <td class="dg-table__actions">
                <div class="dg-table__actions-group">
                  <label class="dg-field dg-field--checkbox">
                    <input type="checkbox" name="skipped_row[<?= $rowNum ?>]" value="1" checked>
                    <span>Ja</span>
                  </label>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--secondary">Wieder aufnehmen</button>
    </div>
  </form>
</section>
