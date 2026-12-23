<?php
/**
 * Z4d Abwesenheit: Krank/Sonstiges + Team-Monatskalender.
 *
 * @var int|null $timeAbsContactId
 * @var string $timeAbsContactLabel
 * @var list<array<string, mixed>> $timeAbsOwnList
 * @var list<array<string, mixed>> $timeAbsPending
 * @var list<array{id: int, label: string}> $timeAbsStaffOptions
 * @var bool $timeAbsCanTeam
 * @var bool $timeAbsCanApprove
 * @var string $timeAbsYearMonth
 * @var array{year_month: string, days: list<array<string, mixed>>}|null $timeAbsCalendar
 * @var array<int, list<array{id: int, original_name: string, mime: string, size_bytes: int}>> $timeAbsAttachments
 * @var bool $timeAbsHrCanEdit
 * @var list<array<string, mixed>> $timeAbsHrList
 * @var array<string, mixed>|null $timeAbsHrEdit
 * @var int $timeAbsHrFilterContact
 * @var string $timeAbsHrFilterType
 * @var string $timeAbsHrFilterStatus
 * @var array{type: string, message: string}|null $flash
 */
$ownCid = (int) ($timeAbsContactId ?? 0);
$ownLabel = (string) ($timeAbsContactLabel ?? '');
$hrFilterContact = (int) ($timeAbsHrFilterContact ?? 0);
$hrFilterType = (string) ($timeAbsHrFilterType ?? '');
$hrFilterStatus = (string) ($timeAbsHrFilterStatus ?? '');
$ym = (string) ($timeAbsYearMonth ?? date('Y-m'));
$timeAbsExtraQuery = [
    'month' => $ym,
    'hr_contact' => $hrFilterContact > 0 ? $hrFilterContact : null,
    'hr_type' => $hrFilterType !== '' ? $hrFilterType : null,
    'hr_status' => $hrFilterStatus !== '' ? $hrFilterStatus : null,
];
$timeAbsOwnPaged = is_array($timeAbsOwnPaged ?? null) ? $timeAbsOwnPaged : null;
if ($timeAbsOwnPaged !== null && isset($timeAbsOwnPaged['items'])) {
    $ownNonVac = $timeAbsOwnPaged['items'];
    $absOwnTotal = (int) ($timeAbsOwnPaged['total'] ?? count($ownNonVac));
    $absOwnPageNum = (int) ($timeAbsOwnPaged['page'] ?? 1);
    $absOwnTotalPages = (int) ($timeAbsOwnPaged['total_pages'] ?? 1);
    $absOwnPerPageKey = (string) ($timeAbsOwnPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $ownList = is_array($timeAbsOwnList ?? null) ? $timeAbsOwnList : [];
    $ownNonVac = array_values(array_filter(
        $ownList,
        static fn ($r): bool => is_array($r) && (string) ($r['type'] ?? '') !== 'vacation'
    ));
    $absOwnTotal = count($ownNonVac);
    $absOwnPageNum = 1;
    $absOwnTotalPages = 1;
    $absOwnPerPageKey = ListPagination::DEFAULT;
}
$timeAbsPendingPaged = is_array($timeAbsPendingPaged ?? null) ? $timeAbsPendingPaged : null;
if ($timeAbsPendingPaged !== null && isset($timeAbsPendingPaged['items'])) {
    $pending = $timeAbsPendingPaged['items'];
    $absPendingTotal = (int) ($timeAbsPendingPaged['total'] ?? count($pending));
    $absPendingPageNum = (int) ($timeAbsPendingPaged['page'] ?? 1);
    $absPendingTotalPages = (int) ($timeAbsPendingPaged['total_pages'] ?? 1);
    $absPendingPerPageKey = (string) ($timeAbsPendingPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $pending = is_array($timeAbsPending ?? null) ? $timeAbsPending : [];
    $absPendingTotal = count($pending);
    $absPendingPageNum = 1;
    $absPendingTotalPages = 1;
    $absPendingPerPageKey = ListPagination::DEFAULT;
}
$timeAbsHrPaged = is_array($timeAbsHrPaged ?? null) ? $timeAbsHrPaged : null;
if ($timeAbsHrPaged !== null && isset($timeAbsHrPaged['items'])) {
    $hrList = $timeAbsHrPaged['items'];
    $absHrTotal = (int) ($timeAbsHrPaged['total'] ?? count($hrList));
    $absHrPageNum = (int) ($timeAbsHrPaged['page'] ?? 1);
    $absHrTotalPages = (int) ($timeAbsHrPaged['total_pages'] ?? 1);
    $absHrPerPageKey = (string) ($timeAbsHrPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $hrList = is_array($timeAbsHrList ?? null) ? $timeAbsHrList : [];
    $absHrTotal = count($hrList);
    $absHrPageNum = 1;
    $absHrTotalPages = 1;
    $absHrPerPageKey = ListPagination::DEFAULT;
}
$staff = is_array($timeAbsStaffOptions ?? null) ? $timeAbsStaffOptions : [];
$canTeam = !empty($timeAbsCanTeam);
$canApprove = !empty($timeAbsCanApprove);
$hrCanEdit = !empty($timeAbsHrCanEdit);
$hrEdit = is_array($timeAbsHrEdit ?? null) ? $timeAbsHrEdit : null;
$cal = is_array($timeAbsCalendar ?? null) ? $timeAbsCalendar : null;
$attMap = is_array($timeAbsAttachments ?? null) ? $timeAbsAttachments : [];
$prev = (new DateTimeImmutable($ym . '-01'))->modify('-1 month')->format('Y-m');
$next = (new DateTimeImmutable($ym . '-01'))->modify('+1 month')->format('Y-m');

$staffLabel = static function (int $cid) use ($staff): string {
    foreach ($staff as $opt) {
        if ((int) ($opt['id'] ?? 0) === $cid) {
            return (string) ($opt['label'] ?? ('#' . $cid));
        }
    }

    return '#' . $cid;
};

$renderAtts = static function (int $absenceId) use ($attMap): void {
    $atts = is_array($attMap[$absenceId] ?? null) ? $attMap[$absenceId] : [];
    if ($atts === []) {
        echo '<span class="dg-muted">—</span>';

        return;
    }
    echo '<ul class="dg-list dg-mt-0 dg-mb-0" style="padding-left:1.1rem">';
    foreach ($atts as $att) {
        $aid = (int) ($att['id'] ?? 0);
        $name = (string) ($att['original_name'] ?? 'Nachweis');
        echo '<li><a href="/app?page=zeiterfassung-abwesenheit&amp;download_attachment=' . $aid . '">'
            . View::escape($name) . '</a></li>';
    }
    echo '</ul>';
};
?>
<div class="dg-wrap dg-zeiterfassung-abwesenheit">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Abwesenheit') ?></h1>
      <p class="dg-lead">Urlaub / Krankheit / Sonstiges<?= $canTeam ? ' · Team-Kalender' : '' ?></p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="/app?page=zeiterfassung-urlaub"><?= HrUiText::e('Urlaub') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung"><?= HrUiText::e('Stempeluhr') ?></a>
      <?php if ($canTeam) : ?>
        <a class="dg-button" href="/app?page=zeiterfassung-team"><?= HrUiText::e('Team heute') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($ownCid > 0) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title">Eigene Krankmeldung — <?= View::escape($ownLabel !== '' ? $ownLabel : ('#' . $ownCid)) ?></h2>
      <form method="post" action="/app?page=zeiterfassung-abwesenheit" class="dg-form" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="absence_action" value="request_sick">
        <div class="dg-form-row">
          <label class="dg-field">
            <span class="dg-field-label"><?= HrUiText::e('Von') ?></span>
            <input type="date" name="date_from" required>
          </label>
          <?php
          $helpFieldPage = 'zeiterfassung-abwesenheit';
          $helpFieldTab = '';
          $helpFieldName = 'date_from';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span class="dg-field-label"><?= HrUiText::e('Bis') ?></span>
            <input type="date" name="date_to" required>
          </label>
          <?php
          $helpFieldPage = 'zeiterfassung-abwesenheit';
          $helpFieldTab = '';
          $helpFieldName = 'date_to';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Grund') ?></span>
          <textarea name="reason" rows="2" required maxlength="500" placeholder="<?= HrUiText::e('z. B. Erkrankung') ?>"></textarea>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'reason';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Nachweis (optional) — Foto/Scan/PDF') ?></span>
          <input type="file" name="evidence[]" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" multiple>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'evidence[]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Attest-Hinweis (optional)') ?></span>
          <input type="text" name="document_ref" maxlength="255" placeholder="<?= HrUiText::e('z. B. medical_certificates:0 oder Aktennotiz') ?>">
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'document_ref';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <p class="dg-field-hint">
          Status zunächst „beantragt“ — HR bestätigt. JPG/PNG/WebP/PDF, max. 5 Dateien à 10&nbsp;MB.
        </p>
        <label class="dg-field dg-field--checkbox" style="display:flex;gap:0.5rem;align-items:flex-start">
          <input type="checkbox" name="acknowledge" value="1" required class="dg-mt-1">
          <span><?= View::escape(TimeAbsenceService::requestAcknowledgeText('sick') ?? '') ?></span>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'acknowledge';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Krankmeldung senden') ?></button>
      </form>
    </section>

    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Meine Abwesenheiten (ohne Urlaub)') ?></h2>
      <?php if ($ownNonVac === []) : ?>
        <p class="dg-muted"><?= HrUiText::e('Keine Einträge.') ?></p>
      <?php else : ?>
        <?php
          View::partial('partials/list-per-page', [
              'total' => $absOwnTotal,
              'perPageKey' => $absOwnPerPageKey,
              'listPage' => 'zeiterfassung-abwesenheit',
              'extraQuery' => $timeAbsExtraQuery,
          ]);
        ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= HrUiText::e('Typ') ?></th>
                <th><?= HrUiText::e('Zeitraum') ?></th>
                <th class="dg-table__num"><?= HrUiText::e('Tage') ?></th>
                <th><?= HrUiText::e('Status') ?></th>
                <th><?= HrUiText::e('Begründung') ?></th>
                <th><?= HrUiText::e('Nachweis') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($ownNonVac as $row) : ?>
                <?php
                  $rowId = (int) ($row['id'] ?? 0);
                  $reasonText = trim((string) ($row['reason'] ?? ''));
                ?>
                <tr>
                  <td><?= View::escape(TimeAbsenceService::typeLabel((string) ($row['type'] ?? ''))) ?></td>
                  <td>
                    <?= View::escape(View::formatDateLabel((string) ($row['date_from'] ?? ''))) ?>
                    – <?= View::escape(View::formatDateLabel((string) ($row['date_to'] ?? ''))) ?>
                  </td>
                  <td class="dg-table__num"><?= View::escape(number_format((float) ($row['days_count'] ?? 0), 1, ',', '')) ?></td>
                  <td><?= View::escape(TimeVacationService::statusLabel((string) ($row['status'] ?? ''))) ?></td>
                  <td><?= $reasonText !== '' ? View::escape($reasonText) : '—' ?></td>
                  <td>
                    <?php $renderAtts($rowId); ?>
                    <?php if (trim((string) ($row['document_ref'] ?? '')) !== '') : ?>
                      <div class="dg-muted"><?= View::escape((string) $row['document_ref']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ((string) ($row['status'] ?? '') === 'requested') : ?>
                      <form method="post" action="/app?page=zeiterfassung-abwesenheit" style="display:inline" onsubmit="return confirm('Zurückziehen?');">
                        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                        <input type="hidden" name="absence_action" value="cancel">
                        <input type="hidden" name="absence_id" value="<?= $rowId ?>">
                        <button type="submit" class="dg-button dg-button--small"><?= HrUiText::e('Zurückziehen') ?></button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php
          View::partial('partials/list-pagination-nav', [
              'total' => $absOwnTotal,
              'page' => $absOwnPageNum,
              'totalPages' => $absOwnTotalPages,
              'perPageKey' => $absOwnPerPageKey,
              'listPage' => 'zeiterfassung-abwesenheit',
              'extraQuery' => $timeAbsExtraQuery,
          ]);
        ?>
      <?php endif; ?>
    </section>
  <?php else : ?>
    <div class="dg-flash dg-flash--warning">
      <strong><?= HrUiText::e('Kein eigener Mitarbeiter-Kontakt verknüpft') ?></strong> — deshalb ist hier keine eigene Krankmeldung möglich.
      Das betrifft nicht die erfassten Kollegen, sondern <em><?= HrUiText::e('Ihr') ?></em> Benutzerkonto:
      Im Kontakt (Rolle Mitarbeiter) müssen dieselbe E-Mail oder derselbe Login wie bei Ihrem CRM-Benutzer hinterlegt sein.
      <?php if ($canTeam) : ?>
        Als HR können Sie unten weiterhin Abwesenheit für andere Mitarbeiter erfassen.
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($canTeam) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('HR: Abwesenheit für Mitarbeiter erfassen') ?></h2>
      <form method="post" action="/app?page=zeiterfassung-abwesenheit" class="dg-form" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="absence_action" value="record">
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Mitarbeiter') ?></span>
          <select name="contact_id" required>
            <option value=""><?= HrUiText::e('— wählen —') ?></option>
            <?php foreach ($staff as $opt) : ?>
              <option value="<?= (int) ($opt['id'] ?? 0) ?>"><?= View::escape((string) ($opt['label'] ?? '')) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'contact_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Typ') ?></span>
          <select name="type" id="abs-hr-type" required>
            <option value="vacation"><?= HrUiText::e('Urlaub') ?></option>
            <option value="sick"><?= HrUiText::e('Krankheit') ?></option>
            <option value="ot_comp"><?= HrUiText::e('Überstundenabbau') ?></option>
            <option value="unpaid_leave"><?= HrUiText::e('Unbezahlter Urlaub') ?></option>
            <option value="special_leave"><?= HrUiText::e('Sonderurlaub') ?></option>
            <option value="other"><?= HrUiText::e('Sonstiges') ?></option>
          </select>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'type';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <div class="dg-form-row">
          <label class="dg-field">
            <span class="dg-field-label"><?= HrUiText::e('Von') ?></span>
            <input type="date" name="date_from" required>
          </label>
          <?php
          $helpFieldPage = 'zeiterfassung-abwesenheit';
          $helpFieldTab = '';
          $helpFieldName = 'date_from';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span class="dg-field-label"><?= HrUiText::e('Bis') ?></span>
            <input type="date" name="date_to" required>
          </label>
          <?php
          $helpFieldPage = 'zeiterfassung-abwesenheit';
          $helpFieldTab = '';
          $helpFieldName = 'date_to';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <label class="dg-field dg-field--checkbox" id="abs-hr-halfday-wrap">
          <span class="dg-field-label">
            <input type="checkbox" name="half_day" value="1"> <?= HrUiText::e('Halber Tag (nur Urlaub, gleiches Von/Bis)') ?>
          </span>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'half_day';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Grund') ?></span>
          <textarea name="reason" rows="2" required maxlength="500"></textarea>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'reason';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field" id="abs-hr-evidence-wrap">
          <span class="dg-field-label"><?= HrUiText::e('Nachweis (optional) — Foto/Scan/PDF') ?></span>
          <input type="file" name="evidence[]" accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" multiple>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'evidence[]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field" id="abs-hr-doc-wrap">
          <span class="dg-field-label"><?= HrUiText::e('Attest-Ref (optional, Textnotiz)') ?></span>
          <input type="text" name="document_ref" maxlength="255" placeholder="<?= HrUiText::e('Kontaktakte medical_certificates:Index oder Notiz') ?>">
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'document_ref';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <p class="dg-field-hint"><?= HrUiText::e('Wird sofort als genehmigt gespeichert (HR-Erfassung). Nachweis-Upload bei Krankheit und Sonderurlaub. Überstundenabbau schreibt Soll-Stunden vom Zeitkonto ab und gutschreibt sie als Ist.') ?></p>
        <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Erfassen') ?></button>
      </form>
      <script>
        (function () {
          var typeEl = document.getElementById('abs-hr-type');
          var halfWrap = document.getElementById('abs-hr-halfday-wrap');
          var docWrap = document.getElementById('abs-hr-doc-wrap');
          var evWrap = document.getElementById('abs-hr-evidence-wrap');
          if (!typeEl || !halfWrap || !docWrap || !evWrap) return;
          function sync() {
            var t = typeEl.value;
            var isVac = t === 'vacation';
            var showDoc = t === 'sick' || t === 'other' || t === 'special_leave';
            var showEv = t === 'sick' || t === 'special_leave';
            halfWrap.style.display = isVac ? '' : 'none';
            docWrap.style.display = showDoc ? '' : 'none';
            evWrap.style.display = showEv ? '' : 'none';
            if (!isVac) {
              var cb = halfWrap.querySelector('input[type=checkbox]');
              if (cb) cb.checked = false;
            }
            if (!showEv) {
              var fi = evWrap.querySelector('input[type=file]');
              if (fi) fi.value = '';
            }
          }
          typeEl.addEventListener('change', sync);
          sync();
        })();
      </script>
    </section>
  <?php endif; ?>

  <?php if ($canApprove) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Offene Abwesenheits-Bestätigungen') ?></h2>
      <?php if ($pending === []) : ?>
        <p class="dg-muted"><?= HrUiText::e('Keine offenen Meldungen.') ?></p>
      <?php else : ?>
        <?php
          View::partial('partials/list-per-page', [
              'total' => $absPendingTotal,
              'perPageKey' => $absPendingPerPageKey,
              'listPage' => 'zeiterfassung-abwesenheit',
              'extraQuery' => $timeAbsExtraQuery,
          ]);
        ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= HrUiText::e('Mitarbeiter') ?></th>
                <th><?= HrUiText::e('Typ') ?></th>
                <th><?= HrUiText::e('Zeitraum') ?></th>
                <th><?= HrUiText::e('Begründung') ?></th>
                <th><?= HrUiText::e('Nachweis') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pending as $row) : ?>
                <?php
                  $cid = (int) ($row['contact_id'] ?? 0);
                  $rowId = (int) ($row['id'] ?? 0);
                  $reasonText = trim((string) ($row['reason'] ?? ''));
                ?>
                <tr>
                  <td>
                    <?= View::escape($staffLabel($cid)) ?>
                    <?php if ($cid > 0) : ?>
                      <a class="dg-muted" href="/app?page=kontakte&amp;id=<?= $cid ?>"><?= HrUiText::e('Akte') ?></a>
                    <?php endif; ?>
                  </td>
                  <td><?= View::escape(TimeAbsenceService::typeLabel((string) ($row['type'] ?? ''))) ?></td>
                  <td>
                    <?= View::escape(View::formatDateLabel((string) ($row['date_from'] ?? ''))) ?>
                    – <?= View::escape(View::formatDateLabel((string) ($row['date_to'] ?? ''))) ?>
                  </td>
                  <td><?= $reasonText !== '' ? View::escape($reasonText) : '—' ?></td>
                  <td>
                    <?php $renderAtts($rowId); ?>
                    <?php if (trim((string) ($row['document_ref'] ?? '')) !== '') : ?>
                      <div class="dg-muted"><?= View::escape((string) $row['document_ref']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <form method="post" action="/app?page=zeiterfassung-abwesenheit" style="display:inline">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="absence_action" value="approve">
                      <input type="hidden" name="absence_id" value="<?= $rowId ?>">
                      <button type="submit" class="dg-button dg-button--small dg-button--primary"><?= HrUiText::e('Bestätigen') ?></button>
                    </form>
                    <form method="post" action="/app?page=zeiterfassung-abwesenheit" class="dg-mt-1" style="display:inline-block">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="absence_action" value="reject">
                      <input type="hidden" name="absence_id" value="<?= $rowId ?>">
                      <input type="text" name="reason" required maxlength="500" placeholder="<?= HrUiText::e('Ablehnungsgrund') ?>">
                      <?php
                      $helpFieldPage = 'zeiterfassung-abwesenheit';
                      $helpFieldTab = '';
                      $helpFieldName = 'reason';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <button type="submit" class="dg-button dg-button--small"><?= HrUiText::e('Ablehnen') ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php
          View::partial('partials/list-pagination-nav', [
              'total' => $absPendingTotal,
              'page' => $absPendingPageNum,
              'totalPages' => $absPendingTotalPages,
              'perPageKey' => $absPendingPerPageKey,
              'listPage' => 'zeiterfassung-abwesenheit',
              'extraQuery' => $timeAbsExtraQuery,
          ]);
        ?>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <?php if ($hrCanEdit) : ?>
    <section class="dg-panel" id="hr-abwesenheiten">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Abwesenheiten bearbeiten (HR)') ?></h2>
      <p class="dg-field-hint">
        Alle Typen und Status. Genehmigte Krankheit oder Sonderurlaub kürzen automatisch überlappenden Urlaub
        (Resturlaub steigt). Bei Storno/Ablehnung wird der Urlaub wiederhergestellt.
      </p>
      <form method="get" action="/app" class="dg-form dg-form--inline dg-mb-4">
        <input type="hidden" name="page" value="zeiterfassung-abwesenheit">
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Monat') ?></span>
          <input type="month" name="month" value="<?= View::escape($ym) ?>">
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'month';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Mitarbeiter') ?></span>
          <select name="hr_contact">
            <option value="0"><?= HrUiText::e('— alle —') ?></option>
            <?php foreach ($staff as $opt) : ?>
              <option value="<?= (int) ($opt['id'] ?? 0) ?>"<?= $hrFilterContact === (int) ($opt['id'] ?? 0) ? ' selected' : '' ?>>
                <?= View::escape((string) ($opt['label'] ?? '')) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'hr_contact';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Typ') ?></span>
          <select name="hr_type">
            <option value=""><?= HrUiText::e('— alle —') ?></option>
            <?php foreach (TimeAbsenceRepository::TYPES as $t) : ?>
              <option value="<?= View::escape($t) ?>"<?= $hrFilterType === $t ? ' selected' : '' ?>>
                <?= View::escape(TimeAbsenceService::typeLabel($t)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'hr_type';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Status') ?></span>
          <select name="hr_status">
            <option value=""><?= HrUiText::e('— alle —') ?></option>
            <?php foreach (TimeAbsenceRepository::STATUSES as $st) : ?>
              <option value="<?= View::escape($st) ?>"<?= $hrFilterStatus === $st ? ' selected' : '' ?>>
                <?= View::escape(TimeVacationService::statusLabel($st)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'hr_status';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <button type="submit" class="dg-button"><?= HrUiText::e('Filtern') ?></button>
      </form>

      <?php if ($hrEdit !== null) : ?>
        <form method="post" action="/app?page=zeiterfassung-abwesenheit" class="dg-form dg-mb-5">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="absence_action" value="hr_update">
          <input type="hidden" name="absence_id" value="<?= (int) ($hrEdit['id'] ?? 0) ?>">
          <input type="hidden" name="month" value="<?= View::escape($ym) ?>">
          <input type="hidden" name="hr_contact" value="<?= $hrFilterContact ?>">
          <input type="hidden" name="hr_type" value="<?= View::escape($hrFilterType) ?>">
          <input type="hidden" name="hr_status" value="<?= View::escape($hrFilterStatus) ?>">
          <h3 class="dg-subsection-title">Eintrag #<?= (int) ($hrEdit['id'] ?? 0) ?> — <?= View::escape($staffLabel((int) ($hrEdit['contact_id'] ?? 0))) ?></h3>
          <div class="dg-form-row">
            <label class="dg-field">
              <span class="dg-field-label"><?= HrUiText::e('Von') ?></span>
              <input type="date" name="date_from" required value="<?= View::escape((string) ($hrEdit['date_from'] ?? '')) ?>">
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-abwesenheit';
            $helpFieldTab = '';
            $helpFieldName = 'date_from';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span class="dg-field-label"><?= HrUiText::e('Bis') ?></span>
              <input type="date" name="date_to" required value="<?= View::escape((string) ($hrEdit['date_to'] ?? '')) ?>">
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-abwesenheit';
            $helpFieldTab = '';
            $helpFieldName = 'date_to';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span class="dg-field-label"><?= HrUiText::e('Typ') ?></span>
              <select name="type" required>
                <?php foreach (TimeAbsenceRepository::TYPES as $t) : ?>
                  <option value="<?= View::escape($t) ?>"<?= (string) ($hrEdit['type'] ?? '') === $t ? ' selected' : '' ?>>
                    <?= View::escape(TimeAbsenceService::typeLabel($t)) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-abwesenheit';
            $helpFieldTab = '';
            $helpFieldName = 'type';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span class="dg-field-label"><?= HrUiText::e('Status') ?></span>
              <select name="status" required>
                <?php foreach (TimeAbsenceRepository::STATUSES as $st) : ?>
                  <option value="<?= View::escape($st) ?>"<?= (string) ($hrEdit['status'] ?? '') === $st ? ' selected' : '' ?>>
                    <?= View::escape(TimeVacationService::statusLabel($st)) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-abwesenheit';
            $helpFieldTab = '';
            $helpFieldName = 'status';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <label class="dg-field">
            <span class="dg-field-label"><?= HrUiText::e('Begründung') ?></span>
            <textarea name="reason" rows="2" required maxlength="500"><?= View::escape((string) ($hrEdit['reason'] ?? '')) ?></textarea>
          </label>
          <?php
          $helpFieldPage = 'zeiterfassung-abwesenheit';
          $helpFieldTab = '';
          $helpFieldName = 'reason';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Speichern') ?></button>
            <a class="dg-button" href="/app?page=zeiterfassung-abwesenheit&amp;month=<?= View::escape(rawurlencode($ym)) ?>&amp;hr_contact=<?= $hrFilterContact ?>&amp;hr_type=<?= View::escape(rawurlencode($hrFilterType)) ?>&amp;hr_status=<?= View::escape(rawurlencode($hrFilterStatus)) ?>#hr-abwesenheiten"><?= HrUiText::e('Abbrechen') ?></a>
          </div>
        </form>
      <?php endif; ?>

      <?php if ($hrList === []) : ?>
        <p class="dg-muted"><?= HrUiText::e('Keine Einträge für diesen Filter.') ?></p>
      <?php else : ?>
        <?php
          View::partial('partials/list-per-page', [
              'total' => $absHrTotal,
              'perPageKey' => $absHrPerPageKey,
              'listPage' => 'zeiterfassung-abwesenheit',
              'extraQuery' => $timeAbsExtraQuery,
          ]);
        ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= HrUiText::e('Mitarbeiter') ?></th>
                <th><?= HrUiText::e('Typ') ?></th>
                <th><?= HrUiText::e('Zeitraum') ?></th>
                <th><?= HrUiText::e('Tage') ?></th>
                <th><?= HrUiText::e('Status') ?></th>
                <th><?= HrUiText::e('Begründung') ?></th>
                <th><?= HrUiText::e('Nachweis') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($hrList as $row) : ?>
                <?php
                  $cid = (int) ($row['contact_id'] ?? 0);
                  $rowId = (int) ($row['id'] ?? 0);
                ?>
                <tr>
                  <td><?= View::escape($staffLabel($cid)) ?></td>
                  <td><?= View::escape(TimeAbsenceService::typeLabel((string) ($row['type'] ?? ''))) ?></td>
                  <td>
                    <?= View::escape(View::formatDateLabel((string) ($row['date_from'] ?? ''))) ?>
                    – <?= View::escape(View::formatDateLabel((string) ($row['date_to'] ?? ''))) ?>
                  </td>
                  <td><?= View::escape(number_format((float) ($row['days_count'] ?? 0), 1, ',', '')) ?></td>
                  <td><?= View::escape(TimeVacationService::statusLabel((string) ($row['status'] ?? ''))) ?></td>
                  <td><?= trim((string) ($row['reason'] ?? '')) !== '' ? View::escape((string) $row['reason']) : '—' ?></td>
                  <td><?php $renderAtts($rowId); ?></td>
                  <td>
                    <a class="dg-button dg-button--small" href="/app?page=zeiterfassung-abwesenheit&amp;month=<?= View::escape(rawurlencode($ym)) ?>&amp;hr_contact=<?= $hrFilterContact ?>&amp;hr_type=<?= View::escape(rawurlencode($hrFilterType)) ?>&amp;hr_status=<?= View::escape(rawurlencode($hrFilterStatus)) ?>&amp;edit_id=<?= $rowId ?>#hr-abwesenheiten"><?= HrUiText::e('Bearbeiten') ?></a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php
          View::partial('partials/list-pagination-nav', [
              'total' => $absHrTotal,
              'page' => $absHrPageNum,
              'totalPages' => $absHrTotalPages,
              'perPageKey' => $absHrPerPageKey,
              'listPage' => 'zeiterfassung-abwesenheit',
              'extraQuery' => $timeAbsExtraQuery,
          ]);
        ?>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <?php if ($canTeam) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Team-Kalender (genehmigt)') ?></h2>
      <form method="get" action="/app" class="dg-form dg-form--inline">
        <input type="hidden" name="page" value="zeiterfassung-abwesenheit">
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Monat') ?></span>
          <input type="month" name="month" value="<?= View::escape($ym) ?>">
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-abwesenheit';
        $helpFieldTab = '';
        $helpFieldName = 'month';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <button type="submit" class="dg-button"><?= HrUiText::e('Anzeigen') ?></button>
        <a class="dg-button" href="/app?page=zeiterfassung-abwesenheit&amp;month=<?= View::escape($prev) ?>">←</a>
        <a class="dg-button" href="/app?page=zeiterfassung-abwesenheit&amp;month=<?= View::escape($next) ?>">→</a>
      </form>
      <p class="dg-field-hint">U = Urlaub · K = Krankheit · Ü = Überstundenabbau · N = Unbezahlt · So = Sonderurlaub · S = Sonstiges</p>
      <?php if ($cal === null || ($cal['days'] ?? []) === []) : ?>
        <p class="dg-muted"><?= HrUiText::e('Kein Kalender.') ?></p>
      <?php else : ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= HrUiText::e('Tag') ?></th>
                <th><?= HrUiText::e('Abwesend') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($cal['days'] as $day) : ?>
                <?php
                $items = is_array($day['items'] ?? null) ? $day['items'] : [];
                $isWeekend = in_array((string) ($day['weekday'] ?? ''), ['Sa', 'So'], true);
                ?>
                <tr<?= $isWeekend ? ' class="dg-muted"' : '' ?>>
                  <td>
                    <?= View::escape((string) ($day['weekday'] ?? '')) ?>
                    <?= View::escape((string) ($day['date_display'] ?? '')) ?>
                  </td>
                  <td>
                    <?php if ($items === []) : ?>
                      —
                    <?php else : ?>
                      <?php foreach ($items as $item) : ?>
                        <span class="dg-badge dg-badge--pending" title="<?= View::escape((string) ($item['type_label'] ?? '')) ?>">
                          <?= View::escape((string) ($item['type_short'] ?? '?')) ?>
                          <?= View::escape((string) ($item['label'] ?? '')) ?>
                        </span>
                        <?php if (!empty($item['document_ref'])) : ?>
                          <span class="dg-muted">(<?= View::escape((string) $item['document_ref']) ?>)</span>
                        <?php endif; ?>
                        <br>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</div>
