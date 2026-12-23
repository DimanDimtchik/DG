<?php
/**
 * Balken verschieben. Die neuen Tage werden erst nach Bestätigung gespeichert.
 *
 * @var array<string, mixed> $scheduleMove
 * @var string $scheduleMoveAction
 * @var string $scheduleMoveCancel
 * @var list<array{name: string, value: string}> $scheduleMoveHidden
 * @var callable $fmtDate
 */
$move = is_array($scheduleMove ?? null) ? $scheduleMove : [];
if ($move === []) {
    return;
}
$action = (string) ($scheduleMoveAction ?? '/app');
$cancel = (string) ($scheduleMoveCancel ?? '/app');
$hidden = is_array($scheduleMoveHidden ?? null) ? $scheduleMoveHidden : [];
$fmt = is_callable($fmtDate ?? null)
    ? $fmtDate
    : static function (string $iso): string {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) !== 1) {
            return $iso !== '' ? $iso : '—';
        }

        return $m[3] . '.' . $m[2] . '.' . $m[1];
    };
$jobId = (int) ($move['job_id'] ?? 0);
$kind = (string) ($move['kind'] ?? 'job');
$stepId = (int) ($move['step_id'] ?? 0);
$endLabel = (string) ($move['end_label'] ?? OrderUiText::shown('Frist'));
$endName = $kind === 'step' ? 'ende' : 'frist';
$preview = is_array($move['preview'] ?? null) ? $move['preview'] : null;
$showConfirm = !empty($move['show_confirm']) && is_array($preview);
$error = trim((string) ($move['error'] ?? ''));
$marker = !empty($move['marker']);
?>
<section class="dg-panel">
  <h2 class="dg-subsection-title"><?= OrderUiText::e('Balken verschieben') ?></h2>
  <p class="dg-field-hint"><?= OrderUiText::e('Die neuen Tage gelten erst nach der Bestätigung. Das Lieferdatum am Beleg bleibt. Der Zeitplan bucht nicht.') ?></p>
  <dl class="dg-dl">
    <dt><?= OrderUiText::e('Bezeichnung') ?></dt>
    <dd><?= View::escape((string) ($move['label'] ?? '')) ?></dd>
    <dt><?= OrderUiText::e('Bisheriger Beginn') ?></dt>
    <dd><?= View::escape($fmt((string) ($move['from_start'] ?? ''))) ?></dd>
    <dt><?= OrderUiText::e('Bisherige') ?> <?= View::escape(OrderUiText::shown($endLabel)) ?></dt>
    <dd><?= View::escape($fmt((string) ($move['from_end'] ?? ''))) ?></dd>
  </dl>
  <?php if ($marker) : ?>
    <p class="dg-field-hint"><?= View::escape(OrderUiText::message('Die Marke hat keinen Beginn. Die Bestätigung setzt Beginn und ' . $endLabel . '.')) ?></p>
  <?php endif; ?>
  <?php if ($error !== '') : ?>
    <div class="dg-flash dg-flash--warning"><?= View::escape(OrderUiText::message($error)) ?></div>
  <?php endif; ?>

  <?php if ($showConfirm && is_array($preview)) : ?>
    <dl class="dg-dl">
      <dt><?= OrderUiText::e('Neuer Beginn') ?></dt>
      <dd><?= View::escape($fmt((string) ($preview['to_start'] ?? ''))) ?></dd>
      <dt><?= OrderUiText::e('Neue') ?> <?= View::escape(OrderUiText::shown($endLabel)) ?></dt>
      <dd><?= View::escape($fmt((string) ($preview['to_end'] ?? ''))) ?></dd>
    </dl>
    <?php if (trim((string) ($preview['absence_hint'] ?? '')) !== '') : ?>
      <p class="dg-field-hint dg-field-hint--warn"><?= View::escape(OrderUiText::message((string) $preview['absence_hint'])) ?></p>
    <?php endif; ?>
    <form class="dg-form" method="post" action="<?= View::escape($action) ?>">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="id" value="<?= $jobId ?>">
      <input type="hidden" name="kind" value="<?= View::escape($kind) ?>">
      <?php if ($kind === 'step') : ?>
        <input type="hidden" name="step_id" value="<?= $stepId ?>">
      <?php endif; ?>
      <input type="hidden" name="beginn" value="<?= View::escape((string) ($preview['to_start'] ?? '')) ?>">
      <input type="hidden" name="<?= View::escape($endName) ?>" value="<?= View::escape((string) ($preview['to_end'] ?? '')) ?>">
      <input type="hidden" name="schedule_move_confirmed" value="1">
      <input type="hidden" name="order_job_schedule_move_confirm" value="1">
      <?php foreach ($hidden as $field) : ?>
        <input type="hidden" name="<?= View::escape((string) ($field['name'] ?? '')) ?>" value="<?= View::escape((string) ($field['value'] ?? '')) ?>">
      <?php endforeach; ?>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Verschieben bestätigen') ?></button>
        <a class="dg-button" href="<?= View::escape($cancel) ?>"><?= OrderUiText::e('Abbrechen') ?></a>
      </div>
    </form>
  <?php else : ?>
    <form class="dg-form" method="post" action="<?= View::escape($action) ?>">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="id" value="<?= $jobId ?>">
      <input type="hidden" name="kind" value="<?= View::escape($kind) ?>">
      <?php if ($kind === 'step') : ?>
        <input type="hidden" name="step_id" value="<?= $stepId ?>">
      <?php endif; ?>
      <input type="hidden" name="order_job_schedule_move_preview" value="1">
      <?php foreach ($hidden as $field) : ?>
        <input type="hidden" name="<?= View::escape((string) ($field['name'] ?? '')) ?>" value="<?= View::escape((string) ($field['value'] ?? '')) ?>">
      <?php endforeach; ?>
      <div class="dg-form-grid">
        <label class="dg-field">
          <span><?= OrderUiText::e('Neuer Beginn') ?></span>
          <input type="date" name="beginn" value="<?= View::escape((string) ($move['posted_start'] ?? '')) ?>" required>
        </label>
        <?php
        $helpFieldPage = 'auftraege-zeitplan';
        $helpFieldTab = '';
        $helpFieldName = 'beginn';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= OrderUiText::e('Neue') ?> <?= View::escape(OrderUiText::shown($endLabel)) ?></span>
          <input type="date" name="<?= View::escape($endName) ?>" value="<?= View::escape((string) ($move['posted_end'] ?? '')) ?>" required>
        </label>
        <?php
        $helpFieldPage = 'auftraege-zeitplan';
        $helpFieldTab = '';
        $helpFieldName = 'frist';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <?php
        $helpFieldPage = 'auftraege-zeitplan';
        $helpFieldTab = '';
        $helpFieldName = 'ende';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <?php
        $helpFieldPage = 'auftraege-zeitplan';
        $helpFieldTab = '';
        $helpFieldName = 'step';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <p class="dg-field-hint"><?= OrderUiText::e('Zuerst die neuen Tage prüfen. Gespeichert wird erst nach der Bestätigung.') ?></p>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Neue Tage prüfen') ?></button>
        <a class="dg-button" href="<?= View::escape($cancel) ?>"><?= OrderUiText::e('Abbrechen') ?></a>
      </div>
    </form>
  <?php endif; ?>
</section>
