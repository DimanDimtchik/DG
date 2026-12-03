<?php
/**
 * Speichern der Sonstiges-Import-Vorschläge, wenn Prüflisten leer sind.
 *
 * @var bool $contactImportSonstigesReady
 * @var int $contactImportSonstigesReadyCount
 * @var User|null $user
 */
$ready = !empty($contactImportSonstigesReady);
$readyCount = max(0, (int) ($contactImportSonstigesReadyCount ?? 0));
if (!$ready || $readyCount < 1) {
    return;
}
if (!isset($user) || !ContactFileImportService::isAllowed($user)) {
    return;
}
?>
<section class="dg-panel dg-panel--notice dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title">Import speichern</h2>
  <p class="dg-muted">
    Alle Prüflisten sind erledigt.
    <?= (int) $readyCount ?> Kontakt<?= $readyCount === 1 ? '' : 'e' ?> können jetzt dauerhaft angelegt bzw. aktualisiert werden.
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <div class="dg-form-actions">
      <button type="submit" name="contact_import_sonstiges_commit" value="1" class="dg-button dg-button--primary">
        Kontakte speichern
      </button>
      <button type="submit" name="contact_import_sonstiges_discard" value="1" class="dg-button dg-button--ghost">
        Verwerfen
      </button>
    </div>
  </form>
</section>
