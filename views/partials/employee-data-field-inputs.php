<?php
/**
 * Feld-Eingaben einer Mitarbeiterdaten-Sektion.
 *
 * @var string $sectionKey
 * @var array<string, array<string, mixed>> $sectionFields
 * @var array<string, string> $employeeData
 * @var bool $showEmployeeFields
 * @var bool $canEditPayroll
 * @var list<array<string, string>> $bankAccounts
 * @var array<string, string> $disabilitySupplementaryOptions
 */
?>
      <?php foreach ($sectionFields as $key => $meta) : ?>
        <?php
          $name = 'employee[' . $key . ']';
          $value = $employeeData[$key] ?? '';
          $required = !empty($meta['required']) && $showEmployeeFields;
          if ($key === 'social_security_number' && ($employeeData['social_security_status'] ?? 'pending') !== 'received') {
              $required = false;
          }
          $selectOptions = $meta['type'] === 'select' ? EmployeeData::selectOptions($key) : [];
          $fieldLabel = UiLocale::text('crm.contacts.employee.field.' . $key, (string) ($meta['label'] ?? ''));
          $payrollReadonly = $sectionKey === 'payroll' && !$canEditPayroll;
          $roAttr = $payrollReadonly ? ' disabled' : '';
        ?>
        <?php if ($sectionKey === 'payroll' && $key === 'payroll_payout_bank_index') : ?>
          <div class="dg-form-section dg-field--wide">
            <label class="dg-field dg-field--wide">
            <span><?= View::escape($fieldLabel) ?></span>
            <select name="<?= View::escape($name) ?>"<?= $roAttr ?>>
              <?php if ($bankAccounts === []) : ?>
                <option value="0"><?= View::escape(UiLocale::text('crm.contacts.employee.no_bank', 'Kein Bankkonto — bitte unter Bankverbindung anlegen')) ?></option>
              <?php else : ?>
                <?php foreach ($bankAccounts as $bi => $account) : ?>
                  <?php
                    $iban = trim((string) ($account['iban'] ?? ''));
                    $blabel = trim((string) ($account['label'] ?? ''));
                    $holder = trim((string) ($account['account_holder'] ?? ''));
                    $opt = implode(' · ', array_filter([$blabel !== '' ? $blabel : null, $holder !== '' ? $holder : null, $iban !== '' ? $iban : UiLocale::text('crm.contacts.employee.no_iban', 'ohne IBAN')]));
                  ?>
                  <option value="<?= (int) $bi ?>"<?= (string) (int) $value === (string) (int) $bi ? ' selected' : '' ?>><?= View::escape($opt) ?></option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
            <small class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.employee.bank_hint', 'Konten aus dem Block Bankverbindung dieses Kontakts.')) ?></small>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($sectionKey === 'payroll' && $key === 'child_allowances') : ?>
          <div class="dg-form-section">
            <label class="dg-field">
            <span><?= View::escape($fieldLabel) ?></span>
            <input type="number" name="<?= View::escape($name) ?>" value="<?= View::escape($value) ?>" min="0" max="99" step="0.5" placeholder="<?= View::escape(UiLocale::text('crm.contacts.employee.children_ph', '0 oder 0,5 …')) ?>"<?= $roAttr ?>>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($sectionKey === 'payroll' && $key === 'annual_earnings_estimate_eur') : ?>
          <div class="dg-form-section">
            <label class="dg-field">
            <span><?= View::escape($fieldLabel) ?></span>
            <input type="number" name="<?= View::escape($name) ?>" value="<?= View::escape($value) ?>" min="0" step="0.01" placeholder="<?= View::escape(UiLocale::text('crm.contacts.employee.earnings_ph', 'z. B. 22000')) ?>"<?= $roAttr ?>>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($sectionKey === 'payroll' && $key === 'sv_exempt') : ?>
          <div class="dg-form-section">
            <label class="dg-field dg-field--checkbox">
            <span>
              <input type="checkbox" name="<?= View::escape($name) ?>" value="1"<?= $value === '1' ? ' checked' : '' ?><?= $roAttr ?>>
              <?= View::escape($fieldLabel) ?>
            </span>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <p class="dg-field-hint dg-field--wide"><?= View::escape(UiLocale::text('crm.contacts.employee.sv_exempt_hint', 'Nur wirksam mit Flag „Beherrschender Geschäftsführer“ — sonst beim Speichern verworfen.')) ?></p>
        <?php elseif ($meta['type'] === 'textarea') : ?>
          <div class="dg-form-section dg-field--wide">
            <label class="dg-field dg-field--wide">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <textarea name="<?= View::escape($name) ?>" rows="3"<?= $required ? ' required data-employee-required' : '' ?><?= $roAttr ?>><?= View::escape($value) ?></textarea>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($meta['type'] === 'select' && $selectOptions !== []) : ?>
          <div class="dg-form-section dg-field--wide">
            <label class="dg-field<?= $key === 'social_filing_office' ? ' dg-field--wide' : '' ?>">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <select
              name="<?= View::escape($name) ?>"
              <?php if ($key === 'social_security_status') : ?>data-social-status<?= $required ? ' required data-employee-required' : '' ?><?php endif; ?>
              <?php if ($key === 'social_filing_office') : ?>data-social-filing-office<?= $required ? ' required data-employee-required' : '' ?><?php endif; ?>
              <?php if ($key === 'gender') : ?><?= $required ? ' required data-employee-required' : '' ?><?php endif; ?>
              <?php if ($key === 'payroll_employment_type') : ?>data-payroll-employment-type<?php endif; ?>
              <?= $roAttr ?>
            >
              <?php foreach ($selectOptions as $optVal => $optLabel) : ?>
                <option value="<?= View::escape((string) $optVal) ?>"<?= (string) $value === (string) $optVal ? ' selected' : '' ?>><?= View::escape(UiLocale::text('crm.contacts.employee.option.' . $key . '.' . ((string) $optVal === '' ? 'empty' : (string) $optVal), (string) $optLabel)) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($key === 'social_security_number') : ?>
          <div class="dg-form-section">
            <label class="dg-field">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input
              type="text"
              name="<?= View::escape($name) ?>"
              value="<?= View::escape($value) ?>"
              data-social-sv-number
              placeholder="<?= View::escape(UiLocale::text('crm.contacts.employee.sv_ph', '12-stellig, z. B. 12 123456 M 123')) ?>"
              <?= $required ? ' required data-employee-required' : '' ?>
            >
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($key === 'health_insurance') : ?>
          <div class="dg-form-section">
            <label class="dg-field">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input
              type="text"
              name="<?= View::escape($name) ?>"
              value="<?= View::escape($value) ?>"
              data-health-insurer-name
              autocomplete="off"
              <?= $required ? ' required data-employee-required' : '' ?>
            >
            <div class="dg-health-insurer-suggest dg-bank-suggest" hidden></div>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($key === 'health_insurance_number') : ?>
          <div class="dg-form-section">
            <label class="dg-field">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input
              type="text"
              name="<?= View::escape($name) ?>"
              value="<?= View::escape($value) ?>"
              placeholder="<?= View::escape(UiLocale::text('crm.contacts.employee.ins_ph', '10-stellige Nummer von der Versichertenkarte')) ?>"
              <?= $required ? ' required data-employee-required' : '' ?>
            >
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($key === 'disability_degree') : ?>
          <div class="dg-form-section">
            <label class="dg-field">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input
              type="number"
              name="<?= View::escape($name) ?>"
              value="<?= View::escape($value) ?>"
              min="0"
              max="100"
              step="1"
              inputmode="numeric"
              placeholder="<?= View::escape(UiLocale::text('crm.contacts.employee.degree_ph', 'z. B. 50')) ?>"
              <?= $required ? ' required data-employee-required' : '' ?>
            >
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($key === 'disability_supplementary_codes') : ?>
          <div class="dg-form-section dg-field--wide">
            <label class="dg-field dg-field--wide">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input
              type="text"
              name="<?= View::escape($name) ?>"
              value="<?= View::escape($value) ?>"
              data-disability-supplementary
              autocomplete="off"
              placeholder="<?= View::escape(UiLocale::text('crm.contacts.employee.disability_ph', 'z. B. G, H, Bl — mehrere durch Komma trennen')) ?>"
              <?= $required ? ' required data-employee-required' : '' ?>
            >
            <div
              class="dg-disability-supplementary-suggest"
              data-disability-options="<?= View::escape(json_encode($disabilitySupplementaryOptions, JSON_UNESCAPED_UNICODE)) ?>"
            ></div>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($meta['type'] === 'checkbox') : ?>
          <div class="dg-form-section">
            <label class="dg-field dg-field--checkbox">
            <span>
              <input type="checkbox" name="<?= View::escape($name) ?>" value="1"<?= $value === '1' ? ' checked' : '' ?><?= $roAttr ?>>
              <?= View::escape($fieldLabel) ?>
            </span>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($meta['type'] === 'number') : ?>
          <div class="dg-form-section">
            <label class="dg-field">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input
              type="number"
              name="<?= View::escape($name) ?>"
              value="<?= View::escape($value) ?>"
              min="0"
              max="960"
              step="1"
              placeholder="<?= View::escape(UiLocale::text('crm.contacts.employee.minutes_ph', 'z. B. 480 (= 8 h)')) ?>"
              <?= $required ? ' required data-employee-required' : '' ?>
              <?= $roAttr ?>
            >
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($key === 'health_insurance_website') : ?>
          <div class="dg-form-section dg-field--wide">
            <label class="dg-field dg-field--wide">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input
              type="text"
              inputmode="url"
              autocomplete="url"
              data-website-url="1"
              name="<?= View::escape($name) ?>"
              value="<?= View::escape($value) ?>"
              data-health-insurer-website
              placeholder="https://…"
              <?= $required ? ' required data-employee-required' : '' ?>
              <?= $roAttr ?>
            >
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($key === 'health_insurance_appointment_url') : ?>
          <div class="dg-form-section dg-field--wide">
            <label class="dg-field dg-field--wide">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input
              type="text"
              inputmode="url"
              autocomplete="url"
              data-website-url="1"
              name="<?= View::escape($name) ?>"
              value="<?= View::escape($value) ?>"
              data-health-insurer-appointment
              placeholder="https://…"
              <?= $required ? ' required data-employee-required' : '' ?>
              <?= $roAttr ?>
            >
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($key === 'person_group_key' || $key === 'contribution_group_key') : ?>
          <div class="dg-form-section">
            <label class="dg-field">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input
              type="text"
              inputmode="numeric"
              name="<?= View::escape($name) ?>"
              value="<?= View::escape($value) ?>"
              <?php if ($key === 'person_group_key') : ?>data-person-group-key maxlength="3" placeholder="<?= View::escape(UiLocale::text('crm.contacts.employee.person_group_ph', 'z. B. 101')) ?>"<?php endif; ?>
              <?php if ($key === 'contribution_group_key') : ?>data-contribution-group-key maxlength="8" placeholder="<?= View::escape(UiLocale::text('crm.contacts.employee.contrib_group_ph', 'z. B. 1111')) ?>"<?php endif; ?>
              <?= $required ? ' required data-employee-required' : '' ?>
              <?= $roAttr ?>
            >
            <?php if ($key === 'person_group_key') : ?>
              <small class="dg-field-hint" data-sv-group-hint><?= View::escape(UiLocale::text('crm.contacts.employee.person_group_hint', 'Wird aus der Beschäftigungsart (Lohn) vorgeschlagen, wenn leer oder Standardwert.')) ?></small>
            <?php else : ?>
              <small class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.employee.contrib_hint', 'Vier Stellen KV·RV·AV·PV — Vorschlag aus Beschäftigungsart, jederzeit änderbar.')) ?></small>
            <?php endif; ?>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php elseif ($key === 'training_video_url') : ?>
          <?php
            $trainingLinkOptions = class_exists('AcademyRepository')
              ? AcademyRepository::trainingLinkOptions()
              : [];
            $trainingCourses = [];
            $trainingVideos = [];
            foreach ($trainingLinkOptions as $opt) {
                if (($opt['kind'] ?? '') === 'course') {
                    $trainingCourses[] = $opt;
                } else {
                    $trainingVideos[] = $opt;
                }
            }
          ?>
          <div class="dg-form-section dg-field--wide">
            <label class="dg-field dg-field--wide" data-training-video-field>
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input
              type="url"
              inputmode="url"
              name="<?= View::escape($name) ?>"
              value="<?= View::escape($value) ?>"
              data-training-video-url
              placeholder="https://…"
              <?= $required ? ' required data-employee-required' : '' ?>
              <?= $roAttr ?>
            >
            <?php if ($trainingLinkOptions !== []) : ?>
              <select data-training-video-pick<?= $roAttr !== '' ? ' disabled' : '' ?> aria-label="<?= View::escape(UiLocale::text('crm.contacts.employee.academy_pick', 'Aus Akademie wählen')) ?>">
                <option value=""><?= View::escape(UiLocale::text('crm.contacts.employee.academy_choose', '— Kurs oder Video aus Akademie wählen —')) ?></option>
                <?php if ($trainingCourses !== []) : ?>
                  <optgroup label="<?= View::escape(UiLocale::text('crm.contacts.employee.courses', 'Kurse')) ?>">
                    <?php foreach ($trainingCourses as $opt) : ?>
                      <option value="<?= View::escape((string) $opt['url']) ?>"<?= $value === (string) $opt['url'] ? ' selected' : '' ?>>
                        <?= View::escape((string) $opt['label']) ?>
                      </option>
                    <?php endforeach; ?>
                  </optgroup>
                <?php endif; ?>
                <?php if ($trainingVideos !== []) : ?>
                  <optgroup label="<?= View::escape(UiLocale::text('crm.contacts.employee.videos', 'Videos')) ?>">
                    <?php foreach ($trainingVideos as $opt) : ?>
                      <option value="<?= View::escape((string) $opt['url']) ?>"<?= $value === (string) $opt['url'] ? ' selected' : '' ?>>
                        <?= View::escape((string) $opt['label']) ?>
                      </option>
                    <?php endforeach; ?>
                  </optgroup>
                <?php endif; ?>
              </select>
              <small class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.employee.academy_hint', 'Auswahl übernimmt den Link. Externe URLs bleiben manuell möglich.')) ?></small>
            <?php else : ?>
              <small class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.employee.academy_empty', 'Noch keine veröffentlichten Akademie-Kurse oder Videos — Link manuell eintragen oder unter Akademie anlegen.')) ?></small>
            <?php endif; ?>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <?php if ($trainingLinkOptions !== []) : ?>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = 'Aus Akademie wählen';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <?php endif; ?>
          </div>
        <?php else : ?>
          <div class="dg-form-section">
            <label class="dg-field">
            <span><?= View::escape($fieldLabel) ?><?= $required ? ' *' : '' ?></span>
            <input type="<?= View::escape($meta['type']) ?>" name="<?= View::escape($name) ?>" value="<?= View::escape($value) ?>"<?= $required ? ' required data-employee-required' : '' ?><?= $roAttr ?>>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = $name;
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php endif; ?>
      <?php endforeach; ?>
