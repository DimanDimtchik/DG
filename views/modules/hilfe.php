<?php
/** @var string $hilfeSearch */
/** @var list<array<string, mixed>> $hilfeEntries */
/** @var bool $hilfeCatalogEmpty */

$hilfeSearch = trim((string) ($hilfeSearch ?? ''));
$hilfeEntries = is_array($hilfeEntries ?? null) ? $hilfeEntries : [];
$hilfeCatalogEmpty = (bool) ($hilfeCatalogEmpty ?? ($hilfeEntries === [] && $hilfeSearch === ''));
?>
<div class="dg-wrap">
  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= View::escape(UiLocale::text('crm.help.title', 'Hilfe')) ?></h1>
  </header>

  <form class="dg-form dg-mb-4" method="get" action="/app">
    <input type="hidden" name="page" value="hilfe">
    <label class="dg-field">
      <span><?= View::escape(UiLocale::text('crm.help.search', 'Suche')) ?></span>
      <input type="search" name="q" value="<?= View::escape($hilfeSearch) ?>" placeholder="<?= View::escape(UiLocale::text('crm.help.search_placeholder', 'Label, Zweck oder Bereich')) ?>">
    </label>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.action.search', 'Suchen')) ?></button>
      <?php if ($hilfeSearch !== '') : ?>
        <a class="dg-button" href="/app?page=hilfe"><?= View::escape(UiLocale::text('crm.help.search_reset', 'Zurücksetzen')) ?></a>
      <?php endif; ?>
    </div>
  </form>

  <div class="dg-table-wrap">
    <table class="dg-table">
      <thead>
        <tr>
          <th><?= View::escape(UiLocale::text('crm.help.col_label', 'Label')) ?></th>
          <th><?= View::escape(UiLocale::text('crm.help.col_area', 'Bereich')) ?></th>
          <th><?= View::escape(UiLocale::text('crm.help.col_purpose', 'Zweck')) ?></th>
          <th><?= View::escape(UiLocale::text('crm.help.col_action', 'Aktion')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($hilfeCatalogEmpty) : ?>
          <tr>
            <td class="dg-table__empty" colspan="4"><?= View::escape(UiLocale::text('crm.help.empty', 'Noch keine Einträge da.')) ?></td>
          </tr>
        <?php elseif ($hilfeEntries === []) : ?>
          <tr>
            <td class="dg-table__empty" colspan="4"><?= View::escape(UiLocale::text('crm.help.no_hits', 'Keine Einträge zu dieser Suche.')) ?></td>
          </tr>
        <?php else : ?>
          <?php foreach ($hilfeEntries as $hilfeEntry) : ?>
            <?php
              $hilfeRowId = trim((string) ($hilfeEntry['id'] ?? ''));
              $hilfeDetailHref = '/app?page=hilfe&eintrag=' . rawurlencode($hilfeRowId);
              if ($hilfeSearch !== '') {
                  $hilfeDetailHref .= '&q=' . rawurlencode($hilfeSearch);
              }
            ?>
            <tr>
              <td><?= View::escape((string) ($hilfeEntry['label'] ?? '')) ?></td>
              <td><?= View::escape((string) ($hilfeEntry['bereich'] ?? '')) ?></td>
              <td><?= View::escape((string) ($hilfeEntry['zweck'] ?? '')) ?></td>
              <td class="dg-table__actions">
                <div class="dg-table__actions-group">
                  <a class="dg-button dg-button--small" href="<?= View::escape($hilfeDetailHref) ?>"><?= View::escape(UiLocale::text('crm.action.view', 'Anzeigen')) ?></a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
