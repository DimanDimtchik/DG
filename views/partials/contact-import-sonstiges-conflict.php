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
  <h2 class="dg-subsection-title"><?= View::escape(UiLocale::tf('crm.contacts.import.conflict_title', ['count' => (string) count($conflictRows)], 'Nummernkonflikt (' . count($conflictRows) . ')')) ?></h2>
  <p class="dg-muted">
    <?= View::escape(UiLocale::text('crm.contacts.import.conflict_lead', 'Diese Nummern sind bereits vergeben. Unter „Neue Nummer“ steht ein freier Vorschlag aus dem Nummernkreis. Oben eine Aktion wählen, unten die betroffenen Zeilen markieren (standardmäßig alle), dann anwenden. Nicht markierte Zeilen bleiben in der Liste. „Nicht importieren“ legt die Zeile beiseite (wieder aufnehmbar). Kein stilles Überschreiben.')) ?>
  </p>
  <?php if (count($conflictRows) >= 5) : ?>
    <form method="post" action="/app?page=kontakte" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="contact_import_sonstiges_conflict_reallocate_all" value="1">
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::tf('crm.contacts.import.conflict_reallocate', ['count' => (string) count($conflictRows)], 'Alle ' . count($conflictRows) . ' Konflikte neu vergeben')) ?></button>
      </div>
      <p class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.import.conflict_reallocate_hint', 'Vergibt für jede Konfliktzeile eine freie Nummer aus dem Nummernkreis (Datei- und DB-Nummern werden ausgespart).')) ?></p>
    </form>
  <?php endif; ?>
  <form method="post" action="/app?page=kontakte" class="dg-form" id="<?= View::escape($formId) ?>">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_conflict_resolve" value="1">
    <div class="dg-btn-row dg-mb-3">
      <div class="dg-form-section">
        <label class="dg-field">
        <span class="dg-label"><?= View::escape(UiLocale::text('crm.contacts.import.conflict_action', 'Aktion für markierte Zeilen')) ?></span>
        <select name="conflict_bulk_action" required>
          <option value=""><?= View::escape(UiLocale::text('crm.contacts.choose', '— bitte wählen —')) ?></option>
          <option value="correct"><?= View::escape(UiLocale::text('crm.contacts.import.conflict_correct', 'Korrigieren')) ?></option>
          <option value="skip"><?= View::escape(UiLocale::text('crm.contacts.import.conflict_skip', 'Nicht importieren')) ?></option>
        </select>
      </label>
        <?php
          $helpFieldPage = 'kontakte';
          $helpFieldTab = '';
          $helpFieldName = 'conflict_bulk_action';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th>
              <div class="dg-form-section">
                <label class="dg-field dg-field--checkbox">
                <input
                  type="checkbox"
                  checked
                  data-conflict-select-all
                  aria-label="<?= View::escape(UiLocale::text('crm.contacts.import.select_all_rows', 'Alle Zeilen markieren')) ?>"
                >
                <span class="dg-visually-hidden"><?= View::escape(UiLocale::text('crm.contacts.filter_all', 'Alle')) ?></span>
              </label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'Alle Zeilen markieren';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
            </th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.row', 'Zeile')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.name', 'Name')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.kind', 'Art')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.number', 'Nummer')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.owned_by', 'Belegt durch')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.new_number', 'Neue Nummer')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($conflictRows as $conflict) : ?>
            <?php
              $rowNum = (int) ($conflict['row'] ?? 0);
              $kind = (string) ($conflict['kind'] ?? '');
              $kindLabel = $kind === 'supplier' ? UiLocale::text('crm.contacts.import.supplier_number', 'Lieferantennummer') : UiLocale::text('crm.contacts.col_customer_no', 'Kundennummer');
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
                <div class="dg-form-section">
                  <label class="dg-field dg-field--checkbox">
                  <input
                    type="checkbox"
                    name="conflict_sel[<?= $rowNum ?>][<?= View::escape($kind) ?>]"
                    value="1"
                    checked
                    data-conflict-row
                  >
                  <span class="dg-visually-hidden"><?= View::escape(UiLocale::tf('crm.contacts.import.mark_row', ['row' => (string) $rowNum], 'Zeile ' . $rowNum . ' markieren')) ?></span>
                </label>
                  <?php
                    $helpFieldPage = 'kontakte';
                    $helpFieldTab = '';
                    $helpFieldName = 'conflict_sel[][]';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </div>
              </td>
              <td><?= $rowNum ?></td>
              <td><?= View::escape((string) ($conflict['display_name'] ?? '')) ?></td>
              <td><?= View::escape($kindLabel) ?></td>
              <td><?= View::escape($number) ?></td>
              <td>
                <?= View::escape($ownerLabel) ?>
                <?php if ($ownerId > 0 && $ownerImportRow === null) : ?>
                  <span class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=edit&amp;id=<?= $ownerId ?>"><?= View::escape(UiLocale::text('crm.contacts.import.open_match', 'Treffer öffnen')) ?></a>
                  </span>
                <?php endif; ?>
              </td>
              <td>
                <div class="dg-form-section">
                  <label class="dg-field">
                  <span class="dg-visually-hidden"><?= View::escape(UiLocale::tf('crm.contacts.import.new_number_row', ['row' => (string) $rowNum], 'Neue Nummer Zeile ' . $rowNum)) ?></span>
                  <input
                    type="text"
                    name="conflict[<?= $rowNum ?>][<?= View::escape($kind) ?>][number]"
                    value="<?= View::escape($suggested) ?>"
                    class="dg-input dg-input--mid"
                    autocomplete="off"
                    placeholder="<?= View::escape(UiLocale::text('crm.contacts.import.free_suggestion', 'freier Vorschlag')) ?>"
                  >
                </label>
                  <?php
                    $helpFieldPage = 'kontakte';
                    $helpFieldTab = '';
                    $helpFieldName = 'conflict[][][number]';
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
      <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.import.apply_marked', 'Auf markierte anwenden')) ?></button>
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
