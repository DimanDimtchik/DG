<?php
/** @var array{total: int, active: int, revenue: float} $stats */
/** @var list<array<string, mixed>> $customers */
$stats = $stats ?? ['total' => 0, 'active' => 0, 'revenue' => 0.0];
$customers = $customers ?? [];
$recent = array_slice($customers, 0, 10);
$licUrl = KdvConfig::licenseServerUrl();
$licTokenSaved = KdvConfig::licenseAdminToken();
$supportEmail = KdvConfig::supportEmail();
$shopPublicUrl = KdvConfig::shopPublicUrl();
$kdvApiConfirm = KdvUiText::confirmJs(KdvProvisionApi::hasApiKey() ? 'Neuen Schlüssel generieren? Der alte wird ungültig!' : 'API-Schlüssel generieren?');
?>
<div class="dg-wrap">
  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= KdvUiText::e('SaaS-Kunden (KDV)') ?></h1>
      <p class="dg-lead"><?= KdvUiText::e('Ihre CRM-Instanzen auf Domains – nicht die Kontakte im Endkunden-CRM') ?></p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button dg-button--primary" href="/app?page=kdv-kunden&amp;action=new"><?= KdvUiText::e('Neuer SaaS-Kunde') ?></a>
    </div>
  </header>

  <div class="dg-stats-grid dg-gap-4 dg-mb-5" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
    <div class="dg-panel" style="text-align:center; padding:20px;">
      <div style="font-size:2rem; font-weight:700; color:var(--dg-primary, #6e6258);"><?= $stats['total'] ?></div>
      <div style="font-size:0.9rem; color:#888;"><?= KdvUiText::e('SaaS-Kunden gesamt') ?></div>
    </div>
    <div class="dg-panel" style="text-align:center; padding:20px;">
      <div style="font-size:2rem; font-weight:700; color:#28a745;"><?= $stats['active'] ?></div>
      <div style="font-size:0.9rem; color:#888;"><?= KdvUiText::e('Aktive Instanzen') ?></div>
    </div>
    <div class="dg-panel" style="text-align:center; padding:20px;">
      <div style="font-size:2rem; font-weight:700; color:var(--dg-primary, #6e6258);"><?= number_format($stats['revenue'], 2, ',', '.') ?> €</div>
      <div style="font-size:0.9rem; color:#888;"><?= KdvUiText::e('Monatl. Umsatz') ?></div>
    </div>
  </div>

  <div class="dg-panel dg-mb-5">
    <h2><?= KdvUiText::e('API & Automatisierung') ?></h2>
    <p class="dg-mt-2 dg-mb-2"><?= KdvUiText::e('Der Lizenz-/SaaS-Shop (shop.ganz-soft.de) nutzt diesen Endpoint nach Kaufabschluss:') ?></p>
    <code class="dg-mt-2 dg-mb-2" style="display:block;padding:8px 12px;background:#f5f5f5;border-radius:4px;font-size:0.9em;">POST <?= View::escape(App::publicBaseUrl()) ?>/api/kdv/provision</code>
    <p class="dg-mt-2 dg-mb-2" style="font-size:0.9em;color:#666;"><?= KdvUiText::e('Shop-Konto (Status / Entsperr-Bitte):') ?> <code>/api/kdv/account/*</code></p>
    <?php if (KdvProvisionApi::hasApiKey()): ?>
      <p style="color:#28a745;font-weight:600;"><?= KdvUiText::e('✓ API-Schlüssel konfiguriert') ?></p>
      <details class="dg-mt-2">
        <summary style="cursor:pointer;color:#888;"><?= KdvUiText::e('Schlüssel anzeigen') ?></summary>
        <code class="dg-mt-1" style="display:block;padding:8px 12px;background:#fff8e1;border-radius:4px;word-break:break-all;"><?= View::escape(KdvProvisionApi::getApiKey()) ?></code>
      </details>
    <?php else: ?>
      <p style="color:#c60;"><?= KdvUiText::e('⚠ Kein API-Schlüssel vorhanden.') ?></p>
    <?php endif; ?>
    <form method="post" action="/app?page=kdv-dashboard" class="dg-form dg-mt-2">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <button type="submit" name="kdv_generate_api_key" value="1" class="dg-button"
              onclick="return confirm(<?= $kdvApiConfirm ?>)">
        <?= KdvProvisionApi::hasApiKey() ? KdvUiText::shown('Neu generieren') : KdvUiText::shown('API-Schlüssel erstellen') ?>
      </button>
    </form>

    <h3 class="dg-mt-5"><?= KdvUiText::e('KAS-Zugangsdaten') ?></h3>
    <p class="dg-field-hint"><?= KdvUiText::e('Werden für die automatische Bereitstellung (Domain, DB, Mailbox) benötigt.') ?></p>
    <?php
      $kasLogin = KdvConfig::get('kas_login', '');
      $kasPassSaved = KdvConfig::get('kas_pass', '');
    ?>
    <?php if ($kasLogin !== '' && $kasPassSaved !== ''): ?>
      <p style="color:#28a745;font-weight:600;"><?= KdvUiText::e('✓ KAS-Login:') ?> <?= View::escape($kasLogin) ?></p>
    <?php else: ?>
      <p style="color:#c60;"><?= KdvUiText::e('⚠ KAS-Zugangsdaten nicht hinterlegt.') ?></p>
    <?php endif; ?>
    <form method="post" action="/app?page=kdv-dashboard" class="dg-form dg-mt-2">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <div class="dg-form-grid dg-mb-2">
        <label class="dg-label"><?= KdvUiText::e('KAS-Login') ?>
          <input class="dg-input" type="text" name="kdv_kas_login" placeholder="w0217246" value="<?= View::escape($kasLogin) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-dashboard';
        $helpFieldTab = '';
        $helpFieldName = 'kdv_kas_login';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('KAS-Passwort') ?>
          <input class="dg-input" type="password" name="kdv_kas_pass" placeholder="<?= $kasPassSaved !== '' ? '••••••••' : '' ?>">
          <?php if ($kasPassSaved !== ''): ?><small class="dg-field-hint"><?= KdvUiText::e('Leer lassen = bestehendes Passwort behalten') ?></small><?php endif; ?>
        </label>
        <?php
        $helpFieldPage = 'kdv-dashboard';
        $helpFieldTab = '';
        $helpFieldName = 'kdv_kas_pass';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <button type="submit" name="kdv_save_kas" value="1" class="dg-button"><?= KdvUiText::e('KAS-Daten speichern') ?></button>
    </form>

    <h3 class="dg-mt-5"><?= KdvUiText::e('Lizenzserver') ?></h3>
    <p class="dg-field-hint"><?= KdvUiText::e('Admin-API für Key anlegen / sperren / entsperren. Stripe-Rechnungen folgen später; Sperrgrund „unbezahlte Rechnung“ ist schon vorbereitet.') ?></p>
    <?php if ($licTokenSaved !== ''): ?>
      <p style="color:#28a745;font-weight:600;"><?= KdvUiText::e('✓ Admin-Token hinterlegt ·') ?> <?= View::escape($licUrl) ?></p>
    <?php else: ?>
      <p style="color:#c60;"><?= KdvUiText::e('⚠ Admin-Token fehlt – Lizenz-Aktionen am Server sind deaktiviert.') ?></p>
    <?php endif; ?>
    <form method="post" action="/app?page=kdv-dashboard" class="dg-form dg-mt-2">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <div class="dg-form-grid dg-mb-2">
        <label class="dg-label"><?= KdvUiText::e('Lizenzserver-URL') ?>
          <input class="dg-input" type="url" name="kdv_license_server_url" value="<?= View::escape($licUrl) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-dashboard';
        $helpFieldTab = '';
        $helpFieldName = 'kdv_license_server_url';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Admin-Token') ?>
          <input class="dg-input" type="password" name="kdv_license_admin_token" placeholder="<?= $licTokenSaved !== '' ? '••••••••' : '' ?>" autocomplete="off">
          <?php if ($licTokenSaved !== ''): ?><small class="dg-field-hint"><?= KdvUiText::e('Leer lassen = Token behalten') ?></small><?php endif; ?>
        </label>
        <?php
        $helpFieldPage = 'kdv-dashboard';
        $helpFieldTab = '';
        $helpFieldName = 'kdv_license_admin_token';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Support-E-Mail (Entsperr-Bitten)') ?>
          <input class="dg-input" type="email" name="kdv_support_email" value="<?= View::escape($supportEmail) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-dashboard';
        $helpFieldTab = '';
        $helpFieldName = 'kdv_support_email';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Shop-URL (Passwort-Reset-Links)') ?>
          <input class="dg-input" type="url" name="kdv_shop_public_url" value="<?= View::escape($shopPublicUrl) ?>" placeholder="https://shop.ganz-soft.de">
        </label>
        <?php
        $helpFieldPage = 'kdv-dashboard';
        $helpFieldTab = '';
        $helpFieldName = 'kdv_shop_public_url';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <button type="submit" name="kdv_save_license_server" value="1" class="dg-button"><?= KdvUiText::e('Lizenzserver speichern') ?></button>
    </form>
  </div>

  <?php if (!empty($recent)): ?>
  <div class="dg-panel">
    <h2 class="dg-mb-3"><?= KdvUiText::e('Letzte SaaS-Kunden') ?></h2>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <th><?= KdvUiText::e('Firma') ?></th>
            <th><?= KdvUiText::e('Domain') ?></th>
            <th><?= KdvUiText::e('Lizenz') ?></th>
            <th><?= KdvUiText::e('Status') ?></th>
            <th><?= KdvUiText::e('Version') ?></th>
            <th><?= KdvUiText::e('Letzter Heartbeat') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recent as $c): ?>
          <tr>
            <td><a href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>"><?= View::escape($c['company_name']) ?></a></td>
            <td><a href="https://<?= View::escape($c['domain']) ?>" target="_blank" rel="noopener"><?= View::escape($c['domain']) ?></a></td>
            <td><code style="font-size:0.85em;"><?= View::escape(KdvCustomerRepository::maskLicense((string) ($c['license_key'] ?? ''))) ?: '–' ?></code></td>
            <td>
              <?php
              $statusClass = match ($c['status'] ?? '') {
                  'aktiv' => 'color:#28a745;',
                  'gesperrt', 'gekuendigt' => 'color:#dc3545;',
                  'dns_pending', 'installiert' => 'color:#ffc107;',
                  default => 'color:#888;',
              };
              ?>
              <span style="<?= $statusClass ?> font-weight:600;"><?= View::escape(KdvUiText::shown((string) (KdvCustomerRepository::STATUSES[$c['status']] ?? $c['status']))) ?></span>
              <?php if (($c['status'] ?? '') === 'gesperrt' && !empty($c['block_reason'])): ?>
                <div style="font-size:0.8em;color:#888;"><?= View::escape(KdvUiText::shown(KdvBlockReasons::label((string) $c['block_reason']))) ?></div>
              <?php endif; ?>
            </td>
            <td><?= View::escape($c['crm_version'] ?? '–') ?></td>
            <td><?= $c['last_heartbeat'] ? View::escape($c['last_heartbeat']) : '<span style="color:#888;">–</span>' ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php else: ?>
  <div class="dg-panel" style="text-align:center; padding:40px;">
    <p><?= KdvUiText::e('Noch keine SaaS-Kunden vorhanden.') ?></p>
    <a class="dg-button dg-button--primary dg-mt-3" href="/app?page=kdv-kunden&amp;action=new"><?= KdvUiText::e('Ersten SaaS-Kunden anlegen') ?></a>
  </div>
  <?php endif; ?>
</div>
