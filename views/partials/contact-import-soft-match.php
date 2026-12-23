<?php
/**
 * Prüfliste ähnliche Kontakte (weicher Import-Treffer) + Speichern nach Entscheidung.
 *
 * @var list<array<string, mixed>> $contactImportSoftMatches
 * @var list<array<string, mixed>> $contactImportSoftDecided
 * @var User|null $user
 */
$softRows = is_array($contactImportSoftMatches ?? null) ? $contactImportSoftMatches : [];
$softDecided = is_array($contactImportSoftDecided ?? null) ? $contactImportSoftDecided : [];
if ($softRows === [] && $softDecided === []) {
    return;
}
if (!isset($user) || !ContactFileImportService::isAllowed($user)) {
    return;
}
?>
<?php if ($softRows !== []) : ?>
<section class="dg-panel dg-panel--notice dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.import.soft_title', 'Ähnlicher Kontakt gefunden')) ?></h2>
  <p class="dg-muted">
    <?= View::escape(UiLocale::text('crm.contacts.import.soft_lead', 'Diese Importzeilen ähneln einem bestehenden Kontakt. Bitte zuordnen, als neu anlegen oder überspringen. Kein stilles Zusammenführen. Noch nicht gespeichert.')) ?>
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_soft_match_resolve" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.row', 'Zeile')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.import_col', 'Import')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.match', 'Treffer')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.similarity', 'Ähnlichkeit')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.reasons', 'Gründe')) ?></th>
            <th><?= View::escape(UiLocale::text('crm.contacts.import.action', 'Aktion')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($softRows as $sr) : ?>
            <?php
              $rowNum = (int) ($sr['row'] ?? 0);
              $importName = trim((string) ($sr['display_name'] ?? ''));
              $importCompany = trim((string) ($sr['import_company'] ?? ''));
              $importEmail = trim((string) ($sr['import_email'] ?? ''));
              $importCity = trim((string) ($sr['import_city'] ?? ''));
              $importBits = array_values(array_filter([$importName, $importCompany, $importEmail, $importCity], static fn (string $v): bool => $v !== ''));
              $existingId = (int) ($sr['existing_id'] ?? 0);
              $existingLabel = trim((string) ($sr['existing_label'] ?? ('#' . $existingId)));
              $tierLabel = trim((string) ($sr['tier_label'] ?? ''));
              $defaultDecision = (string) ($sr['default_decision'] ?? 'create');
              if (!in_array($defaultDecision, ['assign', 'create', 'skip'], true)) {
                  $defaultDecision = 'create';
              }
              $reasonLabels = is_array($sr['reason_labels'] ?? null) ? $sr['reason_labels'] : [];
              $reasonsText = $reasonLabels !== [] ? implode(', ', array_map('strval', $reasonLabels)) : '—';
            ?>
            <tr>
              <td><?= $rowNum ?></td>
              <td><?= View::escape($importBits !== [] ? implode(' · ', $importBits) : '—') ?></td>
              <td>
                <?= View::escape($existingLabel) ?>
                <?php if ($existingId > 0) : ?>
                  <span class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=edit&amp;id=<?= $existingId ?>"><?= View::escape(UiLocale::text('crm.contacts.import.open_match', 'Treffer öffnen')) ?></a>
                  </span>
                <?php endif; ?>
              </td>
              <td><?= View::escape($tierLabel !== '' ? $tierLabel : '—') ?></td>
              <td><?= View::escape($reasonsText) ?></td>
              <td>
                <div class="dg-form-section">
                  <label class="dg-field">
                  <span class="dg-visually-hidden"><?= View::escape(UiLocale::tf('crm.contacts.import.action_row', ['row' => (string) $rowNum], 'Aktion Zeile ' . $rowNum)) ?></span>
                  <select name="soft_row[<?= $rowNum ?>][decision]">
                    <option value=""><?= View::escape(UiLocale::text('crm.contacts.choose', '— bitte wählen —')) ?></option>
                    <option value="assign"<?= $defaultDecision === 'assign' ? ' selected' : '' ?>><?= View::escape(UiLocale::text('crm.contacts.import.assign', 'Zuordnen')) ?></option>
                    <option value="create"<?= $defaultDecision === 'create' ? ' selected' : '' ?>><?= View::escape(UiLocale::text('crm.contacts.import.create_new', 'Neu anlegen')) ?></option>
                    <option value="skip"><?= View::escape(UiLocale::text('crm.contacts.import.skip', 'Überspringen')) ?></option>
                  </select>
                </label>
                  <?php
                    $helpFieldPage = 'kontakte';
                    $helpFieldTab = '';
                    $helpFieldName = 'soft_row[][decision]';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.import.apply_decisions', 'Entscheidungen übernehmen')) ?></button>
    </div>
  </form>
</section>
<?php endif; ?>

<?php if ($softRows === [] && $softDecided !== []) : ?>
<section class="dg-panel dg-panel--notice dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.import.soft_save_title', 'Ähnliche Kontakte speichern')) ?></h2>
  <p class="dg-muted">
    <?= View::escape(UiLocale::tf('crm.contacts.import.soft_save_lead', ['count' => (string) count($softDecided)], 'Alle Zeilen sind entschieden (' . count($softDecided) . '). Jetzt speichern: Zuordnungen aktualisieren, neue Kontakte anlegen, Überspringen verwerfen.')) ?>
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_soft_match_commit" value="1">
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.import.save', 'Import speichern')) ?></button>
    </div>
  </form>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_soft_match_discard" value="1">
    <div class="dg-form-actions">
      <button type="submit" class="dg-button"><?= View::escape(UiLocale::text('crm.contacts.import.discard_decisions', 'Entscheidungen verwerfen')) ?></button>
    </div>
  </form>
</section>
<?php endif; ?>
