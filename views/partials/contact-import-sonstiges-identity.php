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
  <h2 class="dg-subsection-title">Name / Steuernummer prüfen</h2>
  <p class="dg-muted">
    Beim Aktualisieren weichen Name oder Steuernummer vom bestehenden Kontakt ab.
    Bitte bestätigen: Dateiwerte übernehmen, Bestand behalten oder Zeile überspringen. Noch nicht gespeichert.
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_identity_resolve" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th>Zeile</th>
            <th>Treffer</th>
            <th>Abweichung</th>
            <th>Bestand</th>
            <th>Datei</th>
            <th>Entscheidung</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($identityRows as $ir) : ?>
            <?php
              $rowNum = (int) ($ir['row'] ?? 0);
              $reasons = is_array($ir['reasons'] ?? null) ? $ir['reasons'] : [];
              $reasonLabels = [];
              if (in_array('name', $reasons, true)) {
                  $reasonLabels[] = 'Name';
              }
              if (in_array('tax_number', $reasons, true)) {
                  $reasonLabels[] = 'Steuernummer';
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
                  $existingBits[] = 'StNr: ' . (
                      trim((string) ($ir['existing_tax'] ?? '')) !== ''
                          ? (string) $ir['existing_tax']
                          : '—'
                  );
                  $incomingBits[] = 'StNr: ' . (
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
                <label class="dg-field">
                  <span class="dg-visually-hidden">Entscheidung Zeile <?= $rowNum ?></span>
                  <select name="identity_row[<?= $rowNum ?>][decision]">
                    <option value="">— bitte wählen —</option>
                    <option value="accept">Datei übernehmen</option>
                    <option value="keep">Bestand behalten</option>
                    <option value="skip">Zeile überspringen</option>
                  </select>
                </label>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary">Identität übernehmen</button>
    </div>
  </form>
</section>
