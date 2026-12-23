<?php
/**
 * @var array<string, mixed> $voucherBoard
 * @var array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int, gross_sum?: float} $voucherList
 * @var string $voucherSearch
 * @var int $voucherYear
 * @var AccountingPeriodFilter $voucherPeriod
 * @var int $voucherDraftCount
 * @var array<string, mixed> $voucherImportPending
 * @var array{
 *   items?: list<array<string, mixed>>,
 *   total?: int,
 *   gap_filter?: string,
 *   status_filter?: string,
 *   gap_counts?: array{any?: int, contact?: int, amount?: int, date?: int, file?: int},
 *   status_counts?: array{open?: int, reviewed?: int, hidden?: int}
 * } $voucherImportReview
 * @var array<string, mixed>|null $voucherTableImportStaging
 * @var bool $voucherTableImportNeedsTreatAll
 * @var list<int> $voucherYears
 * @var array<int, int> $voucherFileCounts
 * @var bool $dbConnected
 * @var bool $canEdit
 * @var array{type: string, message: string}|null $flash
 */
$board = is_array($voucherBoard ?? null) ? $voucherBoard : [];
$list = $voucherList ?? ($board['list'] ?? ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 25, 'total_pages' => 1, 'gross_sum' => 0.0]);
$search = (string) ($board['search'] ?? ($voucherSearch ?? ''));
$year = (int) ($voucherYear ?? (int) date('Y'));
$period = $voucherPeriod ?? AccountingPeriodFilter::fromRequest(['year' => $year]);
$draftCount = (int) ($voucherDraftCount ?? 0);
$importPending = is_array($voucherImportPending ?? null) ? $voucherImportPending : [];
$years = $voucherYears ?? [(int) date('Y')];
$sections = is_array($board['sections'] ?? null) ? $board['sections'] : [];
$chips = is_array($board['chips'] ?? null) ? $board['chips'] : [];
$invoiceKindChips = is_array($board['invoice_kind_chips'] ?? null) ? $board['invoice_kind_chips'] : [];
$payChips = is_array($board['pay_chips'] ?? null) ? $board['pay_chips'] : [];
$contacts = is_array($board['contacts'] ?? null) ? $board['contacts'] : [];
$section = (string) ($board['section'] ?? VoucherBelegeBoard::SECTION_ACTION);
$contactId = (int) ($board['contact_id'] ?? 0);
$amountMin = (string) ($board['amount_min'] ?? '');
$amountMax = (string) ($board['amount_max'] ?? '');
$actionableOnly = !empty($board['actionable_only']);
$actionTotal = (int) ($board['action_total'] ?? 0);
$orderOverdueHint = is_array($board['order_overdue_hint'] ?? null) ? $board['order_overdue_hint'] : null;
$orderOverdueUser = ($user ?? null) instanceof User
    ? $user
    : (class_exists('AuthService') ? AuthService::user() : null);
if (
    $orderOverdueHint !== null
    && $orderOverdueUser instanceof User
    && class_exists('MenuRegistry')
    && !MenuRegistry::canAccess($orderOverdueUser, 'auftraege')
) {
    $orderOverdueHint = null;
}
$belegeFocus = VoucherBelegeBoard::sanitizeFocus((string) ($board['focus'] ?? ($belegeFocus ?? '')));
$isDienstleistungenFocus = $belegeFocus === VoucherBelegeBoard::FOCUS_DIENSTLEISTUNGEN;
$baseUrl = '/app?page=buchhaltung-belege' . ($isDienstleistungenFocus ? '&focus=dienstleistungen' : '');
$hasActiveFilters = $search !== '' || $contactId > 0 || $amountMin !== '' || $amountMax !== '' || $actionableOnly
    || !$period->isFullYear() || $period->month !== null;
$canEdit = (bool) ($canEdit ?? false);
$fileCounts = is_array($voucherFileCounts ?? null) ? $voucherFileCounts : [];

