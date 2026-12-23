<?php
/**
 * Website-Import Freigabe: Staging-Seiten → Übernehmen (Entwurf) / Verwerfen / Bearbeiten.
 *
 * @var User $user
 * @var bool $canEdit
 * @var list<array<string, mixed>> $websiteImportPendingPages
 * @var array<string, mixed>|null $websiteImportStaging
 */
$canEdit = (bool) ($canEdit ?? false);
$pending = is_array($websiteImportPendingPages ?? null) ? $websiteImportPendingPages : [];
$staging = is_array($websiteImportStaging ?? null) ? $websiteImportStaging : null;
$filename = trim((string) ($staging['filename'] ?? ''));
$warnings = is_array($staging['warnings'] ?? null) ? $staging['warnings'] : [];
$formAction = WebsiteImportStagingService::pageHref();
?>
<div class="dg-wrap">
  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= KdvUiText::e('Website-Import prüfen') ?></h1>
    <p class="dg-lead">
      <?= KdvUiText::e('Alte Seiten liegen als Vorschläge bereit. Übernehmen legt nur Entwürfe an — veröffentlicht und öffentlich sichtbar werden sie erst in der Website-Verwaltung, und nur wenn der Wartungsmodus aus ist.') ?>
    </p>
  </header>

  <div class="dg-btn-row dg-mb-4">
    <a class="dg-button dg-button--back" href="<?= View::escape(ImportFreigabeHub::pageHref()) ?>"><?= KdvUiText::e('Zur Import-Freigabe') ?></a>
    <a class="dg-button" href="/app?page=website-seiten"><?= KdvUiText::e('Website-Seiten') ?></a>
  </div>

  <?php if ($pending === []) : ?>
    <section class="dg-panel">
      <p class="dg-lead"><?= KdvUiText::e('Derzeit keine offenen Website-Import-Vorschläge.') ?></p>
      <p class="dg-muted">
        <?= KdvUiText::e('Neue ZIP- oder URL-Importe kommen über die Installation oder erneut über den Website-Import.') ?>
      </p>
      <div class="dg-btn-row dg-mt-4">
        <a class="dg-button dg-button--primary" href="/app?page=website-seiten"><?= KdvUiText::e('Zu den Website-Seiten') ?></a>
      </div>
    </section>
  <?php else : ?>
    <section class="dg-panel" id="website-import-freigabe">
      <h2 class="dg-subsection-title"><?= KdvUiText::e('Offene Seiten-Vorschläge') ?></h2>
      <p class="dg-muted">
        <?= View::escape(KdvUiText::message(count($pending) . (count($pending) === 1 ? ' Vorschlag' : ' Vorschläge'))) ?>
        <?php if ($filename !== '') : ?>
          · <?= View::escape(KdvUiText::message('Quelle ' . $filename)) ?>
        <?php endif; ?>
      </p>
      <?php if ($warnings !== []) : ?>
        <div class="dg-flash dg-flash--warning dg-mt-3">
          <ul class="dg-list">
            <?php foreach (array_slice($warnings, 0, 8) as $warn) : ?>
              <li><?= View::escape(KdvUiText::message((string) $warn)) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <?php if (!$canEdit) : ?>
        <p class="dg-muted dg-mt-3"><?= KdvUiText::e('Nur Leserecht — Übernehmen und Verwerfen sind dem Bearbeiten-Recht vorbehalten.') ?></p>
      <?php endif; ?>

      <form class="dg-form dg-mt-4" method="post" action="<?= View::escape($formAction) ?>">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

        <div class="dg-table-wrap">
          <table class="dg-table dg-table--compact">
            <thead>
              <tr>
                <th scope="col">
                  <?php if ($canEdit) : ?>
                    <label class="dg-checkbox">
                      <input type="checkbox" data-check-all="website_import_ids">
                      <span class="dg-sr-only"><?= KdvUiText::e('Alle wählen') ?></span>
                    </label>
                    <?php
                    $helpFieldPage = 'website-import-freigabe';
                    $helpFieldTab = '';
                    $helpFieldName = 'Alle wählen';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  <?php endif; ?>
                </th>
                <th scope="col"><?= KdvUiText::e('Titel') ?></th>
                <th scope="col"><?= KdvUiText::e('URL (Slug)') ?></th>
                <th scope="col"><?= KdvUiText::e('Quelle') ?></th>
                <th scope="col"><?= KdvUiText::e('Aktionen') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pending as $page) : ?>
                <?php
                  $pid = (string) ($page['id'] ?? '');
                  $title = (string) ($page['title'] ?? '');
                  $slug = (string) ($page['slug'] ?? '');
                  $source = (string) ($page['source'] ?? '');
                  $sourceLabel = $source === 'url' ? 'URL' : ($source === 'zip' ? 'ZIP' : $source);
                  $sourceHint = trim((string) ($page['source_path'] ?? $page['source_url'] ?? ''));
                  $slugWarning = trim((string) ($page['slug_warning'] ?? ''));
                ?>
                <tr>
                  <td>
                    <?php if ($canEdit && $pid !== '') : ?>
                      <label class="dg-checkbox">
                        <input type="checkbox" name="website_import_ids[]" value="<?= View::escape($pid) ?>" data-check-group="website_import_ids">
                        <span class="dg-sr-only"><?= KdvUiText::e('Auswählen') ?></span>
                      </label>
                      <?php
                      $helpFieldPage = 'website-import-freigabe';
                      $helpFieldTab = '';
                      $helpFieldName = 'website_import_ids[]';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($canEdit) : ?>
                      <label class="dg-field">
                        <span class="dg-sr-only"><?= KdvUiText::e('Titel') ?></span>
                        <input type="text" name="titles[<?= View::escape($pid) ?>]" value="<?= View::escape($title) ?>" required>
                      </label>
                      <?php
                      $helpFieldPage = 'website-import-freigabe';
                      $helpFieldTab = '';
                      $helpFieldName = 'titles[]';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                    <?php else : ?>
                      <?= View::escape($title) ?>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($canEdit) : ?>
                      <label class="dg-field">
                        <span class="dg-sr-only"><?= KdvUiText::e('Slug') ?></span>
                        <input class="dg-input--mid" type="text" name="slugs[<?= View::escape($pid) ?>]" value="<?= View::escape($slug) ?>" required>
                      </label>
                      <?php
                      $helpFieldPage = 'website-import-freigabe';
                      $helpFieldTab = '';
                      $helpFieldName = 'slugs[]';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                    <?php else : ?>
                      <code><?= View::escape($slug) ?></code>
                    <?php endif; ?>
                    <?php if ($slugWarning !== '') : ?>
                      <p class="dg-field-hint dg-field-hint--warn"><?= View::escape(KdvUiText::message($slugWarning)) ?></p>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?= View::escape($sourceLabel) ?>
                    <?php if ($sourceHint !== '') : ?>
                      <div class="dg-muted"><?= View::escape(mb_substr($sourceHint, 0, 80)) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="dg-table__actions">
                    <?php if ($canEdit && $pid !== '') : ?>
                      <div class="dg-table__actions-group">
                        <button
                          type="submit"
                          class="dg-button dg-button--small dg-button--primary"
                          name="crm_website_import_accept_one"
                          value="<?= View::escape($pid) ?>"
                        ><?= KdvUiText::e('Übernehmen') ?></button>
                        <button
                          type="submit"
                          class="dg-button dg-button--small"
                          name="crm_website_import_update_one"
                          value="<?= View::escape($pid) ?>"
                        ><?= KdvUiText::e('Speichern') ?></button>
                        <button
                          type="submit"
                          class="dg-button dg-button--small dg-button--danger"
                          name="crm_website_import_reject_one"
                          value="<?= View::escape($pid) ?>"
                        ><?= KdvUiText::e('Verwerfen') ?></button>
                      </div>
                    <?php else : ?>
                      <span class="dg-muted">—</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php if ($canEdit) : ?>
          <div class="dg-form-actions dg-mt-4">
            <button type="submit" class="dg-button dg-button--primary" name="crm_website_import_accept" value="1">
              <?= KdvUiText::e('Markierte übernehmen') ?>
            </button>
            <button type="submit" class="dg-button dg-button--danger" name="crm_website_import_reject" value="1">
              <?= KdvUiText::e('Markierte verwerfen') ?>
            </button>
            <button type="submit" class="dg-button" name="crm_website_import_update" value="1">
              <?= KdvUiText::e('Änderungen speichern') ?>
            </button>
          </div>
        <?php endif; ?>
      </form>
    </section>
  <?php endif; ?>
</div>
<?php if ($canEdit && $pending !== []) : ?>
<script>
(function () {
  var master = document.querySelector('[data-check-all="website_import_ids"]');
  if (!master) return;
  master.addEventListener('change', function () {
    document.querySelectorAll('[data-check-group="website_import_ids"]').forEach(function (el) {
      el.checked = master.checked;
    });
  });
})();
</script>
<?php endif; ?>
