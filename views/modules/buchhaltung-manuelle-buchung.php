<?php
/**
 * @var int $manualYear
 * @var list<int> $manualYears
 * @var list<array<string, mixed>> $manualBatches
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$year = (int) ($manualYear ?? (int) date('Y'));
$years = $manualYears ?? [(int) date('Y')];
$manualBatchesPaged = is_array($manualBatchesPaged ?? null) ? $manualBatchesPaged : null;
if ($manualBatchesPaged !== null && isset($manualBatchesPaged['items'])) {
    $batches = $manualBatchesPaged['items'];
    $manualBatchTotal = (int) ($manualBatchesPaged['total'] ?? count($batches));
    $manualBatchPageNum = (int) ($manualBatchesPaged['page'] ?? 1);
    $manualBatchTotalPages = (int) ($manualBatchesPaged['total_pages'] ?? 1);
    $manualBatchPerPageKey = (string) ($manualBatchesPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $batches = $manualBatches ?? [];
    $manualBatchTotal = count($batches);
    $manualBatchPageNum = 1;
    $manualBatchTotalPages = 1;
    $manualBatchPerPageKey = ListPagination::DEFAULT;
}
$manualExtraQuery = ['year' => $year];
$csrf = Csrf::token();
?>
<div class="dg-wrap dg-buchhaltung-manuelle-buchung">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= AccountingUiText::e('Manuelle Buchungen') ?></h1>
    <p class="dg-lead"><?= AccountingUiText::e('Freie Journalbuchungen ohne Beleg — Soll und Haben müssen ausgeglichen sein.') ?></p>
  </header>

  <form class="dg-panel dg-ledger-filters" method="get" action="/app">
    <input type="hidden" name="page" value="buchhaltung-manuelle-buchung">
    <label class="dg-field">
      <span><?= AccountingUiText::e('Geschäftsjahr') ?></span>
      <select name="year">
        <?php foreach ($years as $y) : ?>
          <option value="<?= (int) $y ?>"<?= $year === (int) $y ? ' selected' : '' ?>><?= (int) $y ?></option>
        <?php endforeach; ?>
      </select>
    </label>
      <?php
      $helpFieldPage = 'buchhaltung-manuelle-buchung';
      $helpFieldTab = '';
      $helpFieldName = 'year';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    <button type="submit" class="dg-button"><?= AccountingUiText::e('Anzeigen') ?></button>
  </form>

  <?php if ($canEdit && $dbConnected) : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('Neue Buchung') ?></h2>
    <form method="post" action="/app?page=buchhaltung-manuelle-buchung&year=<?= (int) $year ?>" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
      <input type="hidden" name="manual_journal_save" value="1">
      <div class="dg-form-grid">
        <label class="dg-field">
          <span><?= AccountingUiText::e('Datum') ?></span>
          <?= View::dateInputDe('batch_date', date('Y-m-d'), ['required' => true]) ?>
        </label>
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Beschreibung') ?></span>
          <input type="text" name="batch_description" maxlength="500" placeholder="<?= AccountingUiText::e('z. B. Umbuchung, Korrektur …') ?>">
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-manuelle-buchung';
          $helpFieldTab = '';
          $helpFieldName = 'batch_description';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
      </div>
      <div class="dg-table-wrap">
        <table class="dg-table" id="dg-manual-lines">
          <thead>
            <tr>
              <th><?= AccountingUiText::e('Konto') ?>
                <?php
                $helpFieldPage = 'buchhaltung-manuelle-buchung';
                $helpFieldTab = '';
                $helpFieldName = 'lines[][account_number]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th><?= AccountingUiText::e('Gegenkonto') ?>
                <?php
                $helpFieldPage = 'buchhaltung-manuelle-buchung';
                $helpFieldTab = '';
                $helpFieldName = 'lines[][contra_account]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th>S/H
                <?php
                $helpFieldPage = 'buchhaltung-manuelle-buchung';
                $helpFieldTab = '';
                $helpFieldName = 'lines[][side]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th><?= AccountingUiText::e('Betrag') ?>
                <?php
                $helpFieldPage = 'buchhaltung-manuelle-buchung';
                $helpFieldTab = '';
                $helpFieldName = 'lines[][amount]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th>BU
                <?php
                $helpFieldPage = 'buchhaltung-manuelle-buchung';
                $helpFieldTab = '';
                $helpFieldName = 'lines[][tax_key]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th><?= AccountingUiText::e('Text') ?>
                <?php
                $helpFieldPage = 'buchhaltung-manuelle-buchung';
                $helpFieldTab = '';
                $helpFieldName = 'lines[][description]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
            </tr>
          </thead>
          <tbody>
            <?php for ($i = 0; $i < 4; $i++) : ?>
            <tr>
              <td><input type="text" name="lines[<?= $i ?>][account_number]" inputmode="numeric" pattern="[0-9]*" placeholder="1200"></td>
              <td><input type="text" name="lines[<?= $i ?>][contra_account]" inputmode="numeric" pattern="[0-9]*" placeholder="9000"></td>
              <td>
                <select name="lines[<?= $i ?>][side]">
                  <option value="debit"><?= AccountingUiText::e('Soll') ?></option>
                  <option value="credit"><?= AccountingUiText::e('Haben') ?></option>
                </select>
              </td>
              <td><input type="text" name="lines[<?= $i ?>][amount]" inputmode="decimal" placeholder="0,00"></td>
              <td><input type="text" name="lines[<?= $i ?>][tax_key]" maxlength="3" placeholder="9"></td>
              <td><input type="text" name="lines[<?= $i ?>][description]" maxlength="120"></td>
            </tr>
            <?php endfor; ?>
          </tbody>
        </table>
      </div>
      <p class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Buchung speichern') ?></button>
      </p>
    </form>
  </section>
  <?php endif; ?>

  <section class="dg-panel">
    <h2 class="dg-subsection-title">Buchungen <?= (int) $year ?></h2>
    <?php if ($batches === []) : ?>
      <p class="dg-muted"><?= AccountingUiText::e('Keine manuellen Buchungen.') ?></p>
    <?php else : ?>
      <?php
        View::partial('partials/list-per-page', [
            'total' => $manualBatchTotal,
            'perPageKey' => $manualBatchPerPageKey,
            'listPage' => 'buchhaltung-manuelle-buchung',
            'extraQuery' => $manualExtraQuery,
        ]);
      ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr><th><?= AccountingUiText::e('Datum') ?></th><th><?= AccountingUiText::e('Beschreibung') ?></th><th><?= AccountingUiText::e('Zeilen') ?></th><th class="dg-table__num"><?= AccountingUiText::e('Soll') ?></th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($batches as $batch) : ?>
              <tr>
                <td><?= View::escape(View::formatDateDeLabel((string) ($batch['batch_date'] ?? ''))) ?></td>
                <td><?= View::escape((string) ($batch['description'] ?? '')) ?></td>
                <td><?= (int) ($batch['line_count'] ?? 0) ?></td>
                <td class="dg-table__num"><?= number_format((float) ($batch['total_debit'] ?? 0), 2, ',', '.') ?> €</td>
                <td>
                  <?php if (!empty($batch['voided_at'])) : ?>
                    <span class="dg-muted">storniert</span>
                  <?php elseif ($canEdit) : ?>
                    <form method="post" action="/app?page=buchhaltung-manuelle-buchung&year=<?= (int) $year ?>" onsubmit="return confirm(<?= json_encode(AccountingUiText::shown('Buchung stornieren? Es wird eine Gegenbuchung erzeugt (kein Löschen).'), JSON_UNESCAPED_UNICODE) ?>);">
                      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
                      <input type="hidden" name="manual_batch_id" value="<?= (int) ($batch['id'] ?? 0) ?>">
                      <button type="submit" name="manual_journal_void" value="1" class="dg-button dg-button--small"><?= AccountingUiText::e('Stornieren') ?></button>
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
            'total' => $manualBatchTotal,
            'page' => $manualBatchPageNum,
            'totalPages' => $manualBatchTotalPages,
            'perPageKey' => $manualBatchPerPageKey,
            'listPage' => 'buchhaltung-manuelle-buchung',
            'extraQuery' => $manualExtraQuery,
        ]);
      ?>
    <?php endif; ?>
  </section>
</div>
