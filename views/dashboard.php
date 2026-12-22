<?php
/** @var User $user */
/** @var string|null $navMode */
/** @var list<array{id: string, name: string, member_role: string}> $departments */

$dashboardTiles = MenuRegistry::dashboardTiles($user);
$importFreigabeItems = [];
if (class_exists('ImportFreigabeHub') && ImportFreigabeHub::canAccess($user)) {
    $importFreigabeItems = ImportFreigabeHub::items();
}
?>
<div class="dg-wrap">
  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= View::escape(UiLocale::tf('crm.dashboard.welcome', ['name' => $user->displayName], 'Willkommen, ' . $user->displayName)) ?></h1>
    <p class="dg-lead"><?= View::escape(UiLocale::text('crm.dashboard.lead', 'Wählen Sie im Menü links ein Modul oder starten Sie direkt über eine Kachel.')) ?></p>
  </header>

  <?php if ($importFreigabeItems !== []) : ?>
    <section class="dg-panel dg-panel--notice dg-mb-5">
      <h2 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.dashboard.import_title', 'Import noch freigeben')) ?></h2>
      <p>
        <?= View::escape(UiLocale::text('crm.dashboard.import_text', 'Es liegen noch Vorschläge aus Installation oder Massenimport bereit. Gespeichert oder übernommen wird erst nach Ihrer Prüfung.')) ?>
      </p>
      <ul class="dg-list dg-mt-3">
        <?php foreach ($importFreigabeItems as $hubItem) : ?>
          <li>
            <?= View::escape(KdvUiText::shown((string) ($hubItem['title'] ?? ''))) ?>
            — <?= View::escape(KdvUiText::message((string) ($hubItem['detail'] ?? ''))) ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <div class="dg-btn-row dg-mt-4">
        <a class="dg-button dg-button--primary" href="<?= View::escape(ImportFreigabeHub::pageHref()) ?>">
          <?= View::escape(UiLocale::text('crm.dashboard.import_go', 'Zur Import-Freigabe')) ?>
        </a>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($dashboardTiles !== []) : ?>
    <div class="dg-grid">
      <?php foreach ($dashboardTiles as $tile) : ?>
        <a class="dg-card" href="<?= View::escape($tile['href']) ?>">
          <span class="dg-card__icon" aria-hidden="true">
            <?php View::render('partials/icon', ['name' => $tile['icon']]); ?>
          </span>
          <h2><?= View::escape(UiLocale::menuLabel((string) $tile['slug'], (string) $tile['label'])) ?></h2>
          <p class="dg-card__desc"><?= View::escape(UiLocale::text('crm.tile.' . (string) $tile['slug'], (string) ($tile['description'] ?? ''))) ?></p>
        </a>
      <?php endforeach; ?>
    </div>
  <?php else : ?>
    <div class="dg-panel">
      <p class="dg-lead"><?= View::escape(UiLocale::text('crm.dashboard.no_modules', 'Für Ihr Konto sind derzeit keine Module freigeschaltet.')) ?></p>
    </div>
  <?php endif; ?>

  <?php if ($navMode === null && RoleResolver::isActiveEmployee($user)) : ?>
    <div class="dg-panel dg-panel--notice dg-mt-5">
      <h2><?= View::escape(UiLocale::text('crm.dashboard.no_department_title', 'Keine Abteilungszuordnung')) ?></h2>
      <p><?= View::escape(UiLocale::text('crm.dashboard.no_department_text', 'Sie sind als Mitarbeiter registriert, aber noch keiner Abteilung zugeordnet. Bitte wenden Sie sich an die Verwaltung.')) ?></p>
    </div>
  <?php endif; ?>
</div>
