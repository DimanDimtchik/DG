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
  <h2 class="dg-subsection-title">Ähnlicher Kontakt gefunden</h2>
  <p class="dg-muted">
    Diese Importzeilen ähneln einem bestehenden Kontakt. Bitte zuordnen, als neu anlegen oder überspringen.
    Kein stilles Zusammenführen. Noch nicht gespeichert.
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_soft_match_resolve" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th>Zeile</th>
            <th>Import</th>
            <th>Treffer</th>
            <th>Ähnlichkeit</th>
            <th>Gründe</th>
            <th>Aktion</th>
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
                    <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=edit&amp;id=<?= $existingId ?>">Treffer öffnen</a>
                  </span>
                <?php endif; ?>
              </td>
              <td><?= View::escape($tierLabel !== '' ? $tierLabel : '—') ?></td>
              <td><?= View::escape($reasonsText) ?></td>
              <td>
                <label class="dg-field">
                  <span class="dg-visually-hidden">Aktion Zeile <?= $rowNum ?></span>
                  <select name="soft_row[<?= $rowNum ?>][decision]">
                    <option value="">— bitte wählen —</option>
                    <option value="assign"<?= $defaultDecision === 'assign' ? ' selected' : '' ?>>Zuordnen</option>
                    <option value="create"<?= $defaultDecision === 'create' ? ' selected' : '' ?>>Neu anlegen</option>
                    <option value="skip">Überspringen</option>
                  </select>
                </label>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary">Entscheidungen übernehmen</button>
    </div>
  </form>
</section>
<?php endif; ?>

<?php if ($softRows === [] && $softDecided !== []) : ?>
<section class="dg-panel dg-panel--notice dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title">Ähnliche Kontakte speichern</h2>
  <p class="dg-muted">
    Alle Zeilen sind entschieden (<?= count($softDecided) ?>).
    Jetzt speichern: Zuordnungen aktualisieren, neue Kontakte anlegen, Überspringen verwerfen.
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_soft_match_commit" value="1">
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary">Import speichern</button>
    </div>
  </form>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_soft_match_discard" value="1">
    <div class="dg-form-actions">
      <button type="submit" class="dg-button">Entscheidungen verwerfen</button>
    </div>
  </form>
</section>
<?php endif; ?>
