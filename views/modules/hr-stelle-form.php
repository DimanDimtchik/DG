<?php
/**
 * @var array<string, mixed> $jobForm
 * @var int|null $jobPostingId
 * @var string|null $formError
 * @var list<array{id: string, name: string}> $departmentOptions
 * @var list<array<string, mixed>> $publishEvents
 * @var array{type: string, message: string}|null $flash
 */
$isEdit = ($jobPostingId ?? 0) > 0;
$jobForm = is_array($jobForm ?? null) ? $jobForm : JobPostingRepository::emptyForm();
$departmentOptions = is_array($departmentOptions ?? null) ? $departmentOptions : [];
$publishEvents = is_array($publishEvents ?? null) ? $publishEvents : [];
$statusLabels = JobPostingRepository::statusOptions();
$typeLabels = JobPostingRepository::employmentTypeOptions();
$publishStatusLabels = JobPostingRepository::publishStatusOptions();
$channelLabels = JobPostingRepository::channelOptions();
$xingReady = XingRecruitingSettings::isReady();
$xingStatusLabel = XingRecruitingSettings::statusLabel(XingRecruitingSettings::config());
$linkedinReady = LinkedInRecruitingSettings::isReady();
$linkedinStatusLabel = LinkedInRecruitingSettings::statusLabel(LinkedInRecruitingSettings::config());
$applyUrl = (string) ($jobForm['slug'] ?? '') !== ''
    ? JobPostingRepository::publicUrl((string) $jobForm['slug'])
    : JobPostingRepository::publicUrl();
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header">
    <?php
      View::partial('partials/back-nav', [
          'href' => '/app?page=hr-stellen',
          'label' => 'Zurück zu Stellen',
      ]);
    ?>
    <h1 class="dg-page-title"><?= $isEdit ? HrUiText::e('Stelle bearbeiten') : HrUiText::e('Neue Stelle') ?></h1>
    <p class="dg-lead"><?= HrUiText::e('Angaben für die öffentliche Bewerbungsseite. Xing und LinkedIn zeigen nur den Link dorthin — Bewerbungen landen immer im CRM.') ?></p>
    <?php if ($isEdit && (string) ($jobForm['status'] ?? '') === JobPostingRepository::STATUS_PUBLISHED && (string) ($jobForm['slug'] ?? '') !== '') : ?>
      <div class="dg-btn-row dg-mt-2">
        <a class="dg-button dg-button--small" href="<?= View::escape($applyUrl) ?>" target="_blank" rel="noopener"><?= HrUiText::e('Öffentliche Seite öffnen') ?></a>
      </div>
    <?php endif; ?>
  </header>

  <?php if (!empty($formError)) : ?>
    <div class="dg-flash dg-flash--error"><?= View::escape((string) $formError) ?></div>
  <?php endif; ?>

  <form method="post" action="/app?page=hr-stelle-form" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="job_posting_save" value="1">
    <?php if ($isEdit) : ?>
      <input type="hidden" name="id" value="<?= (int) $jobPostingId ?>">
    <?php endif; ?>

    <section class="dg-form-section">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Stelle') ?></h2>
      <div class="dg-form-grid">
        <label class="dg-field dg-field--wide">
          <span><?= HrUiText::e('Titel *') ?></span>
          <input type="text" name="title" value="<?= View::escape((string) ($jobForm['title'] ?? '')) ?>" required maxlength="191">
        </label>
        <?php
        $helpFieldPage = 'hr-stelle-form';
        $helpFieldTab = '';
        $helpFieldName = 'title';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= HrUiText::e('Kurz-URL (Slug)') ?></span>
          <input type="text" name="slug" value="<?= View::escape((string) ($jobForm['slug'] ?? '')) ?>" maxlength="191" placeholder="<?= HrUiText::e('wird aus dem Titel erzeugt') ?>">
          <span class="dg-field-hint">Leer lassen = automatisch aus dem Titel.</span>
        </label>
        <?php
        $helpFieldPage = 'hr-stelle-form';
        $helpFieldTab = '';
        $helpFieldName = 'slug';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= HrUiText::e('Ort') ?></span>
          <input type="text" name="location" value="<?= View::escape((string) ($jobForm['location'] ?? '')) ?>" maxlength="191">
        </label>
        <?php
        $helpFieldPage = 'hr-stelle-form';
        $helpFieldTab = '';
        $helpFieldName = 'location';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= HrUiText::e('Beschäftigungsart') ?></span>
          <select name="employment_type">
            <?php foreach ($typeLabels as $value => $label) : ?>
              <option value="<?= View::escape($value) ?>"<?= (string) ($jobForm['employment_type'] ?? '') === $value ? ' selected' : '' ?>><?= View::escape($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'hr-stelle-form';
        $helpFieldTab = '';
        $helpFieldName = 'employment_type';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= HrUiText::e('Status') ?></span>
          <select name="status">
            <?php foreach ($statusLabels as $value => $label) : ?>
              <option value="<?= View::escape($value) ?>"<?= (string) ($jobForm['status'] ?? '') === $value ? ' selected' : '' ?>><?= View::escape($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'hr-stelle-form';
        $helpFieldTab = '';
        $helpFieldName = 'status';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= HrUiText::e('Abteilung') ?></span>
          <select name="department_id">
            <option value=""><?= HrUiText::e('— optional —') ?></option>
            <?php foreach ($departmentOptions as $dept) : ?>
              <option value="<?= View::escape((string) ($dept['id'] ?? '')) ?>"<?= (string) ($jobForm['department_id'] ?? '') === (string) ($dept['id'] ?? '') ? ' selected' : '' ?>>
                <?= View::escape((string) ($dept['name'] ?? '')) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'hr-stelle-form';
        $helpFieldTab = '';
        $helpFieldName = 'department_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--wide">
          <span><?= HrUiText::e('Kurzbeschreibung') ?></span>
          <textarea name="summary" rows="3"><?= View::escape((string) ($jobForm['summary'] ?? '')) ?></textarea>
        </label>
        <?php
        $helpFieldPage = 'hr-stelle-form';
        $helpFieldTab = '';
        $helpFieldName = 'summary';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--wide">
          <span><?= HrUiText::e('Stellenbeschreibung') ?></span>
          <textarea name="body" rows="10"><?= View::escape((string) ($jobForm['body'] ?? '')) ?></textarea>
        </label>
        <?php
        $helpFieldPage = 'hr-stelle-form';
        $helpFieldTab = '';
        $helpFieldName = 'body';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </section>

    <section class="dg-form-section">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Anzeigen-Export') ?></h2>
      <p class="dg-muted"><?= HrUiText::e('Optional auf Xing oder LinkedIn ankündigen. Bewerben-URL bleibt immer die eigene Seite:') ?></p>
      <p><code><?= View::escape($applyUrl) ?></code></p>
      <div class="dg-form-grid">
        <label class="dg-field dg-field--checkbox">
          <span class="dg-checkbox">
            <input type="checkbox" name="export_xing" value="1"<?= !empty($jobForm['export_xing']) ? ' checked' : '' ?>>
            <span><?= HrUiText::e('Auf Xing veröffentlichen') ?></span>
          </span>
        </label>
        <?php
        $helpFieldPage = 'hr-stelle-form';
        $helpFieldTab = '';
        $helpFieldName = 'export_xing';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--checkbox">
          <span class="dg-checkbox">
            <input type="checkbox" name="export_linkedin" value="1"<?= !empty($jobForm['export_linkedin']) ? ' checked' : '' ?>>
            <span><?= HrUiText::e('Auf LinkedIn veröffentlichen') ?></span>
          </span>
        </label>
        <?php
        $helpFieldPage = 'hr-stelle-form';
        $helpFieldTab = '';
        $helpFieldName = 'export_linkedin';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <?php if ($isEdit) : ?>
        <div class="dg-form-grid dg-mt-3">
          <div class="dg-field">
            <span><?= HrUiText::e('Xing-Status') ?></span>
            <p class="dg-muted">
              <?= View::escape($publishStatusLabels[(string) ($jobForm['xing_publish_status'] ?? '')] ?? (string) ($jobForm['xing_publish_status'] ?? '—')) ?>
            </p>
            <?php if (trim((string) ($jobForm['xing_last_message'] ?? '')) !== '') : ?>
              <p class="dg-field-hint"><?= View::escape((string) $jobForm['xing_last_message']) ?></p>
            <?php endif; ?>
          </div>
          <div class="dg-field">
            <span><?= HrUiText::e('LinkedIn-Status') ?></span>
            <p class="dg-muted">
              <?= View::escape($publishStatusLabels[(string) ($jobForm['linkedin_publish_status'] ?? '')] ?? (string) ($jobForm['linkedin_publish_status'] ?? '—')) ?>
            </p>
            <?php if (trim((string) ($jobForm['linkedin_last_message'] ?? '')) !== '') : ?>
              <p class="dg-field-hint"><?= View::escape((string) $jobForm['linkedin_last_message']) ?></p>
            <?php endif; ?>
          </div>
        </div>
        <p class="dg-muted dg-mt-2">Xing: <?= View::escape($xingStatusLabel) ?></p>
        <p class="dg-muted">LinkedIn: <?= View::escape($linkedinStatusLabel) ?></p>
        <?php if (!$xingReady || !$linkedinReady) : ?>
          <div class="dg-btn-row dg-mt-2">
            <?php if (!$xingReady) : ?>
              <a class="dg-button dg-button--small" href="<?= View::escape(SettingsRegistry::tabUrl('xing-recruiting')) ?>"><?= HrUiText::e('Xing einrichten') ?></a>
            <?php endif; ?>
            <?php if (!$linkedinReady) : ?>
              <a class="dg-button dg-button--small" href="<?= View::escape(SettingsRegistry::tabUrl('linkedin-recruiting')) ?>"><?= HrUiText::e('LinkedIn einrichten') ?></a>
            <?php endif; ?>
          </div>
        <?php else : ?>
          <p class="dg-field-hint dg-mt-2"><?= HrUiText::e('Mit „Speichern und an … senden“ wird die Anzeige aktualisiert. Der Bewerben-Link bleibt die eigene Seite.') ?></p>
        <?php endif; ?>
      <?php endif; ?>
    </section>

    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Speichern') ?></button>
      <?php if ($isEdit && $xingReady) : ?>
        <button type="submit" class="dg-button" name="xing_publish_now" value="1"><?= HrUiText::e('Speichern und an Xing senden') ?></button>
      <?php endif; ?>
      <?php if ($isEdit && $linkedinReady) : ?>
        <button type="submit" class="dg-button" name="linkedin_publish_now" value="1"><?= HrUiText::e('Speichern und an LinkedIn senden') ?></button>
      <?php endif; ?>
      <a class="dg-button" href="/app?page=hr-stellen"><?= HrUiText::e('Abbrechen') ?></a>
    </div>
  </form>

  <?php if ($isEdit && $publishEvents !== []) : ?>
    <section class="dg-panel dg-mt-4">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Verlauf Anzeigen-Export') ?></h2>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr>
              <th><?= HrUiText::e('Zeit') ?></th>
              <th><?= HrUiText::e('Kanal') ?></th>
              <th><?= HrUiText::e('Art') ?></th>
              <th><?= HrUiText::e('Eintrag') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($publishEvents as $event) : ?>
              <?php
                $ch = (string) ($event['channel'] ?? '');
                $kind = (string) ($event['event_kind'] ?? '');
              ?>
              <tr>
                <td><?= View::escape(View::formatDateTimeLabel((string) ($event['created_at'] ?? ''))) ?></td>
                <td><?= View::escape($channelLabels[$ch] ?? $ch) ?></td>
                <td><?= View::escape(JobPostingRepository::publishEventKindLabel($kind)) ?></td>
                <td><?= View::escape((string) ($event['body'] ?? '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>
</div>
