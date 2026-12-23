<?php
/** @var bool $dbConnected */
/** @var string $calendarTeamTab */
/** @var list<array<string, mixed>> $calendarAreas */
/** @var list<array<string, mixed>> $calendarEmployees */
/** @var list<array<string, mixed>> $calendarAbsences */
/** @var list<User> $calendarLinkUsers */
/** @var list<array{id: string, name: string}> $calendarDepartmentOptions */
/** @var list<array{id: int, label: string}> $calendarLinkContacts */
/** @var list<array<string, mixed>> $calendarDepartmentSuggestions */

$baseUrl = SettingsRegistry::tabUrl('kalender-team');
$calendarDepartmentOptions = $calendarDepartmentOptions ?? [];
$calendarLinkContacts = $calendarLinkContacts ?? [];
$calendarDepartmentSuggestions = $calendarDepartmentSuggestions ?? [];
$csrf = Csrf::token();
?>
<nav class="dg-subtabs" aria-label="<?= SettingsUiText::e('Bereiche und Mitglieder') ?>">
  <a href="<?= View::escape($baseUrl . '&ctab=bereiche') ?>" class="dg-subtabs__link<?= $calendarTeamTab === 'bereiche' ? ' is-active' : '' ?>"><?= SettingsUiText::e('Bereiche') ?></a>
  <a href="<?= View::escape($baseUrl . '&ctab=mitarbeiter') ?>" class="dg-subtabs__link<?= $calendarTeamTab === 'mitarbeiter' ? ' is-active' : '' ?>"><?= SettingsUiText::e('Mitarbeiter') ?></a>
</nav>

<?php if (!$dbConnected) : ?>
  <div class="dg-flash dg-flash--warning dg-mt-4">
    <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
  </div>
<?php endif; ?>

<input type="hidden" id="dg-calendar-staff-csrf" value="<?= View::escape($csrf) ?>">

