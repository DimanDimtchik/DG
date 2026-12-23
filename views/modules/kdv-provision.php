<?php
/** @var array<string, mixed> $customer */
/** @var array{success: bool, steps: list<array{step: string, ok: bool, detail: string}>, install_url?: string, auto_subdomain?: bool, engine?: string, domain?: string, login_url?: string, message?: string}|null $result */
/** @var string|null $provisionGateError */
$c = $customer ?? [];
$result = $result ?? null;
$gateError = $provisionGateError ?? null;
$customerId = (int) ($c['id'] ?? 0);
$domainNorm = KdvKundeSubdomain::normalizeHostname((string) ($c['domain'] ?? ''));
$isAutoSubdomain = KdvKundeSubdomain::wantsAutoSubdomain($domainNorm, $customerId > 0 ? $customerId : null);
$previewHost = '';
$previewLogin = '';
$previewInstall = '';
if ($isAutoSubdomain && $customerId > 0) {
    $resolved = KdvProvisionGateService::resolveAutoDomain($customerId, $domainNorm);
    $previewHost = (string) ($resolved['domain'] ?? '');
    if ($previewHost !== '') {
        $previewLogin = 'https://' . $previewHost . '/login';
        $previewInstall = 'https://' . $previewHost . '/install.php';
    }
} elseif ($domainNorm !== '') {
    $previewHost = $domainNorm;
    $previewLogin = 'https://' . $domainNorm . '/login';
    $previewInstall = 'https://' . $domainNorm . '/install.php';
}
$resultAuto = !empty($result['auto_subdomain']);
$resultEngine = (string) ($result['engine'] ?? '');
?>
<div class="dg-wrap">
  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= KdvUiText::e('CRM bereitstellen') ?></h1>
    <p class="dg-lead">
      <?= View::escape($c['company_name'] ?? '') ?>
      <?php if ($previewHost !== '' || $domainNorm !== '') : ?>
        – <?= View::escape($previewHost !== '' ? $previewHost : $domainNorm) ?>
      <?php endif; ?>
    </p>
  </header>

  <?php if ($gateError !== null && $gateError !== '') : ?>
  <div class="dg-flash dg-flash--error" role="alert"><?= View::escape(KdvUiText::message($gateError)) ?></div>
  <?php endif; ?>

  <?php if ($result !== null): ?>
  <div class="dg-panel">
    <h2><?= !empty($result['success']) ? KdvUiText::shown('Bereitstellung erfolgreich') : KdvUiText::shown('Bereitstellung mit Fehlern') ?></h2>
    <?php if ($resultEngine === KdvProvisionGateService::ENGINE_GEX || $resultAuto) : ?>
      <p class="dg-field-hint"><?= KdvUiText::e('Weg: GEX Shared-Core-Hülle (kein Full-Tree-Copy).') ?></p>
    <?php elseif ($resultEngine === KdvProvisionGateService::ENGINE_KAS) : ?>
      <p class="dg-field-hint"><?= KdvUiText::e('Weg: Legacy All-Inkl (Full-Tree).') ?></p>
    <?php endif; ?>
    <?php if (!empty($result['domain'])) : ?>
      <p><?= KdvUiText::e('CRM-Adresse:') ?> <code><?= View::escape((string) $result['domain']) ?></code></p>
      <?php if (!empty($result['login_url'])) : ?>
        <p>
          <?= KdvUiText::e('Anmeldung:') ?>
          <a href="<?= View::escape((string) $result['login_url']) ?>" target="_blank" rel="noopener"><?= View::escape((string) $result['login_url']) ?></a>
        </p>
      <?php endif; ?>
    <?php endif; ?>
    <div class="dg-table-wrap">
    <table class="dg-table">
      <thead><tr><th><?= KdvUiText::e('Schritt') ?></th><th><?= KdvUiText::e('Status') ?></th><th><?= KdvUiText::e('Details') ?></th></tr></thead>
      <tbody>
        <?php foreach ($result['steps'] as $s): ?>
        <tr>
          <td><?= View::escape(KdvUiText::shown((string) $s['step'])) ?></td>
          <td><?= !empty($s['ok']) ? '✓' : '✗' ?></td>
          <td><?= View::escape(KdvUiText::message((string) $s['detail'])) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php if (!empty($result['install_url'])): ?>
    <div class="dg-panel dg-mt-4">
      <p>
        <strong><?= View::escape(KdvUiText::shown(KdvNeukundeCopy::labelInstallPage())) ?>:</strong>
        <a class="dg-button dg-button--small" href="<?= View::escape($result['install_url']) ?>" target="_blank" rel="noopener"><?= View::escape(KdvUiText::shown(KdvNeukundeCopy::labelInstallCta())) ?></a>
        <span class="dg-muted"><?= View::escape($result['install_url']) ?></span>
      </p>
      <?php if (!empty($result['customer_message'])) : ?>
        <p class="dg-field-hint"><?= View::escape(KdvUiText::message((string) $result['customer_message'])) ?></p>
      <?php endif; ?>
      <p class="dg-field-hint"><?= KdvUiText::e('Nach dem Installations-Assistenten in der Kundenakte „Als CRM installiert markieren“ setzen.') ?></p>
    </div>
    <?php endif; ?>
    <?php if (!empty($result['mailbox_email']) && !empty($result['mailbox_password'])): ?>
    <div class="dg-panel dg-mt-4">
      <strong><?= KdvUiText::e('Info-Postfach (bitte sicher notieren / an Kundin weitergeben):') ?></strong>
      <p class="dg-mt-2 dg-mb-0"><?= KdvUiText::e('E-Mail:') ?> <code><?= View::escape((string) $result['mailbox_email']) ?></code></p>
      <p class="dg-mt-1 dg-mb-0"><?= KdvUiText::e('Passwort:') ?> <code><?= View::escape((string) $result['mailbox_password']) ?></code></p>
      <p class="dg-mt-2 dg-mb-0 dg-field-hint"><?= KdvUiText::e('Wurde auch in der Installations-E-Mail mitgeschickt und in der SaaS-Akte gespeichert.') ?></p>
    </div>
    <?php endif; ?>
    <div class="dg-mt-4 dg-btn-row">
      <a class="dg-button" href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>"><?= KdvUiText::e('← Zur Kundenakte (Status/Steps)') ?></a>
      <a class="dg-button" href="/app?page=kdv-kunden"><?= KdvUiText::e('Zur Kundenliste') ?></a>
    </div>
  </div>

  <?php else: ?>
  <div class="dg-panel">
    <?php if ($isAutoSubdomain): ?>
    <h2><?= KdvUiText::e('GEX Shared-Core (Standard)') ?></h2>
    <p><?= KdvUiText::e('Für diesen Kunden wird keine eigene Domain benötigt. Die CRM-Adresse lautet:') ?></p>
    <ul class="dg-list">
      <li><?= KdvUiText::e('Adresse:') ?> <code><?= View::escape($previewHost !== '' ? $previewHost : ('….' . KdvKundeSubdomain::baseDomain())) ?></code></li>
      <?php if ($previewLogin !== '') : ?>
        <li><?= KdvUiText::e('Anmeldung:') ?> <a href="<?= View::escape($previewLogin) ?>" target="_blank" rel="noopener"><?= View::escape($previewLogin) ?></a></li>
      <?php endif; ?>
      <?php if ($previewInstall !== '') : ?>
        <li><?= KdvUiText::e('Install-URL:') ?> <a href="<?= View::escape($previewInstall) ?>" target="_blank" rel="noopener"><?= View::escape($previewInstall) ?></a></li>
      <?php endif; ?>
    </ul>
    <p class="dg-field-hint">
      <?= KdvUiText::e('Standardweg: Instanz-Hülle auf GEX anlegen (inkl. Datenbank). TLS, sobald die Adresse auf den Server zeigt. KAS/Full-Tree entfällt. Ablauf: Neu → DNS ausstehend → CRM installiert.') ?>
    </p>

    <form method="post" action="/app?page=kdv-provision&amp;id=<?= (int) $c['id'] ?>" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="engine" value="gex">
      <label class="dg-field dg-field--checkbox dg-field--wide">
        <input type="checkbox" name="gex_dry_run" value="1">
        <span><?= KdvUiText::e('Nur planen (kein Anlegen auf dem Server)') ?></span>
      </label>
      <?php
      $helpFieldPage = 'kdv-provision';
      $helpFieldTab = '';
      $helpFieldName = 'gex_dry_run';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-form-actions">
        <button class="dg-button dg-button--primary" type="submit"
                onclick="return confirm(<?= KdvUiText::confirmJs('GEX-Hülle für ' . ($previewHost !== '' ? $previewHost : '') . ' bereitstellen / Adresse zuweisen?') ?>)">
          <?= KdvUiText::e('GEX-Bereitstellung starten') ?>
        </button>
        <a class="dg-button" href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>"><?= KdvUiText::e('Abbrechen') ?></a>
      </div>
    </form>
    <?php else: ?>
    <h2><?= KdvUiText::e('GEX Shared-Core (Standard)') ?></h2>
    <p>
      <?= KdvUiText::e('Domain') ?> <code><?= View::escape($c['domain'] ?? '') ?></code> <?= KdvUiText::e('wird als Shared-Core-Hülle geplant (Install unter') ?> <code>/install.php</code><?= KdvUiText::e(') — kein Full-Tree-Copy als Default.') ?>
    </p>
    <?php if ($previewInstall !== '') : ?>
      <p><?= KdvUiText::e('Install-URL:') ?> <a href="<?= View::escape($previewInstall) ?>" target="_blank" rel="noopener"><?= View::escape($previewInstall) ?></a></p>
    <?php endif; ?>
    <p class="dg-field-hint">
      <?= KdvUiText::e('Hülle/vHost werden angelegt. TLS, sobald die Domain auf den Server zeigt. Bei bestehendem Produktiv-Host vorsichtig — bei Bedarf „Nur planen“ nutzen. Ablauf: Neu → DNS ausstehend → CRM installiert.') ?>
    </p>

    <form method="post" action="/app?page=kdv-provision&amp;id=<?= (int) $c['id'] ?>" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="engine" value="gex">
      <label class="dg-field dg-field--checkbox dg-field--wide">
        <input type="checkbox" name="gex_dry_run" value="1">
        <span><?= KdvUiText::e('Nur planen (kein Anlegen auf dem Server)') ?></span>
      </label>
      <?php
      $helpFieldPage = 'kdv-provision';
      $helpFieldTab = '';
      $helpFieldName = 'gex_dry_run';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-form-actions">
        <button class="dg-button dg-button--primary" type="submit"
                onclick="return confirm(<?= KdvUiText::confirmJs('GEX-Hülle für ' . (string) ($c['domain'] ?? '') . ' bereitstellen?') ?>)">
          <?= KdvUiText::e('GEX-Bereitstellung starten') ?>
        </button>
        <a class="dg-button" href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>"><?= KdvUiText::e('Abbrechen') ?></a>
      </div>
    </form>

    <h3 class="dg-subsection-title dg-mt-5"><?= KdvUiText::e('Legacy: All-Inkl Full-Tree') ?></h3>
    <p class="dg-field-hint"><?= KdvUiText::e('Nur Übergang — Domain/DB/Dateien über KAS. Nicht der Standardweg.') ?></p>
    <form method="post" action="/app?page=kdv-provision&amp;id=<?= (int) $c['id'] ?>" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="engine" value="kas">

      <div class="dg-form-grid dg-mb-4">
        <label class="dg-label"><?= KdvUiText::e('KAS-Login *') ?>
          <input class="dg-input" type="text" name="kas_login" value="<?= View::escape($c['kas_login'] ?? '') ?>" required>
        </label>
        <?php
        $helpFieldPage = 'kdv-provision';
        $helpFieldTab = '';
        $helpFieldName = 'kas_login';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('KAS-Passwort *') ?>
          <input class="dg-input" type="password" name="kas_pass" required>
        </label>
        <?php
        $helpFieldPage = 'kdv-provision';
        $helpFieldTab = '';
        $helpFieldName = 'kas_pass';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--checkbox dg-field--wide">
          <input type="checkbox" name="confirm_dns" value="1">
          <span><?= KdvUiText::e('DNS-Warnung bestätigen (falls Domain bereits Records hat)') ?></span>
        </label>
        <?php
        $helpFieldPage = 'kdv-provision';
        $helpFieldTab = '';
        $helpFieldName = 'confirm_dns';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>

      <div class="dg-form-actions">
        <button class="dg-button" type="submit"
                onclick="return confirm(<?= KdvUiText::confirmJs('Legacy-All-Inkl für ' . (string) ($c['domain'] ?? '') . ' starten?') ?>)">
          <?= KdvUiText::e('Legacy-All-Inkl starten') ?>
        </button>
      </div>
    </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
