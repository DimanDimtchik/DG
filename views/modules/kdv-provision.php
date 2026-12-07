<?php
/** @var array<string, mixed> $customer */
/** @var array{success: bool, steps: list<array{step: string, ok: bool, detail: string}>, install_url?: string, auto_subdomain?: bool, domain?: string, login_url?: string, message?: string}|null $result */
/** @var string|null $provisionGateError */
$c = $customer ?? [];
$result = $result ?? null;
$gateError = $provisionGateError ?? null;
$customerId = (int) ($c['id'] ?? 0);
$domainNorm = KdvKundeSubdomain::normalizeHostname((string) ($c['domain'] ?? ''));
$isAutoSubdomain = KdvKundeSubdomain::wantsAutoSubdomain($domainNorm, $customerId > 0 ? $customerId : null);
$previewHost = '';
$previewLogin = '';
if ($isAutoSubdomain && $customerId > 0) {
    $resolved = KdvProvisionGateService::resolveAutoDomain($customerId, $domainNorm);
    $previewHost = (string) ($resolved['domain'] ?? '');
    if ($previewHost !== '') {
        $previewLogin = 'https://' . $previewHost . '/login';
    }
}
$resultAuto = !empty($result['auto_subdomain']);
?>
<div class="dg-wrap">
  <header class="dg-page-header">
    <h1 class="dg-page-title">CRM bereitstellen</h1>
    <p class="dg-lead">
      <?= View::escape($c['company_name'] ?? '') ?>
      <?php if ($previewHost !== '' || $domainNorm !== '') : ?>
        – <?= View::escape($previewHost !== '' ? $previewHost : $domainNorm) ?>
      <?php endif; ?>
    </p>
  </header>

  <?php if ($gateError !== null && $gateError !== '') : ?>
  <div class="dg-flash dg-flash--error" role="alert"><?= View::escape($gateError) ?></div>
  <?php endif; ?>

  <?php if ($result !== null): ?>
  <div class="dg-panel">
    <h2><?= !empty($result['success']) ? 'Bereitstellung erfolgreich' : 'Bereitstellung mit Fehlern' ?></h2>
    <?php if ($resultAuto && !empty($result['domain'])) : ?>
      <p>CRM-Adresse: <code><?= View::escape((string) $result['domain']) ?></code></p>
      <?php if (!empty($result['login_url'])) : ?>
        <p>
          Anmeldung:
          <a href="<?= View::escape((string) $result['login_url']) ?>" target="_blank" rel="noopener"><?= View::escape((string) $result['login_url']) ?></a>
        </p>
      <?php endif; ?>
      <p class="dg-field-hint">Die technische Server-Bereitstellung folgt in einem späteren Schritt.</p>
    <?php endif; ?>
    <div class="dg-table-wrap">
    <table class="dg-table">
      <thead><tr><th>Schritt</th><th>Status</th><th>Details</th></tr></thead>
      <tbody>
        <?php foreach ($result['steps'] as $s): ?>
        <tr>
          <td><?= View::escape($s['step']) ?></td>
          <td style="color:<?= $s['ok'] ? '#28a745' : '#dc3545' ?>; font-weight:600;"><?= $s['ok'] ? '✓' : '✗' ?></td>
          <td><?= View::escape($s['detail']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php if (!empty($result['install_url'])): ?>
    <div class="dg-mt-4" style="padding:16px;background:#f0f7ff;border:1px solid #cde;border-radius:6px">
      <strong>Install-URL:</strong>
      <a href="<?= View::escape($result['install_url']) ?>" target="_blank" rel="noopener"><?= View::escape($result['install_url']) ?></a>
    </div>
    <?php endif; ?>
    <?php if (!empty($result['mailbox_email']) && !empty($result['mailbox_password'])): ?>
    <div class="dg-mt-4" style="padding:16px;background:#fff8e1;border:1px solid #f0d78c;border-radius:6px">
      <strong>Info-Postfach (bitte sicher notieren / an Kundin weitergeben):</strong>
      <p class="dg-mt-2 dg-mb-0">E-Mail: <code><?= View::escape((string) $result['mailbox_email']) ?></code></p>
      <p class="dg-mt-1 dg-mb-0">Passwort: <code><?= View::escape((string) $result['mailbox_password']) ?></code></p>
      <p class="dg-mt-2 dg-mb-0" style="font-size:0.9em;color:#666">Wurde auch in der Installations-E-Mail mitgeschickt und in der SaaS-Akte gespeichert.</p>
    </div>
    <?php endif; ?>
    <div class="dg-mt-4">
      <a class="dg-button" href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>">← Zur Kundenakte (Status/Steps)</a>
      <a class="dg-button" href="/app?page=kdv-kunden">Zur Kundenliste</a>
    </div>
  </div>

  <?php else: ?>
  <div class="dg-panel">
    <?php if ($isAutoSubdomain): ?>
    <h2>CRM-Adresse ohne eigene Domain</h2>
    <p>Für diesen Kunden wird keine eigene Domain benötigt. Die CRM-Adresse lautet:</p>
    <ul class="dg-list">
      <li>Adresse: <code><?= View::escape($previewHost !== '' ? $previewHost : ('….' . KdvKundeSubdomain::baseDomain())) ?></code></li>
      <?php if ($previewLogin !== '') : ?>
        <li>Anmeldung: <a href="<?= View::escape($previewLogin) ?>" target="_blank" rel="noopener"><?= View::escape($previewLogin) ?></a></li>
      <?php endif; ?>
    </ul>
    <p class="dg-field-hint">KAS/DNS entfällt hier. Die technische Server-Bereitstellung folgt später.</p>

    <form method="post" action="/app?page=kdv-provision&amp;id=<?= (int) $c['id'] ?>" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <div class="dg-form-actions">
        <button class="dg-button dg-button--primary" type="submit"
                onclick="return confirm('CRM-Adresse <?= View::escape($previewHost !== '' ? $previewHost : '') ?> zuweisen?')">
          Adresse zuweisen
        </button>
        <a class="dg-button" href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>">Abbrechen</a>
      </div>
    </form>
    <?php else: ?>
    <h2>Automatische Bereitstellung</h2>
    <p>Folgende Schritte werden automatisch durchgeführt (nach MF7-Gates):</p>
    <ol style="margin:12px 0 12px 20px; line-height:1.8;">
      <li>Domain <strong><?= View::escape($c['domain'] ?? '') ?></strong> bei All-Inkl anlegen</li>
      <li>Datenbank erstellen</li>
      <li>E-Mail-Postfach <strong>info@<?= View::escape($c['domain'] ?? '') ?></strong> erstellen und Passwort an Kundin senden</li>
      <li>CRM-Dateien auf den Server übertragen</li>
      <li>Konfiguration schreiben</li>
      <li>Installations-Link an <strong><?= View::escape($c['contact_email'] ?? '') ?></strong> senden</li>
    </ol>

    <form method="post" action="/app?page=kdv-provision&amp;id=<?= (int) $c['id'] ?>" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

      <div class="dg-form-grid dg-mb-4">
        <label class="dg-label">KAS-Login *
          <input class="dg-input" type="text" name="kas_login" value="<?= View::escape($c['kas_login'] ?? '') ?>" required>
        </label>
        <label class="dg-label">KAS-Passwort *
          <input class="dg-input" type="password" name="kas_pass" required>
        </label>
        <label class="dg-field dg-field--checkbox dg-field--wide">
          <input type="checkbox" name="confirm_dns" value="1">
          <span>DNS-Warnung bestätigen (falls Domain bereits Records hat)</span>
        </label>
      </div>

      <div class="dg-form-actions">
        <button class="dg-button dg-button--primary" type="submit"
                onclick="return confirm('CRM für <?= View::escape($c['domain'] ?? '') ?> bereitstellen? Dieser Vorgang kann einige Minuten dauern.')">
          Bereitstellung starten
        </button>
        <a class="dg-button" href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>">Abbrechen</a>
      </div>
    </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
