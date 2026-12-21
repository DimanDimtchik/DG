<?php
/** @var string|null $error */
/** @var array<string, string>|null $form */
$pageTitle = UiLocale::text('crm.register.title', 'Registrieren') . ' – ' . App::config('crm_name');
$values = $form ?? ['username' => '', 'email' => '', 'display_name' => ''];
$crmName = (string) App::config('crm_name');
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
          <h1><?= View::escape(UiLocale::text('crm.register.heading', 'Kundenkonto')) ?></h1>
          <span><?= View::escape(UiLocale::tf('crm.register.subtitle', ['name' => $crmName], 'Registrierung für ' . $crmName)) ?></span>
        </div>
      </div>

      <?php if (!empty($error)) : ?>
        <div class="dg-login__error" role="alert"><?= View::escape($error) ?></div>
      <?php endif; ?>

      <form method="post" action="/register" class="dg-login__form">
        <label>
          <span><?= View::escape(UiLocale::text('crm.profile.username', 'Benutzername')) ?></span>
          <input type="text" name="username" value="<?= View::escape($values['username']) ?>" autocomplete="username" required autofocus>
        </label>
        <label>
          <span><?= View::escape(UiLocale::text('crm.profile.display_name', 'Anzeigename')) ?></span>
          <input type="text" name="display_name" value="<?= View::escape($values['display_name']) ?>" required>
        </label>
        <label>
          <span><?= View::escape(UiLocale::text('crm.profile.email', 'E-Mail')) ?></span>
          <input type="email" name="email" value="<?= View::escape($values['email']) ?>" autocomplete="email" required>
          <small class="dg-login__hint"><?= View::escape(UiLocale::text('crm.register.email_hint', 'Die Domain muss per DNS erreichbar sein (MX/A).')) ?></small>
        </label>
        <label>
          <span><?= View::escape(UiLocale::text('crm.login.password', 'Passwort')) ?></span>
          <input type="password" name="password" autocomplete="new-password" required minlength="<?= (int) PasswordPolicy::MIN_LENGTH ?>">
          <small class="dg-login__hint"><?= View::escape(PasswordPolicy::hint()) ?></small>
        </label>
        <label>
          <span><?= View::escape(UiLocale::text('crm.password.repeat', 'Passwort wiederholen')) ?></span>
          <input type="password" name="password_confirm" autocomplete="new-password" required minlength="<?= (int) PasswordPolicy::MIN_LENGTH ?>">
        </label>
        <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.register.submit', 'Registrieren')) ?></button>
      </form>

      <p class="dg-login__footer"><a href="/login"><?= View::escape(UiLocale::text('crm.register.have_account', 'Bereits ein Konto? Anmelden')) ?></a></p>
    </div>
  </div>
</body>
</html>
