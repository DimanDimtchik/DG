<?php
/**
 * Jahresabschluss: Geschäftsjahr abschließen und Salden ins Folgejahr übertragen.
 *
 * @var int $jaYear
 * @var list<int> $ledgerYears
 * @var array{income: float, expense: float, result: float} $jaPreview
 * @var array<int, array{year: int, status: string, closed_at: ?string, note: string}> $fiscalYears
 * @var string $jaYearStatus
 * @var list<array{id: string, label: string, status: string, detail: string, href: string}> $closeChecklist
 * @var array{done: int, total: int, errors: int, warnings: int} $closeSummary
 * @var bool $canCloseYear
 * @var bool $isDiyMode
 * @var bool $isAdmin
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$year = (int) ($jaYear ?? (int) date('Y'));
$years = $ledgerYears ?? [(int) date('Y')];
$preview = $jaPreview ?? ['income' => 0.0, 'expense' => 0.0, 'result' => 0.0];
$rows = $fiscalYears ?? [];
$status = (string) ($jaYearStatus ?? 'open');
$checklist = $closeChecklist ?? [];
$summary = $closeSummary ?? ['done' => 0, 'total' => 0, 'errors' => 0, 'warnings' => 0];
$canClose = (bool) ($canCloseYear ?? false);
$diy = (bool) ($isDiyMode ?? false);
$isAdmin = (bool) ($isAdmin ?? false);
$companyExt = CompanyExtendedSettings::config();
$companyType = strtolower(trim((string) ($companyExt['company_type'] ?? '')));
$gewinnermittlung = strtolower(trim((string) ($companyExt['gewinnermittlung'] ?? '')));
$bilanzCompanyTypes = ['gmbh', 'gmbh_igr', 'gmbh_co_kg', 'ug', 'ug_igr', 'ltd', 'eg'];
$isBilanzFirm = $gewinnermittlung === 'bilanz' || in_array($companyType, $bilanzCompanyTypes, true);
$showEuerExport = $diy && !$isBilanzFirm;
$fmt = static fn (float $v): string => number_format($v, 2, ',', '.');
$baseUrl = '/app?page=buchhaltung-jahresabschluss';
?>
<div class="dg-wrap dg-buchhaltung-jahresabschluss">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= AccountingUiText::e('Jahresabschluss') ?></h1>
      <p class="dg-lead">
        Geschäftsjahr sperren und Saldenvortrag der Bestandskonten ins Folgejahr übertragen.
        <?php if ($isBilanzFirm) : ?>
          Für <strong><?= AccountingUiText::e('Bilanz / Kapitalgesellschaft') ?></strong> gilt dieser Assistent als operative Jahressperre —
          nicht als Ersatz für E-Bilanz, KSt oder GewSt.
        <?php elseif ($diy) : ?>
          <strong><?= AccountingUiText::e('DIY-Assistent') ?></strong> — auch ohne Steuerberater (EÜR).
        <?php endif; ?>
      </p>
    </div>
    <div class="dg-page-header__actions">
      <a class="dg-button" href="/app?page=buchhaltung-kontenuebersicht&amp;year=<?= (int) $year ?>"><?= AccountingUiText::e('Kontenübersicht') ?></a>
      <a class="dg-button" href="/app?page=buchhaltung-ustva&amp;year=<?= (int) $year ?>"><?= AccountingUiText::e('UStVA') ?></a>
      <?php if ($showEuerExport) : ?>
        <a class="dg-button" href="/app?page=buchhaltung-ustva&amp;year=<?= (int) $year ?>&amp;download=euer"><?= AccountingUiText::e('EÜR-CSV') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($dbConnected && $isBilanzFirm) : ?>
    <div class="dg-panel dg-panel--notice">
      <p>
        Firmendaten: Gewinnermittlung <strong><?= AccountingUiText::e('Bilanz') ?></strong>
        <?php if ($companyType !== '') : ?>
          / Rechtsform <strong><?= View::escape(CompanyTypes::labels()[$companyType] ?? $companyType) ?></strong>
        <?php endif; ?>.
        Hier prüfen Sie Checkliste, UStVA und Jahressperre/Saldenvortrag.
        E-Bilanz, Körperschaftsteuer und Gewerbesteuer sind <strong>nicht</strong> Bestandteil dieses Assistenten —
        dafür bitte Steuerberater oder eine spätere Ausbaustufe nutzen.
        <?php if ($diy) : ?>
          Optional:
          <a href="/app?page=einstellungen&amp;tab=steuerkanzlei"><?= AccountingUiText::e('Einstellungen → Steuerkanzlei') ?></a>
          für DATEV/Agenda-Exporte.
        <?php endif; ?>
      </p>
    </div>
  <?php elseif ($diy && $dbConnected) : ?>
    <div class="dg-panel dg-panel--notice">
      <p>
        Keine Steuerkanzlei hinterlegt? Kein Problem — prüfen Sie die Checkliste, exportieren Sie UStVA/EÜR für ELSTER
        und schließen Sie das Jahr erst ab, wenn alles stimmt. Alternativ können Sie in
        <a href="/app?page=einstellungen&amp;tab=steuerkanzlei"><?= AccountingUiText::e('Einstellungen → Steuerkanzlei') ?></a> eine Kanzlei verknüpfen
        und DATEV/Agenda-Exporte nutzen.
      </p>
    </div>
  <?php endif; ?>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= AccountingUiText::e('Datenbank nicht verbunden — Jahresabschluss nicht verfügbar.') ?></div>
  <?php endif; ?>

  <form class="dg-panel dg-ledger-filters" method="get" action="/app">
    <input type="hidden" name="page" value="buchhaltung-jahresabschluss">
    <div class="dg-form-grid dg-form-grid--compact">
      <label class="dg-field">
        <span><?= AccountingUiText::e('Geschäftsjahr') ?></span>
        <select name="year" onchange="this.form.submit()">
          <?php foreach ($years as $y) : ?>
            <option value="<?= (int) $y ?>"<?= $year === (int) $y ? ' selected' : '' ?>><?= (int) $y ?></option>
          <?php endforeach; ?>
        </select>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-jahresabschluss';
        $helpFieldTab = '';
        $helpFieldName = 'year';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
    </div>
  </form>

  <?php if ($status !== 'closed' && $checklist !== []) : ?>
    <section class="dg-panel dg-year-close-checklist">
      <h2 class="dg-subsection-title">
        Abschluss-Checkliste
        <span class="dg-badge"><?= (int) $summary['done'] ?> / <?= (int) $summary['total'] ?> erfüllt</span>
      </h2>
      <ul>
        <?php
        $helpFieldPage = 'buchhaltung-jahresabschluss';
        $helpFieldTab = '';
        $helpFieldName = 'na_note';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <?php foreach ($checklist as $item) : ?>
          <?php
            $itemStatus = (string) ($item['status'] ?? '');
            $badgeClass = match ($itemStatus) {
                'ok' => 'dg-badge--ok',
                'warn' => 'dg-badge--pending',
                default => 'dg-badge--error',
            };
          ?>
          <li>
            <span class="dg-badge <?= $badgeClass ?>"><?= $itemStatus === 'ok' ? 'OK' : ($itemStatus === 'warn' ? 'Hinweis' : 'Offen') ?></span>
            <strong><?= View::escape((string) ($item['label'] ?? '')) ?></strong>
            — <?= View::escape((string) ($item['detail'] ?? '')) ?>
            <?php if (($item['href'] ?? '') !== '') : ?>
              <a href="<?= View::escape((string) $item['href']) ?>"><?= AccountingUiText::e('Prüfen') ?></a>
            <?php endif; ?>
            <?php if (!empty($item['allow_na']) && $dbConnected) : ?>
              <form method="post" action="<?= View::escape($baseUrl) ?>" class="dg-form dg-form--inline dg-mt-1">
                <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                <input type="hidden" name="year" value="<?= (int) $year ?>">
                <input type="hidden" name="checklist_item" value="<?= View::escape((string) ($item['id'] ?? '')) ?>">
                <input type="text" name="na_note" maxlength="255" placeholder="<?= AccountingUiText::e('Grund n. a. (optional)') ?>" style="min-width:12rem">
                <button type="submit" name="fiscal_close_mark_na" value="1" class="dg-button dg-button--small"><?= AccountingUiText::e('Als n. a. markieren') ?></button>
              </form>
            <?php elseif (!empty($item['na_marked']) && $dbConnected) : ?>
              <form method="post" action="<?= View::escape($baseUrl) ?>" class="dg-toolbar__inline-form">
                <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                <input type="hidden" name="year" value="<?= (int) $year ?>">
                <input type="hidden" name="checklist_item" value="<?= View::escape((string) ($item['id'] ?? '')) ?>">
                <button type="submit" name="fiscal_close_clear_na" value="1" class="dg-button dg-button--small">n. a. aufheben</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ((int) ($summary['errors'] ?? 0) > 0) : ?>
        <p class="dg-flash dg-flash--warning"><?= AccountingUiText::e('Bitte alle rot markierten Punkte beheben, bevor Sie das Jahr abschließen.') ?></p>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <section class="dg-panel dg-year-close">
    <h2 class="dg-subsection-title">
      Geschäftsjahr <?= (int) $year ?>
      <span class="dg-badge <?= $status === 'closed' ? 'dg-badge--muted' : 'dg-badge--ok' ?>"><?= $status === 'closed' ? 'abgeschlossen' : 'offen' ?></span>
    </h2>

    <dl class="dg-year-close__figures">
      <div><dt><?= AccountingUiText::e('Erträge') ?></dt><dd class="dg-table__num"><?= View::escape($fmt((float) $preview['income'])) ?> €</dd></div>
      <div><dt><?= AccountingUiText::e('Aufwendungen') ?></dt><dd class="dg-table__num"><?= View::escape($fmt((float) $preview['expense'])) ?> €</dd></div>
      <div class="dg-year-close__result">
        <dt><?= $preview['result'] >= 0 ? 'Überschuss' : 'Fehlbetrag' ?></dt>
        <dd class="dg-table__num"><strong><?= View::escape($fmt((float) $preview['result'])) ?> €</strong></dd>
      </div>
    </dl>

    <p class="dg-field-hint">
      Beim Abschluss werden GuV-Konten auf das Ergebniskonto umgebucht, danach die Salden der Bestandskonten
      (Aktiva/Passiva) als Saldenvortrag zum 01.01.<?= (int) $year + 1 ?> ins Folgejahr gebucht.
      Erfolgskonten beginnen im neuen Jahr bei 0. Abgeschlossene Jahre sind für Belege gesperrt.
    </p>

    <?php if ($isAdmin && $dbConnected) : ?>
      <div class="dg-year-close__actions">
        <?php if ($status === 'closed') : ?>
          <form method="post" action="<?= View::escape($baseUrl) ?>" onsubmit="return confirm('Abschluss <?= (int) $year ?> zurücknehmen? Die Saldenvorträge in <?= (int) $year + 1 ?> werden gelöscht.');">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="year" value="<?= (int) $year ?>">
            <button type="submit" name="fiscal_year_reopen" value="1" class="dg-button"><?= AccountingUiText::e('Abschluss zurücknehmen') ?></button>
          </form>
        <?php else : ?>
          <form method="post" action="<?= View::escape($baseUrl) ?>" onsubmit="return confirm('Geschäftsjahr <?= (int) $year ?> abschließen und Salden nach <?= (int) $year + 1 ?> übertragen?');">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="year" value="<?= (int) $year ?>">
            <button type="submit" name="fiscal_year_close" value="1" class="dg-button dg-button--primary"<?= !$canClose ? ' disabled title="Checkliste nicht erfüllt"' : '' ?>><?= AccountingUiText::e('Jahr abschließen') ?></button>
          </form>
        <?php endif; ?>
      </div>
    <?php elseif (!$isAdmin) : ?>
      <p class="dg-muted"><?= AccountingUiText::e('Nur Administratoren können den Jahresabschluss durchführen.') ?></p>
    <?php endif; ?>
  </section>

  <?php if ($rows !== []) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Geschäftsjahre') ?></h2>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr><th><?= AccountingUiText::e('Jahr') ?></th><th><?= AccountingUiText::e('Status') ?></th><th><?= AccountingUiText::e('Abgeschlossen am') ?></th></tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r) : ?>
              <tr>
                <td><a href="<?= View::escape($baseUrl . '&year=' . (int) $r['year']) ?>"><?= (int) $r['year'] ?></a></td>
                <td>
                  <span class="dg-badge <?= $r['status'] === 'closed' ? 'dg-badge--muted' : 'dg-badge--ok' ?>"><?= $r['status'] === 'closed' ? 'abgeschlossen' : 'offen' ?></span>
                </td>
                <td><?= View::escape(View::formatDateTimeDeLabel($r['closed_at'] !== null ? (string) $r['closed_at'] : '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>
</div>
