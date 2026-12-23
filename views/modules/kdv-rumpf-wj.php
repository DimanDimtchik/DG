<?php
/**
 * @var array<string, mixed>|null $rumpfOrg
 * @var list<array<string, mixed>> $rumpfFirms
 * @var list<array{vorgaenger: array<string, mixed>, nachfolger: array<string, mixed>, stichtag: string}> $rumpfPairs
 * @var list<array{id: int, label: string}> $kdvOrgOptions
 * @var int $rumpfOrgId
 */
$org = $rumpfOrg ?? null;
$firms = $rumpfFirms ?? [];
$pairs = $rumpfPairs ?? [];
$orgId = (int) ($rumpfOrgId ?? 0);
$opts = $kdvOrgOptions ?? [];
?>
<div class="dg-wrap">
  <?php
    View::partial('partials/back-nav', [
        'href' => '/app?page=kdv-kunden',
        'label' => KdvUiText::shown('Zurück zu SaaS-Kunden'),
    ]);
  ?>
  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= KdvUiText::e('Rumpf-WJ / Umfirmierung') ?></h1>
    <p class="dg-lead"><?= KdvUiText::e('Übersicht Stichtage und Slot-Status je Organisation — informationspflichtig, ohne Konsolidierung.') ?></p>
  </header>

  <form method="get" action="/app" class="dg-form dg-mb-4">
    <input type="hidden" name="page" value="kdv-rumpf-wj">
    <label class="dg-label"><?= KdvUiText::e('Organisation') ?>
      <select class="dg-input" name="org_id" onchange="this.form.submit()">
        <option value="0"><?= KdvUiText::e('— wählen —') ?></option>
        <?php foreach ($opts as $opt) : ?>
          <option value="<?= (int) $opt['id'] ?>"<?= $orgId === (int) $opt['id'] ? ' selected' : '' ?>><?= View::escape((string) $opt['label']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php
    $helpFieldPage = 'kdv-rumpf-wj';
    $helpFieldTab = '';
    $helpFieldName = 'org_id';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
  </form>

  <?php if ($orgId < 1) : ?>
    <p class="dg-field-hint"><?= KdvUiText::e('Organisation wählen, um Rumpfwirtschaftsjahre und Umfirmierungspaare zu sehen.') ?></p>
  <?php elseif ($org === null) : ?>
    <div class="dg-alert dg-alert--danger"><?= KdvUiText::e('Organisation nicht gefunden.') ?></div>
  <?php else : ?>
    <div class="dg-panel">
      <h2><?= View::escape((string) ($org['name'] ?? '')) ?></h2>
      <?php if (KdvOrgRepository::shareContactsColumnReady()) : ?>
        <p class="dg-field-hint">
          <?= KdvUiText::e('Shared Contacts:') ?>
          <strong><?= !empty($org['share_contacts']) ? KdvUiText::shown('gewünscht') : KdvUiText::shown('aus') ?></strong>
          <?= KdvUiText::e('(kein Abgleich über Datenbanken hinweg — nur Kennzeichnung).') ?>
        </p>
        <form method="post" action="/app?page=kdv-rumpf-wj&amp;org_id=<?= $orgId ?>" class="dg-form dg-mb-3">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <label class="dg-field dg-field--checkbox" style="display:flex;gap:8px;align-items:center;">
            <input type="checkbox" name="share_contacts" value="1"<?= !empty($org['share_contacts']) ? ' checked' : '' ?>>
            <span><?= KdvUiText::e('Shared Contacts für diese Org markieren') ?></span>
          </label>
          <?php
          $helpFieldPage = 'kdv-rumpf-wj';
          $helpFieldTab = '';
          $helpFieldName = 'share_contacts';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <button type="submit" class="dg-button" name="mf_share_contacts_save" value="1"><?= KdvUiText::e('Speichern') ?></button>
        </form>
      <?php endif; ?>
    </div>

    <?php if ($pairs !== []) : ?>
      <div class="dg-panel">
        <h2><?= KdvUiText::e('Umfirmierungspaare') ?></h2>
        <ul>
          <?php foreach ($pairs as $pair) : ?>
            <?php
              $v = $pair['vorgaenger'];
              $n = $pair['nachfolger'];
              $st = (string) ($pair['stichtag'] ?? '');
              $stLabel = View::formatDateDeLabel($st);
            ?>
            <li class="dg-mb-3">
              <?= KdvUiText::e('Stichtag') ?> <strong><?= View::escape($stLabel) ?></strong>:
              <a href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) ($v['id'] ?? 0) ?>">
                <?= View::escape((string) ($v['company_name'] ?? '')) ?></a>
              (<?= View::escape(KdvUiText::message(RumpfWjReportService::periodLabel($v))) ?>, <?= KdvUiText::e('Archiv') ?>)
              →
              <a href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) ($n['id'] ?? 0) ?>">
                <?= View::escape((string) ($n['company_name'] ?? '')) ?></a>
              (<?= View::escape(KdvUiText::message(RumpfWjReportService::periodLabel($n))) ?>)
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <div class="dg-panel">
      <h2><?= KdvUiText::e('Alle Firmen-Slots') ?></h2>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= KdvUiText::e('Firma') ?></th>
              <th><?= KdvUiText::e('Domain') ?></th>
              <th><?= KdvUiText::e('Beziehung') ?></th>
              <th><?= KdvUiText::e('Slot') ?></th>
              <th><?= KdvUiText::e('Zeitraum') ?></th>
              <th><?= KdvUiText::e('Gewinnermittlung') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($firms as $f) : ?>
              <tr>
                <td>
                  <a href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) ($f['id'] ?? 0) ?>">
                    <?= View::escape((string) ($f['company_name'] ?? '')) ?>
                  </a>
                </td>
                <td><?= View::escape((string) ($f['domain'] ?? '')) ?></td>
                <td><?= View::escape(KdvUiText::shown((string) (KdvCustomerRepository::FIRM_RELATIONS[(string) ($f['firm_relation'] ?? '')] ?? (string) ($f['firm_relation'] ?? '')))) ?></td>
                <td><?= View::escape(KdvUiText::shown((string) (KdvCustomerRepository::FIRM_SLOT_STATUSES[(string) ($f['firm_slot_status'] ?? '')] ?? (string) ($f['firm_slot_status'] ?? '')))) ?></td>
                <td><?= View::escape(KdvUiText::message(RumpfWjReportService::periodLabel($f))) ?></td>
                <td><?= View::escape(KdvUiText::shown((string) (UmfirmierungService::GEWINNERMITTLUNG[(string) ($f['gewinnermittlung'] ?? '')] ?? '—'))) ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if ($firms === []) : ?>
              <tr><td colspan="6"><?= KdvUiText::e('Keine Firmen in dieser Organisation.') ?></td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>
