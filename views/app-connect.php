<?php
/** @var string $baseUrl */
/** @var string $connectScheme */
/** @var string $apkMitarbeiter */
/** @var string $apkKalender */

$pageTitle = UiLocale::text('crm.app.title', 'App verbinden') . ' – ' . App::config('crm_name');
$baseUrl = (string) ($baseUrl ?? '');
$connectScheme = (string) ($connectScheme ?? '');
$apkMitarbeiter = (string) ($apkMitarbeiter ?? '');
$apkKalender = (string) ($apkKalender ?? '');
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
          <h1><?= View::escape(UiLocale::text('crm.app.heading', 'Mitarbeiter-App')) ?></h1>
          <span><?= View::escape((string) App::config('crm_name')) ?></span>
        </div>
      </div>
      <p class="dg-login__hint">
        <?= View::escape(UiLocale::tf('crm.app.steps', ['url' => $baseUrl], '1. App installieren (Android). 2. Mit dieser Firma verbinden — die CRM-Adresse ' . $baseUrl . ' wird automatisch übernommen.')) ?>
      </p>
      <p>
        <a class="dg-button dg-button--primary" href="<?= View::escape($apkMitarbeiter) ?>"><?= View::escape(UiLocale::text('crm.app.employee', 'Mitarbeiter-App (Android)')) ?></a>
      </p>
      <p>
        <a class="dg-button" href="<?= View::escape($apkKalender) ?>"><?= View::escape(UiLocale::text('crm.app.calendar', 'Termin-App (Android)')) ?></a>
      </p>
      <p class="dg-login__hint"><?= View::escape(UiLocale::text('crm.app.ios', 'iOS-Download folgt (TestFlight).')) ?></p>
      <p class="dg-mt-5">
        <a class="dg-button dg-button--primary" href="<?= View::escape($connectScheme) ?>"><?= View::escape(UiLocale::text('crm.app.open', 'App öffnen / verbinden')) ?></a>
      </p>
      <p class="dg-login__hint">
        <?= View::escape(UiLocale::text('crm.app.manual', 'Falls die App nicht öffnet: App starten und unter Setup diese Adresse eintragen:')) ?><br>
        <code><?= View::escape($baseUrl) ?></code>
      </p>
    </div>
  </div>
</body>
</html>
