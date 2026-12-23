<?php
/**
 * @var string $academyView
 * @var list<array<string, mixed>> $academyAreas
 * @var list<array<string, mixed>> $academyAssignments
 * @var list<array<string, mixed>> $academyCatalog
 * @var list<array<string, mixed>> $academyPendingHr
 * @var array<string, mixed>|null $academyCourse
 * @var array<string, mixed>|null $academyModule
 * @var array<string, mixed>|null $academyAssignment
 * @var array<string, mixed>|null $academySummary
 * @var bool $academyRulesAccepted
 * @var string $academyTierPlan
 * @var bool $canManageAcademy
 * @var bool $canAcademyHr
 * @var array<string, mixed>|null $academyAdminCourse
 * @var list<array<string, mixed>> $academyAllCourses
 * @var list<array<string, mixed>> $academyUserOptions
 * @var list<array{department: array{id: string, name: string}, courses: list<array<string, mixed>>}> $academyCoursesByDepartment
 * @var list<array{id: string, name: string}> $academyDepartments
 * @var string $academyAdminTab
 * @var string $academyAdminDepartmentId
 * @var list<array<string, mixed>> $academyLibraryVideos
 * @var list<string> $academyCourseDepartmentIds
 * @var list<string> $academyModuleDepartmentIds
 * @var list<array<string, mixed>> $academyAllVideos
 * @var list<int> $academyCourseModuleIds
 * @var array<string, mixed>|null $academyAdminVideo
 * @var array{type: string, message: string}|null $flash
 */
