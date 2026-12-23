<?php
/**
 * @var array{multi_product_enabled: bool, product_groups: list<array{key: string, label: string}>} $legalProductsConfig
 * @var bool $dbConnected
 */
$cfg = $legalProductsConfig ?? LegalProductSettings::config();
$groups = $cfg['product_groups'] ?? [];
if ($groups === []) {
    $groups = [['key' => '', 'label' => '']];
}
$statusOptions = LegalProductSettings::statusOptions();
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('agb')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <div class="dg-panel dg-panel--notice">
    <p>
      <?= SettingsUiText::e('Pflichtseiten (') ?><strong><?= SettingsUiText::e('Impressum') ?></strong>, <strong><?= SettingsUiText::e('Datenschutz') ?></strong>, <strong>AGB</strong>, <strong><?= SettingsUiText::e('Widerruf') ?></strong><?= SettingsUiText::e(')
      werden bei Installation automatisch angelegt. Ohne Mehrprodukt-Modus gilt ein gemeinsamer Text.') ?>
    </p>
    <p>
      <?= SettingsUiText::e('Mit') ?> <strong><?= SettingsUiText::e('Mehrprodukt-Modus') ?></strong> <?= SettingsUiText::e('pflegen Sie pro Produkt oder Produktgruppe eigene Tabs auf denselben URLs —
      Status wie bei Website-Seiten:') ?> <em><?= SettingsUiText::e('Online') ?></em>, <em><?= SettingsUiText::e('Entwurf') ?></em>, <em><?= SettingsUiText::e('Offline') ?></em>.
    </p>
  </div>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= SettingsUiText::e('Datenbank nicht verbunden.') ?></div>
  <?php endif; ?>

  <fieldset class="dg-fieldset dg-form-grid"<?= !$dbConnected ? ' disabled' : '' ?>>
    <legend><?= SettingsUiText::e('Mehrprodukt-Rechtstexte') ?></legend>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
      <span>
        <input type="checkbox" name="legal_multi_product" value="1"<?= !empty($cfg['multi_product_enabled']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('Mehrprodukt-Modus aktivieren (Tabs je Produkt/Gruppe)') ?>
      </span>
      <small class="dg-field-hint"><?= SettingsUiText::e('Kann jederzeit nachträglich aktiviert werden — Tab „Allgemein“ bleibt erhalten.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'agb';
      $helpFieldName = 'legal_multi_product';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </fieldset>

  <section class="dg-panel">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Produktgruppen') ?></h3>
    <p class="dg-lead"><?= SettingsUiText::e('Schlüssel nur Kleinbuchstaben/Ziffern (z. B.') ?> <code>klarwin</code>, <code>hp-laserjet</code>).</p>
    <div id="dg-legal-product-groups">
      <?php foreach ($groups as $i => $group) : ?>
        <div class="dg-form-grid dg-legal-product-row dg-mb-3">
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Schlüssel') ?></span>
            <input name="legal_product_key[]" value="<?= View::escape((string) ($group['key'] ?? '')) ?>" placeholder="klarwin">
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'agb';
            $helpFieldName = 'legal_product_key[]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Bezeichnung (Tab)') ?></span>
            <input name="legal_product_label[]" value="<?= View::escape((string) ($group['label'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('KlarWin') ?>">
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'agb';
            $helpFieldName = 'legal_product_label[]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="dg-form-actions dg-form-actions--inline">
      <button type="button" class="dg-button" id="dg-legal-product-add"><?= SettingsUiText::e('+ Produktgruppe') ?></button>
    </p>
  </section>

  <?php if (!empty($cfg['multi_product_enabled'])) : ?>
    <section class="dg-panel">
      <h3 class="dg-subsection-title"><?= SettingsUiText::e('Rechtstexte bearbeiten') ?></h3>
      <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <th><?= SettingsUiText::e('Seite') ?></th>
            <?php foreach (LegalProductSettings::allProductTabs() as $tab) : ?>
              <th><?= View::escape($tab['label']) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach (LegalProductSettings::LEGAL_PAGES as $slug => $title) : ?>
            <tr>
              <td><strong><?= View::escape($title) ?></strong><br><code>/<?= View::escape($slug) ?></code></td>
              <?php foreach (LegalProductSettings::allProductTabs() as $tab) : ?>
                <?php
                  $variant = WebsiteLegalVariantRepository::find($slug, $tab['key']);
                  $status = $variant['status'] ?? WebsitePageRepository::STATUS_DRAFT;
                  $statusLabel = $statusOptions[$status] ?? $status;
                ?>
                <td>
                  <span class="dg-badge dg-badge--<?= $status === WebsitePageRepository::STATUS_PUBLISHED ? 'ok' : 'pending' ?>">
                    <?= View::escape($statusLabel) ?>
                  </span>
                  <br>
                  <a class="dg-button dg-button--small" href="/app?page=website-recht&amp;slug=<?= rawurlencode($slug) ?>&amp;product=<?= rawurlencode($tab['key']) ?>"><?= SettingsUiText::e('Bearbeiten') ?></a>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </section>
  <?php endif; ?>

  <p class="dg-form-actions">
    <button type="submit" name="legal_products_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Speichern') ?></button>
  </p>
</form>

<template id="dg-legal-product-row-template">
  <div class="dg-form-grid dg-legal-product-row dg-mb-3">
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Schlüssel') ?></span>
      <input name="legal_product_key[]" value="" placeholder="produkt-key">
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'agb';
      $helpFieldName = 'legal_product_key[]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Bezeichnung (Tab)') ?></span>
      <input name="legal_product_label[]" value="" placeholder="<?= SettingsUiText::e('Produktname') ?>">
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'agb';
      $helpFieldName = 'legal_product_label[]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </div>
</template>
<script>
<?= SettingsUiText::e('document.getElementById(\'dg-legal-product-add\')?.addEventListener(\'click\', function () {
  const tpl = document.getElementById(\'dg-legal-product-row-template\');
  const host = document.getElementById(\'dg-legal-product-groups\');
  if (!tpl || !host) return;
  host.appendChild(tpl.content.cloneNode(true));
});') ?>
</script>
