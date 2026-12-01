<?php
/**
 * Review-Liste Mitarbeiter-Verdacht für Kontakt-Import Sonstiges.
 *
 * @var list<array{
 *   row: int,
 *   display_name: string,
 *   role_hint: string,
 *   create_calendar_requested: bool,
 *   customer_number: string,
 *   supplier_number: string
 * }> $contactImportSonstigesStaffSuspects
 * @var User|null $user
 */
$staffRows = is_array($contactImportSonstigesStaffSuspects ?? null) ? $contactImportSonstigesStaffSuspects : [];
if ($staffRows === []) {
    return;
}
if (!isset($user) || !ContactFileImportService::isAllowed($user)) {
    return;
}
?>
<section class="dg-panel dg-panel--notice dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title">Mitarbeiter prüfen</h2>
  <p class="dg-muted">
    Diese Zeilen wirken wie Mitarbeiter (Rolle in der Datei oder erzwungene Auswahl).
    Bitte bestätigen: wirklich Mitarbeiter — oder Geschäftspartner (Kunde/Lieferant mit Nummern).
    Kalender nur bei Mitarbeiter und wenn der Haken beim Import gesetzt war. Noch nicht gespeichert.
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_staff_resolve" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th>Zeile</th>
            <th>Name</th>
            <th>Hinweis</th>
            <th>KdNr / LiefNr</th>
            <th>Kalender geplant</th>
            <th>Entscheidung</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($staffRows as $sr) : ?>
            <?php
              $rowNum = (int) ($sr['row'] ?? 0);
              $cust = trim((string) ($sr['customer_number'] ?? ''));
              $supp = trim((string) ($sr['supplier_number'] ?? ''));
              $numbers = trim(($cust !== '' ? $cust : '—') . ' / ' . ($supp !== '' ? $supp : '—'));
              $calendarPlanned = !empty($sr['create_calendar_requested']);
            ?>
            <tr>
              <td><?= $rowNum ?></td>
              <td><?= View::escape((string) ($sr['display_name'] ?? '')) ?></td>
              <td><?= View::escape((string) ($sr['role_hint'] ?? '')) ?></td>
              <td><?= View::escape($numbers) ?></td>
              <td><?= $calendarPlanned ? 'Ja' : 'Nein' ?></td>
              <td>
                <label class="dg-field">
                  <span class="dg-visually-hidden">Entscheidung Zeile <?= $rowNum ?></span>
                  <select name="staff_row[<?= $rowNum ?>][decision]">
                    <option value="">— bitte wählen —</option>
                    <option value="employee">Mitarbeiter</option>
                    <option value="partner">Geschäftspartner</option>
                  </select>
                </label>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary">Entscheidungen übernehmen</button>
    </div>
  </form>
</section>
