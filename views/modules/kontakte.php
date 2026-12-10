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
    '' => 'Alle',
    'kunde' => 'Aktive Kunden',
    'mitarbeiter' => 'Mitarbeiter',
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
        'label' => 'Kontakte exportieren',
        'href' => $baseUrl . '&action=export-csv'
            . ($search !== '' ? '&s=' . rawurlencode($search) : '')
            . ($roleFilter !== '' ? '&role=' . rawurlencode($roleFilter) : ''),
        'title' => 'CSV-Download (Import-kompatibel, aktuelle Suche)',
    ],
];
if (ContactExportService::isExportAllowed($user)) {
    $toolbar[] = [
        'html' => '<form method="post" action="/app?page=kontakte" class="dg-toolbar__inline-form">'
            . '<input type="hidden" name="_csrf" value="' . View::escape(Csrf::token()) . '">'
            . '<input type="hidden" name="contact_org_export" value="1">'
            . '<input type="hidden" name="s" value="' . View::escape($search) . '">'
            . '<button type="submit" class="dg-button" title="JSON-Download für Import auf einer Org-Schwesterinstanz">'
            . 'Für Org-Schwester exportieren</button></form>',
    ];
}
if (ContactAccessResolver::canEditContact($user)) {
    $toolbar[] = [
        'label' => 'Neuer Kontakt',
        'href' => $baseUrl . '&action=new',
        'primary' => true,
    ];
}

