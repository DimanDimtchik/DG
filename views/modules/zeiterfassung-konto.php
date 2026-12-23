<?php
/**
 * @var int|null $timeKontoContactId
 * @var string $timeKontoContactLabel
 * @var int $timeKontoBalanceMinutes
 * @var list<array<string, mixed>> $timeKontoLots
 * @var list<array<string, mixed>> $timeKontoCorrections
 * @var list<array<string, mixed>> $timeKontoReductions
 * @var list<array{id: int, label: string}> $timeKontoStaffOptions
 * @var array{type: string, message: string}|null $flash
 */
$contactId = (int) ($timeKontoContactId ?? 0);
$label = (string) ($timeKontoContactLabel ?? '');
$balance = (int) ($timeKontoBalanceMinutes ?? 0);
$lots = is_array($timeKontoLots ?? null) ? $timeKontoLots : [];
$corrections = is_array($timeKontoCorrections ?? null) ? $timeKontoCorrections : [];
$reductions = is_array($timeKontoReductions ?? null) ? $timeKontoReductions : [];
$staffOptions = is_array($timeKontoStaffOptions ?? null) ? $timeKontoStaffOptions : [];
?>
<div class="dg-wrap dg-zeiterfassung-konto">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title">Korrektur &amp; Überstundenkonto</h1>
      <p class="dg-lead"><?= HrUiText::e('Stempel-Originale unverändert · nur HR/Admin') ?></p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="/app?page=zeiterfassung"><?= HrUiText::e('Stempeluhr') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-monat"><?= HrUiText::e('Monatsblatt') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-team"><?= HrUiText::e('Team heute') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-schichten"><?= HrUiText::e('Schichtplan') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-lohnexport"><?= HrUiText::e('Lohn-Export') ?></a>
    </div>
  </header>

  <section class="dg-panel">
    <form method="get" action="/app" class="dg-form dg-form--inline">
      <input type="hidden" name="page" value="zeiterfassung-konto">
      <label class="dg-field">
        <span class="dg-field-label"><?= HrUiText::e('Mitarbeiter') ?></span>
        <select name="contact_id" required>
          <option value=""><?= HrUiText::e('— bitte wählen —') ?></option>
          <?php foreach ($staffOptions as $opt) : ?>
            <option value="<?= (int) $opt['id'] ?>"<?= (int) $opt['id'] === $contactId ? ' selected' : '' ?>>
              <?= View::escape((string) $opt['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'zeiterfassung-konto';
      $helpFieldTab = '';
      $helpFieldName = 'contact_id';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <button type="submit" class="dg-button"><?= HrUiText::e('Anzeigen') ?></button>
    </form>
  </section>

  <?php if ($contactId < 1) : ?>
    <div class="dg-flash dg-flash--warning"><?= HrUiText::e('Bitte Mitarbeiter wählen.') ?></div>
  <?php else : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= View::escape($label) ?></h2>
      <p class="dg-zeiterfassung-konto__balance">
        <strong><?= HrUiText::e('Überstunden-Saldo:') ?></strong>
        <?= View::escape(TimeClockService::formatMinutes($balance)) ?> h
      </p>
    </section>

    <div class="dg-zeiterfassung-konto__actions">
      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= HrUiText::e('Stempel-Korrektur') ?></h2>
        <p class="dg-field-hint">
          Passt nur die Ist-Minuten an (±). Originale Stempel bleiben; Audit-Eintrag + Begründung Pflicht.
          Nachweis empfohlen: WhatsApp-Screenshot (Bild) und/oder E-Mail als PDF.
        </p>
        <form method="post" action="/app?page=zeiterfassung-konto" class="dg-form" enctype="multipart/form-data">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="time_konto_action" value="correction">
          <input type="hidden" name="contact_id" value="<?= $contactId ?>">
          <div class="dg-form-grid">
            <label class="dg-field">
              <span class="dg-field-label"><?= HrUiText::e('Datum') ?></span>
              <input type="date" name="work_date" value="<?= View::escape(date('Y-m-d')) ?>" required>
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-konto';
            $helpFieldTab = '';
            $helpFieldName = 'work_date';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span class="dg-field-label"><?= HrUiText::e('Delta Minuten (+/−)') ?></span>
              <input type="number" name="delta_minutes" required step="1" min="-960" max="960" placeholder="<?= HrUiText::e('z. B. 15 oder -30') ?>">
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-konto';
            $helpFieldTab = '';
            $helpFieldName = 'delta_minutes';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field dg-field--wide">
              <span class="dg-field-label"><?= HrUiText::e('Begründung') ?></span>
              <input type="text" name="reason" required maxlength="500" minlength="5" placeholder="<?= HrUiText::e('z. B. vergessen auszustempeln, Nachweis …') ?>">
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-konto';
            $helpFieldTab = '';
            $helpFieldName = 'reason';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field dg-field--wide">
              <span class="dg-field-label"><?= HrUiText::e('Nachweis (Bilder / PDF, max. 5 × 10 MB)') ?></span>
              <input type="file" name="evidence[]" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" multiple>
              <span class="dg-field-hint"><?= HrUiText::e('JPG/PNG/WebP oder PDF — z. B. WhatsApp-Screenshot oder gespeicherte E-Mail.') ?></span>
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-konto';
            $helpFieldTab = '';
            $helpFieldName = 'evidence[]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <p class="dg-toolbar dg-mt-3">
            <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Korrektur buchen') ?></button>
          </p>
        </form>
      </section>

      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= HrUiText::e('Überstunden abbauen') ?></h2>
        <p class="dg-field-hint"><?= HrUiText::e('FIFO nach Ausgleichsfrist. Minijob / ohne overtime_allowed: gesperrt.') ?></p>
        <form method="post" action="/app?page=zeiterfassung-konto" class="dg-form">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="time_konto_action" value="reduce">
          <input type="hidden" name="contact_id" value="<?= $contactId ?>">
          <div class="dg-form-grid">
            <label class="dg-field">
              <span class="dg-field-label"><?= HrUiText::e('Minuten abbauen') ?></span>
              <input type="number" name="minutes" required min="1" max="6000" step="1">
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-konto';
            $helpFieldTab = '';
            $helpFieldName = 'minutes';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field dg-field--wide">
              <span class="dg-field-label"><?= HrUiText::e('Begründung') ?></span>
              <input type="text" name="reason" required maxlength="500" minlength="5">
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-konto';
            $helpFieldTab = '';
            $helpFieldName = 'reason';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <p class="dg-toolbar dg-mt-3">
            <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Abbau buchen') ?></button>
          </p>
        </form>
      </section>
    </div>

    <?php if ($lots !== []) : ?>
      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= HrUiText::e('Offene Lots') ?></h2>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= HrUiText::e('Angesammelt') ?></th>
                <th class="dg-table__num"><?= HrUiText::e('Rest') ?></th>
                <th><?= HrUiText::e('Frist') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($lots as $lot) : ?>
                <tr>
                  <td><?= View::escape(View::formatDateLabel((string) ($lot['accrued_date'] ?? ''))) ?></td>
                  <td class="dg-table__num"><?= View::escape((string) ($lot['remaining_display'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($lot['expires_display'] ?? '')) ?><?= !empty($lot['is_overdue']) ? ' (überfällig)' : '' ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($corrections !== []) : ?>
      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= HrUiText::e('Letzte Korrekturen') ?></h2>
        <ul class="dg-list">
          <?php foreach ($corrections as $c) : ?>
            <?php
              $atts = is_array($c['attachments'] ?? null) ? $c['attachments'] : [];
              $corrId = (int) ($c['id'] ?? 0);
            ?>
            <li>
              <?= View::escape(View::formatDateLabel((string) ($c['work_date'] ?? ''))) ?>:
              <?= View::escape(TimeClockService::formatSignedCorrection((int) ($c['delta_worked_minutes'] ?? 0))) ?> min
              — <?= View::escape((string) ($c['reason'] ?? '')) ?>
              <span class="dg-muted">(<?= View::escape(View::formatDateTimeLabel((string) ($c['created_at'] ?? ''))) ?>)</span>
              <?php if ($atts !== []) : ?>
                <ul class="dg-list dg-zeiterfassung-konto__atts">
                  <?php foreach ($atts as $att) : ?>
                    <li>
                      <a href="/app?page=zeiterfassung-konto&amp;contact_id=<?= $contactId ?>&amp;download_attachment=<?= (int) ($att['id'] ?? 0) ?>">
                        <?= View::escape((string) ($att['original_name'] ?? 'Nachweis')) ?>
                      </a>
                      <span class="dg-muted">
                        (<?= View::escape((string) ($att['mime'] ?? '')) ?>
                        · <?= (int) round(((int) ($att['size_bytes'] ?? 0)) / 1024) ?> KB)
                      </span>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php elseif ($corrId > 0) : ?>
                <span class="dg-muted"> <?= HrUiText::e('— kein Nachweis hinterlegt') ?></span>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <?php if ($reductions !== []) : ?>
      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= HrUiText::e('Letzte Abbau-Buchungen') ?></h2>
        <ul class="dg-list">
          <?php foreach ($reductions as $r) : ?>
            <li>
              <?= View::escape(TimeClockService::formatMinutes((int) ($r['minutes'] ?? 0))) ?> h
              — <?= View::escape((string) ($r['reason'] ?? '')) ?>
              <span class="dg-muted">(<?= View::escape(View::formatDateTimeLabel((string) ($r['created_at'] ?? ''))) ?>)</span>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
  <?php endif; ?>
</div>