$perPageKey = (string) ($list['per_page_key'] ?? ListPagination::DEFAULT);
$boardUrl = static function (array $overrides = []) use ($board, $period, $perPageKey): string {
    $base = [
        'date_from' => $period->dateFrom,
        'date_to' => $period->dateTo,
        'year' => $period->year,
        'month' => $period->month,
        'date_from_raw' => (!$period->isFullYear() || $period->month !== null) ? $period->dateFrom : '',
        'date_to_raw' => (!$period->isFullYear() || $period->month !== null) ? $period->dateTo : '',
        'search' => (string) ($board['search'] ?? ''),
        'contact_id' => (int) ($board['contact_id'] ?? 0),
        'amount_min' => ($board['amount_min'] ?? '') !== '' ? $board['amount_min'] : null,
        'amount_max' => ($board['amount_max'] ?? '') !== '' ? $board['amount_max'] : null,
        '_year' => $period->year,
        '_month' => $period->month,
        '_date_from_raw' => (!$period->isFullYear() || $period->month !== null) ? $period->dateFrom : '',
        '_date_to_raw' => (!$period->isFullYear() || $period->month !== null) ? $period->dateTo : '',
        '_focus' => (string) ($board['focus'] ?? ''),
    ];

    return VoucherBelegeBoard::url($base, array_merge([
        'section' => (string) ($board['section'] ?? VoucherBelegeBoard::SECTION_ACTION),
        'status' => (string) ($board['status'] ?? ''),
        'invoice_kind' => (string) ($board['invoice_kind'] ?? ''),
        'pay' => (string) ($board['pay'] ?? ''),
        'actionable_only' => !empty($board['actionable_only']) ? '1' : '',
        'per_page' => $perPageKey,
    ], $overrides));
};
?>
<div class="dg-wrap dg-buchhaltung-belege">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= $isDienstleistungenFocus ? OrderUiText::shown('Auftrag/Angebot') : OrderUiText::shown('Belege') ?></h1>
      <p class="dg-lead">
        <?= $isDienstleistungenFocus
            ? OrderUiText::shown('Angebote und Aufträge — Planung')
            : OrderUiText::shown('Belegkette nach Dokumentart') ?> —
        <?= (int) ($list['total'] ?? 0) ?> <?= OrderUiText::e('in dieser Ansicht') ?> · <?= View::escape($period->label) ?>
        <?php if ($actionTotal > 0) : ?>
          · <a href="<?= View::escape($boardUrl(['section' => VoucherBelegeBoard::SECTION_ACTION, 'status' => '', 'page' => 1])) ?>"><?= (int) $actionTotal ?> <?= OrderUiText::e('handlungsbedürftig') ?></a>
        <?php endif; ?>
      </p>
    </div>
    <?php if ($canEdit && $dbConnected) : ?>
      <?php if ($isDienstleistungenFocus) : ?>
        <a class="dg-button dg-button--primary" href="/app?page=buchhaltung-beleg-form&amp;action=new&amp;voucher_type=income&amp;document_kind=work_order&amp;focus=dienstleistungen"><?= OrderUiText::e('Neues Auftrag/Angebot') ?></a>
        <a class="dg-button" href="/app?page=buchhaltung-belege"><?= OrderUiText::e('Alle Belege') ?></a>
      <?php else : ?>
        <a class="dg-button dg-button--primary" href="/app?page=buchhaltung-beleg-form&amp;action=new"><?= OrderUiText::e('Neuer Beleg') ?></a>
      <?php endif; ?>
    <?php endif; ?>
  </header>

  <?php if ($isDienstleistungenFocus) : ?>
    <div class="dg-flash dg-flash--info">
      <?= OrderUiText::e('Dienstleistungen — Fokus Auftrag und Angebot.') ?>
      <?= OrderUiText::e('Vollständige Belege (Rechnung & Co.):') ?>
      <a href="/app?page=buchhaltung-belege"><?= OrderUiText::e('Buchhaltung → Belege') ?></a>.
    </div>
  <?php endif; ?>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= OrderUiText::e('Datenbank nicht verbunden. Belege können erst nach Konfiguration unter') ?>
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= OrderUiText::e('Einstellungen → Datenbank') ?></a> <?= OrderUiText::e('erfasst werden.') ?>
    </div>
  <?php endif; ?>

  <?php if ($draftCount > 0) : ?>
    <div class="dg-flash dg-flash--info">
      <?= (int) $draftCount ?> <?= $draftCount === 1 ? OrderUiText::e('Beleg-Entwurf') : OrderUiText::e('Beleg-Entwürfe') ?>
      <?php if (($importPending['status'] ?? '') !== '' && ($importPending['status'] ?? '') !== 'todo') : ?>
        <?= OrderUiText::e('aus dem Beleg-Import') ?>
      <?php endif; ?>
      — <?= OrderUiText::e('bitte Kontakt, Betrag und Konto ergänzen.') ?>
      <a href="#dg-belege-import-review"><?= View::escape(OrderUiText::shown(VoucherDraftImportService::userPhraseReviewDrafts())) ?></a>
      ·
      <a href="<?= View::escape($boardUrl(['section' => VoucherBelegeBoard::SECTION_ACTION, 'status' => 'drafts', 'page' => 1])) ?>"><?= OrderUiText::e('Entwürfe im Handlungsbedarf') ?></a>
    </div>
  <?php endif; ?>

  <?php
    $voucherTableAttention = null;
    if (
        $canEdit
        && $dbConnected
        && !$isDienstleistungenFocus
        && is_array($voucherTableImportStaging ?? null)
    ) {
        $voucherTableAttention = VoucherTableImportService::openImportAttentionSummary(
            $voucherTableImportStaging
        );
    }
  ?>
  <?php if (is_array($voucherTableAttention)) : ?>
    <div class="dg-flash dg-flash--warning">
      Tabellenimport noch offen
      <?php if ($voucherTableAttention['filename'] !== '') : ?>
        (<?= View::escape($voucherTableAttention['filename']) ?>)
      <?php endif; ?>:
      <?php if ((int) $voucherTableAttention['open_total'] > 0) : ?>
        <?= (int) $voucherTableAttention['open_total'] ?> offene Prüfpunkt<?= (int) $voucherTableAttention['open_total'] === 1 ? '' : 'e' ?>.
      <?php else : ?>
        keine offenen Pflichtprüfungen — Speichern oder Verwerfen möglich.
      <?php endif; ?>
      <a href="#dg-belege-table-import"><?= OrderUiText::e('Zur Tabellenprüfung') ?></a>
    </div>
  <?php endif; ?>

  <?php if ($canEdit && $dbConnected && !$isDienstleistungenFocus) : ?>
    <div class="dg-stack dg-mb-4">
      <section class="dg-panel" id="dg-belege-crm-import">
        <h2><?= OrderUiText::e('Belege importieren') ?></h2>
        <p class="dg-muted">
          PDF, Bilder oder E-Rechnung (XML) — optional als ZIP. Pro Datei entsteht ein Entwurf mit Anhang — ohne automatische Buchung.
          Danach <?= View::escape(VoucherDraftImportService::userPhraseReviewDrafts()) ?> (Kontakt, Betrag, Konto ergänzen).
        </p>
        <form class="dg-form" method="post" action="/app?page=buchhaltung-belege" enctype="multipart/form-data">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="crm_beleg_import" value="1">
          <div class="dg-form-grid">
            <label class="dg-field">
              <span><?= OrderUiText::e('Dateien') ?></span>
              <input
                type="file"
                name="beleg_files[]"
                accept="<?= View::escape(VoucherDraftImportService::acceptAttribute()) ?>"
                multiple
                required
              >
            </label>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'beleg_files[]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
          </div>
          <p class="dg-field-hint">
            <?= OrderUiText::e('Erlaubt: PDF, JPG, PNG, WEBP, GIF, XML sowie ZIP (max. 40 Dateien je Upload, ZIP max. 100&nbsp;MB).') ?>
          </p>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Entwürfe anlegen') ?></button>
          </div>
        </form>
      </section>

      <?php
        View::partial('partials/belege-table-import', [
            'canEdit' => $canEdit,
            'dbConnected' => $dbConnected,
            'isDienstleistungenFocus' => $isDienstleistungenFocus,
            'voucherTableImportStaging' => $voucherTableImportStaging ?? null,
            'voucherTableImportNeedsTreatAll' => !empty($voucherTableImportNeedsTreatAll),
        ]);
      ?>
    </div>
  <?php endif; ?>

  <?php
    View::partial('partials/belege-import-review', [
        'voucherImportReview' => $voucherImportReview ?? null,
        'dbConnected' => $dbConnected,
        'isDienstleistungenFocus' => $isDienstleistungenFocus,
        'canEdit' => $canEdit,
    ]);
  ?>

  <form class="dg-buchhaltung-belege__filters dg-panel" method="get" action="/app" id="dg-belege-filter-form">
    <input type="hidden" name="page" value="buchhaltung-belege">
    <input type="hidden" name="section" value="<?= View::escape($section) ?>">
    <?php if ($isDienstleistungenFocus) : ?>
      <input type="hidden" name="focus" value="dienstleistungen">
    <?php endif; ?>
    <?php if ((string) ($board['status'] ?? '') !== '') : ?>
      <input type="hidden" name="status" value="<?= View::escape((string) $board['status']) ?>">
    <?php endif; ?>
    <?php if ((string) ($board['invoice_kind'] ?? '') !== '') : ?>
      <input type="hidden" name="invoice_kind" value="<?= View::escape((string) $board['invoice_kind']) ?>">
    <?php endif; ?>
    <?php if ((string) ($board['pay'] ?? '') !== '') : ?>
      <input type="hidden" name="pay" value="<?= View::escape((string) $board['pay']) ?>">
    <?php endif; ?>
    <div class="dg-form-grid dg-form-grid--compact">
      <?php View::render('partials/accounting-period-filter', [
          'period' => $period,
          'pageSlug' => 'buchhaltung-belege',
          'years' => $years,
      ]); ?>
      <label class="dg-field">
        <span><?= OrderUiText::e('Kunde / Kontakt') ?></span>
        <select name="contact_id" id="dg-voucher-contact-filter">
          <option value="0"><?= OrderUiText::e('Alle Kontakte') ?></option>
          <?php foreach ($contacts as $c) : ?>
            <option value="<?= (int) $c['id'] ?>"<?= $contactId === (int) $c['id'] ? ' selected' : '' ?>><?= View::escape((string) $c['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-belege';
        $helpFieldTab = '';
        $helpFieldName = 'contact_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= OrderUiText::e('Betrag von') ?></span>
        <input type="number" name="amount_min" step="0.01" min="0" value="<?= View::escape($amountMin) ?>" placeholder="0,00">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-belege';
        $helpFieldTab = '';
        $helpFieldName = 'amount_min';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= OrderUiText::e('Betrag bis') ?></span>
        <input type="number" name="amount_max" step="0.01" min="0" value="<?= View::escape($amountMax) ?>" placeholder="…">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-belege';
        $helpFieldTab = '';
        $helpFieldName = 'amount_max';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field dg-field--wide">
        <span><?= OrderUiText::e('Suche') ?></span>
        <input type="search" name="s" value="<?= View::escape($search) ?>" placeholder="<?= OrderUiText::e('Lieferant, Rechnungsnr., Buchungstext, Konto …') ?>">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-belege';
        $helpFieldTab = '';
        $helpFieldName = 's';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field dg-field--checkbox dg-field--check">
        <span class="dg-visually-hidden"><?= OrderUiText::e('Nur Handlungsbedarf') ?></span>
        <label class="dg-checkbox">
          <input type="checkbox" name="actionable" value="1"<?= $actionableOnly ? ' checked' : '' ?>>
          <?= OrderUiText::e('Nur handlungsbedürftig') ?>
        </label>
      </label>
          <?php
          $helpFieldPage = 'buchhaltung-belege';
          $helpFieldTab = '';
          $helpFieldName = 'actionable';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
      <div class="dg-field dg-field--actions">
        <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Filtern') ?></button>
        <?php if ($hasActiveFilters) : ?>
          <a class="dg-button" href="<?= View::escape($baseUrl . '&year=' . $year . '&section=' . rawurlencode($section)) ?>"><?= OrderUiText::e('Zurücksetzen') ?></a>
        <?php endif; ?>
      </div>
    </div>
  </form>

  <div class="dg-belege-board dg-dept-accordion" id="dg-belege-board">
    <?php foreach ($sections as $sec) : ?>
      <?php
        $isOpen = !empty($sec['is_open']);
        $secId = (string) ($sec['id'] ?? '');
        $secCount = (int) ($sec['count'] ?? 0);
        $secGross = (float) ($sec['gross_sum'] ?? 0);
      ?>
      <section class="dg-dept-card dg-belege-board__section<?= $isOpen ? ' is-open' : '' ?>" data-belege-section="<?= View::escape($secId) ?>">
        <header class="dg-dept-accordion__header">
          <a class="dg-dept-accordion__trigger" href="<?= View::escape((string) ($sec['url'] ?? '#')) ?>" aria-expanded="<?= $isOpen ? 'true' : 'false' ?>">
            <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
            <span class="dg-dept-accordion__label">
              <strong class="dg-dept-accordion__title">
                <?= View::escape(OrderUiText::shown((string) ($sec['label'] ?? ''))) ?>
                <span class="dg-belege-board__count<?= $secId === VoucherBelegeBoard::SECTION_ACTION && $secCount > 0 ? ' dg-belege-board__count--alert' : '' ?>"><?= $secCount ?></span>
              </strong>
              <span class="dg-dept-accordion__meta">
                <?= View::escape(OrderUiText::shown((string) ($sec['meta'] ?? ''))) ?>
                <?php if ($secCount > 0) : ?>
                  · <?= OrderUiText::e('Summe') ?> <?= View::escape(VoucherRepository::formatMoney($secGross)) ?> €
                <?php endif; ?>
              </span>
            </span>
          </a>
        </header>

        <?php if ($isOpen) : ?>
          <div class="dg-dept-accordion__panel dg-belege-board__panel">
            <?php if ($secId === VoucherBelegeBoard::SECTION_ACTION && is_array($orderOverdueHint)) : ?>
              <div class="dg-flash dg-flash--warning">
                <?= View::escape(OrderUiText::message((string) ($orderOverdueHint['text'] ?? ''))) ?>
                <a class="dg-button dg-button--small" href="<?= View::escape((string) ($orderOverdueHint['href'] ?? '/app?page=auftraege&ueberfaellig=1')) ?>"><?= OrderUiText::e('Überfällige Aufträge') ?></a>
              </div>
            <?php endif; ?>
            <?php if ($chips !== []) : ?>
              <div class="dg-belege-board__chips" role="tablist" aria-label="<?= OrderUiText::e('Statusfilter') ?>">
                <?php foreach ($chips as $chip) : ?>
                  <a class="dg-belege-chip<?= !empty($chip['active']) ? ' is-active' : '' ?>"
                     href="<?= View::escape((string) ($chip['url'] ?? '#')) ?>"
                     role="tab"
                     aria-selected="<?= !empty($chip['active']) ? 'true' : 'false' ?>">
                    <?= View::escape(OrderUiText::shown((string) ($chip['label'] ?? ''))) ?>
                    <span class="dg-belege-chip__count"><?= (int) ($chip['count'] ?? 0) ?></span>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php if ($invoiceKindChips !== []) : ?>
              <div class="dg-belege-board__chips dg-belege-board__chips--secondary" role="tablist" aria-label="<?= OrderUiText::e('Rechnungsart') ?>">
                <?php foreach ($invoiceKindChips as $chip) : ?>
                  <a class="dg-belege-chip dg-belege-chip--soft<?= !empty($chip['active']) ? ' is-active' : '' ?>"
                     href="<?= View::escape((string) ($chip['url'] ?? '#')) ?>">
                    <?= View::escape(OrderUiText::shown((string) ($chip['label'] ?? ''))) ?>
                    <span class="dg-belege-chip__count"><?= (int) ($chip['count'] ?? 0) ?></span>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <?php if ($payChips !== []) : ?>
              <div class="dg-belege-board__chips dg-belege-board__chips--secondary" role="tablist" aria-label="<?= OrderUiText::e('Zahlungsstatus') ?>">
                <?php foreach ($payChips as $chip) : ?>
                  <a class="dg-belege-chip dg-belege-chip--soft<?= !empty($chip['active']) ? ' is-active' : '' ?>"
                     href="<?= View::escape((string) ($chip['url'] ?? '#')) ?>">
                    <?= View::escape(OrderUiText::shown((string) ($chip['label'] ?? ''))) ?>
                    <span class="dg-belege-chip__count"><?= (int) ($chip['count'] ?? 0) ?></span>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <div class="dg-belege-board__sum">
              <?= (int) ($list['total'] ?? 0) ?> <?= (int) ($list['total'] ?? 0) === 1 ? OrderUiText::e('Beleg') : OrderUiText::e('Belege') ?>
              · <?= OrderUiText::e('Brutto') ?> <?= View::escape(VoucherRepository::formatMoney((float) ($list['gross_sum'] ?? 0))) ?> €
            </div>

            <?php
              $belegeExtra = array_filter([
                  'section' => $section !== '' ? $section : null,
                  'status' => (($board['status'] ?? '') !== '') ? (string) $board['status'] : null,
                  'invoice_kind' => (($board['invoice_kind'] ?? '') !== '') ? (string) $board['invoice_kind'] : null,
                  'pay' => (($board['pay'] ?? '') !== '') ? (string) $board['pay'] : null,
                  's' => $search !== '' ? $search : null,
                  'contact_id' => $contactId > 0 ? $contactId : null,
                  'amount_min' => $amountMin !== '' ? $amountMin : null,
                  'amount_max' => $amountMax !== '' ? $amountMax : null,
                  'actionable' => $actionableOnly ? '1' : null,
                  'focus' => $isDienstleistungenFocus ? 'dienstleistungen' : null,
                  'year' => $period->year,
                  'month' => $period->month,
                  'date_from' => (!$period->isFullYear() || $period->month !== null) ? $period->dateFrom : null,
                  'date_to' => (!$period->isFullYear() || $period->month !== null) ? $period->dateTo : null,
              ], static fn ($v) => $v !== null && $v !== '');
              View::partial('partials/list-per-page', [
                  'total' => (int) ($list['total'] ?? 0),
                  'perPageKey' => $perPageKey,
                  'listPage' => 'buchhaltung-belege',
                  'extraQuery' => $belegeExtra,
              ]);
            ?>

            <div class="dg-table-wrap">
              <table class="dg-table dg-buchhaltung-belege__table">
                <thead>
                  <tr>
                    <th><?= OrderUiText::e('Datum') ?></th>
                    <th><?= OrderUiText::e('Dokument') ?></th>
                    <th><?= OrderUiText::e('Status') ?></th>
                    <th><?= OrderUiText::e('Lieferant / Kontakt') ?></th>
                    <th><?= OrderUiText::e('Nummer') ?></th>
                    <th><?= OrderUiText::e('Buchungstext') ?></th>
                    <th class="dg-table__num"><?= OrderUiText::e('Brutto') ?></th>
                    <th class="dg-table__num"><?= OrderUiText::e('MwSt.') ?></th>
                    <th><?= OrderUiText::e('Konto') ?></th>
                    <th><?= OrderUiText::e('Zahlung') ?></th>
                    <th class="dg-buchhaltung-belege__file-col" title="<?= OrderUiText::e('Belegdatei') ?>"><span class="dg-visually-hidden"><?= OrderUiText::e('Datei') ?></span></th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (($list['items'] ?? []) === []) : ?>
                    <tr><td colspan="12" class="dg-table__empty"><?= OrderUiText::e('Keine Belege in diesem Abschnitt.') ?></td></tr>
                  <?php else : ?>
                    <?php foreach ($list['items'] as $voucher) : ?>
                      <?php
                        $voucherId = (int) ($voucher['id'] ?? 0);
                        $parentId = (int) ($voucher['parent_voucher_id'] ?? 0);
                        $hasChain = $parentId > 0 || VoucherDocumentKind::sanitize((string) ($voucher['document_kind'] ?? '')) !== '';
                      ?>
                      <tr<?= !empty($voucher['is_draft']) ? ' class="dg-buchhaltung-belege__row--draft"' : '' ?>>
                        <td><?= View::keep(View::formatDateDeLabel((string) ($voucher['voucher_date'] ?? ''))) ?></td>
                        <td>
                          <?= View::escape(OrderUiText::shown((string) ($voucher['type_label'] ?? ''))) ?>
                          <?php if (!empty($voucher['is_draft'])) : ?>
                            <span class="dg-badge dg-badge--muted"><?= OrderUiText::e('unvollständig') ?></span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <?php if ((string) ($voucher['document_status_label'] ?? '') !== '') : ?>
                            <span class="dg-badge <?= View::escape((string) ($voucher['document_status_badge_class'] ?? 'dg-badge--muted')) ?>">
                              <?= View::escape(OrderUiText::shown((string) $voucher['document_status_label'])) ?>
                            </span>
                          <?php else : ?>
                            <span class="dg-muted">—</span>
                          <?php endif; ?>
                        </td>
                        <td><?= View::keep((string) ($voucher['supplier_display'] ?? '—')) ?></td>
                        <td><?= View::keep((string) ($voucher['invoice_number'] ?? '') ?: '—') ?></td>
                        <td><?= View::escape((string) ($voucher['description'] ?? '') ?: '—') ?></td>
                        <td class="dg-table__num"><?= View::keep(VoucherRepository::formatMoney((float) ($voucher['gross_amount'] ?? 0)) . ' €') ?></td>
                        <td class="dg-table__num dg-table__tax-breakdown">
                          <?php
                          $taxLines = $voucher['tax_display_lines'] ?? [];
                          if ($taxLines === []) :
                          ?>
                            —
                          <?php else : ?>
                            <?php foreach ($taxLines as $taxLine) : ?>
                              <span class="dg-table__tax-breakdown-line"><?= View::escape($taxLine) ?></span>
                            <?php endforeach; ?>
                          <?php endif; ?>
                        </td>
                        <td>
                          <span class="dg-buchhaltung-belege__account"><?= View::escape((string) ($voucher['account_number'] ?? '')) ?></span>
                          <?php if ((string) ($voucher['account_name'] ?? '') !== '') : ?>
                            <br><small class="dg-muted"><?= View::escape((string) $voucher['account_name']) ?></small>
                          <?php endif; ?>
                        </td>
                        <td>
                          <span class="dg-badge <?= View::escape((string) ($voucher['payment_badge_class'] ?? 'dg-badge--muted')) ?>">
                            <?= View::escape(OrderUiText::shown((string) ($voucher['payment_label'] ?? ''))) ?>
                          </span>
                        </td>
                        <td class="dg-buchhaltung-belege__file-col">
                          <?php $fileCount = (int) ($fileCounts[$voucherId] ?? 0); ?>
                          <?php if ($fileCount > 0) : ?>
                            <a class="dg-file-badge" href="/app?page=buchhaltung-beleg-form&amp;action=edit&amp;id=<?= $voucherId ?>" title="<?= View::escape(OrderUiText::message($fileCount . ' Datei(en) angehängt')) ?>">
                              <?php View::render('partials/icon', ['name' => 'paperclip']); ?>
                              <?php if ($fileCount > 1) : ?><span class="dg-file-badge__count"><?= $fileCount ?></span><?php endif; ?>
                            </a>
                          <?php else : ?>
                            <span class="dg-muted">—</span>
                          <?php endif; ?>
                        </td>
                        <td class="dg-table__actions">
                          <a href="/app?page=buchhaltung-beleg-form&amp;action=edit&amp;id=<?= $voucherId ?>"><?= $canEdit ? OrderUiText::shown('Bearbeiten') : OrderUiText::shown('Anzeigen') ?></a>
                          <?php if ($hasChain && $voucherId > 0) : ?>
                            <a class="dg-belege-board__chain-link" href="/app?page=buchhaltung-beleg-form&amp;action=edit&amp;id=<?= $voucherId ?>#dg-voucher-chain" title="<?= OrderUiText::e('Belegkette') ?>"><?= OrderUiText::e('Kette') ?></a>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

            <?php
              View::partial('partials/list-pagination-nav', [
                  'total' => (int) ($list['total'] ?? 0),
                  'page' => (int) ($list['page'] ?? 1),
                  'totalPages' => (int) ($list['total_pages'] ?? 1),
                  'perPageKey' => $perPageKey,
                  'listPage' => 'buchhaltung-belege',
                  'extraQuery' => $belegeExtra,
              ]);
            ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
</div>
