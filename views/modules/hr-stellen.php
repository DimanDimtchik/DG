<?php
/**
 * @var list<array<string, mixed>> $jobPostings
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 * @var string $jobSort
 * @var string $jobSortDir
 */
$jobPostings = is_array($jobPostings ?? null) ? $jobPostings : [];
$jobSort = TableSort::normalizeColumn($jobSort ?? '', ['title', 'location', 'type', 'status', 'applications']);
$jobSortDir = TableSort::normalizeDir($jobSortDir ?? 'asc');
$jobTableSort = new TableSort(
    ['title', 'location', 'type', 'status', 'applications'],
    '/app?page=hr-stellen',
    $jobSort,
    $jobSortDir
);
$statusLabels = JobPostingRepository::statusOptions();
$typeLabels = JobPostingRepository::employmentTypeOptions();
$publishStatusLabels = JobPostingRepository::publishStatusOptions();

CrmAppScreen::make(
    'hr-stellen',
    HrUiText::shown('Stellen'),
    HrUiText::shown('Offene Stellen für die Bewerbungsseite verwalten.'),
    [
        CrmAppSection::make('dg-hr-stellen-list', HrUiText::shown('Stellen'), static function () use (
            $jobPostings,
            $jobTableSort,
            $statusLabels,
            $typeLabels,
            $publishStatusLabels,
            $dbConnected
        ): void {
            if (!$dbConnected) {
                echo '<div class="dg-flash dg-flash--warning">' . HrUiText::e('Datenbank nicht verbunden.') . '</div>';
                return;
            }
            $headers = [
                'title' => 'Titel',
                'location' => 'Ort',
                'type' => 'Art',
                'status' => 'Status',
            ];
            ?>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <?php foreach ($headers as $key => $label) : ?>
              <?php $aria = $jobTableSort->ariaSort($key); ?>
              <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
                <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
                   href="<?= View::escape($jobTableSort->columnUrl($key)) ?>"
                   title="<?= HrUiText::e('Sortierung umschalten') ?>"><?= View::escape($label) ?></a>
              </th>
            <?php endforeach; ?>
            <th><?= HrUiText::e('Xing') ?></th>
            <th><?= HrUiText::e('LinkedIn') ?></th>
            <?php $ariaApps = $jobTableSort->ariaSort('applications'); ?>
            <th class="dg-table__num"<?= $ariaApps !== null ? ' aria-sort="' . View::escape($ariaApps) . '"' : '' ?>>
              <a class="dg-table__sort<?= $ariaApps !== null ? ' is-active' : '' ?>"
                 href="<?= View::escape($jobTableSort->columnUrl('applications')) ?>"
                 title="<?= HrUiText::e('Sortierung umschalten') ?>"><?= HrUiText::e('Bewerbungen') ?></a>
            </th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if ($jobPostings === []) : ?>
            <tr><td colspan="8" class="dg-table__empty"><?= HrUiText::e('Noch keine Stellen angelegt.') ?></td></tr>
          <?php else : ?>
            <?php foreach ($jobPostings as $row) : ?>
              <?php
                $id = (int) ($row['id'] ?? 0);
                $status = (string) ($row['status'] ?? '');
                $type = (string) ($row['employment_type'] ?? '');
                $xingSt = (string) ($row['xing_publish_status'] ?? '');
                $liSt = (string) ($row['linkedin_publish_status'] ?? '');
                $xingLabel = !empty($row['export_xing'])
                    ? ($publishStatusLabels[$xingSt] ?? $xingSt)
                    : '—';
                $liLabel = !empty($row['export_linkedin'])
                    ? ($publishStatusLabels[$liSt] ?? $liSt)
                    : '—';
              ?>
              <tr>
                <td><strong><?= View::escape((string) ($row['title'] ?? '')) ?></strong></td>
                <td><?= View::escape((string) ($row['location'] ?? '') !== '' ? (string) $row['location'] : '—') ?></td>
                <td><?= View::escape($typeLabels[$type] ?? $type) ?></td>
                <td><?= View::escape($statusLabels[$status] ?? $status) ?></td>
                <td><?= View::escape($xingLabel) ?></td>
                <td><?= View::escape($liLabel) ?></td>
                <td class="dg-table__num"><?= (int) ($row['application_count'] ?? 0) ?></td>
                <td class="dg-table__actions">
                  <div class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="/app?page=hr-stelle-form&amp;action=edit&amp;id=<?= $id ?>"><?= HrUiText::e('Bearbeiten') ?></a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
            <?php
        }, count($jobPostings), true),
    ],
    [
        ['label' => 'Neue Stelle', 'href' => '/app?page=hr-stelle-form&action=new', 'primary' => true],
        ['label' => 'Zu Bewerber', 'href' => '/app?page=hr-bewerber'],
        ['label' => 'Öffentliche Seite', 'href' => JobPostingRepository::publicUrl(), 'title' => 'Öffentliche Bewerbungsseite'],
    ],
    $flash ?? null
)->render();
