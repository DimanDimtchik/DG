<?php
/** @var string $namePrefix e.g. items[0][children][1][icon_style] */
/** @var array<string, mixed> $style */
/** @var bool $readOnly */
$namePrefix = $namePrefix ?? '';
$style = WebsiteMenuIcons::normalizeSubmenuIconStyle(is_array($style ?? null) ? $style : []);
$readOnly = (bool) ($readOnly ?? false);
$customFieldId = 'dg-submenu-icon-color-' . md5($namePrefix);
$hoverCustomFieldId = 'dg-submenu-icon-hover-color-' . md5($namePrefix);
?>
<div class="dg-submenu-icon-style">
  <p class="dg-field-hint dg-mt-0 dg-mb-2"><?= WebsiteUiText::e('Icon-Darstellung (Untermenü)') ?></p>
  <div class="dg-form-grid dg-form-grid--compact">
    <label class="dg-field">
      <span><?= WebsiteUiText::e('Sichtbarkeit') ?></span>
      <select name="<?= View::escape($namePrefix) ?>[visibility]"<?= $readOnly ? ' disabled' : '' ?>>
        <?php foreach (WebsiteMenuIcons::submenuIconVisibilityOptions() as $visValue => $visLabel) : ?>
          <option value="<?= View::escape($visValue) ?>"<?= $style['visibility'] === $visValue ? ' selected' : '' ?>><?= WebsiteUiText::e((string) $visLabel) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][visibility]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <label class="dg-field">
      <span><?= WebsiteUiText::e('Badge (optional)') ?></span>
      <input type="text" name="<?= View::escape($namePrefix) ?>[badge]" maxlength="24"
             value="<?= View::escape((string) $style['badge']) ?>" placeholder="<?= WebsiteUiText::e('z. B. Neu') ?>"
             <?= $readOnly ? ' readonly' : '' ?>>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][badge]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <label class="dg-field">
      <span><?= WebsiteUiText::e('Größe') ?></span>
      <select name="<?= View::escape($namePrefix) ?>[size]"<?= $readOnly ? ' disabled' : '' ?>>
        <?php foreach (WebsiteMenuIcons::iconSizeOptions() as $sizeValue => $sizeLabel) : ?>
          <option value="<?= View::escape($sizeValue) ?>"<?= $style['size'] === $sizeValue ? ' selected' : '' ?>><?= WebsiteUiText::e((string) $sizeLabel) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][size]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <label class="dg-field">
      <span><?= WebsiteUiText::e('Farbe') ?></span>
      <select name="<?= View::escape($namePrefix) ?>[color]" class="dg-submenu-icon-color" data-custom-target="<?= View::escape($customFieldId) ?>"<?= $readOnly ? ' disabled' : '' ?>>
        <?php foreach (WebsiteMenuIcons::submenuIconColorOptions() as $colorValue => $colorLabel) : ?>
          <option value="<?= View::escape($colorValue) ?>"<?= $style['color'] === $colorValue ? ' selected' : '' ?>><?= WebsiteUiText::e((string) $colorLabel) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][color]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <label class="dg-field" id="<?= View::escape($customFieldId) ?>"<?= $style['color'] !== 'custom' ? ' hidden' : '' ?>>
      <span><?= WebsiteUiText::e('Eigene Farbe') ?></span>
      <input type="color" name="<?= View::escape($namePrefix) ?>[color_custom]" value="<?= View::escape($style['color_custom'] !== '' ? $style['color_custom'] : '#6e6258') ?>"<?= $readOnly ? ' readonly' : '' ?>>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][color_custom]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <label class="dg-field">
      <span><?= WebsiteUiText::e('Hover-Farbe') ?></span>
      <select name="<?= View::escape($namePrefix) ?>[hover]" class="dg-submenu-icon-hover" data-custom-target="<?= View::escape($hoverCustomFieldId) ?>"<?= $readOnly ? ' disabled' : '' ?>>
        <?php foreach (WebsiteMenuIcons::submenuIconHoverOptions() as $hoverValue => $hoverLabel) : ?>
          <option value="<?= View::escape($hoverValue) ?>"<?= $style['hover'] === $hoverValue ? ' selected' : '' ?>><?= WebsiteUiText::e((string) $hoverLabel) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][hover]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <label class="dg-field" id="<?= View::escape($hoverCustomFieldId) ?>"<?= $style['hover'] !== 'custom' ? ' hidden' : '' ?>>
      <span><?= WebsiteUiText::e('Eigene Hover-Farbe') ?></span>
      <input type="color" name="<?= View::escape($namePrefix) ?>[hover_color_custom]"
             value="<?= View::escape($style['hover_color_custom'] !== '' ? $style['hover_color_custom'] : '#6e6258') ?>"<?= $readOnly ? ' readonly' : '' ?>>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][hover_color_custom]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <label class="dg-field">
      <span><?= WebsiteUiText::e('Position') ?></span>
      <select name="<?= View::escape($namePrefix) ?>[position]"<?= $readOnly ? ' disabled' : '' ?>>
        <?php foreach (WebsiteMenuIcons::iconPositionOptions() as $posValue => $posLabel) : ?>
          <option value="<?= View::escape($posValue) ?>"<?= $style['position'] === $posValue ? ' selected' : '' ?>><?= WebsiteUiText::e((string) $posLabel) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][position]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <label class="dg-field">
      <span><?= WebsiteUiText::e('Abstand Icon–Text') ?></span>
      <select name="<?= View::escape($namePrefix) ?>[gap]"<?= $readOnly ? ' disabled' : '' ?>>
        <?php foreach (WebsiteMenuIcons::iconGapOptions() as $gapValue => $gapLabel) : ?>
          <option value="<?= View::escape($gapValue) ?>"<?= $style['gap'] === $gapValue ? ' selected' : '' ?>><?= WebsiteUiText::e((string) $gapLabel) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][gap]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <label class="dg-field">
      <span><?= WebsiteUiText::e('Strichstärke') ?></span>
      <select name="<?= View::escape($namePrefix) ?>[stroke]"<?= $readOnly ? ' disabled' : '' ?>>
        <?php foreach (WebsiteMenuIcons::iconStrokeOptions() as $strokeValue => $strokeLabel) : ?>
          <option value="<?= View::escape($strokeValue) ?>"<?= $style['stroke'] === $strokeValue ? ' selected' : '' ?>><?= WebsiteUiText::e((string) $strokeLabel) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][stroke]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
    <label class="dg-field dg-field--checkbox">
      <span>
        <input type="hidden" name="<?= View::escape($namePrefix) ?>[hide_mobile]" value="0">
        <input type="checkbox" name="<?= View::escape($namePrefix) ?>[hide_mobile]" value="1"<?= !empty($style['hide_mobile']) ? ' checked' : '' ?><?= $readOnly ? ' disabled' : '' ?>>
        <?= WebsiteUiText::e('Icon im mobilen Menü ausblenden') ?>
      </span>
    </label>
    <?php
    $helpFieldPage = 'website-menu';
    $helpFieldTab = '';
    $helpFieldName = 'items[][children][][icon_style][hide_mobile]';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
  </div>
</div>
