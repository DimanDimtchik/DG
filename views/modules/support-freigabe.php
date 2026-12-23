<?php
/** @var array<string, mixed>|null $supportGrant */
/** @var bool $canEdit */
/** @var bool $dbConnected */
/** @var array{type: string, message: string}|null $flash */
/** @var string|null $supportTokenOnce */
$grant = $supportGrant ?? null;
$active = is_array($grant);
$tokenOnce = $supportTokenOnce ?? null;
$readOnly = !($canEdit ?? false);
$hoursDefault = SupportAccessService::DEFAULT_HOURS;
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= KdvUiText::e('Support-Freigabe') ?></h1>
    <p class="dg-lead">
      <?= KdvUiText::e('Geben Sie Ganz Soft zeitlich begrenzt Zugang zu diesem CRM und optional Ihren Bildschirm (nur Zuschauen). Sie können die Freigabe jederzeit beenden.') ?>
    </p>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= KdvUiText::e('Datenbankverbindung erforderlich.') ?></div>
  <?php endif; ?>

  <?php if ($tokenOnce) : ?>
    <div class="dg-flash dg-flash--success">
      <?= KdvUiText::e('Freigabe gestartet. Der Support kann die Session jetzt über den KDV-Hub öffnen.') ?>
    </div>
  <?php endif; ?>

  <?php if ($active) : ?>
    <section class="dg-panel">
      <h2><?= KdvUiText::e('Freigabe aktiv') ?></h2>
      <p>
        <?= KdvUiText::e('Läuft noch ca.') ?> <strong><?= View::escape(SupportAccessService::remainingLabel($grant)) ?></strong>
        (<?= KdvUiText::e('bis') ?> <?= View::escape(View::formatDateTimeLabel((string) $grant['expires_at'])) ?> <?= KdvUiText::e('Uhr).') ?>
      </p>
      <p class="dg-muted"><?= KdvUiText::e('Bildschirmfreigabe:') ?> <?= !empty($grant['screen_share_enabled']) ? KdvUiText::shown('erlaubt') : KdvUiText::shown('aus') ?></p>

      <?php if (!empty($grant['screen_share_enabled']) && !$readOnly) : ?>
        <div class="dg-panel dg-panel--nested" id="dg-support-share">
          <h3><?= KdvUiText::e('Bildschirm für Support freigeben') ?></h3>
          <p class="dg-field-hint">
            <?= KdvUiText::e('Der Support sieht Ihren Bildschirm und Mauszeiger. Die Steuerung bleibt bei Ihnen. Der Browser fragt Sie um Erlaubnis.') ?>
          </p>
          <video id="dg-support-local-preview" class="dg-support-video" playsinline muted autoplay hidden></video>
          <div class="dg-form-actions">
            <button type="button" class="dg-button dg-button--primary" id="dg-support-share-start"><?= KdvUiText::e('Bildschirm teilen') ?></button>
            <button type="button" class="dg-button" id="dg-support-share-stop" hidden><?= KdvUiText::e('Teilen beenden') ?></button>
          </div>
          <p class="dg-muted" id="dg-support-share-status"></p>
        </div>
      <?php endif; ?>

      <?php if (!$readOnly) : ?>
        <form method="post" action="/app?page=support-freigabe" class="dg-form-actions dg-mt-4">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="support_access_stop" value="1">
          <button type="submit" class="dg-button dg-button--danger"><?= KdvUiText::e('Freigabe jetzt beenden') ?></button>
        </form>
      <?php endif; ?>
    </section>
  <?php else : ?>
    <section class="dg-panel">
      <h2><?= KdvUiText::e('Neue Freigabe starten') ?></h2>
      <form class="dg-form" method="post" action="/app?page=support-freigabe">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="support_access_start" value="1">

        <label class="dg-field">
          <span><?= KdvUiText::e('Dauer') ?></span>
          <select name="duration_hours"<?= $readOnly ? ' disabled' : '' ?>>
            <?php foreach (SupportAccessService::DURATIONS as $h => $label) : ?>
              <option value="<?= (int) $h ?>"<?= (int) $h === $hoursDefault ? ' selected' : '' ?>>
                <?= View::escape(KdvUiText::shown($label)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'support-freigabe';
        $helpFieldTab = '';
        $helpFieldName = 'duration_hours';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>

        <label class="dg-field dg-field--checkbox">
          <span>
            <input type="checkbox" name="screen_share" value="1" checked<?= $readOnly ? ' disabled' : '' ?>>
            <?= KdvUiText::e('Bildschirm-Zuschauen erlauben (Support sieht Bildschirm + Maus, steuert nicht)') ?>
          </span>
        </label>
        <?php
        $helpFieldPage = 'support-freigabe';
        $helpFieldTab = '';
        $helpFieldName = 'screen_share';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>

        <div class="dg-flash dg-flash--warning">
          <?= KdvUiText::e('Mit der Freigabe erlauben Sie Ganz Soft den Zugang zu diesem CRM für die gewählte Dauer. Sensible Daten können eingesehen werden. Beenden Sie die Freigabe, sobald der Support fertig ist.') ?>
        </div>

        <?php if (!$readOnly) : ?>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>>
              <?= KdvUiText::e('Support-Freigabe starten') ?>
            </button>
          </div>
        <?php endif; ?>
      </form>
    </section>
  <?php endif; ?>
</div>
<?php if ($active && !empty($grant['screen_share_enabled']) && !$readOnly) : ?>
<script>
window.DG_SUPPORT_SHARE = {
  csrf: <?= json_encode(Csrf::token(), JSON_UNESCAPED_UNICODE) ?>,
  role: 'customer',
  signalUrl: '/api/support/signal'
};
</script>
<script src="<?= View::escape(Asset::url('/assets/js/support-screen-share.js')) ?>"></script>
<?php endif; ?>
