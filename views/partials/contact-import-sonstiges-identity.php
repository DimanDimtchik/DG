<?php
/**
 * Review-Liste Identitäts-Abweichung (Name / Steuernummer) für Kontakt-Import.
 *
 * @var list<array{
 *   row: int,
 *   display_name: string,
 *   match_hint: string,
 *   reasons: list<string>,
 *   existing_name: string,
 *   incoming_name: string,
 *   existing_tax: string,
 *   incoming_tax: string
 * }> $contactImportSonstigesIdentities
 * @var User|null $user
 */
$identityRows = is_array($contactImportSonstigesIdentities ?? null) ? $contactImportSonstigesIdentities : [];
if ($identityRows === []) {
    return;
}
if (!isset($user) || !ContactFileImportService::isAllowed($user)) {
    return;
}
?>
<section class="dg-panel dg-panel--warning dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.import.identity_title', 'Name / Steuernummer prüfen')) ?></h2>
  <p class="dg-muted">
    <?= View::escape(UiLocale::text('crm.contacts.import.identity_lead', 'Beim Aktualisieren weichen Name oder Steuernummer vom bestehenden Kontakt ab. Bitte bestätigen: Dateiwerte übernehmen, Bestand behalten oder Zeile überspringen. Noch nicht gespeichert.')) ?>
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_identity_resolve" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.row', 'Zeile')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.match', 'Treffer')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.difference', 'Abweichung')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.existing', 'Bestand')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import_file', 'Datei')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.decision', 'Entscheidung')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($identityRows as $ir) : ?>
            <?php
              $rowNum = (int) ($ir['row'] ?? 0);
              $reasons = is_array($ir['reasons'] ?? null) ? $ir['reasons'] : [];
              $reasonLabels = [];
              if (in_array('name', $reasons, true)) {
                  $reasonLabels[] = UiLocale::text('crm.contacts.import.name', 'Name');
              }
              if (in_array('tax_number', $reasons, true)) {
                  $reasonLabels[] = UiLocale::text('crm.contacts.field.tax_number', 'Steuernummer');
              }
              $existingBits = [];
              $incomingBits = [];
              if (in_array('name', $reasons, true)) {
                  $existingBits[] = trim((string) ($ir['existing_name'] ?? '')) !== ''
                      ? (string) $ir['existing_name']
                      : '—';
                  $incomingBits[] = trim((string) ($ir['incoming_name'] ?? '')) !== ''
                      ? (string) $ir['incoming_name']
                      : '—';
              }
              if (in_array('tax_number', $reasons, true)) {
                  $existingBits[] = UiLocale::text('crm.contacts.import.tax_short', 'StNr: ') . (
                      trim((string) ($ir['existing_tax'] ?? '')) !== ''
                          ? (string) $ir['existing_tax']
                          : '—'
                  );
                  $incomingBits[] = UiLocale::text('crm.contacts.import.tax_short', 'StNr: ') . (
                      trim((string) ($ir['incoming_tax'] ?? '')) !== ''
                          ? (string) $ir['incoming_tax']
                          : '—'
                  );
              }
            ?>
            <tr>
              <td><?= $rowNum ?></td>
              <td><?= View::escape((string) ($ir['match_hint'] ?? '')) ?></td>
              <td><?= View::escape(implode(', ', $reasonLabels)) ?></td>
              <td><?= View::escape(implode(' · ', $existingBits)) ?></td>
              <td><?= View::escape(implode(' · ', $incomingBits)) ?></td>
              <td>
                <div class="dg-form-section">
                  <label class="dg-field">
                  <span class="dg-visually-hidden"><?= View::escape(UiLocale::tf('crm.contacts.import.decision_row', ['row' => (string) $rowNum], 'Entscheidung Zeile ' . $rowNum)) ?></span>
                  <select name="identity_row[<?= $rowNum ?>][decision]">
                    <option value=""><?= View::escape(UiLocale::text('crm.contacts.choose', '— bitte wählen —')) ?></option>
                    <option value="accept"><?= View::escape(UiLocale::text('crm.contacts.import.take_file', 'Datei übernehmen')) ?></option>
                    <option value="keep"><?= View::escape(UiLocale::text('crm.contacts.import.keep_existing', 'Bestand behalten')) ?></option>
                    <option value="skip"><?= View::escape(UiLocale::text('crm.contacts.import.skip_row', 'Zeile überspringen')) ?></option>
                  </select>
                </label>
                  <?php
                    $helpFieldPage = 'kontakte';
                    $helpFieldTab = '';
                    $helpFieldName = 'identity_row[][decision]';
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
      <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.import.identity_submit', 'Identität übernehmen')) ?></button>
    </div>
  </form>
</section>
