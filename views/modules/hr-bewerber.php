<?php
/**
 * @var list<array<string, mixed>> $jobApplications
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 * @var string $jobAppSort
 * @var string $jobAppSortDir
 */
$jobApplicationsPaged = is_array($jobApplicationsPaged ?? null) ? $jobApplicationsPaged : null;
if ($jobApplicationsPaged !== null && isset($jobApplicationsPaged['items'])) {
    $jobApplications = $jobApplicationsPaged['items'];
    $jobAppTotal = (int) ($jobApplicationsPaged['total'] ?? count($jobApplications));
    $jobAppPageNum = (int) ($jobApplicationsPaged['page'] ?? 1);
    $jobAppTotalPages = (int) ($jobApplicationsPaged['total_pages'] ?? 1);
    $jobAppPerPageKey = (string) ($jobApplicationsPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $jobApplications = is_array($jobApplications ?? null) ? $jobApplications : [];
    $jobAppTotal = count($jobApplications);
    $jobAppPageNum = 1;
    $jobAppTotalPages = 1;
    $jobAppPerPageKey = ListPagination::DEFAULT;
}
$jobAppSort = TableSort::normalizeColumn($jobAppSort ?? '', array_keys(JobApplicationRepository::LIST_SORT_COLUMNS));
$jobAppSortDir = TableSort::normalizeDir($jobAppSortDir ?? 'asc');
$appTableSort = new TableSort(
    array_keys(JobApplicationRepository::LIST_SORT_COLUMNS),
    '/app?page=hr-bewerber',
    $jobAppSort,
    $jobAppSortDir,
    array_filter([
        'per_page' => $jobAppPerPageKey !== ListPagination::DEFAULT ? $jobAppPerPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$listExtraQuery = $appTableSort->queryParams();
$statusLabels = JobApplicationRepository::statusOptions();

CrmAppScreen::make(
    'hr-bewerber',
    HrUiText::shown('Bewerber'),
    HrUiText::shown('Bewerbungen mit Status und Unterlagen.'),
    [
        CrmAppSection::make('dg-hr-bewerber-list', HrUiText::shown('Bewerber'), static function () use (
            $jobApplications,
            $jobAppTotal,
            $jobAppPageNum,
            $jobAppTotalPages,
            $jobAppPerPageKey,
            $listExtraQuery,
            $appTableSort,
            $statusLabels,
            $dbConnected
        ): void {
            if (!$dbConnected) {
                echo '<div class="dg-flash dg-flash--warning">' . HrUiText::e('Datenbank nicht verbunden.') . '</div>';
                return;
            }
            View::partial('partials/list-per-page', [
                'total' => $jobAppTotal,
                'perPageKey' => $jobAppPerPageKey,
                'listPage' => 'hr-bewerber',
                'extraQuery' => $listExtraQuery,
            ]);
            $headers = [
                'name' => HrUiText::shown('Name'),
                'email' => HrUiText::shown('E-Mail'),
                'job' => HrUiText::shown('Stelle'),
                'status' => HrUiText::shown('Status'),
                'updated' => HrUiText::shown('Aktualisiert'),
            ];
            ?>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <?php foreach ($headers as $key => $label) : ?>
              <?php $aria = $appTableSort->ariaSort($key); ?>
              <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
                <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
                   href="<?= View::escape($appTableSort->columnUrl($key, ['paged' => null])) ?>"
                   title="<?= HrUiText::e('Sortierung umschalten') ?>"><?= View::escape($label) ?></a>
              </th>
            <?php endforeach; ?>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if ($jobApplications === []) : ?>
            <tr><td colspan="6" class="dg-table__empty"><?= HrUiText::e('Noch keine Bewerbungen.') ?></td></tr>
          <?php else : ?>
            <?php foreach ($jobApplications as $row) : ?>
              <?php
                $id = (int) ($row['id'] ?? 0);
                $status = (string) ($row['status'] ?? '');
                $name = trim((string) ($row['applicant_first_name'] ?? '') . ' ' . (string) ($row['applicant_last_name'] ?? ''));
                if ($name === '') {
                    $name = (string) ($row['applicant_email'] ?? '—');
                }
              ?>
              <tr>
                <td><strong><?= View::escape($name) ?></strong></td>
                <td><?= View::escape((string) ($row['applicant_email'] ?? '')) ?></td>
                <td><?= View::escape((string) ($row['job_title'] ?? '')) ?></td>
                <td><?= View::escape($statusLabels[$status] ?? $status) ?></td>
                <td><?= View::escape(View::formatDateTimeLabel((string) ($row['updated_at'] ?? ''))) ?></td>
                <td class="dg-table__actions">
                  <div class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="/app?page=hr-bewerber-form&amp;action=edit&amp;id=<?= $id ?>"><?= HrUiText::e('Bearbeiten') ?></a>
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
                'total' => $jobAppTotal,
                'page' => $jobAppPageNum,
                'totalPages' => $jobAppTotalPages,
                'perPageKey' => $jobAppPerPageKey,
                'listPage' => 'hr-bewerber',
                'extraQuery' => $listExtraQuery,
            ]);
        }, $jobAppTotal, true),
    ],
    [
        ['label' => 'Neue Bewerbung', 'href' => '/app?page=hr-bewerber-form&action=new', 'primary' => true],
        ['label' => 'Zu Stellen', 'href' => '/app?page=hr-stellen'],
    ],
    $flash ?? null
)->render();
