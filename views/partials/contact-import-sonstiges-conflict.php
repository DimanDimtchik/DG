<?php
/**
 * Review-Liste Nummernkonflikt für Kontakt-Import Sonstiges.
 *
 * @var list<array<string, mixed>> $contactImportSonstigesConflicts
 * @var User|null $user
 */
$conflictRows = is_array($contactImportSonstigesConflicts ?? null) ? $contactImportSonstigesConflicts : [];
if ($conflictRows === []) {
    return;
}
if (!isset($user) || !ContactFileImportService::isAllowed($user)) {
    return;
}
?>
<section class="dg-panel dg-panel--warning dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title">Nummernkonflikt (<?= count($conflictRows) ?>)</h2>
  <p class="dg-muted">
    Diese Nummern sind bereits vergeben. Treffer prüfen und korrigieren, neu vergeben oder die Zeile überspringen.
    Kein stilles Überschreiben. Noch nicht gespeichert.
  </p>
  <?php if (count($conflictRows) >= 5) : ?>
    <form method="post" action="/app?page=kontakte" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="contact_import_sonstiges_conflict_reallocate_all" value="1">
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary">Alle <?= count($conflictRows) ?> Konflikte neu vergeben</button>
      </div>
      <p class="dg-field-hint">Vergibt für jede Konfliktzeile eine freie Nummer aus dem Nummernkreis (Datei- und DB-Nummern werden ausgespart).</p>
    </form>
  <?php endif; ?>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_conflict_resolve" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th>Zeile</th>
            <th>Name</th>
            <th>Art</th>
            <th>Nummer</th>
            <th>Belegt durch</th>
            <th>Neue Nummer</th>
            <th>Aktion</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($conflictRows as $conflict) : ?>
            <?php
              $rowNum = (int) ($conflict['row'] ?? 0);
              $kind = (string) ($conflict['kind'] ?? '');
              $kindLabel = $kind === 'supplier' ? 'Lieferantennummer' : 'Kundennummer';
              $number = (string) ($conflict['number'] ?? '');
              $ownerLabel = (string) ($conflict['owner_label'] ?? '');
              $ownerId = (int) ($conflict['owner_id'] ?? 0);
              $ownerImportRow = $conflict['owner_import_row'] ?? null;
            ?>
            <tr>
              <td><?= $rowNum ?></td>
              <td><?= View::escape((string) ($conflict['display_name'] ?? '')) ?></td>
              <td><?= View::escape($kindLabel) ?></td>
              <td><?= View::escape($number) ?></td>
              <td>
                <?= View::escape($ownerLabel) ?>
                <?php if ($ownerId > 0 && $ownerImportRow === null) : ?>
                  <span class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=edit&amp;id=<?= $ownerId ?>">Treffer öffnen</a>
                  </span>
                <?php endif; ?>
              </td>
              <td>
                <label class="dg-field">
                  <span class="dg-visually-hidden">Neue Nummer Zeile <?= $rowNum ?></span>
                  <input
                    type="text"
                    name="conflict[<?= $rowNum ?>][<?= View::escape($kind) ?>][number]"
                    value="<?= View::escape($number) ?>"
                    class="dg-input dg-input--mid"
                    autocomplete="off"
                  >
                </label>
              </td>
              <td>
                <label class="dg-field">
                  <span class="dg-visually-hidden">Aktion Zeile <?= $rowNum ?></span>
                  <select name="conflict[<?= $rowNum ?>][<?= View::escape($kind) ?>][action]">
                    <option value="">— bitte wählen —</option>
                    <option value="correct">Korrigieren</option>
                    <option value="reallocate">Neu vergeben</option>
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
      <button type="submit" class="dg-button dg-button--primary">Konflikte anwenden</button>
    </div>
  </form>
</section>
