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
 * @var array<string, mixed>|null $fixedAssetDisposalPreview
 * @var array<string, mixed> $fixedAssetDisposalForm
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
$disposalPreview = is_array($fixedAssetDisposalPreview ?? null) ? $fixedAssetDisposalPreview : null;
$disposalForm = is_array($fixedAssetDisposalForm ?? null) ? $fixedAssetDisposalForm : [];
$methodLabels = FixedAssetRepository::methodOptions();
$statusLabels = FixedAssetRepository::statusOptions();
$status = (string) ($form['status'] ?? FixedAssetRepository::STATUS_ACTIVE);
$isDisposed = $status === FixedAssetRepository::STATUS_DISPOSED;
$selectedArticleId = (int) ($form['article_id'] ?? 0);
$sourceVoucherId = (int) ($form['source_voucher_id'] ?? 0);
$disabled = !$dbConnected || !$canEdit || $isDisposed;
$fmtMoney = static fn (float $v): string => number_format($v, 2, ',', '.') . ' €';
$articleSearchAction = '/app?page=buchhaltung-anlagenbuch-form&action=' . ($isEdit ? 'edit' : 'new');
if ($isEdit && $id > 0) {
    $articleSearchAction .= '&id=' . $id;
}
$applyPrefillHref = $articleSearchAction . '&apply_article=1&article_id=';
$disposalDateValue = (string) ($disposalForm['disposal_date'] ?? date('Y-m-d'));
$saleProceedsValue = (string) ($disposalForm['sale_proceeds'] ?? '');
$proceedsAccountValue = (string) ($disposalForm['proceeds_account'] ?? '');
$pnlAccountValue = (string) ($disposalForm['pnl_account'] ?? ($form['expense_account'] ?? ''));
$disposalNoteValue = (string) ($disposalForm['disposal_note'] ?? '');
?>
<div class="dg-wrap dg-buchhaltung-anlagenbuch-form">
  <?php View::render('partials/flash', compact('flash')); ?>

  <a class="dg-button dg-button--back" href="/app?page=buchhaltung-anlagenbuch"><?= AccountingUiText::e('← Zurück zur Liste') ?></a>

  <header class="dg-page-header">
    <div>
      <h1 class="dg-page-title"><?= $isEdit ? 'Anlage bearbeiten' : 'Anlage anlegen' ?></h1>
      <p class="dg-lead">
        Stammdaten der Anlagenkarte.
        <?php if ($isDisposed) : ?>
          Diese Anlage ist abgegangen — Stammdaten und Abschreibung sind gesperrt.
        <?php else : ?>
          Speichern bucht nichts. Abschreibung und Abgang werden gesondert freigegeben.
        <?php endif; ?>
      </p>
    </div>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      Datenbank nicht verbunden.
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= AccountingUiText::e('Einstellungen → Datenbank') ?></a>
    </div>
  <?php endif; ?>

  <?php if ($sourceVoucherId > 0) : ?>
    <div class="dg-panel dg-panel--muted">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Herkunftsbeleg') ?></h2>
      <p class="dg-field-hint"><?= View::escape(FixedAssetService::voucherSuggestionNotice()) ?></p>
      <?php if ($sourceVoucher !== null) : ?>
        <dl class="dg-dl dg-dl--compact">
          <dt><?= AccountingUiText::e('Beleg') ?></dt>
          <dd><?= View::escape((string) ($sourceVoucher['label'] ?? ('#' . $sourceVoucherId))) ?></dd>
          <dt><?= AccountingUiText::e('Netto') ?></dt>
          <dd><?= View::escape($fmtMoney((float) ($sourceVoucher['net_amount'] ?? 0))) ?></dd>
        </dl>
      <?php else : ?>
        <p class="dg-field-hint">Beleg #<?= $sourceVoucherId ?></p>
      <?php endif; ?>
      <?php if (!$isEdit) : ?>
        <p class="dg-btn-row">
          <a class="dg-button dg-button--ghost" href="/app?page=buchhaltung-anlagenbuch"><?= AccountingUiText::e('Abbrechen ohne Anlegen') ?></a>
        </p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($isEdit) : ?>
    <div class="dg-panel dg-panel--muted">
      <dl class="dg-dl dg-dl--compact">
        <dt><?= AccountingUiText::e('Status') ?></dt>
        <dd>
          <span class="dg-badge <?= $status === FixedAssetRepository::STATUS_ACTIVE ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
            <?= View::escape($statusLabels[$status] ?? $status) ?>
          </span>
        </dd>
        <dt><?= AccountingUiText::e('Bisherige AfA (Cache)') ?></dt>
        <dd><?= View::escape($fmtMoney((float) ($form['accumulated_depreciation'] ?? 0))) ?></dd>
        <dt><?= AccountingUiText::e('Restbuchwert') ?></dt>
        <dd><?= View::escape($fmtMoney((float) ($form['book_value_net'] ?? 0))) ?></dd>
        <?php if ($isDisposed) : ?>
          <dt><?= AccountingUiText::e('Abgangsdatum') ?></dt>
          <dd><?= View::escape(View::formatDateDeLabel((string) ($form['disposed_at'] ?? ''))) ?></dd>
          <?php if (trim((string) ($form['disposal_note'] ?? '')) !== '') : ?>
            <dt><?= AccountingUiText::e('Abgangshinweis') ?></dt>
            <dd><?= View::escape((string) $form['disposal_note']) ?></dd>
          <?php endif; ?>
        <?php endif; ?>
      </dl>
      <?php if (!$isDisposed) : ?>
        <p class="dg-field-hint"><?= AccountingUiText::e('Abschreibung buchen Sie in der Anlagenliste. Abgang/Verkauf steht weiter unten.') ?></p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($isEdit && $id > 0 && !$isDisposed) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Abgang / Verkauf — Vorschau') ?></h2>
      <p class="dg-field-hint"><?= View::escape(FixedAssetDisposalPostingService::previewNotice()) ?></p>

      <form class="dg-form dg-ledger-filters" method="get" action="/app">
        <input type="hidden" name="page" value="buchhaltung-anlagenbuch-form">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="dispose_preview" value="1">
        <label class="dg-field">
          <span><?= AccountingUiText::e('Abgangsdatum *') ?></span>
          <?= View::dateInputDe('disposal_date', (string) $disposalDateValue, [
              'required' => true,
              'disabled' => !$dbConnected || !$canEdit,
          ]) ?>
        </label>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Verkaufserlös netto (€)') ?></span>
          <input type="text" name="sale_proceeds" inputmode="decimal"
                 value="<?= View::escape($saleProceedsValue) ?>"
                 placeholder="<?= AccountingUiText::e('0,00 — leer = Ausbuchung') ?>"
                 <?= !$dbConnected || !$canEdit ? ' disabled' : '' ?>>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-anlagenbuch-form';
          $helpFieldTab = '';
          $helpFieldName = 'sale_proceeds';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Erlös-Gegenkonto (Bank/Kasse)') ?></span>
          <input type="text" name="proceeds_account" maxlength="16"
                 value="<?= View::escape($proceedsAccountValue) ?>"
                 placeholder="<?= AccountingUiText::e('nur bei Verkaufserlös') ?>"
                 <?= !$dbConnected || !$canEdit ? ' disabled' : '' ?>>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-anlagenbuch-form';
          $helpFieldTab = '';
          $helpFieldName = 'proceeds_account';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('GuV-Konto (Restbuchwert/Differenz)') ?></span>
          <input type="text" name="pnl_account" maxlength="16"
                 value="<?= View::escape($pnlAccountValue) ?>"
                 placeholder="<?= AccountingUiText::e('z. B. Aufwandskonto der Karte') ?>"
                 <?= !$dbConnected || !$canEdit ? ' disabled' : '' ?>>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-anlagenbuch-form';
          $helpFieldTab = '';
          $helpFieldName = 'pnl_account';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Hinweis (optional)') ?></span>
          <input type="text" name="disposal_note" maxlength="500"
                 value="<?= View::escape($disposalNoteValue) ?>"
                 <?= !$dbConnected || !$canEdit ? ' disabled' : '' ?>>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-anlagenbuch-form';
          $helpFieldTab = '';
          $helpFieldName = 'disposal_note';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button"<?= !$dbConnected || !$canEdit ? ' disabled' : '' ?>><?= AccountingUiText::e('Vorschau laden') ?></button>
        </div>
      </form>

      <?php if ($disposalPreview !== null) : ?>
        <?php
          $dispCanPost = !empty($disposalPreview['can_post']);
          $dispYearClosed = !empty($disposalPreview['year_closed']);
          $dispReason = trim((string) ($disposalPreview['reason'] ?? ''));
          $dispLines = is_array($disposalPreview['lines'] ?? null) ? $disposalPreview['lines'] : [];
        ?>
        <?php if ($dispYearClosed) : ?>
          <div class="dg-flash dg-flash--warning">
            Geschäftsjahr <?= (int) ($disposalPreview['fiscal_year'] ?? 0) ?> ist abgeschlossen — Abgang gesperrt.
          </div>
        <?php endif; ?>
        <dl class="dg-dl dg-dl--compact">
          <dt><?= AccountingUiText::e('Restbuchwert') ?></dt>
          <dd><?= View::escape($fmtMoney((float) ($disposalPreview['book_value'] ?? 0))) ?></dd>
          <dt><?= AccountingUiText::e('Verkaufserlös') ?></dt>
          <dd><?= View::escape($fmtMoney((float) ($disposalPreview['sale_proceeds'] ?? 0))) ?></dd>
          <dt><?= AccountingUiText::e('Differenz GuV') ?></dt>
          <dd><?= View::escape($fmtMoney((float) ($disposalPreview['pnl_difference'] ?? 0))) ?></dd>
        </dl>
        <?php if ($dispReason !== '') : ?>
          <p class="dg-field-hint"><?= View::escape($dispReason) ?></p>
        <?php endif; ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= AccountingUiText::e('Konto') ?></th>
                <th><?= AccountingUiText::e('Gegenkonto') ?></th>
                <th><?= AccountingUiText::e('Seite') ?></th>
                <th class="dg-table__num"><?= AccountingUiText::e('Betrag') ?></th>
                <th><?= AccountingUiText::e('Text') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php if ($dispLines === []) : ?>
                <tr>
                  <td colspan="5" class="dg-table__empty">
                    Keine Journalzeilen (Restbuchwert und Erlös sind 0) — Abgang setzt nur den Status.
                  </td>
                </tr>
              <?php else : ?>
                <?php foreach ($dispLines as $line) : ?>
                  <tr>
                    <td><?= View::escape((string) ($line['account_number'] ?? '')) ?></td>
                    <td><?= View::escape((string) ($line['contra_account'] ?? '')) ?></td>
                    <td><?= View::escape((string) ($line['side'] ?? '') === 'credit' ? 'Haben' : 'Soll') ?></td>
                    <td class="dg-table__num"><?= View::escape($fmtMoney((float) ($line['amount'] ?? 0))) ?></td>
                    <td><?= View::escape((string) ($line['description'] ?? '')) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if ($canEdit && $dispCanPost) : ?>
          <form method="post" action="/app?page=buchhaltung-anlagenbuch-form" class="dg-form">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="fixed_asset_disposal_post" value="1">
            <input type="hidden" name="asset_id" value="<?= $id ?>">
            <input type="hidden" name="disposal_date" value="<?= View::escape((string) ($disposalPreview['disposal_date'] ?? $disposalDateValue)) ?>">
            <input type="hidden" name="sale_proceeds" value="<?= View::escape((string) ($disposalPreview['sale_proceeds'] ?? '0')) ?>">
            <input type="hidden" name="proceeds_account" value="<?= View::escape((string) ($disposalPreview['proceeds_account'] ?? '')) ?>">
            <input type="hidden" name="pnl_account" value="<?= View::escape((string) ($disposalPreview['pnl_account'] ?? '')) ?>">
            <input type="hidden" name="disposal_note" value="<?= View::escape((string) ($disposalPreview['disposal_note'] ?? '')) ?>">
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Abgang buchen') ?></button>
            </div>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <div class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('Artikel verknüpfen (optional)') ?></h2>
    <p class="dg-field-hint"><?= View::escape(FixedAssetService::articleLinkNotice()) ?></p>

    <form class="dg-form dg-ledger-filters" method="get" action="/app">
      <input type="hidden" name="page" value="buchhaltung-anlagenbuch-form">
      <input type="hidden" name="action" value="<?= $isEdit ? 'edit' : 'new' ?>">
      <?php if ($isEdit && $id > 0) : ?>
        <input type="hidden" name="id" value="<?= $id ?>">
      <?php endif; ?>
      <label class="dg-field dg-field--wide">
        <span><?= AccountingUiText::e('Artikel suchen') ?></span>
        <input type="search" name="article_q" value="<?= View::escape($articleQuery) ?>"
               placeholder="<?= AccountingUiText::e('Nummer oder Bezeichnung') ?>"
               <?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch-form';
        $helpFieldTab = '';
        $helpFieldName = 'article_q';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <button type="submit" class="dg-button"<?= !$dbConnected ? ' disabled' : '' ?>><?= AccountingUiText::e('Suchen') ?></button>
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
        <span><?= AccountingUiText::e('Artikel (optional)') ?></span>
        <select name="article_id"<?= $disabled ? ' disabled' : '' ?>>
          <option value=""><?= AccountingUiText::e('— keiner —') ?></option>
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
        <span class="dg-field-hint"><?= AccountingUiText::e('Auswahl speichern verknüpft den Stamm — ohne Abschreibungsbuchung.') ?></span>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch-form';
        $helpFieldTab = '';
        $helpFieldName = 'article_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Anlagennummer *') ?></span>
        <input type="text" name="asset_number" maxlength="32" required
               value="<?= View::escape((string) ($form['asset_number'] ?? '')) ?>"
               placeholder="z. B. AN-2026-001"
               <?= $disabled ? ' disabled' : '' ?>>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch-form';
        $helpFieldTab = '';
        $helpFieldName = 'asset_number';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field dg-field--wide">
        <span><?= AccountingUiText::e('Bezeichnung *') ?></span>
        <input type="text" name="name" maxlength="255" required
               value="<?= View::escape((string) ($form['name'] ?? '')) ?>"
               placeholder="z. B. Notebook Buchhaltung"
               <?= $disabled ? ' disabled' : '' ?>>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch-form';
        $helpFieldTab = '';
        $helpFieldName = 'name';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Anschaffungsdatum *') ?></span>
        <?= View::dateInputDe('acquisition_date', (string) ($form['acquisition_date'] ?? date('Y-m-d')), [
            'required' => true,
            'disabled' => $disabled,
        ]) ?>
      </label>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Anschaffungskosten netto (€) *') ?></span>
        <input type="text" name="acquisition_cost_net" inputmode="decimal" required
               value="<?= View::escape(
                   isset($form['acquisition_cost_net'])
                       ? number_format((float) $form['acquisition_cost_net'], 2, ',', '')
                       : ''
               ) ?>"
               placeholder="0,00"
               <?= $disabled ? ' disabled' : '' ?>>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch-form';
        $helpFieldTab = '';
        $helpFieldName = 'acquisition_cost_net';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Nutzungsdauer (Jahre) *') ?></span>
        <input type="number" name="useful_life_years" min="1" max="100" required
               value="<?= View::escape((string) ($form['useful_life_years'] ?? '3')) ?>"
               <?= $disabled ? ' disabled' : '' ?>>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch-form';
        $helpFieldTab = '';
        $helpFieldName = 'useful_life_years';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Abschreibungsmethode *') ?></span>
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
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch-form';
        $helpFieldTab = '';
        $helpFieldName = 'afa_method';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field dg-field--wide">
        <span><?= AccountingUiText::e('AfA-Typ (optional)') ?></span>
        <select name="afa_preset"<?= $disabled ? ' disabled' : '' ?>>
          <option value=""><?= AccountingUiText::e('— keiner —') ?></option>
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
        <span class="dg-field-hint"><?= AccountingUiText::e('Orientierung aus dem Anschaffungsrechner — ändert die Methode nicht automatisch.') ?></span>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch-form';
        $helpFieldTab = '';
        $helpFieldName = 'afa_preset';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Bestandskonto *') ?></span>
        <input type="text" name="asset_account" maxlength="16" required
               value="<?= View::escape((string) ($form['asset_account'] ?? '')) ?>"
               placeholder="z. B. 0320"
               <?= $disabled ? ' disabled' : '' ?>>
        <span class="dg-field-hint"><?= AccountingUiText::e('Konto aus dem Kontenplan der Instanz (Bestand / Anlage).') ?></span>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch-form';
        $helpFieldTab = '';
        $helpFieldName = 'asset_account';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('AfA-Aufwandskonto *') ?></span>
        <input type="text" name="expense_account" maxlength="16" required
               value="<?= View::escape((string) ($form['expense_account'] ?? '')) ?>"
               placeholder="z. B. 6000"
               <?= $disabled ? ' disabled' : '' ?>>
        <span class="dg-field-hint"><?= AccountingUiText::e('Aufwandskonto für spätere Abschreibungsbuchungen.') ?></span>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch-form';
        $helpFieldTab = '';
        $helpFieldName = 'expense_account';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
    </div>

    <div class="dg-form-actions">
      <?php if ($canEdit) : ?>
        <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>>
          <?= $isEdit ? 'Speichern' : 'Anlegen' ?>
        </button>
      <?php endif; ?>
      <a class="dg-button dg-button--ghost" href="/app?page=buchhaltung-anlagenbuch"><?= AccountingUiText::e('Abbrechen') ?></a>
    </div>
  </form>
</div>
