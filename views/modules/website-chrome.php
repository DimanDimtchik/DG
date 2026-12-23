<?php
/** @var array<string, string> $websiteChromeForm */
/** @var bool $canEdit */
/** @var bool $dbConnected */
/** @var array{type: string, message: string}|null $flash */
$form = $websiteChromeForm ?? WebsiteSettings::chromeDefaults();
$readOnly = !($canEdit ?? false);
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= WebsiteUiText::e('Kopf & Fuß') ?></h1>
    <p class="dg-lead"><?= WebsiteUiText::e('Texte der Kopf- und Fußzeile sowie optionale Skripte (z. B. Statistik) für die öffentliche Website.') ?></p>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= WebsiteUiText::e('Zum Speichern ist eine Datenbankverbindung erforderlich.') ?></div>
  <?php endif; ?>

  <form class="dg-form dg-panel" method="post" action="/app?page=website-chrome">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="website_chrome_save" value="1">

    <h2><?= WebsiteUiText::e('Kopfzeile') ?></h2>
    <div class="dg-form-grid">
      <label class="dg-field">
        <span><?= WebsiteUiText::e('Titel') ?></span>
        <input name="header_title" value="<?= View::escape((string) ($form['header_title'] ?? '')) ?>" placeholder="<?= WebsiteUiText::e('Firmenname') ?>"<?= $readOnly ? ' readonly' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'website-chrome';
      $helpFieldTab = '';
      $helpFieldName = 'header_title';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= WebsiteUiText::e('Unterzeile') ?></span>
        <input name="header_tagline" value="<?= View::escape((string) ($form['header_tagline'] ?? '')) ?>" placeholder="<?= WebsiteUiText::e('Kurzer Satz unter dem Titel') ?>"<?= $readOnly ? ' readonly' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'website-chrome';
      $helpFieldTab = '';
      $helpFieldName = 'header_tagline';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <h2><?= WebsiteUiText::e('Fußzeile') ?></h2>
    <label class="dg-field dg-field--wide">
      <span><?= WebsiteUiText::e('Text') ?></span>
      <textarea name="footer_text" rows="3" placeholder="<?= WebsiteUiText::e('z. B. © Firma · Impressum') ?>"<?= $readOnly ? ' readonly' : '' ?>><?= View::escape((string) ($form['footer_text'] ?? '')) ?></textarea>
    </label>
    <?php
    $helpFieldPage = 'website-chrome';
    $helpFieldTab = '';
    $helpFieldName = 'footer_text';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>

    <div class="dg-panel dg-panel--nested">
      <h2><?= WebsiteUiText::e('Google Analytics & Tag Manager') ?></h2>
      <p class="dg-field-hint"><?= WebsiteUiText::e('Werden nur geladen, wenn der Besucher im Cookie-Banner der Kategorie') ?><strong><?= WebsiteUiText::e('Statistik') ?></strong><?= WebsiteUiText::e('zustimmt. Bei Tag Manager und Analytics gleichzeitig wird nur der Tag Manager ausgegeben (GA dort konfigurieren).') ?></p>
      <div class="dg-form-grid">
        <label class="dg-field">
          <span><?= WebsiteUiText::e('Google Analytics 4 Mess-ID') ?></span>
          <input name="ga_measurement_id" value="<?= View::escape((string) ($form['ga_measurement_id'] ?? '')) ?>" placeholder="<?= WebsiteUiText::e('G-XXXXXXXX') ?>"<?= $readOnly ? ' readonly' : '' ?>>
          <small class="dg-field-hint"><?= WebsiteUiText::e('Format: G-… (ohne Tag Manager verwenden)') ?></small>
        </label>
        <?php
        $helpFieldPage = 'website-chrome';
        $helpFieldTab = '';
        $helpFieldName = 'ga_measurement_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= WebsiteUiText::e('Google Tag Manager Container-ID') ?></span>
          <input name="gtm_container_id" value="<?= View::escape((string) ($form['gtm_container_id'] ?? '')) ?>" placeholder="<?= WebsiteUiText::e('GTM-XXXXXXX') ?>"<?= $readOnly ? ' readonly' : '' ?>>
          <small class="dg-field-hint"><?= WebsiteUiText::e('Format: GTM-… — bevorzugt, wenn Sie Tags in GTM pflegen') ?></small>
        </label>
        <?php
        $helpFieldPage = 'website-chrome';
        $helpFieldTab = '';
        $helpFieldName = 'gtm_container_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>

    <div class="dg-panel dg-panel--nested">
      <h2><?= WebsiteUiText::e('Weitere Skripte') ?></h2>
      <p class="dg-field-hint">Freier Code (ohne Consent-Filter). Für Statistik bitte die Felder oben nutzen. Header = &lt;head&gt;, Footer = vor &lt;/body&gt;.</p>
      <label class="dg-field dg-field--wide">
        <span><?= WebsiteUiText::e('JavaScript im Header') ?></span>
        <textarea name="header_js" rows="6" class="dg-input--mono" spellcheck="false"<?= $readOnly ? ' readonly' : '' ?>><?= View::escape((string) ($form['header_js'] ?? '')) ?></textarea>
      </label>
      <?php
      $helpFieldPage = 'website-chrome';
      $helpFieldTab = '';
      $helpFieldName = 'header_js';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= WebsiteUiText::e('JavaScript im Footer') ?></span>
        <textarea name="footer_js" rows="6" class="dg-input--mono" spellcheck="false"<?= $readOnly ? ' readonly' : '' ?>><?= View::escape((string) ($form['footer_js'] ?? '')) ?></textarea>
      </label>
      <?php
      $helpFieldPage = 'website-chrome';
      $helpFieldTab = '';
      $helpFieldName = 'footer_js';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <?php if (!$readOnly) : ?>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= WebsiteUiText::e('Kopf & Fuß speichern') ?></button>
      </div>
    <?php endif; ?>
  </form>
</div>
