<?php
/** @var string|null $message */
/** @var string|null $sessionId */
/** @var string|null $installUrl */
/** @var string|null $loginUrl */
/** @var string|null $crmDomain */
/** @var bool $ok */
/** @var bool $installReady */
/** @var string|null $dnsStatus */
/** @var string|null $dnsWaitMessage */
/** @var array<string, mixed>|null $dnsInstructions */
/** @var string|null $dnsCheckError */
$ok = !empty($ok);
$installUrl = isset($installUrl) ? trim((string) $installUrl) : '';
$loginUrl = isset($loginUrl) ? trim((string) $loginUrl) : '';
$crmDomain = isset($crmDomain) ? trim((string) $crmDomain) : '';
$installReady = !empty($installReady);
$dnsStatus = isset($dnsStatus) ? trim((string) $dnsStatus) : '';
$dnsWaitMessage = isset($dnsWaitMessage) ? trim((string) $dnsWaitMessage) : '';
$dnsInstructions = isset($dnsInstructions) && is_array($dnsInstructions) ? $dnsInstructions : null;
$dnsCheckError = isset($dnsCheckError) ? trim((string) $dnsCheckError) : '';
$waitingDns = $ok && !$installReady && $dnsStatus !== 'managed' && ($installUrl !== '' || $crmDomain !== '');
?>
<section class="shop-section shop-section--tight">
  <h1><?= $ok ? 'Zahlung erfolgreich' : 'Bestellung' ?></h1>
  <?php if ($ok) : ?>
    <div class="shop-alert shop-alert--ok">
      <p><strong>Vielen Dank!</strong> Ihre Zahlung ist eingegangen.</p>
      <p><?= ShopView::escape((string) ($message ?? 'Wir richten Ihr CRM ein.')) ?></p>
      <?php if ($crmDomain !== '') : ?>
        <p>Ihre CRM-Adresse: <code><?= ShopView::escape($crmDomain) ?></code></p>
      <?php endif; ?>
      <?php if ($installUrl !== '' && $installReady) : ?>
        <p>Installationsseite: <code><?= ShopView::escape($installUrl) ?></code></p>
      <?php endif; ?>
      <?php if (!empty($sessionId)) : ?>
        <p class="shop-vat">Referenz: <code><?= ShopView::escape((string) $sessionId) ?></code></p>
      <?php endif; ?>
    </div>

    <?php if ($waitingDns) : ?>
      <div class="shop-alert" role="status">
        <p><strong><?= ShopView::escape(ShopNeukundeCopy::labelDnsPendingTitle()) ?></strong></p>
        <p><?= ShopView::escape(
            $dnsWaitMessage !== ''
                ? $dnsWaitMessage
                : ShopNeukundeCopy::dnsWaitFallback()
        ) ?></p>
        <?php if ($dnsInstructions !== null) : ?>
          <p><?= ShopView::escape((string) ($dnsInstructions['summary'] ?? '')) ?></p>
          <?php if (!empty($dnsInstructions['steps']) && is_array($dnsInstructions['steps'])) : ?>
            <ul>
              <?php foreach ($dnsInstructions['steps'] as $step) : ?>
                <li><?= ShopView::escape((string) $step) ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php if (!empty($dnsInstructions['ipv4'])) : ?>
            <p>IPv4: <code><?= ShopView::escape((string) $dnsInstructions['ipv4']) ?></code>
              <?php if (!empty($dnsInstructions['ipv6'])) : ?>
                · IPv6: <code><?= ShopView::escape((string) $dnsInstructions['ipv6']) ?></code>
              <?php endif; ?>
            </p>
          <?php endif; ?>
        <?php endif; ?>
        <?php if ($installUrl !== '') : ?>
          <p class="shop-vat">Installationsseite (nach DNS): <code><?= ShopView::escape($installUrl) ?></code></p>
        <?php endif; ?>
      </div>
      <?php if ($dnsCheckError !== '') : ?>
        <div class="shop-alert" role="alert"><p><?= ShopView::escape($dnsCheckError) ?></p></div>
      <?php endif; ?>
    <?php endif; ?>

    <p class="shop-actions">
      <?php if ($waitingDns && !empty($sessionId)) : ?>
        <form method="post" action="/checkout/dns-check" class="shop-inline-form">
          <input type="hidden" name="session_id" value="<?= ShopView::escape((string) $sessionId) ?>">
          <button class="shop-btn shop-btn--primary" type="submit"><?= ShopView::escape(ShopNeukundeCopy::labelDnsCheck()) ?></button>
        </form>
      <?php elseif ($installUrl !== '' && $installReady) : ?>
        <a class="shop-btn shop-btn--primary" href="<?= ShopView::escape($installUrl) ?>"><?= ShopView::escape(ShopNeukundeCopy::labelInstallCta()) ?></a>
      <?php endif; ?>
      <?php if ($loginUrl !== '') : ?>
        <a class="shop-btn <?= ($installUrl !== '' && $installReady) || $waitingDns ? 'shop-btn--ghost' : 'shop-btn--primary' ?>" href="<?= ShopView::escape($loginUrl) ?>">Zur CRM-Anmeldung</a>
      <?php endif; ?>
      <a class="shop-btn <?= ($installUrl !== '' && $installReady) || $loginUrl !== '' || $waitingDns ? 'shop-btn--ghost' : 'shop-btn--primary' ?>" href="/konto/login">Zum Kundenkonto</a>
      <a class="shop-btn shop-btn--ghost" href="/">Zur Startseite</a>
    </p>
  <?php else : ?>
    <div class="shop-alert" role="alert">
      <p><?= ShopView::escape((string) ($message ?? 'Die Zahlung konnte nicht bestätigt werden.')) ?></p>
    </div>
    <p><a class="shop-btn shop-btn--primary" href="/preise">Erneut versuchen</a></p>
  <?php endif; ?>
</section>
