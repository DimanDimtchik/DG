<?php
/**
 * Dokumentenverfasser D2 — Liste.
 *
 * @var array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int, per_page_key: string}|list<array<string, mixed>> $writerDocumentList
 * @var Contact|null $writerFilterContact
 * @var int $writerContactFilter
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
if (isset($writerDocumentList['items']) && is_array($writerDocumentList['items'])) {
    $list = $writerDocumentList;
} else {
    $flat = is_array($writerDocumentList ?? null) ? $writerDocumentList : [];
    $list = [
        'items' => $flat,
        'total' => count($flat),
        'page' => 1,
        'per_page' => max(1, count($flat)),
        'total_pages' => 1,
        'per_page_key' => 'all',
    ];
}
$docs = $list['items'];
$perPageKey = (string) ($list['per_page_key'] ?? WriterDocumentRepository::DEFAULT_PER_PAGE);
$statusLabels = WriterDocument::statusOptions();
$filter = (string) ($writerStatusFilter ?? '');
$contactFilter = (int) ($writerContactFilter ?? 0);
$filterContact = $writerFilterContact ?? null;
$writerSort = TableSort::normalizeColumn($writerSort ?? '', array_keys(WriterDocumentRepository::LIST_SORT_COLUMNS));
$writerSortDir = TableSort::normalizeDir($writerSortDir ?? 'asc');
$writerTableSort = new TableSort(
    array_keys(WriterDocumentRepository::LIST_SORT_COLUMNS),
    '/app?page=dokumentenverfasser',
    $writerSort,
    $writerSortDir,
    array_filter([
        'status' => ($writerStatusFilter ?? '') !== '' ? (string) $writerStatusFilter : null,
        'contact' => ($writerContactFilter ?? 0) > 0 ? (int) $writerContactFilter : null,
        'per_page' => $perPageKey !== ListPagination::DEFAULT ? $perPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$writerListUrl = static function (?string $status = null, ?int $contact = null, ?string $size = null, ?int $paged = null) use ($filter, $contactFilter, $perPageKey, $writerTableSort): string {
    return $writerTableSort->preserveUrl([
        'status' => ($status ?? $filter) !== '' ? ($status ?? $filter) : null,
        'contact' => ($contact ?? $contactFilter) > 0 ? ($contact ?? $contactFilter) : null,
        'per_page' => $size ?? $perPageKey,
        'paged' => ($paged !== null && $paged > 1) ? $paged : null,
    ]);
};
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= CommunicationUiText::e('Dokumentenverfasser') ?></h1>
      <p class="dg-lead"><?= CommunicationUiText::e('Briefe und freie Texte mit Briefpapier aus den Einstellungen — Entwurf, Final, Export folgt. —') ?> <?= (int) $list['total'] ?> Einträge</p>
    </div>
    <div class="dg-toolbar">
      <?php if ($canEdit && $dbConnected) : ?>
        <a class="dg-button dg-button--primary" href="/app?page=dokumentenverfasser-form&amp;action=new"><?= CommunicationUiText::e('Neues Dokument') ?></a>
      <?php endif; ?>
      <?php if (isset($user) && $user instanceof User && SettingsRegistry::canAccess($user)) : ?>
        <a class="dg-button" href="<?= View::escape(SettingsRegistry::tabUrl('briefpapier')) ?>"><?= CommunicationUiText::e('Briefpapier') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= CommunicationUiText::e('Datenbank nicht verbunden. Dokumente benötigen') ?>
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= CommunicationUiText::e('Einstellungen → Datenbank') ?></a>.
    </div>
  <?php endif; ?>

  <p class="dg-form-actions dg-mb-3">
    <a class="dg-button<?= $filter === '' ? ' dg-button--primary' : '' ?>" href="<?= View::escape($writerListUrl('')) ?>"><?= CommunicationUiText::e('Alle') ?></a>
    <a class="dg-button<?= $filter === 'draft' ? ' dg-button--primary' : '' ?>" href="<?= View::escape($writerListUrl('draft')) ?>"><?= CommunicationUiText::e('Entwürfe') ?></a>
    <a class="dg-button<?= $filter === 'final' ? ' dg-button--primary' : '' ?>" href="<?= View::escape($writerListUrl('final')) ?>"><?= CommunicationUiText::e('Final') ?></a>
    <a class="dg-button<?= $filter === 'archived' ? ' dg-button--primary' : '' ?>" href="<?= View::escape($writerListUrl('archived')) ?>"><?= CommunicationUiText::e('Archiv') ?></a>
  </p>

  <?php if ($filterContact instanceof Contact) : ?>
    <div class="dg-flash dg-flash--info dg-mb-3">
      <?= CommunicationUiText::e('Gefiltert nach Kontakt:') ?>
      <a href="/app?page=kontakte&amp;action=edit&amp;id=<?= (int) $filterContact->id ?>"><?= View::escape($filterContact->listLabel()) ?></a>
      · <a href="<?= View::escape($writerListUrl($filter !== '' ? $filter : '', 0)) ?>"><?= CommunicationUiText::e('Filter aufheben') ?></a>
    </div>
  <?php endif; ?>

  <?php
    $writerExtra = $writerTableSort->queryParams();
    if ($filter !== '') {
        $writerExtra['status'] = $filter;
    }
    if ($contactFilter > 0) {
        $writerExtra['contact'] = $contactFilter;
    }
    View::partial('partials/list-per-page', [
        'total' => (int) $list['total'],
        'perPageKey' => $perPageKey,
        'listPage' => 'dokumentenverfasser',
        'extraQuery' => $writerExtra,
    ]);
  ?>

  <div class="dg-table-wrap">
    <table class="dg-table">
      <thead>
        <tr>
          <?php $ariaT = $writerTableSort->ariaSort('title'); ?>
          <th<?= $ariaT !== null ? ' aria-sort="' . View::escape($ariaT) . '"' : '' ?>>
            <a class="dg-table__sort<?= $ariaT !== null ? ' is-active' : '' ?>"
               href="<?= View::escape($writerTableSort->columnUrl('title', ['paged' => null])) ?>"
               title="<?= CommunicationUiText::e('Sortierung umschalten') ?>"><?= CommunicationUiText::e('Titel / Betreff') ?></a>
          </th>
          <th><?= CommunicationUiText::e('Kontakt') ?></th>
          <?php $ariaS = $writerTableSort->ariaSort('status'); ?>
          <th<?= $ariaS !== null ? ' aria-sort="' . View::escape($ariaS) . '"' : '' ?>>
            <a class="dg-table__sort<?= $ariaS !== null ? ' is-active' : '' ?>"
               href="<?= View::escape($writerTableSort->columnUrl('status', ['paged' => null])) ?>"
               title="<?= CommunicationUiText::e('Sortierung umschalten') ?>"><?= CommunicationUiText::e('Status') ?></a>
          </th>
          <?php $ariaV = $writerTableSort->ariaSort('version'); ?>
          <th<?= $ariaV !== null ? ' aria-sort="' . View::escape($ariaV) . '"' : '' ?>>
            <a class="dg-table__sort<?= $ariaV !== null ? ' is-active' : '' ?>"
               href="<?= View::escape($writerTableSort->columnUrl('version', ['paged' => null])) ?>"
               title="<?= CommunicationUiText::e('Sortierung umschalten') ?>"><?= CommunicationUiText::e('Version') ?></a>
          </th>
          <?php $ariaU = $writerTableSort->ariaSort('updated'); ?>
          <th<?= $ariaU !== null ? ' aria-sort="' . View::escape($ariaU) . '"' : '' ?>>
            <a class="dg-table__sort<?= $ariaU !== null ? ' is-active' : '' ?>"
               href="<?= View::escape($writerTableSort->columnUrl('updated', ['paged' => null])) ?>"
               title="<?= CommunicationUiText::e('Sortierung umschalten') ?>"><?= CommunicationUiText::e('Geändert') ?></a>
          </th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($docs === []) : ?>
          <tr>
            <td colspan="6" class="dg-table__empty"><?= CommunicationUiText::e('Noch keine Dokumente. Legen Sie ein neues Dokument an.') ?></td>
          </tr>
        <?php else : ?>
          <?php foreach ($docs as $row) : ?>
            <?php
              $did = (int) ($row['id'] ?? 0);
              $status = WriterDocument::normalizeStatus((string) ($row['status'] ?? 'draft'));
              $label = trim((string) ($row['title'] ?? ''));
              if ($label === '') {
                  $label = trim((string) ($row['subject'] ?? ''));
              }
              if ($label === '') {
                  $label = CommunicationUiText::shown('Ohne Betreff') . ' #' . $did;
              }
              $badgeClass = match ($status) {
                  'final' => 'dg-badge--ok',
                  'archived' => 'dg-badge--muted',
                  default => 'dg-badge--muted',
              };
              $cid = (int) ($row['contact_id'] ?? 0);
              $cRow = $cid > 0 ? ContactRepository::findById($cid) : null;
            ?>
            <tr>
              <td><strong><?= View::escape($label) ?></strong></td>
              <td>
                <?php if ($cRow instanceof Contact) : ?>
                  <a href="<?= View::escape($writerListUrl($filter !== '' ? $filter : '', (int) $cRow->id)) ?>"><?= View::escape($cRow->listLabel()) ?></a>
                <?php else : ?>
                  <span class="dg-field-hint">—</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="dg-badge <?= $badgeClass ?>">
                  <?= View::escape(CommunicationUiText::shown((string) ($statusLabels[$status] ?? $status))) ?>
                </span>
              </td>
              <td>v<?= (int) ($row['version'] ?? 1) ?></td>
              <td><?= View::escape(View::formatDateTimeLabel((string) ($row['updated_at'] ?? ''))) ?></td>
              <td class="dg-table__actions">
                <div class="dg-table__actions-group">
                  <a class="dg-button dg-button--small" href="/app?page=dokumentenverfasser-form&amp;action=edit&amp;id=<?= $did ?>">
                    <?= ($canEdit && $status === 'draft') ? CommunicationUiText::shown('Bearbeiten') : CommunicationUiText::shown('Anzeigen') ?>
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
        'total' => (int) $list['total'],
        'page' => (int) $list['page'],
        'totalPages' => (int) $list['total_pages'],
        'perPageKey' => $perPageKey,
        'listPage' => 'dokumentenverfasser',
        'extraQuery' => $writerExtra,
    ]);
  ?>
</div>
