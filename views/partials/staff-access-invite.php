<?php
/**
 * Zugänge & Zeiterfassung — Einladungen Link/Manuell.
 *
 * @var int|null $contactId
 * @var bool $showEmployeeFields
 * @var bool $isEdit
 * @var array<string, array{kind: string, channel: string, created_at: string, detail: ?string}> $staffAccessStatus
 * @var bool $staffAccessHasMailbox
 */
if (empty($showEmployeeFields)) {
    return;
}
$cid = (int) ($contactId ?? 0);
$status = is_array($staffAccessStatus ?? null) ? $staffAccessStatus : [];
$hasMailbox = !empty($staffAccessHasMailbox);
$inAccordion = !empty($inAccordion);
$dsgvo = UiLocale::text('crm.contacts.access.dsgvo', StaffAccessInviteService::DSGVO_HINT);

$statusLabel = static function (string $kind) use ($status): string {
    $row = $status[$kind] ?? null;
    if (!is_array($row) || ($row['created_at'] ?? '') === '') {
        return UiLocale::text('crm.contacts.access.open', 'Noch offen');
    }
    $ch = ($row['channel'] ?? '') === 'manual'
        ? UiLocale::text('crm.contacts.access.manual', 'manuell')
        : UiLocale::text('crm.contacts.access.link', 'Link');
    $at = View::formatDateTimeLabel((string) $row['created_at']);

    return $ch . ' · ' . $at;
};
?>
<section class="dg-form-section" id="staff-access-invite">
  <?php if (!$inAccordion) : ?>
    <h2 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.section.access', 'Zugänge & Zeiterfassung')) ?></h2>
  <?php endif; ?>
  <p class="dg-field-hint">
    <?= View::escape(UiLocale::text('crm.contacts.access.lead', 'Getrennte Einladungen: Mitarbeiter vergeben Passwort/PIN selbst per Link — oder Sie tragen manuell ein (dann DSGVO-Bestätigung). Keine Geheimnisse in der E-Mail.')) ?>
  </p>

  <?php if (!$isEdit) : ?>
    <input type="hidden" name="invite_app_seen" value="1">
    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="invite_app" value="1" checked>
        <?= View::escape(UiLocale::text('crm.contacts.access.invite_app', 'Zur Mitarbeiter-App einladen (E-Mail mit Download + Verbinden-Link)')) ?>
      </span>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'invite_app';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="invite_crm_link" value="1">
        <?= View::escape(UiLocale::text('crm.contacts.access.invite_crm', 'CRM-Passwort-Einladung senden')) ?>
      </span>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'invite_crm_link';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="invite_pin_link" value="1">
        <?= View::escape(UiLocale::text('crm.contacts.access.invite_pin', 'Stempeluhr-PIN-Einladung senden')) ?>
      </span>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'invite_pin_link';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="invite_mailbox_link" value="1">
        <?= View::escape(UiLocale::text('crm.contacts.access.invite_mailbox', 'Postfach-Passwort-Einladung senden (nur wenn Postfach angelegt wird/existiert)')) ?>
      </span>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'invite_mailbox_link';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <p class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.access.after_save', 'Einladungen gehen nach dem Speichern an die Kontakt-E-Mail.')) ?></p>
  <?php else : ?>
    <?php if ($cid < 1) : ?>
      <p class="dg-muted"><?= View::escape(UiLocale::text('crm.contacts.access.save_first', 'Bitte zuerst speichern.')) ?></p>
    <?php else : ?>
      <div class="dg-form-grid" style="gap:1.25rem">
        <div class="dg-panel" style="padding:1rem">
          <h3 class="dg-subsection-title dg-mt-0"><?= View::escape(UiLocale::text('crm.contacts.access.crm', 'CRM-Zugang')) ?></h3>
          <p class="dg-muted dg-mt-0 dg-mb-3"><?= View::escape($statusLabel(StaffAccessEventRepository::KIND_CRM)) ?></p>
          <fieldset class="dg-form-section dg-field">
            <legend class="dg-field-label"><?= View::escape(UiLocale::text('crm.contacts.access.mode', 'Modus')) ?></legend>
            <div class="dg-form-section">
              <label class="dg-field dg-field--checkbox"><span><input type="radio" name="staff_crm_mode" value="link" checked> <?= View::escape(UiLocale::text('crm.contacts.access.send_link', 'Link senden')) ?></span></label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'staff_crm_mode';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
              <label class="dg-field dg-field--checkbox"><span><input type="radio" name="staff_crm_mode" value="manual"> <?= View::escape(UiLocale::text('crm.contacts.access.enter_manual', 'Manuell eingeben')) ?></span></label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'staff_crm_mode';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </fieldset>
          <div data-staff-mode-panel="crm-link">
            <form method="post" action="/app?page=kontakte" class="dg-form dg-mt-2">
              <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
              <input type="hidden" name="id" value="<?= $cid ?>">
              <input type="hidden" name="staff_access_action" value="crm_invite">
              <button type="submit" class="dg-button dg-button--primary dg-button--small"><?= View::escape(UiLocale::text('crm.contacts.access.send_again', 'Einladung senden / erneut')) ?></button>
            </form>
          </div>
          <div data-staff-mode-panel="crm-manual" hidden>
            <form method="post" action="/app?page=kontakte" class="dg-form dg-mt-2">
              <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
              <input type="hidden" name="id" value="<?= $cid ?>">
              <input type="hidden" name="staff_access_action" value="crm_manual">
              <div class="dg-form-section">
                <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.access.new_password', 'Neues Passwort')) ?></span><input type="password" name="password" autocomplete="new-password" required></label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'password';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <div class="dg-form-section">
                <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.access.repeat', 'Wiederholen')) ?></span><input type="password" name="password_confirm" autocomplete="new-password" required></label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'password_confirm';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <div class="dg-form-section">
                <label class="dg-field dg-field--checkbox">
                <span><input type="checkbox" name="dsgvo_confirm" value="1" required> <?= View::escape($dsgvo) ?></span>
              </label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'dsgvo_confirm';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <button type="submit" class="dg-button dg-button--small"><?= View::escape(UiLocale::text('crm.contacts.access.save_password', 'Passwort speichern')) ?></button>
            </form>
          </div>
        </div>

        <div class="dg-panel" style="padding:1rem">
          <h3 class="dg-subsection-title dg-mt-0"><?= View::escape(UiLocale::text('crm.contacts.access.pin', 'Stempeluhr-PIN')) ?></h3>
          <p class="dg-muted dg-mt-0 dg-mb-3"><?= View::escape($statusLabel(StaffAccessEventRepository::KIND_PIN)) ?></p>
          <fieldset class="dg-form-section dg-field">
            <legend class="dg-field-label"><?= View::escape(UiLocale::text('crm.contacts.access.mode', 'Modus')) ?></legend>
            <div class="dg-form-section">
              <label class="dg-field dg-field--checkbox"><span><input type="radio" name="staff_pin_mode" value="link" checked> <?= View::escape(UiLocale::text('crm.contacts.access.send_link', 'Link senden')) ?></span></label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'staff_pin_mode';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
              <label class="dg-field dg-field--checkbox"><span><input type="radio" name="staff_pin_mode" value="manual"> <?= View::escape(UiLocale::text('crm.contacts.access.enter_manual', 'Manuell eingeben')) ?></span></label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'staff_pin_mode';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </fieldset>
          <div data-staff-mode-panel="pin-link">
            <form method="post" action="/app?page=kontakte" class="dg-form dg-mt-2">
              <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
              <input type="hidden" name="id" value="<?= $cid ?>">
              <input type="hidden" name="staff_access_action" value="pin_invite">
              <button type="submit" class="dg-button dg-button--primary dg-button--small"><?= View::escape(UiLocale::text('crm.contacts.access.send_again', 'Einladung senden / erneut')) ?></button>
            </form>
          </div>
          <div data-staff-mode-panel="pin-manual" hidden>
            <form method="post" action="/app?page=kontakte" class="dg-form dg-mt-2">
              <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
              <input type="hidden" name="id" value="<?= $cid ?>">
              <input type="hidden" name="staff_access_action" value="pin_manual">
              <div class="dg-form-section">
                <label class="dg-field"><span><?= View::escape(UiLocale::tf('crm.contacts.access.pin_label', ['min' => (string) (int) TimeKioskService::MIN_PIN_LEN, 'max' => (string) (int) TimeKioskService::MAX_PIN_LEN], 'PIN (' . (int) TimeKioskService::MIN_PIN_LEN . '–' . (int) TimeKioskService::MAX_PIN_LEN . ' Ziffern)')) ?></span>
                <input type="password" name="pin" inputmode="numeric" pattern="[0-9]{<?= (int) TimeKioskService::MIN_PIN_LEN ?>,<?= (int) TimeKioskService::MAX_PIN_LEN ?>}" required>
              </label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'pin';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <div class="dg-form-section">
                <label class="dg-field dg-field--checkbox">
                <span><input type="checkbox" name="dsgvo_confirm" value="1" required> <?= View::escape($dsgvo) ?></span>
              </label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'dsgvo_confirm';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <button type="submit" class="dg-button dg-button--small"><?= View::escape(UiLocale::text('crm.contacts.access.save_pin', 'PIN speichern')) ?></button>
            </form>
          </div>
        </div>

        <div class="dg-panel" style="padding:1rem">
          <h3 class="dg-subsection-title dg-mt-0"><?= View::escape(UiLocale::text('crm.contacts.access.mailbox', 'Geschäfts-Postfach')) ?></h3>
          <p class="dg-muted dg-mt-0 dg-mb-3"><?= View::escape($statusLabel(StaffAccessEventRepository::KIND_MAILBOX)) ?></p>
          <?php if (!$hasMailbox) : ?>
            <p class="dg-flash dg-flash--warning"><?= View::escape(UiLocale::text('crm.contacts.access.no_mailbox', 'Kein privates Postfach verknüpft — zuerst anlegen (Einstellungen → Postfächer oder Auto-Anlage).')) ?></p>
          <?php else : ?>
            <fieldset class="dg-form-section dg-field">
              <legend class="dg-field-label"><?= View::escape(UiLocale::text('crm.contacts.access.mode', 'Modus')) ?></legend>
              <div class="dg-form-section">
                <label class="dg-field dg-field--checkbox"><span><input type="radio" name="staff_mailbox_mode" value="link" checked> <?= View::escape(UiLocale::text('crm.contacts.access.send_link', 'Link senden')) ?></span></label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'staff_mailbox_mode';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <div class="dg-form-section">
                <label class="dg-field dg-field--checkbox"><span><input type="radio" name="staff_mailbox_mode" value="manual"> <?= View::escape(UiLocale::text('crm.contacts.access.enter_manual', 'Manuell eingeben')) ?></span></label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'staff_mailbox_mode';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
            </fieldset>
            <div data-staff-mode-panel="mailbox-link">
              <form method="post" action="/app?page=kontakte" class="dg-form dg-mt-2">
                <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                <input type="hidden" name="id" value="<?= $cid ?>">
                <input type="hidden" name="staff_access_action" value="mailbox_invite">
                <button type="submit" class="dg-button dg-button--primary dg-button--small"><?= View::escape(UiLocale::text('crm.contacts.access.send_again', 'Einladung senden / erneut')) ?></button>
              </form>
            </div>
            <div data-staff-mode-panel="mailbox-manual" hidden>
              <form method="post" action="/app?page=kontakte" class="dg-form dg-mt-2">
                <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                <input type="hidden" name="id" value="<?= $cid ?>">
                <input type="hidden" name="staff_access_action" value="mailbox_manual">
                <div class="dg-form-section">
                  <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.access.new_mailbox_password', 'Neues Postfach-Passwort')) ?></span><input type="password" name="mailbox_password" autocomplete="new-password" required minlength="8"></label>
                  <?php
                    $helpFieldPage = 'kontakte';
                    $helpFieldTab = '';
                    $helpFieldName = 'mailbox_password';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </div>
                <div class="dg-form-section">
                  <label class="dg-field"><span><?= View::escape(UiLocale::text('crm.contacts.access.repeat', 'Wiederholen')) ?></span><input type="password" name="mailbox_password_confirm" autocomplete="new-password" required minlength="8"></label>
                  <?php
                    $helpFieldPage = 'kontakte';
                    $helpFieldTab = '';
                    $helpFieldName = 'mailbox_password_confirm';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </div>
                <div class="dg-form-section">
                  <label class="dg-field dg-field--checkbox">
                  <span><input type="checkbox" name="dsgvo_confirm" value="1" required> <?= View::escape($dsgvo) ?></span>
                </label>
                  <?php
                    $helpFieldPage = 'kontakte';
                    $helpFieldTab = '';
                    $helpFieldName = 'dsgvo_confirm';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </div>
                <button type="submit" class="dg-button dg-button--small"><?= View::escape(UiLocale::text('crm.contacts.access.save_password', 'Passwort speichern')) ?></button>
              </form>
            </div>
          <?php endif; ?>
        </div>

        <div class="dg-panel" style="padding:1rem">
          <h3 class="dg-subsection-title dg-mt-0"><?= View::escape(UiLocale::text('crm.contacts.access.app', 'Mitarbeiter-App')) ?></h3>
          <p class="dg-muted dg-mt-0 dg-mb-3"><?= View::escape($statusLabel(StaffAccessEventRepository::KIND_APP)) ?></p>
          <form method="post" action="/app?page=kontakte" class="dg-form">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= $cid ?>">
            <input type="hidden" name="staff_access_action" value="app_invite">
            <button type="submit" class="dg-button dg-button--primary dg-button--small"><?= View::escape(UiLocale::text('crm.contacts.access.app_invite', 'App-Einladung senden / erneut')) ?></button>
          </form>
        </div>
      </div>
      <script>
        (function () {
          function bind(name, linkKey, manualKey) {
            var radios = document.querySelectorAll('input[name="' + name + '"]');
            var link = document.querySelector('[data-staff-mode-panel="' + linkKey + '"]');
            var manual = document.querySelector('[data-staff-mode-panel="' + manualKey + '"]');
            if (!radios.length || !link || !manual) return;
            function sync() {
              var v = 'link';
              radios.forEach(function (r) { if (r.checked) v = r.value; });
              link.hidden = v !== 'link';
              manual.hidden = v !== 'manual';
            }
            radios.forEach(function (r) { r.addEventListener('change', sync); });
            sync();
          }
          bind('staff_crm_mode', 'crm-link', 'crm-manual');
          bind('staff_pin_mode', 'pin-link', 'pin-manual');
          bind('staff_mailbox_mode', 'mailbox-link', 'mailbox-manual');
        })();
      </script>
    <?php endif; ?>
  <?php endif; ?>
</section>
