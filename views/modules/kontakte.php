<?php
/** @var User $user */
/** @var array{items: list<Contact>, total: int, page: int, per_page: int, total_pages: int} $contactList */
/** @var string $contactSearch */
/** @var string $contactRoleFilter */
/** @var string $contactSort */
/** @var string $contactSortDir */
/** @var array{type: string, message: string}|null $flash */
/** @var list<string> $contactImportErrors */
/** @var list<array{row: int, display_name: string, customer: ?array{alt: string, neu: string}, supplier: ?array{alt: string, neu: string}}> $contactImportSonstigesRemaps */
/** @var list<array<string, mixed>> $contactImportSonstigesConflicts */
/** @var list<array<string, mixed>> $contactImportSonstigesStaffSuspects */
/** @var list<array{row: int, display_name: string, customer_number: string, supplier_number: string}> $contactImportSonstigesSkipped */
/** @var array{proposals: int, remaps: int, conflicts: int, staff: int}|null $contactImportSonstigesSummary */
/** @var list<array<string, mixed>> $contactImportSoftMatches */
/** @var list<array<string, mixed>> $contactImportSoftDecided */
/** @var list<array<string, mixed>> $contactImportSonstigesIdentities */

$search = $contactSearch ?? '';
$roleFilter = $contactRoleFilter ?? '';
$contactSort = TableSort::normalizeColumn($contactSort ?? '', array_keys(ContactRepository::LIST_SORT_COLUMNS));
$contactSortDir = TableSort::normalizeDir($contactSortDir ?? 'asc');
$list = $contactList ?? ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 10, 'total_pages' => 1, 'per_page_key' => ListPagination::DEFAULT];
$perPageKey = (string) ($list['per_page_key'] ?? ListPagination::DEFAULT);
$importErrors = is_array($contactImportErrors ?? null) ? $contactImportErrors : [];
$contactImportSonstigesRemaps = is_array($contactImportSonstigesRemaps ?? null) ? $contactImportSonstigesRemaps : [];
$contactImportSonstigesConflicts = is_array($contactImportSonstigesConflicts ?? null) ? $contactImportSonstigesConflicts : [];
$contactImportSonstigesStaffSuspects = is_array($contactImportSonstigesStaffSuspects ?? null) ? $contactImportSonstigesStaffSuspects : [];
$contactImportSonstigesSkipped = is_array($contactImportSonstigesSkipped ?? null) ? $contactImportSonstigesSkipped : [];
$contactImportSonstigesSummary = is_array($contactImportSonstigesSummary ?? null) ? $contactImportSonstigesSummary : null;
$contactImportSoftMatches = is_array($contactImportSoftMatches ?? null) ? $contactImportSoftMatches : [];
$contactImportSoftDecided = is_array($contactImportSoftDecided ?? null) ? $contactImportSoftDecided : [];
$contactImportSonstigesIdentities = is_array($contactImportSonstigesIdentities ?? null) ? $contactImportSonstigesIdentities : [];
$baseUrl = '/app?page=kontakte';
$listExtraQuery = array_filter([
    's' => $search !== '' ? $search : null,
    'role' => $roleFilter !== '' ? $roleFilter : null,
    'sort' => $contactSort !== '' ? $contactSort : null,
    'dir' => ($contactSort !== '' ? $contactSortDir : null),
], static fn ($v) => $v !== null && $v !== '');
$contactTableSort = new TableSort(
    array_keys(ContactRepository::LIST_SORT_COLUMNS),
    $baseUrl,
    $contactSort,
    $contactSortDir,
    array_filter([
        's' => $search !== '' ? $search : null,
        'role' => $roleFilter !== '' ? $roleFilter : null,
        'per_page' => $perPageKey !== ListPagination::DEFAULT ? $perPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$filterChips = [
    '' => UiLocale::text('crm.contacts.filter_all', 'Alle'),
    'kunde' => UiLocale::text('crm.contacts.filter_customers', 'Aktive Kunden'),
    'mitarbeiter' => UiLocale::text('crm.contacts.filter_staff', 'Mitarbeiter'),
];
$filterUrl = static function (string $role) use ($contactTableSort, $perPageKey): string {
    return $contactTableSort->preserveUrl([
        'role' => $role !== '' ? $role : null,
        'per_page' => $perPageKey,
        'paged' => null,
    ]);
};

$toolbar = [
    [
        'label' => UiLocale::text('crm.contacts.export_csv', 'Kontakte exportieren'),
        'href' => $baseUrl . '&action=export-csv'
            . ($search !== '' ? '&s=' . rawurlencode($search) : '')
            . ($roleFilter !== '' ? '&role=' . rawurlencode($roleFilter) : ''),
        'title' => UiLocale::text('crm.contacts.export_csv_title', 'CSV-Download (Import-kompatibel, aktuelle Suche)'),
    ],
];
if (ContactExportService::isExportAllowed($user)) {
    $toolbar[] = [
        'html' => '<form method="post" action="/app?page=kontakte" class="dg-toolbar__inline-form">'
            . '<input type="hidden" name="_csrf" value="' . View::escape(Csrf::token()) . '">'
            . '<input type="hidden" name="contact_org_export" value="1">'
            . '<input type="hidden" name="s" value="' . View::escape($search) . '">'
            . '<button type="submit" class="dg-button" title="' . View::escape(UiLocale::text('crm.contacts.export_org_title', 'JSON-Download für Import auf einer Org-Schwesterinstanz')) . '">'
            . View::escape(UiLocale::text('crm.contacts.export_org', 'Für Org-Schwester exportieren')) . '</button></form>',
    ];
}
if (ContactAccessResolver::canEditContact($user)) {
    $toolbar[] = [
        'label' => UiLocale::text('crm.contacts.new', 'Neuer Kontakt'),
        'href' => $baseUrl . '&action=new',
        'primary' => true,
    ];
}

$sections = [];
if (ContactFileImportService::isAllowed($user)) {
    $sections[] = CrmAppSection::make(
        'dg-contact-import-file',
        UiLocale::text('crm.contacts.import_file_title', 'Kontakte aus Datei importieren (Excel/CSV)'),
        static function () use ($user): void {
            unset($user);
            $contactImportSources = InstallImportSourcePresets::all();
            $contactImportAreas = Database::isConfigured() ? CalendarStaffRepository::getAreas(true) : [];
            $tabularAccept = InstallImportSourcePresets::tabularAcceptAttribute();
            ?>
      <form method="post" action="/app?page=kontakte" enctype="multipart/form-data" class="dg-form dg-contact-import__form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="contact_file_import" value="1">
        <p class="dg-muted">
          <?= View::escape(UiLocale::text('crm.contacts.import_file_lead', 'Dieselbe Engine wie bei der Installation. Quellsystem wählen (z. B. ShiftBase), Datei hochladen.')) ?>
          <a href="/app?page=kontakte&amp;action=import-csv-template"><?= View::escape(UiLocale::text('crm.contacts.import_template', 'Beispiel-Vorlage herunterladen')) ?></a>
        </p>
        <div class="dg-form-section">
          <label class="dg-field">
          <span><?= View::escape(UiLocale::text('crm.contacts.import_source', 'Quellsystem')) ?></span>
          <select name="import_source" required>
            <?php foreach ($contactImportSources as $srcKey => $srcMeta) : ?>
              <option value="<?= View::escape($srcKey) ?>"<?= $srcKey === 'shiftbase' ? ' selected' : '' ?>>
                <?= View::escape(UiLocale::text('crm.contacts.source.' . $srcKey, (string) ($srcMeta['label'] ?? $srcKey))) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
          <?php
            $helpFieldPage = 'kontakte';
            $helpFieldTab = '';
            $helpFieldName = 'import_source';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
          <label class="dg-field">
          <span><?= View::escape(UiLocale::text('crm.contacts.import_file', 'Datei')) ?></span>
          <input type="file" name="contact_import_file" accept="<?= View::escape($tabularAccept) ?>" required>
        </label>
          <?php
            $helpFieldPage = 'kontakte';
            $helpFieldTab = '';
            $helpFieldName = 'contact_import_file';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <p class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.import_file_hint', 'Excel (.xlsx) oder CSV. Am Handy: Dateien/Downloads wählen — nicht die Galerie. Wenn die Datei grau ist: erneut versuchen nach dem Update oder Dateiname auf .csv prüfen.')) ?></p>
        <div class="dg-form-section">
          <label class="dg-field">
          <span><?= View::escape(UiLocale::text('crm.contacts.import_role', 'Standard-Rolle / Modus')) ?></span>
          <select name="default_role" id="dg-contact-import-default-role" required>
            <option value="" selected disabled><?= View::escape(UiLocale::text('crm.contacts.choose', '— bitte wählen —')) ?></option>
            <option value="mitarbeiter"><?= View::escape(UiLocale::text('crm.contacts.role_employee', 'Mitarbeiter')) ?></option>
            <option value="kunde"><?= View::escape(UiLocale::text('crm.contacts.role_customer', 'Kunde')) ?></option>
            <option value="lieferant"><?= View::escape(UiLocale::text('crm.contacts.role_supplier', 'Lieferant')) ?></option>
            <option value="sonstiges"><?= View::escape(UiLocale::text('crm.contacts.role_other', 'Sonstiges (Kunde + Lieferant, mit Prüflisten)')) ?></option>
          </select>
        </label>
          <?php
            $helpFieldPage = 'kontakte';
            $helpFieldTab = '';
            $helpFieldName = 'default_role';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <p class="dg-field-hint" id="dg-contact-import-mode-hint"
           data-hint-other="<?= View::escape(UiLocale::text('crm.contacts.import_mode_other', 'Sonstiges: ein Kontakt für Kunde und Lieferant. Nummern prüfen, Konflikte und Mitarbeiter-Verdacht in Listen — noch nicht gespeichert.')) ?>"
           data-hint-employee="<?= View::escape(UiLocale::text('crm.contacts.import_mode_employee', 'Mitarbeiter: Speichert sofort. Für gemischte Kunden/Lieferanten aus Lexware bitte Sonstiges wählen.')) ?>"
           data-hint-choose="<?= View::escape(UiLocale::text('crm.contacts.import_mode_hint', 'Für Lexware-Adressen mit Kunden- und Lieferantennummer: Sonstiges wählen — sonst werden alle Zeilen sofort als die gewählte Rolle gespeichert, ohne Korrekturlisten.')) ?>"
           data-hint-immediate="<?= View::escape(UiLocale::text('crm.contacts.import_mode_immediate', 'Speichert sofort in der gewählten Rolle. Prüflisten gibt es nur im Modus Sonstiges.')) ?>">
          <?= View::escape(UiLocale::text('crm.contacts.import_mode_hint', 'Für Lexware-Adressen mit Kunden- und Lieferantennummer: Sonstiges wählen — sonst werden alle Zeilen sofort als die gewählte Rolle gespeichert, ohne Korrekturlisten.')) ?>
        </p>
        <div class="dg-form-section">
          <label class="dg-field">
          <span><?= View::escape(UiLocale::text('crm.contacts.import_duplicate', 'Bei bestehendem Kontakt (E-Mail / Login / KdNr / LiefNr)')) ?></span>
          <select name="on_duplicate">
            <option value="skip"><?= View::escape(UiLocale::text('crm.contacts.import_dup_skip', 'Überspringen (keine Doppelgänger)')) ?></option>
            <option value="update_empty" selected><?= View::escape(UiLocale::text('crm.contacts.import_dup_empty', 'Aktualisieren — nur leere Felder füllen')) ?></option>
            <option value="update_all"><?= View::escape(UiLocale::text('crm.contacts.import_dup_all', 'Aktualisieren — Felder überschreiben')) ?></option>
          </select>
        </label>
          <?php
            $helpFieldPage = 'kontakte';
            $helpFieldTab = '';
            $helpFieldName = 'on_duplicate';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
          <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="force_role" id="dg-contact-import-force-role" value="1">
          <span><?= View::escape(UiLocale::text('crm.contacts.import_force_role', 'Rolle aus Auswahl für alle Zeilen erzwingen (Spalte Rolle ignorieren)')) ?></span>
        </label>
          <?php
            $helpFieldPage = 'kontakte';
            $helpFieldTab = '';
            $helpFieldName = 'force_role';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
          <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="create_calendar" value="1">
          <span><?= View::escape(UiLocale::text('crm.contacts.import_calendar', 'Mitarbeiter zusätzlich als Kalender-Ressource anlegen')) ?></span>
        </label>
          <?php
            $helpFieldPage = 'kontakte';
            $helpFieldTab = '';
            $helpFieldName = 'create_calendar';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <?php if ($contactImportAreas !== []) : ?>
          <div class="dg-form-section">
            <label class="dg-field">
            <span><?= View::escape(UiLocale::text('crm.contacts.import_calendar_area', 'Kalender-Bereich (bei Kalender-Anlage)')) ?></span>
            <select name="calendar_area_id">
              <?php foreach ($contactImportAreas as $area) : ?>
                <option value="<?= (int) $area['id'] ?>"><?= View::escape((string) $area['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = 'calendar_area_id';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php endif; ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.import_submit', 'Datei importieren')) ?></button>
        </div>
        <p class="dg-muted"><?= View::escape(UiLocale::text('crm.contacts.import_limit', 'Max. 5 MB. Abgleich über E-Mail, Login/Personalnummer, Kunden- oder Lieferantennummer. Ohne Treffer: Neu-Anlage.')) ?></p>
      </form>
      <script>
        (function () {
          var role = document.getElementById('dg-contact-import-default-role');
          var force = document.getElementById('dg-contact-import-force-role');
          var hint = document.getElementById('dg-contact-import-mode-hint');
          if (!role || !force || !hint) return;
          function sync() {
            var v = role.value;
            if (v === 'sonstiges') {
              force.checked = false;
              hint.textContent = hint.getAttribute('data-hint-other') || '';
            } else if (v === 'mitarbeiter') {
              hint.textContent = hint.getAttribute('data-hint-employee') || '';
            } else if (v === '') {
              hint.textContent = hint.getAttribute('data-hint-choose') || '';
            } else {
              hint.textContent = hint.getAttribute('data-hint-immediate') || '';
            }
          }
          role.addEventListener('change', sync);
          sync();
        })();
      </script>
            <?php
        }
    );
}
if (ContactImportService::isImportAllowed($user)) {
    $sections[] = CrmAppSection::make(
        'dg-contact-import-org',
        UiLocale::text('crm.contacts.import_org_title', 'Kontakte von Org-Schwester importieren (JSON)'),
        static function (): void {
            ?>
      <form method="post" action="/app?page=kontakte" enctype="multipart/form-data" class="dg-form dg-contact-import__form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="contact_org_import" value="1">
        <div class="dg-form-section">
          <label class="dg-field">
          <span><?= View::escape(UiLocale::text('crm.contacts.import_org_file', 'Export-Datei')) ?></span>
          <input type="file" name="contact_export_file" accept="application/json,.json" required>
        </label>
          <?php
            $helpFieldPage = 'kontakte';
            $helpFieldTab = '';
            $helpFieldName = 'contact_export_file';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
          <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="overwrite_fields" value="1">
          <span><?= View::escape(UiLocale::text('crm.contacts.import_org_overwrite', 'Bestehende Felder überschreiben (sonst nur leere Felder füllen)')) ?></span>
        </label>
          <?php
            $helpFieldPage = 'kontakte';
            $helpFieldTab = '';
            $helpFieldName = 'overwrite_fields';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
          <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="confirm_warnings" value="1">
          <span><?= View::escape(UiLocale::text('crm.contacts.import_org_warnings', 'Warnungen bestätigen (Selbst-Import, Flag aus, Paket > 90 Tage)')) ?></span>
        </label>
          <?php
            $helpFieldPage = 'kontakte';
            $helpFieldTab = '';
            $helpFieldName = 'confirm_warnings';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.import_org_submit', 'Import starten')) ?></button>
        </div>
        <p class="dg-muted"><?= View::escape(UiLocale::text('crm.contacts.import_org_note', 'Herkunft wird in origin_firm_note gesetzt, wenn dort noch nichts steht. Kein Live-Sync.')) ?></p>
      </form>
            <?php
        }
    );
}

$sections[] = CrmAppSection::make(
    'dg-contact-list',
    UiLocale::text('crm.contacts.list_section', 'Kontaktliste'),
    static function () use (
        $list,
        $perPageKey,
        $listExtraQuery,
        $filterChips,
        $filterUrl,
        $roleFilter,
        $contactTableSort,
        $user
    ): void {
        ?>
      <nav class="dg-subtabs" aria-label="<?= View::escape(UiLocale::text('crm.contacts.filter_aria', 'Kontaktliste filtern')) ?>">
        <?php foreach ($filterChips as $chipRole => $chipLabel) : ?>
          <?php $isActive = $roleFilter === $chipRole; ?>
          <a
            href="<?= View::escape($filterUrl($chipRole)) ?>"
            class="dg-subtabs__link<?= $isActive ? ' is-active' : '' ?>"
            <?= $isActive ? 'aria-current="true"' : '' ?>
          ><?= View::escape($chipLabel) ?></a>
        <?php endforeach; ?>
      </nav>
      <?php
        View::partial('partials/list-per-page', [
            'total' => (int) $list['total'],
            'perPageKey' => $perPageKey,
            'listPage' => 'kontakte',
            'extraQuery' => $listExtraQuery,
        ]);
        $sortHeaders = [
            'login' => UiLocale::text('crm.contacts.col_login', 'Benutzername'),
            'name' => UiLocale::text('crm.contacts.col_name', 'Anzeigename'),
            'company' => UiLocale::text('crm.contacts.col_company', 'Firmenname'),
            'customer_number' => UiLocale::text('crm.contacts.col_customer_no', 'Kundennummer'),
            'email' => UiLocale::text('crm.contacts.col_email', 'E-Mail'),
            'role' => UiLocale::text('crm.contacts.col_role', 'Rolle'),
        ];
      ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <?php foreach ($sortHeaders as $sortKey => $sortLabel) : ?>
                <?php $aria = $contactTableSort->ariaSort($sortKey); ?>
                <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
                  <a
                    class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
                    href="<?= View::escape($contactTableSort->columnUrl($sortKey, ['paged' => null])) ?>"
                    title="<?= View::escape(UiLocale::text('crm.contacts.sort_toggle', 'Sortierung umschalten')) ?>"
                  ><?= View::escape($sortLabel) ?></a>
                </th>
              <?php endforeach; ?>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($list['items'] === []) : ?>
              <tr>
                <td colspan="7" class="dg-table__empty"><?= View::escape(UiLocale::text('crm.contacts.empty', 'Keine Kontakte gefunden.')) ?></td>
              </tr>
            <?php else : ?>
              <?php foreach ($list['items'] as $contact) : ?>
                <tr>
                  <td><strong><?= View::keep($contact->login) ?></strong></td>
                  <td><?= View::keep($contact->listLabel()) ?></td>
                  <td><?= View::keep($contact->companyName) ?></td>
                  <td><?= View::escape($contact->customerNumber) ?></td>
                  <td><?= ContactChannelLink::emailHtml($contact->email) ?></td>
                  <td><?= View::escape($contact->roleLabel()) ?></td>
                  <td class="dg-table__actions">
                    <div class="dg-table__actions-group">
                    <?php if (ContactAccessResolver::canEditContact($user, $contact)) : ?>
                      <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=edit&amp;id=<?= $contact->id ?>"><?= View::escape(UiLocale::text('crm.action.edit', 'Bearbeiten')) ?></a>
                    <?php else : ?>
                      <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=view&amp;id=<?= $contact->id ?>"><?= View::escape(UiLocale::text('crm.action.view', 'Anzeigen')) ?></a>
                    <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <?php
        View::partial('partials/list-pagination-nav', [
            'total' => (int) $list['total'],
            'page' => (int) $list['page'],
            'totalPages' => (int) $list['total_pages'],
            'perPageKey' => $perPageKey,
            'listPage' => 'kontakte',
            'extraQuery' => $listExtraQuery,
        ]);
    },
    (int) $list['total'],
    true
);

$preamble = static function () use (
    $search,
    $roleFilter,
    $baseUrl,
    $importErrors,
    $contactImportSonstigesSummary,
    $contactImportSonstigesRemaps,
    $contactImportSonstigesConflicts,
    $contactImportSonstigesSkipped,
    $contactImportSonstigesStaffSuspects,
    $contactImportSonstigesReady,
    $contactImportSonstigesReadyCount,
    $contactImportSoftMatches,
    $contactImportSoftDecided,
    $contactImportSonstigesIdentities,
    $user,
    $contactSort,
    $contactSortDir
): void {
    ?>
  <form class="dg-search" method="get" action="/app">
    <input type="hidden" name="page" value="kontakte">
    <?php if ($roleFilter !== '') : ?>
      <input type="hidden" name="role" value="<?= View::escape($roleFilter) ?>">
    <?php endif; ?>
    <?php if ($contactSort !== '') : ?>
      <input type="hidden" name="sort" value="<?= View::escape($contactSort) ?>">
      <input type="hidden" name="dir" value="<?= View::escape($contactSortDir) ?>">
    <?php endif; ?>
    <label class="dg-search__label" for="kontakte-search"><?= View::escape(UiLocale::text('crm.action.search', 'Suchen')) ?></label>
    <input
      class="dg-search__input"
      type="search"
      id="kontakte-search"
      name="s"
      value="<?= View::escape($search) ?>"
      placeholder="<?= View::escape(UiLocale::text('crm.contacts.search_placeholder', 'Name, Firma, E-Mail, Kunden-/Lieferantennummer, Bemerkung/IP …')) ?>"
    >
    <?php
      $helpFieldPage = 'kontakte';
      $helpFieldTab = '';
      $helpFieldName = 's';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <button class="dg-button dg-button--primary" type="submit"><?= View::escape(UiLocale::text('crm.action.search', 'Suchen')) ?></button>
    <?php if ($search !== '' || $roleFilter !== '') : ?>
      <a class="dg-button" href="<?= View::escape($baseUrl) ?>"><?= View::escape(UiLocale::text('crm.contacts.search_reset', 'Zurücksetzen')) ?></a>
    <?php endif; ?>
  </form>
    <?php
    if ($importErrors !== []) :
        ?>
    <section class="dg-panel dg-panel--warning dg-mb-4">
      <h2 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.import_notes', 'Hinweise aus dem letzten Import')) ?></h2>
      <ul class="dg-list">
        <?php foreach ($importErrors as $err) : ?>
          <li><?= View::escape(ContactUiText::message((string) $err)) ?></li>
        <?php endforeach; ?>
      </ul>
    </section>
        <?php
    endif;
    View::partial('partials/contact-import-sonstiges-summary', [
        'contactImportSonstigesSummary' => $contactImportSonstigesSummary,
        'user' => $user,
    ]);
    View::partial('partials/contact-import-sonstiges-remap', [
        'contactImportSonstigesRemaps' => $contactImportSonstigesRemaps,
        'user' => $user,
    ]);
    View::partial('partials/contact-import-sonstiges-conflict', [
        'contactImportSonstigesConflicts' => $contactImportSonstigesConflicts,
        'user' => $user,
    ]);
    View::partial('partials/contact-import-sonstiges-skipped', [
        'contactImportSonstigesSkipped' => $contactImportSonstigesSkipped,
        'user' => $user,
    ]);
    View::partial('partials/contact-import-sonstiges-staff', [
        'contactImportSonstigesStaffSuspects' => $contactImportSonstigesStaffSuspects,
        'user' => $user,
    ]);
    View::partial('partials/contact-import-sonstiges-commit', [
        'contactImportSonstigesReady' => !empty($contactImportSonstigesReady),
        'contactImportSonstigesReadyCount' => (int) ($contactImportSonstigesReadyCount ?? 0),
        'user' => $user,
    ]);
    View::partial('partials/contact-import-soft-match', [
        'contactImportSoftMatches' => $contactImportSoftMatches,
        'contactImportSoftDecided' => $contactImportSoftDecided,
        'user' => $user,
    ]);
    View::partial('partials/contact-import-sonstiges-identity', [
        'contactImportSonstigesIdentities' => $contactImportSonstigesIdentities,
        'user' => $user,
    ]);
};

CrmAppScreen::make(
    'kontakte',
    UiLocale::text('crm.menu.kontakte', 'Kontakte'),
    UiLocale::tf('crm.contacts.lead', ['count' => (string) (int) $list['total']], 'Benutzer, Kunden, Lieferanten und Firmen – ' . (int) $list['total'] . ' Einträge'),
    $sections,
    $toolbar,
    $flash ?? null,
    'dg-wrap',
    $preamble
)->render();
