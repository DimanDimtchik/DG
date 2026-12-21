<?php
/** @var list<array<string, mixed>> $websiteFormList */
/** @var array<string, mixed>|null $websiteFormPaged */
/** @var bool $canEdit */
/** @var bool $dbConnected */
/** @var array{type: string, message: string}|null $flash */
$websiteFormPaged = is_array($websiteFormPaged ?? null) ? $websiteFormPaged : null;
if ($websiteFormPaged !== null && isset($websiteFormPaged['items'])) {
    $forms = $websiteFormPaged['items'];
    $formListTotal = (int) ($websiteFormPaged['total'] ?? count($forms));
    $formListPageNum = (int) ($websiteFormPaged['page'] ?? 1);
    $formListTotalPages = (int) ($websiteFormPaged['total_pages'] ?? 1);
    $formListPerPageKey = (string) ($websiteFormPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $forms = $websiteFormList ?? [];
    $formListTotal = count($forms);
    $formListPageNum = 1;
    $formListTotalPages = 1;
    $formListPerPageKey = ListPagination::DEFAULT;
}
$statusLabels = WebsiteFormRepository::statusOptions();
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= WebsiteUiText::e('Formulare') ?></h1>
      <p class="dg-lead"><?= WebsiteUiText::e('Visuelle Formulare für die Website — Felder per Bausteine, Eingänge im Posteingang.') ?></p>
    </div>
    <div class="dg-toolbar">
      <?php if ($canEdit && $dbConnected) : ?>
        <a class="dg-button dg-button--primary" href="/app?page=website-formular-form&amp;action=new"><?= WebsiteUiText::e('Neues Formular') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= WebsiteUiText::e('Datenbank nicht verbunden. Formulare benötigen') ?><a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= WebsiteUiText::e('Einstellungen → Datenbank') ?></a>.
    </div>
  <?php endif; ?>

  <?php
    View::partial('partials/list-per-page', [
        'total' => $formListTotal,
        'perPageKey' => $formListPerPageKey,
        'listPage' => 'website-formulare',
        'extraQuery' => [],
    ]);
  ?>
  <div class="dg-table-wrap">
    <table class="dg-table">
      <thead>
        <tr>
          <th><?= WebsiteUiText::e('Titel') ?></th>
          <th><?= WebsiteUiText::e('Status') ?></th>
          <th><?= WebsiteUiText::e('Eingänge') ?></th>
          <th><?= WebsiteUiText::e('Geändert') ?></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($forms === []) : ?>
          <tr>
            <td colspan="5" class="dg-table__empty"><?= WebsiteUiText::e('Noch keine Formulare. Legen Sie z. B. ein Kontaktformular an und betten Sie es in eine Seite ein.') ?></td>
          </tr>
        <?php else : ?>
          <?php foreach ($forms as $row) : ?>
            <?php
              $status = (string) ($row['status'] ?? 'draft');
              $updated = (string) ($row['updated_at'] ?? '');
              $updatedLabel = View::formatDateTimeLabel($updated);
              $unread = (int) ($row['unread_count'] ?? 0);
              $total = (int) ($row['submission_count'] ?? 0);
              $fid = (int) ($row['id'] ?? 0);
            ?>
            <tr>
              <td><strong><?= View::escape((string) ($row['title'] ?? '')) ?></strong></td>
              <td>
                <span class="dg-badge <?= $status === 'published' ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
                  <?= View::escape($statusLabels[$status] ?? $status) ?>
                </span>
              </td>
              <td>
                <?= $total ?>
                <?php if ($unread > 0) : ?>
                  <span class="dg-badge dg-badge--ok"><?= $unread ?> neu</span>
                <?php endif; ?>
              </td>
              <td><?= View::escape($updatedLabel) ?></td>
              <td class="dg-table__actions">
                <div class="dg-table__actions-group">
                  <a class="dg-button dg-button--small" href="/app?page=website-formular-form&amp;action=edit&amp;id=<?= $fid ?>"><?= $canEdit ? 'Bearbeiten' : 'Anzeigen' ?></a>
                  <a class="dg-button dg-button--small" href="/app?page=website-formular-inbox&amp;id=<?= $fid ?>"><?= WebsiteUiText::e('Eingänge') ?></a>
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
        'total' => $formListTotal,
        'page' => $formListPageNum,
        'totalPages' => $formListTotalPages,
        'perPageKey' => $formListPerPageKey,
        'listPage' => 'website-formulare',
        'extraQuery' => [],
    ]);
  ?>
</div>
