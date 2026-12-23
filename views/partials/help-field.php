<?php
/**
 * Taste Hilfe am Feld. Die Maske setzt sie außerhalb von label.dg-field.
 *
 * @var string $helpFieldPage
 * @var string $helpFieldTab
 * @var string $helpFieldName
 * @var User|null $helpFieldUser
 * @var User|null $user
 */
$helpFieldPage = (string) ($helpFieldPage ?? '');
$helpFieldTab = (string) ($helpFieldTab ?? '');
$helpFieldName = (string) ($helpFieldName ?? '');
$helpFieldUser = ($helpFieldUser ?? null) instanceof User
    ? $helpFieldUser
    : (($user ?? null) instanceof User ? $user : null);
$helpFieldId = HelpCatalog::fieldId($helpFieldPage, $helpFieldName, $helpFieldTab);
if (!HelpCatalog::fieldHelpVisible($helpFieldId, $helpFieldUser)) {
    return;
}
$helpFieldHref = HelpCatalog::fieldHelpHref($helpFieldId);
if ($helpFieldHref === '') {
    return;
}
?>
<a class="dg-button dg-button--small" href="<?= View::escape($helpFieldHref) ?>"><?= View::escape(UiLocale::text('crm.help.field_button', 'Hilfe')) ?></a>
