<?php
/** @var int $i */
/** @var array<string, mixed> $employee */
/** @var list<array{id: int, label: string}> $personContactOptions */
$cardIndex = is_numeric($i) ? ((int) $i + 1) : 1;
?>
<div class="dg-company-employee-card" data-company-employee-card>
  <div class="dg-company-employee-card__head">
    <p class="dg-company-employee-card__title" data-company-employee-title><?= View::escape(UiLocale::tf('crm.contacts.card.employee', ['n' => (string) $cardIndex], 'Mitarbeiter ' . $cardIndex)) ?></p>
    <button type="button" class="dg-button dg-button--small" data-company-employee-remove><?= View::escape(UiLocale::text('crm.contacts.card.remove', 'Entfernen')) ?></button>
  </div>
  <div class="dg-form-grid">
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= View::escape(UiLocale::text('crm.contacts.card.person_required', 'Person aus Kontakten *')) ?></span>
      <select name="company_employees[<?= View::escape((string) $i) ?>][person_contact_id]" data-company-employee-person>
        <option value=""><?= View::escape(UiLocale::text('crm.contacts.card.choose_person', '— Person wählen —')) ?></option>
        <?php foreach ($personContactOptions as $option) : ?>
          <option
            value="<?= (int) $option['id'] ?>"
            <?= (int) ($employee['person_contact_id'] ?? 0) === (int) $option['id'] ? ' selected' : '' ?>
          ><?= View::escape((string) $option['label']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'company_employees[][person_contact_id]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= View::escape(UiLocale::text('crm.contacts.field.responsibility', 'Zuständigkeitsbereich')) ?></span>
      <input
        name="company_employees[<?= View::escape((string) $i) ?>][responsibility]"
        value="<?= View::escape((string) ($employee['responsibility'] ?? '')) ?>"
        placeholder="<?= View::escape(UiLocale::text('crm.contacts.card.responsibility_ph', 'z. B. Buchhaltung, Lohn, Steuererklärung')) ?>"
      >
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'company_employees[][responsibility]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= View::escape(UiLocale::text('crm.contacts.field.work_email', 'E-Mail (dienstlich)')) ?></span>
      <input
        type="email"
        name="company_employees[<?= View::escape((string) $i) ?>][work_email]"
        value="<?= View::escape((string) ($employee['work_email'] ?? '')) ?>"
      >
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'company_employees[][work_email]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= View::escape(UiLocale::text('crm.contacts.field.work_phone', 'Telefon (dienstlich)')) ?></span>
      <input
        name="company_employees[<?= View::escape((string) $i) ?>][work_phone]"
        value="<?= View::escape((string) ($employee['work_phone'] ?? '')) ?>"
      >
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'company_employees[][work_phone]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= View::escape(UiLocale::text('crm.contacts.field.availability', 'Erreichbarkeit / Öffnungszeiten')) ?></span>
      <input
        name="company_employees[<?= View::escape((string) $i) ?>][availability]"
        value="<?= View::escape((string) ($employee['availability'] ?? '')) ?>"
        placeholder="<?= View::escape(UiLocale::text('crm.contacts.card.availability_ph', 'z. B. Mo–Do 9–17 Uhr, Fr nur Vormittag')) ?>"
      >
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'company_employees[][availability]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </div>
</div>
