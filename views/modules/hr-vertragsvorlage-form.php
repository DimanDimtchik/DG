<?php
/**
 * @var array<string, mixed> $contractTemplate
 * @var list<array<string, mixed>> $contractBlocks
 * @var string|null $formError
 * @var array{type: string, message: string}|null $flash
 * @var bool $canEdit
 */
$contractTemplate = is_array($contractTemplate ?? null) ? $contractTemplate : [];
$contractBlocks = is_array($contractBlocks ?? null) ? $contractBlocks : [];
$canEdit = !empty($canEdit);
$statusLabels = ContractTemplateRepository::statusLabels();
$status = (string) ($contractTemplate['status'] ?? '');
$tid = (int) ($contractTemplate['id'] ?? 0);
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Vorlage bearbeiten') ?></h1>
      <p class="dg-lead">
        Kennung <?= View::escape((string) ($contractTemplate['code'] ?? '')) ?>
        · Status <?= View::escape($statusLabels[$status] ?? $status) ?>
        · Version <?= View::escape((string) ($contractTemplate['version'] ?? '')) ?>
        <?php
          $publishedAt = trim((string) ($contractTemplate['published_at'] ?? ''));
          if ($publishedAt !== '') :
        ?>
          · Freigegeben <?= View::escape(View::formatDateTimeLabel($publishedAt)) ?>
        <?php endif; ?>
      </p>
    </div>
    <div class="dg-page-header__actions">
      <?php if ($tid > 0) : ?>
        <a
          class="dg-button"
          href="/app?page=hr-vertragsvorlage-form&amp;id=<?= $tid ?>&amp;preview=1"
          target="_blank"
          rel="noopener"
        ><?= HrUiText::e('Vorschau (gespeichert)') ?></a>
      <?php endif; ?>
      <a class="dg-button" href="/app?page=hr-vertragsvorlagen"><?= HrUiText::e('Zur Liste') ?></a>
    </div>
  </header>

  <?php if (!empty($formError)) : ?>
    <div class="dg-flash dg-flash--error"><?= View::escape((string) $formError) ?></div>
  <?php endif; ?>

  <p class="dg-field-hint">
    Platzhalter wie <code>{{employee_name}}</code> oder <code>{{clause_salary}}</code> nicht entfernen —
    sie werden beim PDF-Erzeugen befüllt. HTML: Absätze, Listen, Fett/Kursiv.
    Speichern erzeugt einen Entwurf; Freigabe setzt eine neue Versionsnummer und protokolliert den Stand.
    Neue PDFs nutzen nur den freigegebenen Stand.
  </p>

  <form class="dg-form dg-panel" method="post" action="/app?page=hr-vertragsvorlage-form&amp;id=<?= $tid ?>">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="id" value="<?= $tid ?>">

    <div class="dg-form-grid">
      <label class="dg-field dg-field--wide">
        <span><?= HrUiText::e('Titel') ?></span>
        <input type="text" name="title" value="<?= View::escape((string) ($contractTemplate['title'] ?? '')) ?>" required maxlength="255"<?= $canEdit ? '' : ' disabled' ?>>
      </label>
      <?php
      $helpFieldPage = 'hr-vertragsvorlage-form';
      $helpFieldTab = '';
      $helpFieldName = 'title';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= HrUiText::e('Interne Notiz') ?></span>
        <textarea name="notes" rows="2" maxlength="5000"<?= $canEdit ? '' : ' disabled' ?>><?= View::escape((string) ($contractTemplate['notes'] ?? '')) ?></textarea>
      </label>
      <?php
      $helpFieldPage = 'hr-vertragsvorlage-form';
      $helpFieldTab = '';
      $helpFieldName = 'notes';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <h2 class="dg-subsection-title"><?= HrUiText::e('Bausteine') ?></h2>
    <div class="dg-stack">
      <?php foreach ($contractBlocks as $i => $block) : ?>
        <?php
          $bid = (int) ($block['id'] ?? 0);
          $enabled = (int) ($block['enabled'] ?? 1) === 1;
          $isAnnex = (int) ($block['is_annex'] ?? 0) === 1;
        ?>
        <div class="dg-panel">
          <input type="hidden" name="blocks[<?= (int) $i ?>][id]" value="<?= $bid ?>">
          <input type="hidden" name="blocks[<?= (int) $i ?>][sort_order]" value="<?= (int) $i ?>">
          <div class="dg-form-grid">
            <label class="dg-field dg-field--wide">
              <span>
                <?= View::escape((string) ($block['title'] ?? 'Abschnitt')) ?>
                <?php if ($isAnnex) : ?> · Anlage<?php endif; ?>
                · <span class="dg-muted"><?= View::escape((string) ($block['block_key'] ?? '')) ?></span>
              </span>
              <input type="text" name="blocks[<?= (int) $i ?>][title]" value="<?= View::escape((string) ($block['title'] ?? '')) ?>" maxlength="255"<?= $canEdit ? '' : ' disabled' ?>>
            </label>
            <?php
            $helpFieldPage = 'hr-vertragsvorlage-form';
            $helpFieldTab = '';
            $helpFieldName = 'blocks[][title]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field dg-field--checkbox">
              <span>
                <input type="checkbox" name="blocks[<?= (int) $i ?>][enabled]" value="1"<?= $enabled ? ' checked' : '' ?><?= $canEdit ? '' : ' disabled' ?>>
                <?= HrUiText::e('Aktiv') ?>
              </span>
            </label>
            <?php
            $helpFieldPage = 'hr-vertragsvorlage-form';
            $helpFieldTab = '';
            $helpFieldName = 'blocks[][enabled]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field dg-field--wide">
              <span><?= HrUiText::e('Text (HTML)') ?></span>
              <textarea name="blocks[<?= (int) $i ?>][body_html]" rows="8"<?= $canEdit ? '' : ' disabled' ?>><?= View::escape((string) ($block['body_html'] ?? '')) ?></textarea>
            </label>
            <?php
            $helpFieldPage = 'hr-vertragsvorlage-form';
            $helpFieldTab = '';
            $helpFieldName = 'blocks[][body_html]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($canEdit) : ?>
      <div class="dg-form-actions">
        <button type="submit" name="contract_template_save" value="1" class="dg-button dg-button--primary"><?= HrUiText::e('Als Entwurf speichern') ?></button>
        <button type="submit" name="contract_template_preview" value="1" class="dg-button" formtarget="_blank"><?= HrUiText::e('Vorschau-PDF') ?></button>
        <a class="dg-button" href="/app?page=hr-vertragsvorlagen"><?= HrUiText::e('Abbrechen') ?></a>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($canEdit) : ?>
    <form
      class="dg-form dg-panel"
      method="post"
      action="/app?page=hr-vertragsvorlage-form&amp;id=<?= $tid ?>"
      onsubmit="return confirm('Vorlage freigeben? Es wird eine neue Version gesetzt und der Stand protokolliert.');"
    >
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="id" value="<?= $tid ?>">
      <input type="hidden" name="contract_template_publish" value="1">
      <p class="dg-lead">
        Freigabe macht den aktuellen Baustein-Stand zur gültigen Vorlage (neue Version).
        Offene Entwurfsänderungen bitte vorher speichern.
      </p>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Freigeben') ?></button>
      </div>
    </form>
  <?php endif; ?>
</div>
