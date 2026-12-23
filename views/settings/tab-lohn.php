<?php
/**
 * Lohn — Arbeitgeber-Stamm (Settings).
 *
 * @var array<string, mixed> $payrollEmployerForm
 * @var bool $dbConnected
 */
$form = $payrollEmployerForm ?? PayrollEmployerSettings::forForm();
$lohn = is_array($form['lohn'] ?? null) ? $form['lohn'] : PayrollEmployerSettings::lohnDefaults();
$snap = is_array($form['snapshot'] ?? null) ? $form['snapshot'] : [];
$warnings = is_array($form['warnings'] ?? null) ? $form['warnings'] : [];
$bundeslandLabels = is_array($form['bundesland_labels'] ?? null) ? $form['bundesland_labels'] : PayrollEmployerSettings::bundeslandLabels();
$bankOptions = is_array($form['bank_options'] ?? null) ? $form['bank_options'] : [];
$addr = is_array($snap['address'] ?? null) ? $snap['address'] : [];
$fa = is_array($snap['finanzamt'] ?? null) ? $snap['finanzamt'] : [];
$bg = is_array($snap['bg_data'] ?? null) ? $snap['bg_data'] : [];
$firmaUrl = SettingsRegistry::tabUrl('firmendaten');
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('lohn')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <?php if ($warnings !== []) : ?>
    <div class="dg-flash dg-flash--warning">
      <p><strong><?= SettingsUiText::e('Hinweise zur Vollständigkeit') ?></strong> <?= SettingsUiText::e('(Speichern bleibt möglich; Monatslauf braucht vollständige Stammdaten):') ?></p>
      <ul>
        <?php foreach ($warnings as $w) : ?>
          <li><?= View::escape((string) $w) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Aus Firmendaten') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Nur Anzeige — gepflegt unter') ?>
      <a href="<?= View::escape($firmaUrl) ?>"><?= SettingsUiText::e('Einstellungen → Firmendaten') ?></a>
      <?= SettingsUiText::e('(eine Quelle, keine Doppelpflege).') ?>
    </p>
    <div class="dg-form-grid">
      <div class="dg-field">
        <span><?= SettingsUiText::e('Arbeitgeber') ?></span>
        <p class="dg-readonly"><?= View::escape((string) ($snap['employer_name'] ?? '—')) ?></p>
      </div>
      <div class="dg-field">
        <span><?= SettingsUiText::e('Steuernummer (ESt/LSt)') ?></span>
        <p class="dg-readonly"><?= View::escape((string) (($snap['tax_number_est'] ?? '') !== '' ? $snap['tax_number_est'] : '—')) ?></p>
      </div>
      <div class="dg-field">
        <span><?= SettingsUiText::e('Betriebsnummer') ?></span>
        <p class="dg-readonly"><?= View::escape((string) (($snap['betriebsnummer'] ?? '') !== '' ? $snap['betriebsnummer'] : '—')) ?></p>
      </div>
      <div class="dg-field">
        <span><?= SettingsUiText::e('Finanzamt') ?></span>
        <p class="dg-readonly">
          <?php
            $faLabel = trim(implode(' · ', array_filter([
                (string) ($fa['name'] ?? ''),
                ($fa['bufo_nr'] ?? '') !== '' ? 'BuFö ' . (string) $fa['bufo_nr'] : '',
            ])));
            echo View::escape($faLabel !== '' ? $faLabel : '—');
          ?>
        </p>
      </div>
      <div class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Anschrift') ?></span>
        <p class="dg-readonly">
          <?= View::escape(trim(implode(', ', array_filter([
              (string) ($addr['street'] ?? ''),
              trim((string) ($addr['postal'] ?? '') . ' ' . (string) ($addr['city'] ?? '')),
              (string) ($addr['country'] ?? ''),
          ]))) ?: '—') ?>
        </p>
      </div>
      <div class="dg-field">
        <span><?= SettingsUiText::e('BG / UV (Mitgliedsnr.)') ?></span>
        <p class="dg-readonly">
          <?= View::escape((string) (($bg['company_number'] ?? $bg['member_no'] ?? '') !== ''
              ? (string) ($bg['company_number'] ?? $bg['member_no'] ?? '')
              : '—')) ?>
        </p>
      </div>
    </div>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Lohn-Stammdaten Arbeitgeber') ?></h3>

    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Bundesland (Lohnsteuer / KiSt)') ?></span>
        <select name="lohn[bundesland]"<?= !$dbConnected ? ' disabled' : '' ?>>
          <option value=""><?= SettingsUiText::e('— bitte wählen —') ?></option>
          <?php foreach ($bundeslandLabels as $code => $label) : ?>
            <option value="<?= View::escape($code) ?>"<?= (($lohn['bundesland'] ?? '') === $code) ? ' selected' : '' ?>>
              <?= View::escape($label) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <small class="dg-field-hint"><?= SettingsUiText::e('Bitte bewusst setzen — nicht automatisch aus der PLZ.') ?></small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lohn';
        $helpFieldName = 'lohn[bundesland]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>

      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('SEPA-Absenderkonto') ?></span>
        <select name="lohn[payroll_bank_account_index]"<?= !$dbConnected ? ' disabled' : '' ?>>
          <?php foreach ($bankOptions as $opt) : ?>
            <option value="<?= (int) $opt['index'] ?>"<?= ((int) ($lohn['payroll_bank_account_index'] ?? 0) === (int) $opt['index']) ? ' selected' : '' ?>>
              <?= View::escape((string) $opt['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <small class="dg-field-hint"><?= SettingsUiText::e('Konten aus Firmendaten. Produktiv-SEPA erst nach Freigabe unten.') ?></small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lohn';
        $helpFieldName = 'lohn[payroll_bank_account_index]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>

    <fieldset class="dg-form-section">
      <legend class="dg-subsection-title"><?= SettingsUiText::e('Umlagen') ?></legend>
      <p class="dg-field-hint"><?= SettingsUiText::e('Teilnahme bewusst setzen (auch „nein“). Die Sätze fließen in die Lohnberechnung.') ?></p>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="lohn[umlage_u1]" value="1"<?= !empty($lohn['umlage_u1']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
          <?= SettingsUiText::e('U1 (Krankheit / Ausgleichsverfahren)') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lohn';
        $helpFieldName = 'lohn[umlage_u1]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('U1-Erstattungssatz (Schlüssel)') ?></span>
        <input type="text" name="lohn[u1_erstattungssatz_key]" maxlength="64"
               value="<?= View::escape((string) ($lohn['u1_erstattungssatz_key'] ?? '')) ?>"
               placeholder="<?= SettingsUiText::e('z. B. Tarifkennzeichen') ?>"
               <?= !$dbConnected ? ' disabled' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lohn';
        $helpFieldName = 'lohn[u1_erstattungssatz_key]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="lohn[umlage_u2]" value="1"<?= !empty($lohn['umlage_u2']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
          <?= SettingsUiText::e('U2 (Mutterschaft)') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lohn';
        $helpFieldName = 'lohn[umlage_u2]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="lohn[umlage_u3]" value="1"<?= !empty($lohn['umlage_u3']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
          <?= SettingsUiText::e('U3 (Insolvenzgeldumlage)') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lohn';
        $helpFieldName = 'lohn[umlage_u3]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </fieldset>

    <fieldset class="dg-form-section">
      <legend class="dg-subsection-title"><?= SettingsUiText::e('Baulohn') ?></legend>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="lohn[baulohn_enabled]" value="1"<?= !empty($lohn['baulohn_enabled']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
          <?= SettingsUiText::e('Bauhauptgewerbe vormerken (Funktion folgt später)') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lohn';
        $helpFieldName = 'lohn[baulohn_enabled]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </fieldset>

    <fieldset class="dg-form-section">
      <legend class="dg-subsection-title"><?= SettingsUiText::e('FiBu-Übernahme') ?></legend>
      <p class="dg-field-hint">
        <?= SettingsUiText::e('Produktiv erst nach Kontenfreigabe mit dem Steuerberater.
        Leer lassen = Standard des aktiven Kontenrahmens (SKR03/SKR04).') ?>
      </p>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="lohn[payroll_fibu_live]" value="1"<?= !empty($lohn['payroll_fibu_live']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
          <?= SettingsUiText::e('Lohnläufe ins Journal schreiben (produktiv)') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lohn';
        $helpFieldName = 'lohn[payroll_fibu_live]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <?php
        $fibuAcc = is_array($lohn['fibu_accounts'] ?? null) ? $lohn['fibu_accounts'] : [];
        $fibuLabels = PayrollFibuService::roleLabels();
      ?>
      <div class="dg-form-grid">
        <?php foreach ($fibuLabels as $role => $label) : ?>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= View::escape($label) ?></span>
            <input type="text" name="lohn[fibu_accounts][<?= View::escape($role) ?>]" maxlength="16"
                   value="<?= View::escape((string) ($fibuAcc[$role] ?? '')) ?>"
                   placeholder="<?= SettingsUiText::e('Standard-Konto') ?>"
                   <?= !$dbConnected ? ' disabled' : '' ?>>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'lohn';
            $helpFieldName = 'lohn[fibu_accounts][]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php endforeach; ?>
      </div>
    </fieldset>

    <fieldset class="dg-form-section">
      <legend class="dg-subsection-title"><?= SettingsUiText::e('SEPA-Auszahlung') ?></legend>
      <p class="dg-field-hint">
        <?= SettingsUiText::e('Sammeldatei (Netto) zum Upload bei der Bank. Absenderkonto siehe oben.
        Ohne Freigabe nur Testdateien — nicht an die Bank senden. Kein automatischer Versand.') ?>
      </p>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="lohn[payroll_sepa_live]" value="1"<?= !empty($lohn['payroll_sepa_live']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
          <?= SettingsUiText::e('SEPA-Dateien produktiv erzeugen (ohne Test-Kennzeichnung)') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lohn';
        $helpFieldName = 'lohn[payroll_sepa_live]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </fieldset>

    <fieldset class="dg-form-section">
      <legend class="dg-subsection-title"><?= SettingsUiText::e('Lohnsteuer-Anmeldung (ELSTER)') ?></legend>
      <p class="dg-field-hint">
        <?= SettingsUiText::e('Zertifikat und Modus unter Einstellungen → ELSTER.
        Ohne Freigabe nur Test und Kontrolle — getrennt von der UStVA.') ?>
      </p>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="lohn[payroll_lsta_live]" value="1"<?= !empty($lohn['payroll_lsta_live']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
          <?= SettingsUiText::e('Lohnsteuer-Anmeldung live an ELSTER senden') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lohn';
        $helpFieldName = 'lohn[payroll_lsta_live]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </fieldset>

    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Interne Notiz') ?></span>
      <textarea name="lohn[notes]" rows="3" maxlength="2000"<?= !$dbConnected ? ' disabled' : '' ?>><?= View::escape((string) ($lohn['notes'] ?? '')) ?></textarea>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'lohn';
      $helpFieldName = 'lohn[notes]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </section>

  <div class="dg-form-actions">
    <button type="submit" name="payroll_lohn_save" value="1" class="dg-button dg-button--primary"<?= $dbConnected ? '' : ' disabled' ?>><?= SettingsUiText::e('Lohn-Stammdaten speichern') ?></button>
    <a class="dg-button" href="<?= View::escape($firmaUrl) ?>"><?= SettingsUiText::e('Zu Firmendaten') ?></a>
  </div>
</form>
