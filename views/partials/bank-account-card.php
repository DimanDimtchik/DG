<?php
/** @var int $i */
/** @var array<string, string> $account */
/** @var array<string, string> $bankTypes */
$bankTitle = UiLocale::tf('crm.contacts.bank.card_title', ['n' => (string) ((int) $i + 1)], 'Konto / Zahlungsdienst ' . ((int) $i + 1));
?>
<div class="dg-bank-card" data-bank-card data-card-detected="<?= View::escape(UiLocale::text('crm.contacts.bank.card_detected', 'Erkannt und maskiert — Vollnummer nicht gespeichert')) ?>" data-card-check="<?= View::escape(UiLocale::text('crm.contacts.bank.card_check', 'Prüfziffer ungewöhnlich — bitte Nummer prüfen, Maske gesetzt')) ?>">
  <div class="dg-bank-card__header">
    <p class="dg-bank-card__title" data-bank-title><?= View::escape($bankTitle) ?></p>
    <button type="button" class="dg-button dg-button--small" data-bank-remove><?= View::escape(UiLocale::text('crm.contacts.card.remove', 'Entfernen')) ?></button>
  </div>
  <div class="dg-form-grid">
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= View::escape(UiLocale::text('crm.contacts.bank.type', 'Typ')) ?></span>
      <select name="bank_accounts[<?= (int) $i ?>][type]" data-bank-type>
        <?php foreach ($bankTypes as $typeKey => $typeLabel) : ?>
          <option value="<?= View::escape($typeKey) ?>"<?= ($account['type'] ?? 'giro') === $typeKey ? ' selected' : '' ?>><?= View::escape(UiLocale::text('crm.contacts.bank.type.' . $typeKey, (string) $typeLabel)) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][type]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.label', 'Bezeichnung')) ?></span><input name="bank_accounts[<?= (int) $i ?>][label]" value="<?= View::escape((string) ($account['label'] ?? '')) ?>"></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][label]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="is_primary">
      <label class="dg-field dg-field--checkbox dg-field--check">
      <input type="checkbox" name="bank_accounts[<?= (int) $i ?>][is_primary]" value="1"<?= !empty($account['is_primary']) ? ' checked' : '' ?>>
      <span><?= View::escape(UiLocale::text('crm.contacts.bank.primary', 'Hauptkonto auf Dokumenten (Rechnung)')) ?></span>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][is_primary]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="account_holder">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.holder', 'Kontoinhaber')) ?></span><input name="bank_accounts[<?= (int) $i ?>][account_holder]" value="<?= View::escape((string) ($account['account_holder'] ?? '')) ?>" translate="no"></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][account_holder]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide" data-bank-field="iban">
      <label class="dg-field dg-field--wide">
      <span>IBAN</span>
      <input class="dg-bank-iban" name="bank_accounts[<?= (int) $i ?>][iban]" value="<?= View::escape((string) ($account['iban'] ?? '')) ?>" autocomplete="off" translate="no">
      <div class="dg-bank-suggest dg-bank-iban-suggest" hidden></div>
      <small class="dg-field-hint" data-bank-hint="card-iban"><?= View::escape(UiLocale::text('crm.contacts.bank.iban_hint', 'Viele Kreditkarten haben eine eigene IBAN für SEPA — Bank/BIC werden daraus vorgeschlagen. Für Rechnungen und Daueraufträge ist die IBAN maßgeblich.')) ?></small>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][iban]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="bic">
      <label class="dg-field">
      <span>BIC</span>
      <input class="dg-bank-bic" name="bank_accounts[<?= (int) $i ?>][bic]" value="<?= View::escape((string) ($account['bic'] ?? '')) ?>" autocomplete="off" translate="no">
      <div class="dg-bank-suggest dg-bank-bic-suggest" hidden></div>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][bic]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide" data-bank-field="bank_name">
      <label class="dg-field dg-field--wide">
      <span><?= View::escape(UiLocale::text('crm.contacts.bank.name', 'Bank / Institut')) ?></span>
      <input class="dg-bank-name" name="bank_accounts[<?= (int) $i ?>][bank_name]" value="<?= View::escape((string) ($account['bank_name'] ?? '')) ?>" autocomplete="off">
      <div class="dg-bank-suggest dg-bank-name-suggest" hidden></div>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][bank_name]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section dg-field--wide" data-bank-field="card_number_entry">
      <label class="dg-field dg-field--wide">
      <span><?= View::escape(UiLocale::text('crm.contacts.bank.card_entry', 'Kartennummer eingeben (nur zur Erkennung)')) ?></span>
      <input type="text" inputmode="numeric" autocomplete="off" data-card-entry name="bank_accounts[<?= (int) $i ?>][card_number_entry]" value="" placeholder="<?= View::escape(UiLocale::text('crm.contacts.bank.card_entry_ph', 'Nummer tippen oder einfügen — wird nicht gespeichert')) ?>">
      <small class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.bank.card_pci', 'Die volle Nummer wird nicht gespeichert (PCI). Nach Erkennung bleiben Maske, Kartenart und Institut. Für monatliche Einzüge: IBAN/SEPA oder Zahlungsdienst-Token (Stripe o. ä.).')) ?></small>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][card_number_entry]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="provider">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.network', 'Kartennetz')) ?></span><input name="bank_accounts[<?= (int) $i ?>][provider]" value="<?= View::escape((string) ($account['provider'] ?? '')) ?>" placeholder="Visa, Mastercard …" data-card-provider></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][provider]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="card_brand">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.brand', 'Kartenart (Code)')) ?></span><input name="bank_accounts[<?= (int) $i ?>][card_brand]" value="<?= View::escape((string) ($account['card_brand'] ?? '')) ?>" placeholder="visa / mastercard …" data-card-brand></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][card_brand]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="card_issuer">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.issuer', 'Karteninstitut')) ?></span><input name="bank_accounts[<?= (int) $i ?>][card_issuer]" value="<?= View::escape((string) ($account['card_issuer'] ?? '')) ?>" placeholder="z. B. DKB, N26 …" data-card-issuer></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][card_issuer]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="card_bin">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.bin', 'BIN (6–8 Ziffern)')) ?></span><input name="bank_accounts[<?= (int) $i ?>][card_bin]" value="<?= View::escape((string) ($account['card_bin'] ?? '')) ?>" maxlength="8" data-card-bin></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][card_bin]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="card_number_masked">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.masked', 'Kartennummer (maskiert)')) ?></span><input name="bank_accounts[<?= (int) $i ?>][card_number_masked]" value="<?= View::escape((string) ($account['card_number_masked'] ?? '')) ?>" placeholder="**** **** **** 1234" data-card-masked readonly></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][card_number_masked]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="card_last4">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.last4', 'Letzte 4 Ziffern')) ?></span><input name="bank_accounts[<?= (int) $i ?>][card_last4]" value="<?= View::escape((string) ($account['card_last4'] ?? '')) ?>" maxlength="4" data-card-last4></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][card_last4]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="expiry">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.expiry', 'Gültig bis')) ?></span><input name="bank_accounts[<?= (int) $i ?>][expiry]" value="<?= View::escape((string) ($account['expiry'] ?? '')) ?>" placeholder="MM/JJ"></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][expiry]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section" data-bank-field="email">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.paypal_email', 'E-Mail (PayPal o. ä.)')) ?></span><input type="email" name="bank_accounts[<?= (int) $i ?>][email]" value="<?= View::escape((string) ($account['email'] ?? '')) ?>"></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][email]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="merchant_id">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.merchant', 'Merchant-ID')) ?></span><input name="bank_accounts[<?= (int) $i ?>][merchant_id]" value="<?= View::escape((string) ($account['merchant_id'] ?? '')) ?>"></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][merchant_id]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="account_id">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.account_id', 'Account-ID (Stripe)')) ?></span><input name="bank_accounts[<?= (int) $i ?>][account_id]" value="<?= View::escape((string) ($account['account_id'] ?? '')) ?>"></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][account_id]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="profile_id">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.profile_id', 'Profile-ID (Mollie)')) ?></span><input name="bank_accounts[<?= (int) $i ?>][profile_id]" value="<?= View::escape((string) ($account['profile_id'] ?? '')) ?>"></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][profile_id]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-bank-field="creditor_id">
      <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.bank.creditor', 'Gläubiger-ID (SEPA)')) ?></span><input name="bank_accounts[<?= (int) $i ?>][creditor_id]" value="<?= View::escape((string) ($account['creditor_id'] ?? '')) ?>"></label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'bank_accounts[][creditor_id]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </div>
</div>