<?php if ($calendarTeamTab === 'bereiche') : ?>
  <section class="dg-panel dg-mt-4">
    <p class="dg-lead"><?= SettingsUiText::e('Tätigkeitsbereiche für den Terminkalender. Optional mit einer CRM-Abteilung verknüpfen — dann gelten nur Mitarbeiter dieser Abteilung (CRM-Benutzer oder verknüpfter Kontakt).') ?></p>

    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact dg-cal-staff-table">
        <thead>
          <tr>
            <th><?= SettingsUiText::e('Name') ?></th>
            <th><?= SettingsUiText::e('Abteilung') ?></th>
            <th><?= SettingsUiText::e('Reihenfolge') ?></th>
            <th><?= SettingsUiText::e('Aktiv') ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if ($calendarAreas === []) : ?>
            <tr><td colspan="5"><?= SettingsUiText::e('Noch keine Bereiche angelegt.') ?></td></tr>
          <?php else : ?>
            <?php foreach ($calendarAreas as $area) : ?>
              <tr>
                <td><?= View::escape((string) $area['name']) ?></td>
                <td><?= View::escape((string) ($area['department_name'] ?? '') ?: '—') ?></td>
                <td><?= (int) $area['sort_order'] ?></td>
                <td><?= !empty($area['is_active']) ? 'Ja' : 'Nein' ?></td>
                <td>
                  <button type="button" class="dg-button dg-button--small dg-cal-edit-area" data-area="<?= View::escape(json_encode([
                      'id' => (int) $area['id'],
                      'name' => (string) $area['name'],
                      'department_id' => (string) ($area['department_id'] ?? ''),
                      'sort_order' => (int) $area['sort_order'],
                      'is_active' => (int) $area['is_active'],
                  ], JSON_THROW_ON_ERROR)) ?>"><?= SettingsUiText::e('Bearbeiten') ?></button>
                  <button type="button" class="dg-button dg-button--small dg-button--danger dg-cal-delete-area" data-id="<?= (int) $area['id'] ?>"><?= SettingsUiText::e('Löschen') ?></button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <h3 class="dg-subsection-title" id="dg-area-form-title"><?= SettingsUiText::e('Neuen Bereich anlegen') ?></h3>
    <form id="dg-calendar-area-form" class="dg-form">
      <input type="hidden" name="area_id" id="dg_area_id" value="">
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Bezeichnung *') ?></span>
          <input type="text" name="name" id="dg_area_name" required>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'kalender-team';
          $helpFieldName = 'name';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Abteilung (CRM)') ?></span>
          <select name="department_id" id="dg_area_department">
            <option value=""><?= SettingsUiText::e('— Keine Zuordnung —') ?></option>
            <?php foreach ($calendarDepartmentOptions as $department) : ?>
              <option value="<?= View::escape((string) $department['id']) ?>"><?= View::escape((string) $department['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <small class="dg-field-hint"><?= SettingsUiText::e('Optional: Buchbare Mitarbeiter im Bereich werden auf diese Abteilung gefiltert.') ?></small>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'kalender-team';
          $helpFieldName = 'department_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Reihenfolge') ?></span>
          <input type="number" name="sort_order" id="dg_area_sort" min="0" value="0">
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'kalender-team';
          $helpFieldName = 'sort_order';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <span><input type="checkbox" name="is_active" id="dg_area_active" value="1" checked> <?= SettingsUiText::e('Bereich ist aktiv') ?></span>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'kalender-team';
          $helpFieldName = 'is_active';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary" id="dg-area-submit"><?= SettingsUiText::e('Bereich speichern') ?></button>
        <button type="button" class="dg-button" id="dg-area-cancel" hidden><?= SettingsUiText::e('Abbrechen') ?></button>
      </div>
    </form>
  </section>

<?php else : ?>
  <?php
    $calendarOrphans = $dbConnected ? CalendarStaffRepository::orphanEmployeesWithoutContact() : [];
  ?>
  <section class="dg-panel dg-mt-4">
    <p class="dg-lead">
      <?= SettingsUiText::e('Kalender-Mitarbeiter sind Ressourcen für Termine/Online-Buchung und brauchen zwingend einen') ?>
      <strong><?= SettingsUiText::e('Mitarbeiter-Kontakt') ?></strong> <?= SettingsUiText::e('(Personal / Zeiterfassung). Stammdaten pflegen Sie unter Kontakte.') ?>
    </p>

    <?php if ($calendarOrphans !== []) : ?>
      <div class="dg-flash dg-flash--warning">
        <?= SettingsUiText::message(count($calendarOrphans) . ' Eintrag/Einträge ohne Kontakt (inaktiv).') ?>
        <?= SettingsUiText::e('Bitte Kontakt zuweisen und speichern oder löschen:') ?>
        <?= View::escape(implode(', ', array_map(static fn (array $o): string => (string) ($o['name'] ?? ''), $calendarOrphans))) ?>
      </div>
    <?php endif; ?>

    <?php if ($calendarAreas === []) : ?>
      <div class="dg-flash dg-flash--warning">
        <?= SettingsUiText::e('Bitte legen Sie zuerst mindestens einen') ?> <a href="<?= View::escape($baseUrl . '&ctab=bereiche') ?>"><?= SettingsUiText::e('Bereich') ?></a> an.
      </div>
    <?php else : ?>
      <?php
        $actionableSuggestions = array_values(array_filter(
            $calendarDepartmentSuggestions,
            static fn (array $suggestion): bool => !empty($suggestion['can_add'])
        ));
      ?>
      <?php if ($calendarDepartmentSuggestions !== []) : ?>
        <details class="dg-cal-suggestions"<?= $actionableSuggestions !== [] ? ' open' : '' ?>>
          <summary class="dg-subsection-title dg-cal-suggestions__summary">
            Vorschläge aus Abteilungsmitgliedern
            <?php if ($actionableSuggestions !== []) : ?>
              <span class="dg-cal-suggestions__badge"><?= count($actionableSuggestions) ?> übernehmbar</span>
            <?php endif; ?>
          </summary>
          <p class="dg-lead"><?= SettingsUiText::e('Mitglieder von CRM-Abteilungen, deren Bereiche mit derselben Abteilung verknüpft sind. Der passende Mitarbeiter-Kontakt wird per E-Mail oder Login zugeordnet.') ?></p>
          <div class="dg-table-wrap">
            <table class="dg-table dg-table--compact dg-cal-suggestions-table">
              <thead>
                <tr>
                  <th><?= SettingsUiText::e('Abteilung') ?></th>
                  <th><?= SettingsUiText::e('CRM-Benutzer') ?></th>
                  <th><?= SettingsUiText::e('Kontakt') ?></th>
                  <th><?= SettingsUiText::e('Bereiche') ?></th>
                  <th><?= SettingsUiText::e('Status') ?></th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($calendarDepartmentSuggestions as $suggestion) : ?>
                  <tr class="<?= !empty($suggestion['can_add']) ? '' : 'dg-cal-suggestions__row--muted' ?>">
                    <td><?= View::escape((string) $suggestion['department_name']) ?></td>
                    <td><?= View::escape((string) $suggestion['user_label']) ?></td>
                    <td>
                      <?php if (!empty($suggestion['has_contact'])) : ?>
                        <a href="/app?page=kontakte&amp;id=<?= (int) $suggestion['contact_id'] ?>"><?= View::escape((string) $suggestion['contact_label']) ?></a>
                      <?php else : ?>
                        <span class="dg-cal-warning"><?= SettingsUiText::e('Nicht gefunden') ?></span>
                      <?php endif; ?>
                    </td>
                    <td><?= View::escape(implode(', ', $suggestion['area_names'] ?? [])) ?></td>
                    <td>
                      <?php if (!empty($suggestion['can_add'])) : ?>
                        Bereit
                      <?php else : ?>
                        <?= View::escape((string) ($suggestion['hint'] ?? '')) ?>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if (!empty($suggestion['can_add'])) : ?>
                        <button
                          type="button"
                          class="dg-button dg-button--small dg-button--primary dg-cal-apply-suggestion"
                          data-suggestion="<?= View::escape(json_encode([
                              'contact_id' => (int) $suggestion['contact_id'],
                              'contact_label' => (string) $suggestion['contact_label'],
                              'user_id' => (int) $suggestion['user_id'],
                              'user_label' => (string) $suggestion['user_label'],
                              'name' => (string) $suggestion['contact_label'],
                              'area_ids' => array_map('intval', $suggestion['area_ids'] ?? []),
                          ], JSON_THROW_ON_ERROR)) ?>"
                        ><?= SettingsUiText::e('Übernehmen') ?></button>
                      <?php elseif (empty($suggestion['has_contact'])) : ?>
                        <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;form=new"><?= SettingsUiText::e('Kontakt anlegen') ?></a>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </details>
      <?php endif; ?>

      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact dg-cal-staff-table">
          <thead>
            <tr>
              <th><?= SettingsUiText::e('Name') ?></th>
              <th><?= SettingsUiText::e('Kontakt') ?></th>
              <th><?= SettingsUiText::e('Bereiche') ?></th>
              <th><?= SettingsUiText::e('Arbeitszeiten') ?></th>
              <th>Reihenf.</th>
              <th><?= SettingsUiText::e('CRM-Benutzer') ?></th>
              <th><?= SettingsUiText::e('Vorgesetzter') ?></th>
              <th><?= SettingsUiText::e('Aktiv') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($calendarEmployees === []) : ?>
              <tr><td colspan="9"><?= SettingsUiText::e('Noch keine Mitarbeiter angelegt.') ?></td></tr>
            <?php else : ?>
              <?php foreach ($calendarEmployees as $employee) : ?>
                <?php
                  $areaNames = [];
                  foreach ($calendarAreas as $area) {
                      if (in_array((int) $area['id'], $employee['area_ids'] ?? [], true)) {
                          $areaNames[] = (string) $area['name'];
                      }
                  }
                  $hasHours = CalendarStaffRepository::employeeHasHours((int) $employee['id']);
                  $hoursSummary = CalendarStaffRepository::hoursSummary((int) $employee['id']);
                  $linkedUserId = (int) ($employee['user_id'] ?? 0);
                  $linkedUser = $linkedUserId > 0 ? UserRepository::findById($linkedUserId) : null;
                  $supervisorId = (int) ($employee['supervisor_id'] ?? 0);
                  $supervisorName = '—';
                  if ($supervisorId > 0) {
                      foreach ($calendarEmployees as $emp) {
                          if ((int) $emp['id'] === $supervisorId) {
                              $supervisorName = (string) $emp['name'];
                              break;
                          }
                      }
                  }
                  $linkedContactId = (int) ($employee['contact_id'] ?? 0);
                  $linkedContactLabel = (string) ($employee['contact_label'] ?? '');
                ?>
                <tr data-employee-row="<?= (int) $employee['id'] ?>">
                  <td><?= View::escape((string) $employee['name']) ?></td>
                  <td>
                    <?php if ($linkedContactId > 0) : ?>
                      <a href="/app?page=kontakte&amp;id=<?= $linkedContactId ?>"><?= View::escape($linkedContactLabel !== '' ? $linkedContactLabel : 'Kontakt #' . $linkedContactId) ?></a>
                    <?php else : ?>
                      <span class="dg-cal-warning"><?= SettingsUiText::e('Kontakt fehlt') ?></span>
                    <?php endif; ?>
                  </td>
                  <td><?= View::escape($areaNames !== [] ? implode(', ', $areaNames) : '—') ?></td>
                  <td>
                    <?php if ($hasHours) : ?>
                      <span class="dg-cal-hours-summary"><?= View::escape($hoursSummary) ?></span>
                    <?php else : ?>
                      <span class="dg-cal-warning"><?= SettingsUiText::e('Noch kein Wochenraster') ?></span>
                    <?php endif; ?>
                    <br>
                    <a class="dg-button dg-button--small" href="/app?page=zeiterfassung-arbeitsplan&amp;employee_id=<?= (int) $employee['id'] ?>"><?= SettingsUiText::e('Arbeitsplan') ?></a>
                  </td>
                  <td><?= (int) $employee['sort_order'] ?></td>
                  <td><?= $linkedUser ? View::escape($linkedUser->displayName) : '—' ?></td>
                  <td><?= View::escape($supervisorName) ?></td>
                  <td><?= !empty($employee['is_active']) ? 'Ja' : 'Nein' ?></td>
                  <td>
                    <button type="button" class="dg-button dg-button--small dg-cal-toggle-hours" data-employee-id="<?= (int) $employee['id'] ?>"><?= SettingsUiText::e('Zeiten') ?></button>
                    <button type="button" class="dg-button dg-button--small dg-cal-edit-employee" data-employee="<?= View::escape(json_encode([
                        'id' => (int) $employee['id'],
                        'name' => (string) $employee['name'],
                        'contact_id' => $linkedContactId,
                        'contact_label' => $linkedContactLabel,
                        'sort_order' => (int) $employee['sort_order'],
                        'is_active' => (int) $employee['is_active'],
                        'user_id' => $linkedUserId,
                        'user_label' => $linkedUser ? $linkedUser->displayName : '',
                        'supervisor_id' => $supervisorId,
                        'area_ids' => array_map('intval', $employee['area_ids'] ?? []),
                    ], JSON_THROW_ON_ERROR)) ?>"><?= SettingsUiText::e('Bearbeiten') ?></button>
                    <button type="button" class="dg-button dg-button--small dg-button--danger dg-cal-delete-employee" data-id="<?= (int) $employee['id'] ?>"><?= SettingsUiText::e('Löschen') ?></button>
                  </td>
                </tr>
                <tr class="dg-cal-hours-row" data-employee-id="<?= (int) $employee['id'] ?>" hidden>
                  <td colspan="9"><div class="dg-cal-hours-host"></div></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <h3 class="dg-subsection-title" id="dg-employee-form-title"><?= SettingsUiText::e('Neuen Mitarbeiter anlegen') ?></h3>
      <form id="dg-calendar-employee-form" class="dg-form">
        <input type="hidden" name="employee_id" id="dg_employee_id" value="">
        <div class="dg-form-grid">
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Kontakt (Mitarbeiter) *') ?></span>
            <select name="contact_id" id="dg_employee_contact" required>
              <option value=""><?= SettingsUiText::e('— Kontakt wählen —') ?></option>
              <?php foreach ($calendarLinkContacts as $contact) : ?>
                <option value="<?= (int) $contact['id'] ?>" data-label="<?= View::escape((string) $contact['label']) ?>"><?= View::escape((string) $contact['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <small class="dg-field-hint"><?= SettingsUiText::e('Pflicht. Eigenmitarbeiter aus Kontakte — Name wird übernommen, wenn leer.') ?></small>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-team';
            $helpFieldName = 'contact_id';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
            <span><?= SettingsUiText::e('Anzeigename (Kalender)') ?></span>
            <input type="text" name="name" id="dg_employee_name" placeholder="<?= SettingsUiText::e('leer = Kontaktname') ?>">
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-team';
            $helpFieldName = 'name';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <label class="dg-field dg-field--checkbox dg-field--wide">
            <span><?= SettingsUiText::e('Bereiche *') ?></span>
            <div class="dg-cal-area-checkboxes">
              <?php foreach ($calendarAreas as $area) : ?>
                <label class="dg-cal-area-check">
                  <input
                    type="checkbox"
                    name="area_ids[]"
                    value="<?= (int) $area['id'] ?>"
                    data-department-id="<?= View::escape(trim((string) ($area['department_id'] ?? ''))) ?>"
                  >
                  <?= View::escape((string) $area['name']) ?><?= empty($area['is_active']) ? ' (inaktiv)' : '' ?>
                </label>
              <?php endforeach; ?>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'kalender-team';
  $helpFieldName = 'area_ids[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
            </div>
          </label>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Reihenfolge') ?></span>
            <input type="number" name="sort_order" id="dg_employee_sort" min="0" value="0">
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-team';
            $helpFieldName = 'sort_order';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('CRM-Benutzer') ?></span>
            <select name="user_id" id="dg_employee_user">
              <option value="0"><?= SettingsUiText::e('— Kein Benutzer —') ?></option>
              <?php foreach ($calendarLinkUsers as $linkUser) : ?>
                <option value="<?= (int) $linkUser->id ?>"><?= View::escape($linkUser->displayName) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="dg-field-hint"><?= SettingsUiText::e('Nur Admin und als Mitarbeiter markierte CRM-Benutzer, die noch keinem Kalender-Mitarbeiter zugeordnet sind.') ?></span>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-team';
            $helpFieldName = 'user_id';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Vorgesetzter') ?></span>
            <select name="supervisor_id" id="dg_employee_supervisor">
              <option value="0"><?= SettingsUiText::e('— Kein Vorgesetzter —') ?></option>
              <?php foreach ($calendarEmployees as $supervisorOption) : ?>
                <option value="<?= (int) $supervisorOption['id'] ?>"><?= View::escape((string) $supervisorOption['name']) ?></option>
              <?php endforeach; ?>
            </select>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-team';
            $helpFieldName = 'supervisor_id';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
            <span><input type="checkbox" name="is_active" id="dg_employee_active" value="1" checked> <?= SettingsUiText::e('Mitarbeiter ist aktiv') ?></span>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-team';
            $helpFieldName = 'is_active';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </div>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary" id="dg-employee-submit"><?= SettingsUiText::e('Mitarbeiter speichern') ?></button>
          <button type="button" class="dg-button" id="dg-employee-cancel" hidden><?= SettingsUiText::e('Abbrechen') ?></button>
        </div>
      </form>

      <?php if ($calendarEmployees !== []) : ?>
        <?php
          $calendarAbsencesFromZ4 = class_exists('TimeAbsenceRepository') && TimeAbsenceRepository::tableReady();
        ?>
        <hr class="dg-cal-divider">
        <h3 class="dg-subsection-title"><?= SettingsUiText::e('Abwesenheiten') ?></h3>
        <?php if ($calendarAbsencesFromZ4) : ?>
          <p class="dg-lead">
            <?= SettingsUiText::e('Spiegel genehmigter Einträge aus der') ?> <strong><?= SettingsUiText::e('Zeiterfassung') ?></strong> <?= SettingsUiText::e('(Urlaub / Krankheit).
            Buchbare Termine werden an diesen Tagen blockiert.
            Pflegen unter') ?>
            <a href="/app?page=zeiterfassung-urlaub"><?= SettingsUiText::e('Urlaub') ?></a>
            bzw.
            <a href="/app?page=zeiterfassung-abwesenheit"><?= SettingsUiText::e('Abwesenheit') ?></a>.
          </p>
        <?php else : ?>
          <p class="dg-lead"><?= SettingsUiText::e('Urlaub, Krankheit und andere Abwesenheiten blockieren ganze Kalendertage für den gewählten Mitarbeiter.') ?></p>
        <?php endif; ?>

        <?php if ($calendarAbsences !== []) : ?>
          <div class="dg-table-wrap">
            <table class="dg-table dg-table--compact">
              <thead>
                <tr>
                  <th><?= SettingsUiText::e('Mitarbeiter') ?></th>
                  <th><?= SettingsUiText::e('Art') ?></th>
                  <th><?= SettingsUiText::e('Von') ?></th>
                  <th><?= SettingsUiText::e('Bis') ?></th>
                  <th><?= SettingsUiText::e('Notiz') ?></th>
                  <?php if (!$calendarAbsencesFromZ4) : ?>
                    <th></th>
                  <?php endif; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($calendarAbsences as $absence) : ?>
                  <tr>
                    <td><?= View::escape((string) $absence['employee_name']) ?></td>
                    <td><?= View::escape(CalendarStaffRepository::absenceTypeLabel((string) $absence['absence_type'])) ?></td>
                    <td><?= View::escape(View::formatDateLabel((string) $absence['start_date'])) ?></td>
                    <td><?= View::escape(View::formatDateLabel((string) $absence['end_date'])) ?></td>
                    <td><?= View::escape((string) ($absence['note'] ?? '')) ?: '—' ?></td>
                    <?php if (!$calendarAbsencesFromZ4) : ?>
                      <td>
                        <button type="button" class="dg-button dg-button--small dg-button--danger dg-cal-delete-absence" data-id="<?= (int) $absence['id'] ?>"><?= SettingsUiText::e('Löschen') ?></button>
                      </td>
                    <?php endif; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else : ?>
          <p class="dg-lead"><?= $calendarAbsencesFromZ4 ? 'Keine genehmigten Abwesenheiten im Spiegelzeitraum.' : 'Keine Abwesenheiten eingetragen.' ?></p>
        <?php endif; ?>

        <?php if (!$calendarAbsencesFromZ4) : ?>
        <h4 class="dg-subsection-title"><?= SettingsUiText::e('Abwesenheit hinzufügen') ?></h4>
        <form id="dg-calendar-absence-form" class="dg-form">
          <div class="dg-form-grid">
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Mitarbeiter *') ?></span>
              <select name="employee_id" required>
                <option value=""><?= SettingsUiText::e('— Bitte wählen —') ?></option>
                <?php foreach ($calendarEmployees as $employee) : ?>
                  <option value="<?= (int) $employee['id'] ?>"><?= View::escape((string) $employee['name']) ?></option>
                <?php endforeach; ?>
              </select>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-team';
              $helpFieldName = 'employee_id';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Art') ?></span>
              <select name="absence_type">
                <option value="vacation"><?= SettingsUiText::e('Urlaub') ?></option>
                <option value="sick"><?= SettingsUiText::e('Krank') ?></option>
                <option value="other"><?= SettingsUiText::e('Sonstiges') ?></option>
              </select>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-team';
              $helpFieldName = 'absence_type';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Von *') ?></span>
              <input type="date" name="start_date" required>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-team';
              $helpFieldName = 'start_date';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Bis *') ?></span>
              <input type="date" name="end_date" required>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-team';
              $helpFieldName = 'end_date';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
              <span><?= SettingsUiText::e('Notiz') ?></span>
              <input type="text" name="note" maxlength="255">
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-team';
              $helpFieldName = 'note';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </div>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"><?= SettingsUiText::e('Abwesenheit hinzufügen') ?></button>
          </div>
        </form>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
  </section>
<?php endif; ?>
