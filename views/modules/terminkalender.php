<?php
/** @var array{items: list<Booking>, total: int, page: int, per_page: int, total_pages: int} $bookingList */
/** @var string $bookingSearch */
/** @var string $bookingPeriodFilter */
/** @var string $bookingSort */
/** @var string $bookingSortDir */
/** @var array{type: string, message: string}|null $flash */
$list = $bookingList ?? ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 10, 'total_pages' => 1, 'per_page_key' => ListPagination::DEFAULT];
$search = $bookingSearch ?? '';
$periodFilter = $bookingPeriodFilter ?? '';
$bookingSort = TableSort::normalizeColumn($bookingSort ?? '', array_keys(BookingRepository::LIST_SORT_COLUMNS));
$bookingSortDir = TableSort::normalizeDir($bookingSortDir ?? 'asc');
$perPageKey = (string) ($list['per_page_key'] ?? ListPagination::DEFAULT);
$baseUrl = '/app?page=terminkalender';
$bookingTableSort = new TableSort(
    array_keys(BookingRepository::LIST_SORT_COLUMNS),
    $baseUrl,
    $bookingSort,
    $bookingSortDir,
    array_filter([
        's' => $search !== '' ? $search : null,
        'period' => $periodFilter !== '' ? $periodFilter : null,
        'per_page' => $perPageKey !== ListPagination::DEFAULT ? $perPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$listExtraQuery = $bookingTableSort->queryParams();
$filterChips = [
    '' => 'Alle',
    'heute' => 'Heute',
    'woche' => 'Diese Woche',
    'monat' => 'Diesen Monat',
    'zukunft' => 'Zukünftige',
    'vergangen' => 'Vergangene',
];
$filterUrl = static function (string $period) use ($bookingTableSort, $perPageKey): string {
    return $bookingTableSort->preserveUrl([
        'period' => $period !== '' ? $period : null,
        'per_page' => $perPageKey,
        'paged' => null,
    ]);
};
$toolbar = [];
if ($canEdit ?? false) {
    $toolbar[] = ['label' => 'Neuer Termin', 'href' => $baseUrl . '&action=new', 'primary' => true];
}

CrmAppScreen::make(
    'terminkalender',
    'Terminkalender',
    'Buchungen und Termine – ' . (int) $list['total'] . ' Einträge',
    [
        CrmAppSection::make('dg-terminkalender-list', 'Termine', static function () use (
            $list,
            $perPageKey,
            $listExtraQuery,
            $bookingTableSort,
            $canEdit
        ): void {
            View::partial('partials/list-per-page', [
                'total' => (int) $list['total'],
                'perPageKey' => $perPageKey,
                'listPage' => 'terminkalender',
                'extraQuery' => $listExtraQuery,
            ]);
            $headers = [
                'slot' => 'Termin',
                'service' => 'Leistung',
                'staff' => 'Mitarbeiter',
                'customer' => 'Kunde',
                'email' => 'E-Mail',
                'phone' => 'Telefon',
                'status' => 'Status',
            ];
            ?>
  <div class="dg-table-wrap">
    <table class="dg-table">
      <thead>
        <tr>
          <?php foreach ($headers as $key => $label) : ?>
            <?php $aria = $bookingTableSort->ariaSort($key); ?>
            <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
              <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
                 href="<?= View::escape($bookingTableSort->columnUrl($key, ['paged' => null])) ?>"
                 title="Sortierung umschalten"><?= View::escape($label) ?></a>
            </th>
          <?php endforeach; ?>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($list['items'] === []) : ?>
          <tr><td colspan="8" class="dg-table__empty">Keine Buchungen gefunden.</td></tr>
        <?php else : ?>
          <?php foreach ($list['items'] as $booking) : ?>
            <tr>
              <td><strong><?= View::escape($booking->slotFormatted()) ?></strong></td>
              <td><?= $booking->articleId > 0 ? View::escape(CalendarArticleRepository::title($booking->articleId)) : '—' ?><?php if ($booking->articleId > 0 && CalendarArticleRepository::priceGross($booking->articleId) > 0) : ?><br><small class="dg-muted"><?= View::escape(CalendarArticleValidator::formatPrice(CalendarArticleRepository::priceGross($booking->articleId))) ?></small><?php endif; ?></td>
              <td><?= $booking->employeeId > 0 ? View::escape(CalendarStaffRepository::employeeName($booking->employeeId)) : '—' ?></td>
              <td><?= View::escape($booking->customerName) ?></td>
              <td><?= ContactChannelLink::emailHtml($booking->customerEmail) ?></td>
              <td><?= ContactChannelLink::phoneHtml($booking->customerPhone) ?></td>
              <td><?= View::escape($booking->statusLabel()) ?></td>
              <td class="dg-table__actions">
                <div class="dg-table__actions-group">
                <?php if ($canEdit ?? false) : ?>
                  <a class="dg-button dg-button--small" href="/app?page=terminkalender&amp;action=edit&amp;id=<?= $booking->id ?>">Bearbeiten</a>
                <?php else : ?>
                  <a class="dg-button dg-button--small" href="/app?page=terminkalender&amp;id=<?= $booking->id ?>">Anzeigen</a>
                <?php endif; ?>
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
                'listPage' => 'terminkalender',
                'extraQuery' => $listExtraQuery,
            ]);
        }, (int) $list['total'], true),
    ],
    $toolbar,
    $flash ?? null,
    'dg-wrap',
    static function () use (
        $search,
        $periodFilter,
        $baseUrl,
        $filterChips,
        $filterUrl,
        $bookingSort,
        $bookingSortDir
    ): void {
        ?>
  <form class="dg-search" method="get" action="/app">
    <input type="hidden" name="page" value="terminkalender">
    <?php if ($periodFilter !== '') : ?>
      <input type="hidden" name="period" value="<?= View::escape($periodFilter) ?>">
    <?php endif; ?>
    <?php if ($bookingSort !== '') : ?>
      <input type="hidden" name="sort" value="<?= View::escape($bookingSort) ?>">
      <input type="hidden" name="dir" value="<?= View::escape($bookingSortDir) ?>">
    <?php endif; ?>
    <label class="dg-search__label" for="tk-search">Suchen</label>
    <input class="dg-search__input" type="search" id="tk-search" name="s" value="<?= View::escape($search) ?>" placeholder="Kunde, E-Mail, Status …">
    <?php
    $helpFieldPage = 'terminkalender';
    $helpFieldTab = '';
    $helpFieldName = 's';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <button class="dg-button dg-button--primary" type="submit">Suchen</button>
    <?php if ($search !== '' || $periodFilter !== '') : ?>
      <a class="dg-button" href="<?= View::escape($baseUrl) ?>">Zurücksetzen</a>
    <?php endif; ?>
  </form>
  <nav class="dg-subtabs" aria-label="Termine filtern">
    <?php foreach ($filterChips as $chipPeriod => $chipLabel) : ?>
      <?php $isActive = $periodFilter === $chipPeriod; ?>
      <a
        href="<?= View::escape($filterUrl($chipPeriod)) ?>"
        class="dg-subtabs__link<?= $isActive ? ' is-active' : '' ?>"
        <?= $isActive ? 'aria-current="true"' : '' ?>
      ><?= View::escape($chipLabel) ?></a>
    <?php endforeach; ?>
  </nav>
        <?php
    }
)->render();
