<?php
/** @var int|null $contactId */
/** @var array<string, string> $employeeData */
/** @var bool $showEmployeeFields */
/** @var bool $canEdit */
/** @var Contact|null $hrPersonnelContact */
/** @var bool $inAccordion */
$contactId = (int) ($contactId ?? 0);
$employeeData = $employeeData ?? EmployeeData::empty();
$showEmployeeFields = !empty($showEmployeeFields);
$canEdit = !empty($canEdit);
$inAccordion = !empty($inAccordion);
if ($contactId <= 0 || !$showEmployeeFields) {
    return;
}

$events = HrPersonnelEventRepository::listForContact($contactId);
$typeLabels = HrPersonnelEventRepository::typeLabels();
$statusLabels = HrPersonnelEventRepository::statusLabels();
$channelLabels = HrPersonnelEventRepository::channelLabels();
$typeCatalog = [
    HrPersonnelEventRepository::TYPE_NOTE => 'crm.contacts.hr.type.note',
    HrPersonnelEventRepository::TYPE_WARNING => 'crm.contacts.hr.type.warning',
    HrPersonnelEventRepository::TYPE_TERM_ORDINARY => 'crm.contacts.hr.type.term_ordinary',
    HrPersonnelEventRepository::TYPE_TERM_SUMMARY => 'crm.contacts.hr.type.term_summary',
    HrPersonnelEventRepository::TYPE_TERM_AGREEMENT => 'crm.contacts.hr.type.agreement',
];
$statusCatalog = [
    HrPersonnelEventRepository::STATUS_ISSUED => 'crm.contacts.hr.status.issued',
    HrPersonnelEventRepository::STATUS_DELIVERED => 'crm.contacts.hr.status.delivered',
    HrPersonnelEventRepository::STATUS_CANCELLED => 'crm.contacts.hr.status.cancelled',
];
$channelCatalog = [
    HrPersonnelEventRepository::CHANNEL_HAND => 'crm.contacts.hr.channel.hand',
    HrPersonnelEventRepository::CHANNEL_REGISTERED => 'crm.contacts.hr.channel.registered',
    HrPersonnelEventRepository::CHANNEL_WITNESS => 'crm.contacts.hr.channel.witness',
    HrPersonnelEventRepository::CHANNEL_OTHER => 'crm.contacts.hr.channel.other',
];
$labelOf = static function (array $catalog, array $fallback, string $key): string {
    $german = (string) ($fallback[$key] ?? $key);
    $catalogKey = $catalog[$key] ?? '';

    return $catalogKey !== '' ? UiLocale::text($catalogKey, $german) : $german;
};
$deadlineContact = $hrPersonnelContact ?? ContactRepository::findById($contactId);
$deadline = $deadlineContact instanceof Contact
    ? HrPersonnelDeadlineHelper::hintsForContact($deadlineContact)
    : ['ok' => false, 'lines' => [], 'disclaimer' => ''];
