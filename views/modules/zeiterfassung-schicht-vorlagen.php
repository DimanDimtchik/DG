<?php
/**
 * @var list<array<string, mixed>> $timeShiftTemplates
 * @var array<string, mixed>|null $timeShiftTemplateEdit
 * @var array{type: string, message: string}|null $flash
 */
$templates = is_array($timeShiftTemplates ?? null) ? $timeShiftTemplates : [];
$edit = is_array($timeShiftTemplateEdit ?? null) ? $timeShiftTemplateEdit : null;
$editId = (int) ($edit['id'] ?? 0);
?>
<div class="dg-wrap dg-zeiterfassung-schicht-vorlagen">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Schicht-Vorlagen') ?></h1>
      <p class="dg-lead">Früh/Spät/Nacht oder frei; die Zuordnung folgt im Schichtplan</p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="/app?page=zeiterfassung-schichten"><?= HrUiText::e('Schichtplan') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-team"><?= HrUiText::e('Team heute') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-konto"><?= HrUiText::e('Korrektur / Konto') ?></a>
    </div>
  </header>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= $editId > 0 ? HrUiText::e('Vorlage bearbeiten') : HrUiText::e('Neue Vorlage') ?></h2>
    <form method="post" action="/app?page=zeiterfassung-schicht-vorlagen" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="shift_template_action" value="save">
      <?php if ($editId > 0) : ?>
        <input type="hidden" name="id" value="<?= $editId ?>">
      <?php endif; ?>
      <label class="dg-field">
        <span class="dg-field-label"><?= HrUiText::e('Name') ?></span>
        <input type="text" name="name" required maxlength="80"
               value="<?= View::escape((string) ($edit['name'] ?? '')) ?>"
               placeholder="<?= HrUiText::e('z. B. Früh') ?>">
      </label>
      <?php
      $helpFieldPage = 'zeiterfassung-schicht-vorlagen';
      $helpFieldTab = '';
      $helpFieldName = 'name';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span class="dg-field-label"><?= HrUiText::e('Start') ?></span>
        <input type="time" name="start_time" required
               value="<?= View::escape((string) ($edit['start_time_hm'] ?? '06:00')) ?>">
      </label>
      <?php
      $helpFieldPage = 'zeiterfassung-schicht-vorlagen';
      $helpFieldTab = '';
      $helpFieldName = 'start_time';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span class="dg-field-label"><?= HrUiText::e('Ende') ?></span>
        <input type="time" name="end_time" required
               value="<?= View::escape((string) ($edit['end_time_hm'] ?? '14:00')) ?>">
      </label>
      <?php
      $helpFieldPage = 'zeiterfassung-schicht-vorlagen';
      $helpFieldTab = '';
      $helpFieldName = 'end_time';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span class="dg-field-label"><?= HrUiText::e('Sortierung') ?></span>
        <input type="number" name="sort_order" step="1"
               value="<?= (int) ($edit['sort_order'] ?? 0) ?>">
      </label>
      <?php
      $helpFieldPage = 'zeiterfassung-schicht-vorlagen';
      $helpFieldTab = '';
      $helpFieldName = 'sort_order';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--checkbox">
        <input type="checkbox" name="active" value="1"<?= ($edit === null || !empty($edit['active'])) ? ' checked' : '' ?>>
        <?= HrUiText::e('Aktiv') ?>
      </label>
      <?php
      $helpFieldPage = 'zeiterfassung-schicht-vorlagen';
      $helpFieldTab = '';
      $helpFieldName = 'active';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <p class="dg-field-hint">Ende ≤ Start = Nacht über Mitternacht (Soll-Dauer = Rest + Ende).</p>
      <button type="submit" class="dg-button dg-button--primary"><?= $editId > 0 ? HrUiText::e('Speichern') : HrUiText::e('Anlegen') ?></button>
      <?php if ($editId > 0) : ?>
        <a class="dg-button" href="/app?page=zeiterfassung-schicht-vorlagen"><?= HrUiText::e('Abbrechen') ?></a>
      <?php endif; ?>
    </form>
  </section>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= HrUiText::e('Vorlagen') ?></h2>
    <?php if ($templates === []) : ?>
      <p class="dg-muted"><?= HrUiText::e('Noch keine Vorlagen (Migration 091 prüfen).') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= HrUiText::e('Name') ?></th>
              <th><?= HrUiText::e('Zeit') ?></th>
              <th class="dg-table__num"><?= HrUiText::e('Dauer') ?></th>
              <th><?= HrUiText::e('Status') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($templates as $tpl) : ?>
              <tr>
                <td><?= View::escape((string) ($tpl['name'] ?? '')) ?></td>
                <td>
                  <?= View::escape((string) ($tpl['start_time_hm'] ?? '')) ?>
                  –
                  <?= View::escape((string) ($tpl['end_time_hm'] ?? '')) ?>
                  <?= !empty($tpl['overnight']) ? ' <span class="dg-muted">(Nacht)</span>' : '' ?>
                </td>
                <td class="dg-table__num"><?= View::escape((string) ($tpl['duration_display'] ?? '')) ?> h</td>
                <td><?= !empty($tpl['active']) ? 'aktiv' : 'inaktiv' ?></td>
                <td>
                  <a class="dg-button dg-button--small" href="/app?page=zeiterfassung-schicht-vorlagen&amp;id=<?= (int) ($tpl['id'] ?? 0) ?>"><?= HrUiText::e('Bearbeiten') ?></a>
                  <form method="post" action="/app?page=zeiterfassung-schicht-vorlagen" style="display:inline">
                    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                    <input type="hidden" name="shift_template_action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int) ($tpl['id'] ?? 0) ?>">
                    <input type="hidden" name="active" value="<?= !empty($tpl['active']) ? '0' : '1' ?>">
                    <button type="submit" class="dg-button dg-button--small"><?= !empty($tpl['active']) ? HrUiText::e('Deaktivieren') : HrUiText::e('Aktivieren') ?></button>
                  </form>
                  <form method="post" action="/app?page=zeiterfassung-schicht-vorlagen" style="display:inline"
                        onsubmit="return confirm('Vorlage wirklich löschen?');">
                    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                    <input type="hidden" name="shift_template_action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) ($tpl['id'] ?? 0) ?>">
                    <button type="submit" class="dg-button dg-button--small dg-button--danger"><?= HrUiText::e('Löschen') ?></button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
