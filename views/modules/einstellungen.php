<?php
/**
 * @var array<string, array{label: string, tabs: array<string, array{label: string, lead: string, template: string}>}> $settingsNav
 * @var array{tab: string, tabLabel: string, section: string, sectionLabel: string, lead: string, template: string} $settingsSelection
 * @var array<string, mixed> $dbConfig
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
?>
<div class="dg-wrap dg-settings">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-settings__header">
    <h1 class="dg-page-title"><?= View::escape(UiLocale::text('crm.settings.title', 'Einstellungen')) ?></h1>
    <?php if ($settingsSelection['lead'] !== '') : ?>
      <p class="dg-lead"><?= View::escape(UiLocale::text('crm.settings.lead.' . (string) $settingsSelection['tab'], (string) $settingsSelection['lead'])) ?></p>
    <?php endif; ?>
  </header>

  <div class="dg-settings-layout">
    <aside class="dg-settings-nav" aria-label="<?= View::escape(UiLocale::text('crm.settings.title', 'Einstellungen')) ?>">
      <?php foreach ($settingsNav as $sectionId => $section) : ?>
        <section class="dg-settings-nav__section">
          <h2 class="dg-settings-nav__title"><?= View::escape(UiLocale::text('crm.settings.section.' . $sectionId, (string) $section['label'])) ?></h2>
          <ul class="dg-settings-nav__list">
            <?php foreach ($section['tabs'] as $tabId => $tab) : ?>
              <?php $isActive = $settingsSelection['tab'] === $tabId; ?>
              <li>
                <a
                  href="<?= View::escape(SettingsRegistry::tabUrl($tabId)) ?>"
                  class="dg-settings-nav__link<?= $isActive ? ' is-active' : '' ?>"
                  <?= $isActive ? 'aria-current="page"' : '' ?>
                ><?= View::escape(UiLocale::text('crm.settings.tab.' . $tabId, (string) $tab['label'])) ?></a>
              </li>
            <?php endforeach; ?>
          </ul>
        </section>
      <?php endforeach; ?>
    </aside>

    <div class="dg-settings-main">
      <header class="dg-settings-main__head">
        <div>
          <p class="dg-settings-main__eyebrow"><?= View::escape(UiLocale::text('crm.settings.section.' . (string) $settingsSelection['section'], (string) $settingsSelection['sectionLabel'])) ?></p>
          <h2 class="dg-settings-main__title"><?= View::escape(UiLocale::text('crm.settings.tab.' . (string) $settingsSelection['tab'], (string) $settingsSelection['tabLabel'])) ?></h2>
        </div>
      </header>

      <div class="dg-settings-main__body">
        <?php if ($settingsSelection['template'] === 'database') : ?>
          <?php View::render('settings/tab-system', compact('dbConfig', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'backup') : ?>
          <?php View::render('settings/tab-backup', compact('backupInfo', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'email') : ?>
          <?php View::render('settings/tab-email', compact('mailConfig', 'mailReady', 'mailRecent', 'smtpTestReport', 'mailAddressConfig')); ?>
        <?php elseif ($settingsSelection['template'] === 'postboxes') : ?>
          <?php View::render('settings/tab-postboxes', compact('postboxes', 'postboxMemberOptions', 'kasConfigured')); ?>
        <?php elseif ($settingsSelection['template'] === 'fonts') : ?>
          <?php View::render('settings/tab-fonts', compact('appearanceConfig')); ?>
        <?php elseif ($settingsSelection['template'] === 'date-display') : ?>
          <?php View::render('settings/tab-date-display', compact('dateDisplayConfig', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'crm-appearance') : ?>
          <?php View::render('settings/tab-crm-appearance', compact('crmThemeConfig', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'departments') : ?>
          <?php View::render('settings/tab-departments', compact('departmentsData', 'departmentStaffContacts', 'departmentEmployees', 'notificationTemplateData', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'calendar-team') : ?>
          <?php View::render('settings/tab-calendar-team', compact('dbConnected', 'calendarTeamTab', 'calendarAreas', 'calendarEmployees', 'calendarAbsences', 'calendarLinkUsers', 'calendarDepartmentOptions', 'calendarLinkContacts', 'calendarDepartmentSuggestions')); ?>
        <?php elseif ($settingsSelection['template'] === 'company') : ?>
          <?php View::render('settings/tab-company', compact('companyConfig', 'companyExtended')); ?>
        <?php elseif ($settingsSelection['template'] === 'number-ranges') : ?>
          <?php View::render('settings/tab-number-ranges', compact('numberRangeType', 'numberRangeDoc', 'numberRangeTypes', 'numberRangeHistory', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'working-hours') : ?>
          <?php View::render('settings/tab-working-hours', compact('calendarWorkingHours', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'notifications') : ?>
          <?php View::render('settings/tab-notifications', compact('calendarEmailTemplates', 'calendarNotificationDelivery', 'emailLayout', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'calendar-appearance') : ?>
          <?php View::render('settings/tab-calendar-appearance', compact('calendarAppearanceConfig', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'calendar-embed') : ?>
          <?php View::render('settings/tab-calendar-embed', compact('calendarEmbedConfig', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'steuerkanzlei') : ?>
          <?php View::render('settings/tab-steuerkanzlei', compact('taxAdvisorConfig', 'taxAdvisorCompanyOptions', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'elster') : ?>
          <?php View::render('settings/tab-elster', compact('elsterConfig', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'tse') : ?>
          <?php View::render('settings/tab-tse', compact('tseConfig', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'registerkasse-fibu') : ?>
          <?php View::render('settings/tab-registerkasse-fibu', compact('cashRegisterFiBuConfig', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'ldap') : ?>

          <?php View::render('settings/tab-ldap', compact('ldapConfig', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'chart-of-accounts') : ?>
          <?php View::render('settings/tab-chart-of-accounts', compact('chartOfAccountsConfig', 'dbConnected', 'datevExportSettings')); ?>
        <?php elseif ($settingsSelection['template'] === 'payment-terms') : ?>
          <?php View::render('settings/tab-payment-terms', compact('accountingPaymentSettings', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'belegdarstellung') : ?>
          <?php View::render('settings/tab-belegdarstellung', compact('documentPresentationSettings', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'letterhead') : ?>
          <?php View::render('settings/tab-letterhead', compact('letterheadSettings', 'letterheadCompany', 'letterheadMissingMandatory', 'letterheadCompliance', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'time-tracking') : ?>
          <?php View::render('settings/tab-time-tracking', compact('timeTrackingSettings', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'lohn') : ?>
          <?php View::render('settings/tab-lohn', compact('payrollEmployerForm', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'recruiting-privacy') : ?>
          <?php View::render('settings/tab-recruiting-privacy', compact('recruitingPrivacyForm', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'recruiting-mail') : ?>
          <?php View::render('settings/tab-recruiting-mail', compact('recruitingMailForm', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'youtube-publish') : ?>
          <?php View::render('settings/tab-youtube-publish', compact('youtubePublishForm', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'linkedin-publish') : ?>
          <?php View::render('settings/tab-linkedin-publish', compact('linkedinPublishForm', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'instagram-publish') : ?>
          <?php View::render('settings/tab-instagram-publish', compact('instagramPublishForm', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'tiktok-publish') : ?>
          <?php View::render('settings/tab-tiktok-publish', compact('tiktokPublishForm', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'xing-recruiting') : ?>
          <?php View::render('settings/tab-xing-recruiting', compact('xingRecruitingForm', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'linkedin-recruiting') : ?>
          <?php View::render('settings/tab-linkedin-recruiting', compact('linkedinRecruitingForm', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'lager-struktur') : ?>
          <?php View::render('settings/tab-lager-struktur', compact('dbConnected', 'lagerStrukturTab', 'stockLocations', 'stockHalls', 'stockShelves', 'stockLocationOptions')); ?>
        <?php elseif ($settingsSelection['template'] === 'einheiten') : ?>
          <?php View::render('settings/tab-einheiten', compact('dbConnected', 'catalogUnits')); ?>
        <?php elseif ($settingsSelection['template'] === 'legal-products') : ?>
          <?php View::render('settings/tab-legal-products', compact('legalProductsConfig', 'dbConnected')); ?>
        <?php elseif ($settingsSelection['template'] === 'order-fulfillment') : ?>
          <?php View::render('settings/tab-order-fulfillment', compact('orderFulfillmentSettings', 'dbConnected')); ?>
        <?php else : ?>
          <?php View::render('settings/tab-placeholder', [
              'tabLabel' => $settingsSelection['tabLabel'],
              'lead' => $settingsSelection['lead'],
          ]); ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
