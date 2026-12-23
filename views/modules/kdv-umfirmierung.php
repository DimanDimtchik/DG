<?php
/**
 * @var array<string, mixed> $predecessor
 * @var array<string, mixed> $umfirmForm
 * @var string|null $formError
 * @var list<array{key: string, label: string}> $umfirmChecklist
 */
$p = $predecessor ?? [];
$form = $umfirmForm ?? [];
$checklist = $umfirmChecklist ?? UmfirmierungService::checklist();
$predId = (int) ($p['id'] ?? 0);
?>
<div class="dg-wrap">
  <?php
    View::partial('partials/back-nav', [
        'href' => $predId > 0 ? '/app?page=kdv-kunden&action=edit&id=' . $predId : '/app?page=kdv-kunden',
        'label' => KdvUiText::shown('Zurück zum SaaS-Kunden'),
    ]);
  ?>

  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= KdvUiText::e('Umfirmierung starten') ?></h1>
    <p class="dg-lead">
      <?= KdvUiText::e('Vorgänger:') ?> <strong><?= View::escape((string) ($p['company_name'] ?? '')) ?></strong>
      (<?= View::escape((string) ($p['domain'] ?? '')) ?><?= KdvUiText::e(') — legt Nachfolger-Slot an und setzt den Vorgänger auf Archiv (0 €). Keine Buchungsübernahme. Die Bereitstellung erfolgt nur, wenn sie unten ausdrücklich aktiviert wird.') ?>
    </p>
  </header>

  <?php if (!empty($formError)) : ?>
    <div class="dg-flash dg-flash--error"><?= View::escape(KdvUiText::message($formError)) ?></div>
  <?php endif; ?>

  <form method="post" action="/app?page=kdv-umfirmierung&amp;from_id=<?= $predId ?>" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="mf_umfirmierung_start" value="1">

    <div class="dg-panel">
      <h2><?= KdvUiText::e('Stichtag') ?> &amp; Nachfolger</h2>
      <div class="dg-form-grid">
        <label class="dg-label"><?= KdvUiText::e('Stichtag *') ?>
          <input class="dg-input" type="date" name="stichtag" required value="<?= View::escape((string) ($form['stichtag'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'stichtag';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Neuer Firmenname *') ?>
          <input class="dg-input" type="text" name="company_name" required value="<?= View::escape((string) ($form['company_name'] ?? '')) ?>" placeholder="<?= KdvUiText::e('z. B. Muster GmbH') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'company_name';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Neue Domain *') ?>
          <input class="dg-input" type="text" name="domain" required value="<?= View::escape((string) ($form['domain'] ?? '')) ?>" placeholder="muster-gmbh.de">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'domain';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Rechtsform') ?>
          <input class="dg-input" type="text" name="company_type" value="<?= View::escape((string) ($form['company_type'] ?? 'GmbH')) ?>" placeholder="<?= KdvUiText::e('GmbH, UG, …') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'company_type';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Gewinnermittlung (Nachfolger)') ?>
          <select class="dg-input" name="gewinnermittlung">
            <?php foreach (UmfirmierungService::GEWINNERMITTLUNG as $key => $label) : ?>
              <?php if ($key === '') {
                  continue;
              } ?>
              <option value="<?= View::escape($key) ?>"<?= (($form['gewinnermittlung'] ?? 'bilanz') === $key) ? ' selected' : '' ?>><?= View::escape(KdvUiText::shown($label)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'gewinnermittlung';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Steuernummer / USt-Id (Hinweis)') ?>
          <input class="dg-input" type="text" name="tax_number_note" value="<?= View::escape((string) ($form['tax_number_note'] ?? '')) ?>" placeholder="<?= KdvUiText::e('sobald bekannt') ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'tax_number_note';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Tarif Nachfolger') ?>
          <select class="dg-input" name="tariff">
            <?php foreach (KdvCustomerRepository::TARIFFS as $key => $label) : ?>
              <option value="<?= View::escape($key) ?>"<?= (($form['tariff'] ?? ($p['tariff'] ?? 'basic')) === $key) ? ' selected' : '' ?>><?= View::escape(KdvUiText::shown($label)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'tariff';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('DB-Name (optional)') ?>
          <input class="dg-input" type="text" name="db_name" value="<?= View::escape((string) ($form['db_name'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'db_name';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Ansprechpartner') ?>
          <input class="dg-input" type="text" name="contact_name" value="<?= View::escape((string) ($form['contact_name'] ?? $p['contact_name'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'contact_name';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('E-Mail') ?>
          <input class="dg-input" type="email" name="contact_email" value="<?= View::escape((string) ($form['contact_email'] ?? $p['contact_email'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'contact_email';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('Telefon') ?>
          <input class="dg-input" type="tel" name="contact_phone" value="<?= View::escape((string) ($form['contact_phone'] ?? $p['contact_phone'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'contact_phone';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>

    <div class="dg-panel">
      <h2><?= KdvUiText::e('Checkliste (nach Speichern im Nachfolger-Notizfeld)') ?></h2>
      <ul class="dg-muted">
        <?php foreach ($checklist as $item) : ?>
          <li><?= View::escape(KdvUiText::shown((string) $item['label'])) ?></li>
        <?php endforeach; ?>
      </ul>
      <p class="dg-field-hint"><?= KdvUiText::e('Nur Hinweise für die Übergabe — keine automatischen Buchungen.') ?></p>
    </div>

    <div class="dg-panel">
      <h2><?= KdvUiText::e('Optional: CRM jetzt bereitstellen') ?></h2>
      <p class="dg-field-hint"><?= KdvUiText::e('Standard aus — keine überraschende Bereitstellung. Vorher werden die Voraussetzungen geprüft; bei DNS-Einträgen ist eine Bestätigung nötig. Ergebnis (Steps, Install-URL, Fehler) erscheint danach in der') ?> <strong><?= KdvUiText::e('Nachfolger-Akte') ?></strong>.</p>
      <label class="dg-field dg-field--checkbox">
        <input type="checkbox" name="provision_now" value="1"<?= !empty($form['provision_now']) ? ' checked' : '' ?>>
        <span><?= KdvUiText::e('Nachfolger-Instanz jetzt über KAS bereitstellen') ?></span>
      </label>
      <?php
      $helpFieldPage = 'kdv-umfirmierung';
      $helpFieldTab = '';
      $helpFieldName = 'provision_now';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-form-grid dg-mt-3">
        <label class="dg-label"><?= KdvUiText::e('KAS-Login') ?>
          <input class="dg-input" type="text" name="kas_login" value="<?= View::escape((string) ($form['kas_login'] ?? $p['kas_login'] ?? '')) ?>" autocomplete="off">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'kas_login';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-label"><?= KdvUiText::e('KAS-Passwort') ?>
          <input class="dg-input" type="password" name="kas_pass" value="" autocomplete="new-password">
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'kas_pass';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--checkbox dg-field--wide">
          <input type="checkbox" name="confirm_dns" value="1"<?= !empty($form['confirm_dns']) ? ' checked' : '' ?>>
          <span><?= KdvUiText::e('DNS-Warnung bestätigen (Domain hat ggf. bereits Records)') ?></span>
        </label>
        <?php
        $helpFieldPage = 'kdv-umfirmierung';
        $helpFieldTab = '';
        $helpFieldName = 'confirm_dns';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>

    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= KdvUiText::e('Umfirmierung ausführen') ?></button>
      <a class="dg-button" href="/app?page=kdv-kunden&amp;action=edit&amp;id=<?= $predId ?>"><?= KdvUiText::e('Abbrechen') ?></a>
    </div>
  </form>
</div>
