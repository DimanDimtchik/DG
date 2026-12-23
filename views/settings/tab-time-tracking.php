<?php
/**
 * @var array<string, mixed> $timeTrackingSettings
 * @var bool $dbConnected
 */
$settings = $timeTrackingSettings ?? TimeTrackingSettings::forForm();
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('zeiterfassung')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Automatische Pause (ArbZG)') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Wenn keine ausreichende manuelle Pause erfasst wurde, wird beim Tagesauszug die gesetzliche Mindestpause abgezogen
      (30 min ab 6 h, 45 min ab 9 h Arbeitszeit — Standard).') ?>
    </p>

    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="auto_break_enabled" value="1"<?= !empty($settings['auto_break_enabled']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('Automatische Pause bei Tagesberechnung anwenden') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'auto_break_enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="force_break_before_clock_out" value="1"<?= !empty($settings['force_break_before_clock_out']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('Zwangspause: Ausstempeln nur nach ausreichender manueller Pause') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'force_break_before_clock_out';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="auto_close_open_days" value="1"<?= !empty($settings['auto_close_open_days']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('Offene Tage automatisch schließen (vergessen auszustempeln — Autostart beim ersten Request)') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'auto_close_open_days';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Schwelle 6 h (Minuten Arbeitszeit)') ?></span>
        <input type="number" name="break_threshold_6h_minutes" min="60" max="720" value="<?= (int) ($settings['break_threshold_6h_minutes'] ?? 360) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'break_threshold_6h_minutes';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Pause ab 6 h (Minuten)') ?></span>
        <input type="number" name="break_after_6h_minutes" min="0" max="120" value="<?= (int) ($settings['break_after_6h_minutes'] ?? 30) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'break_after_6h_minutes';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Schwelle 9 h (Minuten Arbeitszeit)') ?></span>
        <input type="number" name="break_threshold_9h_minutes" min="60" max="960" value="<?= (int) ($settings['break_threshold_9h_minutes'] ?? 540) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'break_threshold_9h_minutes';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Pause ab 9 h (Minuten)') ?></span>
        <input type="number" name="break_after_9h_minutes" min="0" max="120" value="<?= (int) ($settings['break_after_9h_minutes'] ?? 45) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'break_after_9h_minutes';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('ArbZG-Ausgleich (§3 / WD 6/097/19)') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Nach') ?> <strong><?= SettingsUiText::e('6 Kalendermonaten') ?></strong> <?= SettingsUiText::e('wird geprüft, ob der wöchtentliche Durchschnitt über') ?>
      <strong><?= SettingsUiText::e('48 Stunden') ?></strong> <?= SettingsUiText::e('liegt. Am') ?> <strong><?= SettingsUiText::e('1. des Folgemonats') ?></strong> <?= SettingsUiText::e('geht eine Erinnerung per E-Mail an
      Personal + Abteilungsleiter (Fallback: Geschäftsführung, dann Admin) sowie an den betroffenen Mitarbeiter.') ?>
    </p>

    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="overtime_reminder_enabled" value="1"<?= !empty($settings['overtime_reminder_enabled']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('ArbZG-Erinnerung aktivieren') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'overtime_reminder_enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="overtime_reminder_email" value="1"<?= !empty($settings['overtime_reminder_email']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('E-Mail an Verantwortliche (Sammelliste) und an betroffene Mitarbeiter senden') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'overtime_reminder_email';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Ausgleichszeitraum (Kalendermonate)') ?></span>
        <input type="number" name="overtime_compensation_months" min="1" max="24" value="<?= (int) ($settings['overtime_compensation_months'] ?? 6) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'overtime_compensation_months';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Max. Wochendurchschnitt (Stunden, Standard 48)') ?></span>
        <input type="number" name="arbzg_max_weekly_hours" min="1" max="168" value="<?= (int) ($settings['arbzg_max_weekly_hours'] ?? 48) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'arbzg_max_weekly_hours';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Nicht auszahlbare Überstunden (Stunden)') ?></span>
        <?php
          $reserveMins = max(0, (int) ($settings['ot_payout_reserve_minutes'] ?? 0));
          $reserveHoursDisplay = $reserveMins % 60 === 0
              ? (string) intdiv($reserveMins, 60)
              : number_format($reserveMins / 60.0, 2, '.', '');
        ?>
        <input type="number" name="ot_payout_reserve_hours" min="0" max="9999" step="0.5"
               value="<?= View::escape($reserveHoursDisplay) ?>">
        <span class="dg-field-hint"><?= SettingsUiText::e('Zeitkontoregelung: alles oberhalb fließt als Auszahlungsvorschlag in den Lohn-Export. 0 = alles vorschlagen (z. B. Handwerk 80).') ?></span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'ot_payout_reserve_hours';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Urlaubsplanung (Erinnerung)') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Ende März / Anfang April (25.03.–07.04.) erhalten Mitarbeiter mit weniger als der Schwelle ihres
      Jahresanspruchs (beantragt + genehmigt) eine Erinnerungs-E-Mail. HR sieht die Statistik unter
      Zeiterfassung → Urlaub und kann manuell versenden.') ?>
    </p>
    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="vacation_planning_reminder_enabled" value="1"<?= !empty($settings['vacation_planning_reminder_enabled']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('Automatische Urlaubsplanungs-Erinnerung aktivieren') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'vacation_planning_reminder_enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Schwelle (Prozent des Jahresanspruchs + Übertrag)') ?></span>
      <input type="number" name="vacation_planning_reminder_threshold" min="1" max="100" step="1"
             value="<?= View::escape((string) (int) round((float) ($settings['vacation_planning_reminder_threshold'] ?? 60))) ?>">
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'vacation_planning_reminder_threshold';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Abwesenheit an der Stempeluhr') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Unter') ?> <code>/stempeluhr</code> <?= SettingsUiText::e('können Mitarbeiter Abwesenheit beantragen.') ?>
      <strong><?= SettingsUiText::e('Urlaub') ?></strong> und <strong><?= SettingsUiText::e('Krankheit') ?></strong> <?= SettingsUiText::e('sind immer verfügbar.
      Die übrigen Typen können Sie abschalten.') ?>
    </p>
    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="absence_enable_ot_comp" value="1"<?= !empty($settings['absence_enable_ot_comp']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('Überstundenabbau anbieten') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'absence_enable_ot_comp';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="absence_enable_unpaid_leave" value="1"<?= !empty($settings['absence_enable_unpaid_leave']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('Unbezahlten Urlaub anbieten') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'absence_enable_unpaid_leave';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="absence_enable_special_leave" value="1"<?= !empty($settings['absence_enable_special_leave']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('Sonderurlaub anbieten') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'absence_enable_special_leave';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </section>

  <?php
    $approverStaff = TimeMonthReportService::staffOptions();
    $approverDepts = [];
    if (Database::isConfigured()) {
        foreach (DepartmentRepository::allWithMembers() as $dept) {
            $did = trim((string) ($dept['id'] ?? ''));
            $dname = trim((string) ($dept['name'] ?? ''));
            if ($did === '') {
                continue;
            }
            $approverDepts[] = ['id' => $did, 'name' => $dname !== '' ? $dname : $did];
        }
    }
    $globalApprover = (int) ($settings['absence_approver_contact_id'] ?? 0);
    $byDept = is_array($settings['absence_approver_by_department'] ?? null)
        ? $settings['absence_approver_by_department']
        : [];
  ?>
  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Freigabe von Abwesenheitsanträgen') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Jeder Antrag (Urlaub, Krankheit, Überstundenabbau usw.) braucht eine Freigabe.') ?>
      <strong><?= SettingsUiText::e('Standard:') ?></strong> <?= SettingsUiText::e('Abteilungsleiter → sonst Personal/HR → sonst Geschäftsführung.
      Optional können Sie einen festen Freigeber für alle oder je Abteilung setzen.') ?>
    </p>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Fester Freigeber für alle (leer = Automatik)') ?></span>
      <select name="absence_approver_contact_id">
        <option value="0"><?= SettingsUiText::e('— Automatik (Leiter → HR → Chef) —') ?></option>
        <?php foreach ($approverStaff as $opt) : ?>
          <option value="<?= (int) ($opt['id'] ?? 0) ?>"<?= (int) ($opt['id'] ?? 0) === $globalApprover ? ' selected' : '' ?>>
            <?= View::escape((string) ($opt['label'] ?? '')) ?>
          </option>
        <?php endforeach; ?>
      </select>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'absence_approver_contact_id';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <?php if ($approverDepts !== []) : ?>
      <p class="dg-field-hint dg-mt-4">
        <?= SettingsUiText::e('Optional je Abteilung (überschreibt die Automatik und ggf. den globalen Freigeber nur für diese Abteilung):') ?>
      </p>
      <div class="dg-form-grid">
        <?php foreach ($approverDepts as $dept) : ?>
          <?php
            $did = (string) $dept['id'];
            $sel = (int) ($byDept[$did] ?? 0);
          ?>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= View::escape((string) $dept['name']) ?></span>
            <select name="absence_approver_by_department[<?= View::escape($did) ?>]">
              <option value="0"><?= SettingsUiText::e('— Automatik / global —') ?></option>
              <?php foreach ($approverStaff as $opt) : ?>
                <option value="<?= (int) ($opt['id'] ?? 0) ?>"<?= (int) ($opt['id'] ?? 0) === $sel ? ' selected' : '' ?>>
                  <?= View::escape((string) ($opt['label'] ?? '')) ?>
                </option>
              <?php endforeach; ?>
            </select>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'zeiterfassung';
            $helpFieldName = 'absence_approver_by_department[]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Rückstellungen — Vorschlag mit Steuerberater prüfen') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Konten und Faktoren für die Preview unter') ?>
      <a href="/app?page=zeiterfassung-rueckstellung"><?= SettingsUiText::e('Zeiterfassung → Rückstellungen') ?></a><?= SettingsUiText::e('.
      Keine automatische Buchung.') ?>
    </p>
    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Tageskostensatz Firma (€, Default)') ?></span>
        <input type="number" name="provision_daily_cost" step="0.01" min="0" max="99999"
               value="<?= View::escape(number_format((float) ($settings['provision_daily_cost'] ?? 0), 2, '.', '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'provision_daily_cost';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Methode Kostensatz') ?></span>
        <select name="provision_cost_method">
          <option value="workdays_260"<?= ($settings['provision_cost_method'] ?? '') === 'workdays_260' ? ' selected' : '' ?>><?= SettingsUiText::e('/ 260 Arbeitstage') ?></option>
          <option value="calendar_365"<?= ($settings['provision_cost_method'] ?? '') === 'calendar_365' ? ' selected' : '' ?>><?= SettingsUiText::e('/ 365 Kalendertage') ?></option>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'provision_cost_method';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Sozialfaktor (Default 1,00)') ?></span>
        <input type="number" name="provision_social_factor" step="0.01" min="0.5" max="3"
               value="<?= View::escape(number_format((float) ($settings['provision_social_factor'] ?? 1), 2, '.', '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'provision_social_factor';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="provision_ot_enabled" value="1"<?= !empty($settings['provision_ot_enabled']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('Überstunden-Rückstellung in Preview einbeziehen (optional)') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'zeiterfassung';
      $helpFieldName = 'provision_ot_enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Konto Aufwand Urlaub (SKR-Vorschlag)') ?></span>
        <input type="text" name="provision_account_vacation_expense" maxlength="20"
               value="<?= View::escape((string) ($settings['provision_account_vacation_expense'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'provision_account_vacation_expense';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Konto Rückstellung Urlaub') ?></span>
        <input type="text" name="provision_account_vacation_liability" maxlength="20"
               value="<?= View::escape((string) ($settings['provision_account_vacation_liability'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'provision_account_vacation_liability';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Konto Aufwand Überstunden') ?></span>
        <input type="text" name="provision_account_ot_expense" maxlength="20"
               value="<?= View::escape((string) ($settings['provision_account_ot_expense'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'provision_account_ot_expense';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Konto Rückstellung Überstunden') ?></span>
        <input type="text" name="provision_account_ot_liability" maxlength="20"
               value="<?= View::escape((string) ($settings['provision_account_ot_liability'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'zeiterfassung';
        $helpFieldName = 'provision_account_ot_liability';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
  </section>

  <div class="dg-form-actions">
    <button type="submit" name="time_tracking_save" value="1" class="dg-button dg-button--primary"<?= $dbConnected ? '' : ' disabled' ?>><?= SettingsUiText::e('Speichern') ?></button>
  </div>
</form>
