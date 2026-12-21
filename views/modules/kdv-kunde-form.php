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
$pageTitle = $isEdit ? 'Kundenakte' : 'Neuer SaaS-Kunde';
$pageLead = $isEdit
    ? (string) ($c['company_name'] ?? '')
    : 'Akte für eine CRM-Instanz (Hosting-Kunde)';
?>
<div class="dg-wrap">
  <header class="dg-page-header<?= $isEdit ? ' dg-page-header--toolbar' : '' ?>">
    <div>
      <h1 class="dg-page-title"><?= View::escape($pageTitle) ?></h1>
      <p class="dg-lead"><?= View::escape($pageLead) ?></p>
    </div>
    <?php if ($isEdit) : ?>
      <div class="dg-page-header__actions">
        <a class="dg-button dg-button--back" href="/app?page=kdv-kunden">Zur Kundenliste</a>
      </div>
    <?php endif; ?>
  </header>

  <?php if (!empty($formError)): ?>
    <div class="dg-alert dg-alert--danger"><?= View::escape($formError) ?></div>
  <?php endif; ?>

  <form method="post" action="/app?page=kdv-kunden&amp;action=<?= $action ?><?= $isEdit ? '&amp;id=' . (int) $c['id'] : '' ?>" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

    <div class="dg-panel" id="kdv-akte-stammdaten">
      <h2>Stammdaten</h2>

      <h3 class="dg-subsection-title">Firmendaten</h3>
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
      <h3 class="dg-subsection-title">Organisation / Multi-Firma</h3>
      <p class="dg-field-hint">Verknüpfung im Betreiber-Register. Jede Domain = eigene CRM-Instanz und Datenbank.</p>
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
        <ul class="dg-list dg-muted">
          <?php foreach ($orgSiblings as $sib) : ?>
            <?php if ((int) ($sib['id'] ?? 0) === (int) ($c['id'] ?? 0)) {
                continue;
            } ?>
            <li>
              <a class="dg-button dg-button--small" href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $sib['id'] ?>">
                <?= View::escape((string) ($sib['company_name'] ?? '') . ' — ' . (string) ($sib['domain'] ?? '')) ?>
              </a>
              (<?= View::escape(KdvCustomerRepository::FIRM_SLOT_STATUSES[(string) ($sib['firm_slot_status'] ?? 'active')] ?? (string) ($sib['firm_slot_status'] ?? '')) ?>)
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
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
      <h3 class="dg-subsection-title">CRM-Kontakt</h3>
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
      <?php endif; ?>

      <h3 class="dg-subsection-title">Ansprechpartner (Shop-Login = diese E-Mail)</h3>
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

      <h3 class="dg-subsection-title">Vertrag</h3>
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
        Preisvorschlag: <strong><?= View::escape(number_format((float) $mfQuote['monthly_net'], 2, ',', '.')) ?> €</strong>/Monat netto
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
        <span>Beim Speichern <strong>Preisvorschlag übernehmen</strong> (Listenpreis bzw. −20 % Zusatzfirma / 0 € Archiv).</span>
      </label>

      <h3 class="dg-subsection-title">Shop-Konto-Passwort</h3>
      <p class="dg-field-hint"><?= View::escape(PasswordPolicy::hint()) ?> <?= $hasShopPw ? 'Es ist bereits ein Passwort gesetzt – leer lassen zum Behalten.' : 'Noch kein Shop-Login gesetzt.' ?></p>
      <div class="dg-form-grid">
        <label class="dg-label">Neues Passwort
          <input class="dg-input" type="password" name="shop_password" autocomplete="new-password">
        </label>
        <label class="dg-label">Passwort wiederholen
          <input class="dg-input" type="password" name="shop_password_confirm" autocomplete="new-password">
        </label>
      </div>

      <h3 class="dg-subsection-title">Notizen</h3>
      <div class="dg-field">
        <textarea class="dg-input" name="notes" rows="4"><?= View::escape($c['notes'] ?? '') ?></textarea>
      </div>
    </div>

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
  <?php
    $provLast = KdvProvisionGateService::lastResult((int) $c['id']);
    $provInstall = $provLast['install_url'] ?? null;
    if ($provInstall === null || $provInstall === '') {
        $provInstall = KdvProvisionGateService::suggestInstallUrl($c);
    }
    $statusLabel = KdvCustomerRepository::STATUSES[(string) ($c['status'] ?? '')] ?? (string) ($c['status'] ?? '');
  ?>
  <div class="dg-panel dg-mt-5 dg-kdv-provision-status" id="kdv-akte-instanz">
    <h2>Instanz</h2>
    <?php
      /** @var array{ok?: bool, reachable?: bool, label?: string, login_url?: string, status?: int, error?: string|null}|null $kdvReachabilityResult */
      $reach = is_array($kdvReachabilityResult ?? null) ? $kdvReachabilityResult : null;
      $reachLabel = is_array($reach) ? trim((string) ($reach['label'] ?? '')) : '';
      $reachOk = is_array($reach) && !empty($reach['reachable']);
      $reachError = is_array($reach) ? trim((string) ($reach['error'] ?? '')) : '';
      $reachBadgeClass = $reachOk ? 'dg-badge dg-badge--ok' : 'dg-badge dg-badge--error';
      if ($reachLabel === '') {
          $reachLabel = 'Nicht erreichbar';
      }

      /** @var array{ok?: bool, errors?: list<array{at?: string, message?: string}>, error?: string|null}|null $kdvCriticalErrorsResult */
      $crit = is_array($kdvCriticalErrorsResult ?? null) ? $kdvCriticalErrorsResult : null;
      $critOk = is_array($crit) && !empty($crit['ok']);
      $critList = $critOk && is_array($crit['errors'] ?? null) ? $crit['errors'] : [];
      $critError = is_array($crit) ? trim((string) ($crit['error'] ?? '')) : '';
    ?>
    <p>
      Erreichbarkeit:
      <span class="<?= View::escape($reachBadgeClass) ?>"><?= View::escape($reachLabel) ?></span>
      <?php if ($reachError !== '' && !$reachOk) : ?>
        <span class="dg-muted"><?= View::escape($reachError) ?></span>
      <?php endif; ?>
    </p>
    <p>
      Status:
      <strong><?= View::escape($statusLabel) ?></strong>
      <?php if (!empty($c['db_name'])) : ?>
        · DB <code><?= View::escape((string) $c['db_name']) ?></code>
      <?php endif; ?>
    </p>
    <p class="dg-field-hint">
      Ablauf:
      <?php
        $flowParts = [];
        $curStatus = (string) ($c['status'] ?? '');
        foreach (KdvCustomerRepository::STATUS_FLOW_UNTIL_INSTALLED as $flowKey) {
            $lab = KdvCustomerRepository::STATUSES[$flowKey] ?? $flowKey;
            $flowParts[] = $flowKey === $curStatus ? '[' . $lab . ']' : $lab;
        }
        echo View::escape(implode(' → ', $flowParts) . ' → Aktiv');
      ?>
    </p>
    <h3 class="dg-subsection-title">Kritische Fehlermeldungen</h3>
    <?php if ($critError !== '' && !$critOk) : ?>
      <p class="dg-muted"><?= View::escape($critError) ?></p>
    <?php elseif ($critList === []) : ?>
      <p class="dg-muted">Keine kritischen Fehlermeldungen.</p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead><tr><th>Zeit</th><th>Meldung</th></tr></thead>
          <tbody>
            <?php foreach ($critList as $errRow) : ?>
              <tr>
                <td><?= View::escape(View::formatDateTimeDeLabel((string) ($errRow['at'] ?? ''))) ?></td>
                <td><?= View::escape((string) ($errRow['message'] ?? '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <?php
      /** @var array{ok?: bool, attempts?: list<array<string, mixed>>, error?: string|null}|null $kdvLoginAttemptsResult */
      $loginAtt = is_array($kdvLoginAttemptsResult ?? null) ? $kdvLoginAttemptsResult : null;
      $loginAttOk = is_array($loginAtt) && !empty($loginAtt['ok']);
      $loginAttList = $loginAttOk && is_array($loginAtt['attempts'] ?? null) ? $loginAtt['attempts'] : [];
      $loginAttError = is_array($loginAtt) ? trim((string) ($loginAtt['error'] ?? '')) : '';
    ?>
    <h3 class="dg-subsection-title">Login-Schutz</h3>
    <p class="dg-field-hint">IP-Fehlversuche der Kundeninstanz (Sperre nur nach IP, nicht nach Benutzerkonto).</p>
    <?php if ($loginAttError !== '' && !$loginAttOk) : ?>
      <p class="dg-muted"><?= View::escape($loginAttError) ?></p>
    <?php elseif ($loginAttList === []) : ?>
      <p class="dg-muted">Keine IP-Fehlversuche.</p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th>IP</th>
              <th>15 Min.</th>
              <th>24 Std.</th>
              <th>Status</th>
              <th>Zuletzt</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($loginAttList as $attRow) : ?>
              <tr>
                <td><code><?= View::escape((string) ($attRow['ip'] ?? '')) ?></code></td>
                <td><?= (int) ($attRow['failures_15m'] ?? 0) ?></td>
                <td><?= (int) ($attRow['failures_24h'] ?? 0) ?></td>
                <td>
                  <?php
                    $attBlocked = !empty($attRow['blocked']);
                    $attBadge = $attBlocked ? 'dg-badge dg-badge--error' : 'dg-badge dg-badge--ok';
                    $attLabel = trim((string) ($attRow['status_label'] ?? '')) ?: ($attBlocked ? 'Gesperrt' : 'OK');
                  ?>
                  <span class="<?= View::escape($attBadge) ?>"><?= View::escape($attLabel) ?></span>
                </td>
                <td><?= View::escape(View::formatDateTimeDeLabel((string) ($attRow['last_at'] ?? ''))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?php
      $canClearLoginAttempts = trim((string) ($c['domain'] ?? '')) !== ''
          && trim((string) ($c['license_key'] ?? '')) !== '';
    ?>
    <?php if ($canClearLoginAttempts) : ?>
      <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-3">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="kdv_login_attempts_action" value="clear">
        <div class="dg-form-actions">
          <button
            class="dg-button"
            type="submit"
            onclick="return confirm('Alle IP-Fehlversuche der Kundeninstanz wirklich löschen und gesperrte IPs entsperren?')"
          >Fehlversuche löschen / IP entsperren</button>
        </div>
      </form>
    <?php endif; ?>

    <?php
      $dnsDomain = FirmSwitcherService::normalizeHost((string) ($c['domain'] ?? ''));
      $dnsIsManaged = $dnsDomain !== '' && KdvKundeSubdomain::isManagedAutoHost($dnsDomain, (int) $c['id']);
      $dnsShowWait = !$dnsIsManaged
          && $dnsDomain !== ''
          && !KdvKundeSubdomain::isPendingPlaceholder($dnsDomain)
          && in_array((string) ($c['status'] ?? ''), ['neu', 'dns_pending'], true);
      $dnsInstallReady = $provLast !== null && array_key_exists('install_ready', $provLast)
          ? !empty($provLast['install_ready'])
          : $dnsIsManaged;
      $dnsStatusKey = $provLast['dns_status'] ?? ($dnsIsManaged ? 'managed' : 'pending');
      $dnsInstructions = $dnsShowWait ? KdvWegBDnsService::buildInstructions($dnsDomain) : null;
    ?>
    <?php if ($dnsShowWait) : ?>
      <div class="dg-panel dg-mt-3" id="kdv-dns-warte">
        <h3 class="dg-subsection-title">
          <?= View::escape(KdvNeukundeCopy::labelDnsPendingTitle()) ?>
          <?php if ($dnsInstallReady) : ?>
            <span class="dg-badge dg-badge--ok">bereit</span>
          <?php else : ?>
            <span class="dg-badge dg-badge--pending">ausstehend</span>
          <?php endif; ?>
        </h3>
        <?php if ($dnsInstallReady) : ?>
          <p>Die Domain zeigt auf unseren Server. Die Installationsseite kann geöffnet werden.</p>
        <?php else : ?>
          <p>
            Solange der A-Record noch nicht auf unseren Server zeigt, bleibt die Installation in einem
            Wartezustand — das ist kein Fehler.
          </p>
          <?php if (is_array($dnsInstructions)) : ?>
            <p class="dg-field-hint"><?= View::escape((string) ($dnsInstructions['summary'] ?? '')) ?></p>
            <ul class="dg-list">
              <?php foreach (($dnsInstructions['steps'] ?? []) as $dnsStep) : ?>
                <li><?= View::escape((string) $dnsStep) ?></li>
              <?php endforeach; ?>
            </ul>
            <p>
              Ziel-IPv4: <code><?= View::escape((string) ($dnsInstructions['ipv4'] ?? '')) ?></code>
              <?php if (!empty($dnsInstructions['ipv6'])) : ?>
                · IPv6: <code><?= View::escape((string) $dnsInstructions['ipv6']) ?></code>
              <?php endif; ?>
            </p>
          <?php endif; ?>
        <?php endif; ?>
        <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-2">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="kdv_provision_action" value="dns_check">
          <div class="dg-form-actions">
            <button class="dg-button dg-button--primary" type="submit"><?= View::escape(KdvNeukundeCopy::labelDnsCheck()) ?></button>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <?php if ($provInstall !== null && in_array((string) ($c['status'] ?? ''), ['neu', 'dns_pending', 'installiert'], true)) : ?>
      <p>
        <?= View::escape(KdvNeukundeCopy::labelInstallPage()) ?>:
        <?php if ($dnsShowWait && !$dnsInstallReady) : ?>
          <span class="dg-badge dg-badge--pending">warten auf DNS</span>
          <code><?= View::escape($provInstall) ?></code>
        <?php else : ?>
          <a class="dg-button dg-button--small" href="<?= View::escape($provInstall) ?>" target="_blank" rel="noopener"><?= View::escape(KdvNeukundeCopy::labelInstallCta()) ?></a>
          <span class="dg-muted"><?= View::escape($provInstall) ?></span>
        <?php endif; ?>
      </p>
    <?php endif; ?>
    <?php if ($provLast !== null) : ?>
      <p class="dg-field-hint">
        Letzter Lauf<?= $provLast['at'] !== '' ? ' (' . View::escape($provLast['at']) . ')' : '' ?>:
        <?= !empty($provLast['ok']) ? 'erfolgreich' : 'mit Fehlern / abgelehnt' ?>
        — <?= View::escape($provLast['message']) ?>
        <?php if (!empty($dnsStatusKey) && $dnsStatusKey !== 'managed') : ?>
          · DNS: <?= View::escape($dnsStatusKey === 'ready' ? 'bereit' : 'ausstehend') ?>
        <?php endif; ?>
      </p>
      <?php if ($provLast['gate_failures'] !== []) : ?>
        <ul class="dg-list dg-muted">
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
      <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-2">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="kdv_provision_action" value="mark_installed">
        <div class="dg-form-actions">
          <button
            class="dg-button"
            type="submit"
            onclick="return confirm('Status wirklich auf „CRM installiert“ setzen? (nach erfolgreichem Installations-Assistenten)')"
          >Als CRM installiert markieren</button>
        </div>
      </form>
    <?php endif; ?>

    <?php if (!empty($c['mailbox_email']) || !empty($c['mailbox_password'])): ?>
      <h3 class="dg-subsection-title">Info-Postfach (KAS)</h3>
      <p class="dg-field-hint">Wird bei der automatischen Bereitstellung erzeugt und der Kundin per Install-Mail mitgeteilt.</p>
      <div class="dg-form-grid">
        <label class="dg-label">E-Mail
          <input class="dg-input" type="text" readonly value="<?= View::escape((string) ($c['mailbox_email'] ?? '')) ?>">
        </label>
        <label class="dg-label">Passwort
          <input class="dg-input" type="text" readonly value="<?= View::escape((string) ($c['mailbox_password'] ?? '')) ?>">
        </label>
      </div>
      <?php if (!empty($c['mailbox_created_at'])): ?>
        <p class="dg-field-hint">Angelegt: <?= View::escape(View::formatDateTimeDeLabel((string) $c['mailbox_created_at'])) ?></p>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="dg-panel dg-mt-5" id="kdv-akte-pflichtluecken">
    <h2>Pflichtlücken</h2>
    <?php
      /** @var array{ok?: bool, gaps?: list<array{key?: string, label?: string, message?: string}>, error?: string|null}|null $kdvFieldGapsResult */
      $gapsResult = is_array($kdvFieldGapsResult ?? null) ? $kdvFieldGapsResult : null;
      $gapsOk = is_array($gapsResult) && !empty($gapsResult['ok']);
      $gapsList = $gapsOk && is_array($gapsResult['gaps'] ?? null) ? $gapsResult['gaps'] : [];
      $gapsError = is_array($gapsResult) ? trim((string) ($gapsResult['error'] ?? '')) : '';

      /** @var array{ok?: bool, gaps?: list<array{key?: string, label?: string, message?: string}>, error?: string|null}|null $kdvProofGapsResult */
      $proofResult = is_array($kdvProofGapsResult ?? null) ? $kdvProofGapsResult : null;
      $proofOk = is_array($proofResult) && !empty($proofResult['ok']);
      $proofList = $proofOk && is_array($proofResult['gaps'] ?? null) ? $proofResult['gaps'] : [];
      $proofError = is_array($proofResult) ? trim((string) ($proofResult['error'] ?? '')) : '';
    ?>

    <h3 class="dg-subsection-title">Pflichtfelder</h3>
    <?php if ($gapsResult === null) : ?>
      <p class="dg-muted">Keine Prüfung gelaufen.</p>
    <?php elseif (!$gapsOk) : ?>
      <p class="dg-alert dg-alert--warning"><?= View::escape($gapsError !== '' ? $gapsError : 'Pflichtfelder der Kundeninstanz konnten nicht geladen werden.') ?></p>
    <?php elseif ($gapsList === []) : ?>
      <p class="dg-muted">Keine fehlenden Pflichtfelder.</p>
    <?php else : ?>
      <ul class="dg-list">
        <?php foreach ($gapsList as $gapRow) : ?>
          <?php
            $gapMsg = trim((string) ($gapRow['message'] ?? ''));
            if ($gapMsg === '') {
                $gapLabel = trim((string) ($gapRow['label'] ?? ''));
                $gapMsg = $gapLabel !== '' ? ($gapLabel . ' fehlt') : '';
            }
            if ($gapMsg === '') {
                continue;
            }
          ?>
          <li><?= View::escape($gapMsg) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h3 class="dg-subsection-title dg-mt-4">Pflichtnachweise</h3>
    <?php if ($proofResult === null) : ?>
      <p class="dg-muted">Keine Prüfung gelaufen.</p>
    <?php elseif (!$proofOk) : ?>
      <p class="dg-alert dg-alert--warning"><?= View::escape($proofError !== '' ? $proofError : 'Pflichtnachweise der Kundeninstanz konnten nicht geladen werden.') ?></p>
    <?php elseif ($proofList === []) : ?>
      <p class="dg-muted">Keine fehlenden Pflichtnachweise.</p>
    <?php else : ?>
      <ul class="dg-list">
        <?php foreach ($proofList as $proofRow) : ?>
          <?php
            $proofMsg = trim((string) ($proofRow['message'] ?? ''));
            if ($proofMsg === '') {
                $proofLabel = trim((string) ($proofRow['label'] ?? ''));
                $proofMsg = $proofLabel !== '' ? ($proofLabel . ' fehlt') : '';
            }
            if ($proofMsg === '') {
                continue;
            }
          ?>
          <li><?= View::escape($proofMsg) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="dg-panel dg-mt-5" id="kdv-akte-lizenz">
    <h2>Lizenz</h2>
    <?php
      $licBlocked = ((string) ($c['status'] ?? '')) === 'gesperrt';
      $licStatusLabel = $licBlocked ? 'Gesperrt' : 'Aktiv';
      $licBadgeClass = $licBlocked ? 'dg-badge dg-badge--error' : 'dg-badge dg-badge--ok';
      $licBlockReason = trim((string) ($c['block_reason'] ?? ''));
      $licBlockNote = trim((string) ($c['block_note'] ?? ''));
    ?>
    <?php if (!$licenseConfigured): ?>
      <p class="dg-alert dg-alert--warning">Lizenzserver-Token fehlt. Bitte unter KDV-Übersicht hinterlegen. Zuweisen lokal ist möglich; Sperre am Server braucht den Token.</p>
    <?php endif; ?>
    <p>
      Lizenzstatus:
      <span class="<?= View::escape($licBadgeClass) ?>"><?= View::escape($licStatusLabel) ?></span>
    </p>
    <?php if ($licBlocked): ?>
      <p class="dg-field-hint dg-field-hint--error">
        Sperrgrund: <?= View::escape(KdvBlockReasons::label($licBlockReason)) ?>
        <?php if ($licBlockNote !== ''): ?> — <?= View::escape($licBlockNote) ?><?php endif; ?>
      </p>
      <p class="dg-field-hint"><?= View::escape(KdvBlockReasons::customerMessage($licBlockReason, $licBlockNote)) ?></p>
    <?php endif; ?>
    <p>Aktueller Key: <code><?= View::escape((string) ($c['license_key'] ?? '')) ?: '– noch keiner –' ?></code></p>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-3">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="check">
      <div class="dg-form-actions">
        <button class="dg-button" type="submit">Lizenz prüfen/reparieren</button>
      </div>
    </form>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="suspend">
      <h3 class="dg-subsection-title">Sperren</h3>
      <div class="dg-form-grid">
        <label class="dg-label">Sperrgrund *
          <select class="dg-input" name="block_reason" required>
            <?php foreach (KdvBlockReasons::all() as $code => $meta): ?>
              <option value="<?= View::escape($code) ?>"<?= $licBlockReason === $code ? ' selected' : '' ?>><?= View::escape($meta['label']) ?><?= $meta['auto_reject'] ? ' (kein Entsperr-Mail)' : '' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="dg-label">Interne Notiz (optional)
          <input class="dg-input" type="text" name="block_note" value="<?= View::escape($licBlockNote) ?>">
        </label>
      </div>
      <label class="dg-field dg-field--checkbox dg-mt-2 dg-mb-2">
        <input type="checkbox" name="skip_license_suspend" value="1"> Nur Akte sperren, Lizenz am Server nicht ändern
      </label>
      <div class="dg-form-actions">
        <button class="dg-button dg-button--danger" type="submit" onclick="return confirm('SaaS-Kunde wirklich sperren?')">Sperren</button>
      </div>
    </form>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="unsuspend">
      <h3 class="dg-subsection-title">Entsperren</h3>
      <label class="dg-field dg-field--checkbox dg-mt-2 dg-mb-2">
        <input type="checkbox" name="skip_license_activate" value="1"> Nur Akte entsperren, Lizenz am Server nicht ändern
      </label>
      <div class="dg-form-actions">
        <button class="dg-button dg-button--primary" type="submit">Entsperren</button>
      </div>
    </form>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="issue">
      <h3 class="dg-subsection-title">Key erzeugen</h3>
      <label class="dg-label">Gültig bis (optional)
        <input class="dg-input" type="date" name="valid_to">
      </label>
      <div class="dg-form-actions">
        <button class="dg-button" type="submit" onclick="return confirm('Neuen Lizenzschlüssel am Server anlegen und zuweisen?')">Neuen Key erzeugen</button>
      </div>
    </form>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="assign">
      <h3 class="dg-subsection-title">Key zuweisen</h3>
      <label class="dg-label">Bestehenden Key zuweisen
        <input class="dg-input" type="text" name="license_key" placeholder="GS-XXXX-XXXX-XXXX-XXXX" value="<?= View::escape((string) ($c['license_key'] ?? '')) ?>">
      </label>
      <div class="dg-form-actions">
        <button class="dg-button" type="submit">Key zuweisen</button>
      </div>
    </form>
  </div>

  <div class="dg-panel dg-mt-5" id="kdv-akte-rechnungen">
    <h2>Rechnungen</h2>
    <?php
      $hostingInvoices = is_array($kdvHostingInvoices ?? null) ? $kdvHostingInvoices : [];
      $crmContactIdForInvoices = (int) ($c['contact_id'] ?? 0);
    ?>
    <p class="dg-field-hint">
      Hosting- und Lizenz-Rechnungen aus der Buchhaltung dieser Instanz zum verknüpften CRM-Kontakt
      (Nummer, Beschreibung oder Notiz mit Hosting-/Lizenz-Bezug). Kein neues Rechnungsmodul.
    </p>
    <?php if ($crmContactIdForInvoices <= 0) : ?>
      <p class="dg-muted">Kein CRM-Kontakt verknüpft — Rechnungen erscheinen erst nach Zuordnung im Panel Stammdaten.</p>
    <?php elseif ($hostingInvoices === []) : ?>
      <p class="dg-muted">Keine Hosting-/Lizenz-Rechnungen gefunden.</p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th>Datum</th>
              <th>Nummer / Bezug</th>
              <th class="dg-table__num">Betrag</th>
              <th>Status</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($hostingInvoices as $invRow) : ?>
              <tr>
                <td><?= View::escape(View::formatDateDeLabel((string) ($invRow['voucher_date'] ?? ''))) ?></td>
                <td><?= View::escape((string) ($invRow['reference'] ?? '—')) ?></td>
                <td class="dg-table__num"><?= View::escape((string) ($invRow['amount_label'] ?? '')) ?></td>
                <td>
                  <span class="dg-badge <?= View::escape((string) ($invRow['payment_badge_class'] ?? 'dg-badge--muted')) ?>">
                    <?= View::escape((string) ($invRow['payment_label'] ?? '')) ?>
                  </span>
                </td>
                <td class="dg-table__actions">
                  <?php if (!empty($invRow['open_url'])) : ?>
                    <div class="dg-table__actions-group">
                      <a class="dg-button dg-button--small" href="<?= View::escape((string) $invRow['open_url']) ?>">Öffnen</a>
                    </div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="dg-panel dg-mt-5" id="kdv-akte-kommunikation">
    <h2>Kommunikation</h2>
    <?php
      $komm = is_array($kdvCommunication ?? null) ? $kdvCommunication : [];
      $kommContactId = (int) ($komm['contact_id'] ?? $c['contact_id'] ?? 0);
      $kommCalls = is_array($komm['calls'] ?? null) ? $komm['calls'] : [];
      $kommMails = is_array($komm['mails'] ?? null) ? $komm['mails'] : [];
      $kommDocs = is_array($komm['documents'] ?? null) ? $komm['documents'] : [];
      $kommEmpty = class_exists('KdvContactCommunicationService')
        ? KdvContactCommunicationService::EMPTY_LABEL
        : 'Keine Einträge';
    ?>
    <p class="dg-field-hint">
      Telefonate, Mails und Briefe/Dokumente zum verknüpften CRM-Kontakt. Kein separates Ticket-System —
      Öffnen führt in die bestehende CRM-Ansicht.
    </p>
    <?php if ($kommContactId <= 0) : ?>
      <p class="dg-muted">Kein CRM-Kontakt verknüpft — Kommunikation erscheint erst nach Zuordnung im Panel Stammdaten.</p>
    <?php else : ?>
      <details class="dg-form-accordion" open>
        <summary class="dg-subsection-title">Telefonate</summary>
        <div class="dg-form-accordion__body">
          <?php if ($kommCalls === []) : ?>
            <p class="dg-muted"><?= View::escape($kommEmpty) ?></p>
          <?php else : ?>
            <div class="dg-table-wrap">
              <table class="dg-table dg-table--compact">
                <thead>
                  <tr>
                    <th>Zeit</th>
                    <th>Richtung</th>
                    <th>Nummer</th>
                    <th>Status</th>
                    <th>Dauer</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($kommCalls as $callRow) : ?>
                    <tr>
                      <td><?= View::escape(View::formatDateTimeDeLabel((string) ($callRow['started_at'] ?? ''))) ?></td>
                      <td><?= View::escape((string) ($callRow['direction_label'] ?? '')) ?></td>
                      <td><?= View::escape((string) ($callRow['phone'] ?? '—')) ?></td>
                      <td><?= View::escape((string) ($callRow['status'] ?? '')) ?></td>
                      <td><?= View::escape((string) ($callRow['duration_label'] ?? '—')) ?></td>
                      <td class="dg-table__actions">
                        <?php if (!empty($callRow['open_url'])) : ?>
                          <div class="dg-table__actions-group">
                            <a class="dg-button dg-button--small" href="<?= View::escape((string) $callRow['open_url']) ?>">Öffnen</a>
                          </div>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </details>

      <details class="dg-form-accordion">
        <summary class="dg-subsection-title">Mails</summary>
        <div class="dg-form-accordion__body">
          <?php if ($kommMails === []) : ?>
            <p class="dg-muted"><?= View::escape($kommEmpty) ?></p>
          <?php else : ?>
            <div class="dg-table-wrap">
              <table class="dg-table dg-table--compact">
                <thead>
                  <tr>
                    <th>Datum</th>
                    <th>Richtung</th>
                    <th>Betreff</th>
                    <th>Gegenstelle</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($kommMails as $mailRow) : ?>
                    <tr>
                      <td><?= View::escape(View::formatDateTimeDeLabel((string) ($mailRow['activity_at'] ?? ''))) ?></td>
                      <td><?= View::escape((string) ($mailRow['direction_label'] ?? '')) ?></td>
                      <td><?= View::escape((string) ($mailRow['subject'] ?? '')) ?></td>
                      <td><?= View::escape((string) ($mailRow['party'] ?? '—')) ?></td>
                      <td class="dg-table__actions">
                        <?php if (!empty($mailRow['open_url'])) : ?>
                          <div class="dg-table__actions-group">
                            <a class="dg-button dg-button--small" href="<?= View::escape((string) $mailRow['open_url']) ?>">Öffnen</a>
                          </div>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </details>

      <details class="dg-form-accordion">
        <summary class="dg-subsection-title">Briefe / Dokumente</summary>
        <div class="dg-form-accordion__body">
          <?php if ($kommDocs === []) : ?>
            <p class="dg-muted"><?= View::escape($kommEmpty) ?></p>
          <?php else : ?>
            <div class="dg-table-wrap">
              <table class="dg-table dg-table--compact">
                <thead>
                  <tr>
                    <th>Datum</th>
                    <th>Titel</th>
                    <th>Status</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($kommDocs as $docRow) : ?>
                    <tr>
                      <td><?= View::escape(View::formatDateTimeDeLabel((string) ($docRow['date'] ?? ''))) ?></td>
                      <td><?= View::escape((string) ($docRow['title'] ?? '')) ?></td>
                      <td><?= View::escape((string) (($docRow['status'] ?? '') !== '' ? $docRow['status'] : '—')) ?></td>
                      <td class="dg-table__actions">
                        <?php if (!empty($docRow['open_url'])) : ?>
                          <div class="dg-table__actions-group">
                            <a class="dg-button dg-button--small" href="<?= View::escape((string) $docRow['open_url']) ?>">Öffnen</a>
                          </div>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </details>
    <?php endif; ?>
  </div>

  <div class="dg-panel dg-mt-5" id="kdv-akte-support">
    <h2>Support</h2>
    <?php
      /** @var array{url?: string, source?: string}|null $kdvSupportView */
      $supportView = is_array($kdvSupportView ?? null) ? $kdvSupportView : null;
      $supportViewUrl = is_array($supportView)
          ? trim((string) ($supportView['url'] ?? ''))
          : '';
      if ($supportViewUrl === '') {
          $supportViewUrl = KdvSupportViewService::DEFAULT_URL;
      }
    ?>
    <div class="dg-btn-row">
      <a class="dg-button dg-button--primary"
         href="<?= View::escape($supportViewUrl) ?>"
         target="_blank"
         rel="noopener">Support-Ansicht öffnen</a>
    </div>
    <p class="dg-muted dg-mt-2">
      Öffnet die Support-Ansicht zum Bildschirm zuschauen in einem neuen Tab.
      Die Adresse kommt aus der Kundennotiz, der KDV-Einstellung oder dem Standard.
      Live-Übertragung startet erst, wenn der Kunde die Freigabe erteilt hat.
    </p>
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
