<?php
/**
 * @var array<string, mixed> $giftVoucherForm
 * @var int|null $giftVoucherId
 * @var string $giftFormMode view|new
 * @var list<array<string, mixed>> $giftFlyerTemplates
 * @var array<string, mixed>|null $giftFlyerTemplate
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$form = $giftVoucherForm ?? [];
$mode = $giftFormMode ?? 'new';
$isView = $mode === 'view';
$id = (int) ($giftVoucherId ?? 0);
$typeLabels = GiftVoucherRepository::typeOptions();
$templates = $giftFlyerTemplates ?? [];
$selectedTpl = $giftFlyerTemplate ?? null;
$occasionLabels = FlyerService::occasionLabels();
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <a class="dg-button dg-button--back" href="/app?page=gutscheine"><?= AccountingUiText::e('← Zurück') ?></a>

  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= $isView ? 'Gutschein' : 'Gutschein ausstellen' ?></h1>
    <p class="dg-lead"><?= AccountingUiText::e('Mehrzweckgutschein — beim Verkauf fällt noch keine USt an. Optional mit Flyer-Formular (Nummer wird mitgedruckt).') ?></p>
  </header>

  <?php if ($isView) : ?>
    <div class="dg-panel">
      <dl class="dg-dl">
        <dt><?= AccountingUiText::e('Code') ?></dt><dd><strong><?= View::escape((string) ($form['code'] ?? '')) ?></strong></dd>
        <dt><?= AccountingUiText::e('Typ') ?></dt><dd><?= View::escape($typeLabels[(string) ($form['voucher_type'] ?? '')] ?? '') ?></dd>
        <dt><?= AccountingUiText::e('Betrag') ?></dt><dd><?= View::escape(number_format((float) ($form['face_value_gross'] ?? $form['amount'] ?? 0), 2, ',', '.')) ?> €</dd>
        <dt><?= AccountingUiText::e('Restwert') ?></dt><dd><?= View::escape(number_format((float) ($form['remaining_gross'] ?? $form['remaining'] ?? 0), 2, ',', '.')) ?> €</dd>
        <dt><?= AccountingUiText::e('Gültig bis') ?></dt>
        <dd>
          <?= View::escape(View::formatDateDeLabel((string) ($form['valid_until'] ?? ''))) ?>
        </dd>
        <dt><?= AccountingUiText::e('Titel') ?></dt><dd><?= View::escape((string) ($form['title'] ?? '—')) ?></dd>
        <dt><?= AccountingUiText::e('Hinweise') ?></dt>
        <dd class="dg-field-hint"><?= View::escape(GiftVoucherLegal::customerFacingNotes((string) ($form['valid_until'] ?? GiftVoucherLegal::defaultValidUntil()))) ?></dd>
        <dt><?= AccountingUiText::e('Flyer') ?></dt>
        <dd>
          <?php if (is_array($selectedTpl)) : ?>
            <?= View::escape((string) ($selectedTpl['title'] ?? '')) ?>
            <?php
              $occ = (string) ($selectedTpl['occasion'] ?? '');
              $occLabel = $occasionLabels[$occ] ?? $occ;
            ?>
            <?php if ($occLabel !== '') : ?>
              <span class="dg-muted">(<?= View::escape($occLabel) ?>)</span>
            <?php endif; ?>
          <?php else : ?>
            —
          <?php endif; ?>
        </dd>
        <dt><?= AccountingUiText::e('Notiz') ?></dt><dd><?= nl2br(View::escape((string) ($form['notes'] ?? '—'))) ?></dd>
      </dl>
      <p class="dg-btn-row">
        <a class="dg-button dg-button--primary" href="/app?page=website-gutschein-flyer&amp;id=<?= $id ?>"><?= AccountingUiText::e('Flyer mit Nummer drucken') ?></a>
        <?php if (is_array($selectedTpl)) : ?>
          <a class="dg-button" href="/app?page=gutscheine-flyer-vorlagen&amp;action=edit&amp;id=<?= (int) ($selectedTpl['id'] ?? 0) ?>"><?= AccountingUiText::e('Vorlage') ?></a>
        <?php endif; ?>
        <?php if ($canEdit && (string) ($form['status'] ?? '') === 'active' && (float) ($form['remaining_gross'] ?? $form['remaining'] ?? 0) >= (float) ($form['face_value_gross'] ?? $form['amount'] ?? 0) - 0.001) : ?>
          <form method="post" action="/app?page=gutscheine-form" class="dg-inline-form">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="gift_voucher_id" value="<?= $id ?>">
            <button type="submit" name="gift_cancel" value="1" class="dg-button dg-button--danger"><?= AccountingUiText::e('Stornieren') ?></button>
          </form>
        <?php endif; ?>
      </p>
      <p class="dg-field-hint"><?= AccountingUiText::e('Kunde kann Rechnung') ?> <em>oder</em> <?= AccountingUiText::e('diesen Flyer vorlegen — die Gutscheinnummer steht auf dem Druck.') ?></p>
    </div>
  <?php else : ?>
    <form class="dg-form dg-panel" method="post" action="/app?page=gutscheine-form">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <div class="dg-form-grid">
        <label class="dg-field">
          <span><?= AccountingUiText::e('Betrag (€) *') ?></span>
          <input type="text" name="amount" inputmode="decimal" required placeholder="50,00"<?= !$dbConnected ? ' disabled' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'gutscheine-form';
        $helpFieldTab = '';
        $helpFieldName = 'amount';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <?php $autoValidUntil = GiftVoucherLegal::defaultValidUntil(); ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Gültig bis') ?></span>
          <?= View::dateInputDe('valid_until', (string) $autoValidUntil, ['disabled' => !$dbConnected]) ?>
          <span class="dg-field-hint">Automatisch nach §§&nbsp;195, 199 BGB: drei Jahre ab Schluss des Ausstellungsjahres (heute → <?= View::escape(GiftVoucherLegal::formatValidUntilDisplay($autoValidUntil)) ?>).</span>
        </label>
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Titel') ?></span>
          <input type="text" name="title" maxlength="255" placeholder="<?= AccountingUiText::e('Geschenk-Gutschein') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'gutscheine-form';
        $helpFieldTab = '';
        $helpFieldName = 'title';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Flyer-Vorlage') ?></span>
          <select name="flyer_template_id"<?= !$dbConnected || $templates === [] ? ' disabled' : '' ?>>
            <?php
              $defaultId = FlyerService::defaultGiftTemplateId();
              foreach ($templates as $tpl) :
                $tid = (int) ($tpl['id'] ?? 0);
                $occ = (string) ($tpl['occasion'] ?? '');
                $occLabel = $occasionLabels[$occ] ?? '';
            ?>
              <option value="<?= $tid ?>"<?= $tid === $defaultId ? ' selected' : '' ?>>
                <?= View::escape((string) ($tpl['title'] ?? '')) ?>
                <?php if ($occLabel !== '') : ?> — <?= View::escape($occLabel) ?><?php endif; ?>
              </option>
            <?php endforeach; ?>
          </select>
          <span class="dg-field-hint"><?= AccountingUiText::e('Formular-Flyer (nicht der Terminkalender-QR). Beim Druck erscheint die neu vergebene Gutscheinnummer.') ?> <a href="/app?page=gutscheine-flyer-vorlagen"><?= AccountingUiText::e('Vorlagen bearbeiten') ?></a></span>
        </label>
        <?php
        $helpFieldPage = 'gutscheine-form';
        $helpFieldTab = '';
        $helpFieldName = 'flyer_template_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Notiz') ?></span>
          <textarea name="notes" rows="2"<?= !$dbConnected ? ' disabled' : '' ?>></textarea>
        </label>
        <?php
        $helpFieldPage = 'gutscheine-form';
        $helpFieldTab = '';
        $helpFieldName = 'notes';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <p class="dg-field-hint"><?= AccountingUiText::e('Typ: Geschenkverkauf (Manuell). Für Entschuldigungen bitte aus der Reklamation ausstellen.') ?></p>
      <div class="dg-form-actions">
        <button type="submit" name="gift_create" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= AccountingUiText::e('Ausstellen') ?></button>
      </div>
    </form>
  <?php endif; ?>
</div>