$sections = [];
if (ContactFileImportService::isAllowed($user)) {
    $sections[] = CrmAppSection::make(
        'dg-contact-import-file',
        'Kontakte aus Datei importieren (Excel/CSV)',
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
          Dieselbe Engine wie bei der Installation. Quellsystem wählen (z. B. ShiftBase), Datei hochladen.
          <a href="/app?page=kontakte&amp;action=import-csv-template">Beispiel-Vorlage herunterladen</a>
        </p>
        <label class="dg-field">
          <span>Quellsystem</span>
          <select name="import_source" required>
            <?php foreach ($contactImportSources as $srcKey => $srcMeta) : ?>
              <option value="<?= View::escape($srcKey) ?>"<?= $srcKey === 'shiftbase' ? ' selected' : '' ?>>
                <?= View::escape((string) ($srcMeta['label'] ?? $srcKey)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="dg-field">
          <span>Datei</span>
          <input type="file" name="contact_import_file" accept="<?= View::escape($tabularAccept) ?>" required>
        </label>
        <p class="dg-field-hint">Excel (.xlsx) oder CSV. Am Handy: Dateien/Downloads wählen — nicht die Galerie. Wenn die Datei grau ist: erneut versuchen nach dem Update oder Dateiname auf .csv prüfen.</p>
        <label class="dg-field">
          <span>Standard-Rolle / Modus</span>
          <select name="default_role" id="dg-contact-import-default-role" required>
            <option value="" selected disabled>— bitte wählen —</option>
            <option value="mitarbeiter">Mitarbeiter</option>
            <option value="kunde">Kunde</option>
            <option value="lieferant">Lieferant</option>
            <option value="sonstiges">Sonstiges (Kunde + Lieferant, mit Prüflisten)</option>
          </select>
        </label>
        <p class="dg-field-hint" id="dg-contact-import-mode-hint">
          Für Lexware-Adressen mit Kunden- und Lieferantennummer: <strong>Sonstiges</strong> wählen — sonst werden alle Zeilen sofort als die gewählte Rolle gespeichert, ohne Korrekturlisten.
        </p>
        <label class="dg-field">
          <span>Bei bestehendem Kontakt (E-Mail / Login / KdNr / LiefNr)</span>
          <select name="on_duplicate">
            <option value="skip">Überspringen (keine Doppelgänger)</option>
            <option value="update_empty" selected>Aktualisieren — nur leere Felder füllen</option>
            <option value="update_all">Aktualisieren — Felder überschreiben</option>
          </select>
        </label>
        <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="force_role" id="dg-contact-import-force-role" value="1">
          <span>Rolle aus Auswahl für alle Zeilen erzwingen (Spalte Rolle ignorieren)</span>
        </label>
        <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="create_calendar" value="1">
          <span>Mitarbeiter zusätzlich als Kalender-Ressource anlegen</span>
        </label>
        <?php if ($contactImportAreas !== []) : ?>
          <label class="dg-field">
            <span>Kalender-Bereich (bei Kalender-Anlage)</span>
            <select name="calendar_area_id">
              <?php foreach ($contactImportAreas as $area) : ?>
                <option value="<?= (int) $area['id'] ?>"><?= View::escape((string) $area['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary">Datei importieren</button>
        </div>
        <p class="dg-muted">Max. 5 MB. Abgleich über E-Mail, Login/Personalnummer, Kunden- oder Lieferantennummer. Ohne Treffer: Neu-Anlage.</p>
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
              hint.textContent = 'Sonstiges: ein Kontakt für Kunde und Lieferant. Nummern prüfen, Konflikte und Mitarbeiter-Verdacht in Listen — noch nicht gespeichert.';
            } else if (v === 'mitarbeiter') {
              hint.textContent = 'Mitarbeiter: Speichert sofort. Für gemischte Kunden/Lieferanten aus Lexware bitte Sonstiges wählen.';
            } else if (v === '') {
              hint.textContent = 'Für Lexware-Adressen mit Kunden- und Lieferantennummer: Sonstiges wählen — sonst werden alle Zeilen sofort als die gewählte Rolle gespeichert, ohne Korrekturlisten.';
            } else {
              hint.textContent = 'Speichert sofort in der gewählten Rolle. Prüflisten gibt es nur im Modus Sonstiges.';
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
        'Kontakte von Org-Schwester importieren (JSON)',
        static function (): void {
            ?>
      <form method="post" action="/app?page=kontakte" enctype="multipart/form-data" class="dg-form dg-contact-import__form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="contact_org_import" value="1">
        <label class="dg-field">
          <span>Export-Datei</span>
          <input type="file" name="contact_export_file" accept="application/json,.json" required>
        </label>
        <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="overwrite_fields" value="1">
          <span>Bestehende Felder überschreiben (sonst nur leere Felder füllen)</span>
        </label>
        <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="confirm_warnings" value="1">
          <span>Warnungen bestätigen (Selbst-Import, Flag aus, Paket &gt; 90 Tage)</span>
        </label>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary">Import starten</button>
        </div>
        <p class="dg-muted">Herkunft wird in <code>origin_firm_note</code> gesetzt, wenn dort noch nichts steht. Kein Live-Sync.</p>
      </form>
            <?php
        }
    );
}

$sections[] = CrmAppSection::make(
    'dg-contact-list',
    'Kontaktliste',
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
      <nav class="dg-subtabs" aria-label="Kontaktliste filtern">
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
            'login' => 'Benutzername',
            'name' => 'Anzeigename',
            'company' => 'Firmenname',
            'customer_number' => 'Kundennummer',
            'email' => 'E-Mail',
            'role' => 'Rolle',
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
                    title="Sortierung umschalten"
                  ><?= View::escape($sortLabel) ?></a>
                </th>
              <?php endforeach; ?>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($list['items'] === []) : ?>
              <tr>
                <td colspan="7" class="dg-table__empty">Keine Kontakte gefunden.</td>
              </tr>
            <?php else : ?>
              <?php foreach ($list['items'] as $contact) : ?>
                <tr>
                  <td><strong><?= View::escape($contact->login) ?></strong></td>
                  <td><?= View::escape($contact->listLabel()) ?></td>
                  <td><?= View::escape($contact->companyName) ?></td>
                  <td><?= View::escape($contact->customerNumber) ?></td>
                  <td><?= ContactChannelLink::emailHtml($contact->email) ?></td>
                  <td><?= View::escape($contact->roleLabel()) ?></td>
                  <td class="dg-table__actions">
                    <div class="dg-table__actions-group">
                    <?php if (ContactAccessResolver::canEditContact($user, $contact)) : ?>
                      <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=edit&amp;id=<?= $contact->id ?>">Bearbeiten</a>
                    <?php else : ?>
                      <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=view&amp;id=<?= $contact->id ?>">Anzeigen</a>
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
    <label class="dg-search__label" for="kontakte-search">Suchen</label>
    <input
      class="dg-search__input"
      type="search"
      id="kontakte-search"
      name="s"
      value="<?= View::escape($search) ?>"
      placeholder="Name, Firma, E-Mail, Kunden-/Lieferantennummer, Bemerkung/IP …"
    >
    <button class="dg-button dg-button--primary" type="submit">Suchen</button>
    <?php if ($search !== '' || $roleFilter !== '') : ?>
      <a class="dg-button" href="<?= View::escape($baseUrl) ?>">Zurücksetzen</a>
    <?php endif; ?>
  </form>
    <?php
    if ($importErrors !== []) :
        ?>
    <section class="dg-panel dg-panel--warning dg-mb-4">
      <h2 class="dg-subsection-title">Hinweise aus dem letzten Import</h2>
      <ul class="dg-list">
        <?php foreach ($importErrors as $err) : ?>
          <li><?= View::escape((string) $err) ?></li>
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
    'Kontakte',
    'Benutzer, Kunden, Lieferanten und Firmen – ' . (int) $list['total'] . ' Einträge',
    $sections,
    $toolbar,
    $flash ?? null,
    'dg-wrap',
    $preamble
)->render();
