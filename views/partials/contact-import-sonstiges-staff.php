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
  <h2 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.import.staff_title', 'Mitarbeiter prüfen')) ?></h2>
  <p class="dg-muted">
    <?= View::escape(UiLocale::text('crm.contacts.import.staff_lead', 'Diese Zeilen wirken wie Mitarbeiter (Rolle in der Datei oder erzwungene Auswahl). Bitte bestätigen: wirklich Mitarbeiter — oder Geschäftspartner (Kunde/Lieferant mit Nummern). Kalender nur bei Mitarbeiter und wenn der Haken beim Import gesetzt war. Noch nicht gespeichert.')) ?>
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_staff_resolve" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.row', 'Zeile')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.name', 'Name')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.hint', 'Hinweis')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.numbers_pair', 'KdNr / LiefNr')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.calendar_planned', 'Kalender geplant')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.decision', 'Entscheidung')) ?></th>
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
              <td><?= View::escape($calendarPlanned ? UiLocale::text('crm.contacts.import.yes', 'Ja') : UiLocale::text('crm.contacts.import.no', 'Nein')) ?></td>
              <td>
                <div class="dg-form-section">
                  <label class="dg-field">
                  <span class="dg-visually-hidden"><?= View::escape(UiLocale::tf('crm.contacts.import.decision_row', ['row' => (string) $rowNum], 'Entscheidung Zeile ' . $rowNum)) ?></span>
                  <select name="staff_row[<?= $rowNum ?>][decision]">
                    <option value=""><?= View::escape(UiLocale::text('crm.contacts.choose', '— bitte wählen —')) ?></option>
                    <option value="employee"><?= View::escape(UiLocale::text('crm.contacts.role_employee', 'Mitarbeiter')) ?></option>
                    <option value="partner"><?= View::escape(UiLocale::text('crm.contacts.import.partner', 'Geschäftspartner')) ?></option>
                  </select>
                </label>
                  <?php
                    $helpFieldPage = 'kontakte';
                    $helpFieldTab = '';
                    $helpFieldName = 'staff_row[][decision]';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.import.apply_decisions', 'Entscheidungen übernehmen')) ?></button>
    </div>
  </form>
</section>
