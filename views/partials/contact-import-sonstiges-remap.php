<?php
/**
 * Review-Liste Format/Remap (Alt → Neu) für Kontakt-Dateiimport (alle Modi).
 *
 * @var list<array{
 *   row: int,
 *   display_name: string,
 *   customer: array{alt: string, neu: string}|null,
 *   supplier: array{alt: string, neu: string}|null
 * }> $contactImportSonstigesRemaps
 * @var User|null $user
 */
$remapRows = is_array($contactImportSonstigesRemaps ?? null) ? $contactImportSonstigesRemaps : [];
if ($remapRows === []) {
    return;
}
if (!isset($user) || !ContactFileImportService::isAllowed($user)) {
    return;
}
?>
<section class="dg-panel dg-panel--notice dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title">Nummern anpassen</h2>
  <p class="dg-muted">
    Diese Import-Nummern passen nicht zum Nummernkreis dieser Instanz.
    Vorschlag prüfen, ggf. ändern und übernehmen. Alt-Werte bleiben in der Kontaktnotiz vermerkt.
    Noch nicht gespeichert — weitere Prüflisten können folgen.
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_remap_accept" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th>Zeile</th>
            <th>Name</th>
            <th>Alt-KdNr</th>
            <th>Neu-KdNr</th>
            <th>Alt-LiefNr</th>
            <th>Neu-LiefNr</th>
            <th>Übernehmen</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($remapRows as $rr) : ?>
            <?php
              $rowNum = (int) ($rr['row'] ?? 0);
              $cust = is_array($rr['customer'] ?? null) ? $rr['customer'] : null;
              $supp = is_array($rr['supplier'] ?? null) ? $rr['supplier'] : null;
            ?>
            <tr>
              <td><?= $rowNum ?></td>
              <td><?= View::escape((string) ($rr['display_name'] ?? '')) ?></td>
              <td><?= $cust !== null ? View::escape((string) ($cust['alt'] ?? '')) : '—' ?></td>
              <td>
                <?php if ($cust !== null) : ?>
                  <label class="dg-field">
                    <span class="dg-visually-hidden">Neue Kundennummer Zeile <?= $rowNum ?></span>
                    <input
                      type="text"
                      name="remap_row[<?= $rowNum ?>][customer_neu]"
                      value="<?= View::escape((string) ($cust['neu'] ?? '')) ?>"
                      class="dg-input dg-input--mid"
                      autocomplete="off"
                    >
                  </label>
                <?php else : ?>
                  —
                <?php endif; ?>
              </td>
              <td><?= $supp !== null ? View::escape((string) ($supp['alt'] ?? '')) : '—' ?></td>
              <td>
                <?php if ($supp !== null) : ?>
                  <label class="dg-field">
                    <span class="dg-visually-hidden">Neue Lieferantennummer Zeile <?= $rowNum ?></span>
                    <input
                      type="text"
                      name="remap_row[<?= $rowNum ?>][supplier_neu]"
                      value="<?= View::escape((string) ($supp['neu'] ?? '')) ?>"
                      class="dg-input dg-input--mid"
                      autocomplete="off"
                    >
                  </label>
                <?php else : ?>
                  —
                <?php endif; ?>
              </td>
              <td class="dg-table__actions">
                <div class="dg-table__actions-group">
                  <label class="dg-field dg-field--checkbox">
                    <input type="checkbox" name="remap_row[<?= $rowNum ?>][accept]" value="1" checked>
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
      <button type="submit" class="dg-button dg-button--primary">Markierte Nummern übernehmen</button>
    </div>
  </form>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_discard" value="1">
    <div class="dg-form-actions">
      <button type="submit" class="dg-button">Import-Vorschläge verwerfen</button>
    </div>
  </form>
</section>
