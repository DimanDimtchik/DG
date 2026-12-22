  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= View::escape($pageTitle) ?></title>
  <?php if (AppearanceSettings::hasFavicon()) : ?>
    <?php if (AppearanceSettings::faviconIsSvg()) : ?>
      <link rel="icon" href="/app/favicon" type="image/svg+xml">
    <?php endif; ?>
    <link rel="icon" href="/app/favicon?size=32" type="image/png" sizes="32x32">
    <link rel="icon" href="/app/favicon?size=16" type="image/png" sizes="16x16">
    <link rel="apple-touch-icon" href="/app/favicon?size=48">
  <?php endif; ?>
  <?php
    $googleFontsHref = AppearanceSettings::googleFontsHref();
    $uiFontFamily = AppearanceSettings::uiFontFamily();
  ?>
  <?php if ($googleFontsHref !== null) : ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="<?= View::escape($googleFontsHref) ?>">
  <?php endif; ?>
  <link rel="stylesheet" href="<?= View::escape(Asset::crmStylesheetUrl()) ?>">
  <style>:root { --dg-font: <?= htmlspecialchars($uiFontFamily, ENT_QUOTES, 'UTF-8') ?>; <?= CrmFrontendTheme::rootDeclarations() ?> }</style>
  <script>
    window.dgUiText = {
      passwordShow: <?= json_encode(View::text('crm.password.show', 'Passwort anzeigen'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>,
      passwordHide: <?= json_encode(View::text('crm.password.hide', 'Passwort verbergen'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>
    };
    window.dgScriptMap = <?= json_encode(ScriptUiText::jsMap(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
  </script>
  <script src="<?= View::escape(Asset::url('/assets/js/ui-script-text.js')) ?>"></script>
  <script src="<?= View::escape(Asset::url('/assets/js/password-reveal.js')) ?>" defer></script>
  <script src="<?= View::escape(Asset::url('/assets/js/date-de.js')) ?>"></script>
  <script src="<?= View::escape(Asset::url('/assets/js/ui-locale.js')) ?>" defer></script>
  <script src="<?= View::escape(Asset::url('/assets/js/ui-translate-guard.js')) ?>" defer></script>
