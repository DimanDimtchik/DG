<?php
/**
 * Sprachwahl für Leiste, Login und Profil.
 *
 * @var string $localeFormVariant bar|login|profile
 * @var string $localeReturn
 */
$localeFormVariant = (string) ($localeFormVariant ?? 'profile');
$localeReturn = UiLocale::safeReturnPath(
    isset($localeReturn) ? (string) $localeReturn : null,
    AuthService::check()
);
$localeCurrent = UiLocale::current();
$localeLabel = View::t('crm.locale.label');
$localeApply = View::t('crm.locale.apply');
if ($localeLabel === '') {
    $localeLabel = 'Sprache';
}
if ($localeApply === '') {
    $localeApply = 'Übernehmen';
}
$localeNames = [
    'de' => View::t('crm.locale.de') !== '' ? View::t('crm.locale.de') : 'Deutsch',
    'en' => View::t('crm.locale.en') !== '' ? View::t('crm.locale.en') : 'English',
];
$localeFormClass = 'dg-locale-form';
if ($localeFormVariant === 'bar') {
    $localeFormClass .= ' dg-adminbar__locale';
} elseif ($localeFormVariant === 'login') {
    $localeFormClass .= ' dg-login__locale';
} else {
    $localeFormClass .= ' dg-form';
}
$localeSelectId = 'dg-ui-locale-' . $localeFormVariant;
?>
<form method="post" action="/ui-locale" class="<?= View::escape($localeFormClass) ?>" data-ui-locale-form>
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <input type="hidden" name="return_to" value="<?= View::escape($localeReturn) ?>">
  <?php if ($localeFormVariant === 'profile') : ?>
    <div class="dg-form-grid">
      <label class="dg-field" for="<?= View::escape($localeSelectId) ?>">
        <span><?= View::escape($localeLabel) ?></span>
        <select id="<?= View::escape($localeSelectId) ?>" name="ui_locale">
          <?php foreach (UiLocale::SUPPORTED as $localeCode) : ?>
            <option value="<?= View::escape($localeCode) ?>"<?= $localeCode === $localeCurrent ? ' selected' : '' ?>><?= View::escape($localeNames[$localeCode] ?? $localeCode) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'terminkalender';
      $helpFieldTab = '';
      $helpFieldName = 'ui_locale';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= View::escape($localeApply) ?></button>
    </div>
  <?php else : ?>
    <label class="<?= $localeFormVariant === 'bar' ? 'dg-sr-only' : 'dg-login__label' ?>" for="<?= View::escape($localeSelectId) ?>"><?= View::escape($localeLabel) ?></label>
    <select id="<?= View::escape($localeSelectId) ?>" name="ui_locale">
      <?php foreach (UiLocale::SUPPORTED as $localeCode) : ?>
        <option value="<?= View::escape($localeCode) ?>"<?= $localeCode === $localeCurrent ? ' selected' : '' ?>><?= View::escape($localeNames[$localeCode] ?? $localeCode) ?></option>
      <?php endforeach; ?>
    </select>
    <noscript>
      <button type="submit" class="dg-button dg-button--small"><?= View::escape($localeApply) ?></button>
    </noscript>
  <?php endif; ?>
</form>
