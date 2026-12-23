<?php
/**
 * Lohn L4b — Beitragstabellen (Import / Versionierung).
 *
 * @var list<array<string, mixed>> $payrollRateSets
 * @var array<string, mixed>|null $payrollRateSetView
 * @var array<string, string> $payrollRateParams
 * @var bool $payrollRateCanEdit
 * @var array{type: string, message: string}|null $flash
 */
$sets = is_array($payrollRateSets ?? null) ? $payrollRateSets : [];
$view = is_array($payrollRateSetView ?? null) ? $payrollRateSetView : null;
$viewId = (int) ($view['id'] ?? 0);
$params = is_array($payrollRateParams ?? null) ? $payrollRateParams : [];
$canEditRates = !empty($payrollRateCanEdit);
?>
<div class="dg-wrap dg-lohn-beitragstabellen">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Beitragstabellen') ?></h1>
      <p class="dg-lead">
        Versionierte Sätze (`gültig_ab`) für den Brutto→Netto-Kern. Fixture-Seed ist nur für Tests —
        produktive Werte per CSV-Import. Kein Monatslauf auf dieser Seite.
      </p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="/app?page=lohn-lohnarten"><?= HrUiText::e('Lohnarten') ?></a>
      <a class="dg-button" href="/app?page=lohn-beitragstabellen&amp;download=example"><?= HrUiText::e('Beispiel-CSV') ?></a>
    </div>
  </header>

  <?php if ($canEditRates) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('CSV importieren') ?></h2>
      <p class="dg-lead">
        Format: Meta-Zeilen <code>valid_from,JJJJ-MM-TT</code> / <code>label,…</code> und
        Parameter <code>param,key,value</code><?= HrUiText::e('. Unbekannte Keys werden abgelehnt (Allowlist).') ?>
      </p>
      <form method="post" action="/app?page=lohn-beitragstabellen" enctype="multipart/form-data" class="dg-form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="rate_action" value="import">
        <div class="dg-form-grid">
          <label class="dg-field dg-field--wide">
            <span><?= HrUiText::e('CSV-Datei') ?></span>
            <input type="file" name="rate_csv" accept=".csv,text/csv,text/plain" required>
          </label>
          <?php
          $helpFieldPage = 'lohn-beitragstabellen';
          $helpFieldTab = '';
          $helpFieldName = 'rate_csv';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field dg-field--wide">
            <span><?= HrUiText::e('oder CSV-Text einfügen') ?></span>
            <textarea name="rate_csv_text" rows="8" placeholder="valid_from,2026-01-01&#10;label,MEIN-IMPORT&#10;param,lst_fixture_factor,0.14"></textarea>
          </label>
          <?php
          $helpFieldPage = 'lohn-beitragstabellen';
          $helpFieldTab = '';
          $helpFieldName = 'rate_csv_text';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Importieren') ?></button>
        </div>
      </form>
    </section>
  <?php endif; ?>

  <?php if ($viewId > 0 && $view !== null) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title">Satz #<?= $viewId ?> — <?= View::escape((string) ($view['label'] ?? '')) ?></h2>
      <dl class="dg-dl">
        <dt><?= HrUiText::e('gültig ab') ?></dt><dd><?= View::escape(View::formatDateLabel((string) ($view['valid_from'] ?? ''))) ?></dd>
        <dt><?= HrUiText::e('gültig bis') ?></dt><dd><?php
          $vt = $view['valid_to'] ?? null;
          echo View::escape($vt !== null && (string) $vt !== '' ? View::formatDateLabel((string) $vt) : 'offen');
        ?></dd>
        <dt><?= HrUiText::e('Quelle') ?></dt><dd><?= View::escape((string) ($view['source_note'] ?? '')) ?></dd>
        <dt><?= HrUiText::e('Checksum') ?></dt><dd><code><?= View::escape((string) ($view['checksum'] ?? '')) ?></code></dd>
        <dt><?= HrUiText::e('Aktiv') ?></dt><dd><?= !empty($view['is_active']) ? 'ja' : 'nein' ?></dd>
      </dl>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead><tr><th>param_key</th><th><?= HrUiText::e('Wert') ?></th><?php if ($canEditRates && !empty($view['is_active'])) : ?><th></th><?php endif; ?></tr></thead>
          <tbody>
            <?php foreach ($params as $pk => $pv) : ?>
              <tr>
                <td><code><?= View::escape((string) $pk) ?></code></td>
                <td><?= View::escape((string) $pv) ?></td>
                <?php if ($canEditRates && !empty($view['is_active'])) : ?>
                  <td>
                    <form method="post" action="/app?page=lohn-beitragstabellen&amp;view=<?= $viewId ?>" class="dg-form dg-btn-row">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="rate_action" value="patch">
                      <input type="hidden" name="rate_set_id" value="<?= $viewId ?>">
                      <input type="hidden" name="param_key" value="<?= View::escape((string) $pk) ?>">
                      <input type="text" class="dg-input--sm" name="param_value" value="<?= View::escape((string) $pv) ?>">
                      <?php
                      $helpFieldPage = 'lohn-beitragstabellen';
                      $helpFieldTab = '';
                      $helpFieldName = 'param_value';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <button type="submit" class="dg-button dg-button--small"><?= HrUiText::e('Korrigieren') ?></button>
                    </form>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p><a class="dg-button" href="/app?page=lohn-beitragstabellen"><?= HrUiText::e('Zur Liste') ?></a></p>
    </section>
  <?php endif; ?>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= HrUiText::e('Vorhandene Sätze') ?></h2>
    <?php if ($sets === []) : ?>
      <p class="dg-lead"><?= HrUiText::e('Noch keine Sätze — Fixture wird beim ersten Aufruf geseedet.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= HrUiText::e('Label') ?></th>
              <th><?= HrUiText::e('gültig ab') ?></th>
              <th>bis</th>
              <th><?= HrUiText::e('Aktiv') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($sets as $row) : ?>
              <tr>
                <td><?= View::escape((string) ($row['label'] ?? '')) ?></td>
                <td><?= View::escape(View::formatDateLabel((string) ($row['valid_from'] ?? ''))) ?></td>
                <td><?= View::escape((string) ($row['valid_to'] ?? '') !== '' ? View::formatDateLabel((string) $row['valid_to']) : '—') ?></td>
                <td><?= !empty($row['is_active']) ? 'ja' : 'nein' ?></td>
                <td class="dg-table__actions">
                  <div class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="/app?page=lohn-beitragstabellen&amp;view=<?= (int) ($row['id'] ?? 0) ?>"><?= HrUiText::e('Anzeigen') ?></a>
                    <?php if ($canEditRates && !empty($row['is_active'])) : ?>
                      <form method="post" action="/app?page=lohn-beitragstabellen" onsubmit="return confirm('Satz ablösen (deaktivieren)?');">
                        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                        <input type="hidden" name="rate_action" value="supersede">
                        <input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
                        <button type="submit" class="dg-button dg-button--small"><?= HrUiText::e('Ablösen') ?></button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
