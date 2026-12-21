<?php
/**
 * @var string $href
 * @var string|null $label
 */
$label = $label ?? UiLocale::text('crm.nav.back', 'Zurück');
if ($label === 'Zurück') {
    $label = UiLocale::text('crm.nav.back', 'Zurück');
}
?>
<p class="dg-back-nav">
  <a class="dg-button dg-button--back" href="<?= View::escape($href) ?>">← <?= View::escape($label) ?></a>
</p>
