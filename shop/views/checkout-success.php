<?php
/** @var string|null $message */
/** @var string|null $sessionId */
/** @var string|null $installUrl */
/** @var string|null $loginUrl */
/** @var string|null $crmDomain */
/** @var bool $ok */
$ok = !empty($ok);
$installUrl = isset($installUrl) ? trim((string) $installUrl) : '';
$loginUrl = isset($loginUrl) ? trim((string) $loginUrl) : '';
$crmDomain = isset($crmDomain) ? trim((string) $crmDomain) : '';
?>
<section class="shop-section shop-section--tight">
  <h1><?= $ok ? 'Zahlung erfolgreich' : 'Bestellung' ?></h1>
  <?php if ($ok) : ?>
    <div class="shop-alert shop-alert--ok">
      <p><strong>Vielen Dank!</strong> Ihre Zahlung ist eingegangen.</p>
      <p><?= ShopView::escape((string) ($message ?? 'Wir richten Ihr CRM ein.')) ?></p>
      <?php if ($installUrl !== '') : ?>
        <p>Installationsseite: <code><?= ShopView::escape($installUrl) ?></code></p>
      <?php elseif ($crmDomain !== '') : ?>
        <p>Ihre CRM-Adresse: <code><?= ShopView::escape($crmDomain) ?></code></p>
      <?php endif; ?>
      <?php if (!empty($sessionId)) : ?>
        <p class="shop-vat">Referenz: <code><?= ShopView::escape((string) $sessionId) ?></code></p>
      <?php endif; ?>
    </div>
    <p>
      <?php if ($installUrl !== '') : ?>
        <a class="shop-btn shop-btn--primary" href="<?= ShopView::escape($installUrl) ?>">Zur Installation</a>
      <?php endif; ?>
      <?php if ($loginUrl !== '') : ?>
        <a class="shop-btn <?= $installUrl !== '' ? 'shop-btn--ghost' : 'shop-btn--primary' ?>" href="<?= ShopView::escape($loginUrl) ?>">Zur CRM-Anmeldung</a>
      <?php endif; ?>
      <a class="shop-btn <?= ($installUrl !== '' || $loginUrl !== '') ? 'shop-btn--ghost' : 'shop-btn--primary' ?>" href="/konto/login">Zum Kundenkonto</a>
      <a class="shop-btn shop-btn--ghost" href="/">Zur Startseite</a>
    </p>
  <?php else : ?>
    <div class="shop-alert" role="alert">
      <p><?= ShopView::escape((string) ($message ?? 'Die Zahlung konnte nicht bestätigt werden.')) ?></p>
    </div>
    <p><a class="shop-btn shop-btn--primary" href="/preise">Erneut versuchen</a></p>
  <?php endif; ?>
</section>
