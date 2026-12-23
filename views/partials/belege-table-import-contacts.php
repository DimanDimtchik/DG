<?php
/**
 * Prüfliste Kontakt (kein Treffer / mehrdeutig / nur Name) — Tabellenimport.
 *
 * @var list<array{
 *   line: int,
 *   reason: 'none'|'ambiguous'|'name',
 *   contact_name: string|null,
 *   invoice_number: string|null,
 *   voucher_type: string|null,
 *   voucher_date: string|null,
 *   gross_amount: float|null,
 *   contact_match_hint: string|null,
 *   suggested_contact_id: int|null,
 *   candidates: list<array{id:int,label:string,match_key:string,match_value_preview:string,meta:string}>
 * }> $voucherTableImportContacts
 * @var bool $canEdit
 */
$contactRows = is_array($voucherTableImportContacts ?? null) ? $voucherTableImportContacts : [];
$canEdit = (bool) ($canEdit ?? false);
if ($contactRows === [] || !$canEdit) {
    return;
}

$reasonLabels = [
    'none' => 'Kein Treffer',
    'ambiguous' => 'Mehrere Treffer',
    'name' => 'Nur Name',
];
?>
<section class="dg-panel dg-panel--warning dg-mb-4 dg-stack" id="dg-belege-table-import-contacts">
  <h2 class="dg-subsection-title"><?= AccountingUiText::e('Kontakt prüfen') ?></h2>
  <p class="dg-muted">
    Für diese Zeilen fehlt ein eindeutiger Kontakt oder es gibt nur einen Namensvorschlag.
    Kontakt zuordnen, später ohne Kontakt fortfahren oder Zeile überspringen — kein stilles Anlegen.
  </p>
  <form class="dg-form" method="post" action="/app?page=buchhaltung-belege">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="crm_voucher_table_import_contacts" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th><?= AccountingUiText::e('Zeile') ?></th>
            <th><?= AccountingUiText::e('Grund') ?></th>
            <th><?= AccountingUiText::e('Beleg') ?></th>
            <th><?= AccountingUiText::e('Name in Datei') ?></th>
            <th><?= AccountingUiText::e('Vorschlag / Kontakt-Nr.') ?>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'contact_row[][match_contact_id]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'contact_row[][contact_id]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </th>
            <th><?= AccountingUiText::e('Aktion') ?>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'contact_row[][action]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($contactRows as $cr) : ?>
            <?php
              $line = (int) ($cr['line'] ?? 0);
              $reason = (string) ($cr['reason'] ?? 'none');
              $reasonLabel = $reasonLabels[$reason] ?? 'Kontakt prüfen';
              $invoice = trim((string) ($cr['invoice_number'] ?? ''));
              $typeVal = (string) ($cr['voucher_type'] ?? '');
              $typeLabel = $typeVal === 'income'
                  ? 'AR'
                  : ($typeVal === 'expense' ? 'ER' : '—');
              $belegLabel = $invoice !== '' ? ($typeLabel . ' ' . $invoice) : $typeLabel;
              $nameInFile = trim((string) ($cr['contact_name'] ?? ''));
              $hint = trim((string) ($cr['contact_match_hint'] ?? ''));
              $candidates = is_array($cr['candidates'] ?? null) ? $cr['candidates'] : [];
              $suggestedId = (int) ($cr['suggested_contact_id'] ?? 0);
            ?>
            <tr>
              <td><?= $line ?></td>
              <td><?= View::escape($reasonLabel) ?></td>
              <td><?= View::escape($belegLabel) ?></td>
              <td>
                <?= View::escape($nameInFile !== '' ? $nameInFile : '—') ?>
                <?php if ($hint !== '') : ?>
                  <div class="dg-muted"><?= View::escape($hint) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($candidates !== []) : ?>
                  <label class="dg-field">
                    <span class="dg-visually-hidden">Vorschlag Zeile <?= $line ?></span>
                    <select name="contact_row[<?= $line ?>][match_contact_id]" class="dg-input dg-input--mid">
                      <option value=""><?= AccountingUiText::e('— Vorschlag wählen —') ?></option>
                      <?php foreach ($candidates as $cand) : ?>
                        <?php
                          $cid = (int) ($cand['id'] ?? 0);
                          if ($cid < 1) {
                              continue;
                          }
                          $clabel = trim((string) ($cand['label'] ?? ('Kontakt #' . $cid)));
                          $meta = trim((string) ($cand['meta'] ?? ''));
                          $optLabel = $clabel . ($meta !== '' ? ' · ' . $meta : '') . ' (#' . $cid . ')';
                        ?>
                        <option value="<?= $cid ?>"<?= $suggestedId === $cid ? ' selected' : '' ?>>
                          <?= View::escape($optLabel) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                <?php endif; ?>
                <label class="dg-field">
                  <span class="dg-visually-hidden">Kontakt-Nummer Zeile <?= $line ?></span>
                  <input
                    type="number"
                    name="contact_row[<?= $line ?>][contact_id]"
                    value=""
                    min="1"
                    step="1"
                    class="dg-input dg-input--sm"
                    placeholder="<?= AccountingUiText::e('Kontakt-Nr.') ?>"
                    autocomplete="off"
                  >
                </label>
              </td>
              <td>
                <label class="dg-field">
                  <span class="dg-visually-hidden">Aktion Zeile <?= $line ?></span>
                  <select name="contact_row[<?= $line ?>][action]">
                    <option value=""><?= AccountingUiText::e('— bitte wählen —') ?></option>
                    <option value="assign"><?= AccountingUiText::e('Kontakt zuordnen') ?></option>
                    <option value="later"><?= AccountingUiText::e('Später (ohne Kontakt)') ?></option>
                    <option value="skip"><?= AccountingUiText::e('Zeile überspringen') ?></option>
                  </select>
                </label>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Kontaktentscheidungen übernehmen') ?></button>
    </div>
  </form>
</section>
