<?php
/** @var string $title */
/** @var User $user */
/** @var string|null $navMode */
/** @var list<array{id: string, name: string, member_role: string}> $departments */
/** @var string $contentTemplate */
/** @var list<array{slug: string, label: string, icon: string, href: string}> $sidebarItems */
/** @var array{slug: string, label: string, icon: string}|null $settingsItem */
/** @var array{label: string, items: list<array{slug: string, label: string, icon: string, href: string}>}|null $buchhaltungSection */
/** @var array{label: string, items: list<array{slug: string, label: string, icon: string, href: string}>}|null $registerkasseSection */
/** @var array{label: string, items: list<array{slug: string, label: string, icon: string, href: string}>}|null $dienstleistungenSection */
/** @var array{label: string, items: list<array{slug: string, label: string, icon: string, href: string}>}|null $hrSection */
/** @var array{label: string, items: list<array{slug: string, label: string, icon: string, href: string}>}|null $lohnSection */
/** @var array{label: string, items: list<array{slug: string, label: string, icon: string, href: string}>}|null $warenwirtschaftSection */
/** @var array{label: string, items: list<array{slug: string, label: string, icon: string, href: string}>}|null $websiteSection */
/** @var array{label: string, items: list<array{slug: string, label: string, icon: string, href: string}>}|null $kommunikationSection */
/** @var string $belegeFocus */
/** @var string $currentPage */
$homeHref = RoleResolver::isCustomer($user) ? '/app?area=profile' : '/app';
$title = UiLocale::frameTitle((string) $title, (string) ($currentPage ?? ''));
$pageTitle = $title . ' – ' . App::config('crm_name');
$belegeFocus = (string) ($belegeFocus ?? '');
?>
<!DOCTYPE html>
<html lang="<?= View::escape(UiLocale::htmlLang()) ?>">
<head>
<?php View::render('partials/head', compact('pageTitle')); ?>
</head>
<body class="dg-app">
  <?php
    $supportBannerGrant = null;
    $supportSessionActive = class_exists('SupportSession') && SupportSession::isActive();
    if (!$supportSessionActive && class_exists('SupportAccessService')) {
      $supportBannerGrant = SupportAccessService::activeGrant();
    }
  ?>
  <?php if ($supportSessionActive) : ?>
    <div class="dg-support-banner dg-support-banner--active" role="status">
      <?= View::escape(UiLocale::text('crm.shell.support_active', 'Ganz Soft Support-Session aktiv')) ?> ·
      <a href="/app?page=support-zuschauen"><?= View::escape(UiLocale::text('crm.shell.support_watch', 'Bildschirm zuschauen')) ?></a> ·
      <a href="/logout"><?= View::escape(UiLocale::text('crm.shell.support_end', 'Session beenden')) ?></a>
    </div>
  <?php elseif (is_array($supportBannerGrant)) : ?>
    <div class="dg-support-banner" role="status">
      <?= View::escape(UiLocale::tf('crm.shell.support_grant', ['remaining' => SupportAccessService::remainingLabel($supportBannerGrant)], 'Support-Freigabe aktiv (noch ' . SupportAccessService::remainingLabel($supportBannerGrant) . ')')) ?> ·
      <a href="/app?page=support-freigabe"><?= View::escape(UiLocale::text('crm.shell.support_manage', 'Verwalten')) ?></a>
    </div>
  <?php endif; ?>
  <?php
    $firmSwitcher = FirmSwitcherService::forCurrentRequest();
    $firmSsoOn = class_exists('FirmSsoService') && FirmSsoService::isEnabled();
    $firmSwitchSupportBlocked = class_exists('SupportSession') && SupportSession::isActive();
    $firmSwitchedNotice = !empty($_SESSION['firm_switched_notice']);
    if ($firmSwitchedNotice) {
        unset($_SESSION['firm_switched_notice']);
    }
  ?>
  <?php if ($firmSwitchedNotice) : ?>
    <div class="dg-firm-switch-notice" role="status"><?= View::escape(UiLocale::text('crm.shell.firm_switched', 'Firma gewechselt — Sie sind angemeldet.')) ?></div>
  <?php endif; ?>
  <header id="dg-adminbar" class="dg-adminbar" role="banner">
    <div class="dg-adminbar__left">
      <?php if (!empty($firmSwitcher['enabled'])) : ?>
        <div class="dg-adminbar__menu dg-adminbar__menu--firm" data-menu>
          <button type="button" class="dg-adminbar__brand dg-adminbar__brand--switch" aria-expanded="false" aria-haspopup="true" data-menu-toggle>
            <img src="<?= View::escape(AppearanceSettings::logoUrl()) ?>" alt="<?= View::escape(AppearanceSettings::logoAlt()) ?>" class="dg-adminbar__logo <?= View::escape(AppearanceSettings::logoShapeClass()) ?>">
            <span class="dg-adminbar__name"><?= View::keep((string) ($firmSwitcher['current_label'] ?? App::config('crm_name'))) ?></span>
            <span class="dg-adminbar__caret" aria-hidden="true"></span>
          </button>
          <div class="dg-adminbar__dropdown" role="menu" hidden data-menu-panel>
            <div class="dg-adminbar__dropdown-meta">
              <strong><?= View::escape(UiLocale::text('crm.shell.firm_switch', 'Firma wechseln')) ?></strong>
              <?php if ($firmSwitchSupportBlocked) : ?>
                <span><?= View::escape(UiLocale::text('crm.shell.firm_support', 'In der Support-Session nicht verfügbar')) ?></span>
              <?php elseif ($firmSsoOn) : ?>
                <span><?= View::escape(UiLocale::text('crm.shell.firm_sso', 'Weiterleitung mit automatischer Anmeldung')) ?></span>
              <?php else : ?>
                <span><?= View::escape(UiLocale::text('crm.shell.firm_login', 'Weiterleitung zur Instanz · erneuter Login')) ?></span>
              <?php endif; ?>
            </div>
            <?php foreach ($firmSwitcher['firms'] as $firmRow) : ?>
              <?php
                $isCurrentFirm = !empty($firmRow['is_current']);
                $isArchive = (($firmRow['status'] ?? '') === 'archive_readonly');
                $firmLabel = (string) ($firmRow['label'] ?? $firmRow['domain'] ?? '');
                $firmShown = View::keep($firmLabel);
                if ($isArchive) {
                    $firmShown .= View::escape(UiLocale::text('crm.shell.archive', ' (Archiv)'));
                }
              ?>
              <?php if ($isCurrentFirm) : ?>
                <span class="dg-adminbar__firm-current" role="menuitem" aria-current="true"><?= $firmShown ?></span>
              <?php elseif ($firmSwitchSupportBlocked) : ?>
                <span class="dg-adminbar__firm-disabled" role="menuitem" aria-disabled="true"><?= $firmShown ?></span>
              <?php else : ?>
                <form method="post" action="/firm-switch" class="dg-adminbar__firm-form">
                  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                  <input type="hidden" name="domain" value="<?= View::escape((string) ($firmRow['domain'] ?? '')) ?>">
                  <button type="submit" role="menuitem"><?= $firmShown ?></button>
                </form>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        </div>
      <?php else : ?>
        <a class="dg-adminbar__brand" href="<?= View::escape($homeHref) ?>">
          <img src="<?= View::escape(AppearanceSettings::logoUrl()) ?>" alt="<?= View::escape(AppearanceSettings::logoAlt()) ?>" class="dg-adminbar__logo <?= View::escape(AppearanceSettings::logoShapeClass()) ?>">
          <span class="dg-adminbar__name"><?= View::keep((string) ($firmSwitcher['current_label'] ?? App::config('crm_name'))) ?></span>
        </a>
      <?php endif; ?>
    </div>

    <div class="dg-adminbar__center">
      <?php if ($navMode === 'admin') : ?>
        <div class="dg-adminbar__menu" data-menu>
          <button type="button" class="dg-adminbar__menu-toggle" aria-expanded="false" aria-haspopup="true" data-menu-toggle>
            <?= View::escape(UiLocale::text('crm.shell.admin', 'Admin')) ?>
            <span class="dg-adminbar__caret" aria-hidden="true"></span>
          </button>
          <div class="dg-adminbar__dropdown" role="menu" hidden data-menu-panel>
            <a href="/app" role="menuitem"><?= View::escape(UiLocale::text('crm.shell.overview', 'Übersicht')) ?></a>
            <a href="/app?area=users" role="menuitem"><?= View::escape(UiLocale::text('crm.shell.users', 'Benutzer & Mitarbeiter')) ?></a>
            <a href="/app?area=departments" role="menuitem"><?= View::escape(UiLocale::text('crm.shell.departments', 'Abteilungen')) ?></a>
          </div>
        </div>
      <?php elseif ($navMode === 'department') : ?>
        <div class="dg-adminbar__menu" data-menu>
          <button type="button" class="dg-adminbar__menu-toggle" aria-expanded="false" aria-haspopup="true" data-menu-toggle>
            <?= View::escape(UiLocale::text('crm.shell.department', 'Abteilung')) ?>
            <span class="dg-adminbar__caret" aria-hidden="true"></span>
          </button>
          <div class="dg-adminbar__dropdown" role="menu" hidden data-menu-panel>
            <?php foreach ($departments as $department) : ?>
              <a href="/app?dept=<?= View::escape($department['id']) ?>" role="menuitem">
                <?= View::escape($department['name']) ?>
                <?php if ($department['member_role'] === 'leader') : ?>
                  <span class="dg-adminbar__badge"><?= View::escape(UiLocale::text('crm.shell.leader', 'Leitung')) ?></span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <div class="dg-adminbar__right">
      <?php
        $localeReturn = (string) ($_SERVER['REQUEST_URI'] ?? '/app');
        View::partial('partials/ui-locale-form', [
            'localeFormVariant' => 'bar',
            'localeReturn' => $localeReturn,
        ]);
      ?>
      <div class="dg-adminbar__menu dg-adminbar__menu--user" data-menu>
        <button type="button" class="dg-adminbar__user-toggle" aria-expanded="false" aria-haspopup="true" data-menu-toggle>
          <span class="dg-adminbar__avatar" aria-hidden="true"><?= View::keep(strtoupper(substr($user->displayName, 0, 1))) ?></span>
          <span class="dg-adminbar__username"><?= View::keep($user->displayName) ?></span>
          <span class="dg-adminbar__caret" aria-hidden="true"></span>
        </button>
        <div class="dg-adminbar__dropdown dg-adminbar__dropdown--right" role="menu" hidden data-menu-panel>
          <div class="dg-adminbar__dropdown-meta">
            <strong><?= View::keep($user->displayName) ?></strong>
            <span><?= View::escape($user->email) ?></span>
            <span><?= View::escape(RoleResolver::roleLabel($user)) ?></span>
          </div>
          <?php if (!RoleResolver::isCustomer($user)) : ?>
            <a href="/app?area=profile" role="menuitem"><?= View::escape(UiLocale::text('crm.shell.profile', 'Mein Profil')) ?></a>
          <?php endif; ?>
          <a href="/logout" role="menuitem"><?= View::escape(UiLocale::text('crm.shell.logout', 'Abmelden')) ?></a>
        </div>
      </div>
    </div>
  </header>

  <div class="dg-shell">
    <aside id="dg-sidebar" class="dg-sidebar" aria-label="<?= View::escape(UiLocale::text('crm.shell.sidebar', 'Seitenleiste')) ?>">
      <?php
        $settingsTab = (string) ($_GET['tab'] ?? '');
        $markActive = static function (array $items, callable $isActive) use ($currentPage): array {
            $out = [];
            foreach ($items as $item) {
                $row = $item;
                $row['is_active'] = (bool) $isActive($item, $currentPage);
                $out[] = $row;
            }
            return $out;
        };
        $sectionHasActive = static function (array $items): bool {
            foreach ($items as $item) {
                if (!empty($item['is_active'])) {
                    return true;
                }
            }
            return false;
        };

        $navItems = $markActive($sidebarItems, static fn (array $item, string $page): bool => $page === $item['slug']);
        View::render('partials/sidebar-section', [
            'sectionId' => 'nav',
            'sectionLabel' => 'Navigation',
            'sectionItems' => $navItems,
            'sectionOpen' => $sectionHasActive($navItems),
        ]);

        if (!empty($kommunikationSection)) {
            $kommItems = $markActive(
                $kommunikationSection['items'],
                static fn (array $item, string $page): bool => $page === $item['slug']
            );
            View::render('partials/sidebar-section', [
                'sectionId' => 'kommunikation',
                'sectionLabel' => (string) $kommunikationSection['label'],
                'sectionItems' => $kommItems,
                'sectionOpen' => $sectionHasActive($kommItems),
            ]);
        }

        if (!empty($dienstleistungenSection)) {
            $dlItems = $markActive(
                $dienstleistungenSection['items'],
                static function (array $item, string $page) use ($belegeFocus): bool {
                    return ($item['slug'] === 'dienstleistungen-auftraege'
                            && $page === 'buchhaltung-belege'
                            && $belegeFocus === 'dienstleistungen')
                        || ($item['slug'] === 'auftraege' && ($page === 'auftraege' || $page === 'auftrag'))
                        || ($item['slug'] === 'auftraege-board' && $page === 'auftraege-board')
                        || ($item['slug'] === 'auftraege-auswertung' && $page === 'auftraege-auswertung')
                        || ($item['slug'] === 'auftraege-pipeline' && $page === 'auftraege-pipeline')
                        || ($item['slug'] === 'auftraege-zeitplan' && $page === 'auftraege-zeitplan')
                        || ($item['slug'] === 'artikel-leistungen'
                            && ($page === 'artikel-leistungen' || str_starts_with($page, 'artikel')));
                }
            );
            View::render('partials/sidebar-section', [
                'sectionId' => 'dienstleistungen',
                'sectionLabel' => (string) $dienstleistungenSection['label'],
                'sectionItems' => $dlItems,
                'sectionOpen' => $sectionHasActive($dlItems),
            ]);
        }

        if (!empty($hrSection)) {
            $hrItems = $markActive(
                $hrSection['items'],
                static function (array $item, string $page) use ($settingsTab): bool {
                    return $page === $item['slug']
                        || ($item['slug'] === 'zeiterfassung' && str_starts_with($page, 'zeiterfassung-'))
                        || ($item['slug'] === 'akademie' && str_starts_with($page, 'akademie'))
                        || ($item['slug'] === 'einstellungen-lohn'
                            && $page === 'einstellungen'
                            && $settingsTab === 'lohn');
                }
            );
            View::render('partials/sidebar-section', [
                'sectionId' => 'hr',
                'sectionLabel' => (string) $hrSection['label'],
                'sectionItems' => $hrItems,
                'sectionOpen' => $sectionHasActive($hrItems),
            ]);
        }

        if (!empty($warenwirtschaftSection)) {
            $wwItems = $markActive(
                $warenwirtschaftSection['items'],
                static function (array $item, string $page): bool {
                    return $page === $item['slug']
                        || ($item['slug'] === 'rezeptur' && str_starts_with($page, 'rezeptur'))
                        || ($item['slug'] === 'lager' && str_starts_with($page, 'lager'))
                        || ($item['slug'] === 'artikel-leistungen' && str_starts_with($page, 'artikel'));
                }
            );
            View::render('partials/sidebar-section', [
                'sectionId' => 'warenwirtschaft',
                'sectionLabel' => (string) $warenwirtschaftSection['label'],
                'sectionItems' => $wwItems,
                'sectionOpen' => $sectionHasActive($wwItems),
            ]);
        }

        if (!empty($buchhaltungSection)) {
            $buhaItems = $markActive(
                $buchhaltungSection['items'],
                static function (array $item, string $page) use ($belegeFocus): bool {
                    return $page === $item['slug']
                        && !($item['slug'] === 'buchhaltung-belege' && $belegeFocus === 'dienstleistungen');
                }
            );
            View::render('partials/sidebar-section', [
                'sectionId' => 'buchhaltung',
                'sectionLabel' => (string) $buchhaltungSection['label'],
                'sectionItems' => $buhaItems,
                'sectionOpen' => $sectionHasActive($buhaItems),
                'sectionModifier' => 'buchhaltung',
            ]);
        }

        if (!empty($registerkasseSection)) {
            $rkItems = $markActive(
                $registerkasseSection['items'],
                static function (array $item, string $page): bool {
                    return $page === $item['slug']
                        || str_starts_with($page, 'registerkasse-');
                }
            );
            View::render('partials/sidebar-section', [
                'sectionId' => 'registerkasse',
                'sectionLabel' => (string) $registerkasseSection['label'],
                'sectionItems' => $rkItems,
                'sectionOpen' => $sectionHasActive($rkItems),
            ]);
        }

        if (!empty($websiteSection)) {
            $websiteItems = $markActive(
                $websiteSection['items'],
                static function (array $item, string $page): bool {
                    return $page === $item['slug']
                        || ($item['slug'] === 'website-seiten' && $page === 'website-seite-form')
                        || ($item['slug'] === 'website-formulare'
                            && ($page === 'website-formular-form' || $page === 'website-formular-inbox'));
                }
            );
            View::render('partials/sidebar-section', [
                'sectionId' => 'website',
                'sectionLabel' => (string) $websiteSection['label'],
                'sectionItems' => $websiteItems,
                'sectionOpen' => $sectionHasActive($websiteItems),
            ]);
        }

        if (!empty($kdvSection)) {
            $kdvItems = $markActive(
                $kdvSection['items'],
                static fn (array $item, string $page): bool => $page === $item['slug']
            );
            View::render('partials/sidebar-section', [
                'sectionId' => 'kdv',
                'sectionLabel' => (string) $kdvSection['label'],
                'sectionItems' => $kdvItems,
                'sectionOpen' => $sectionHasActive($kdvItems),
            ]);
        }

        $hilfeItem = MenuRegistry::hilfeItem($user);
        $systemItems = [];
        if (is_array($hilfeItem)) {
            $systemItems[] = [
                'slug' => 'hilfe',
                'label' => (string) $hilfeItem['label'],
                'icon' => (string) $hilfeItem['icon'],
                'href' => '/app?page=hilfe',
                'is_active' => $currentPage === 'hilfe',
            ];
        }
        if (!empty($settingsItem)) {
            $systemItems[] = [
                'slug' => 'einstellungen',
                'label' => (string) $settingsItem['label'],
                'icon' => 'settings',
                'href' => '/app?page=einstellungen',
                'is_active' => $currentPage === 'einstellungen' && $settingsTab !== 'lohn',
            ];
        }
        if ($systemItems !== []) {
            View::render('partials/sidebar-section', [
                'sectionId' => 'system',
                'sectionLabel' => 'System',
                'sectionItems' => $systemItems,
                'sectionOpen' => $sectionHasActive($systemItems),
                'sectionModifier' => 'system',
            ]);
        }
      ?>
    </aside>

    <main id="dg-content" class="dg-content">
      <?php View::render($contentTemplate, get_defined_vars()); ?>
    </main>
  </div>

  <?php if (($settingsSelection['template'] ?? '') === 'company') : ?>
    <script>
      window.dgCompanySettings = {
        finanzamtUrl: '/api/finanzamt-lookup',
        csrf: <?= json_encode(Csrf::token(), JSON_THROW_ON_ERROR) ?>,
        industryUvMap: <?= json_encode(IndustryBranches::industryUvMap(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>,
        uvCarriers: <?= json_encode(UvCarriers::all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>
      };
      window.dgBankConfig = {
        url: '/api/bank-suggest',
        csrf: <?= json_encode(Csrf::token(), JSON_THROW_ON_ERROR) ?>
      };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/bank-autocomplete.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-company.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'fonts') : ?>
    <script>
      window.dgFontSettings = {
        families: <?= json_encode(AppearanceSettings::fontFamilyMap(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>
      };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-fonts.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'departments') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-departments.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'number-ranges') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-number-ranges.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'calendar-team') : ?>
    <script>
      window.dgCalendarStaff = {
        timeOptions: <?= json_encode(CalendarStaffRepository::timeOptions(), JSON_THROW_ON_ERROR) ?>,
        linkContacts: <?= json_encode($calendarLinkContacts ?? [], JSON_THROW_ON_ERROR) ?>,
        areaDepartments: <?= json_encode(CalendarStaffRepository::areaDepartmentMap(), JSON_THROW_ON_ERROR) ?>,
        departmentSuggestions: <?= json_encode($calendarDepartmentSuggestions ?? [], JSON_THROW_ON_ERROR) ?>
      };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-calendar-team.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/kontakte-form') : ?>
    <script>
      window.dgBankConfig = {
        url: '/api/bank-suggest',
        csrf: <?= json_encode(Csrf::token(), JSON_THROW_ON_ERROR) ?>
      };
      window.dgHealthInsurerConfig = {
        url: '/api/health-insurer-suggest',
        csrf: <?= json_encode(Csrf::token(), JSON_THROW_ON_ERROR) ?>
      };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/bank-autocomplete.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/health-insurer-autocomplete.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/disability-supplementary.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/training-video-picker.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/payroll-sv-group-suggest.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'date-display') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-date-display.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'crm-appearance') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-crm-appearance.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'calendar-appearance') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-calendar-appearance.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (in_array(($settingsSelection['template'] ?? ''), ['notifications', 'departments'], true)) : ?>
    <script>
      window.dgCalendarEmailPreview = {
        url: '/api/calendar-email-preview',
        csrf: <?= json_encode(Csrf::token(), JSON_THROW_ON_ERROR) ?>
      };
    </script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'notifications') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-notifications.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'lager-struktur') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-lager-struktur.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'calendar-articles' || ($contentTemplate ?? '') === 'modules/artikel-leistungen') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/settings-calendar-articles.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/terminkalender-form') : ?>
    <script>
      window.dgBookingForm = {
        apiUrl: '/api/booking-slots',
        contactSearchUrl: '/api/booking-slots?action=contacts',
        articleId: <?= (int) ($form['article_id'] ?? 0) ?>,
        employeeId: <?= (int) ($form['employee_id'] ?? 0) ?>,
        excludeBookingId: <?= (int) ($bookingId ?? 0) ?>,
        initialDate: <?= json_encode($form['slot_date'] ?? '', JSON_THROW_ON_ERROR) ?>,
        initialTime: <?= json_encode($form['slot_time'] ?? '', JSON_THROW_ON_ERROR) ?>,
        slotStepMinutes: <?= (int) BookingSlotService::slotStepMinutes() ?>,
        articles: <?= json_encode($bookingArticleOptions ?? [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>,
        employees: <?= json_encode($bookingEmployeeOptions ?? [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>
      };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/terminkalender-form.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (in_array(($contentTemplate ?? ''), ['modules/bilder', 'modules/bilder-edit'], true)) : ?>
    <link rel="stylesheet" href="<?= View::escape(Asset::url('/assets/vendor/cropper.min.css')) ?>">
    <script>
      window.dgMedia = {
        apiUrl: '/api/media',
        csrf: <?= json_encode(Csrf::token(), JSON_THROW_ON_ERROR) ?>
      };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/vendor/cropper.min.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/bilder.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/kontakte-form') : ?>
    <script>
      window.dgKontakteForm = {
        supplierNumberPreview: <?= json_encode($kontakteSupplierNumberPreview ?? '', JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>
      };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/contact-company-links.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/kontakte-form.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/voucher-contact-bridge.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/buchhaltung-konten') : ?>
    <script>
      window.dgBuchhaltungKonten = {
        apiUrl: '/api/chart-account',
        accountDigits: <?= (int) ChartOfAccountsSettings::accountDigits() ?>,
        csrf: <?= json_encode(Csrf::token(), JSON_THROW_ON_ERROR) ?>
      };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/buchhaltung-konten.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (in_array(($contentTemplate ?? ''), ['modules/buchhaltung-belege', 'modules/buchhaltung-beleg-form'], true)) : ?>
    <script>
      window.dgBuchhaltungBelege = {
        apiUrl: '/api/voucher',
        chartApiUrl: '/api/chart-account',
        typeHints: <?= json_encode(VoucherRepository::voucherTypeOptions(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>,
        typeDescriptions: <?= json_encode(array_combine(
            array_keys(VoucherRepository::voucherTypeOptions()),
            array_map(static fn (string $key): string => VoucherRepository::voucherTypeHint($key), array_keys(VoucherRepository::voucherTypeOptions()))
        ), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>,
        reverseCharge: <?= json_encode(
            VoucherReverseCharge::clientConfig($chartOfAccountsConfig['skr_type'] ?? 'skr03'),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        paymentStatusHints: <?= json_encode(array_combine(
            array_keys(VoucherPaymentStatus::options()),
            array_map(
                static fn (string $key): string => VoucherPaymentStatus::hint($key),
                array_keys(VoucherPaymentStatus::options())
            )
        ), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) ?>,
        autoInvoiceTypes: <?= json_encode(
            VoucherRepository::autoInvoiceNumberLabels(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        documentKindOptions: <?= json_encode(
            (!empty($belegeFormFocus) && $belegeFormFocus === VoucherBelegeBoard::FOCUS_DIENSTLEISTUNGEN)
                ? VoucherDocumentKind::optionsForDienstleistungen()
                : VoucherDocumentKind::options(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        documentKindNumberLabels: <?= json_encode(
            VoucherRepository::autoDocumentKindNumberLabels(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        nonBookableDocumentKinds: <?= json_encode(
            [
                VoucherDocumentKind::OFFER,
                VoucherDocumentKind::WORK_ORDER,
                VoucherDocumentKind::ORDER_CONFIRMATION,
                VoucherDocumentKind::DELIVERY_NOTE,
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        documentStatusLabels: <?= json_encode(
            VoucherDocumentStatus::options(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        documentStatusByKind: <?= json_encode(
            array_combine(
                array_keys(VoucherDocumentKind::options()),
                array_map(
                    static fn (string $kind): array => VoucherDocumentStatus::allowedForKind($kind),
                    array_keys(VoucherDocumentKind::options())
                )
            ),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        incomeVoucherTypes: <?= json_encode(
            VoucherIncomePositions::voucherTypesWithItems(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        revenueAccounts: <?= json_encode(
            VoucherIncomePositions::defaultRevenueAccounts($chartOfAccountsConfig['skr_type'] ?? 'skr03'),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        accrual: <?= json_encode(
            VoucherAccrual::clientConfig($chartOfAccountsConfig['skr_type'] ?? 'skr03'),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        tipPassThroughAccount: <?= json_encode(
            LedgerAccounts::tipPassThroughAccount($chartOfAccountsConfig['skr_type'] ?? 'skr03'),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        giftLiabilityAccount: <?= json_encode(
            VoucherIncomePositions::giftLiabilityAccount($chartOfAccountsConfig['skr_type'] ?? 'skr03'),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        giftLiabilityAccountName: <?= json_encode(
            (static function () use ($chartOfAccountsConfig): string {
                $skr = $chartOfAccountsConfig['skr_type'] ?? 'skr03';
                ChartAccountRepository::ensureSeeded($skr);
                $number = VoucherIncomePositions::giftLiabilityAccount($skr);
                $row = ChartAccountRepository::findByNumber($number, $skr);

                return (string) ($row['name'] ?? 'Ausgegebene Geschenkgutscheine');
            })(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        documentLegalClauses: <?= json_encode(
            VoucherDocumentLegalClause::clientConfig(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>,
        voucherId: <?= ($contentTemplate ?? '') === 'modules/buchhaltung-beleg-form' ? (int) ($voucherId ?? 0) : 0 ?>,
        offerValidDays: <?= (int) DocumentPresentationSettings::offerValidDays() ?>,
        csrf: <?= json_encode(Csrf::token(), JSON_THROW_ON_ERROR) ?>,
        initialFiles: <?= json_encode(
            ($contentTemplate ?? '') === 'modules/buchhaltung-beleg-form' && is_array($form['files'] ?? null)
                ? $form['files']
                : [],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ) ?>
      };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/buchhaltung-belege.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/buchhaltung-beleg-form') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/voucher-contact-bridge.js')) ?>" defer></script>
    <script type="module" src="<?= View::escape(Asset::url('/assets/js/buchhaltung-import.mjs')) ?>"></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/buchhaltung-ueberweisungen') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/vendor/qrcode.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/buchhaltung-ueberweisungen.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($settingsSelection['template'] ?? '') === 'calendar-embed') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/vendor/qr-code-styling.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/emoji-catalog.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/website-menu-icon-picker.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/calendar-booking-qr.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (
      ($settingsSelection['template'] ?? '') === 'letterhead'
      || ($contentTemplate ?? '') === 'modules/gutscheine-flyer-vorlagen'
  ) : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/letterhead-settings.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/website-gutschein-flyer') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/vendor/qrcode.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/website-menu') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/website-menu-icon-picker.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/website-seite-form') : ?>
    <?php
      try {
          $dgWebsiteBuilderJson = json_encode([
              'mediaListUrl' => '/api/media?action=list',
              'videoListUrl' => '/api/website-videos?action=list',
              'csrf' => Csrf::token(),
              'forms' => $websiteFormOptions ?? [],
              'patterns' => WebsitePagePatterns::forEditor(),
              'pageKind' => (string) (($form['layout']['page_kind'] ?? '') ?: ''),
              'isOnlineBookingPage' => WebsitePageRepository::isOnlineBookingPage($form ?? []),
          ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
      } catch (Throwable) {
          $dgWebsiteBuilderJson = json_encode([
              'mediaListUrl' => '/api/media?action=list',
              'videoListUrl' => '/api/website-videos?action=list',
              'csrf' => Csrf::token(),
              'forms' => [],
              'patterns' => [],
              'pageKind' => '',
              'isOnlineBookingPage' => false,
          ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
      }
    ?>
    <script>
      window.dgWebsiteBuilder = <?= $dgWebsiteBuilderJson ?>;
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/website-builder.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/website-formular-form') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/website-form-builder.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/dokumentenverfasser-form') : ?>
    <script>
      window.dgWriterEditor = {
        mountId: 'dg-writer-editor',
        formId: 'dg-writer-form',
        jsonInputId: 'dg-writer-body-tiptap',
        htmlInputId: 'dg-writer-body-html',
        paragraphsHostId: 'dg-writer-paragraphs-sync',
        editable: <?= !empty($canEdit) && WriterDocument::normalizeStatus((string) (($writerForm['status'] ?? 'draft'))) === WriterDocument::STATUS_DRAFT ? 'true' : 'false' ?>,
        mediaListUrl: '/api/media?action=list',
        assistUrl: '/api/writer-assist',
        previewUrl: <?= json_encode(
            (($writerDocumentId ?? 0) > 0)
                ? '/app?page=dokumentenverfasser-form&writer_preview=1&id=' . (int) $writerDocumentId
                : '/app?page=dokumentenverfasser-form&writer_preview=1&sample=1',
            JSON_THROW_ON_ERROR
        ) ?>,
        csrf: <?= json_encode(Csrf::token(), JSON_THROW_ON_ERROR) ?>,
        initialJson: <?= json_encode(
            WriterDocument::tipTapDocument(is_array($writerForm ?? null) ? $writerForm : WriterDocument::empty()),
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS
        ) ?>
      };
    </script>
    <script>
      window.dgWriterContactPicker = {
        apiUrl: '/api/writer-assist',
        documentId: <?= (int) ($writerDocumentId ?? 0) ?>
      };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/emoji-catalog.js')) ?>" defer></script>
    <script type="module" src="<?= View::escape(Asset::url('/assets/js/writer-editor.js')) ?>"></script>
    <script src="<?= View::escape(Asset::url('/assets/js/writer-assist.js')) ?>" defer></script>
    <script src="<?= View::escape(Asset::url('/assets/js/writer-contact-picker.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/rezeptur-form') : ?>
    <link rel="stylesheet" href="<?= View::escape(Asset::url('/assets/css/recipe-flow.css')) ?>">
    <script src="<?= View::escape(Asset::url('/assets/js/recipe-flow.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (($contentTemplate ?? '') === 'modules/hr-abteilungen') : ?>
    <script src="<?= View::escape(Asset::url('/assets/js/hr-abteilungen.js')) ?>" defer></script>
  <?php endif; ?>
  <script>
    window.dgWebsiteUrlAssist = {
      url: '/api/website-url-check',
      csrf: <?= json_encode(Csrf::token(), JSON_THROW_ON_ERROR) ?>
    };
    window.dgChannelAssist = {
      defaultCountry: <?= json_encode(
          strtoupper(trim((string) (CompanySettings::config()['country'] ?? 'DE'))) ?: 'DE',
          JSON_THROW_ON_ERROR
      ) ?>
    };
  </script>
  <script src="<?= View::escape(Asset::url('/assets/js/website-url-assist.js')) ?>" defer></script>
  <script src="<?= View::escape(Asset::url('/assets/js/channel-assist.js')) ?>" defer></script>
  <script src="<?= View::escape(Asset::url('/assets/js/admin.js')) ?>" defer></script>
  <?php if (MenuRegistry::canAccess($user, 'telefon') && class_exists('CtiSettings') && CtiSettings::isEnabled()) : ?>
    <script>
      window.dgCtiPopup = { enabled: true };
    </script>
    <script src="<?= View::escape(Asset::url('/assets/js/cti-popup.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (RoleResolver::isStaff($user)) : ?>
    <?php View::render('partials/kichel-widget', compact('user')); ?>
  <?php endif; ?>
  <?php if (!CookieConsent::hasDecided()) : ?>
    <style><?= CookieConsent::bannerCss() ?></style>
    <?= CookieConsent::bannerHtml() ?>
    <script><?= CookieConsent::bannerJs() ?></script>
  <?php endif; ?>
</body>
</html>
