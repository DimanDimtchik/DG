<?php
/** @var list<array<string, mixed>> $customers */
$customersPaged = is_array($customersPaged ?? null) ? $customersPaged : null;
if ($customersPaged !== null && isset($customersPaged['items'])) {
    $customers = $customersPaged['items'];
    $kdvTotal = (int) ($customersPaged['total'] ?? count($customers));
    $kdvPageNum = (int) ($customersPaged['page'] ?? 1);
    $kdvTotalPages = (int) ($customersPaged['total_pages'] ?? 1);
    $kdvPerPageKey = (string) ($customersPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $customers = $customers ?? [];
    $kdvTotal = count($customers);
    $kdvPageNum = 1;
    $kdvTotalPages = 1;
    $kdvPerPageKey = ListPagination::DEFAULT;
}
$multiFirma = KdvCustomerRepository::multiFirmaColumnsReady();
$orgNameById = [];
if ($multiFirma) {
    foreach (KdvOrgRepository::list() as $org) {
        $oid = (int) ($org['id'] ?? 0);
        if ($oid > 0) {
            $orgNameById[$oid] = (string) ($org['name'] ?? '');
        }
    }
}
$kdvSort = TableSort::normalizeColumn($kdvSort ?? '', array_keys(KdvCustomerRepository::LIST_SORT_COLUMNS));
$kdvSortDir = TableSort::normalizeDir($kdvSortDir ?? 'asc');
$kdvTableSort = new TableSort(
    array_keys(KdvCustomerRepository::LIST_SORT_COLUMNS),
    '/app?page=kdv-kunden',
    $kdvSort,
    $kdvSortDir,
    array_filter([
        'per_page' => $kdvPerPageKey !== ListPagination::DEFAULT ? $kdvPerPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$kdvExtraQuery = $kdvTableSort->queryParams();
?>
<div class="dg-wrap">
  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= KdvUiText::e('SaaS-Kunden') ?></h1>
      <p class="dg-lead"><?= View::escape(KdvUiText::message($kdvTotal . ' CRM-Instanzen (Ihre Hosting-Kunden – nicht CRM-Kontakte)')) ?></p>
    </div>
    <div class="dg-toolbar">
      <?php if ($multiFirma) : ?>
        <a class="dg-button" href="/app?page=kdv-rumpf-wj"><?= KdvUiText::e('Rumpf-WJ / Umfirmierung') ?></a>
      <?php endif; ?>
      <a class="dg-button dg-button--primary" href="/app?page=kdv-kunden&amp;action=new"><?= KdvUiText::e('Neuer SaaS-Kunde') ?></a>
    </div>
  </header>

  <?php if (!empty($customers)): ?>
  <div class="dg-panel">
    <?php
      View::partial('partials/list-per-page', [
          'total' => $kdvTotal,
          'perPageKey' => $kdvPerPageKey,
          'listPage' => 'kdv-kunden',
          'extraQuery' => $kdvExtraQuery,
      ]);
    ?>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <?php
              $kdvHeaders = [
                  'company' => KdvUiText::shown('Firma'),
                  'domain' => KdvUiText::shown('Domain'),
              ];
              foreach ($kdvHeaders as $hk => $hl) :
                  $aria = $kdvTableSort->ariaSort($hk);
            ?>
            <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
              <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
                 href="<?= View::escape($kdvTableSort->columnUrl($hk, ['paged' => null])) ?>"
                 title="<?= KdvUiText::e('Sortierung umschalten') ?>"><?= View::escape($hl) ?></a>
            </th>
            <?php endforeach; ?>
            <?php if ($multiFirma): ?><th><?= KdvUiText::e('Organisation') ?></th><?php endif; ?>
            <?php
              $kdvHeaders2 = [
                  'contact' => KdvUiText::shown('Ansprechpartner'),
                  'tariff' => KdvUiText::shown('Tarif'),
              ];
              foreach ($kdvHeaders2 as $hk => $hl) :
                  $aria = $kdvTableSort->ariaSort($hk);
            ?>
            <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
              <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
                 href="<?= View::escape($kdvTableSort->columnUrl($hk, ['paged' => null])) ?>"
                 title="<?= KdvUiText::e('Sortierung umschalten') ?>"><?= View::escape($hl) ?></a>
            </th>
            <?php endforeach; ?>
            <th><?= KdvUiText::e('Lizenz') ?></th>
            <?php
              $kdvHeaders3 = [
                  'price' => KdvUiText::shown('Preis/Monat'),
                  'status' => KdvUiText::shown('Status'),
                  'version' => KdvUiText::shown('Version'),
              ];
              foreach ($kdvHeaders3 as $hk => $hl) :
                  $aria = $kdvTableSort->ariaSort($hk);
            ?>
            <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
              <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
                 href="<?= View::escape($kdvTableSort->columnUrl($hk, ['paged' => null])) ?>"
                 title="<?= KdvUiText::e('Sortierung umschalten') ?>"><?= View::escape($hl) ?></a>
            </th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($customers as $c): ?>
          <tr>
            <td><a href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>"><?= View::escape($c['company_name']) ?></a></td>
            <td><a href="https://<?= View::escape($c['domain']) ?>" target="_blank" rel="noopener"><?= View::escape($c['domain']) ?></a></td>
            <?php if ($multiFirma): ?>
            <td>
              <?php
                $oid = (int) ($c['org_id'] ?? 0);
                $rel = (string) ($c['firm_relation'] ?? 'standalone');
                $relLabel = KdvCustomerRepository::FIRM_RELATIONS[$rel] ?? $rel;
              ?>
              <?= $oid > 0 ? View::escape($orgNameById[$oid] ?? ('#' . $oid)) : '–' ?>
              <?php if ($rel !== 'standalone'): ?>
                <div style="font-size:0.8em;color:#888;"><?= View::escape(KdvUiText::shown($relLabel)) ?></div>
              <?php endif; ?>
            </td>
            <?php endif; ?>
            <td><?= View::escape($c['contact_name'] ?? '–') ?></td>
            <td><?= View::escape(KdvUiText::shown((string) (KdvCustomerRepository::TARIFFS[$c['tariff']] ?? $c['tariff']))) ?></td>
            <td><code style="font-size:0.85em;"><?= View::escape(KdvCustomerRepository::maskLicense((string) ($c['license_key'] ?? ''))) ?: '–' ?></code></td>
            <td><?= number_format((float) $c['monthly_price'], 2, ',', '.') ?> €</td>
            <td>
              <?php
              $statusClass = match ($c['status'] ?? '') {
                  'aktiv' => 'color:#28a745;',
                  'gesperrt', 'gekuendigt' => 'color:#dc3545;',
                  default => 'color:#888;',
              };
              ?>
              <span style="<?= $statusClass ?> font-weight:600;"><?= View::escape(KdvUiText::shown((string) (KdvCustomerRepository::STATUSES[$c['status']] ?? $c['status']))) ?></span>
              <?php if (($c['status'] ?? '') === 'gesperrt' && !empty($c['block_reason'])): ?>
                <div style="font-size:0.8em;color:#888;"><?= View::escape(KdvUiText::shown(KdvBlockReasons::label((string) $c['block_reason']))) ?></div>
              <?php endif; ?>
              <?php if (in_array($c['status'], ['neu', 'dns_pending'], true)): ?>
                <a href="/app?page=kdv-provision&amp;id=<?= (int) $c['id'] ?>" style="font-size:0.85em; margin-left:6px;"><?= KdvUiText::e('bereitstellen →') ?></a>
              <?php elseif (($c['status'] ?? '') === 'installiert'): ?>
                <a href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" style="font-size:0.85em; margin-left:6px;"><?= KdvUiText::e('Install-URL →') ?></a>
              <?php endif; ?>
            </td>
            <td><?= View::escape($c['crm_version'] ?? '–') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php
      View::partial('partials/list-pagination-nav', [
          'total' => $kdvTotal,
          'page' => $kdvPageNum,
          'totalPages' => $kdvTotalPages,
          'perPageKey' => $kdvPerPageKey,
          'listPage' => 'kdv-kunden',
          'extraQuery' => $kdvExtraQuery,
      ]);
    ?>
  </div>
  <?php else: ?>
  <div class="dg-panel" style="text-align:center; padding:40px;">
    <p><?= KdvUiText::e('Noch keine SaaS-Kunden vorhanden.') ?></p>
    <a class="dg-button dg-button--primary" href="/app?page=kdv-kunden&amp;action=new"><?= KdvUiText::e('Ersten SaaS-Kunden anlegen') ?></a>
  </div>
  <?php endif; ?>
</div>
