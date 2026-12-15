<?php
/** @var array<string, mixed>|null $customer */
/** @var string|null $formError */
$c = $customer ?? [];
$isEdit = !empty($c['id']);
$action = $isEdit ? 'edit' : 'new';
$hasShopPw = !empty($c['shop_password_hash']);
$licenseConfigured = KdvLicenseClient::isConfigured();
$autoBase = KdvKundeSubdomain::baseDomain();
$customerDomain = KdvKundeSubdomain::normalizeHostname((string) ($c['domain'] ?? ''));
$isAutoHost = $isEdit && KdvKundeSubdomain::isManagedAutoHost($customerDomain, (int) ($c['id'] ?? 0));
$autoLoginUrl = $isAutoHost ? ('https://' . $customerDomain . '/login') : null;
$autoHintExample = $isEdit && (int) ($c['id'] ?? 0) > 0
    ? KdvKundeSubdomain::hostnameForId((int) $c['id'])
    : ('Nummer.' . $autoBase);
?>
<div class="dg-wrap">
  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= $isEdit ? 'SaaS-Kunde bearbeiten' : 'Neuer SaaS-Kunde' ?></h1>
    <p class="dg-lead"><?= $isEdit ? View::escape($c['company_name'] ?? '') : 'Akte für eine CRM-Instanz (Hosting-Kunde von Ganz Soft)' ?></p>
  </header>

  <?php if (!empty($formError)): ?>
    <div class="dg-alert dg-alert--danger"><?= View::escape($formError) ?></div>
  <?php endif; ?>

  <form method="post" action="/app?page=kdv-kunden&amp;action=<?= $action ?><?= $isEdit ? '&amp;id=' . (int) $c['id'] : '' ?>" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

    <div class="dg-panel">
      <h2>Firmendaten</h2>
      <div class="dg-form-grid">
        <label class="dg-label">Firmenname *
          <input class="dg-input" type="text" name="company_name" value="<?= View::escape($c['company_name'] ?? '') ?>" required>
        </label>
        <label class="dg-label">Domain
          <input class="dg-input" type="text" name="domain" placeholder="kunde.de oder leer lassen" value="<?= View::escape($c['domain'] ?? '') ?>">
        </label>
        <label class="dg-label">Datenbank-Name
          <input class="dg-input" type="text" name="db_name" value="<?= View::escape($c['db_name'] ?? '') ?>">
        </label>
        <label class="dg-label">KAS-Login
          <input class="dg-input" type="text" name="kas_login" placeholder="w0123456" value="<?= View::escape($c['kas_login'] ?? '') ?>">
        </label>
      </div>
      <p class="dg-field-hint dg-mt-2">
        Ohne eigene Domain leer lassen — CRM erhält automatisch
        <code><?= View::escape($autoHintExample) ?></code>.
        <?php if ($autoLoginUrl !== null) : ?>
          Aktuelle Anmeldung:
          <a href="<?= View::escape($autoLoginUrl) ?>" target="_blank" rel="noopener"><?= View::escape($autoLoginUrl) ?></a>
        <?php endif; ?>
      </p>
    </div>

    <?php if (KdvCustomerRepository::multiFirmaColumnsReady()) : ?>
    <?php
      $kdvOrgOptions = $kdvOrgOptions ?? KdvOrgRepository::options();
      $kdvFirmOptions = $kdvFirmOptions ?? [];
      $orgSiblings = [];
      $orgIdCurrent = (int) ($c['org_id'] ?? 0);
      if ($orgIdCurrent > 0) {
          $orgSiblings = KdvCustomerRepository::listByOrgId($orgIdCurrent);
      }
    ?>
    <div class="dg-panel">
      <h2>Organisation / Multi-Firma</h2>
      <p class="dg-field-hint">Verknüpfung im KDV-Register. Jede Domain = eigene CRM-Instanz/DB. Switcher: MF1 · Preise/Archiv: MF2.</p>
      <div class="dg-form-grid">
        <label class="dg-label">Organisation
          <select class="dg-input" name="org_id">
            <option value="0">— keine —</option>
            <?php foreach ($kdvOrgOptions as $opt) : ?>
              <option value="<?= (int) $opt['id'] ?>"<?= $orgIdCurrent === (int) $opt['id'] ? ' selected' : '' ?>><?= View::escape((string) $opt['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="dg-label">Neue Organisation anlegen
          <input class="dg-input" type="text" name="org_name_new" placeholder="z. B. Holding Muster GmbH" value="">
        </label>
        <label class="dg-label">Beziehung
          <select class="dg-input" name="firm_relation">
            <?php foreach (KdvCustomerRepository::FIRM_RELATIONS as $key => $label) : ?>
              <option value="<?= View::escape($key) ?>"<?= ($c['firm_relation'] ?? 'standalone') === $key ? ' selected' : '' ?>><?= View::escape($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="dg-label">Verknüpfte Firma
          <select class="dg-input" name="related_customer_id">
            <option value="0">— keine —</option>
            <?php foreach ($kdvFirmOptions as $firm) : ?>
              <?php
                $fid = (int) ($firm['id'] ?? 0);
                if ($fid < 1 || ($isEdit && $fid === (int) ($c['id'] ?? 0))) {
                    continue;
                }
              ?>
              <option value="<?= $fid ?>"<?= (int) ($c['related_customer_id'] ?? 0) === $fid ? ' selected' : '' ?>>
                <?= View::escape((string) ($firm['company_name'] ?? '') . ' (' . (string) ($firm['domain'] ?? '') . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="dg-label">Slot-Status
          <select class="dg-input" name="firm_slot_status">
            <?php foreach (KdvCustomerRepository::FIRM_SLOT_STATUSES as $key => $label) : ?>
              <option value="<?= View::escape($key) ?>"<?= ($c['firm_slot_status'] ?? 'active') === $key ? ' selected' : '' ?>><?= View::escape($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="dg-label">Gültig ab
          <input class="dg-input" type="date" name="effective_from" value="<?= View::escape((string) ($c['effective_from'] ?? '')) ?>">
        </label>
        <label class="dg-label">Gültig bis
          <input class="dg-input" type="date" name="effective_to" value="<?= View::escape((string) ($c['effective_to'] ?? '')) ?>">
        </label>
        <?php if (KdvCustomerRepository::gewinnermittlungColumnsReady()) : ?>
          <label class="dg-label">Gewinnermittlung
            <select class="dg-input" name="gewinnermittlung">
              <?php foreach (UmfirmierungService::GEWINNERMITTLUNG as $key => $label) : ?>
                <option value="<?= View::escape($key) ?>"<?= (($c['gewinnermittlung'] ?? '') === $key) ? ' selected' : '' ?>><?= View::escape($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="dg-label">Rechtsform
            <input class="dg-input" type="text" name="company_type" value="<?= View::escape((string) ($c['company_type'] ?? '')) ?>" placeholder="GmbH, Einzelunternehmen, …">
          </label>
          <label class="dg-label">Steuernummer-Hinweis
            <input class="dg-input" type="text" name="tax_number_note" value="<?= View::escape((string) ($c['tax_number_note'] ?? '')) ?>">
          </label>
        <?php endif; ?>
      </div>
      <?php if ($isEdit && (($c['firm_slot_status'] ?? 'active') === 'active')) : ?>
        <p class="dg-mt-3">
          <a class="dg-button" href="/app?page=kdv-umfirmierung&amp;from_id=<?= (int) ($c['id'] ?? 0) ?>">Umfirmierung starten…</a>
        </p>
        <label class="dg-field dg-field--checkbox dg-mt-3">
          <input type="checkbox" name="mf_make_archive_slot" value="1">
          <span>Als <strong>Archiv-Slot</strong> setzen (Umfirmierung Vorgänger): Slot „Archiv“, Preis 0 €, Gültig bis +<?= (int) MultiFirmaPricingService::ARCHIVE_DEFAULT_MONTHS ?> Monate falls leer. Beziehung → Vorgänger.</span>
        </label>
      <?php endif; ?>
      <?php if ($orgSiblings !== []) : ?>
        <p class="dg-field-hint dg-mt-3"><strong>Weitere Firmen dieser Organisation:</strong></p>
        <ul class="dg-muted">
          <?php foreach ($orgSiblings as $sib) : ?>
            <?php if ((int) ($sib['id'] ?? 0) === (int) ($c['id'] ?? 0)) {
                continue;
            } ?>
            <li>
              <a href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $sib['id'] ?>">
                <?= View::escape((string) ($sib['company_name'] ?? '') . ' — ' . (string) ($sib['domain'] ?? '')) ?>
              </a>
              (<?= View::escape(KdvCustomerRepository::FIRM_SLOT_STATUSES[(string) ($sib['firm_slot_status'] ?? 'active')] ?? (string) ($sib['firm_slot_status'] ?? '')) ?>)
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (KdvCustomerRepository::contactIdColumnReady()) :
      $kdvCrmContactId = (int) ($c['contact_id'] ?? 0);
      $kdvCrmContact = $kdvCrmContact ?? null;
      if ($kdvCrmContact === null && $kdvCrmContactId > 0 && class_exists('ContactRepository')) {
          $kdvCrmContact = ContactRepository::findById($kdvCrmContactId);
      }
      $kdvCrmContactLabel = '';
      if ($kdvCrmContact instanceof Contact) {
          $kdvCrmContactLabel = $kdvCrmContact->listLabel();
      } elseif ($kdvCrmContactId > 0) {
          $kdvCrmContactLabel = 'Kontakt #' . $kdvCrmContactId;
      }
    ?>
    <div class="dg-panel">
      <h2>CRM-Kontakt</h2>
      <p class="dg-field-hint">Verknüpfung mit dem Adressbuch dieser Instanz (Rechnungen, Anrufe, Post). Kein zweites Adressbuch.</p>
      <div class="dg-form-grid">
        <div class="dg-field dg-field--wide">
          <span>Kontakt suchen</span>
          <input type="hidden" name="contact_id" id="dg-kdv-contact-id" value="<?= $kdvCrmContactId > 0 ? $kdvCrmContactId : '' ?>">
          <div class="dg-btn-row">
            <input
              type="search"
              id="dg-kdv-contact-search"
              class="dg-field-grow"
              value="<?= View::escape($kdvCrmContactLabel) ?>"
              placeholder="Name, Firma oder E-Mail …"
              autocomplete="off"
            >
            <button type="button" class="dg-button" id="dg-kdv-contact-clear"<?= $kdvCrmContactId < 1 ? ' hidden' : '' ?>>Löschen</button>
            <?php if ($kdvCrmContactId > 0) : ?>
              <a class="dg-button" id="dg-kdv-contact-open" href="/app?page=kontakte&amp;id=<?= $kdvCrmContactId ?>">Öffnen</a>
            <?php else : ?>
              <a class="dg-button" id="dg-kdv-contact-open" href="/app?page=kontakte" hidden>Öffnen</a>
            <?php endif; ?>
          </div>
          <div id="dg-kdv-contact-results" class="dg-voucher-contact-results" hidden></div>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <div class="dg-panel">
      <h2>Ansprechpartner (Shop-Login = diese E-Mail)</h2>
      <div class="dg-form-grid">
        <label class="dg-label">Name
          <input class="dg-input" type="text" name="contact_name" value="<?= View::escape($c['contact_name'] ?? '') ?>">
        </label>
        <label class="dg-label">E-Mail
          <input class="dg-input" type="email" name="contact_email" value="<?= View::escape($c['contact_email'] ?? '') ?>">
        </label>
        <label class="dg-label">Telefon
          <input class="dg-input" type="tel" name="contact_phone" value="<?= View::escape($c['contact_phone'] ?? '') ?>">
        </label>
      </div>
    </div>

    <div class="dg-panel">
      <h2>Vertrag</h2>
      <?php
        $mfQuote = MultiFirmaPricingService::quote([
            'tariff' => (string) ($c['tariff'] ?? 'basic'),
            'org_id' => (int) ($c['org_id'] ?? 0),
            'customer_id' => (int) ($c['id'] ?? 0),
            'firm_slot_status' => (string) ($c['firm_slot_status'] ?? 'active'),
            'firm_relation' => (string) ($c['firm_relation'] ?? 'standalone'),
        ]);
      ?>
      <p class="dg-field-hint" id="dg-mf-price-hint">
        MF2-Vorschlag: <strong><?= View::escape(number_format((float) $mfQuote['monthly_net'], 2, ',', '.')) ?> €</strong>/Monat netto
        · Listenpreis <?= View::escape(number_format((float) $mfQuote['list_monthly_net'], 2, ',', '.')) ?> €
        · <?= View::escape((string) $mfQuote['label']) ?>
      </p>
      <div class="dg-form-grid">
        <label class="dg-label">Status
          <select class="dg-input" name="status">
            <?php foreach (KdvCustomerRepository::STATUSES as $key => $label): ?>
              <option value="<?= $key ?>" <?= ($c['status'] ?? 'neu') === $key ? 'selected' : '' ?>><?= View::escape($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="dg-label">Tarif
          <select class="dg-input" name="tariff" id="dg-kdv-tariff">
            <?php foreach (KdvCustomerRepository::TARIFFS as $key => $label): ?>
              <option value="<?= $key ?>" <?= ($c['tariff'] ?? 'basic') === $key ? 'selected' : '' ?>><?= View::escape($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="dg-label">Monatspreis (€)
          <input class="dg-input" type="number" step="0.01" min="0" name="monthly_price" id="dg-kdv-monthly-price" value="<?= number_format((float) ($c['monthly_price'] ?? 0), 2, '.', '') ?>">
        </label>
        <label class="dg-label">Abrechnungszyklus
          <select class="dg-input" name="billing_cycle">
            <option value="monatlich" <?= ($c['billing_cycle'] ?? 'monatlich') === 'monatlich' ? 'selected' : '' ?>>Monatlich</option>
            <option value="jaehrlich" <?= ($c['billing_cycle'] ?? '') === 'jaehrlich' ? 'selected' : '' ?>>Jährlich</option>
          </select>
        </label>
        <label class="dg-label">Vertragsbeginn
          <input class="dg-input" type="date" name="contract_start" value="<?= View::escape($c['contract_start'] ?? '') ?>">
        </label>
        <label class="dg-label">Vertragsende
          <input class="dg-input" type="date" name="contract_end" value="<?= View::escape($c['contract_end'] ?? '') ?>">
        </label>
      </div>
      <label class="dg-field dg-field--checkbox dg-mt-3">
        <input type="checkbox" name="mf_apply_price" value="1"<?= !$isEdit || (float) ($c['monthly_price'] ?? 0) <= 0 ? ' checked' : '' ?>>
        <span>Beim Speichern <strong>MF2-Preis übernehmen</strong> (Listenpreis bzw. −20 % Zusatzfirma / 0 € Archiv).</span>
      </label>
    </div>

    <div class="dg-panel">
      <h2>Shop-Konto-Passwort</h2>
      <p class="dg-field-hint"><?= View::escape(PasswordPolicy::hint()) ?> <?= $hasShopPw ? 'Es ist bereits ein Passwort gesetzt – leer lassen zum Behalten.' : 'Noch kein Shop-Login gesetzt.' ?></p>
      <div class="dg-form-grid">
        <label class="dg-label">Neues Passwort
          <input class="dg-input" type="password" name="shop_password" autocomplete="new-password">
        </label>
        <label class="dg-label">Passwort wiederholen
          <input class="dg-input" type="password" name="shop_password_confirm" autocomplete="new-password">
        </label>
      </div>
    </div>

    <div class="dg-panel">
      <h2>Notizen</h2>
      <textarea class="dg-input" name="notes" rows="4"><?= View::escape($c['notes'] ?? '') ?></textarea>
    </div>

    <?php if ($isEdit && (!empty($c['mailbox_email']) || !empty($c['mailbox_password']))): ?>
    <div class="dg-panel">
      <h2>Info-Postfach (KAS)</h2>
      <p class="dg-field-hint">Wird bei der automatischen Bereitstellung erzeugt und der Kundin per Install-Mail mitgeteilt.</p>
      <div class="dg-form-grid">
        <label class="dg-label">E-Mail
          <input class="dg-input" type="text" readonly value="<?= View::escape((string) ($c['mailbox_email'] ?? '')) ?>">
        </label>
        <label class="dg-label">Passwort
          <input class="dg-input" type="text" readonly value="<?= View::escape((string) ($c['mailbox_password'] ?? '')) ?>" style="font-family:monospace;">
        </label>
      </div>
      <?php if (!empty($c['mailbox_created_at'])): ?>
        <p class="dg-field-hint">Angelegt: <?= View::escape((string) $c['mailbox_created_at']) ?></p>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($isEdit) :
      $provLast = KdvProvisionGateService::lastResult((int) $c['id']);
      $provInstall = $provLast['install_url'] ?? null;
      if ($provInstall === null || $provInstall === '') {
          $provInstall = KdvProvisionGateService::suggestInstallUrl($c);
      }
      $statusLabel = KdvCustomerRepository::STATUSES[(string) ($c['status'] ?? '')] ?? (string) ($c['status'] ?? '');
    ?>
    <div class="dg-panel dg-kdv-provision-status">
      <h2>CRM-Bereitstellung (MF7)</h2>
      <p>
        Status:
        <strong><?= View::escape($statusLabel) ?></strong>
        <?php if (!empty($c['crm_version'])) : ?>
          · CRM-Version <?= View::escape((string) $c['crm_version']) ?>
        <?php endif; ?>
        <?php if (!empty($c['db_name'])) : ?>
          · DB <code><?= View::escape((string) $c['db_name']) ?></code>
        <?php endif; ?>
      </p>
      <?php if ($provInstall !== null && in_array((string) ($c['status'] ?? ''), ['neu', 'dns_pending', 'installiert'], true)) : ?>
        <p>
          Install-URL:
          <a href="<?= View::escape($provInstall) ?>" target="_blank" rel="noopener"><?= View::escape($provInstall) ?></a>
        </p>
      <?php endif; ?>
      <?php if ($provLast !== null) : ?>
        <p class="dg-field-hint">
          Letzter Lauf<?= $provLast['at'] !== '' ? ' (' . View::escape($provLast['at']) . ')' : '' ?>:
          <?= !empty($provLast['ok']) ? 'erfolgreich' : 'mit Fehlern / abgelehnt' ?>
          — <?= View::escape($provLast['message']) ?>
        </p>
        <?php if ($provLast['gate_failures'] !== []) : ?>
          <ul class="dg-muted">
            <?php foreach ($provLast['gate_failures'] as $gf) : ?>
              <li><code><?= View::escape((string) ($gf['code'] ?? '')) ?></code> <?= View::escape((string) ($gf['message'] ?? '')) ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php if ($provLast['steps'] !== []) : ?>
          <div class="dg-table-wrap dg-mt-2">
          <table class="dg-table">
            <thead><tr><th>Schritt</th><th>OK</th><th>Detail</th></tr></thead>
            <tbody>
              <?php foreach ($provLast['steps'] as $step) : ?>
                <tr>
                  <td><?= View::escape((string) ($step['step'] ?? '')) ?></td>
                  <td><?= !empty($step['ok']) ? '✓' : '✗' ?></td>
                  <td><?= View::escape((string) ($step['detail'] ?? '')) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>
        <?php endif; ?>
      <?php else : ?>
        <p class="dg-field-hint">Noch kein Provision-Lauf gespeichert.</p>
      <?php endif; ?>
      <?php if (in_array((string) ($c['status'] ?? ''), ['neu', 'dns_pending'], true)) : ?>
        <p class="dg-mt-3">
          <a class="dg-button" href="/app?page=kdv-provision&amp;id=<?= (int) $c['id'] ?>">CRM bereitstellen…</a>
        </p>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="dg-form-actions">
      <button class="dg-button dg-button--primary" type="submit">Speichern</button>
      <a class="dg-button" href="/app?page=kdv-kunden">Abbrechen</a>
      <?php if ($isEdit): ?>
        <?php if (in_array($c['status'] ?? '', ['neu', 'dns_pending'], true)): ?>
          <a class="dg-button" href="/app?page=kdv-provision&amp;id=<?= (int) $c['id'] ?>">CRM bereitstellen</a>
        <?php endif; ?>
        <a class="dg-button dg-button--danger" href="/app?page=kdv-kunden&amp;action=delete&amp;id=<?= (int) $c['id'] ?>&amp;_csrf=<?= View::escape(Csrf::token()) ?>"
           onclick="return confirm('SaaS-Kunde wirklich löschen?')">Löschen</a>
      <?php endif; ?>
    </div>
  </form>

  <?php if ($isEdit): ?>
  <div class="dg-panel dg-mt-5">
    <h2>Lizenz</h2>
    <?php if (!$licenseConfigured): ?>
      <p class="dg-alert dg-alert--warning">Lizenzserver-Token fehlt. Bitte unter KDV-Übersicht hinterlegen. Zuweisen lokal ist möglich; Sperre am Server braucht den Token.</p>
    <?php endif; ?>
    <p>Aktueller Key: <code><?= View::escape((string) ($c['license_key'] ?? '')) ?: '– noch keiner –' ?></code></p>
    <?php if (($c['status'] ?? '') === 'gesperrt'): ?>
      <p style="color:#dc3545;font-weight:600;">
        Gesperrt: <?= View::escape(KdvBlockReasons::label((string) ($c['block_reason'] ?? ''))) ?>
        <?php if (!empty($c['block_note'])): ?> — <?= View::escape((string) $c['block_note']) ?><?php endif; ?>
      </p>
      <p class="dg-field-hint"><?= View::escape(KdvBlockReasons::customerMessage((string) ($c['block_reason'] ?? ''), (string) ($c['block_note'] ?? ''))) ?></p>
    <?php endif; ?>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-3">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="issue">
      <label class="dg-label">Gültig bis (optional)
        <input class="dg-input" type="date" name="valid_to" style="max-width:220px;">
      </label>
      <button class="dg-button dg-button--primary" type="submit" onclick="return confirm('Neuen Lizenzschlüssel am Server anlegen und zuweisen?')">Neuen Key erzeugen</button>
    </form>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="assign">
      <label class="dg-label">Bestehenden Key zuweisen
        <input class="dg-input" type="text" name="license_key" placeholder="GS-XXXX-XXXX-XXXX-XXXX" value="<?= View::escape((string) ($c['license_key'] ?? '')) ?>" style="max-width:320px;font-family:monospace;">
      </label>
      <button class="dg-button" type="submit">Key zuweisen</button>
    </form>

    <?php if (($c['status'] ?? '') !== 'gesperrt'): ?>
    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4" style="border-top:1px solid #eee;padding-top:16px;">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="suspend">
      <h3>Sperren</h3>
      <div class="dg-form-grid">
        <label class="dg-label">Sperrgrund *
          <select class="dg-input" name="block_reason" required>
            <?php foreach (KdvBlockReasons::all() as $code => $meta): ?>
              <option value="<?= View::escape($code) ?>"><?= View::escape($meta['label']) ?><?= $meta['auto_reject'] ? ' (kein Entsperr-Mail)' : '' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="dg-label">Interne Notiz (optional)
          <input class="dg-input" type="text" name="block_note">
        </label>
      </div>
      <label class="dg-field dg-field--checkbox dg-mt-2 dg-mb-2">
        <input type="checkbox" name="skip_license_suspend" value="1"> Nur Akte sperren, Lizenz am Server nicht ändern
      </label>
      <button class="dg-button dg-button--danger" type="submit" onclick="return confirm('SaaS-Kunde wirklich sperren?')">Sperren</button>
    </form>
    <?php else: ?>
    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4" style="border-top:1px solid #eee;padding-top:16px;">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="unsuspend">
      <h3>Entsperren</h3>
      <label class="dg-field dg-field--checkbox dg-mt-2 dg-mb-2">
        <input type="checkbox" name="skip_license_activate" value="1"> Nur Akte entsperren, Lizenz am Server nicht ändern
      </label>
      <button class="dg-button dg-button--primary" type="submit">Entsperren</button>
    </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<?php if (KdvCustomerRepository::contactIdColumnReady()) : ?>
<script>
  window.dgKdvContactPicker = {
    apiUrl: '/api/writer-assist'
  };
</script>
<script src="<?= View::escape(Asset::url('/assets/js/kdv-contact-picker.js')) ?>" defer></script>
<?php endif; ?>
