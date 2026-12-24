<?php
/**
 * Akte der Auftragsbearbeitung. Zuweisung, Standwechsel, Historie, Einsatz, Stunden, Material, Einsatzmittel, Abnahme, Meilensteine, Arbeitsplatz, Rezeptur-Snapshot, Linienstatus, Kundenstand und Umsatz. Kein Belegformular. Abwesenheit am Einsatztag ist ein Hinweis.
 *
 * @var array<string, mixed>|null $orderJobFile
 * @var bool $orderJobCanOpenVoucher
 * @var bool $orderJobCanOpenContact
 * @var string $orderJobCustomerTokenOnce
 * @var array{type: string, message: string}|null $flash
 * @var bool $dbConnected
 * @var User|null $user
 */
$file = is_array($orderJobFile ?? null) ? $orderJobFile : [];
$chain = is_array($file['chain'] ?? null) ? $file['chain'] : [];
$history = is_array($file['history'] ?? null) ? $file['history'] : [];
$history = OrderJobAssigneeService::presentHistory($history);
$nextStatuses = is_array($file['next_statuses'] ?? null) ? $file['next_statuses'] : [];
$jobIdForStatus = (int) ($file['id'] ?? 0);
$statusKeyForNext = trim((string) ($file['fulfillment_status'] ?? ''));
$acceptanceBlocksChange = $jobIdForStatus > 0 && OrderJobService::acceptanceBlocksChange($jobIdForStatus);
if ($jobIdForStatus > 0) {
    $nextStatuses = OrderJobService::nextStatusLabelsForJob($jobIdForStatus, $statusKeyForNext);
}
$canOpenVoucher = !empty($orderJobCanOpenVoucher);
$canOpenContact = !empty($orderJobCanOpenContact);
$number = trim((string) ($file['number'] ?? ''));
$title = trim((string) ($file['title'] ?? ''));
$customer = trim((string) ($file['customer'] ?? ''));
$owner = trim((string) ($file['owner'] ?? ''));
$statusKey = trim((string) ($file['fulfillment_status'] ?? ''));
$statusLabel = $statusKey !== ''
    ? OrderJobService::catalogStatusLabel($statusKey)
    : trim((string) ($file['status_label'] ?? ''));
$contactId = (int) ($file['contact_id'] ?? 0);
$jobId = (int) ($file['id'] ?? 0);
$heading = $title !== '' ? $title : ($number !== '' ? $number : OrderUiText::shown('Auftrag'));
$orderJobUser = ($user ?? null) instanceof User
    ? $user
    : (class_exists('AuthService') ? AuthService::user() : null);
$showResult = $file !== [] && OrderJobResultService::canSeeCard($orderJobUser);
$showTime = $file !== [] && $jobId > 0 && OrderJobTimeService::moduleOn();
$orderJobTimeRows = $showTime ? OrderJobTimeService::listForJob($jobId) : [];
$orderJobTimeMinutes = $showTime ? OrderJobTimeService::totalMinutes($jobId) : 0;
$orderJobTimeStaff = $showTime ? OrderJobTimeService::staffOptions() : [];
$orderJobTimeStamps = $showTime ? OrderJobTimeService::recentStampOptions() : [];
$orderJobLaborLabel = $showTime ? OrderJobTimeService::laborLabel($orderJobTimeMinutes) : OrderJobTimeService::NOT_RECORDED;
$showMaterial = $file !== [] && $jobId > 0 && OrderJobMaterialService::moduleOn();
$orderJobMaterialRows = $showMaterial ? OrderJobMaterialService::listForJob($jobId) : [];
$orderJobMaterialTotal = $showMaterial ? OrderJobMaterialService::totalLabel($jobId) : OrderJobMaterialService::NOT_RECORDED;
$orderJobMaterialArticles = $showMaterial ? OrderJobMaterialService::articleOptions() : [];
$orderJobMaterialMovements = $showMaterial ? OrderJobMaterialService::recentMovementOptions() : [];
$showDispatch = $file !== [] && $jobId > 0 && OrderJobDispatchService::moduleOn();
$orderJobDispatchRows = $showDispatch ? OrderJobDispatchService::listForJob($jobId) : [];
$orderJobCanOpenCalendar = $orderJobUser instanceof User && MenuRegistry::canAccess($orderJobUser, 'terminkalender');
$orderJobAssigneeReady = $file !== [] && $jobId > 0 && OrderJobAssigneeService::tableReady();
$orderJobAssigneeRows = $orderJobAssigneeReady ? OrderJobAssigneeService::listForJob($jobId) : [];
$orderJobAssigneeOptions = $orderJobAssigneeReady ? OrderJobAssigneeService::staffOptions($jobId) : [];
$orderJobAssigneeStaffCount = $orderJobAssigneeReady ? OrderJobAssigneeService::staffContactCount() : 0;
$showEquipment = $file !== [] && $jobId > 0 && OrderJobEquipmentService::moduleOn();
$orderJobEquipmentRows = $showEquipment ? OrderJobEquipmentService::listForJob($jobId) : [];
$orderJobEquipmentOptions = $showEquipment ? OrderJobEquipmentService::assetOptions() : [];
$showAcceptance = $file !== [] && $jobId > 0 && OrderJobAcceptanceService::moduleOn();
$acceptanceUserId = $orderJobUser instanceof User ? (int) $orderJobUser->id : 0;
$orderJobAcceptance = $showAcceptance
    ? OrderJobAcceptanceService::fileForJob($jobId, $acceptanceUserId > 0 ? $acceptanceUserId : null)
    : ['current' => null, 'earlier' => []];
$orderJobAcceptanceCurrent = is_array($orderJobAcceptance['current'] ?? null) ? $orderJobAcceptance['current'] : null;
$orderJobAcceptanceEarlier = is_array($orderJobAcceptance['earlier'] ?? null) ? $orderJobAcceptance['earlier'] : [];
$orderJobPhotos = is_array($orderJobAcceptance['job_photos'] ?? null) ? $orderJobAcceptance['job_photos'] : [];
$orderJobSignatures = is_array($orderJobAcceptance['job_signatures'] ?? null) ? $orderJobAcceptance['job_signatures'] : [];
$orderJobRequiresCustomerSignature = !empty($orderJobAcceptance['requires_customer_signature']);
$orderJobRework = $jobId > 0 && class_exists('ComplaintReworkService')
    ? ComplaintReworkService::forJob($jobId)
    : null;
$signatureBlocksClose = $jobId > 0 && OrderJobAcceptanceService::blocksClose($jobId);
$showProduction = $file !== [] && $jobId > 0 && OrderJobProductionService::visible();
$orderJobWorkplaceRows = $showProduction ? OrderJobProductionService::listWorkplacesForJob($jobId) : [];
$orderJobBookingRows = $showProduction ? OrderJobProductionService::listBookingsForJob($jobId) : [];
$orderJobCanOpenMachines = $orderJobUser instanceof User && MenuRegistry::canAccess($orderJobUser, 'rezeptur-maschinen');
$showRecipeSnapshots = $file !== [] && $jobId > 0 && OrderJobProductionService::snapshotsVisible();
$orderJobSnapshotRows = $showRecipeSnapshots ? OrderJobProductionService::listSnapshotsForJob($jobId) : [];
$orderJobCanOpenRecipe = $orderJobUser instanceof User && MenuRegistry::canAccess($orderJobUser, 'rezeptur-form');
$showProductionLines = $file !== [] && $jobId > 0 && OrderJobProductionService::linesVisible();
$orderJobLineRows = $showProductionLines ? OrderJobProductionService::listLinesForJob($jobId) : [];
$orderJobCanOpenLine = $orderJobUser instanceof User && MenuRegistry::canAccess($orderJobUser, 'rezeptur-fliesslinien');
$showCustomerStatus = $file !== [] && $jobId > 0 && OrderJobCustomerTokenService::canManage($orderJobUser);
$orderJobCustomerTokenRows = $showCustomerStatus ? OrderJobCustomerTokenService::listForJob($jobId) : [];
$customerTokenOnce = $showCustomerStatus ? trim((string) ($orderJobCustomerTokenOnce ?? '')) : '';
$customerTokenDefaultExpiry = date('Y-m-d', strtotime('+30 days') ?: time());
$showSchedule = $file !== [] && $jobId > 0 && OrderJobScheduleService::moduleOn();
$orderJobSchedule = null;
$orderJobStepRows = [];
$orderJobStepChart = null;
$orderJobStepEdit = null;
$orderJobStepLinks = [];
$orderJobScheduleMarks = [];
$orderJobScheduleMove = null;
if ($showSchedule) {
    try {
        $orderJobSchedule = OrderJobScheduleService::readForJob($jobId);
    } catch (Throwable) {
        $orderJobSchedule = null;
    }
    try {
        $orderJobStepRows = OrderJobStepService::listForJob($jobId);
        $orderJobStepLinks = OrderJobStepLinkService::listForJob($jobId);
        $orderJobStepChart = OrderJobStepService::chartForJob(
            $jobId,
            (string) ($_GET['massstab'] ?? '')
        );
        $orderJobScheduleMarks = OrderJobScheduleMarkService::listForJob($jobId);
        $editStepId = (int) ($_GET['schritt'] ?? 0);
        if ($editStepId > 0) {
            $orderJobStepEdit = OrderJobStepService::findForJob($jobId, $editStepId);
        }
    } catch (Throwable) {
        $orderJobStepRows = [];
        $orderJobStepChart = null;
        $orderJobStepEdit = null;
        $orderJobStepLinks = [];
        $orderJobScheduleMarks = [];
    }
    $moveKind = (string) ($_GET['verschieben'] ?? '');
    if ($moveKind === 'vorgang' || $moveKind === 'schritt') {
        $moveStepId = $moveKind === 'schritt' ? (int) ($_GET['schritt_id'] ?? 0) : 0;
        $moveEnd = $moveKind === 'schritt'
            ? (string) ($_GET['ende'] ?? '')
            : (string) ($_GET['frist'] ?? '');
        try {
            $orderJobScheduleMove = OrderJobScheduleMoveService::screen(
                $jobId,
                $moveKind === 'schritt' ? 'step' : 'job',
                $moveStepId,
                (string) ($_GET['beginn'] ?? ''),
                $moveEnd,
                (string) ($_GET['zeigen'] ?? '') === '1'
            );
        } catch (Throwable) {
            $orderJobScheduleMove = null;
        }
    }
}
$showMilestones = $file !== [] && $jobId > 0 && OrderJobMilestoneService::moduleOn();
$orderJobMilestoneRows = $showMilestones ? OrderJobMilestoneService::listForJob($jobId) : [];
$orderJobMilestoneBilling = $showMilestones
    ? OrderJobMilestoneService::billingForJob($jobId)
    : [
        'partial' => ['exists' => false, 'label' => OrderUiText::shown('nicht vorhanden'), 'vouchers' => []],
        'final' => ['exists' => false, 'label' => OrderUiText::shown('nicht vorhanden'), 'vouchers' => []],
    ];
