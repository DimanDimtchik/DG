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
$pageTitle = $isEdit ? KdvUiText::shown('Kundenakte') : KdvUiText::shown('Neuer SaaS-Kunde');
$pageLead = $isEdit
    ? (string) ($c['company_name'] ?? '')
    : KdvUiText::shown('Akte für eine CRM-Instanz (Hosting-Kunde)');
?>
<div class="dg-wrap">
  <header class="dg-page-header<?= $isEdit ? ' dg-page-header--toolbar' : '' ?>">
    <div>
      <h1 class="dg-page-title"><?= View::escape($pageTitle) ?></h1>
      <p class="dg-lead"><?= View::escape($pageLead) ?></p>
    </div>
    <?php if ($isEdit) : ?>
      <div class="dg-page-header__actions">
        <a class="dg-button dg-button--back" href="/app?page=kdv-kunden"><?= KdvUiText::e('Zur Kundenliste') ?></a>
      </div>
    <?php endif; ?>
  </header>

  <?php if (!empty($formError)): ?>
    <div class="dg-alert dg-alert--danger"><?= View::escape(KdvUiText::message((string) $formError)) ?></div>
  <?php endif; ?>

  <form method="post" action="/app?page=kdv-kunden&amp;action=<?= $action ?><?= $isEdit ? '&amp;id=' . (int) $c['id'] : '' ?>" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

    <div class="dg-panel" id="kdv-akte-stammdaten">
      <h2><?= KdvUiText::e('Stammdaten') ?></h2>

      <h3 class="dg-subsection-title"><?= KdvUiText::e('Firmendaten') ?></h3>
      <div class="dg-form-grid">
        <label class="dg-label"><?= KdvUiText::e('Firmenname *') ?>
          <input class="dg-input" type="text" name="company_name" value="<?= View::escape($c['company_name'] ?? '') ?>" required>
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'company_name';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Domain') ?>
          <input class="dg-input" type="text" name="domain" placeholder="<?= KdvUiText::e('kunde.de oder leer lassen') ?>" value="<?= View::escape($c['domain'] ?? '') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'domain';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Datenbank-Name') ?>
          <input class="dg-input" type="text" name="db_name" value="<?= View::escape($c['db_name'] ?? '') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'db_name';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('KAS-Login') ?>
          <input class="dg-input" type="text" name="kas_login" placeholder="w0123456" value="<?= View::escape($c['kas_login'] ?? '') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'kas_login';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <p class="dg-field-hint dg-mt-2">
        <?= KdvUiText::e('Ohne eigene Domain leer lassen — CRM erhält automatisch') ?>
        <code><?= View::escape($autoHintExample) ?></code>.
        <?php if ($autoLoginUrl !== null) : ?>
          <?= KdvUiText::e('Aktuelle Anmeldung:') ?>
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
      <h3 class="dg-subsection-title"><?= KdvUiText::e('Organisation / Multi-Firma') ?></h3>
      <p class="dg-field-hint"><?= KdvUiText::e('Verknüpfung im Betreiber-Register. Jede Domain = eigene CRM-Instanz und Datenbank.') ?></p>
      <div class="dg-form-grid">
        <label class="dg-label"><?= KdvUiText::e('Organisation') ?>
          <select class="dg-input" name="org_id">
            <option value="0"><?= KdvUiText::e('— keine —') ?></option>
            <?php foreach ($kdvOrgOptions as $opt) : ?>
              <option value="<?= (int) $opt['id'] ?>"<?= $orgIdCurrent === (int) $opt['id'] ? ' selected' : '' ?>><?= View::escape((string) $opt['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'org_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Neue Organisation anlegen') ?>
          <input class="dg-input" type="text" name="org_name_new" placeholder="<?= KdvUiText::e('z. B. Holding Muster GmbH') ?>" value="">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'org_name_new';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Beziehung') ?>
          <select class="dg-input" name="firm_relation">
            <?php foreach (KdvCustomerRepository::FIRM_RELATIONS as $key => $label) : ?>
              <option value="<?= View::escape($key) ?>"<?= ($c['firm_relation'] ?? 'standalone') === $key ? ' selected' : '' ?>><?= View::escape(KdvUiText::shown($label)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'firm_relation';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Verknüpfte Firma') ?>
          <select class="dg-input" name="related_customer_id">
            <option value="0"><?= KdvUiText::e('— keine —') ?></option>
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
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'related_customer_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Slot-Status') ?>
          <select class="dg-input" name="firm_slot_status">
            <?php foreach (KdvCustomerRepository::FIRM_SLOT_STATUSES as $key => $label) : ?>
              <option value="<?= View::escape($key) ?>"<?= ($c['firm_slot_status'] ?? 'active') === $key ? ' selected' : '' ?>><?= View::escape(KdvUiText::shown($label)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'firm_slot_status';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Gültig ab') ?>
          <input class="dg-input" type="date" name="effective_from" value="<?= View::escape((string) ($c['effective_from'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'effective_from';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Gültig bis') ?>
          <input class="dg-input" type="date" name="effective_to" value="<?= View::escape((string) ($c['effective_to'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'effective_to';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <?php if (KdvCustomerRepository::gewinnermittlungColumnsReady()) : ?>
          <label class="dg-label"><?= KdvUiText::e('Gewinnermittlung') ?>
            <select class="dg-input" name="gewinnermittlung">
              <?php foreach (UmfirmierungService::GEWINNERMITTLUNG as $key => $label) : ?>
                <option value="<?= View::escape($key) ?>"<?= (($c['gewinnermittlung'] ?? '') === $key) ? ' selected' : '' ?>><?= View::escape(KdvUiText::shown($label)) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'kdv-kunden';
          $helpFieldTab = '';
          $helpFieldName = 'gewinnermittlung';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-label"><?= KdvUiText::e('Rechtsform') ?>
            <input class="dg-input" type="text" name="company_type" value="<?= View::escape((string) ($c['company_type'] ?? '')) ?>" placeholder="<?= KdvUiText::e('GmbH, Einzelunternehmen, …') ?>">
          </label>
          <?php
          $helpFieldPage = 'kdv-kunden';
          $helpFieldTab = '';
          $helpFieldName = 'company_type';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-label"><?= KdvUiText::e('Steuernummer-Hinweis') ?>
            <input class="dg-input" type="text" name="tax_number_note" value="<?= View::escape((string) ($c['tax_number_note'] ?? '')) ?>">
          </label>
          <?php
          $helpFieldPage = 'kdv-kunden';
          $helpFieldTab = '';
          $helpFieldName = 'tax_number_note';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <?php endif; ?>
      </div>
      <?php if ($isEdit && (($c['firm_slot_status'] ?? 'active') === 'active')) : ?>
        <p class="dg-mt-3">
          <a class="dg-button" href="/app?page=kdv-umfirmierung&amp;from_id=<?= (int) ($c['id'] ?? 0) ?>"><?= KdvUiText::e('Umfirmierung starten…') ?></a>
        </p>
        <label class="dg-field dg-field--checkbox dg-mt-3">
          <input type="checkbox" name="mf_make_archive_slot" value="1">
          <span><?= View::escape(KdvUiText::message('Als Archiv-Slot setzen (Umfirmierung Vorgänger): Slot „Archiv“, Preis 0 €, Gültig bis +' . (int) MultiFirmaPricingService::ARCHIVE_DEFAULT_MONTHS . ' Monate falls leer. Beziehung → Vorgänger.')) ?></span>
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'mf_make_archive_slot';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <?php endif; ?>
      <?php if ($orgSiblings !== []) : ?>
        <p class="dg-field-hint dg-mt-3"><strong><?= KdvUiText::e('Weitere Firmen dieser Organisation:') ?></strong></p>
        <ul class="dg-list dg-muted">
          <?php foreach ($orgSiblings as $sib) : ?>
            <?php if ((int) ($sib['id'] ?? 0) === (int) ($c['id'] ?? 0)) {
                continue;
            } ?>
            <li>
              <a class="dg-button dg-button--small" href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $sib['id'] ?>">
                <?= View::escape((string) ($sib['company_name'] ?? '') . ' — ' . (string) ($sib['domain'] ?? '')) ?>
              </a>
              (<?= View::escape(KdvUiText::shown((string) (KdvCustomerRepository::FIRM_SLOT_STATUSES[(string) ($sib['firm_slot_status'] ?? 'active')] ?? (string) ($sib['firm_slot_status'] ?? '')))) ?>)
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
            $kdvCrmContactLabel = KdvUiText::message('Kontakt #' . $kdvCrmContactId);
        }
      ?>
      <h3 class="dg-subsection-title"><?= KdvUiText::e('CRM-Kontakt') ?></h3>
      <p class="dg-field-hint"><?= KdvUiText::e('Verknüpfung mit dem Adressbuch dieser Instanz (Rechnungen, Anrufe, Post). Kein zweites Adressbuch.') ?></p>
      <div class="dg-form-grid">
        <div class="dg-field dg-field--wide">
          <span><?= KdvUiText::e('Kontakt suchen') ?></span>
          <input type="hidden" name="contact_id" id="dg-kdv-contact-id" value="<?= $kdvCrmContactId > 0 ? $kdvCrmContactId : '' ?>">
          <div class="dg-btn-row">
            <input
              type="search"
              id="dg-kdv-contact-search"
              class="dg-field-grow"
              value="<?= View::escape($kdvCrmContactLabel) ?>"
              placeholder="<?= KdvUiText::e('Name, Firma oder E-Mail …') ?>"
              autocomplete="off"
            >
            <?php
            $helpFieldPage = 'kdv-kunden';
            $helpFieldTab = '';
            $helpFieldName = 'dg-kdv-contact-search';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <button type="button" class="dg-button" id="dg-kdv-contact-clear"<?= $kdvCrmContactId < 1 ? ' hidden' : '' ?>><?= KdvUiText::e('Löschen') ?></button>
            <?php if ($kdvCrmContactId > 0) : ?>
              <a class="dg-button" id="dg-kdv-contact-open" href="/app?page=kontakte&amp;id=<?= $kdvCrmContactId ?>"><?= KdvUiText::e('Öffnen') ?></a>
            <?php else : ?>
              <a class="dg-button" id="dg-kdv-contact-open" href="/app?page=kontakte" hidden><?= KdvUiText::e('Öffnen') ?></a>
            <?php endif; ?>
          </div>
          <div id="dg-kdv-contact-results" class="dg-voucher-contact-results" hidden></div>
        </div>
      </div>
      <?php endif; ?>

      <h3 class="dg-subsection-title"><?= KdvUiText::e('Ansprechpartner (Shop-Login = diese E-Mail)') ?></h3>
      <div class="dg-form-grid">
        <label class="dg-label"><?= KdvUiText::e('Name') ?>
          <input class="dg-input" type="text" name="contact_name" value="<?= View::escape($c['contact_name'] ?? '') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'contact_name';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('E-Mail') ?>
          <input class="dg-input" type="email" name="contact_email" value="<?= View::escape($c['contact_email'] ?? '') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'contact_email';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Telefon') ?>
          <input class="dg-input" type="tel" name="contact_phone" value="<?= View::escape($c['contact_phone'] ?? '') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'contact_phone';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>

      <h3 class="dg-subsection-title"><?= KdvUiText::e('Vertrag') ?></h3>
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
        <?= KdvUiText::e('Preisvorschlag:') ?> <strong><?= View::escape(number_format((float) $mfQuote['monthly_net'], 2, ',', '.')) ?> €</strong><?= KdvUiText::e('/Monat netto') ?>
        · <?= KdvUiText::e('Listenpreis') ?> <?= View::escape(number_format((float) $mfQuote['list_monthly_net'], 2, ',', '.')) ?> €
        · <?= View::escape(KdvUiText::message((string) $mfQuote['label'])) ?>
      </p>
      <div class="dg-form-grid">
        <label class="dg-label"><?= KdvUiText::e('Status') ?>
          <select class="dg-input" name="status">
            <?php foreach (KdvCustomerRepository::STATUSES as $key => $label): ?>
              <option value="<?= $key ?>" <?= ($c['status'] ?? 'neu') === $key ? 'selected' : '' ?>><?= View::escape(KdvUiText::shown($label)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'status';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Tarif') ?>
          <select class="dg-input" name="tariff" id="dg-kdv-tariff">
            <?php foreach (KdvCustomerRepository::TARIFFS as $key => $label): ?>
              <option value="<?= $key ?>" <?= ($c['tariff'] ?? 'basic') === $key ? 'selected' : '' ?>><?= View::escape(KdvUiText::shown($label)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'tariff';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Monatspreis (€)') ?>
          <input class="dg-input" type="number" step="0.01" min="0" name="monthly_price" id="dg-kdv-monthly-price" value="<?= number_format((float) ($c['monthly_price'] ?? 0), 2, '.', '') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'monthly_price';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Abrechnungszyklus') ?>
          <select class="dg-input" name="billing_cycle">
            <option value="monatlich" <?= ($c['billing_cycle'] ?? 'monatlich') === 'monatlich' ? 'selected' : '' ?>><?= KdvUiText::e('Monatlich') ?></option>
            <option value="jaehrlich" <?= ($c['billing_cycle'] ?? '') === 'jaehrlich' ? 'selected' : '' ?>><?= KdvUiText::e('Jährlich') ?></option>
          </select>
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'billing_cycle';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Vertragsbeginn') ?>
          <input class="dg-input" type="date" name="contract_start" value="<?= View::escape($c['contract_start'] ?? '') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'contract_start';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Vertragsende') ?>
          <input class="dg-input" type="date" name="contract_end" value="<?= View::escape($c['contract_end'] ?? '') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'contract_end';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <label class="dg-field dg-field--checkbox dg-mt-3">
        <input type="checkbox" name="mf_apply_price" value="1"<?= !$isEdit || (float) ($c['monthly_price'] ?? 0) <= 0 ? ' checked' : '' ?>>
        <span><?= KdvUiText::e('Beim Speichern') ?> <strong><?= KdvUiText::e('Preisvorschlag übernehmen') ?></strong> <?= KdvUiText::e('(Listenpreis bzw. −20 % Zusatzfirma / 0 € Archiv).') ?></span>
      </label>
      <?php
      $helpFieldPage = 'kdv-kunden';
      $helpFieldTab = '';
      $helpFieldName = 'mf_apply_price';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>

      <h3 class="dg-subsection-title"><?= KdvUiText::e('Shop-Konto-Passwort') ?></h3>
      <p class="dg-field-hint"><?= View::escape(PasswordPolicy::hint()) ?> <?= $hasShopPw ? KdvUiText::shown('Es ist bereits ein Passwort gesetzt – leer lassen zum Behalten.') : KdvUiText::shown('Noch kein Shop-Login gesetzt.') ?></p>
      <div class="dg-form-grid">
        <label class="dg-label"><?= KdvUiText::e('Neues Passwort') ?>
          <input class="dg-input" type="password" name="shop_password" autocomplete="new-password">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'shop_password';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Passwort wiederholen') ?>
          <input class="dg-input" type="password" name="shop_password_confirm" autocomplete="new-password">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'shop_password_confirm';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>

      <h3 class="dg-subsection-title"><?= KdvUiText::e('Notizen') ?></h3>
      <div class="dg-field">
        <textarea class="dg-input" name="notes" rows="4"><?= View::escape($c['notes'] ?? '') ?></textarea>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'notes';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>

    <div class="dg-form-actions">
      <button class="dg-button dg-button--primary" type="submit"><?= KdvUiText::e('Speichern') ?></button>
      <a class="dg-button" href="/app?page=kdv-kunden"><?= KdvUiText::e('Abbrechen') ?></a>
      <?php if ($isEdit): ?>
        <?php if (in_array($c['status'] ?? '', ['neu', 'dns_pending'], true)): ?>
          <a class="dg-button" href="/app?page=kdv-provision&amp;id=<?= (int) $c['id'] ?>"><?= KdvUiText::e('CRM bereitstellen') ?></a>
        <?php endif; ?>
        <a class="dg-button dg-button--danger" href="/app?page=kdv-kunden&amp;action=delete&amp;id=<?= (int) $c['id'] ?>&amp;_csrf=<?= View::escape(Csrf::token()) ?>"
           onclick="return confirm(<?= KdvUiText::confirmJs('SaaS-Kunde wirklich löschen?') ?>)"><?= KdvUiText::e('Löschen') ?></a>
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
    <h2><?= KdvUiText::e('Instanz') ?></h2>
    <?php
      /** @var array{ok?: bool, reachable?: bool, label?: string, login_url?: string, status?: int, error?: string|null}|null $kdvReachabilityResult */
      $reach = is_array($kdvReachabilityResult ?? null) ? $kdvReachabilityResult : null;
      $reachLabel = is_array($reach) ? trim((string) ($reach['label'] ?? '')) : '';
      $reachOk = is_array($reach) && !empty($reach['reachable']);
      $reachError = is_array($reach) ? trim((string) ($reach['error'] ?? '')) : '';
      $reachBadgeClass = $reachOk ? 'dg-badge dg-badge--ok' : 'dg-badge dg-badge--error';
      if ($reachLabel === '') {
          $reachLabel = KdvUiText::shown('Nicht erreichbar');
      }

      /** @var array{ok?: bool, errors?: list<array{at?: string, message?: string}>, error?: string|null}|null $kdvCriticalErrorsResult */
      $crit = is_array($kdvCriticalErrorsResult ?? null) ? $kdvCriticalErrorsResult : null;
      $critOk = is_array($crit) && !empty($crit['ok']);
      $critList = $critOk && is_array($crit['errors'] ?? null) ? $crit['errors'] : [];
      $critError = is_array($crit) ? trim((string) ($crit['error'] ?? '')) : '';
    ?>
    <p>
      <?= KdvUiText::e('Erreichbarkeit:') ?>
      <span class="<?= View::escape($reachBadgeClass) ?>"><?= View::escape(KdvUiText::shown($reachLabel)) ?></span>
      <?php if ($reachError !== '' && !$reachOk) : ?>
        <span class="dg-muted"><?= View::escape(KdvUiText::message($reachError)) ?></span>
      <?php endif; ?>
    </p>
    <p>
      <?= KdvUiText::e('Status:') ?>
      <strong><?= View::escape(KdvUiText::shown($statusLabel)) ?></strong>
      <?php if (!empty($c['db_name'])) : ?>
        <?= KdvUiText::e('· DB') ?> <code><?= View::escape((string) $c['db_name']) ?></code>
      <?php endif; ?>
    </p>
    <p class="dg-field-hint">
      <?= KdvUiText::e('Ablauf:') ?>
      <?php
        $flowParts = [];
        $curStatus = (string) ($c['status'] ?? '');
        foreach (KdvCustomerRepository::STATUS_FLOW_UNTIL_INSTALLED as $flowKey) {
            $lab = KdvUiText::shown((string) (KdvCustomerRepository::STATUSES[$flowKey] ?? $flowKey));
            $flowParts[] = $flowKey === $curStatus ? '[' . $lab . ']' : $lab;
        }
        echo View::escape(implode(' → ', $flowParts) . ' → ' . KdvUiText::shown('Aktiv'));
      ?>
    </p>
    <h3 class="dg-subsection-title"><?= KdvUiText::e('Kritische Fehlermeldungen') ?></h3>
    <?php if ($critError !== '' && !$critOk) : ?>
      <p class="dg-muted"><?= View::escape(KdvUiText::message($critError)) ?></p>
    <?php elseif ($critList === []) : ?>
      <p class="dg-muted"><?= KdvUiText::e('Keine kritischen Fehlermeldungen.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead><tr><th><?= KdvUiText::e('Zeit') ?></th><th><?= KdvUiText::e('Meldung') ?></th></tr></thead>
          <tbody>
            <?php foreach ($critList as $errRow) : ?>
              <tr>
                <td><?= View::escape(View::formatDateTimeLabel((string) ($errRow['at'] ?? ''))) ?></td>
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
    <h3 class="dg-subsection-title"><?= KdvUiText::e('Login-Schutz') ?></h3>
    <p class="dg-field-hint"><?= KdvUiText::e('IP-Fehlversuche der Kundeninstanz (Sperre nur nach IP, nicht nach Benutzerkonto).') ?></p>
    <?php if ($loginAttError !== '' && !$loginAttOk) : ?>
      <p class="dg-muted"><?= View::escape(KdvUiText::message($loginAttError)) ?></p>
    <?php elseif ($loginAttList === []) : ?>
      <p class="dg-muted"><?= KdvUiText::e('Keine IP-Fehlversuche.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th>IP</th>
              <th><?= KdvUiText::e('15 Min.') ?></th>
              <th><?= KdvUiText::e('24 Std.') ?></th>
              <th><?= KdvUiText::e('Status') ?></th>
              <th><?= KdvUiText::e('Zuletzt') ?></th>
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
                    $attLabel = trim((string) ($attRow['status_label'] ?? '')) ?: ($attBlocked ? KdvUiText::shown('Gesperrt') : KdvUiText::shown('OK'));
                  ?>
                  <span class="<?= View::escape($attBadge) ?>"><?= View::escape(KdvUiText::shown($attLabel)) ?></span>
                </td>
                <td><?= View::escape(View::formatDateTimeLabel((string) ($attRow['last_at'] ?? ''))) ?></td>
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
            onclick="return confirm(<?= KdvUiText::confirmJs('Alle IP-Fehlversuche der Kundeninstanz wirklich löschen und gesperrte IPs entsperren?') ?>)"
          ><?= KdvUiText::e('Fehlversuche löschen / IP entsperren') ?></button>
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
          <?= View::escape(KdvUiText::shown(KdvNeukundeCopy::labelDnsPendingTitle())) ?>
          <?php if ($dnsInstallReady) : ?>
            <span class="dg-badge dg-badge--ok"><?= KdvUiText::e('bereit') ?></span>
          <?php else : ?>
            <span class="dg-badge dg-badge--pending"><?= KdvUiText::e('ausstehend') ?></span>
          <?php endif; ?>
        </h3>
        <?php if ($dnsInstallReady) : ?>
          <p><?= KdvUiText::e('Die Domain zeigt auf unseren Server. Die Installationsseite kann geöffnet werden.') ?></p>
        <?php else : ?>
          <p>
            <?= KdvUiText::e('Solange der A-Record noch nicht auf unseren Server zeigt, bleibt die Installation in einem Wartezustand — das ist kein Fehler.') ?>
          </p>
          <?php if (is_array($dnsInstructions)) : ?>
            <p class="dg-field-hint"><?= View::escape(KdvUiText::message((string) ($dnsInstructions['summary'] ?? ''))) ?></p>
            <ul class="dg-list">
              <?php foreach (($dnsInstructions['steps'] ?? []) as $dnsStep) : ?>
                <li><?= View::escape(KdvUiText::message((string) $dnsStep)) ?></li>
              <?php endforeach; ?>
            </ul>
            <p>
              <?= KdvUiText::e('Ziel-IPv4:') ?> <code><?= View::escape((string) ($dnsInstructions['ipv4'] ?? '')) ?></code>
              <?php if (!empty($dnsInstructions['ipv6'])) : ?>
                <?= KdvUiText::e('· IPv6:') ?> <code><?= View::escape((string) $dnsInstructions['ipv6']) ?></code>
              <?php endif; ?>
            </p>
          <?php endif; ?>
        <?php endif; ?>
        <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-2">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="kdv_provision_action" value="dns_check">
          <div class="dg-form-actions">
            <button class="dg-button dg-button--primary" type="submit"><?= View::escape(KdvUiText::shown(KdvNeukundeCopy::labelDnsCheck())) ?></button>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <?php if ($provInstall !== null && in_array((string) ($c['status'] ?? ''), ['neu', 'dns_pending', 'installiert'], true)) : ?>
      <p>
        <?= View::escape(KdvUiText::shown(KdvNeukundeCopy::labelInstallPage())) ?>:
        <?php if ($dnsShowWait && !$dnsInstallReady) : ?>
          <span class="dg-badge dg-badge--pending"><?= KdvUiText::e('warten auf DNS') ?></span>
          <code><?= View::escape($provInstall) ?></code>
        <?php else : ?>
          <a class="dg-button dg-button--small" href="<?= View::escape($provInstall) ?>" target="_blank" rel="noopener"><?= View::escape(KdvUiText::shown(KdvNeukundeCopy::labelInstallCta())) ?></a>
          <span class="dg-muted"><?= View::escape($provInstall) ?></span>
        <?php endif; ?>
      </p>
    <?php endif; ?>
    <?php if ($provLast !== null) : ?>
      <p class="dg-field-hint">
        <?= KdvUiText::e('Letzter Lauf') ?><?= $provLast['at'] !== '' ? ' (' . View::escape($provLast['at']) . ')' : '' ?>:
        <?= !empty($provLast['ok']) ? KdvUiText::shown('erfolgreich') : KdvUiText::shown('mit Fehlern / abgelehnt') ?>
        — <?= View::escape(KdvUiText::message((string) $provLast['message'])) ?>
        <?php if (!empty($dnsStatusKey) && $dnsStatusKey !== 'managed') : ?>
          <?= KdvUiText::e('· DNS:') ?> <?= View::escape($dnsStatusKey === 'ready' ? KdvUiText::shown('bereit') : KdvUiText::shown('ausstehend')) ?>
        <?php endif; ?>
      </p>
      <?php if ($provLast['gate_failures'] !== []) : ?>
        <ul class="dg-list dg-muted">
          <?php foreach ($provLast['gate_failures'] as $gf) : ?>
            <li><code><?= View::escape((string) ($gf['code'] ?? '')) ?></code> <?= View::escape(KdvUiText::message((string) ($gf['message'] ?? ''))) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if ($provLast['steps'] !== []) : ?>
        <div class="dg-table-wrap dg-mt-2">
        <table class="dg-table">
          <thead><tr><th><?= KdvUiText::e('Schritt') ?></th><th><?= KdvUiText::e('OK') ?></th><th><?= KdvUiText::e('Detail') ?></th></tr></thead>
          <tbody>
            <?php foreach ($provLast['steps'] as $step) : ?>
              <tr>
                <td><?= View::escape(KdvUiText::shown((string) ($step['step'] ?? ''))) ?></td>
                <td><?= !empty($step['ok']) ? '✓' : '✗' ?></td>
                <td><?= View::escape(KdvUiText::message((string) ($step['detail'] ?? ''))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>
    <?php else : ?>
      <p class="dg-field-hint"><?= KdvUiText::e('Noch kein Provision-Lauf gespeichert.') ?></p>
    <?php endif; ?>
    <?php if (in_array((string) ($c['status'] ?? ''), ['neu', 'dns_pending'], true)) : ?>
      <p class="dg-mt-3">
        <a class="dg-button" href="/app?page=kdv-provision&amp;id=<?= (int) $c['id'] ?>"><?= KdvUiText::e('CRM bereitstellen…') ?></a>
      </p>
      <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-2">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="kdv_provision_action" value="mark_installed">
        <div class="dg-form-actions">
          <button
            class="dg-button"
            type="submit"
            onclick="return confirm(<?= KdvUiText::confirmJs('Status wirklich auf „CRM installiert“ setzen? (nach erfolgreichem Installations-Assistenten)') ?>)"
          ><?= KdvUiText::e('Als CRM installiert markieren') ?></button>
        </div>
      </form>
    <?php endif; ?>

    <?php if (!empty($c['mailbox_email']) || !empty($c['mailbox_password'])): ?>
      <h3 class="dg-subsection-title"><?= KdvUiText::e('Info-Postfach (KAS)') ?></h3>
      <p class="dg-field-hint"><?= KdvUiText::e('Wird bei der automatischen Bereitstellung erzeugt und der Kundin per Install-Mail mitgeteilt.') ?></p>
      <div class="dg-form-grid">
        <label class="dg-label"><?= KdvUiText::e('E-Mail') ?>
          <input class="dg-input" type="text" readonly value="<?= View::escape((string) ($c['mailbox_email'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'dg-input';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Passwort') ?>
          <input class="dg-input" type="text" readonly value="<?= View::escape((string) ($c['mailbox_password'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'dg-input';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <?php if (!empty($c['mailbox_created_at'])): ?>
        <p class="dg-field-hint"><?= KdvUiText::e('Angelegt:') ?> <?= View::escape(View::formatDateTimeLabel((string) $c['mailbox_created_at'])) ?></p>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="dg-panel dg-mt-5" id="kdv-akte-pflichtluecken">
    <h2><?= KdvUiText::e('Pflichtlücken') ?></h2>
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

    <h3 class="dg-subsection-title"><?= KdvUiText::e('Pflichtfelder') ?></h3>
    <?php if ($gapsResult === null) : ?>
      <p class="dg-muted"><?= KdvUiText::e('Keine Prüfung gelaufen.') ?></p>
    <?php elseif (!$gapsOk) : ?>
      <p class="dg-alert dg-alert--warning"><?= View::escape(KdvUiText::message($gapsError !== '' ? $gapsError : 'Pflichtfelder der Kundeninstanz konnten nicht geladen werden.')) ?></p>
    <?php elseif ($gapsList === []) : ?>
      <p class="dg-muted"><?= KdvUiText::e('Keine fehlenden Pflichtfelder.') ?></p>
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
          <li><?= View::escape(KdvUiText::message($gapMsg)) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h3 class="dg-subsection-title dg-mt-4"><?= KdvUiText::e('Pflichtnachweise') ?></h3>
    <?php if ($proofResult === null) : ?>
      <p class="dg-muted"><?= KdvUiText::e('Keine Prüfung gelaufen.') ?></p>
    <?php elseif (!$proofOk) : ?>
      <p class="dg-alert dg-alert--warning"><?= View::escape(KdvUiText::message($proofError !== '' ? $proofError : 'Pflichtnachweise der Kundeninstanz konnten nicht geladen werden.')) ?></p>
    <?php elseif ($proofList === []) : ?>
      <p class="dg-muted"><?= KdvUiText::e('Keine fehlenden Pflichtnachweise.') ?></p>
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
          <li><?= View::escape(KdvUiText::message($proofMsg)) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="dg-panel dg-mt-5" id="kdv-akte-lizenz">
    <h2><?= KdvUiText::e('Lizenz') ?></h2>
    <?php
      $licBlocked = ((string) ($c['status'] ?? '')) === 'gesperrt';
      $licStatusLabel = $licBlocked ? KdvUiText::shown('Gesperrt') : KdvUiText::shown('Aktiv');
      $licBadgeClass = $licBlocked ? 'dg-badge dg-badge--error' : 'dg-badge dg-badge--ok';
      $licBlockReason = trim((string) ($c['block_reason'] ?? ''));
      $licBlockNote = trim((string) ($c['block_note'] ?? ''));
    ?>
    <?php if (!$licenseConfigured): ?>
      <p class="dg-alert dg-alert--warning"><?= KdvUiText::e('Lizenzserver-Token fehlt. Bitte unter KDV-Übersicht hinterlegen. Zuweisen lokal ist möglich; Sperre am Server braucht den Token.') ?></p>
    <?php endif; ?>
    <p>
      <?= KdvUiText::e('Lizenzstatus:') ?>
      <span class="<?= View::escape($licBadgeClass) ?>"><?= View::escape($licStatusLabel) ?></span>
    </p>
    <?php if ($licBlocked): ?>
      <p class="dg-field-hint dg-field-hint--error">
        <?= KdvUiText::e('Sperrgrund:') ?> <?= View::escape(KdvUiText::shown(KdvBlockReasons::label($licBlockReason))) ?>
        <?php if ($licBlockNote !== ''): ?> — <?= View::escape($licBlockNote) ?><?php endif; ?>
      </p>
      <p class="dg-field-hint"><?= View::escape(KdvUiText::message(KdvBlockReasons::customerMessage($licBlockReason, $licBlockNote))) ?></p>
    <?php endif; ?>
    <p><?= KdvUiText::e('Aktueller Key:') ?> <code><?= View::escape((string) ($c['license_key'] ?? '')) ?: KdvUiText::shown('– noch keiner –') ?></code></p>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-3">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="check">
      <div class="dg-form-actions">
        <button class="dg-button" type="submit"><?= KdvUiText::e('Lizenz prüfen/reparieren') ?></button>
      </div>
    </form>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="suspend">
      <h3 class="dg-subsection-title"><?= KdvUiText::e('Sperren') ?></h3>
      <div class="dg-form-grid">
        <label class="dg-label"><?= KdvUiText::e('Sperrgrund *') ?>
          <select class="dg-input" name="block_reason" required>
            <?php foreach (KdvBlockReasons::all() as $code => $meta): ?>
              <option value="<?= View::escape($code) ?>"<?= $licBlockReason === $code ? ' selected' : '' ?>><?= View::escape(KdvUiText::shown((string) $meta['label'])) ?><?= $meta['auto_reject'] ? ' ' . KdvUiText::e('(kein Entsperr-Mail)') : '' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'block_reason';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Interne Notiz (optional)') ?>
          <input class="dg-input" type="text" name="block_note" value="<?= View::escape($licBlockNote) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-kunden';
        $helpFieldTab = '';
        $helpFieldName = 'block_note';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <label class="dg-field dg-field--checkbox dg-mt-2 dg-mb-2">
        <input type="checkbox" name="skip_license_suspend" value="1"> <?= KdvUiText::e('Nur Akte sperren, Lizenz am Server nicht ändern') ?>
      </label>
      <?php
      $helpFieldPage = 'kdv-kunden';
      $helpFieldTab = '';
      $helpFieldName = 'skip_license_suspend';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-form-actions">
        <button class="dg-button dg-button--danger" type="submit" onclick="return confirm(<?= KdvUiText::confirmJs('SaaS-Kunde wirklich sperren?') ?>)"><?= KdvUiText::e('Sperren') ?></button>
      </div>
    </form>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="unsuspend">
      <h3 class="dg-subsection-title"><?= KdvUiText::e('Entsperren') ?></h3>
      <label class="dg-field dg-field--checkbox dg-mt-2 dg-mb-2">
        <input type="checkbox" name="skip_license_activate" value="1"> <?= KdvUiText::e('Nur Akte entsperren, Lizenz am Server nicht ändern') ?>
      </label>
      <?php
      $helpFieldPage = 'kdv-kunden';
      $helpFieldTab = '';
      $helpFieldName = 'skip_license_activate';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-form-actions">
        <button class="dg-button dg-button--primary" type="submit"><?= KdvUiText::e('Entsperren') ?></button>
      </div>
    </form>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="issue">
      <h3 class="dg-subsection-title"><?= KdvUiText::e('Key erzeugen') ?></h3>
      <label class="dg-label"><?= KdvUiText::e('Gültig bis (optional)') ?>
        <input class="dg-input" type="date" name="valid_to">
      </label>
      <?php
      $helpFieldPage = 'kdv-kunden';
      $helpFieldTab = '';
      $helpFieldName = 'valid_to';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-form-actions">
        <button class="dg-button" type="submit" onclick="return confirm(<?= KdvUiText::confirmJs('Neuen Lizenzschlüssel am Server anlegen und zuweisen?') ?>)"><?= KdvUiText::e('Neuen Key erzeugen') ?></button>
      </div>
    </form>

    <form method="post" action="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= (int) $c['id'] ?>" class="dg-form dg-mt-4">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="kdv_license_action" value="assign">
      <h3 class="dg-subsection-title"><?= KdvUiText::e('Key zuweisen') ?></h3>
      <label class="dg-label"><?= KdvUiText::e('Bestehenden Key zuweisen') ?>
        <input class="dg-input" type="text" name="license_key" placeholder="GS-XXXX-XXXX-XXXX-XXXX" value="<?= View::escape((string) ($c['license_key'] ?? '')) ?>">
      </label>
      <?php
      $helpFieldPage = 'kdv-kunden';
      $helpFieldTab = '';
      $helpFieldName = 'license_key';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-form-actions">
        <button class="dg-button" type="submit"><?= KdvUiText::e('Key zuweisen') ?></button>
      </div>
    </form>
  </div>

  <div class="dg-panel dg-mt-5" id="kdv-akte-rechnungen">
    <h2><?= KdvUiText::e('Rechnungen') ?></h2>
    <?php
      $hostingInvoices = is_array($kdvHostingInvoices ?? null) ? $kdvHostingInvoices : [];
      $crmContactIdForInvoices = (int) ($c['contact_id'] ?? 0);
    ?>
    <p class="dg-field-hint">
      <?= KdvUiText::e('Hosting- und Lizenz-Rechnungen aus der Buchhaltung dieser Instanz zum verknüpften CRM-Kontakt (Nummer, Beschreibung oder Notiz mit Hosting-/Lizenz-Bezug). Kein neues Rechnungsmodul.') ?>
    </p>
    <?php if ($crmContactIdForInvoices <= 0) : ?>
      <p class="dg-muted"><?= KdvUiText::e('Kein CRM-Kontakt verknüpft — Rechnungen erscheinen erst nach Zuordnung im Panel Stammdaten.') ?></p>
    <?php elseif ($hostingInvoices === []) : ?>
      <p class="dg-muted"><?= KdvUiText::e('Keine Hosting-/Lizenz-Rechnungen gefunden.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= KdvUiText::e('Datum') ?></th>
              <th><?= KdvUiText::e('Nummer / Bezug') ?></th>
              <th class="dg-table__num"><?= KdvUiText::e('Betrag') ?></th>
              <th><?= KdvUiText::e('Status') ?></th>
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
                    <?= View::escape(KdvUiText::shown((string) ($invRow['payment_label'] ?? ''))) ?>
                  </span>
                </td>
                <td class="dg-table__actions">
                  <?php if (!empty($invRow['open_url'])) : ?>
                    <div class="dg-table__actions-group">
                      <a class="dg-button dg-button--small" href="<?= View::escape((string) $invRow['open_url']) ?>"><?= KdvUiText::e('Öffnen') ?></a>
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
    <h2><?= KdvUiText::e('Kommunikation') ?></h2>
    <?php
      $komm = is_array($kdvCommunication ?? null) ? $kdvCommunication : [];
      $kommContactId = (int) ($komm['contact_id'] ?? $c['contact_id'] ?? 0);
      $kommCalls = is_array($komm['calls'] ?? null) ? $komm['calls'] : [];
      $kommMails = is_array($komm['mails'] ?? null) ? $komm['mails'] : [];
      $kommDocs = is_array($komm['documents'] ?? null) ? $komm['documents'] : [];
      $kommEmpty = class_exists('KdvContactCommunicationService')
        ? KdvContactCommunicationService::EMPTY_LABEL
        : KdvUiText::shown('Keine Einträge');
    ?>
    <p class="dg-field-hint">
      <?= KdvUiText::e('Telefonate, Mails und Briefe/Dokumente zum verknüpften CRM-Kontakt. Kein separates Ticket-System — Öffnen führt in die bestehende CRM-Ansicht.') ?>
    </p>
    <?php if ($kommContactId <= 0) : ?>
      <p class="dg-muted"><?= KdvUiText::e('Kein CRM-Kontakt verknüpft — Kommunikation erscheint erst nach Zuordnung im Panel Stammdaten.') ?></p>
    <?php else : ?>
      <details class="dg-form-accordion" open>
        <summary class="dg-subsection-title"><?= KdvUiText::e('Telefonate') ?></summary>
        <div class="dg-form-accordion__body">
          <?php if ($kommCalls === []) : ?>
            <p class="dg-muted"><?= View::escape(KdvUiText::shown($kommEmpty)) ?></p>
          <?php else : ?>
            <div class="dg-table-wrap">
              <table class="dg-table dg-table--compact">
                <thead>
                  <tr>
                    <th><?= KdvUiText::e('Zeit') ?></th>
                    <th><?= KdvUiText::e('Richtung') ?></th>
                    <th><?= KdvUiText::e('Nummer') ?></th>
                    <th><?= KdvUiText::e('Status') ?></th>
                    <th><?= KdvUiText::e('Dauer') ?></th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($kommCalls as $callRow) : ?>
                    <tr>
                      <td><?= View::escape(View::formatDateTimeLabel((string) ($callRow['started_at'] ?? ''))) ?></td>
                      <td><?= View::escape(KdvUiText::shown((string) ($callRow['direction_label'] ?? ''))) ?></td>
                      <td><?= View::escape((string) ($callRow['phone'] ?? '—')) ?></td>
                      <td><?= View::escape((string) ($callRow['status'] ?? '')) ?></td>
                      <td><?= View::escape((string) ($callRow['duration_label'] ?? '—')) ?></td>
                      <td class="dg-table__actions">
                        <?php if (!empty($callRow['open_url'])) : ?>
                          <div class="dg-table__actions-group">
                            <a class="dg-button dg-button--small" href="<?= View::escape((string) $callRow['open_url']) ?>"><?= KdvUiText::e('Öffnen') ?></a>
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
        <summary class="dg-subsection-title"><?= KdvUiText::e('Mails') ?></summary>
        <div class="dg-form-accordion__body">
          <?php if ($kommMails === []) : ?>
            <p class="dg-muted"><?= View::escape(KdvUiText::shown($kommEmpty)) ?></p>
          <?php else : ?>
            <div class="dg-table-wrap">
              <table class="dg-table dg-table--compact">
                <thead>
                  <tr>
                    <th><?= KdvUiText::e('Datum') ?></th>
                    <th><?= KdvUiText::e('Richtung') ?></th>
                    <th><?= KdvUiText::e('Betreff') ?></th>
                    <th><?= KdvUiText::e('Gegenstelle') ?></th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($kommMails as $mailRow) : ?>
                    <tr>
                      <td><?= View::escape(View::formatDateTimeLabel((string) ($mailRow['activity_at'] ?? ''))) ?></td>
                      <td><?= View::escape(KdvUiText::shown((string) ($mailRow['direction_label'] ?? ''))) ?></td>
                      <td><?= View::escape((string) ($mailRow['subject'] ?? '')) ?></td>
                      <td><?= View::escape((string) ($mailRow['party'] ?? '—')) ?></td>
                      <td class="dg-table__actions">
                        <?php if (!empty($mailRow['open_url'])) : ?>
                          <div class="dg-table__actions-group">
                            <a class="dg-button dg-button--small" href="<?= View::escape((string) $mailRow['open_url']) ?>"><?= KdvUiText::e('Öffnen') ?></a>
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
        <summary class="dg-subsection-title"><?= KdvUiText::e('Briefe / Dokumente') ?></summary>
        <div class="dg-form-accordion__body">
          <?php if ($kommDocs === []) : ?>
            <p class="dg-muted"><?= View::escape(KdvUiText::shown($kommEmpty)) ?></p>
          <?php else : ?>
            <div class="dg-table-wrap">
              <table class="dg-table dg-table--compact">
                <thead>
                  <tr>
                    <th><?= KdvUiText::e('Datum') ?></th>
                    <th><?= KdvUiText::e('Titel') ?></th>
                    <th><?= KdvUiText::e('Status') ?></th>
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
                            <a class="dg-button dg-button--small" href="<?= View::escape((string) $docRow['open_url']) ?>"><?= KdvUiText::e('Öffnen') ?></a>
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
    <h2><?= KdvUiText::e('Support') ?></h2>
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
         rel="noopener"><?= KdvUiText::e('Support-Ansicht öffnen') ?></a>
    </div>
    <p class="dg-muted dg-mt-2">
      <?= KdvUiText::e('Öffnet die Support-Ansicht zum Bildschirm zuschauen in einem neuen Tab. Die Adresse kommt aus der Kundennotiz, der KDV-Einstellung oder dem Standard. Live-Übertragung startet erst, wenn der Kunde die Freigabe erteilt hat.') ?>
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
