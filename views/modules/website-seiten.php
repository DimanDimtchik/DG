<?php
/** @var list<array<string, mixed>> $websitePageList */
/** @var array<string, mixed>|null $websitePagePaged */
/** @var array<string, mixed> $websiteMaintenance */
/** @var bool $canEdit */
/** @var bool $dbConnected */
/** @var array{type: string, message: string}|null $flash */
$websitePagePaged = is_array($websitePagePaged ?? null) ? $websitePagePaged : null;
if ($websitePagePaged !== null && isset($websitePagePaged['items'])) {
    $pages = $websitePagePaged['items'];
    $websitePagesTotal = (int) ($websitePagePaged['total'] ?? count($pages));
    $websitePagesPageNum = (int) ($websitePagePaged['page'] ?? 1);
    $websitePagesTotalPages = (int) ($websitePagePaged['total_pages'] ?? 1);
    $websitePagesPerPageKey = (string) ($websitePagePaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $pages = $websitePageList ?? [];
    $websitePagesTotal = count($pages);
    $websitePagesPageNum = 1;
    $websitePagesTotalPages = 1;
    $websitePagesPerPageKey = ListPagination::DEFAULT;
}
$legalSlugs = ['impressum', 'datenschutz', 'agb', 'widerruf'];
$legalLabels = [
    'impressum' => 'Impressum',
    'datenschutz' => 'Datenschutzerklärung',
    'agb' => 'Allgemeine Geschäftsbedingungen',
    'widerruf' => 'Widerrufsbelehrung',
];
$legalBySlug = [];
foreach ($pages as $pageRow) {
    $slug = (string) ($pageRow['slug'] ?? '');
    if (in_array($slug, $legalSlugs, true)) {
        $legalBySlug[$slug] = $pageRow;
    }
}
$otherPages = array_values(array_filter(
    $pages,
    static fn(array $pageRow): bool => !in_array((string) ($pageRow['slug'] ?? ''), $legalSlugs, true)
));
$maintenance = $websiteMaintenance ?? WebsiteMaintenanceSettings::config();
$statusLabels = WebsitePageRepository::statusOptions();
$readOnly = !($canEdit ?? false);
$maintEnabled = !empty($maintenance['enabled']);
$previewImage = (string) ($maintenance['image_url'] ?? WebsiteMaintenanceSettings::DEFAULT_IMAGE);
if ($previewImage === '') {
    $previewImage = WebsiteMaintenanceSettings::DEFAULT_IMAGE;
}
$websiteSort = TableSort::normalizeColumn($websiteSort ?? '', ['title', 'slug', 'status']);
$websiteSortDir = TableSort::normalizeDir($websiteSortDir ?? 'asc');
$websiteTableSort = new TableSort(
    ['title', 'slug', 'status'],
    '/app?page=website-seiten',
    $websiteSort,
    $websiteSortDir,
    array_filter([
        'per_page' => $websitePagesPerPageKey !== ListPagination::DEFAULT ? $websitePagesPerPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$websiteExtraQuery = $websiteTableSort->queryParams();
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= WebsiteUiText::e('Seiten') ?></h1>
      <p class="dg-lead"><?= View::escape(WebsiteUiText::message('Öffentliche Website-Seiten — ' . $websitePagesTotal . ' Einträge')) ?></p>
    </div>
    <div class="dg-toolbar">
      <?php if ($canEdit && $dbConnected) : ?>
        <a class="dg-button dg-button--primary" href="/app?page=website-seite-form&amp;action=new"><?= WebsiteUiText::e('Neue Seite') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= WebsiteUiText::e('Datenbank nicht verbunden. Seiten können erst nach Konfiguration unter') ?><a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= WebsiteUiText::e('Einstellungen → Datenbank') ?></a><?= WebsiteUiText::e('angelegt werden.') ?></div>
  <?php endif; ?>

  <section class="dg-panel" aria-labelledby="wb-heading">
    <h2 id="wb-heading" class="dg-website-maintenance__title"><?= WebsiteUiText::e('Pflichtseiten & Startseite') ?></h2>
    <p class="dg-lead dg-website-maintenance__lead"><?= WebsiteUiText::e('Legt Impressum, Datenschutz, AGB, eine branchenspezifische Startseite, die Online-Terminbuchung (Terminkalender), Kontaktformular mit Datenschutz-Hinweis und das Navigationsmenü an. Nutzt Ihre Firmendaten aus den Einstellungen.') ?></p>
    <?php if ($canEdit && $dbConnected) : ?>
      <form class="dg-form" method="post" action="/app?page=website-seiten" onsubmit="return confirm(<?= json_encode(WebsiteUiText::shown('Pflichtseiten jetzt anlegen oder aktualisieren?'), JSON_UNESCAPED_UNICODE) ?>);">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="website_bootstrap_defaults" value="1">
        <label class="dg-field dg-field--checkbox">
          <span><input type="checkbox" name="bootstrap_overwrite" value="1"><?= WebsiteUiText::e('Bestehende Seiten überschreiben (Startseite, Kontakt, Rechtstexte)') ?></span>
        </label>
        <?php
        $helpFieldPage = 'website-seiten';
        $helpFieldTab = '';
        $helpFieldName = 'bootstrap_overwrite';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <p class="dg-muted"><?= WebsiteUiText::e('Wartungsmodus steuern Sie unten im Abschnitt „Wartungsmodus“ — nicht hier beim Anlegen der Pflichtseiten.') ?></p>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= WebsiteUiText::e('Pflichtseiten jetzt anlegen') ?></button>
        </div>
        <p class="dg-muted"><?= WebsiteUiText::e('Alternativ per SSH:') ?><code><?= WebsiteUiText::e('php bin/seed-website-defaults.php --overwrite') ?></code></p>
      </form>
    <?php endif; ?>
  </section>

  <section class="dg-panel" aria-labelledby="legal-pages-heading">
    <h2 id="legal-pages-heading" class="dg-website-maintenance__title"><?= WebsiteUiText::e('Pflichtseiten') ?></h2>
    <p class="dg-lead dg-website-maintenance__lead"><?= WebsiteUiText::e('Impressum, Datenschutz, AGB und Widerrufsbelehrung — fehlende Seiten können Sie direkt anlegen.') ?></p>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <th><?= WebsiteUiText::e('Titel') ?></th>
            <th><?= WebsiteUiText::e('URL') ?></th>
            <th><?= WebsiteUiText::e('Status') ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($legalSlugs as $legalSlug) : ?>
            <?php if (isset($legalBySlug[$legalSlug])) : ?>
              <?php
                $legalPage = $legalBySlug[$legalSlug];
                $legalStatus = (string) ($legalPage['status'] ?? 'draft');
                $legalPreviewHref = '/vorschau/' . rawurlencode($legalSlug);
              ?>
              <tr>
                <td><strong><?php
                  $legalTitle = trim((string) ($legalPage['title'] ?? ''));
                  echo $legalTitle !== ''
                    ? View::escape($legalTitle)
                    : WebsiteUiText::e((string) ($legalLabels[$legalSlug] ?? $legalSlug));
                ?></strong></td>
                <td class="dg-muted">/<?= View::escape($legalSlug) ?></td>
                <td>
                  <span class="dg-badge <?= $legalStatus === 'published' ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
                    <?= WebsiteUiText::e((string) ($statusLabels[$legalStatus] ?? $legalStatus)) ?>
                  </span>
                </td>
                <td class="dg-table__actions">
                  <div class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="<?= View::escape($legalPreviewHref) ?>" target="_blank" rel="noopener"><?= WebsiteUiText::e('Vorschau') ?></a>
                    <a class="dg-button dg-button--small" href="/app?page=website-seite-form&amp;action=edit&amp;id=<?= (int) ($legalPage['id'] ?? 0) ?>">
                      <?= $canEdit ? WebsiteUiText::e('Bearbeiten') : WebsiteUiText::e('Anzeigen') ?>
                    </a>
                  </div>
                </td>
              </tr>
            <?php else : ?>
              <tr>
                <td><strong><?= WebsiteUiText::e((string) ($legalLabels[$legalSlug] ?? $legalSlug)) ?></strong></td>
                <td class="dg-muted">/<?= View::escape($legalSlug) ?></td>
                <td><span class="dg-badge dg-badge--pending"><?= WebsiteUiText::e('Noch nicht angelegt') ?></span></td>
                <td class="dg-table__actions">
                  <?php if ($canEdit && $dbConnected) : ?>
                    <div class="dg-table__actions-group">
                      <a class="dg-button dg-button--small" href="/app?page=website-seiten&amp;legal_ensure=<?= View::escape($legalSlug) ?>"><?= WebsiteUiText::e('Anlegen') ?></a>
                    </div>
                  <?php else : ?>
                    <span class="dg-muted">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="dg-panel dg-website-maintenance" aria-labelledby="wm-heading">
    <div class="dg-website-maintenance__head">
      <div>
        <h2 id="wm-heading" class="dg-website-maintenance__title"><?= WebsiteUiText::e('Wartungsmodus') ?></h2>
        <p class="dg-lead dg-website-maintenance__lead"><?= WebsiteUiText::e('Wenn aktiv, sehen Besucher statt der Website eine Aufbau-Seite. Vorschau und CRM bleiben für Sie erreichbar.') ?></p>
      </div>
      <?php if ($maintEnabled) : ?>
        <span class="dg-badge dg-badge--pending"><?= WebsiteUiText::e('Aktiv') ?></span>
      <?php else : ?>
        <span class="dg-badge dg-badge--muted"><?= WebsiteUiText::e('Aus') ?></span>
      <?php endif; ?>
    </div>

    <form class="dg-form" method="post" action="/app?page=website-seiten" enctype="multipart/form-data">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="website_maintenance_save" value="1">

      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="enabled" value="1"<?= $maintEnabled ? ' checked' : '' ?><?= $readOnly ? ' disabled' : '' ?>><?= WebsiteUiText::e('Wartungsmodus einschalten (öffentliche Website)') ?></span>
      </label>
      <?php
      $helpFieldPage = 'website-seiten';
      $helpFieldTab = '';
      $helpFieldName = 'enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>

      <div class="dg-form-grid">
        <label class="dg-field dg-field--wide">
          <span><?= WebsiteUiText::e('Überschrift') ?></span>
          <input name="headline" value="<?= View::escape((string) ($maintenance['headline'] ?? '')) ?>"
                 maxlength="160"<?= $readOnly ? ' readonly' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'website-seiten';
        $helpFieldTab = '';
        $helpFieldName = 'headline';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--wide">
          <span><?= WebsiteUiText::e('Text') ?></span>
          <textarea name="message" rows="3" maxlength="500"<?= $readOnly ? ' readonly' : '' ?>><?= View::escape((string) ($maintenance['message'] ?? '')) ?></textarea>
        </label>
        <?php
        $helpFieldPage = 'website-seiten';
        $helpFieldTab = '';
        $helpFieldName = 'message';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= WebsiteUiText::e('E-Mail für Fragen') ?></span>
          <input type="email" name="email" value="<?= View::escape((string) ($maintenance['email'] ?? '')) ?>"
                 placeholder="<?= WebsiteUiText::e('info@ihre-domain.de') ?>"<?= $readOnly ? ' readonly' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'website-seiten';
        $helpFieldTab = '';
        $helpFieldName = 'email';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= WebsiteUiText::e('Hintergrundbild') ?></span>
          <?php if (!$readOnly) : ?>
            <input type="file" name="maintenance_image" accept="image/*,.svg">
            <small class="dg-field-hint"><?= WebsiteUiText::e('Leer lassen = aktuelles Bild behalten. Standard: Aufbau-Grafik.') ?></small>
          <?php else : ?>
            <small class="dg-field-hint"><?= WebsiteUiText::e('Nur Ansicht') ?></small>
          <?php endif; ?>
        </label>
        <?php
        $helpFieldPage = 'website-seiten';
        $helpFieldTab = '';
        $helpFieldName = 'maintenance_image';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>

      <div class="dg-website-maintenance__preview">
        <div class="dg-website-maintenance__preview-img" style="background-image:url('<?= View::escape(Asset::url($previewImage)) ?>')"></div>
        <p class="dg-muted"><?= WebsiteUiText::e('Vorschau des Hintergrunds') ?></p>
      </div>

      <?php if (!$readOnly) : ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= WebsiteUiText::e('Wartungsmodus speichern') ?></button>
          <button type="submit" name="reset_image" value="1" class="dg-button"<?= !$dbConnected ? ' disabled' : '' ?>><?= WebsiteUiText::e('Standardbild wiederherstellen') ?></button>
          <?php if ($maintEnabled) : ?>
            <a class="dg-button" href="/" target="_blank" rel="noopener"><?= WebsiteUiText::e('Öffentliche Ansicht prüfen') ?></a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </form>
  </section>

  <?php
    View::partial('partials/list-per-page', [
        'total' => $websitePagesTotal,
        'perPageKey' => $websitePagesPerPageKey,
        'listPage' => 'website-seiten',
        'extraQuery' => $websiteExtraQuery,
    ]);
  ?>
  <div class="dg-table-wrap">
    <table class="dg-table">
      <thead>
        <tr>
          <?php foreach (['title' => 'Titel', 'slug' => 'URL', 'status' => 'Status'] as $wk => $wl) :
              $aria = $websiteTableSort->ariaSort($wk);
          ?>
          <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
            <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
               href="<?= View::escape($websiteTableSort->columnUrl($wk, ['paged' => null])) ?>"
               title="<?= WebsiteUiText::e('Sortierung umschalten') ?>"><?= WebsiteUiText::e((string) $wl) ?></a>
          </th>
          <?php endforeach; ?>
          <th><?= WebsiteUiText::e('Geändert') ?></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($otherPages === []) : ?>
          <tr>
            <td colspan="5" class="dg-table__empty"><?= WebsiteUiText::e('Noch keine weiteren Seiten. Legen Sie die Startseite an und gestalten Sie sie im Editor.') ?></td>
          </tr>
        <?php else : ?>
          <?php foreach ($otherPages as $pageRow) : ?>
            <?php
              $status = (string) ($pageRow['status'] ?? 'draft');
              $updated = (string) ($pageRow['updated_at'] ?? '');
              $updatedLabel = View::formatDateTimeLabel($updated);
            ?>
            <tr>
              <td><strong><?= View::escape((string) ($pageRow['title'] ?? '')) ?></strong></td>
              <td class="dg-muted">/<?= View::escape((string) ($pageRow['slug'] ?? '')) ?></td>
              <td>
                <span class="dg-badge <?= $status === 'published' ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
                  <?= WebsiteUiText::e((string) ($statusLabels[$status] ?? $status)) ?>
                </span>
              </td>
              <td><?= View::escape($updatedLabel) ?></td>
              <td class="dg-table__actions">
                <?php
                  $slug = (string) ($pageRow['slug'] ?? '');
                  $previewHref = $slug !== '' ? '/vorschau/' . rawurlencode($slug) : '';
                ?>
                <div class="dg-table__actions-group">
                  <?php if ($previewHref !== '') : ?>
                    <a class="dg-button dg-button--small" href="<?= View::escape($previewHref) ?>" target="_blank" rel="noopener"><?= WebsiteUiText::e('Vorschau') ?></a>
                  <?php endif; ?>
                  <a class="dg-button dg-button--small" href="/app?page=website-seite-form&amp;action=edit&amp;id=<?= (int) ($pageRow['id'] ?? 0) ?>">
                    <?= $canEdit ? WebsiteUiText::e('Bearbeiten') : WebsiteUiText::e('Anzeigen') ?>
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php
    View::partial('partials/list-pagination-nav', [
        'total' => $websitePagesTotal,
        'page' => $websitePagesPageNum,
        'totalPages' => $websitePagesTotalPages,
        'perPageKey' => $websitePagesPerPageKey,
        'listPage' => 'website-seiten',
        'extraQuery' => [],
    ]);
  ?>
</div>
