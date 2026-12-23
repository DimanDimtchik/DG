<?php
/**
 * @var list<array<string, mixed>> $videoAssets
 * @var bool $youtubeConnected
 * @var bool $linkedinConnected
 * @var bool $instagramConnected
 * @var bool $tiktokConnected
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 * @var string $videoSort
 * @var string $videoSortDir
 */
$videoList = is_array($videoList ?? null) ? $videoList : null;
if ($videoList === null || !isset($videoList['items'])) {
    $flat = is_array($videoAssets ?? null) ? $videoAssets : [];
    $videoList = ListPagination::paginateArray($flat, 1, 'all');
}
$videoAssets = $videoList['items'];
$videoTotal = (int) ($videoList['total'] ?? count($videoAssets));
$videoPageNum = (int) ($videoList['page'] ?? 1);
$videoTotalPages = (int) ($videoList['total_pages'] ?? 1);
$videoPerPageKey = (string) ($videoList['per_page_key'] ?? ListPagination::DEFAULT);
$videoSort = TableSort::normalizeColumn($videoSort ?? '', array_keys(VideoAssetRepository::LIST_SORT_COLUMNS));
$videoSortDir = TableSort::normalizeDir($videoSortDir ?? 'asc');
$videoTableSort = new TableSort(
    array_keys(VideoAssetRepository::LIST_SORT_COLUMNS),
    '/app?page=videos',
    $videoSort,
    $videoSortDir,
    array_filter([
        'per_page' => $videoPerPageKey !== ListPagination::DEFAULT ? $videoPerPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$listExtraQuery = $videoTableSort->queryParams();
$youtubeConnected = !empty($youtubeConnected);
$linkedinConnected = !empty($linkedinConnected);
$instagramConnected = !empty($instagramConnected);
$tiktokConnected = !empty($tiktokConnected);
$dbConnected = (bool) ($dbConnected ?? Database::isConfigured());
$anyPlatform = $youtubeConnected || $linkedinConnected || $instagramConnected || $tiktokConnected;

$sections = [];
if ($dbConnected) {
    $sections[] = CrmAppSection::make(
        'dg-videos-upload',
        CommunicationUiText::shown('Video hochladen'),
        static function (): void {
            ?>
      <form method="post" action="/app?page=videos" class="dg-form" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="video_asset_upload" value="1">
        <div class="dg-form-grid">
          <label class="dg-field dg-field--wide">
            <span><?= CommunicationUiText::e('Datei (MP4, WebM, MOV)') ?></span>
            <input type="file" name="video_file" accept="video/mp4,video/webm,video/quicktime,.mp4,.webm,.mov" required>
            <span class="dg-field-hint"><?= CommunicationUiText::e('Maximal 100 MB auf dem aktuellen Hosting.') ?></span>
          </label>
          <?php
          $helpFieldPage = 'videos';
          $helpFieldTab = '';
          $helpFieldName = 'video_file';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= CommunicationUiText::e('Hochladen') ?></button>
        </div>
      </form>
            <?php
        }
    );
    $sections[] = CrmAppSection::make(
        'dg-videos-list',
        CommunicationUiText::shown('Videos'),
        static function () use (
            $videoAssets,
            $videoTotal,
            $videoPageNum,
            $videoTotalPages,
            $videoPerPageKey,
            $listExtraQuery,
            $videoTableSort
        ): void {
            View::partial('partials/list-per-page', [
                'total' => $videoTotal,
                'perPageKey' => $videoPerPageKey,
                'listPage' => 'videos',
                'extraQuery' => $listExtraQuery,
            ]);
            $headers = [
                'file' => CommunicationUiText::shown('Datei'),
                'type' => CommunicationUiText::shown('Typ'),
                'size' => CommunicationUiText::shown('Größe'),
                'uploaded' => CommunicationUiText::shown('Hochgeladen'),
            ];
            ?>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <?php foreach ($headers as $key => $label) : ?>
              <?php $aria = $videoTableSort->ariaSort($key); ?>
              <th<?= $key === 'size' ? ' class="dg-table__num"' : '' ?><?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
                <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
                   href="<?= View::escape($videoTableSort->columnUrl($key, ['paged' => null])) ?>"
                   title="<?= CommunicationUiText::e('Sortierung umschalten') ?>"><?= View::escape($label) ?></a>
              </th>
            <?php endforeach; ?>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if ($videoAssets === []) : ?>
            <tr><td colspan="5" class="dg-table__empty"><?= CommunicationUiText::e('Noch keine Social-Videos.') ?></td></tr>
          <?php else : ?>
            <?php foreach ($videoAssets as $row) : ?>
              <?php $id = (int) ($row['id'] ?? 0); ?>
              <tr>
                <td><strong><?= View::escape((string) ($row['original_name'] ?? '')) ?></strong></td>
                <td><?= View::escape((string) ($row['mime_type'] ?? '')) ?></td>
                <td class="dg-table__num"><?= number_format((int) ($row['size_bytes'] ?? 0) / 1048576, 2, ',', '.') ?> MB</td>
                <td><?= View::escape(View::formatDateTimeLabel((string) ($row['created_at'] ?? ''))) ?></td>
                <td class="dg-table__actions">
                  <div class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="/app?page=videos-form&amp;id=<?= $id ?>"><?= CommunicationUiText::e('Öffnen') ?></a>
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
                'total' => $videoTotal,
                'page' => $videoPageNum,
                'totalPages' => $videoTotalPages,
                'perPageKey' => $videoPerPageKey,
                'listPage' => 'videos',
                'extraQuery' => $listExtraQuery,
            ]);
        },
        $videoTotal,
        true
    );
}

CrmAppScreen::make(
    'videos',
    CommunicationUiText::shown('Social-Video'),
    CommunicationUiText::shown('Clips speichern und auf YouTube, LinkedIn, Instagram oder TikTok veröffentlichen (max. 100 MB).'),
    $sections,
    [
        ['label' => CommunicationUiText::shown('YouTube'), 'href' => SettingsRegistry::tabUrl('youtube-publish')],
        ['label' => CommunicationUiText::shown('LinkedIn'), 'href' => SettingsRegistry::tabUrl('linkedin-publish')],
        ['label' => CommunicationUiText::shown('Instagram'), 'href' => SettingsRegistry::tabUrl('instagram-publish')],
        ['label' => CommunicationUiText::shown('TikTok'), 'href' => SettingsRegistry::tabUrl('tiktok-publish')],
    ],
    $flash ?? null,
    'dg-wrap',
    static function () use ($anyPlatform, $dbConnected): void {
        if (!$anyPlatform) {
            ?>
    <div class="dg-flash dg-flash--warning">
      <?= CommunicationUiText::e('Noch keine Plattform verbunden.') ?>
      <a class="dg-button dg-button--small" href="<?= View::escape(SettingsRegistry::tabUrl('youtube-publish')) ?>"><?= CommunicationUiText::e('YouTube') ?></a>
      <a class="dg-button dg-button--small" href="<?= View::escape(SettingsRegistry::tabUrl('linkedin-publish')) ?>"><?= CommunicationUiText::e('LinkedIn') ?></a>
      <a class="dg-button dg-button--small" href="<?= View::escape(SettingsRegistry::tabUrl('instagram-publish')) ?>"><?= CommunicationUiText::e('Instagram') ?></a>
      <a class="dg-button dg-button--small" href="<?= View::escape(SettingsRegistry::tabUrl('tiktok-publish')) ?>"><?= CommunicationUiText::e('TikTok') ?></a>
    </div>
            <?php
        }
        if (!$dbConnected) {
            echo '<div class="dg-flash dg-flash--warning">' . CommunicationUiText::e('Datenbank nicht verbunden.') . '</div>';
        }
    }
)->render();