$orderJobResult = $showResult && $jobId > 0 ? OrderJobResultService::forJob($jobId) : null;
$fmtMoney = static function (float $amount): string {
    return VoucherRepository::formatMoney($amount) . ' €';
};
$fmtDate = static function (string $iso): string {
    return View::formatDateLabel($iso);
};
$fmtDateTime = static function (string $iso): string {
    return View::formatDateTimeLabel($iso);
};
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <?php View::partial('partials/back-nav', [
          'href' => '/app?page=auftraege',
          'label' => OrderUiText::shown('Zurück zu Aufträgen'),
      ]); ?>
      <h1 class="dg-page-title"><?= View::escape($heading) ?></h1>
      <p class="dg-lead"><?= OrderUiText::e('Kopf, Kunde, Frist, Stand und Belege dieses Auftrags.') ?></p>
    </div>
    <?php if ($canOpenContact && $contactId > 0 && $file !== []) : ?>
      <div class="dg-toolbar">
        <a class="dg-button" href="/app?page=kontakte&amp;action=view&amp;id=<?= $contactId ?>"><?= OrderUiText::e('Kontakt öffnen') ?></a>
      </div>
    <?php endif; ?>
  </header>

  <?php if (empty($dbConnected)) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= OrderUiText::e('Datenbank nicht verbunden.') ?>
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= OrderUiText::e('Einstellungen → Datenbank') ?></a>
    </div>
  <?php elseif ($file === []) : ?>
    <div class="dg-flash dg-flash--warning"><?= OrderUiText::e('Auftrag nicht gefunden.') ?></div>
  <?php else : ?>
    <div class="dg-stack">
      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= OrderUiText::e('Vorgang') ?></h2>
        <dl class="dg-dl">
          <dt><?= OrderUiText::e('Nummer') ?></dt>
          <dd><?= View::escape($number !== '' ? $number : '—') ?></dd>
          <dt><?= OrderUiText::e('Kunde') ?></dt>
          <dd><?= View::escape($customer !== '' ? $customer : '—') ?></dd>
          <dt><?= OrderUiText::e('Stand') ?></dt>
          <dd><?= View::escape($statusLabel !== '' ? OrderUiText::statusLabel($statusKey, $statusLabel) : '—') ?></dd>
          <dt><?= OrderUiText::e('Frist') ?></dt>
          <dd><?= View::escape($fmtDate((string) ($file['due_date'] ?? ''))) ?></dd>
          <dt><?= OrderUiText::e('Verantwortlich') ?></dt>
          <dd><?= View::escape($owner !== '' ? $owner : '—') ?></dd>
        </dl>
        <?php if (is_array($orderJobRework)) : ?>
          <p class="dg-field-hint"><?= OrderUiText::e('Kostenlose Nachbesserung. Betrag 0. Es entsteht keine zweite Kundenrechnung. Die Kosten bleiben an diesem Auftrag.') ?></p>
          <div class="dg-btn-row">
            <a class="dg-button" href="/app?page=reklamation-form&amp;action=edit&amp;id=<?= (int) ($orderJobRework['complaint_id'] ?? 0) ?>"><?= OrderUiText::e('Reklamation öffnen') ?></a>
            <?php if ((int) ($orderJobRework['origin_job_id'] ?? 0) > 0) : ?>
              <a class="dg-button" href="/app?page=auftrag&amp;id=<?= (int) $orderJobRework['origin_job_id'] ?>"><?= OrderUiText::e('Ursprungsauftrag öffnen') ?></a>
            <?php endif; ?>
          </div>
          <?php if (trim((string) ($orderJobRework['complaint_number'] ?? '')) !== '') : ?>
            <p><?= OrderUiText::e('Reklamation') ?>: <?= View::escape((string) $orderJobRework['complaint_number']) ?></p>
          <?php endif; ?>
          <?php if (trim((string) ($orderJobRework['origin_label'] ?? '')) !== '') : ?>
            <p><?= OrderUiText::e('Ursprung') ?>: <?= View::escape((string) $orderJobRework['origin_label']) ?></p>
          <?php endif; ?>
        <?php endif; ?>
      </section>

      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= OrderUiText::e('Zugewiesen') ?></h2>
        <p class="dg-field-hint"><?= OrderUiText::e('Der Verantwortliche im Büro bleibt. Mehrere Mitarbeiter können demselben Auftrag zugewiesen sein.') ?></p>
        <?php if (!$orderJobAssigneeReady) : ?>
          <p class="dg-field-hint"><?= OrderUiText::e('Die Zuweisung am Auftrag ist noch nicht eingerichtet.') ?></p>
        <?php else : ?>
          <?php
            $assigneeJobId = $jobId;
            CrmDataTable::make(
                [
                    [
                        'key' => 'label',
                        'label' => OrderUiText::shown('Zugewiesener Mitarbeiter'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['label'] ?? ''));

                            return View::escape($label !== '' ? $label : '—');
                        },
                    ],
                    [
                        'key' => 'assigned_at',
                        'label' => OrderUiText::shown('Beginn'),
                        'cell' => static function (array $row) use ($fmtDateTime): string {
                            return View::escape($fmtDateTime((string) ($row['assigned_at'] ?? '')));
                        },
                    ],
                    [
                        'key' => 'released_at',
                        'label' => OrderUiText::shown('Ende'),
                        'cell' => static function (array $row) use ($fmtDateTime): string {
                            $end = trim((string) ($row['released_at'] ?? ''));

                            return View::escape($end !== '' ? $fmtDateTime($end) : OrderUiText::shown('Zugewiesen'));
                        },
                    ],
                ],
                $orderJobAssigneeRows,
                null,
                OrderUiText::shown('Noch kein Mitarbeiter an diesem Auftrag.'),
                false,
                static function (array $row) use ($assigneeJobId): string {
                    if (empty($row['open'])) {
                        return '<span class="dg-muted">' . OrderUiText::e('Gelöst') . '</span>';
                    }

                    return '<form class="dg-form" method="post" action="/app?page=auftrag&amp;id=' . $assigneeJobId . '">'
                        . '<input type="hidden" name="_csrf" value="' . View::escape(Csrf::token()) . '">'
                        . '<input type="hidden" name="id" value="' . $assigneeJobId . '">'
                        . '<input type="hidden" name="assignment_id" value="' . (int) ($row['id'] ?? 0) . '">'
                        . '<input type="hidden" name="order_job_assignee_release" value="1">'
                        . '<button type="submit" class="dg-button dg-button--small">' . OrderUiText::e('Lösen') . '</button>'
                        . '</form>';
                }
            )->render();
          ?>
          <?php if ($orderJobAssigneeStaffCount < 1) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Kein Mitarbeiter gefunden. Zuweisen geht erst, wenn ein Kontakt die Rolle Mitarbeiter hat.') ?></p>
          <?php elseif ($orderJobAssigneeOptions === []) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Jeder Mitarbeiter mit dieser Rolle ist diesem Auftrag schon zugewiesen.') ?></p>
          <?php else : ?>
            <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
              <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
              <input type="hidden" name="id" value="<?= $jobId ?>">
              <input type="hidden" name="order_job_assignee_save" value="1">
              <div class="dg-form-grid">
                <label class="dg-field dg-field--wide">
                  <span><?= OrderUiText::e('Mitarbeiter zuweisen') ?></span>
                  <select name="contact_id" required>
                    <option value=""><?= OrderUiText::e('Bitte wählen') ?></option>
                    <?php foreach ($orderJobAssigneeOptions as $option) : ?>
                      <option value="<?= (int) ($option['id'] ?? 0) ?>"><?= View::escape((string) ($option['label'] ?? '')) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'contact_id';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <p class="dg-field-hint"><?= OrderUiText::e('Das Ende bleibt leer, solange der Mitarbeiter zugewiesen ist. Lösen setzt das Ende. Die Zeile bleibt lesbar.') ?></p>
              <div class="dg-form-actions">
                <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Zuweisen') ?></button>
              </div>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </section>

      <?php if ($showSchedule) : ?>
        <section class="dg-panel">
          <h2 class="dg-subsection-title"><?= OrderUiText::e('Zeitraum') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Beginn und eigene Frist planen die Bearbeitung. Das Lieferdatum am Beleg bleibt. Ein leerer Beginn wird nicht ergänzt.') ?></p>
          <?php if (!is_array($orderJobSchedule)) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Der Zeitraum ist noch nicht lesbar.') ?></p>
          <?php else : ?>
            <?php
              $scheduleHint = trim((string) ($orderJobSchedule['hint'] ?? ''));
              $scheduleShape = (string) ($orderJobSchedule['shape'] ?? '');
              $scheduleShapeLabel = $scheduleShape === 'bar'
                  ? OrderUiText::shown('Balken von Beginn bis Frist')
                  : ($scheduleShape === 'marker' ? OrderUiText::shown('Marke am Fristtag') : OrderUiText::shown('ohne Balken'));
            ?>
            <dl class="dg-dl">
              <dt><?= OrderUiText::e('Darstellung') ?></dt>
              <dd><?= View::escape($scheduleShapeLabel) ?></dd>
              <dt><?= OrderUiText::e('Beginn') ?></dt>
              <dd><?= View::escape($fmtDate((string) ($orderJobSchedule['start_date'] ?? ''))) ?></dd>
              <dt><?= OrderUiText::e('Wirksame Frist') ?></dt>
              <dd><?= View::escape($fmtDate((string) ($orderJobSchedule['due_date'] ?? ''))) ?></dd>
            </dl>
            <?php if ($scheduleHint !== '') : ?>
              <p class="dg-field-hint"><?= View::escape(OrderUiText::message($scheduleHint)) ?></p>
            <?php endif; ?>
            <?php if (!empty($orderJobSchedule['overdue'])) : ?>
              <p class="dg-field-hint dg-field-hint--warn"><?= View::escape(OrderUiText::shown((string) (($orderJobSchedule['overdue_label'] ?? '') !== '' ? $orderJobSchedule['overdue_label'] : 'überfällig'))) ?></p>
            <?php endif; ?>
            <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
              <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
              <input type="hidden" name="id" value="<?= $jobId ?>">
              <input type="hidden" name="order_job_schedule_save" value="1">
              <div class="dg-form-grid">
                <label class="dg-field">
                  <span><?= OrderUiText::e('Beginn') ?></span>
                  <input type="date" name="start_date" value="<?= View::escape((string) ($orderJobSchedule['start_date'] ?? '')) ?>">
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'start_date';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field">
                  <span><?= OrderUiText::e('Eigene Frist') ?></span>
                  <input type="date" name="due_date" value="<?= View::escape((string) ($orderJobSchedule['own_due_date'] ?? '')) ?>">
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'due_date';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <p class="dg-field-hint"><?= OrderUiText::e('Ohne eigene Frist gilt das Lieferdatum des Kopfbelegs. Leere Felder bleiben leer.') ?></p>
              <div class="dg-form-actions">
                <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Zeitraum speichern') ?></button>
                <?php if (in_array((string) ($orderJobSchedule['shape'] ?? ''), ['bar', 'marker'], true)) : ?>
                  <a class="dg-button" href="/app?page=auftrag&amp;id=<?= $jobId ?>&amp;verschieben=vorgang"><?= OrderUiText::e('Balken verschieben') ?></a>
                <?php endif; ?>
              </div>
            </form>
          <?php endif; ?>
        </section>
        <?php if (is_array($orderJobScheduleMove) && (string) ($orderJobScheduleMove['kind'] ?? '') === 'job') : ?>
          <?php View::partial('partials/auftrag-zeitplan-verschieben', [
              'scheduleMove' => $orderJobScheduleMove,
              'scheduleMoveAction' => '/app?page=auftrag&id=' . $jobId,
              'scheduleMoveCancel' => '/app?page=auftrag&id=' . $jobId,
              'scheduleMoveHidden' => [],
              'fmtDate' => $fmtDate,
          ]); ?>
        <?php endif; ?>
        <?php View::partial('partials/auftrag-zeitplan-schritte', [
            'jobId' => $jobId,
            'orderJobStepChart' => $orderJobStepChart,
            'orderJobStepRows' => $orderJobStepRows,
            'orderJobStepLinks' => $orderJobStepLinks,
            'orderJobStepEdit' => $orderJobStepEdit,
            'orderJobScheduleMarks' => $orderJobScheduleMarks,
            'orderJobCanOpenCalendar' => $orderJobCanOpenCalendar,
            'orderJobScheduleMove' => $orderJobScheduleMove,
            'fmtDate' => $fmtDate,
        ]); ?>
      <?php endif; ?>

      <?php if ($showDispatch) : ?>
        <section class="dg-panel">
          <h2 class="dg-subsection-title"><?= OrderUiText::e('Einsatz') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Termin und Person kommen aus dem Terminkalender. Der Kalender bleibt die Quelle.') ?></p>
          <?php
            $dispatchAbsence = false;
            foreach ($orderJobDispatchRows as $dispatchRow) {
                if (trim((string) ($dispatchRow['absence_hint'] ?? '')) !== '') {
                    $dispatchAbsence = true;
                    break;
                }
            }
          ?>
          <?php if ($dispatchAbsence) : ?>
            <p class="dg-field-hint dg-field-hint--warn"><?= OrderUiText::e('Eine Person ist am Einsatztag abwesend. Der Termin bleibt, bis er im Kalender geändert wird.') ?></p>
          <?php endif; ?>
          <?php
            $dispatchCanOpen = $orderJobCanOpenCalendar;
            CrmDataTable::make(
                [
                    [
                        'key' => 'slot_label',
                        'label' => OrderUiText::shown('Termin'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['slot_label'] ?? ''));

                            return View::escape($label !== '' ? $label : '—');
                        },
                    ],
                    [
                        'key' => 'person',
                        'label' => OrderUiText::shown('Person'),
                        'cell' => static function (array $row): string {
                            $person = trim((string) ($row['person'] ?? ''));

                            return View::escape($person !== '' ? $person : '—');
                        },
                    ],
                    [
                        'key' => 'status_label',
                        'label' => OrderUiText::shown('Stand'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['status_label'] ?? ''));

                            return View::escape($label !== '' ? OrderUiText::shown($label) : '—');
                        },
                    ],
                    [
                        'key' => 'absence_hint',
                        'label' => OrderUiText::shown('Hinweis'),
                        'cell' => static function (array $row): string {
                            $hint = trim((string) ($row['absence_hint'] ?? ''));

                            return View::escape($hint !== '' ? OrderUiText::message($hint) : '—');
                        },
                    ],
                ],
                $orderJobDispatchRows,
                null,
                OrderUiText::shown('Noch kein Termin zu diesem Kunden im Kalender.'),
                false,
                static function (array $row) use ($dispatchCanOpen): string {
                    $bookingId = (int) ($row['id'] ?? 0);
                    if (!$dispatchCanOpen || $bookingId < 1) {
                        return '—';
                    }

                    return CrmDataTable::actionButton(
                        OrderUiText::shown('Termin öffnen'),
                        '/app?page=terminkalender&action=view&id=' . $bookingId
                    );
                }
            )->render();
          ?>
        </section>
      <?php endif; ?>

      <?php if ($showResult && is_array($orderJobResult)) : ?>
        <?php
          $revenueLines = is_array($orderJobResult['revenue_lines'] ?? null) ? $orderJobResult['revenue_lines'] : [];
          $materialLines = is_array($orderJobResult['material_lines'] ?? null) ? $orderJobResult['material_lines'] : [];
          $laborLines = is_array($orderJobResult['labor_lines'] ?? null) ? $orderJobResult['labor_lines'] : [];
          $machineLines = is_array($orderJobResult['machine_lines'] ?? null) ? $orderJobResult['machine_lines'] : [];
          $resultComplete = array_key_exists('result_amount', $orderJobResult) && $orderJobResult['result_amount'] !== null;
        ?>
        <section class="dg-panel">
          <h2 class="dg-subsection-title"><?= OrderUiText::e('Auftragsergebnis') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Nachkalkulation, keine Buchung. Betriebswirtschaftlich, nicht die Umsatzsteuer-Voranmeldung.') ?></p>
          <dl class="dg-dl">
            <dt><?= OrderUiText::e('Umsatz netto') ?></dt>
            <dd><?= View::escape($fmtMoney((float) ($orderJobResult['revenue'] ?? 0))) ?></dd>
            <dt><?= OrderUiText::e('Material') ?></dt>
            <dd><?= View::escape(OrderUiText::shown((string) ($orderJobResult['material_label'] ?? OrderJobResultService::NOT_RECORDED))) ?></dd>
            <dt><?= OrderUiText::e('Personalkosten') ?></dt>
            <dd><?= View::escape(OrderUiText::shown((string) ($orderJobResult['labor_label'] ?? OrderJobResultService::NOT_RECORDED))) ?></dd>
            <?php if (!empty($orderJobResult['machine_visible'])) : ?>
              <dt><?= OrderUiText::e('Maschinenkosten') ?></dt>
              <dd><?= View::escape(OrderUiText::shown((string) ($orderJobResult['machine_label'] ?? OrderJobResultService::NOT_RECORDED))) ?></dd>
            <?php endif; ?>
            <dt><?= OrderUiText::e('Auftragsergebnis') ?></dt>
            <dd><?= View::escape(OrderUiText::shown((string) ($orderJobResult['result_label'] ?? OrderJobResultService::INCOMPLETE))) ?></dd>
          </dl>
          <?php if (!$resultComplete) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Fehlende Kosten zählen nicht als null. Das Ergebnis bleibt offen, solange eine angezeigte Kostenart nicht erfasst ist.') ?></p>
          <?php endif; ?>
          <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'kind_label',
                        'label' => OrderUiText::shown('Beleg'),
                        'cell' => static function (array $line): string {
                            $kindLabel = trim((string) ($line['kind_label'] ?? ''));

                            return View::escape($kindLabel !== '' ? OrderUiText::shown($kindLabel) : OrderUiText::shown('Beleg'));
                        },
                    ],
                    [
                        'key' => 'number',
                        'label' => OrderUiText::shown('Nummer'),
                        'cell' => static function (array $line): string {
                            $lineNumber = trim((string) ($line['number'] ?? ''));

                            return View::escape($lineNumber !== '' ? $lineNumber : '—');
                        },
                    ],
                    [
                        'key' => 'signed_net',
                        'label' => OrderUiText::shown('Netto'),
                        'num' => true,
                        'cell' => static function (array $line) use ($fmtMoney): string {
                            return View::escape($fmtMoney((float) ($line['signed_net'] ?? 0)));
                        },
                    ],
                ],
                $revenueLines,
                null,
                OrderUiText::shown('Noch kein gebuchter Umsatz.'),
                false,
                static function (array $line) use ($canOpenVoucher): string {
                    $voucherId = (int) ($line['id'] ?? 0);
                    if (!$canOpenVoucher || $voucherId < 1) {
                        return '—';
                    }

                    return CrmDataTable::actionButton(
                        OrderUiText::shown('Öffnen'),
                        '/app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId
                    );
                }
            )->render();
          ?>
          <?php if ($materialLines !== []) : ?>
            <h3 class="dg-subsection-title"><?= OrderUiText::e('Material') ?></h3>
            <?php
              CrmDataTable::make(
                  [
                      [
                          'key' => 'article',
                          'label' => OrderUiText::shown('Artikel'),
                          'cell' => static function (array $line): string {
                              $article = trim((string) ($line['article'] ?? ''));

                              return View::escape($article !== '' ? $article : OrderUiText::shown('Artikel'));
                          },
                      ],
                      [
                          'key' => 'quantity_label',
                          'label' => OrderUiText::shown('Menge'),
                          'cell' => static function (array $line): string {
                              return View::escape((string) ($line['quantity_label'] ?? '—'));
                          },
                      ],
                      [
                          'key' => 'valuation_label',
                          'label' => OrderUiText::shown('Bewertung'),
                          'num' => true,
                          'cell' => static function (array $line): string {
                              return View::escape(OrderUiText::shown((string) ($line['valuation_label'] ?? OrderJobResultService::NOT_RECORDED)));
                          },
                      ],
                  ],
                  $materialLines,
                  null,
                  OrderUiText::shown('Kein Material zugeordnet.'),
                  false
              )->render();
            ?>
          <?php endif; ?>
          <?php if ($laborLines !== []) : ?>
            <h3 class="dg-subsection-title"><?= OrderUiText::e('Stunden') ?></h3>
            <?php
              CrmDataTable::make(
                  [
                      [
                          'key' => 'person',
                          'label' => OrderUiText::shown('Person'),
                          'cell' => static function (array $line): string {
                              $person = trim((string) ($line['person'] ?? ''));

                              return View::escape($person !== '' ? $person : '—');
                          },
                      ],
                      [
                          'key' => 'work_date',
                          'label' => OrderUiText::shown('Datum'),
                          'cell' => static function (array $line) use ($fmtDate): string {
                              return View::escape($fmtDate((string) ($line['work_date'] ?? '')));
                          },
                      ],
                      [
                          'key' => 'hours_label',
                          'label' => OrderUiText::shown('Stunden'),
                          'cell' => static function (array $line): string {
                              return View::escape(OrderUiText::message((string) ($line['hours_label'] ?? '—')));
                          },
                      ],
                  ],
                  $laborLines,
                  null,
                  OrderUiText::shown('Keine Stunden zugeordnet.'),
                  false
              )->render();
            ?>
          <?php endif; ?>
          <?php if (!empty($orderJobResult['machine_visible']) && $machineLines !== []) : ?>
            <h3 class="dg-subsection-title"><?= OrderUiText::e('Maschinenkosten') ?></h3>
            <?php
              CrmDataTable::make(
                  [
                      [
                          'key' => 'label',
                          'label' => OrderUiText::shown('Maschine'),
                          'cell' => static function (array $line): string {
                              $label = trim((string) ($line['label'] ?? ''));

                              return View::escape($label !== '' ? $label : OrderUiText::shown('Maschine'));
                          },
                      ],
                      [
                          'key' => 'hours',
                          'label' => OrderUiText::shown('Stunden'),
                          'cell' => static function (array $line): string {
                              return View::escape((string) ($line['hours'] ?? '—'));
                          },
                      ],
                  ],
                  $machineLines,
                  null,
                  OrderUiText::shown('Keine Maschine zugeordnet.'),
                  false
              )->render();
            ?>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= OrderUiText::e('Stand ändern') ?></h2>
        <p class="dg-field-hint"><?= OrderUiText::e('Der Belegstatus in der Buchhaltung bleibt unverändert. Der Wechsel bucht nicht.') ?></p>
        <?php if ($acceptanceBlocksChange) : ?>
          <p class="dg-field-hint dg-field-hint--warn"><?= View::escape(OrderUiText::shown(OrderJobService::acceptanceBlockMessage())) ?> <?= OrderUiText::e('Abbruch bleibt möglich.') ?></p>
        <?php elseif ($signatureBlocksClose) : ?>
          <p class="dg-field-hint dg-field-hint--warn"><?= View::escape(OrderUiText::shown(OrderJobService::signatureBlockMessage())) ?> <?= OrderUiText::e('Abbruch bleibt möglich.') ?></p>
        <?php endif; ?>
        <?php if ($nextStatuses === []) : ?>
          <p class="dg-field-hint"><?= OrderUiText::e('Für diesen Stand gibt es keinen weiteren Wechsel.') ?></p>
        <?php else : ?>
          <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= $jobId ?>">
            <input type="hidden" name="order_job_status_save" value="1">
            <div class="dg-form-grid">
              <label class="dg-field">
                <span><?= OrderUiText::e('Neuer Stand') ?></span>
                <select name="fulfillment_status" required>
                  <?php foreach ($nextStatuses as $key => $label) : ?>
                    <option value="<?= View::escape((string) $key) ?>"><?= View::escape(OrderUiText::shown((string) $label)) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <?php
              $helpFieldPage = 'auftrag';
              $helpFieldTab = '';
              $helpFieldName = 'fulfillment_status';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Stand speichern') ?></button>
            </div>
          </form>
        <?php endif; ?>
      </section>

      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= OrderUiText::e('Historie') ?></h2>
        <p class="dg-field-hint"><?= OrderUiText::e('Jeder Standwechsel, jede Zuweisung und jede Bemerkung bleibt mit Person und Zeitpunkt lesbar.') ?></p>
        <?php
          CrmDataTable::make(
              [
                  [
                      'key' => 'created_at',
                      'label' => OrderUiText::shown('Wann'),
                      'cell' => static function (array $row) use ($fmtDateTime): string {
                          return View::escape($fmtDateTime((string) ($row['created_at'] ?? '')));
                      },
                  ],
                  [
                      'key' => 'actor',
                      'label' => OrderUiText::shown('Wer'),
                      'cell' => static function (array $row): string {
                          $actor = trim((string) ($row['actor'] ?? ''));

                          return View::escape($actor !== '' ? $actor : '—');
                      },
                  ],
                  [
                      'key' => 'from_label',
                      'label' => OrderUiText::shown('Von'),
                      'cell' => static function (array $row): string {
                          $from = trim((string) ($row['from_label'] ?? ''));

                          return View::escape($from !== '' ? OrderUiText::shown($from) : '—');
                      },
                  ],
                  [
                      'key' => 'to_label',
                      'label' => OrderUiText::shown('Nach'),
                      'cell' => static function (array $row): string {
                          $to = trim((string) ($row['to_label'] ?? ''));

                          return View::escape($to !== '' ? OrderUiText::shown($to) : '—');
                      },
                  ],
                  [
                      'key' => 'note',
                      'label' => OrderUiText::shown('Bemerkung'),
                      'cell' => static function (array $row): string {
                          if ((string) ($row['kind'] ?? '') !== 'note') {
                              return View::escape('—');
                          }
                          $note = trim((string) ($row['note'] ?? ''));

                          return View::escape($note !== '' ? $note : '—');
                      },
                  ],
              ],
              $history,
              null,
              OrderUiText::shown('Noch keine Änderung.'),
              false
          )->render();
        ?>
      </section>

      <?php if ($showTime) : ?>
        <section class="dg-panel">
          <h2 class="dg-subsection-title"><?= OrderUiText::e('Stunden') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Die Stempeluhr bleibt unverändert. Die Zuordnung ist eine eigene Zeile am Auftrag.') ?></p>
          <dl class="dg-dl">
            <dt><?= OrderUiText::e('Stunden') ?></dt>
            <dd><?= View::escape($orderJobTimeMinutes > 0 ? OrderUiText::message(OrderJobTimeService::hoursLabel($orderJobTimeMinutes)) : '—') ?></dd>
            <dt><?= OrderUiText::e('Personalkosten') ?></dt>
            <dd><?= View::escape(OrderUiText::shown($orderJobLaborLabel)) ?></dd>
          </dl>
          <?php if ($orderJobLaborLabel === OrderJobTimeService::NOT_RECORDED) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Ohne Kalkulationssatz oder ohne Stunden bleiben die Personalkosten nicht erfasst. Fehlende Kosten zählen nicht als null.') ?></p>
          <?php endif; ?>
          <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'work_date',
                        'label' => OrderUiText::shown('Datum'),
                        'cell' => static function (array $row) use ($fmtDate): string {
                            return View::escape($fmtDate((string) ($row['work_date'] ?? '')));
                        },
                    ],
                    [
                        'key' => 'person',
                        'label' => OrderUiText::shown('Person'),
                        'cell' => static function (array $row): string {
                            $person = trim((string) ($row['person'] ?? ''));

                            return View::escape($person !== '' ? $person : '—');
                        },
                    ],
                    [
                        'key' => 'hours_label',
                        'label' => OrderUiText::shown('Dauer'),
                        'cell' => static function (array $row): string {
                            $minutes = (int) ($row['minutes'] ?? 0);

                            return View::escape($minutes > 0 ? $minutes . ' ' . OrderUiText::shown('Min.') . ' · ' . OrderUiText::message((string) ($row['hours_label'] ?? '')) : '—');
                        },
                    ],
                    [
                        'key' => 'note',
                        'label' => OrderUiText::shown('Notiz'),
                        'cell' => static function (array $row): string {
                            $note = trim((string) ($row['note'] ?? ''));

                            return View::escape($note !== '' ? $note : '—');
                        },
                    ],
                ],
                $orderJobTimeRows,
                null,
                OrderUiText::shown('Noch keine Stunden an diesem Auftrag.'),
                false
            )->render();
          ?>
          <?php if ($orderJobTimeStaff === []) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Keine Person der Zeiterfassung gefunden. Stunden lassen sich erst zuordnen, wenn ein Mitarbeiterkontakt vorhanden ist.') ?></p>
          <?php else : ?>
            <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
              <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
              <input type="hidden" name="id" value="<?= $jobId ?>">
              <input type="hidden" name="order_job_time_save" value="1">
              <div class="dg-form-grid">
                <label class="dg-field">
                  <span><?= OrderUiText::e('Person') ?></span>
                  <select name="contact_id" required>
                    <option value=""><?= OrderUiText::e('Bitte wählen') ?></option>
                    <?php foreach ($orderJobTimeStaff as $staff) : ?>
                      <option value="<?= (int) ($staff['id'] ?? 0) ?>"><?= View::escape((string) ($staff['label'] ?? '')) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'contact_id';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field">
                  <span><?= OrderUiText::e('Datum') ?></span>
                  <input type="date" name="work_date" value="<?= View::escape(date('Y-m-d')) ?>" required>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'work_date';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field">
                  <span><?= OrderUiText::e('Minuten') ?></span>
                  <input class="dg-input--sm" type="number" name="minutes" min="1" max="1440" step="1" required>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'minutes';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field dg-field--wide">
                  <span><?= OrderUiText::e('Notiz') ?></span>
                  <input type="text" name="note" maxlength="500">
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'note';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field dg-field--wide">
                  <span><?= OrderUiText::e('Stempelereignis') ?></span>
                  <select name="time_clock_event_id">
                    <option value="0"><?= OrderUiText::e('Kein Bezug') ?></option>
                    <?php foreach ($orderJobTimeStamps as $stamp) : ?>
                      <option value="<?= (int) ($stamp['id'] ?? 0) ?>"><?= View::escape((string) ($stamp['label'] ?? '')) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'time_clock_event_id';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <p class="dg-field-hint"><?= OrderUiText::e('Der Bezug ist optional. Er ändert den Stempel nicht.') ?></p>
              <div class="dg-form-actions">
                <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Stunden speichern') ?></button>
              </div>
            </form>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($showMaterial) : ?>
        <section class="dg-panel">
          <h2 class="dg-subsection-title"><?= OrderUiText::e('Material') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Die Zuordnung hält den Einkaufspreis zum Speichern fest. Diese Maske bucht keinen Lagerabgang.') ?></p>
          <dl class="dg-dl">
            <dt><?= OrderUiText::e('Material') ?></dt>
            <dd><?= View::escape(OrderUiText::shown($orderJobMaterialTotal)) ?></dd>
          </dl>
          <?php if ($orderJobMaterialTotal === OrderJobMaterialService::NOT_RECORDED) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Fehlt ein Einkaufspreis, bleibt die Bewertung nicht erfasst. Fehlende Kosten zählen nicht als null.') ?></p>
          <?php endif; ?>
          <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'article',
                        'label' => OrderUiText::shown('Artikel'),
                        'cell' => static function (array $row): string {
                            $article = trim((string) ($row['article'] ?? ''));

                            return View::escape($article !== '' ? $article : '—');
                        },
                    ],
                    [
                        'key' => 'quantity_label',
                        'label' => OrderUiText::shown('Menge'),
                        'cell' => static function (array $row): string {
                            $qty = trim((string) ($row['quantity_label'] ?? ''));

                            return View::escape($qty !== '' ? $qty : '—');
                        },
                    ],
                    [
                        'key' => 'source_label',
                        'label' => OrderUiText::shown('Quelle'),
                        'cell' => static function (array $row): string {
                            $source = trim((string) ($row['source_label'] ?? ''));

                            return View::escape($source !== '' ? OrderUiText::shown($source) : '—');
                        },
                    ],
                    [
                        'key' => 'valuation_label',
                        'label' => OrderUiText::shown('Bewertung'),
                        'cell' => static function (array $row): string {
                            $valuation = trim((string) ($row['valuation_label'] ?? ''));

                            return View::escape(OrderUiText::shown($valuation !== '' ? $valuation : OrderJobMaterialService::NOT_RECORDED));
                        },
                    ],
                ],
                $orderJobMaterialRows,
                null,
                OrderUiText::shown('Noch kein Material an diesem Auftrag.'),
                false
            )->render();
          ?>
          <?php if ($orderJobMaterialArticles === []) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Kein Artikel gefunden. Material lässt sich erst zuordnen, wenn ein Artikel vorhanden ist.') ?></p>
          <?php else : ?>
            <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
              <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
              <input type="hidden" name="id" value="<?= $jobId ?>">
              <input type="hidden" name="order_job_material_save" value="1">
              <div class="dg-form-grid">
                <label class="dg-field dg-field--wide">
                  <span><?= OrderUiText::e('Artikel') ?></span>
                  <select name="article_id" required>
                    <option value=""><?= OrderUiText::e('Bitte wählen') ?></option>
                    <?php foreach ($orderJobMaterialArticles as $article) : ?>
                      <option value="<?= (int) ($article['id'] ?? 0) ?>"><?= View::escape((string) ($article['label'] ?? '')) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'article_id';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field">
                  <span><?= OrderUiText::e('Menge') ?></span>
                  <input class="dg-input--sm" type="text" name="quantity" inputmode="decimal" required>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'quantity';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field">
                  <span><?= OrderUiText::e('Quelle') ?></span>
                  <select name="source" required>
                    <option value="manual"><?= OrderUiText::e('Manuell') ?></option>
                    <option value="stock"><?= OrderUiText::e('Lager') ?></option>
                  </select>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'source';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field dg-field--wide">
                  <span><?= OrderUiText::e('Lagerbewegung') ?></span>
                  <select name="stock_movement_id">
                    <option value="0"><?= OrderUiText::e('Kein Bezug') ?></option>
                    <?php foreach ($orderJobMaterialMovements as $movement) : ?>
                      <option value="<?= (int) ($movement['id'] ?? 0) ?>"><?= View::escape((string) ($movement['label'] ?? '')) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'stock_movement_id';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <p class="dg-field-hint"><?= OrderUiText::e('Der Bezug ist optional und nur bei Quelle Lager. Er ändert den Bestand nicht.') ?></p>
              <div class="dg-form-actions">
                <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Material speichern') ?></button>
              </div>
            </form>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($showEquipment) : ?>
        <section class="dg-panel">
          <h2 class="dg-subsection-title"><?= OrderUiText::e('Einsatzmittel') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Fahrzeug, Gerät und Sonstiges kommen aus dem Team-Inventar. Die Zuordnung bucht nicht und ändert keinen Bestand.') ?></p>
          <?php
            $equipmentJobId = $jobId;
            CrmDataTable::make(
                [
                    [
                        'key' => 'label',
                        'label' => OrderUiText::shown('Mittel'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['label'] ?? ''));

                            return View::escape($label !== '' ? $label : '—');
                        },
                    ],
                    [
                        'key' => 'start_date',
                        'label' => OrderUiText::shown('Beginn'),
                        'cell' => static function (array $row) use ($fmtDate): string {
                            return View::escape($fmtDate((string) ($row['start_date'] ?? '')));
                        },
                    ],
                    [
                        'key' => 'end_date',
                        'label' => OrderUiText::shown('Ende'),
                        'cell' => static function (array $row) use ($fmtDate): string {
                            $end = trim((string) ($row['end_date'] ?? ''));

                            return View::escape($end !== '' ? $fmtDate($end) : OrderUiText::shown('zugeordnet'));
                        },
                    ],
                    [
                        'key' => 'note',
                        'label' => OrderUiText::shown('Notiz'),
                        'cell' => static function (array $row): string {
                            $note = trim((string) ($row['note'] ?? ''));
                            $hint = trim((string) ($row['overlap_hint'] ?? ''));
                            $text = $note !== '' ? $note : '—';
                            if ($hint !== '') {
                                $text .= ' · ' . OrderUiText::message($hint);
                            }

                            return View::escape($text);
                        },
                    ],
                ],
                $orderJobEquipmentRows,
                null,
                OrderUiText::shown('Noch kein Einsatzmittel an diesem Auftrag.'),
                false,
                static function (array $row) use ($equipmentJobId): string {
                    if (empty($row['open'])) {
                        return '<span class="dg-muted">' . OrderUiText::e('Freigegeben') . '</span>';
                    }

                    return '<form class="dg-form" method="post" action="/app?page=auftrag&amp;id=' . $equipmentJobId . '">'
                        . '<input type="hidden" name="_csrf" value="' . View::escape(Csrf::token()) . '">'
                        . '<input type="hidden" name="id" value="' . $equipmentJobId . '">'
                        . '<input type="hidden" name="equipment_id" value="' . (int) ($row['id'] ?? 0) . '">'
                        . '<input type="hidden" name="order_job_equipment_release" value="1">'
                        . '<button type="submit" class="dg-button dg-button--small">' . OrderUiText::e('Freigeben') . '</button>'
                        . '</form>';
                }
            )->render();
          ?>
          <?php if ($orderJobEquipmentOptions === []) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Kein Mittel im Team-Inventar gefunden. Einsatzmittel lassen sich erst zuordnen, wenn ein Team ein Fahrzeug, Gerät oder Sonstiges hat.') ?></p>
          <?php else : ?>
            <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
              <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
              <input type="hidden" name="id" value="<?= $jobId ?>">
              <input type="hidden" name="order_job_equipment_save" value="1">
              <div class="dg-form-grid">
                <label class="dg-field dg-field--wide">
                  <span><?= OrderUiText::e('Mittel') ?></span>
                  <select name="team_asset_id" required>
                    <option value=""><?= OrderUiText::e('Bitte wählen') ?></option>
                    <?php foreach ($orderJobEquipmentOptions as $option) : ?>
                      <option value="<?= (int) ($option['id'] ?? 0) ?>"><?= View::escape((string) ($option['label'] ?? '')) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'team_asset_id';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field">
                  <span><?= OrderUiText::e('Beginn') ?></span>
                  <input type="date" name="start_date" value="<?= View::escape(date('Y-m-d')) ?>" required>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'start_date';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field">
                  <span><?= OrderUiText::e('Ende') ?></span>
                  <input type="date" name="end_date" value="">
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'end_date';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field dg-field--wide">
                  <span><?= OrderUiText::e('Notiz') ?></span>
                  <input type="text" name="note" maxlength="500">
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'note';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <p class="dg-field-hint"><?= OrderUiText::e('Das Ende bleibt leer, solange das Mittel zugeordnet ist. Freigeben setzt das Ende. Die Zeile bleibt lesbar.') ?></p>
              <div class="dg-form-actions">
                <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Einsatzmittel speichern') ?></button>
              </div>
            </form>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($showAcceptance) : ?>
        <?php
          $acceptancePhotoAccept = OrderJobAcceptancePhotoStorage::acceptAttribute();
          $acceptanceFileAccept = OrderJobAcceptanceFileStorage::acceptAttribute();
          $jobPhotoAccept = OrderJobPhotoStorage::acceptAttribute();
          $acceptancePhotoActions = static function (array $row) use ($jobId): string {
              $photos = is_array($row['photos'] ?? null) ? $row['photos'] : [];
              $files = is_array($row['files'] ?? null) ? $row['files'] : [];
              $html = '';
              foreach ($photos as $photo) {
                  if (!is_array($photo)) {
                      continue;
                  }
                  $photoId = (int) ($photo['id'] ?? 0);
                  if ($photoId < 1) {
                      continue;
                  }
                  $name = trim((string) ($photo['original_name'] ?? ''));
                  $label = $name !== '' ? $name : OrderUiText::shown('Foto');
                  $html .= CrmDataTable::actionButton(
                      $label,
                      '/app?page=auftrag&id=' . $jobId . '&download_acceptance_photo=' . $photoId
                  );
              }
              foreach ($files as $fileRow) {
                  if (!is_array($fileRow)) {
                      continue;
                  }
                  $fileId = (int) ($fileRow['id'] ?? 0);
                  if ($fileId < 1) {
                      continue;
                  }
                  $name = trim((string) ($fileRow['original_name'] ?? ''));
                  $label = $name !== '' ? $name : OrderUiText::shown('Datei');
                  $html .= CrmDataTable::actionButton(
                      $label,
                      '/app?page=auftrag&id=' . $jobId . '&download_acceptance_file=' . $fileId
                  );
              }
              $signatures = is_array($row['signatures'] ?? null) ? $row['signatures'] : [];
              foreach ($signatures as $signatureRow) {
                  if (!is_array($signatureRow)) {
                      continue;
                  }
                  $signatureId = (int) ($signatureRow['id'] ?? 0);
                  if ($signatureId < 1) {
                      continue;
                  }
                  $person = trim((string) ($signatureRow['signer_name'] ?? ''));
                  $label = $person !== '' ? $person : OrderUiText::shown('Unterschrift');
                  $html .= CrmDataTable::actionButton(
                      $label,
                      '/app?page=auftrag&id=' . $jobId . '&download_acceptance_signature=' . $signatureId
                  );
              }

              if ($html !== '') {
                  return $html;
              }
              if (!empty($row['requires_signature'])) {
                  return '<span class="dg-muted">' . OrderUiText::e('Keine Unterschrift') . '</span>';
              }
              if (!empty($row['requires_file'])) {
                  return '<span class="dg-muted">' . OrderUiText::e('Keine Datei') . '</span>';
              }
              if (!empty($row['requires_photo'])) {
                  return '<span class="dg-muted">' . OrderUiText::e('Kein Foto') . '</span>';
              }

              return '<span class="dg-muted">' . OrderUiText::e('Kein Nachweis') . '</span>';
          };
          $acceptanceColumns = [
              [
                  'key' => 'label',
                  'label' => OrderUiText::shown('Bezeichnung'),
                  'cell' => static function (array $row): string {
                      $label = trim((string) ($row['label'] ?? ''));

                      return View::escape($label !== '' ? $label : '—');
                  },
              ],
              [
                  'key' => 'kind_label',
                  'label' => OrderUiText::shown('Art'),
                  'cell' => static function (array $row): string {
                      $kind = trim((string) ($row['kind_label'] ?? ''));
                      $proof = trim((string) ($row['proof_kind_label'] ?? ''));
                      $text = $kind;
                      if ($proof !== '') {
                          $text = $text !== '' ? $text . ' · ' . $proof : $proof;
                      }
                      if (!empty($row['requires_photo']) && (string) ($row['proof_kind'] ?? '') !== 'photo') {
                          $text .= ' · ' . OrderUiText::shown('Foto als Nachweis');
                      }
                      if (!empty($row['requires_signature'])) {
                          $text .= ' · ' . OrderUiText::shown('Unterschrift');
                      }

                      return View::escape($text !== '' ? OrderUiText::shown($text) : '—');
                  },
              ],
              [
                  'key' => 'status_label',
                  'label' => OrderUiText::shown('Stand'),
                  'cell' => static function (array $row): string {
                      $status = trim((string) ($row['status_label'] ?? ''));

                      return View::escape($status !== '' ? OrderUiText::shown($status) : '—');
                  },
              ],
          ];
        ?>
        <section class="dg-panel">
          <h2 class="dg-subsection-title"><?= OrderUiText::e('Abnahme') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Kriterien dieses Durchgangs. Pflicht kommt aus den Einstellungen und bleibt am Durchgang. Zusatz gilt nur hier. Ein Foto kann frei am Auftrag liegen. Bestätigung ohne Foto ist erlaubt, außer das Kriterium verlangt Foto oder Datei. Die Kundenunterschrift am Auftrag und die Unterschrift am Kriterium bleiben getrennt. Die Abnahme bucht nicht.') ?></p>
          <h3 class="dg-subsection-title"><?= OrderUiText::e('Fotos am Auftrag') ?></h3>
          <p class="dg-field-hint"><?= OrderUiText::e('Freies Foto am Auftrag, ohne an einem Kriterium zu hängen. JPEG, PNG oder WebP, höchstens 25 MB. Frühere Fotos bleiben lesbar.') ?></p>
          <?php if ($orderJobPhotos === []) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Noch kein freies Foto am Auftrag.') ?></p>
          <?php else : ?>
            <div class="dg-btn-row">
              <?php foreach ($orderJobPhotos as $jobPhoto) : ?>
                <?php
                  if (!is_array($jobPhoto)) {
                      continue;
                  }
                  $jobPhotoId = (int) ($jobPhoto['id'] ?? 0);
                  if ($jobPhotoId < 1) {
                      continue;
                  }
                  $jobPhotoName = trim((string) ($jobPhoto['original_name'] ?? ''));
                  $jobPhotoLabel = $jobPhotoName !== '' ? $jobPhotoName : OrderUiText::shown('Foto');
                ?>
                <a class="dg-button dg-button--small" href="<?= View::escape('/app?page=auftrag&id=' . $jobId . '&download_job_photo=' . $jobPhotoId) ?>"><?= View::escape($jobPhotoLabel) ?></a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>" enctype="multipart/form-data">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= $jobId ?>">
            <input type="hidden" name="order_job_photo_save" value="1">
            <div class="dg-form-grid">
              <label class="dg-field dg-field--wide">
                <span><?= OrderUiText::e('Foto am Auftrag') ?></span>
                <input type="file" name="job_photo" accept="<?= View::escape($jobPhotoAccept) ?>" required>
              </label>
              <?php
              $helpFieldPage = 'auftrag';
              $helpFieldTab = '';
              $helpFieldName = 'job_photo';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Foto am Auftrag speichern') ?></button>
            </div>
          </form>
          <h3 class="dg-subsection-title"><?= OrderUiText::e('Kundenunterschrift am Auftrag') ?></h3>
          <p class="dg-field-hint"><?= OrderUiText::e('Die Unterschrift am Ende des Auftrags bleibt getrennt von der Unterschrift an einem Kriterium. Sie wird als Bild gespeichert, mit Person soweit bekannt und Zeitpunkt.') ?></p>
          <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= $jobId ?>">
            <input type="hidden" name="order_job_signature_required_save" value="1">
            <div class="dg-form-grid">
              <label class="dg-field dg-field--checkbox dg-field--wide">
                <span>
                  <input type="checkbox" name="requires_customer_signature" value="1"<?= $orderJobRequiresCustomerSignature ? ' checked' : '' ?>>
                  <?= OrderUiText::e('Kundenunterschrift am Ende verlangen') ?>
                </span>
              </label>
              <?php
              $helpFieldPage = 'auftrag';
              $helpFieldTab = '';
              $helpFieldName = 'requires_customer_signature';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Unterschriftspflicht speichern') ?></button>
            </div>
          </form>
          <?php if ($orderJobSignatures === []) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Noch keine Kundenunterschrift am Auftrag.') ?></p>
          <?php else : ?>
            <div class="dg-stack">
              <?php foreach ($orderJobSignatures as $jobSignature) : ?>
                <?php
                  if (!is_array($jobSignature)) {
                      continue;
                  }
                  $jobSignatureId = (int) ($jobSignature['id'] ?? 0);
                  if ($jobSignatureId < 1) {
                      continue;
                  }
                  $jobSigner = trim((string) ($jobSignature['signer_name'] ?? ''));
                  $jobSignedAt = trim((string) ($jobSignature['signed_at'] ?? ''));
                  $jobSignatureLabel = $jobSigner !== '' ? $jobSigner : OrderUiText::shown('Unterschrift');
                ?>
                <p>
                  <a class="dg-button dg-button--small" href="<?= View::escape('/app?page=auftrag&id=' . $jobId . '&download_job_signature=' . $jobSignatureId) ?>"><?= View::escape($jobSignatureLabel) ?></a>
                  <?php if ($jobSignedAt !== '') : ?>
                    <span class="dg-muted"><?= View::escape($fmtDateTime($jobSignedAt)) ?></span>
                  <?php endif; ?>
                </p>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <form
            class="dg-form"
            method="post"
            action="/app?page=auftrag&amp;id=<?= $jobId ?>"
            data-signature-canvas-form
            data-draw-first="<?= OrderUiText::e('Bitte zuerst eine Unterschrift zeichnen.') ?>"
          >
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= $jobId ?>">
            <input type="hidden" name="order_job_signature_save" value="1">
            <input type="hidden" name="signature_png" value="">
            <div class="dg-form-grid">
              <label class="dg-field dg-field--wide">
                <span><?= OrderUiText::e('Person') ?></span>
                <input type="text" name="job_signer_name" maxlength="120">
              </label>
              <?php
              $helpFieldPage = 'auftrag';
              $helpFieldTab = '';
              $helpFieldName = 'job_signer_name';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-signature-pad__wrap" data-signature-pad>
              <canvas
                class="dg-signature-pad"
                data-signature-canvas
                width="560"
                height="160"
                aria-label="<?= OrderUiText::e('Kundenunterschrift am Auftrag zeichnen') ?>"
              ></canvas>
              <div class="dg-btn-row dg-mt-3">
                <button type="button" class="dg-button" data-signature-clear><?= OrderUiText::e('Zeichenfläche leeren') ?></button>
              </div>
            </div>
            <p class="dg-field-hint"><?= OrderUiText::e('Mit Maus oder Finger zeichnen. Ohne diese Unterschrift bleibt der Abschluss gesperrt, wenn der Auftrag sie verlangt. Abbruch bleibt möglich.') ?></p>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Unterschrift am Auftrag speichern') ?></button>
            </div>
          </form>
          <?php if ($orderJobAcceptanceCurrent === null) : ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Für diesen Auftrag ist noch kein Durchgang angelegt.') ?></p>
          <?php else : ?>
            <?php
              $acceptanceCurrentItems = is_array($orderJobAcceptanceCurrent['items'] ?? null)
                  ? $orderJobAcceptanceCurrent['items']
                  : [];
              $acceptanceCurrentStatus = trim((string) ($orderJobAcceptanceCurrent['status_label'] ?? ''));
              $acceptanceCurrentStarted = trim((string) ($orderJobAcceptanceCurrent['started_at'] ?? ''));
            ?>
            <p class="dg-field-hint"><?= OrderUiText::e('Aktueller Durchgang:') ?> <?= View::escape($acceptanceCurrentStatus !== '' ? OrderUiText::shown($acceptanceCurrentStatus) : '—') ?><?php if ($acceptanceCurrentStarted !== '') : ?> · <?= OrderUiText::e('Beginn') ?> <?= View::escape($fmtDateTime($acceptanceCurrentStarted)) ?><?php endif; ?></p>
            <?php
              CrmDataTable::make(
                  $acceptanceColumns,
                  $acceptanceCurrentItems,
                  null,
                  OrderUiText::shown('Noch kein Kriterium in diesem Durchgang.'),
                  false,
                  $acceptancePhotoActions
              )->render();
            ?>
            <?php foreach ($acceptanceCurrentItems as $acceptanceItem) : ?>
              <?php
                if (!is_array($acceptanceItem)) {
                    continue;
                }
                $acceptanceItemId = (int) ($acceptanceItem['id'] ?? 0);
                if ($acceptanceItemId < 1) {
                    continue;
                }
                $acceptanceItemLabel = trim((string) ($acceptanceItem['label'] ?? ''));
                $acceptanceItemFulfilled = !empty($acceptanceItem['is_fulfilled']);
                $acceptanceItemNeedsPhoto = !empty($acceptanceItem['requires_photo']);
                $acceptanceItemNeedsFile = !empty($acceptanceItem['requires_file']);
                $acceptanceItemNeedsSignature = !empty($acceptanceItem['requires_signature']);
                $acceptanceItemTitle = $acceptanceItemLabel !== '' ? $acceptanceItemLabel : OrderUiText::shown('Kriterium');
              ?>
              <?php if ($acceptanceItemFulfilled) : ?>
                <?php if ($acceptanceItemNeedsPhoto || (int) ($acceptanceItem['photo_count'] ?? 0) > 0) : ?>
                <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>" enctype="multipart/form-data">
                  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                  <input type="hidden" name="id" value="<?= $jobId ?>">
                  <input type="hidden" name="acceptance_item_id" value="<?= $acceptanceItemId ?>">
                  <input type="hidden" name="order_job_acceptance_photo_save" value="1">
                  <div class="dg-form-grid">
                    <label class="dg-field dg-field--wide">
                      <span><?= OrderUiText::e('Weiteres Foto') ?> · <?= View::escape($acceptanceItemTitle) ?></span>
                      <input type="file" name="acceptance_photo" accept="<?= View::escape($acceptancePhotoAccept) ?>" required>
                    </label>
                    <?php
                    $helpFieldPage = 'auftrag';
                    $helpFieldTab = '';
                    $helpFieldName = 'acceptance_photo';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                  <p class="dg-field-hint"><?= OrderUiText::e('JPEG, PNG oder WebP, höchstens 25 MB. Frühere Fotos bleiben lesbar.') ?></p>
                  <div class="dg-form-actions">
                    <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Foto anhängen') ?></button>
                  </div>
                </form>
                <?php endif; ?>
                <?php if ($acceptanceItemNeedsFile) : ?>
                <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>" enctype="multipart/form-data">
                  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                  <input type="hidden" name="id" value="<?= $jobId ?>">
                  <input type="hidden" name="acceptance_item_id" value="<?= $acceptanceItemId ?>">
                  <input type="hidden" name="order_job_acceptance_file_save" value="1">
                  <div class="dg-form-grid">
                    <label class="dg-field dg-field--wide">
                      <span><?= OrderUiText::e('Weitere Datei') ?> · <?= View::escape($acceptanceItemTitle) ?></span>
                      <input type="file" name="acceptance_file" accept="<?= View::escape($acceptanceFileAccept) ?>" required>
                    </label>
                    <?php
                    $helpFieldPage = 'auftrag';
                    $helpFieldTab = '';
                    $helpFieldName = 'acceptance_file';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                  <p class="dg-field-hint"><?= OrderUiText::e('JPEG, PNG, WebP oder PDF, höchstens 25 MB. Frühere Dateien bleiben lesbar.') ?></p>
                  <div class="dg-form-actions">
                    <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Datei anhängen') ?></button>
                  </div>
                </form>
                <?php endif; ?>
              <?php else : ?>
                <form
                  class="dg-form"
                  method="post"
                  action="/app?page=auftrag&amp;id=<?= $jobId ?>"
                  enctype="multipart/form-data"
                  <?php if ($acceptanceItemNeedsSignature) : ?>
                  data-signature-canvas-form
                  data-draw-first="<?= OrderUiText::e('Bitte zuerst eine Unterschrift zeichnen.') ?>"
                  <?php endif; ?>
                >
                  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                  <input type="hidden" name="id" value="<?= $jobId ?>">
                  <input type="hidden" name="acceptance_item_id" value="<?= $acceptanceItemId ?>">
                  <input type="hidden" name="order_job_acceptance_fulfill" value="1">
                  <?php if ($acceptanceItemNeedsSignature) : ?>
                  <input type="hidden" name="signature_png" value="">
                  <?php endif; ?>
                  <?php if ($acceptanceItemNeedsFile) : ?>
                  <div class="dg-form-grid">
                    <label class="dg-field dg-field--wide">
                      <span><?= OrderUiText::e('Datei zur Erfüllung') ?> · <?= View::escape($acceptanceItemTitle) ?></span>
                      <input type="file" name="acceptance_file" accept="<?= View::escape($acceptanceFileAccept) ?>" required>
                    </label>
                    <?php
                    $helpFieldPage = 'auftrag';
                    $helpFieldTab = '';
                    $helpFieldName = 'acceptance_file';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                  <p class="dg-field-hint"><?= OrderUiText::e('JPEG, PNG, WebP oder PDF, höchstens 25 MB. Ohne Datei bleibt das Kriterium offen.') ?></p>
                  <?php endif; ?>
                  <?php if ($acceptanceItemNeedsPhoto) : ?>
                  <div class="dg-form-grid">
                    <label class="dg-field dg-field--wide">
                      <span><?= OrderUiText::e('Foto zur Erfüllung') ?> · <?= View::escape($acceptanceItemTitle) ?></span>
                      <input type="file" name="acceptance_photo" accept="<?= View::escape($acceptancePhotoAccept) ?>" required>
                    </label>
                    <?php
                    $helpFieldPage = 'auftrag';
                    $helpFieldTab = '';
                    $helpFieldName = 'acceptance_photo';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                  <p class="dg-field-hint"><?= OrderUiText::e('JPEG, PNG oder WebP, höchstens 25 MB. Ohne Foto bleibt das Kriterium offen.') ?></p>
                  <?php endif; ?>
                  <?php if ($acceptanceItemNeedsSignature) : ?>
                  <div class="dg-form-grid">
                    <label class="dg-field dg-field--wide">
                      <span><?= OrderUiText::e('Person') ?> · <?= View::escape($acceptanceItemTitle) ?></span>
                      <input type="text" name="acceptance_signer_name" maxlength="120">
                    </label>
                    <?php
                    $helpFieldPage = 'auftrag';
                    $helpFieldTab = '';
                    $helpFieldName = 'acceptance_signer_name';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                  <div class="dg-signature-pad__wrap" data-signature-pad>
                    <canvas
                      class="dg-signature-pad"
                      data-signature-canvas
                      width="560"
                      height="160"
                      aria-label="<?= OrderUiText::e('Unterschrift am Kriterium zeichnen') ?>"
                    ></canvas>
                    <div class="dg-btn-row dg-mt-3">
                      <button type="button" class="dg-button" data-signature-clear><?= OrderUiText::e('Zeichenfläche leeren') ?></button>
                    </div>
                  </div>
                  <p class="dg-field-hint"><?= OrderUiText::e('Ohne diese Unterschrift bleibt das Kriterium offen.') ?> · <?= View::escape($acceptanceItemTitle) ?></p>
                  <?php endif; ?>
                  <?php if (!$acceptanceItemNeedsPhoto && !$acceptanceItemNeedsFile && !$acceptanceItemNeedsSignature) : ?>
                  <p class="dg-field-hint"><?= OrderUiText::e('Bestätigung ohne Foto.') ?> · <?= View::escape($acceptanceItemTitle) ?></p>
                  <?php endif; ?>
                  <div class="dg-form-actions">
                    <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e($acceptanceItemNeedsSignature ? 'Mit Unterschrift erfüllen' : ($acceptanceItemNeedsPhoto ? 'Mit Foto erfüllen' : ($acceptanceItemNeedsFile ? 'Mit Datei erfüllen' : 'Bestätigen'))) ?></button>
                  </div>
                </form>
              <?php endif; ?>
            <?php endforeach; ?>
            <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
              <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
              <input type="hidden" name="id" value="<?= $jobId ?>">
              <input type="hidden" name="order_job_acceptance_save" value="1">
              <div class="dg-form-grid">
                <label class="dg-field dg-field--wide">
                  <span><?= OrderUiText::e('Zusatzkriterium') ?></span>
                  <input type="text" name="acceptance_item_label" maxlength="120" required>
                </label>
                <?php
                $helpFieldPage = 'auftrag';
                $helpFieldTab = '';
                $helpFieldName = 'acceptance_item_label';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <p class="dg-field-hint"><?= OrderUiText::e('Das Zusatzkriterium lässt sich ergänzen, solange dieser Durchgang der aktuelle ist. Ein Pflichtkriterium lässt sich am Vorgang nicht entfernen.') ?></p>
              <div class="dg-form-actions">
                <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Zusatzkriterium speichern') ?></button>
              </div>
            </form>
          <?php endif; ?>
          <?php if ($orderJobAcceptanceEarlier !== []) : ?>
            <h3 class="dg-subsection-title"><?= OrderUiText::e('Frühere Durchgänge') ?></h3>
            <p class="dg-field-hint"><?= OrderUiText::e('Frühere Durchgänge bleiben lesbar und lassen sich nicht mehr ändern.') ?></p>
            <?php foreach ($orderJobAcceptanceEarlier as $earlierPassage) : ?>
              <?php
                if (!is_array($earlierPassage)) {
                    continue;
                }
                $earlierItems = is_array($earlierPassage['items'] ?? null) ? $earlierPassage['items'] : [];
                $earlierStatus = trim((string) ($earlierPassage['status_label'] ?? ''));
                $earlierStarted = trim((string) ($earlierPassage['started_at'] ?? ''));
                $earlierEnded = trim((string) ($earlierPassage['ended_at'] ?? ''));
              ?>
              <p class="dg-field-hint"><?= View::escape($earlierStatus !== '' ? OrderUiText::shown($earlierStatus) : '—') ?><?php if ($earlierStarted !== '') : ?> · <?= OrderUiText::e('Beginn') ?> <?= View::escape($fmtDateTime($earlierStarted)) ?><?php endif; ?><?php if ($earlierEnded !== '') : ?> · <?= OrderUiText::e('Ende') ?> <?= View::escape($fmtDateTime($earlierEnded)) ?><?php endif; ?></p>
              <?php
                CrmDataTable::make(
                    $acceptanceColumns,
                    $earlierItems,
                    null,
                    OrderUiText::shown('In diesem Durchgang kein Kriterium.'),
                    false,
                    $acceptancePhotoActions
                )->render();
              ?>
            <?php endforeach; ?>
          <?php endif; ?>
          <script src="<?= View::escape(Asset::url('/assets/js/contact-signature-canvas.js')) ?>" defer></script>
        </section>
      <?php endif; ?>

      <?php if ($showMilestones) : ?>
        <?php
          $milestonePartial = is_array($orderJobMilestoneBilling['partial'] ?? null) ? $orderJobMilestoneBilling['partial'] : [];
          $milestoneFinal = is_array($orderJobMilestoneBilling['final'] ?? null) ? $orderJobMilestoneBilling['final'] : [];
          $milestoneBillingRows = [];
          foreach ([$milestonePartial, $milestoneFinal] as $billingGroup) {
              $groupVouchers = is_array($billingGroup['vouchers'] ?? null) ? $billingGroup['vouchers'] : [];
              foreach ($groupVouchers as $billingVoucher) {
                  if (is_array($billingVoucher)) {
                      $milestoneBillingRows[] = $billingVoucher;
                  }
              }
          }
          $milestoneJobId = $jobId;
        ?>
        <section class="dg-panel" id="meilensteine">
          <h2 class="dg-subsection-title"><?= OrderUiText::e('Meilensteine') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Benannte Leistungsstände. Die Anzeige zeigt, ob Abschlag oder Schlussrechnung in der Kette liegt. Es entsteht kein neuer Beleg.') ?></p>
          <dl class="dg-dl">
            <dt><?= OrderUiText::e('Abschlagsrechnung') ?></dt>
            <dd><?= View::escape(OrderUiText::shown((string) ($milestonePartial['label'] ?? 'nicht vorhanden'))) ?></dd>
            <dt><?= OrderUiText::e('Schlussrechnung') ?></dt>
            <dd><?= View::escape(OrderUiText::shown((string) ($milestoneFinal['label'] ?? 'nicht vorhanden'))) ?></dd>
          </dl>
          <?php if ($milestoneBillingRows !== []) : ?>
            <?php
              CrmDataTable::make(
                  [
                      [
                          'key' => 'kind_label',
                          'label' => OrderUiText::shown('Beleg'),
                          'cell' => static function (array $doc): string {
                              $kindLabel = trim((string) ($doc['kind_label'] ?? ''));

                              return View::escape($kindLabel !== '' ? OrderUiText::shown($kindLabel) : OrderUiText::shown('Beleg'));
                          },
                      ],
                      [
                          'key' => 'number',
                          'label' => OrderUiText::shown('Nummer'),
                          'cell' => static function (array $doc): string {
                              $docNumber = trim((string) ($doc['number'] ?? ''));

                              return View::escape($docNumber !== '' ? $docNumber : '—');
                          },
                      ],
                      [
                          'key' => 'status_label',
                          'label' => OrderUiText::shown('Belegstatus'),
                          'cell' => static function (array $doc): string {
                              $docStatus = trim((string) ($doc['status_label'] ?? ''));

                              return View::escape($docStatus !== '' ? OrderUiText::shown($docStatus) : '—');
                          },
                      ],
                  ],
                  $milestoneBillingRows,
                  null,
                  OrderUiText::shown('Kein Abschlag und keine Schlussrechnung in der Kette.'),
                  false,
                  static function (array $doc) use ($canOpenVoucher): string {
                      $voucherId = (int) ($doc['id'] ?? 0);
                      if (!$canOpenVoucher || $voucherId < 1) {
                          return '—';
                      }

                      return CrmDataTable::actionButton(
                          OrderUiText::shown('Beleg öffnen'),
                          '/app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId
                      );
                  }
              )->render();
            ?>
          <?php endif; ?>
          <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'label',
                        'label' => OrderUiText::shown('Bezeichnung'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['label'] ?? ''));
                            $id = (int) ($row['id'] ?? 0);
                            $text = View::escape($label !== '' ? $label : '—');
                            if ($id < 1) {
                                return $text;
                            }

                            return '<span id="meilenstein-' . $id . '">' . $text . '</span>';
                        },
                    ],
                    [
                        'key' => 'reached_label',
                        'label' => OrderUiText::shown('Stand'),
                        'cell' => static function (array $row): string {
                            return View::escape(OrderUiText::shown((string) ($row['reached_label'] ?? 'offen')));
                        },
                    ],
                    [
                        'key' => 'reached_at',
                        'label' => OrderUiText::shown('Zeitpunkt'),
                        'cell' => static function (array $row) use ($fmtDateTime): string {
                            $reachedAt = trim((string) ($row['reached_at'] ?? ''));

                            return View::escape($reachedAt !== '' ? $fmtDateTime($reachedAt) : '—');
                        },
                    ],
                ],
                $orderJobMilestoneRows,
                null,
                OrderUiText::shown('Noch kein Meilenstein an diesem Auftrag.'),
                false,
                static function (array $row) use ($milestoneJobId): string {
                    if (!empty($row['is_reached'])) {
                        return '<span class="dg-muted">' . OrderUiText::e('Erreicht') . '</span>';
                    }

                    return '<form class="dg-form" method="post" action="/app?page=auftrag&amp;id=' . $milestoneJobId . '">'
                        . '<input type="hidden" name="_csrf" value="' . View::escape(Csrf::token()) . '">'
                        . '<input type="hidden" name="id" value="' . $milestoneJobId . '">'
                        . '<input type="hidden" name="milestone_id" value="' . (int) ($row['id'] ?? 0) . '">'
                        . '<input type="hidden" name="order_job_milestone_reach" value="1">'
                        . '<button type="submit" class="dg-button dg-button--small">' . OrderUiText::e('Erreicht') . '</button>'
                        . '</form>';
                }
            )->render();
          ?>
          <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= $jobId ?>">
            <input type="hidden" name="order_job_milestone_save" value="1">
            <div class="dg-form-grid">
              <label class="dg-field dg-field--wide">
                <span><?= OrderUiText::e('Bezeichnung') ?></span>
                <input type="text" name="milestone_label" maxlength="120" required>
              </label>
              <?php
              $helpFieldPage = 'auftrag';
              $helpFieldTab = '';
              $helpFieldName = 'milestone_label';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <p class="dg-field-hint"><?= OrderUiText::e('Der Meilenstein bleibt am Auftrag und legt keinen Beleg an.') ?></p>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Meilenstein speichern') ?></button>
            </div>
          </form>
        </section>
      <?php endif; ?>

      <?php if ($showCustomerStatus) : ?>
        <?php $customerTokenJobId = $jobId; ?>
        <section class="dg-panel">
          <h2 class="dg-subsection-title"><?= OrderUiText::e('Kundenstand') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Der Schlüssel gilt bis zum Ende des gewählten Tages. Er wird nur einmal angezeigt. Widerruf beendet ihn sofort. Der Link zeigt dem Kunden nur Bezeichnung, Stand und Termin.') ?></p>
          <?php if ($customerTokenOnce !== '') : ?>
            <div class="dg-panel dg-panel--notice">
              <p><?= OrderUiText::e('Schlüssel, nur dieses eine Mal:') ?></p>
              <p class="dg-readonly"><?= View::escape($customerTokenOnce) ?></p>
              <p><?= OrderUiText::e('Link für den Kunden:') ?></p>
              <p class="dg-readonly"><?= View::escape(OrderJobCustomerStatusService::publicUrl($customerTokenOnce)) ?></p>
              <p class="dg-field-hint"><?= OrderUiText::e('Danach ist der Schlüssel nicht mehr lesbar. Bei Verlust einen neuen anlegen und den alten widerrufen.') ?></p>
            </div>
          <?php endif; ?>
          <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'expires_date',
                        'label' => OrderUiText::shown('Ablauf'),
                        'cell' => static function (array $row) use ($fmtDate): string {
                            $expires = trim((string) ($row['expires_date'] ?? ''));

                            return View::escape($expires !== '' ? $fmtDate($expires) : '—');
                        },
                    ],
                    [
                        'key' => 'status_label',
                        'label' => OrderUiText::shown('Stand'),
                        'cell' => static function (array $row): string {
                            return View::escape(OrderUiText::shown((string) ($row['status_label'] ?? '—')));
                        },
                    ],
                    [
                        'key' => 'created_at',
                        'label' => OrderUiText::shown('Angelegt'),
                        'cell' => static function (array $row) use ($fmtDateTime): string {
                            $created = trim((string) ($row['created_at'] ?? ''));

                            return View::escape($created !== '' ? $fmtDateTime($created) : '—');
                        },
                    ],
                ],
                $orderJobCustomerTokenRows,
                null,
                OrderUiText::shown('Noch kein Schlüssel an diesem Auftrag.'),
                false,
                static function (array $row) use ($customerTokenJobId): string {
                    if (empty($row['can_revoke'])) {
                        return '<span class="dg-muted">' . OrderUiText::e('Widerrufen') . '</span>';
                    }

                    return '<form class="dg-form" method="post" action="/app?page=auftrag&amp;id=' . $customerTokenJobId . '">'
                        . '<input type="hidden" name="_csrf" value="' . View::escape(Csrf::token()) . '">'
                        . '<input type="hidden" name="id" value="' . $customerTokenJobId . '">'
                        . '<input type="hidden" name="customer_token_id" value="' . (int) ($row['id'] ?? 0) . '">'
                        . '<input type="hidden" name="order_job_customer_token_revoke" value="1">'
                        . '<button type="submit" class="dg-button dg-button--small">' . OrderUiText::e('Widerrufen') . '</button>'
                        . '</form>';
                }
            )->render();
          ?>
          <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= $jobId ?>">
            <input type="hidden" name="order_job_customer_token_save" value="1">
            <div class="dg-form-grid">
              <label class="dg-field">
                <span><?= OrderUiText::e('Ablaufdatum') ?></span>
                <input type="date" name="customer_token_expires" value="<?= View::escape($customerTokenDefaultExpiry) ?>" required>
              </label>
              <?php
              $helpFieldPage = 'auftrag';
              $helpFieldTab = '';
              $helpFieldName = 'customer_token_expires';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <p class="dg-field-hint"><?= OrderUiText::e('Der Schlüssel bleibt am Auftrag. Gespeichert wird nur die Prüfsumme.') ?></p>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Schlüssel anlegen') ?></button>
            </div>
          </form>
        </section>
      <?php endif; ?>

      <?php if ($showProduction || $showRecipeSnapshots || $showProductionLines) : ?>
        <?php $productionCanOpen = $orderJobCanOpenMachines; ?>
        <section class="dg-panel">
          <?php if ($showProduction) : ?>
          <h2 class="dg-subsection-title"><?= OrderUiText::e('Arbeitsplatz') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Arbeitsplatz und Belegung kommen aus der Maschinenplanung. Die Planung bleibt die Quelle.') ?></p>
          <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'name',
                        'label' => OrderUiText::shown('Arbeitsplatz'),
                        'cell' => static function (array $row): string {
                            $name = trim((string) ($row['name'] ?? ''));

                            return View::escape($name !== '' ? $name : '—');
                        },
                    ],
                    [
                        'key' => 'step_label',
                        'label' => OrderUiText::shown('Schritt'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['step_label'] ?? ''));

                            return View::escape($label !== '' ? $label : '—');
                        },
                    ],
                    [
                        'key' => 'active_label',
                        'label' => OrderUiText::shown('Stand'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['active_label'] ?? ''));

                            return View::escape($label !== '' ? OrderUiText::shown($label) : '—');
                        },
                    ],
                ],
                $orderJobWorkplaceRows,
                null,
                OrderUiText::shown('Kein Arbeitsplatz zu den Artikeln dieses Auftrags.'),
                false,
                static function (array $row) use ($productionCanOpen): string {
                    $workCenterId = (int) ($row['id'] ?? 0);
                    if (!$productionCanOpen || $workCenterId < 1) {
                        return '—';
                    }

                    return CrmDataTable::actionButton(
                        OrderUiText::shown('Maschinen öffnen'),
                        '/app?page=rezeptur-maschinen&booking_work_center_id=' . $workCenterId
                    );
                }
            )->render();
          ?>
          <h3 class="dg-subsection-title dg-mt-4"><?= OrderUiText::e('Belegung') ?></h3>
          <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'workplace',
                        'label' => OrderUiText::shown('Arbeitsplatz'),
                        'cell' => static function (array $row): string {
                            $name = trim((string) ($row['workplace'] ?? ''));

                            return View::escape($name !== '' ? $name : '—');
                        },
                    ],
                    [
                        'key' => 'title',
                        'label' => OrderUiText::shown('Belegung'),
                        'cell' => static function (array $row): string {
                            $title = trim((string) ($row['title'] ?? ''));

                            return View::escape($title !== '' ? $title : '—');
                        },
                    ],
                    [
                        'key' => 'type_label',
                        'label' => OrderUiText::shown('Art'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['type_label'] ?? ''));

                            return View::escape($label !== '' ? OrderUiText::shown($label) : '—');
                        },
                    ],
                    [
                        'key' => 'period_label',
                        'label' => OrderUiText::shown('Zeitraum'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['period_label'] ?? ''));

                            return View::escape($label !== '' ? $label : '—');
                        },
                    ],
                    [
                        'key' => 'status_label',
                        'label' => OrderUiText::shown('Stand'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['status_label'] ?? ''));

                            return View::escape($label !== '' ? OrderUiText::shown($label) : '—');
                        },
                    ],
                ],
                $orderJobBookingRows,
                null,
                OrderUiText::shown('Noch keine Belegung zu diesem Auftrag.'),
                false,
                static function (array $row) use ($productionCanOpen): string {
                    $workCenterId = (int) ($row['work_center_id'] ?? 0);
                    if (!$productionCanOpen || $workCenterId < 1) {
                        return '—';
                    }

                    return CrmDataTable::actionButton(
                        OrderUiText::shown('Maschinen öffnen'),
                        '/app?page=rezeptur-maschinen&booking_work_center_id=' . $workCenterId
                    );
                }
            )->render();
          ?>
          <?php endif; ?>
          <?php if ($showRecipeSnapshots) : ?>
          <?php $snapshotCanOpen = $orderJobCanOpenRecipe; ?>
          <h2 class="dg-subsection-title<?= $showProduction ? ' dg-mt-4' : '' ?>"><?= OrderUiText::e('Rezeptur-Snapshot') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Die Snapshots kommen aus der Rezeptur. Die Rezeptur bleibt die Quelle. Hier nur der vorhandene Stand.') ?></p>
          <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'recipe_title',
                        'label' => OrderUiText::shown('Rezept'),
                        'cell' => static function (array $row): string {
                            $title = trim((string) ($row['recipe_title'] ?? ''));

                            return View::escape($title !== '' ? $title : '—');
                        },
                    ],
                    [
                        'key' => 'kind_label',
                        'label' => OrderUiText::shown('Art'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['kind_label'] ?? ''));

                            return View::escape($label !== '' ? OrderUiText::shown($label) : '—');
                        },
                    ],
                    [
                        'key' => 'when_label',
                        'label' => OrderUiText::shown('Zeitpunkt'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['when_label'] ?? ''));

                            return View::escape($label !== '' ? $label : '—');
                        },
                    ],
                ],
                $orderJobSnapshotRows,
                null,
                OrderUiText::shown('Noch kein Snapshot zu den Artikeln dieses Auftrags.'),
                false,
                static function (array $row) use ($snapshotCanOpen): string {
                    $recipeId = (int) ($row['recipe_id'] ?? 0);
                    if (!$snapshotCanOpen || $recipeId < 1) {
                        return '—';
                    }

                    return CrmDataTable::actionButton(
                        OrderUiText::shown('Rezept öffnen'),
                        '/app?page=rezeptur-form&action=edit&id=' . $recipeId
                    );
                }
            )->render();
          ?>
          <?php endif; ?>
          <?php if ($showProductionLines) : ?>
          <?php $lineCanOpen = $orderJobCanOpenLine; ?>
          <h2 class="dg-subsection-title<?= ($showProduction || $showRecipeSnapshots) ? ' dg-mt-4' : '' ?>"><?= OrderUiText::e('Linienstatus') ?></h2>
          <p class="dg-field-hint"><?= OrderUiText::e('Der Linienstatus kommt aus der Fließlinie. Die Fließlinie bleibt die Quelle. Hier nur der Bezug.') ?></p>
          <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'name',
                        'label' => OrderUiText::shown('Linie'),
                        'cell' => static function (array $row): string {
                            $name = trim((string) ($row['name'] ?? ''));

                            return View::escape($name !== '' ? $name : '—');
                        },
                    ],
                    [
                        'key' => 'relation_label',
                        'label' => OrderUiText::shown('Bezug'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['relation_label'] ?? ''));

                            return View::escape($label !== '' ? OrderUiText::shown($label) : '—');
                        },
                    ],
                    [
                        'key' => 'status_label',
                        'label' => OrderUiText::shown('Linienstatus'),
                        'cell' => static function (array $row): string {
                            $code = (string) ($row['status_code'] ?? '');
                            $label = trim((string) ($row['status_label'] ?? ''));
                            if ($label === '') {
                                $label = ProductionLineStatusService::lineStatusLabel($code);
                            }
                            $badge = ProductionLineStatusService::lineStatusBadgeClass($code);

                            return '<span class="dg-badge ' . View::escape($badge) . '">'
                                . View::escape(OrderUiText::shown($label)) . '</span>';
                        },
                    ],
                    [
                        'key' => 'active_label',
                        'label' => OrderUiText::shown('Stand'),
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['active_label'] ?? ''));

                            return View::escape($label !== '' ? OrderUiText::shown($label) : '—');
                        },
                    ],
                ],
                $orderJobLineRows,
                null,
                OrderUiText::shown('Keine Linie zu den Artikeln dieses Auftrags.'),
                false,
                static function (array $row) use ($lineCanOpen): string {
                    $lineId = (int) ($row['id'] ?? 0);
                    if (!$lineCanOpen || $lineId < 1) {
                        return '—';
                    }

                    return CrmDataTable::actionButton(
                        OrderUiText::shown('Linie öffnen'),
                        '/app?page=rezeptur-fliesslinien&id=' . $lineId
                    );
                }
            )->render();
          ?>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= OrderUiText::e('Belegkette') ?></h2>
        <p class="dg-field-hint"><?= OrderUiText::e('Die Belege bleiben in der Buchhaltung. Hier nur der Bezug.') ?></p>
        <?php
          CrmDataTable::make(
              [
                  [
                      'key' => 'kind_label',
                      'label' => OrderUiText::shown('Beleg'),
                      'cell' => static function (array $doc): string {
                          $kindLabel = trim((string) ($doc['kind_label'] ?? ''));
                          $html = View::escape($kindLabel !== '' ? OrderUiText::shown($kindLabel) : OrderUiText::shown('Beleg'));
                          if (!empty($doc['is_root'])) {
                              $html .= ' <span class="dg-badge dg-badge--muted">' . OrderUiText::e('Kopf') . '</span>';
                          }

                          return $html;
                      },
                  ],
                  [
                      'key' => 'number',
                      'label' => OrderUiText::shown('Nummer'),
                      'cell' => static function (array $doc): string {
                          $docNumber = trim((string) ($doc['number'] ?? ''));

                          return View::escape($docNumber !== '' ? $docNumber : '—');
                      },
                  ],
                  [
                      'key' => 'status_label',
                      'label' => OrderUiText::shown('Belegstatus'),
                      'cell' => static function (array $doc): string {
                          $docStatus = trim((string) ($doc['status_label'] ?? ''));

                          return View::escape($docStatus !== '' ? OrderUiText::shown($docStatus) : '—');
                      },
                  ],
              ],
              $chain,
              null,
              OrderUiText::shown('Keine Belege in der Kette.'),
              false,
              static function (array $doc) use ($canOpenVoucher): string {
                  $voucherId = (int) ($doc['id'] ?? 0);
                  if (!$canOpenVoucher || $voucherId < 1) {
                      return '—';
                  }

                  return CrmDataTable::actionButton(
                      OrderUiText::shown('Öffnen'),
                      '/app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId
                  );
              }
          )->render();
        ?>
      </section>
    </div>
  <?php endif; ?>
</div>
