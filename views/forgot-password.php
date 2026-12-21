<?php
/** @var string|null $error */
/** @var string|null $success */
/** @var string $identifier */
$pageTitle = UiLocale::text('crm.forgot.title', 'Passwort vergessen') . ' – ' . App::config('crm_name');
?>
<!DOCTYPE html>
<html lang="<?= View::escape(UiLocale::htmlLang()) ?>">
<head>
<?php View::render('partials/head', compact('pageTitle')); ?>
</head>
<body class="dg-login-page">
  <div class="dg-login">
    <div class="dg-login__card">
      <div class="dg-login__brand">
        <img class="dg-login__logo <?= View::escape(AppearanceSettings::logoShapeClass()) ?>" src="<?= View::escape(AppearanceSettings::logoUrl()) ?>" alt="<?= View::escape(AppearanceSettings::logoAlt()) ?>">
        <div>
          <h1><?= View::escape(UiLocale::text('crm.forgot.title', 'Passwort vergessen')) ?></h1>
          <span><?= View::escape((string) App::config('crm_name')) ?></span>
        </div>
      </div>

      <?php if (!empty($error)) : ?>
        <div class="dg-login__error" role="alert"><?= View::escape($error) ?></div>
      <?php endif; ?>

      <?php if (!empty($success)) : ?>
        <div class="dg-login__success" role="status"><?= View::escape($success) ?></div>
      <?php endif; ?>

      <?php if (empty($success)) : ?>
        <p class="dg-login__hint"><?= View::escape(UiLocale::text('crm.forgot.hint', 'Geben Sie die E-Mail-Adresse oder den Benutzernamen Ihres Kontos ein. Sie erhalten einen Link zum Festlegen eines neuen Passworts.')) ?></p>

        <form method="post" action="/passwort-vergessen" class="dg-login__form">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <label>
            <span><?= View::escape(UiLocale::text('crm.forgot.identifier', 'E-Mail oder Benutzername')) ?></span>
            <input type="text" name="identifier" value="<?= View::escape($identifier) ?>" autocomplete="username" required autofocus>
          </label>
          <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.forgot.submit', 'Link senden')) ?></button>
        </form>
      <?php endif; ?>

      <p class="dg-login__footer"><a href="/login"><?= View::escape(UiLocale::text('crm.forgot.back', 'Zurück zur Anmeldung')) ?></a></p>
    </div>
  </div>
</body>
</html>
