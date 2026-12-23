<?php
/** @var list<array{id: string, name: string, description: string, sort_order: int, members: list<array{contact_id?: int, user_id?: int, role: string}>}> $departmentsData */
/** @var list<array{id: int, label: string, has_crm_user: bool}> $departmentStaffContacts */
/** @var list<User> $departmentEmployees */
/** @var array<string, mixed> $notificationTemplateData */
/** @var bool $dbConnected */

$departmentStaffContacts = is_array($departmentStaffContacts ?? null) ? $departmentStaffContacts : [];

if ($departmentsData === []) {
    $departmentsData = DefaultDepartments::withModulesAndMembers();
    foreach ($departmentsData as $index => $department) {
        if ($department['members'] === []) {
            $departmentsData[$index]['members'] = [['contact_id' => 0, 'role' => 'member']];
        }
    }
}
$departmentModuleLabels = DepartmentAccess::MODULE_LABELS;
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('abteilungen')) ?>" id="dg-departments-form">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <p class="dg-lead">
    <?= SettingsUiText::e('Legen Sie Abteilungen an und ordnen Sie') ?> <strong><?= SettingsUiText::e('Mitarbeiter-Kontakte') ?></strong> <?= SettingsUiText::e('(Rolle MA) als Mitglied oder Abteilungsleiter zu.
    CRM-Zugang ist optional: ohne Login erscheint die Person nur in der Organisation; Planner-/Modulrechte gelten erst mit CRM-Benutzer.') ?>
  </p>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
      <?php if ($departmentsData !== []) : ?>
        Die Anzeige kann aus der lokalen Demo-Konfiguration stammen.
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="dg-dept-accordion__toolbar">
    <button type="button" class="dg-button dg-button--small" id="dg-dept-expand-all"><?= SettingsUiText::e('Alle aufklappen') ?></button>
    <button type="button" class="dg-button dg-button--small" id="dg-dept-collapse-all"><?= SettingsUiText::e('Alle zuklappen') ?></button>
  </div>

  <div id="dg-departments-repeater" class="dg-dept-accordion">
    <?php foreach ($departmentsData as $di => $dept) : ?>
      <?php
        $members = $dept['members'] !== [] ? $dept['members'] : [['contact_id' => 0, 'role' => 'member']];
        $deptModules = is_array($dept['modules'] ?? null) ? $dept['modules'] : DepartmentAccess::defaultModules();
        $isHr = !empty($dept['is_hr']);
        $allowCatalog = !empty($dept['allow_article_catalog']);
        $deptName = trim((string) $dept['name']);
        $headerTitle = $deptName !== '' ? $deptName : 'Abteilung #' . ((int) $di + 1);
        $isExecutiveDept = DepartmentRepository::isExecutiveDepartment((string) ($dept['id'] ?? ''), $deptName);
        $assignableIds = [];
        foreach ($departmentStaffContacts as $contact) {
            $assignableIds[(int) $contact['id']] = true;
        }
        $editableMembers = [];
        foreach ($members as $member) {
            $cid = (int) ($member['contact_id'] ?? 0);
            if ($cid > 0 && !isset($assignableIds[$cid])) {
                continue;
            }
            $editableMembers[] = $member;
        }
        $members = $editableMembers !== [] ? $editableMembers : [['contact_id' => 0, 'role' => 'member']];
        $memberCount = 0;
        foreach ($members as $member) {
            if ((int) ($member['contact_id'] ?? 0) > 0) {
                ++$memberCount;
            }
        }
      ?>
      <section class="dg-dept-card" data-dept-card>
        <input type="hidden" name="departments[<?= (int) $di ?>][id]" value="<?= View::escape((string) $dept['id']) ?>">
        <header class="dg-dept-accordion__header">
          <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
            <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
            <span class="dg-dept-accordion__label">
              <strong class="dg-dept-accordion__title" data-dept-title><?= View::escape($headerTitle) ?></strong>
              <span class="dg-dept-accordion__meta" data-dept-summary><?php
                $summaryParts = [];
                if ($memberCount > 0) {
                    $summaryParts[] = $memberCount === 1 ? '1 Mitglied' : $memberCount . ' Mitglieder';
                }
                if ($isHr) {
                    $summaryParts[] = 'HR-Rechte';
                }
                if ($allowCatalog) {
                    $summaryParts[] = 'Artikel/Leistungen';
                }
                echo View::escape($summaryParts !== [] ? implode(' · ', $summaryParts) : 'Keine Mitglieder');
              ?></span>
            </span>
          </button>
          <button type="button" class="dg-button dg-button--danger dg-button--small" data-dept-remove><?= SettingsUiText::e('Abteilung löschen') ?></button>
        </header>

        <div class="dg-dept-accordion__panel" data-dept-panel hidden>
        <div class="dg-form-grid">
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
            <span><?= SettingsUiText::e('Name *') ?></span>
            <input type="text" name="departments[<?= (int) $di ?>][name]" value="<?= View::escape((string) $dept['name']) ?>" placeholder="<?= SettingsUiText::e('z. B. Verwaltung') ?>">
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'abteilungen';
            $helpFieldName = 'departments[][name]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
            <span><?= SettingsUiText::e('Beschreibung') ?></span>
            <textarea name="departments[<?= (int) $di ?>][description]" rows="2" placeholder="<?= SettingsUiText::e('Optional') ?>"><?= View::escape((string) $dept['description']) ?></textarea>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'abteilungen';
            $helpFieldName = 'departments[][description]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </div>

        <div class="dg-form-grid dg-dept-flags">
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
            <span>
              <input type="checkbox" name="departments[<?= (int) $di ?>][is_hr]" value="1" data-dept-is-hr<?= $isHr ? ' checked' : '' ?>>
              <?= SettingsUiText::e('HR-Rechte (alle Kontakte inkl. Mitarbeiter & Admin)') ?>
            </span>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'abteilungen';
            $helpFieldName = 'departments[][is_hr]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section dg-field--wide" data-dept-delete-flag<?= $isHr ? '' : ' hidden' ?>>
<label class="dg-field dg-field--checkbox dg-field--wide dg-dept-delete-flag">
            <span>
              <input type="checkbox" name="departments[<?= (int) $di ?>][allow_contact_delete]" value="1"<?= !empty($dept['allow_contact_delete']) ? ' checked' : '' ?>>
              <?= SettingsUiText::e('Kunden/Lieferanten löschen erlauben (optional)') ?>
            </span>
            <small class="dg-field-hint"><?= SettingsUiText::e('Gilt für Mitglieder dieser Abteilung mit HR-Rechten. Bearbeiten ist immer erlaubt; CRM-Administratoren dürfen immer löschen.') ?></small>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'abteilungen';
            $helpFieldName = 'departments[][allow_contact_delete]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
            <span>
              <input type="checkbox" name="departments[<?= (int) $di ?>][allow_article_catalog]" value="1" data-dept-allow-catalog<?= $allowCatalog ? ' checked' : '' ?>>
              <?= SettingsUiText::e('Artikel- und Leistungspflege erlauben') ?>
            </span>
            <small class="dg-field-hint"><?= SettingsUiText::e('Zeigt Mitgliedern dieser Abteilung den Menüpunkt „Artikel & Leistungen“ in der Sidebar.') ?></small>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'abteilungen';
            $helpFieldName = 'departments[][allow_article_catalog]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </div>

        <h4 class="dg-subsection-title"><?= SettingsUiText::e('Sidebar-Zugriff') ?></h4>
        <p class="dg-field-hint"><?= SettingsUiText::e('Maximum über alle Abteilungen eines Mitarbeiters.') ?> <strong><?= SettingsUiText::e('Teilweise') ?></strong> <?= SettingsUiText::e('bei Kontakte = nur Kunden/Lieferanten (ohne HR-Rechte).') ?></p>
        <div class="dg-table-wrap">
          <table class="dg-table dg-table--compact dg-dept-module-table">
            <thead>
              <tr>
                <th><?= SettingsUiText::e('Modul') ?></th>
                <th><?= SettingsUiText::e('Nicht') ?></th>
                <th><?= SettingsUiText::e('Teilweise') ?></th>
                <th><?= SettingsUiText::e('Vollständig') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($departmentModuleLabels as $moduleKey => $moduleLabel) : ?>
                <?php $level = DepartmentAccess::normalizeLevel((string) ($deptModules[$moduleKey] ?? DepartmentAccess::defaultModules()[$moduleKey] ?? 'partial')); ?>
                <tr>
                  <td><?= View::escape($moduleLabel) ?></td>
                  <?php foreach (['none', 'partial', 'full'] as $accessLevel) : ?>
                    <td>
                      <input
                        type="radio"
                        name="departments[<?= (int) $di ?>][modules][<?= View::escape($moduleKey) ?>]"
                        value="<?= View::escape($accessLevel) ?>"
                        <?= $level === $accessLevel ? 'checked' : '' ?>
                      >
                    </td>
                  <?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'abteilungen';
  $helpFieldName = 'departments[][modules][]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
        </div>

        <?php View::render('settings/partials/department-email-notification', [
            'deptId' => (string) $dept['id'],
            'notificationTemplateData' => $notificationTemplateData ?? NotificationTemplateSettings::forForm(),
        ]); ?>

        <h4 class="dg-subsection-title"><?= SettingsUiText::e('Mitglieder') ?></h4>
        <p class="dg-field-hint"><?= SettingsUiText::e('Zuordnung über Mitarbeiter-Kontakte. Ohne CRM-Zugang: nur Organisation. Mit CRM-Zugang: zusätzlich Modulrechte / Planner.') ?></p>
        <?php if ($isExecutiveDept) : ?>
          <p class="dg-field-hint"><?= SettingsUiText::e('Chef der Geschäftsführung (Mehrheits-Inhaber) wird automatisch als Abteilungsleiter gesetzt.') ?></p>
        <?php endif; ?>
        <div class="dg-dept-members" data-dept-members>
          <?php foreach ($members as $mi => $member) : ?>
            <?php $selectedContactId = (int) ($member['contact_id'] ?? 0); ?>
            <div class="dg-dept-member-row" data-dept-member>
              <div class="dg-form-section">
      <label class="dg-field">
                <span class="dg-sr-only"><?= SettingsUiText::e('Mitarbeiter') ?></span>
                <select name="departments[<?= (int) $di ?>][members][<?= (int) $mi ?>][contact_id]" data-member-contact>
                  <option value="0"><?= SettingsUiText::e('— Kontakt wählen —') ?></option>
                  <?php foreach ($departmentStaffContacts as $contact) : ?>
                    <option value="<?= (int) $contact['id'] ?>"<?= $selectedContactId === (int) $contact['id'] ? ' selected' : '' ?>>
                      <?= View::escape((string) $contact['label']) ?><?= !empty($contact['has_crm_user']) ? '' : ' (ohne CRM)' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                </label>
                <?php
                $helpFieldPage = 'einstellungen';
                $helpFieldTab = 'abteilungen';
                $helpFieldName = 'departments[][members][][contact_id]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <div class="dg-form-section">
      <label class="dg-field">
                <span class="dg-sr-only"><?= SettingsUiText::e('Rolle') ?></span>
                <select name="departments[<?= (int) $di ?>][members][<?= (int) $mi ?>][role]" data-member-role>
                  <option value="member"<?= ($member['role'] ?? 'member') === 'member' ? ' selected' : '' ?>><?= SettingsUiText::e('Abteilungsmitglied') ?></option>
                  <option value="leader"<?= ($member['role'] ?? '') === 'leader' ? ' selected' : '' ?>><?= SettingsUiText::e('Abteilungsleiter') ?></option>
                </select>
                </label>
                <?php
                $helpFieldPage = 'einstellungen';
                $helpFieldTab = 'abteilungen';
                $helpFieldName = 'departments[][members][][role]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <button type="button" class="dg-button dg-button--small" data-member-remove><?= SettingsUiText::e('Entfernen') ?></button>
            </div>
          <?php endforeach; ?>
        </div>
        <p class="dg-dept-card__actions">
          <button type="button" class="dg-button dg-button--small" data-member-add><?= SettingsUiText::e('+ Mitglied') ?></button>
        </p>
        </div>
      </section>
    <?php endforeach; ?>
  </div>

  <div id="dg-notification-delete-fields" hidden aria-hidden="true"></div>

  <p class="dg-form-actions dg-form-actions--split">
    <button type="button" class="dg-button" id="dg-add-department"><?= SettingsUiText::e('+ Abteilung hinzufügen') ?></button>
    <button type="submit" name="departments_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Speichern') ?></button>
  </p>
</form>

<template id="dg-dept-member-template">
  <div class="dg-dept-member-row" data-dept-member>
    <label class="dg-field">
      <span class="dg-sr-only"><?= SettingsUiText::e('Mitarbeiter') ?></span>
      <select data-member-contact>
        <option value="0"><?= SettingsUiText::e('— Kontakt wählen —') ?></option>
        <?php foreach ($departmentStaffContacts as $contact) : ?>
          <option value="<?= (int) $contact['id'] ?>">
            <?= View::escape((string) $contact['label']) ?><?= !empty($contact['has_crm_user']) ? '' : ' (ohne CRM)' ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="dg-field">
      <span class="dg-sr-only"><?= SettingsUiText::e('Rolle') ?></span>
      <select data-member-role>
        <option value="member"><?= SettingsUiText::e('Abteilungsmitglied') ?></option>
        <option value="leader"><?= SettingsUiText::e('Abteilungsleiter') ?></option>
      </select>
    </label>
    <button type="button" class="dg-button dg-button--small" data-member-remove><?= SettingsUiText::e('Entfernen') ?></button>
  </div>
</template>

<template id="dg-dept-email-tpl-card-template">
  <details class="dg-email-tpl-type" data-email-tpl-card data-tpl-id="" open>
    <summary class="dg-subsection-title dg-collapsible-form__summary dg-email-tpl-type__summary">
      <span data-tpl-summary-name><?= SettingsUiText::e('Neue Vorlage') ?></span>
    </summary>
    <div class="dg-collapsible-form__body dg-email-tpl-type__body">
      <input type="hidden" name="" value="" data-field-id>
      <input type="hidden" name="" value="" data-field-category>
      <input type="hidden" name="" value="" data-field-department>
      <input type="hidden" name="" value="0" data-field-builtin>
      <input type="hidden" name="" value="" data-field-event-slug>
      <div class="dg-form-grid">
        <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Bezeichnung der Vorlage *') ?></span>
          <input type="text" name="" value="Neue Vorlage" data-email-field="name" data-tpl-name>
        </label>
        <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Betreff') ?></span>
          <input type="text" name="" value="" data-email-field="subject" data-template-key="">
        </label>
        <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Überschrift in der E-Mail') ?></span>
          <input type="text" name="" value="" data-email-field="title">
        </label>
        <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Einleitungstext') ?></span>
          <textarea name="" rows="3" data-email-field="intro"></textarea>
        </label>
      </div>
      <p class="dg-form-actions dg-form-actions--split">
        <button type="button" class="dg-button dg-button--small dg-email-preview-btn" data-template-key="" data-event-slug=""><?= SettingsUiText::e('Vorschau aktualisieren') ?></button>
        <button type="button" class="dg-button dg-button--small dg-button--danger dg-email-tpl-delete" data-tpl-delete><?= SettingsUiText::e('Vorlage entfernen') ?></button>
      </p>
      <div class="dg-email-preview" data-email-preview="" hidden>
        <p class="dg-email-preview__subject"><strong><?= SettingsUiText::e('Betreff:') ?></strong> <span data-email-preview-subject></span></p>
        <iframe class="dg-email-preview__frame" title="<?= SettingsUiText::e('E-Mail-Vorschau') ?>" sandbox=""></iframe>
      </div>
    </div>
  </details>
</template>
