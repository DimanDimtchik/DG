<?php
/**
 * Anlagenbuch — Anlagenkarte anlegen / bearbeiten (ohne AfA-Buchung).
 * Optional Artikel-Verknüpfung mit Prefill aus dem Artikelstamm.
 * Optional Herkunft aus gebuchtem Eingangsbeleg (Vorschlag → Bestätigung).
 *
 * @var array<string, mixed> $fixedAssetForm
 * @var int|null $fixedAssetId
 * @var string $fixedAssetFormMode new|edit
 * @var list<array<string, mixed>> $fixedAssetPresets
 * @var list<array<string, mixed>> $fixedAssetArticleOptions
 * @var string $fixedAssetArticleQuery
 * @var array<string, mixed>|null $fixedAssetLinkedArticle
 * @var array<string, mixed>|null $fixedAssetSourceVoucher
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$form = is_array($fixedAssetForm ?? null) ? $fixedAssetForm : [];
$mode = (string) ($fixedAssetFormMode ?? 'new');
$isEdit = $mode === 'edit';
$id = (int) ($fixedAssetId ?? 0);
$presets = is_array($fixedAssetPresets ?? null) ? $fixedAssetPresets : AfaCatalog::presets();
$articleOptions = is_array($fixedAssetArticleOptions ?? null) ? $fixedAssetArticleOptions : [];
$articleQuery = trim((string) ($fixedAssetArticleQuery ?? ''));
$linkedArticle = is_array($fixedAssetLinkedArticle ?? null) ? $fixedAssetLinkedArticle : null;
$sourceVoucher = is_array($fixedAssetSourceVoucher ?? null) ? $fixedAssetSourceVoucher : null;
$methodLabels = FixedAssetRepository::methodOptions();
$statusLabels = FixedAssetRepository::statusOptions();
$status = (string) ($form['status'] ?? FixedAssetRepository::STATUS_ACTIVE);
$selectedArticleId = (int) ($form['article_id'] ?? 0);
$sourceVoucherId = (int) ($form['source_voucher_id'] ?? 0);
$disabled = !$dbConnected || !$canEdit;
$fmtMoney = static fn (float $v): string => number_format($v, 2, ',', '.') . ' €';
$articleSearchAction = '/app?page=buchhaltung-anlagenbuch-form&action=' . ($isEdit ? 'edit' : 'new');
if ($isEdit && $id > 0) {
    $articleSearchAction .= '&id=' . $id;
}
$applyPrefillHref = $articleSearchAction . '&apply_article=1&article_id=';
?>
<div class="dg-wrap dg-buchhaltung-anlagenbuch-form">
  <?php View::render('partials/flash', compact('flash')); ?>

  <a class="dg-button dg-button--back" href="/app?page=buchhaltung-anlagenbuch">← Zurück zur Liste</a>

  <header class="dg-page-header">
    <div>
      <h1 class="dg-page-title"><?= $isEdit ? 'Anlage bearbeiten' : 'Anlage anlegen' ?></h1>
      <p class="dg-lead">Stammdaten der Anlagenkarte. Abschreibung und Abgang werden später freigegeben — Speichern bucht nichts.</p>
    </div>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      Datenbank nicht verbunden.
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>">Einstellungen → Datenbank</a>
    </div>
  <?php endif; ?>

  <?php if ($sourceVoucherId > 0) : ?>
    <div class="dg-panel dg-panel--muted">
      <h2 class="dg-subsection-title">Herkunftsbeleg</h2>
      <p class="dg-field-hint"><?= View::escape(FixedAssetService::voucherSuggestionNotice()) ?></p>
      <?php if ($sourceVoucher !== null) : ?>
        <dl class="dg-dl dg-dl--compact">
          <dt>Beleg</dt>
          <dd><?= View::escape((string) ($sourceVoucher['label'] ?? ('#' . $sourceVoucherId))) ?></dd>
          <dt>Netto</dt>
          <dd><?= View::escape($fmtMoney((float) ($sourceVoucher['net_amount'] ?? 0))) ?></dd>
        </dl>
      <?php else : ?>
        <p class="dg-field-hint">Beleg #<?= $sourceVoucherId ?></p>
      <?php endif; ?>
      <?php if (!$isEdit) : ?>
        <p class="dg-btn-row">
          <a class="dg-button dg-button--ghost" href="/app?page=buchhaltung-anlagenbuch">Abbrechen ohne Anlegen</a>
        </p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($isEdit) : ?>
    <div class="dg-panel dg-panel--muted">
      <dl class="dg-dl dg-dl--compact">
        <dt>Status</dt>
        <dd>
          <span class="dg-badge <?= $status === FixedAssetRepository::STATUS_ACTIVE ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
            <?= View::escape($statusLabels[$status] ?? $status) ?>
          </span>
        </dd>
        <dt>Bisherige AfA (Cache)</dt>
        <dd><?= View::escape($fmtMoney((float) ($form['accumulated_depreciation'] ?? 0))) ?></dd>
        <dt>Restbuchwert</dt>
        <dd><?= View::escape($fmtMoney((float) ($form['book_value_net'] ?? 0))) ?></dd>
      </dl>
      <p class="dg-field-hint">Abgang und AfA-Buchung sind eigene Vorgänge — nicht über dieses Formular.</p>
    </div>
  <?php endif; ?>

  <div class="dg-panel">
    <h2 class="dg-subsection-title">Artikel verknüpfen (optional)</h2>
    <p class="dg-field-hint"><?= View::escape(FixedAssetService::articleLinkNotice()) ?></p>

    <form class="dg-form dg-ledger-filters" method="get" action="/app">
      <input type="hidden" name="page" value="buchhaltung-anlagenbuch-form">
      <input type="hidden" name="action" value="<?= $isEdit ? 'edit' : 'new' ?>">
      <?php if ($isEdit && $id > 0) : ?>
        <input type="hidden" name="id" value="<?= $id ?>">
      <?php endif; ?>
      <label class="dg-field dg-field--wide">
        <span>Artikel suchen</span>
        <input type="search" name="article_q" value="<?= View::escape($articleQuery) ?>"
               placeholder="Nummer oder Bezeichnung"
               <?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
      <button type="submit" class="dg-button"<?= !$dbConnected ? ' disabled' : '' ?>>Suchen</button>
    </form>

    <?php if ($linkedArticle !== null) : ?>
      <p class="dg-field-hint">
        Aktuell verknüpft:
        <strong><?= View::escape((string) ($linkedArticle['label'] ?? '')) ?></strong>
        <?php if (!empty($linkedArticle['is_fixed_asset'])) : ?>
          · als Anlagevermögen im Stamm gekennzeichnet
        <?php else : ?>
          · im Stamm nicht als Anlagevermögen gekennzeichnet (Verknüpfung trotzdem möglich)
        <?php endif; ?>
      </p>
      <?php if ($canEdit && $dbConnected && $selectedArticleId > 0) : ?>
        <p class="dg-btn-row">
          <a class="dg-button dg-button--small"
             href="<?= View::escape($applyPrefillHref . $selectedArticleId . ($articleQuery !== '' ? '&article_q=' . rawurlencode($articleQuery) : '')) ?>">
            Vorschläge aus Artikel übernehmen
          </a>
        </p>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <form class="dg-form dg-panel" method="post" action="/app?page=buchhaltung-anlagenbuch-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <?php if ($isEdit) : ?>
      <input type="hidden" name="fixed_asset_id" value="<?= $id ?>">
      <input type="hidden" name="fixed_asset_save" value="1">
      <?php if ($sourceVoucherId > 0) : ?>
        <input type="hidden" name="source_voucher_id" value="<?= $sourceVoucherId ?>">
      <?php endif; ?>
    <?php else : ?>
      <input type="hidden" name="fixed_asset_create" value="1">
      <?php if ($sourceVoucherId > 0) : ?>
        <input type="hidden" name="source_voucher_id" value="<?= $sourceVoucherId ?>">
      <?php endif; ?>
    <?php endif; ?>

    <div class="dg-form-grid">
      <label class="dg-field dg-field--wide">
        <span>Artikel (optional)</span>
        <select name="article_id"<?= $disabled ? ' disabled' : '' ?>>
          <option value="">— keiner —</option>
          <?php
            $seenIds = [];
            foreach ($articleOptions as $opt) :
                $oid = (int) ($opt['id'] ?? 0);
                if ($oid < 1 || isset($seenIds[$oid])) {
                    continue;
                }
                $seenIds[$oid] = true;
                $optLabel = (string) ($opt['label'] ?? ('#' . $oid));
                if (!empty($opt['is_fixed_asset'])) {
                    $optLabel .= ' (Anlagevermögen)';
                }
          ?>
            <option value="<?= $oid ?>"<?= $selectedArticleId === $oid ? ' selected' : '' ?>>
              <?= View::escape($optLabel) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <span class="dg-field-hint">Auswahl speichern verknüpft den Stamm — ohne Abschreibungsbuchung.</span>
      </label>
      <label class="dg-field">
        <span>Anlagennummer *</span>
        <input type="text" name="asset_number" maxlength="32" required
               value="<?= View::escape((string) ($form['asset_number'] ?? '')) ?>"
               placeholder="z. B. AN-2026-001"
               <?= $disabled ? ' disabled' : '' ?>>
      </label>
      <label class="dg-field dg-field--wide">
        <span>Bezeichnung *</span>
        <input type="text" name="name" maxlength="255" required
               value="<?= View::escape((string) ($form['name'] ?? '')) ?>"
               placeholder="z. B. Notebook Buchhaltung"
               <?= $disabled ? ' disabled' : '' ?>>
      </label>
      <label class="dg-field">
        <span>Anschaffungsdatum *</span>
        <input type="date" name="acquisition_date" required
               value="<?= View::escape((string) ($form['acquisition_date'] ?? date('Y-m-d'))) ?>"
               <?= $disabled ? ' disabled' : '' ?>>
      </label>
      <label class="dg-field">
        <span>Anschaffungskosten netto (€) *</span>
        <input type="text" name="acquisition_cost_net" inputmode="decimal" required
               value="<?= View::escape(
                   isset($form['acquisition_cost_net'])
                       ? number_format((float) $form['acquisition_cost_net'], 2, ',', '')
                       : ''
               ) ?>"
               placeholder="0,00"
               <?= $disabled ? ' disabled' : '' ?>>
      </label>
      <label class="dg-field">
        <span>Nutzungsdauer (Jahre) *</span>
        <input type="number" name="useful_life_years" min="1" max="100" required
               value="<?= View::escape((string) ($form['useful_life_years'] ?? '3')) ?>"
               <?= $disabled ? ' disabled' : '' ?>>
      </label>
      <label class="dg-field">
        <span>Abschreibungsmethode *</span>
        <select name="afa_method" required<?= $disabled ? ' disabled' : '' ?>>
          <?php
            $selectedMethod = (string) ($form['afa_method'] ?? FixedAssetRepository::METHOD_LINEAR);
            foreach ($methodLabels as $methodKey => $methodLabel) :
          ?>
            <option value="<?= View::escape($methodKey) ?>"<?= $selectedMethod === $methodKey ? ' selected' : '' ?>>
              <?= View::escape($methodLabel) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <span class="dg-field-hint">GWG nur bis <?= View::escape(number_format(AfaCatalog::GWG_NETTO_LIMIT, 0, ',', '.')) ?> € netto.</span>
      </label>
      <label class="dg-field dg-field--wide">
        <span>AfA-Typ (optional)</span>
        <select name="afa_preset"<?= $disabled ? ' disabled' : '' ?>>
          <option value="">— keiner —</option>
          <?php
            $selectedPreset = (string) ($form['afa_preset'] ?? '');
            foreach ($presets as $preset) :
                $pid = (string) ($preset['id'] ?? '');
                if ($pid === '') {
                    continue;
                }
          ?>
            <option value="<?= View::escape($pid) ?>"<?= $selectedPreset === $pid ? ' selected' : '' ?>>
              <?= View::escape((string) ($preset['label'] ?? $pid)) ?>
              (<?= (int) ($preset['useful_life_years'] ?? 0) ?> J.)
            </option>
          <?php endforeach; ?>
        </select>
        <span class="dg-field-hint">Orientierung aus dem Anschaffungsrechner — ändert die Methode nicht automatisch.</span>
      </label>
      <label class="dg-field">
        <span>Bestandskonto *</span>
        <input type="text" name="asset_account" maxlength="16" required
               value="<?= View::escape((string) ($form['asset_account'] ?? '')) ?>"
               placeholder="z. B. 0320"
               <?= $disabled ? ' disabled' : '' ?>>
        <span class="dg-field-hint">Konto aus dem Kontenplan der Instanz (Bestand / Anlage).</span>
      </label>
      <label class="dg-field">
        <span>AfA-Aufwandskonto *</span>
        <input type="text" name="expense_account" maxlength="16" required
               value="<?= View::escape((string) ($form['expense_account'] ?? '')) ?>"
               placeholder="z. B. 6000"
               <?= $disabled ? ' disabled' : '' ?>>
        <span class="dg-field-hint">Aufwandskonto für spätere Abschreibungsbuchungen.</span>
      </label>
    </div>

    <div class="dg-form-actions">
      <?php if ($canEdit) : ?>
        <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>>
          <?= $isEdit ? 'Speichern' : 'Anlegen' ?>
        </button>
      <?php endif; ?>
      <a class="dg-button dg-button--ghost" href="/app?page=buchhaltung-anlagenbuch">Abbrechen</a>
    </div>
  </form>
</div>
