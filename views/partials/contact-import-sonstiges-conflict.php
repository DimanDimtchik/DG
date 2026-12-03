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
$formId = 'dg-contact-import-sonstiges-conflict';
?>
<section class="dg-panel dg-panel--warning dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title">Nummernkonflikt (<?= count($conflictRows) ?>)</h2>
  <p class="dg-muted">
    Diese Nummern sind bereits vergeben. Unter „Neue Nummer“ steht ein freier Vorschlag aus dem Nummernkreis.
    Oben eine Aktion wählen, unten die betroffenen Zeilen markieren (standardmäßig alle), dann anwenden.
    Nicht markierte Zeilen bleiben in der Liste. „Nicht importieren“ legt die Zeile beiseite (wieder aufnehmbar).
    Kein stilles Überschreiben.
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
  <form method="post" action="/app?page=kontakte" class="dg-form" id="<?= View::escape($formId) ?>">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_conflict_resolve" value="1">
    <div class="dg-btn-row dg-mb-3">
      <label class="dg-field">
        <span class="dg-label">Aktion für markierte Zeilen</span>
        <select name="conflict_bulk_action" required>
          <option value="">— bitte wählen —</option>
          <option value="correct">Korrigieren</option>
          <option value="skip">Nicht importieren</option>
        </select>
      </label>
    </div>
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th>
              <label class="dg-field dg-field--checkbox">
                <input
                  type="checkbox"
                  checked
                  data-conflict-select-all
                  aria-label="Alle Zeilen markieren"
                >
                <span class="dg-visually-hidden">Alle</span>
              </label>
            </th>
            <th>Zeile</th>
            <th>Name</th>
            <th>Art</th>
            <th>Nummer</th>
            <th>Belegt durch</th>
            <th>Neue Nummer</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($conflictRows as $conflict) : ?>
            <?php
              $rowNum = (int) ($conflict['row'] ?? 0);
              $kind = (string) ($conflict['kind'] ?? '');
              $kindLabel = $kind === 'supplier' ? 'Lieferantennummer' : 'Kundennummer';
              $number = (string) ($conflict['number'] ?? '');
              $suggested = trim((string) ($conflict['suggested_number'] ?? ''));
              if ($suggested === '' || $suggested === $number) {
                  $suggested = '';
              }
              $ownerLabel = (string) ($conflict['owner_label'] ?? '');
              $ownerId = (int) ($conflict['owner_id'] ?? 0);
              $ownerImportRow = $conflict['owner_import_row'] ?? null;
            ?>
            <tr>
              <td>
                <label class="dg-field dg-field--checkbox">
                  <input
                    type="checkbox"
                    name="conflict_sel[<?= $rowNum ?>][<?= View::escape($kind) ?>]"
                    value="1"
                    checked
                    data-conflict-row
                  >
                  <span class="dg-visually-hidden">Zeile <?= $rowNum ?> markieren</span>
                </label>
              </td>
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
                    value="<?= View::escape($suggested) ?>"
                    class="dg-input dg-input--mid"
                    autocomplete="off"
                    placeholder="freier Vorschlag"
                  >
                </label>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary">Auf markierte anwenden</button>
    </div>
  </form>
  <script>
    (function () {
      var form = document.getElementById(<?= json_encode($formId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
      if (!form) return;
      var master = form.querySelector('[data-conflict-select-all]');
      var rows = form.querySelectorAll('[data-conflict-row]');
      if (!master || !rows.length) return;
      master.addEventListener('change', function () {
        rows.forEach(function (cb) { cb.checked = master.checked; });
      });
      rows.forEach(function (cb) {
        cb.addEventListener('change', function () {
          var all = true;
          var any = false;
          rows.forEach(function (r) {
            if (r.checked) any = true;
            else all = false;
          });
          master.checked = all;
          master.indeterminate = any && !all;
        });
      });
    })();
  </script>
</section>