$deadlineDisclaimer = (string) ($deadline['disclaimer'] ?? '');
if ($deadlineDisclaimer !== '') {
    $deadlineDisclaimer = UiLocale::text(
        'crm.contacts.hr.deadline.disclaimer',
        'Nur Orientierungshilfe (u. a. BGB § 622). Maßgeblich sind Vertrag, Tarif, Sonderkündigungsschutz und Einzelfall. Keine Rechtsberatung.'
    );
}
$translateDeadlineLine = static function (string $line): string {
    $exact = [
        'Stichtag ungültig.' => ['crm.contacts.hr.deadline.bad_asof', 'Stichtag ungültig.'],
        'Keine Probezeit im Mitarbeiterdatensatz hinterlegt.' => ['crm.contacts.hr.deadline.no_probation', 'Keine Probezeit im Mitarbeiterdatensatz hinterlegt.'],
        'Kein Vertragsbeginn/Eintritt — Betriebszugehörigkeit und gesetzliche Grundfristen nicht berechenbar.' => ['crm.contacts.hr.deadline.no_start', 'Kein Vertragsbeginn/Eintritt — Betriebszugehörigkeit und gesetzliche Grundfristen nicht berechenbar.'],
        'Vertragsbeginn/Eintritt ungültig.' => ['crm.contacts.hr.deadline.bad_start', 'Vertragsbeginn/Eintritt ungültig.'],
        'Stichtag liegt vor Vertragsbeginn.' => ['crm.contacts.hr.deadline.before_start', 'Stichtag liegt vor Vertragsbeginn.'],
        'Arbeitnehmerkündigung gesetzlich oft 4 Wochen zum 15. oder Monatsende — Vertrag kann abweichen.' => ['crm.contacts.hr.deadline.employee', 'Arbeitnehmerkündigung gesetzlich oft 4 Wochen zum 15. oder Monatsende — Vertrag kann abweichen.'],
        'Zugang der Erklärung entscheidet über den Fristenlauf — bitte Zugang dokumentieren.' => ['crm.contacts.hr.deadline.delivery', 'Zugang der Erklärung entscheidet über den Fristenlauf — bitte Zugang dokumentieren.'],
    ];
    if (isset($exact[$line])) {
        return UiLocale::text($exact[$line][0], $exact[$line][1]);
    }
    if (preg_match('/^Hinterlegte Probezeit \(Freitext\): (.+)\.$/u', $line, $m) === 1) {
        return UiLocale::tf('crm.contacts.hr.deadline.probation', ['text' => $m[1]], $line);
    }
    if (preg_match('/^Betriebszugehörigkeit zum (\d{2}\.\d{2}\.\d{4}): (\d+) Jahr\(e\), (\d+) Monat\(e\)(?:, (\d+) Tag\(e\))?\.$/u', $line, $m) === 1) {
        $days = isset($m[4]) && $m[4] !== ''
            ? UiLocale::tf('crm.contacts.hr.deadline.tenure_days', ['days' => $m[4]], ', ' . $m[4] . ' Tag(e)')
            : '';

        return UiLocale::tf('crm.contacts.hr.deadline.tenure', [
            'date' => $m[1],
            'years' => $m[2],
            'months' => $m[3],
            'days' => $days,
        ], $line);
    }
    $notices = [
        'in der Regel 2 Wochen (Probezeit/Wartezeit prüfen)' => 'crm.contacts.hr.deadline.notice.2w',
        'in der Regel 1 Monat zum Monatsende' => 'crm.contacts.hr.deadline.notice.1m',
        'in der Regel 2 Monate zum Monatsende' => 'crm.contacts.hr.deadline.notice.2m',
        'in der Regel 3 Monate zum Monatsende' => 'crm.contacts.hr.deadline.notice.3m',
        'in der Regel 4 Monate zum Monatsende' => 'crm.contacts.hr.deadline.notice.4m',
        'in der Regel 5 Monate zum Monatsende' => 'crm.contacts.hr.deadline.notice.5m',
        'in der Regel 6 Monate zum Monatsende' => 'crm.contacts.hr.deadline.notice.6m',
    ];
    if (preg_match('/^Gesetzliche Orientierung Arbeitgeberkündigung \(BGB § 622\): (.+)\.$/u', $line, $m) === 1) {
        $noticeKey = $notices[$m[1]] ?? '';
        $notice = $noticeKey !== '' ? UiLocale::text($noticeKey, $m[1]) : $m[1];

        return UiLocale::tf('crm.contacts.hr.deadline.notice', ['notice' => $notice], $line);
    }

    return $line;
};
?>
<section class="<?= $inAccordion ? 'dg-stack' : 'dg-panel' ?>">
  <?php if (!$inAccordion) : ?>
    <h2><?= View::escape(UiLocale::text('crm.contacts.section.personnel', 'Personalvorgänge (Abmahnung / Kündigung)')) ?></h2>
  <?php endif; ?>
  <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.hr.lead', 'Akte am Mitarbeiter. PDF-Entwürfe mit Briefpapier — Zugang und Rechtswirkung prüfen. Kein Ersatz für Rechtsberatung.')) ?></p>

  <?php if ($events === []) : ?>
    <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.hr.empty', 'Noch keine Vorgänge.')) ?></p>
  <?php else : ?>
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th><?= View::escape(UiLocale::text('crm.contacts.akte.date', 'Datum')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.akte.kind', 'Art')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.akte.title', 'Titel')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.sig.status', 'Status')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.hr.access', 'Zugang')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.hr.file', 'Datei')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($events as $ev) : ?>
            <?php
              $type = (string) ($ev['event_type'] ?? '');
              $status = (string) ($ev['status'] ?? '');
              $docType = (string) ($ev['file_doc_type'] ?? '');
              $fileIndex = $ev['file_index'] ?? null;
              $hasFile = $docType !== '' && $fileIndex !== null;
            ?>
            <tr>
              <td><?= View::keep(EmploymentContractContext::formatDateDe((string) ($ev['event_date'] ?? ''))) ?></td>
              <td><?= View::escape($labelOf($typeCatalog, $typeLabels, $type)) ?></td>
              <td><?= View::escape((string) ($ev['title'] ?? '')) ?></td>
              <td><?= View::escape($labelOf($statusCatalog, $statusLabels, $status)) ?></td>
              <td>
                <?php if (trim((string) ($ev['delivery_date'] ?? '')) !== '') : ?>
                  <?= View::keep(EmploymentContractContext::formatDateDe((string) $ev['delivery_date'])) ?>
                  <?php if (trim((string) ($ev['delivery_channel'] ?? '')) !== '') : ?>
                    <br><small><?= View::escape($labelOf($channelCatalog, $channelLabels, (string) $ev['delivery_channel'])) ?></small>
                  <?php endif; ?>
                <?php else : ?>
                  —
                <?php endif; ?>
              </td>
              <td>
                <?php if ($hasFile) : ?>
                  <div class="dg-table__actions">
                    <div class="dg-table__actions-group">
                      <a class="dg-button dg-button--small" href="<?= View::escape(EmployeeDocuments::viewUrl($contactId, $docType, (int) $fileIndex)) ?>" target="_blank" rel="noopener"><?= View::escape(UiLocale::text('crm.action.view', 'Anzeigen')) ?></a>
                      <a class="dg-button dg-button--small" href="<?= View::escape(EmployeeDocuments::downloadUrl($contactId, $docType, (int) $fileIndex)) ?>"><?= View::escape(UiLocale::text('crm.contacts.akte.download', 'Download')) ?></a>
                    </div>
                  </div>
                <?php else : ?>
                  —
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($canEdit) : ?>
    <details class="dg-form-accordion dg-form-accordion--nested">
      <summary><?= View::escape(UiLocale::text('crm.contacts.hr.note_scan', 'Aktennotiz / Scan')) ?></summary>
      <div class="dg-form-accordion__body">
        <form class="dg-form" method="post" action="/app?page=kontakte&amp;action=edit&amp;id=<?= $contactId ?>" enctype="multipart/form-data">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="id" value="<?= $contactId ?>">
          <input type="hidden" name="hr_personnel_add_note" value="1">
          <div class="dg-form-grid">
            <div class="dg-form-section">
              <label class="dg-field">
              <span><?= View::escape(UiLocale::text('crm.contacts.akte.date', 'Datum')) ?></span>
              <input type="date" name="event_date" value="<?= View::escape(date('Y-m-d')) ?>" required>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'event_date';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
              <label class="dg-field">
              <span><?= View::escape(UiLocale::text('crm.contacts.hr.filing', 'Ablage')) ?></span>
              <select name="file_doc_type">
                <option value="written_warnings"><?= View::escape(UiLocale::text('crm.contacts.hr.filing_warning', 'Bei Abmahnungen')) ?></option>
                <option value="termination_letters"><?= View::escape(UiLocale::text('crm.contacts.hr.filing_term', 'Bei Kündigungen')) ?></option>
              </select>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'file_doc_type';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
              <label class="dg-field dg-field--wide">
              <span><?= View::escape(UiLocale::text('crm.contacts.akte.title', 'Titel')) ?></span>
              <input type="text" name="title" maxlength="255" placeholder="<?= View::escape(UiLocale::text('crm.contacts.hr.title_ph', 'z. B. Scan Abmahnung')) ?>">
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'title';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
              <label class="dg-field dg-field--wide">
              <span><?= View::escape(UiLocale::text('crm.contacts.hr.summary', 'Kurztext')) ?></span>
              <textarea name="summary" rows="2"></textarea>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'summary';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
              <label class="dg-field dg-field--wide">
              <span><?= View::escape(UiLocale::text('crm.contacts.hr.file_optional', 'Datei (PDF/Bild, optional)')) ?></span>
              <input type="file" name="hr_event_file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*">
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'hr_event_file';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </div>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.hr.save_note', 'Notiz speichern')) ?></button>
          </div>
        </form>
      </div>
    </details>

    <details class="dg-form-accordion dg-form-accordion--nested">
      <summary><?= View::escape(UiLocale::text('crm.contacts.hr.warning', 'Abmahnung')) ?></summary>
      <div class="dg-form-accordion__body">
        <form class="dg-form" method="post" action="/app?page=kontakte&amp;action=edit&amp;id=<?= $contactId ?>">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="id" value="<?= $contactId ?>">
          <input type="hidden" name="hr_personnel_generate_warning" value="1">
          <div class="dg-form-grid">
            <div class="dg-form-section">
              <label class="dg-field">
              <span><?= View::escape(UiLocale::text('crm.contacts.akte.date', 'Datum')) ?></span>
              <input type="date" name="event_date" value="<?= View::escape(date('Y-m-d')) ?>" required>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'event_date';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
              <label class="dg-field dg-field--wide">
              <span><?= View::escape(UiLocale::text('crm.contacts.akte.title', 'Titel')) ?></span>
              <input type="text" name="title" value="<?= View::escape(UiLocale::text('crm.contacts.hr.warning', 'Abmahnung')) ?>" maxlength="255">
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'title';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
              <label class="dg-field dg-field--wide">
              <span><?= View::escape(UiLocale::text('crm.contacts.hr.facts', 'Sachverhalt')) ?></span>
              <textarea name="facts_text" rows="4" required></textarea>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'facts_text';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
              <label class="dg-field dg-field--wide">
              <span><?= View::escape(UiLocale::text('crm.contacts.hr.expectation', 'Erwartung (optional)')) ?></span>
              <textarea name="expectation_text" rows="2" placeholder="<?= View::escape(UiLocale::text('crm.contacts.hr.default_text', 'Leer = Standardtext')) ?>"></textarea>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'expectation_text';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
              <label class="dg-field dg-field--wide">
              <span><?= View::escape(UiLocale::text('crm.contacts.hr.threat', 'Androhung (optional)')) ?></span>
              <textarea name="threat_text" rows="2" placeholder="<?= View::escape(UiLocale::text('crm.contacts.hr.default_text', 'Leer = Standardtext')) ?>"></textarea>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'threat_text';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </div>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.hr.warning_pdf', 'Abmahnung als PDF')) ?></button>
          </div>
        </form>
      </div>
    </details>

    <details class="dg-form-accordion dg-form-accordion--nested">
      <summary><?= View::escape(UiLocale::text('crm.contacts.hr.termination', 'Kündigung')) ?></summary>
      <div class="dg-form-accordion__body">
        <form class="dg-form" method="post" action="/app?page=kontakte&amp;action=edit&amp;id=<?= $contactId ?>">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="id" value="<?= $contactId ?>">
          <input type="hidden" name="hr_personnel_generate_termination" value="1">
          <div class="dg-form-grid">
            <div class="dg-form-section">
              <label class="dg-field">
              <span><?= View::escape(UiLocale::text('crm.contacts.akte.kind', 'Art')) ?></span>
              <select name="event_type">
                <option value="<?= View::escape(HrPersonnelEventRepository::TYPE_TERM_ORDINARY) ?>"><?= View::escape(UiLocale::text('crm.contacts.hr.term_ordinary', 'Ordentliche Kündigung')) ?></option>
                <option value="<?= View::escape(HrPersonnelEventRepository::TYPE_TERM_SUMMARY) ?>"><?= View::escape(UiLocale::text('crm.contacts.hr.term_summary', 'Fristlose Kündigung')) ?></option>
                <option value="<?= View::escape(HrPersonnelEventRepository::TYPE_TERM_AGREEMENT) ?>"><?= View::escape(UiLocale::text('crm.contacts.hr.term_agreement', 'Aufhebungsvertrag')) ?></option>
              </select>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'event_type';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
              <label class="dg-field">
              <span><?= View::escape(UiLocale::text('crm.contacts.hr.letter_date', 'Schreiben vom')) ?></span>
              <input type="date" name="event_date" value="<?= View::escape(date('Y-m-d')) ?>" required>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'event_date';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
              <label class="dg-field">
              <span><?= View::escape(UiLocale::text('crm.contacts.hr.end_date', 'Beendigung zum')) ?></span>
              <input type="date" name="end_date" required>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'end_date';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
              <label class="dg-field dg-field--wide">
              <span><?= View::escape(UiLocale::text('crm.contacts.hr.reason', 'Begründung / Hinweise')) ?></span>
              <textarea name="facts_text" rows="3" placeholder="<?= View::escape(UiLocale::text('crm.contacts.hr.reason_ph', 'Bei fristloser Kündigung Pflicht')) ?>"></textarea>
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'facts_text';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </div>
          <div class="dg-form-section dg-field--wide">
            <label class="dg-field dg-field--checkbox dg-field--wide">
            <span><input type="checkbox" name="set_exit_date" value="1"> <?= View::escape(UiLocale::text('crm.contacts.hr.set_exit', 'Austrittsdatum im Mitarbeiterdatensatz auf „Beendigung zum“ setzen')) ?></span>
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = 'set_exit_date';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <p class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.hr.after_exit', 'Nach Austritt: Lohnlauf und SV-Abmeldung prüfen.')) ?></p>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.hr.letter_pdf', 'Schreiben als PDF')) ?></button>
          </div>
        </form>
      </div>
    </details>

    <?php if ($events !== []) : ?>
      <details class="dg-form-accordion dg-form-accordion--nested">
        <summary><?= View::escape(UiLocale::text('crm.contacts.hr.delivery', 'Zugang dokumentieren')) ?></summary>
        <div class="dg-form-accordion__body">
          <form class="dg-form" method="post" action="/app?page=kontakte&amp;action=edit&amp;id=<?= $contactId ?>">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= $contactId ?>">
            <input type="hidden" name="hr_personnel_update_delivery" value="1">
            <div class="dg-form-grid">
              <div class="dg-form-section">
                <label class="dg-field">
                <span><?= View::escape(UiLocale::text('crm.contacts.hr.event', 'Vorgang')) ?></span>
                <select name="event_id" required>
                  <?php foreach ($events as $ev) : ?>
                    <option value="<?= (int) $ev['id'] ?>">
                      <?= View::escape(EmploymentContractContext::formatDateDe((string) $ev['event_date']) . ' — ' . $labelOf($typeCatalog, $typeLabels, (string) $ev['event_type']) . ' — ' . (string) $ev['title']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'event_id';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <div class="dg-form-section">
                <label class="dg-field">
                <span><?= View::escape(UiLocale::text('crm.contacts.hr.delivery_date', 'Zugangsdatum')) ?></span>
                <input type="date" name="delivery_date" value="<?= View::escape(date('Y-m-d')) ?>">
              </label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'delivery_date';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <div class="dg-form-section">
                <label class="dg-field">
                <span><?= View::escape(UiLocale::text('crm.contacts.hr.channel', 'Kanal')) ?></span>
                <select name="delivery_channel">
                  <option value="">—</option>
                  <?php foreach ($channelLabels as $ck => $cl) : ?>
                    <option value="<?= View::escape($ck) ?>"><?= View::escape($labelOf($channelCatalog, $channelLabels, (string) $ck)) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'delivery_channel';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <div class="dg-form-section dg-field--wide">
                <label class="dg-field dg-field--wide">
                <span><?= View::escape(UiLocale::text('crm.contacts.hr.delivery_note', 'Aktennotiz Zugang')) ?></span>
                <textarea name="delivery_note" rows="2"></textarea>
              </label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'delivery_note';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
            </div>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.hr.save_delivery', 'Zugang speichern')) ?></button>
            </div>
          </form>
        </div>
      </details>
    <?php endif; ?>
  <?php endif; ?>

  <details class="dg-form-accordion dg-form-accordion--nested">
    <summary><?= View::escape(UiLocale::text('crm.contacts.hr.deadlines', 'Fristenhilfe')) ?></summary>
    <div class="dg-form-accordion__body">
      <p class="dg-field-hint"><?= View::escape($deadlineDisclaimer) ?></p>
      <?php if (!empty($deadline['lines']) && is_array($deadline['lines'])) : ?>
        <ul>
          <?php foreach ($deadline['lines'] as $line) : ?>
            <li><?= View::escape($translateDeadlineLine((string) $line)) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </details>
</section>