$academyView = $academyView ?? 'meine';
$academyAreas = $academyAreas ?? [];
$academyDepartments = $academyDepartments ?? $academyAreas;
$academyCoursesByDepartment = $academyCoursesByDepartment ?? [];
$academyAdminTab = $academyAdminTab ?? 'kurse';
$academyAdminDepartmentId = $academyAdminDepartmentId ?? '';
$academyLibraryVideos = $academyLibraryVideos ?? [];
$academyCourseDepartmentIds = $academyCourseDepartmentIds ?? [];
$academyModuleDepartmentIds = $academyModuleDepartmentIds ?? [];
$academyAllVideos = $academyAllVideos ?? [];
$academyAllVideosPaged = is_array($academyAllVideosPaged ?? null) ? $academyAllVideosPaged : null;
if ($academyAllVideosPaged !== null && isset($academyAllVideosPaged['items'])) {
    $academyAllVideos = $academyAllVideosPaged['items'];
    $academyVideosTotal = (int) ($academyAllVideosPaged['total'] ?? count($academyAllVideos));
    $academyVideosPageNum = (int) ($academyAllVideosPaged['page'] ?? 1);
    $academyVideosTotalPages = (int) ($academyAllVideosPaged['total_pages'] ?? 1);
    $academyVideosPerPageKey = (string) ($academyAllVideosPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $academyVideosTotal = count($academyAllVideos);
    $academyVideosPageNum = 1;
    $academyVideosTotalPages = 1;
    $academyVideosPerPageKey = ListPagination::DEFAULT;
}
$academyAllCoursesPaged = is_array($academyAllCoursesPaged ?? null) ? $academyAllCoursesPaged : null;
$academyAdminCoursesFlat = [];
if ($academyAllCoursesPaged !== null && isset($academyAllCoursesPaged['items'])) {
    $academyAdminCoursesFlat = $academyAllCoursesPaged['items'];
    $academyCoursesTotal = (int) ($academyAllCoursesPaged['total'] ?? count($academyAdminCoursesFlat));
    $academyCoursesPageNum = (int) ($academyAllCoursesPaged['page'] ?? 1);
    $academyCoursesTotalPages = (int) ($academyAllCoursesPaged['total_pages'] ?? 1);
    $academyCoursesPerPageKey = (string) ($academyAllCoursesPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $academyCoursesTotal = 0;
    $academyCoursesPageNum = 1;
    $academyCoursesTotalPages = 1;
    $academyCoursesPerPageKey = ListPagination::DEFAULT;
}
$academyAdminListExtra = ['view' => 'admin', 'admin_tab' => $academyAdminTab];
$academyCourseModuleIds = $academyCourseModuleIds ?? [];
$academyAdminVideo = $academyAdminVideo ?? null;
$academyAssignments = $academyAssignments ?? [];
$academyCatalog = $academyCatalog ?? [];
$academyPendingHr = $academyPendingHr ?? [];
$academyTierPlan = $academyTierPlan ?? AcademyTier::currentPlan();
$canManageAcademy = $canManageAcademy ?? false;
$canAcademyHr = $canAcademyHr ?? false;
$academyRulesAccepted = $academyRulesAccepted ?? false;
$csrf = Csrf::token();

$flagLabels = [
    'playback_rate_exceeded' => 'Wiedergabe schneller als erlaubt (> 2×)',
    'insufficient_watch_time' => 'Zu wenig angesehen',
    'wall_clock_too_short' => 'Gesamtzeit unrealistisch kurz',
    'course_too_fast' => 'Kurs insgesamt zu schnell abgeschlossen',
    'tab_hidden' => 'Tab/Fenster war ausgeblendet',
];

$riskClass = static function (?string $level): string {
    return match ($level) {
        'red' => 'dg-academy-risk--red',
        'yellow' => 'dg-academy-risk--yellow',
        'green' => 'dg-academy-risk--green',
        default => '',
    };
};
?>
<div class="dg-wrap dg-akademie">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Akademie') ?></h1>
      <p class="dg-lead">Schulungen, Erklärvideos und Zertifikate — Tarif: <?= View::escape(AcademyTier::labels()[$academyTierPlan] ?? $academyTierPlan) ?>.</p>
    </div>
  </header>

  <nav class="dg-subtabs" aria-label="<?= HrUiText::e('Akademie-Bereiche') ?>">
    <a href="/app?page=akademie&amp;view=meine" class="dg-subtabs__link<?= $academyView === 'meine' ? ' is-active' : '' ?>"><?= HrUiText::e('Meine Schulungen') ?></a>
    <a href="/app?page=akademie&amp;view=katalog" class="dg-subtabs__link<?= $academyView === 'katalog' ? ' is-active' : '' ?>"><?= HrUiText::e('Katalog') ?></a>
    <?php if ($canAcademyHr) : ?>
      <a href="/app?page=akademie&amp;view=hr" class="dg-subtabs__link<?= $academyView === 'hr' ? ' is-active' : '' ?>">HR-Prüfung<?= $academyPendingHr !== [] ? ' (' . count($academyPendingHr) . ')' : '' ?></a>
    <?php endif; ?>
    <?php if ($canManageAcademy) : ?>
      <a href="/app?page=akademie&amp;view=admin" class="dg-subtabs__link<?= $academyView === 'admin' ? ' is-active' : '' ?>"><?= HrUiText::e('Verwaltung') ?></a>
    <?php endif; ?>
  </nav>

  <?php if ($academyView === 'meine') : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= HrUiText::e('Meine Schulungen') ?></h2>
    <?php if ($academyAssignments === []) : ?>
      <p class="dg-muted">Noch keine Schulungen zugewiesen. Im <a href="/app?page=akademie&amp;view=katalog"><?= HrUiText::e('Katalog') ?></a> einen Kurs starten.</p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr><th><?= HrUiText::e('Kurs') ?></th><th><?= HrUiText::e('Abteilung') ?></th><th><?= HrUiText::e('Status') ?></th><th><?= HrUiText::e('Modus') ?></th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($academyAssignments as $asn) : ?>
              <tr>
                <td><?= View::escape((string) ($asn['course_title'] ?? '')) ?></td>
                <td><?= View::escape((string) ($asn['area_label'] ?? '')) ?></td>
                <td><?= View::escape((string) ($asn['status'] ?? '')) ?></td>
                <td><?= View::escape(AcademyAccessMode::labels()[(string) ($asn['access_mode'] ?? '')] ?? '') ?></td>
                <td><a class="dg-button dg-button--small" href="/app?page=akademie&amp;view=kurs&amp;slug=<?= rawurlencode((string) ($asn['course_slug'] ?? '')) ?>"><?= HrUiText::e('Öffnen') ?></a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <?php elseif ($academyView === 'katalog') : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= HrUiText::e('Katalog') ?></h2>
    <?php if ($academyCatalog === []) : ?>
      <p class="dg-muted"><?= HrUiText::e('Keine Kurse für Ihren Tarif verfügbar.') ?></p>
    <?php else : ?>
      <div class="dg-academy-catalog">
        <?php foreach ($academyCatalog as $course) : ?>
          <article class="dg-academy-card">
            <h3><?= View::escape((string) ($course['title'] ?? '')) ?></h3>
            <p class="dg-muted"><?= View::escape((string) ($course['area_label'] ?? '')) ?> · v<?= View::escape((string) ($course['version'] ?? '')) ?></p>
            <p><?= nl2br(View::escape((string) ($course['description'] ?? ''))) ?></p>
            <a class="dg-button dg-button--primary" href="/app?page=akademie&amp;view=kurs&amp;slug=<?= rawurlencode((string) ($course['slug'] ?? '')) ?>"><?= HrUiText::e('Kurs öffnen') ?></a>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <?php elseif ($academyView === 'kurs' && $academyCourse !== null) : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= View::escape((string) ($academyCourse['title'] ?? '')) ?></h2>
    <p class="dg-field-hint"><?= View::escape((string) ($academyCourse['area_label'] ?? '')) ?> · Version <?= View::escape((string) ($academyCourse['version'] ?? '')) ?></p>
    <p><?= nl2br(View::escape((string) ($academyCourse['description'] ?? ''))) ?></p>

    <?php if (!$academyRulesAccepted) : ?>
    <?php $openModulePrefill = (int) ($_GET['open_module'] ?? 0); ?>
    <form method="post" action="/app?page=akademie&amp;view=kurs&amp;slug=<?= rawurlencode((string) ($academyCourse['slug'] ?? '')) ?>" class="dg-panel dg-academy-rules">
      <h3 class="dg-subsection-title"><?= HrUiText::e('Schulungsregeln (Pflicht)') ?></h3>
      <ul class="dg-academy-rules__list">
        <li><?= HrUiText::e('Ihr Fortschritt wird protokolliert (Zeit, Geschwindigkeit, Sitzungen).') ?></li>
        <li><strong><?= HrUiText::e('Max. 2× Wiedergabegeschwindigkeit') ?></strong> — schneller zählt nicht.</li>
        <li><?= HrUiText::e('Ein 3-Stunden-Kurs in einem Viertel der erwarteten Zeit ist auffällig und wird geprüft.') ?></li>
        <li><?= HrUiText::e('Tab/Fenster im Blick behalten — bei Wechsel pausiert die Zählung.') ?></li>
        <li>Zertifikate werden erst nach <strong><?= HrUiText::e('HR-Freigabe') ?></strong> ausgestellt.</li>
        <li><?= HrUiText::e('Manipulation oder Umgehung führt zur Ablehnung.') ?></li>
      </ul>
      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
      <input type="hidden" name="view" value="kurs">
      <input type="hidden" name="course_id" value="<?= (int) ($academyCourse['id'] ?? 0) ?>">
      <?php if ($openModulePrefill > 0) : ?>
        <input type="hidden" name="open_module" value="<?= $openModulePrefill ?>">
      <?php endif; ?>
      <label class="dg-field dg-field--checkbox dg-field--wide dg-academy-rules__confirm">
        <span>
          <input type="checkbox" name="confirm_rules" value="1" required>
          <?= HrUiText::e('Ich habe die Schulungsregeln gelesen und verstanden.') ?>
        </span>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'confirm_rules';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-form-actions dg-academy-rules__actions">
        <button type="submit" name="academy_accept_rules" value="1" class="dg-button dg-button--primary"><?= HrUiText::e('Schulung starten') ?></button>
      </div>
    </form>
    <?php else : ?>
      <?php if ($academySummary !== null) : ?>
        <p class="dg-field-hint">Fortschritt: <?= (int) ($academySummary['completed_modules'] ?? 0) ?> / <?= (int) ($academySummary['total_modules'] ?? 0) ?> Module</p>
      <?php endif; ?>
      <div class="dg-academy-modules">
        <?php foreach (($academySummary['modules'] ?? []) as $mod) : ?>
          <?php
            $modId = (int) ($mod['id'] ?? 0);
            $prog = ($academySummary['progress'][$modId] ?? null);
            $status = is_array($prog) ? (string) ($prog['status'] ?? 'not_started') : 'not_started';
          ?>
          <article class="dg-academy-card">
            <h3><?= View::escape((string) ($mod['title'] ?? '')) ?></h3>
            <p><?= nl2br(View::escape((string) ($mod['description'] ?? ''))) ?></p>
            <p class="dg-muted">Status: <?= View::escape($status) ?><?php if ((int) ($mod['duration_sec'] ?? 0) > 0) : ?> · ca. <?= (int) ceil(((int) $mod['duration_sec']) / 60) ?> Min.<?php endif; ?></p>
            <a class="dg-button" href="/app?page=akademie&amp;view=modul&amp;slug=<?= rawurlencode((string) ($academyCourse['slug'] ?? '')) ?>&amp;module_id=<?= $modId ?>"><?= HrUiText::e('Modul öffnen') ?></a>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <?php elseif ($academyView === 'modul' && $academyCourse !== null && $academyModule !== null && $academyAssignment !== null && $academyRulesAccepted) : ?>
  <?php
    $videoPath = trim((string) ($academyModule['video_path'] ?? ''));
    $hasVideo = $videoPath !== '' && is_file(DG_STORAGE . '/' . ltrim($videoPath, '/'));
    $vttPath = trim((string) ($academyModule['subtitle_vtt_path'] ?? ''));
    $hasVtt = $vttPath !== '' && is_file(DG_STORAGE . '/' . ltrim($vttPath, '/'));
    $academyReadingText = AcademyModulePresentation::readingText($academyModule);
    $academyCrmTargets = AcademyModulePresentation::crmTargets($academyModule);
  ?>
  <section class="dg-panel dg-academy-player-wrap">
    <h2 class="dg-subsection-title"><?= View::escape((string) ($academyModule['title'] ?? '')) ?></h2>
    <p class="dg-field-hint"><?= View::escape((string) ($academyCourse['title'] ?? '')) ?></p>

    <?php if ($hasVideo) : ?>
    <video id="dg-academy-video" class="dg-academy-player" controls playsinline
      data-max-rate="<?= View::escape((string) ($academyModule['max_playback_rate'] ?? '2')) ?>"
      <?php if ($hasVtt) : ?>
        crossorigin="anonymous"
      <?php endif; ?>>
      <source src="/app?page=akademie&amp;download=video&amp;module_id=<?= (int) ($academyModule['id'] ?? 0) ?>" type="video/mp4">
      <?php if ($hasVtt) : ?>
        <track kind="subtitles" src="/app?page=akademie&amp;download=vtt&amp;module_id=<?= (int) ($academyModule['id'] ?? 0) ?>" srclang="de" label="Deutsch" default>
      <?php endif; ?>
    </video>
    <?php else : ?>
    <div class="dg-panel dg-panel--muted">
      <p><strong><?= HrUiText::e('Video folgt.') ?></strong> Lesen Sie die Textfassung unten. Für dieses Modul ist noch keine Videodatei hinterlegt (<code>storage/media/training/</code>).</p>
      <p class="dg-muted">Dauer für Fortschritt: <?= (int) ($academyModule['duration_sec'] ?? 0) ?> Sekunden (Admin pflegt <code>duration_sec</code>).</p>
    </div>
    <?php endif; ?>

    <?php if ($academyReadingText !== '') : ?>
    <div class="dg-academy-reading">
      <h3 class="dg-academy-reading__title"><?= HrUiText::e('Zum Nachlesen') ?></h3>
      <div class="dg-academy-reading__body"><?= nl2br(View::escape($academyReadingText)) ?></div>
    </div>
    <?php endif; ?>

    <div id="dg-academy-player-message" class="dg-scan-result" hidden></div>
    <div class="dg-form-actions dg-academy-player-actions">
      <?php foreach ($academyCrmTargets as $i => $cta) : ?>
        <a class="dg-button<?= $i === 0 ? ' dg-button--primary' : '' ?>" href="<?= View::escape($cta['href']) ?>"><?= View::escape($cta['label']) ?></a>
      <?php endforeach; ?>
      <a class="dg-button" href="/app?page=akademie&amp;view=kurs&amp;slug=<?= rawurlencode((string) ($academyCourse['slug'] ?? '')) ?>"><?= HrUiText::e('Zurück zum Kurs') ?></a>
      <button type="button" class="dg-button<?= $academyCrmTargets === [] ? ' dg-button--primary' : '' ?>" id="dg-academy-complete-btn"
        data-assignment-id="<?= (int) ($academyAssignment['id'] ?? 0) ?>"
        data-module-id="<?= (int) ($academyModule['id'] ?? 0) ?>"
        data-has-video="<?= $hasVideo ? '1' : '0' ?>"
        data-duration="<?= (int) ($academyModule['duration_sec'] ?? 180) ?>"><?= HrUiText::e('Modul abschließen') ?></button>
    </div>
  </section>
  <script>
  window.dgAcademyConfig = {
    apiUrl: '/api/academy',
    csrf: <?= json_encode($csrf, JSON_UNESCAPED_UNICODE) ?>,
    assignmentId: <?= (int) ($academyAssignment['id'] ?? 0) ?>,
    moduleId: <?= (int) ($academyModule['id'] ?? 0) ?>,
    hasVideo: <?= $hasVideo ? 'true' : 'false' ?>,
    durationSec: <?= (int) ($academyModule['duration_sec'] ?? 180) ?>
  };
  </script>
  <script src="<?= View::escape(Asset::url('/assets/js/academy-player.js')) ?>" defer></script>

  <?php elseif ($academyView === 'hr' && $canAcademyHr) : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= HrUiText::e('HR-Prüfung') ?></h2>
    <?php if ($academyPendingHr === []) : ?>
      <p class="dg-muted"><?= HrUiText::e('Keine offenen Prüfungen.') ?></p>
    <?php else : ?>
      <?php foreach ($academyPendingHr as $pending) : ?>
        <?php $summary = AcademyProgressService::assignmentSummary((int) ($pending['id'] ?? 0)); ?>
        <article class="dg-panel dg-panel--nested dg-academy-hr-card <?= View::escape($riskClass((string) ($summary['risk_level'] ?? ''))) ?>">
          <h3><?= View::escape((string) ($pending['user_name'] ?? '')) ?> — <?= View::escape((string) ($pending['course_title'] ?? '')) ?></h3>
          <p>Status: <strong><?= View::escape((string) ($pending['status'] ?? '')) ?></strong>
            · Module: <?= (int) ($summary['completed_modules'] ?? 0) ?>/<?= (int) ($summary['total_modules'] ?? 0) ?>
            · Wandzeit: <?= (int) ($summary['total_wall_clock_sec'] ?? 0) ?> s (min. <?= (int) ($summary['minimum_wall_clock_sec'] ?? 0) ?> s)</p>
          <?php if (($summary['anomaly_flags'] ?? []) !== []) : ?>
            <ul class="dg-academy-flags">
              <?php foreach ($summary['anomaly_flags'] as $flag) : ?>
                <li class="dg-academy-flag dg-academy-flag--red"><?= View::escape($flagLabels[$flag] ?? $flag) ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <form method="post" class="dg-form-grid dg-form-grid--compact">
            <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
            <input type="hidden" name="view" value="hr">
            <input type="hidden" name="assignment_id" value="<?= (int) ($pending['id'] ?? 0) ?>">
            <label class="dg-field dg-field--wide">
              <span><?= HrUiText::e('Notiz (Pflicht bei Ablehnung)') ?></span>
              <textarea name="review_note" rows="2" maxlength="1000"></textarea>
            </label>
            <?php
            $helpFieldPage = 'akademie';
            $helpFieldTab = '';
            $helpFieldName = 'review_note';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <div class="dg-field dg-field--actions">
              <button type="submit" name="academy_hr_approve" value="1" class="dg-button dg-button--primary"><?= HrUiText::e('Freigeben') ?></button>
              <button type="submit" name="academy_hr_reject" value="1" class="dg-button"><?= HrUiText::e('Ablehnen') ?></button>
            </div>
          </form>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>

  <?php elseif ($academyView === 'clip' && $academyModule !== null) : ?>
  <?php
    $videoPath = trim((string) ($academyModule['video_path'] ?? ''));
    $hasVideo = $videoPath !== '' && is_file(DG_STORAGE . '/' . ltrim($videoPath, '/'));
    $vttPath = trim((string) ($academyModule['subtitle_vtt_path'] ?? ''));
    $hasVtt = $vttPath !== '' && is_file(DG_STORAGE . '/' . ltrim($vttPath, '/'));
    $academyReadingText = AcademyModulePresentation::readingText($academyModule);
  ?>
  <section class="dg-panel dg-academy-player-wrap">
    <h2 class="dg-subsection-title"><?= View::escape((string) ($academyModule['title'] ?? '')) ?></h2>
    <?php if ($hasVideo) : ?>
    <video id="dg-academy-video" class="dg-academy-player" controls playsinline>
      <source src="/app?page=akademie&amp;download=video&amp;module_id=<?= (int) ($academyModule['id'] ?? 0) ?>" type="video/mp4">
      <?php if ($hasVtt) : ?>
        <track kind="subtitles" src="/app?page=akademie&amp;download=vtt&amp;module_id=<?= (int) ($academyModule['id'] ?? 0) ?>" srclang="de" label="Deutsch" default>
      <?php endif; ?>
    </video>
    <?php else : ?>
      <p class="dg-muted"><?= HrUiText::e('Keine Videodatei hinterlegt.') ?></p>
    <?php endif; ?>

    <?php if ($academyReadingText !== '') : ?>
    <div class="dg-academy-reading">
      <h3 class="dg-academy-reading__title"><?= HrUiText::e('Zum Nachlesen') ?></h3>
      <div class="dg-academy-reading__body"><?= nl2br(View::escape($academyReadingText)) ?></div>
    </div>
    <?php endif; ?>
    <div class="dg-form-actions">
      <a class="dg-button" href="/app?page=akademie"><?= HrUiText::e('Zur Akademie') ?></a>
    </div>
  </section>

  <?php elseif ($academyView === 'video-vorschau' && $canManageAcademy && $academyModule !== null) : ?>
  <?php
    $videoPath = trim((string) ($academyModule['video_path'] ?? ''));
    $hasVideo = $videoPath !== '' && is_file(DG_STORAGE . '/' . ltrim($videoPath, '/'));
    $vttPath = trim((string) ($academyModule['subtitle_vtt_path'] ?? ''));
    $hasVtt = $vttPath !== '' && is_file(DG_STORAGE . '/' . ltrim($vttPath, '/'));
    $academyReadingText = AcademyModulePresentation::readingText($academyModule);
    $academyCrmTargets = AcademyModulePresentation::crmTargets($academyModule);
  ?>
  <section class="dg-panel dg-academy-player-wrap">
    <h2 class="dg-subsection-title">Vorschau: <?= View::escape((string) ($academyModule['title'] ?? '')) ?></h2>
    <p class="dg-field-hint"><?= HrUiText::e('Admin-Vorschau ohne Schulungsregeln und ohne Fortschrittsprotokoll.') ?></p>
    <?php if ($hasVideo) : ?>
    <video id="dg-academy-video" class="dg-academy-player" controls playsinline>
      <source src="/app?page=akademie&amp;download=video&amp;module_id=<?= (int) ($academyModule['id'] ?? 0) ?>" type="video/mp4">
      <?php if ($hasVtt) : ?>
        <track kind="subtitles" src="/app?page=akademie&amp;download=vtt&amp;module_id=<?= (int) ($academyModule['id'] ?? 0) ?>" srclang="de" label="Deutsch" default>
      <?php endif; ?>
    </video>
    <?php else : ?>
      <p class="dg-muted"><?= HrUiText::e('Keine Videodatei hinterlegt.') ?></p>
    <?php endif; ?>

    <?php if ($academyReadingText !== '') : ?>
    <div class="dg-academy-reading">
      <h3 class="dg-academy-reading__title"><?= HrUiText::e('Zum Nachlesen') ?></h3>
      <div class="dg-academy-reading__body"><?= nl2br(View::escape($academyReadingText)) ?></div>
    </div>
    <?php else : ?>
    <p class="dg-muted"><?= HrUiText::e('Noch kein Lesetext — Beschreibung im Video oder Locale-Skript hinterlegen.') ?></p>
    <?php endif; ?>

    <div class="dg-form-actions dg-academy-player-actions">
      <?php foreach ($academyCrmTargets as $i => $cta) : ?>
        <a class="dg-button<?= $i === 0 ? ' dg-button--primary' : '' ?>" href="<?= View::escape($cta['href']) ?>"><?= View::escape($cta['label']) ?></a>
      <?php endforeach; ?>
      <a class="dg-button" href="/app?page=akademie&amp;view=admin&amp;admin_tab=videos"><?= HrUiText::e('Zurück zur Bibliothek') ?></a>
    </div>
  </section>

  <?php elseif ($academyView === 'admin' && $canManageAcademy) : ?>
  <section class="dg-panel dg-panel--notice dg-academy-help">
    <h2 class="dg-subsection-title"><?= HrUiText::e('Videos ansehen') ?></h2>
    <ol class="dg-academy-help__list">
      <li><strong><?= HrUiText::e('Schnell (Admin):') ?></strong> Verwaltung → Videos → <em><?= HrUiText::e('Ansehen') ?></em> bei einem Eintrag.</li>
      <li><strong><?= HrUiText::e('Als Schulung:') ?></strong> Verwaltung → Kurse → Kurs anlegen → Videos auswählen → <em><?= HrUiText::e('Veröffentlicht') ?></em> aktivieren → Akademie → Katalog → Kurs öffnen → Regeln bestätigen → Modul öffnen.</li>
    </ol>
    <p class="dg-muted">Abteilungen sind optional (Mehrfachauswahl). Leer = Video/Kurs gilt für alle. Das Video wird immer vollständig abgespielt — auch wenn im CRM nicht alle Dashboard-Kacheln sichtbar sind.</p>
  </section>
  <nav class="dg-subtabs dg-subtabs--nested" aria-label="<?= HrUiText::e('Akademie-Verwaltung') ?>">
    <a href="/app?page=akademie&amp;view=admin&amp;admin_tab=kurse" class="dg-subtabs__link<?= $academyAdminTab === 'kurse' || $academyAdminTab === 'kurs' ? ' is-active' : '' ?>"><?= HrUiText::e('Kurse') ?></a>
    <a href="/app?page=akademie&amp;view=admin&amp;admin_tab=videos" class="dg-subtabs__link<?= $academyAdminTab === 'videos' ? ' is-active' : '' ?>"><?= HrUiText::e('Videos') ?></a>
  </nav>

  <?php if ($academyAdminTab === 'videos') : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= HrUiText::e('Video-Bibliothek') ?></h2>
    <p class="dg-field-hint"><?= HrUiText::e('Videos pro Abteilung hochladen. Beim Kurs legen Sie fest, welche Videos dazugehören (Mehrfachauswahl).') ?></p>

    <form method="post" enctype="multipart/form-data" class="dg-form-grid dg-form-grid--compact dg-academy-video-upload">
      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
      <input type="hidden" name="view" value="admin">
      <input type="hidden" name="module_id" value="<?= (int) ($academyAdminVideo['id'] ?? 0) ?>">
      <fieldset class="dg-form-section dg-field dg-field--wide dg-academy-module-pick">
        <legend><?= HrUiText::e('Abteilungen (optional, Mehrfachauswahl)') ?></legend>
        <p class="dg-field-hint">Nichts ausgewählt = Video gilt für alle Abteilungen.</p>
        <?php if ($academyDepartments === []) : ?>
          <p class="dg-muted"><?= HrUiText::e('Noch keine Abteilungen im CRM — Video ist automatisch für alle sichtbar.') ?></p>
        <?php else : ?>
          <ul class="dg-academy-module-pick__list">
            <?php foreach ($academyDepartments as $dept) : ?>
              <?php $deptId = (string) ($dept['id'] ?? ''); ?>
              <li>
                <label class="dg-field dg-field--checkbox">
                  <span>
                    <input type="checkbox" name="department_ids[]" value="<?= View::escape($deptId) ?>"<?= in_array($deptId, $academyModuleDepartmentIds, true) ? ' checked' : '' ?>>
                    <?= View::escape((string) ($dept['name'] ?? '')) ?>
                  </span>
                </label>
                <?php
                $helpFieldPage = 'akademie';
                $helpFieldTab = '';
                $helpFieldName = 'department_ids[]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </fieldset>
      <label class="dg-field dg-field--wide">
        <span><?= HrUiText::e('Titel') ?></span>
        <input type="text" name="title" maxlength="200" required value="<?= View::escape((string) ($academyAdminVideo['title'] ?? '')) ?>">
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'title';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= HrUiText::e('Lesetext (unter dem Video)') ?></span>
        <textarea name="description" rows="6" placeholder="<?= HrUiText::e('Kurzfassung zum Nachlesen …') ?>"><?= View::escape((string) ($academyAdminVideo['description'] ?? '')) ?></textarea>
        <span class="dg-field-hint">Wird unter dem Video angezeigt. Leer lassen: Intro aus dem Locale-Skript zum Dateinamen (z. B. <code>kontakte-ueberblick.mp4</code>).</span>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'description';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= HrUiText::e('CRM-Stelle (Button unter dem Video)') ?></span>
        <select name="target_page">
          <?php
            $selectedTarget = (string) ($academyAdminVideo['target_page'] ?? '');
            foreach (AcademyModulePresentation::targetPageOptions() as $pageSlug => $pageLabel) :
          ?>
            <option value="<?= View::escape($pageSlug) ?>"<?= $selectedTarget === $pageSlug ? ' selected' : '' ?>><?= View::escape($pageLabel) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="dg-field-hint">Wohin der Button „Zum Thema“ springt. Leer = aus dem Video-Dateinamen (z. B. kontakte-… → Kontakte).</span>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'target_page';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= HrUiText::e('Dauer (Sekunden)') ?></span>
        <input type="number" name="duration_sec" min="1" value="<?= (int) ($academyAdminVideo['duration_sec'] ?? 180) ?>">
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'duration_sec';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= HrUiText::e('Min. angesehen (%)') ?></span>
        <input type="number" name="min_watch_percent" min="1" max="100" value="<?= (int) ($academyAdminVideo['min_watch_percent'] ?? 90) ?>">
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'min_watch_percent';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span>Video (MP4)<?= $academyAdminVideo !== null ? ' — optional zum Ersetzen' : '' ?></span>
        <input type="file" name="video_file" accept="video/mp4,.mp4"<?= $academyAdminVideo === null ? ' required' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'video_file';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= HrUiText::e('Untertitel (VTT, optional)') ?></span>
        <input type="file" name="vtt_file" accept=".vtt,text/vtt">
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'vtt_file';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <?php if ($academyAdminVideo !== null) : ?>
      <label class="dg-field dg-field--checkbox">
        <span><input type="checkbox" name="is_active" value="1"<?= !empty($academyAdminVideo['is_active']) ? ' checked' : '' ?>> <?= HrUiText::e('Aktiv') ?></span>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'is_active';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <?php endif; ?>
      <div class="dg-field dg-field--actions dg-field--wide">
        <button type="submit" name="academy_upload_video" value="1" class="dg-button dg-button--primary"><?= $academyAdminVideo !== null ? HrUiText::e('Video aktualisieren') : HrUiText::e('Video hochladen') ?></button>
        <?php if ($academyAdminVideo !== null) : ?>
          <a class="dg-button" href="/app?page=akademie&amp;view=admin&amp;admin_tab=videos"><?= HrUiText::e('Neues Video') ?></a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <section class="dg-panel">
    <h3 class="dg-subsection-title"><?= HrUiText::e('Alle Videos') ?></h3>
    <?php if ($academyAllVideos === []) : ?>
      <p class="dg-muted"><?= HrUiText::e('Noch keine Videos. Neue Abteilungen erscheinen automatisch in der Auswahl oben.') ?></p>
    <?php else : ?>
      <?php
        View::partial('partials/list-per-page', [
            'total' => $academyVideosTotal,
            'perPageKey' => $academyVideosPerPageKey,
            'listPage' => 'akademie',
            'extraQuery' => array_merge($academyAdminListExtra, ['admin_tab' => 'videos']),
        ]);
      ?>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead><tr><th><?= HrUiText::e('Titel') ?></th><th><?= HrUiText::e('Abteilung') ?></th><th><?= HrUiText::e('Dauer') ?></th><th><?= HrUiText::e('Status') ?></th><th></th></tr></thead>
          <tbody>
            <?php foreach ($academyAllVideos as $video) : ?>
              <?php
                $hasFile = AcademyRepository::moduleHasPlayableVideo($video);
                $isActive = !empty($video['is_active']);
                $statusLabel = $hasFile
                    ? ($isActive ? HrUiText::e('Bereit') : HrUiText::e('Inaktiv'))
                    : ($isActive ? HrUiText::e('Keine Datei') : HrUiText::e('Inaktiv · keine Datei'));
                $deptName = (string) ($video['department_name'] ?? '');
                if ($deptName === '') {
                    foreach ($academyDepartments as $dept) {
                        if ((string) ($dept['id'] ?? '') === (string) ($video['department_id'] ?? '')) {
                            $deptName = (string) ($dept['name'] ?? '');
                            break;
                        }
                    }
                }
              ?>
              <tr>
                <td><?= View::escape((string) ($video['title'] ?? '')) ?></td>
                <td><?= View::escape($deptName) ?></td>
                <td><?= (int) ($video['duration_sec'] ?? 0) ?> s</td>
                <td><?= View::escape($statusLabel) ?><?php if ($hasFile && trim((string) ($video['subtitle_vtt_path'] ?? '')) !== '') : ?> · VTT<?php endif; ?></td>
                <td class="dg-table__actions">
                  <div class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="/app?page=akademie&amp;view=video-vorschau&amp;module_id=<?= (int) ($video['id'] ?? 0) ?>"><?= HrUiText::e('Ansehen') ?></a>
                    <a class="dg-button dg-button--small" href="/app?page=akademie&amp;view=admin&amp;admin_tab=videos&amp;video_id=<?= (int) ($video['id'] ?? 0) ?>"><?= HrUiText::e('Bearbeiten') ?></a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php
        View::partial('partials/list-pagination-nav', [
            'total' => $academyVideosTotal,
            'page' => $academyVideosPageNum,
            'totalPages' => $academyVideosTotalPages,
            'perPageKey' => $academyVideosPerPageKey,
            'listPage' => 'akademie',
            'extraQuery' => array_merge($academyAdminListExtra, ['admin_tab' => 'videos']),
        ]);
      ?>
    <?php endif; ?>
  </section>

  <?php elseif ($academyAdminTab === 'kurs' && $academyAdminCourse !== null) : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= (int) ($academyAdminCourse['id'] ?? 0) > 0 ? View::escape((string) ($academyAdminCourse['title'] ?? '')) : 'Neuer Kurs' ?></h2>
    <form method="post" class="dg-form-grid dg-form-grid--compact">
      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
      <input type="hidden" name="view" value="admin">
      <input type="hidden" name="id" value="<?= (int) ($academyAdminCourse['id'] ?? 0) ?>">
      <label class="dg-field dg-field--wide">
        <span><?= HrUiText::e('Titel') ?></span>
        <input type="text" name="title" maxlength="200" required value="<?= View::escape((string) ($academyAdminCourse['title'] ?? '')) ?>">
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'title';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <fieldset class="dg-form-section dg-field dg-field--wide dg-academy-module-pick">
        <legend><?= HrUiText::e('Abteilungen (optional, Mehrfachauswahl)') ?></legend>
        <p class="dg-field-hint">Leer = Kurs für alle. Videos im Kurs werden immer vollständig gezeigt.</p>
        <?php if ($academyDepartments === []) : ?>
          <p class="dg-muted"><?= HrUiText::e('Keine Abteilungen im CRM — Kurs gilt für alle.') ?></p>
        <?php else : ?>
          <ul class="dg-academy-module-pick__list">
            <?php foreach ($academyDepartments as $dept) : ?>
              <?php $deptId = (string) ($dept['id'] ?? ''); ?>
              <li>
                <label class="dg-field dg-field--checkbox">
                  <span>
                    <input type="checkbox" name="department_ids[]" value="<?= View::escape($deptId) ?>"<?= in_array($deptId, $academyCourseDepartmentIds, true) ? ' checked' : '' ?>>
                    <?= View::escape((string) ($dept['name'] ?? '')) ?>
                  </span>
                </label>
                <?php
                $helpFieldPage = 'akademie';
                $helpFieldTab = '';
                $helpFieldName = 'department_ids[]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </fieldset>
      <label class="dg-field">
        <span><?= HrUiText::e('Slug (URL)') ?></span>
        <input type="text" name="slug" maxlength="120" value="<?= View::escape((string) ($academyAdminCourse['slug'] ?? '')) ?>">
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'slug';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= HrUiText::e('Beschreibung') ?></span>
        <textarea name="description" rows="3"><?= View::escape((string) ($academyAdminCourse['description'] ?? '')) ?></textarea>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'description';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= HrUiText::e('Version') ?></span>
        <input type="text" name="version" maxlength="20" value="<?= View::escape((string) ($academyAdminCourse['version'] ?? '1.0')) ?>">
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'version';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= HrUiText::e('Mindest-Tarif') ?></span>
        <select name="min_tier">
          <?php foreach (AcademyTier::labels() as $key => $label) : ?>
            <option value="<?= View::escape($key) ?>"<?= (string) ($academyAdminCourse['min_tier'] ?? '') === $key ? ' selected' : '' ?>><?= View::escape($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'min_tier';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= HrUiText::e('Standard-Zugriffsmodus') ?></span>
        <select name="access_mode_default">
          <?php foreach (AcademyAccessMode::labels() as $key => $label) : ?>
            <option value="<?= View::escape($key) ?>"<?= (string) ($academyAdminCourse['access_mode_default'] ?? '') === $key ? ' selected' : '' ?>><?= View::escape($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'access_mode_default';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--checkbox">
        <span><input type="checkbox" name="certificate_enabled" value="1"<?= !empty($academyAdminCourse['certificate_enabled']) ? ' checked' : '' ?>> <?= HrUiText::e('Zertifikat') ?></span>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'certificate_enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--checkbox">
        <span><input type="checkbox" name="is_published" value="1"<?= !empty($academyAdminCourse['is_published']) ? ' checked' : '' ?>> <?= HrUiText::e('Veröffentlicht') ?></span>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'is_published';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <fieldset class="dg-form-section dg-field dg-field--wide dg-academy-module-pick">
        <legend><?= HrUiText::e('Videos für diesen Kurs (Mehrfachauswahl)') ?></legend>
        <?php if ($academyLibraryVideos === []) : ?>
          <p class="dg-muted">Noch keine Videos in der Bibliothek. <a href="/app?page=akademie&amp;view=admin&amp;admin_tab=videos"><?= HrUiText::e('Video hochladen') ?></a></p>
        <?php else : ?>
          <ul class="dg-academy-module-pick__list">
            <?php foreach ($academyLibraryVideos as $video) : ?>
              <?php $vid = (int) ($video['id'] ?? 0); ?>
              <li>
                <label class="dg-field dg-field--checkbox">
                  <span>
                    <input type="checkbox" name="module_ids[]" value="<?= $vid ?>"<?= in_array($vid, $academyCourseModuleIds, true) ? ' checked' : '' ?>>
                    <?= View::escape((string) ($video['title'] ?? '')) ?>
                    <span class="dg-muted">(<?= (int) ($video['duration_sec'] ?? 0) ?> s<?php if (trim((string) ($video['video_path'] ?? '')) === '') : ?>, ohne Datei<?php endif; ?>)</span>
                  </span>
                </label>
                <?php
                $helpFieldPage = 'akademie';
                $helpFieldTab = '';
                $helpFieldName = 'module_ids[]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </fieldset>
      <div class="dg-field dg-field--actions dg-field--wide dg-btn-row dg-btn-row--desktop-nowrap">
        <button type="submit" name="academy_save_course" value="1" class="dg-button dg-button--primary"><?= HrUiText::e('Kurs speichern') ?></button>
        <a class="dg-button" href="/app?page=akademie&amp;view=admin&amp;admin_tab=kurse"><?= HrUiText::e('Zurück zur Liste') ?></a>
        <?php if ((int) ($academyAdminCourse['id'] ?? 0) > 0) : ?>
          <button type="submit" name="academy_delete_course" value="1" class="dg-button dg-button--danger" formnovalidate onclick="return confirm('Kurs „<?= View::escape((string) ($academyAdminCourse['title'] ?? '')) ?>“ wirklich löschen? Zuweisungen und Fortschritt werden mit entfernt. Videos in der Bibliothek bleiben erhalten.');"><?= HrUiText::e('Kurs löschen') ?></button>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <?php elseif ($academyAdminTab === 'kurse') : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= HrUiText::e('Kurse nach Abteilung') ?></h2>
    <p class="dg-field-hint"><?= HrUiText::e('Abteilungen sind optional — Kurse ohne Zuordnung stehen unter „Allgemein (alle Abteilungen)“.') ?></p>
    <p><a class="dg-button dg-button--primary" href="/app?page=akademie&amp;view=admin&amp;course_id=0&amp;admin_tab=kurs"><?= HrUiText::e('Neuer Kurs') ?></a></p>

    <?php if ($academyCoursesByDepartment === [] && $academyAdminCoursesFlat === []) : ?>
      <p class="dg-muted"><?= HrUiText::e('Noch keine Kurse.') ?></p>
    <?php elseif ($academyAdminCoursesFlat !== []) : ?>
      <?php
        View::partial('partials/list-per-page', [
            'total' => $academyCoursesTotal,
            'perPageKey' => $academyCoursesPerPageKey,
            'listPage' => 'akademie',
            'extraQuery' => array_merge($academyAdminListExtra, ['admin_tab' => 'kurse']),
        ]);
      ?>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead><tr><th><?= HrUiText::e('Kurs') ?></th><th><?= HrUiText::e('Tarif') ?></th><th><?= HrUiText::e('Modus') ?></th><th><?= HrUiText::e('Status') ?></th><th></th></tr></thead>
          <tbody>
            <?php foreach ($academyAdminCoursesFlat as $course) : ?>
              <tr>
                <td><?= View::escape((string) ($course['title'] ?? '')) ?></td>
                <td><?= View::escape(AcademyTier::labels()[(string) ($course['min_tier'] ?? '')] ?? '') ?></td>
                <td><?= View::escape(AcademyAccessMode::labels()[(string) ($course['access_mode_default'] ?? '')] ?? '') ?></td>
                <td><?= !empty($course['is_published']) ? HrUiText::e('veröffentlicht') : HrUiText::e('Entwurf') ?></td>
                <td class="dg-table__actions">
                  <a class="dg-button dg-button--small" href="/app?page=akademie&amp;view=admin&amp;course_id=<?= (int) ($course['id'] ?? 0) ?>"><?= HrUiText::e('Bearbeiten') ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php
        View::partial('partials/list-pagination-nav', [
            'total' => $academyCoursesTotal,
            'page' => $academyCoursesPageNum,
            'totalPages' => $academyCoursesTotalPages,
            'perPageKey' => $academyCoursesPerPageKey,
            'listPage' => 'akademie',
            'extraQuery' => array_merge($academyAdminListExtra, ['admin_tab' => 'kurse']),
        ]);
      ?>
    <?php else : ?>
      <?php foreach ($academyCoursesByDepartment as $group) : ?>
        <?php
          $dept = $group['department'];
          $deptId = (string) ($dept['id'] ?? '');
          $deptCourses = $group['courses'];
        ?>
        <article class="dg-panel dg-panel--nested dg-academy-dept-block">
          <h3 class="dg-subsection-title"><?= View::escape((string) ($dept['name'] ?? '')) ?></h3>
          <?php if ($deptCourses === []) : ?>
            <p class="dg-muted"><?= HrUiText::e('Noch keine Kurse für diese Abteilung.') ?></p>
          <?php else : ?>
            <div class="dg-table-wrap">
              <table class="dg-table dg-table--compact">
                <thead><tr><th><?= HrUiText::e('Kurs') ?></th><th><?= HrUiText::e('Tarif') ?></th><th><?= HrUiText::e('Modus') ?></th><th><?= HrUiText::e('Status') ?></th><th></th></tr></thead>
                <tbody>
                  <?php foreach ($deptCourses as $course) : ?>
                    <tr>
                      <td><?= View::escape((string) ($course['title'] ?? '')) ?></td>
                      <td><?= View::escape(AcademyTier::labels()[(string) ($course['min_tier'] ?? '')] ?? '') ?></td>
                      <td><?= View::escape(AcademyAccessMode::labels()[(string) ($course['access_mode_default'] ?? '')] ?? '') ?></td>
                      <td><?= !empty($course['is_published']) ? HrUiText::e('veröffentlicht') : HrUiText::e('Entwurf') ?></td>
                      <td class="dg-table__actions"><a class="dg-button dg-button--small" href="/app?page=akademie&amp;view=admin&amp;course_id=<?= (int) ($course['id'] ?? 0) ?>"><?= HrUiText::e('Bearbeiten') ?></a></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
          <p class="dg-academy-dept-block__actions">
            <a class="dg-button dg-button--small" href="/app?page=akademie&amp;view=admin&amp;admin_tab=videos&amp;department_id=<?= rawurlencode($deptId) ?>">Videos für <?= View::escape((string) ($dept['name'] ?? '')) ?></a>
          </p>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($academyAdminTab === 'kurs' && $academyAdminCourse !== null && (int) ($academyAdminCourse['id'] ?? 0) > 0) : ?>
  <section class="dg-panel">
    <h3 class="dg-subsection-title"><?= View::escape((string) ($academyAdminCourse['title'] ?? '')) ?> — Zuweisung & Sperre</h3>
    <form method="post" class="dg-form-grid dg-form-grid--compact">
      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
      <input type="hidden" name="view" value="admin">
      <input type="hidden" name="course_id" value="<?= (int) ($academyAdminCourse['id'] ?? 0) ?>">
      <label class="dg-field">
        <span><?= HrUiText::e('Mitarbeiter') ?></span>
        <select name="user_id" required>
          <option value=""><?= HrUiText::e('— wählen —') ?></option>
          <?php foreach ($academyUserOptions as $opt) : ?>
            <option value="<?= (int) ($opt['id'] ?? 0) ?>"><?= View::escape((string) ($opt['display_name'] ?? '')) ?> (<?= View::escape((string) ($opt['email'] ?? '')) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'user_id';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= HrUiText::e('Zugriffsmodus') ?></span>
        <select name="access_mode">
          <?php foreach (AcademyAccessMode::labels() as $key => $label) : ?>
            <option value="<?= View::escape($key) ?>"><?= View::escape($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'access_mode';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-field dg-field--actions">
        <button type="submit" name="academy_assign" value="1" class="dg-button dg-button--primary"><?= HrUiText::e('Zuweisen') ?></button>
      </div>
    </form>
    <form method="post" class="dg-form-grid dg-form-grid--compact dg-academy-gate-form">
      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
      <input type="hidden" name="view" value="admin">
      <input type="hidden" name="course_id" value="<?= (int) ($academyAdminCourse['id'] ?? 0) ?>">
      <input type="hidden" name="module_key" value="lager">
      <label class="dg-field dg-field--wide dg-checkbox">
        <input type="checkbox" name="gate_active" value="1">
        <span><?= HrUiText::e('Lager-Modul sperren bis Schulung abgeschlossen (hart, wenn Modus „hart“)') ?></span>
      </label>
      <?php
      $helpFieldPage = 'akademie';
      $helpFieldTab = '';
      $helpFieldName = 'gate_active';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-field dg-field--actions">
        <button type="submit" name="academy_set_gate" value="1" class="dg-button"><?= HrUiText::e('Sperre speichern') ?></button>
      </div>
    </form>
  </section>
  <?php endif; ?>

  <?php else : ?>
  <section class="dg-panel">
    <p class="dg-muted"><?= HrUiText::e('Ansicht nicht verfügbar.') ?></p>
  </section>
  <?php endif; ?>
</div>
