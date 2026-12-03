<?php
/**
 * Kurzüberblick offener Sonstiges-Import-Vorschläge (wenn Staging vorhanden).
 *
 * @var array{proposals: int, remaps: int, conflicts: int, staff: int}|null $contactImportSonstigesSummary
 * @var User|null $user
 */
$summary = is_array($contactImportSonstigesSummary ?? null) ? $contactImportSonstigesSummary : null;
if ($summary === null) {
    return;
}
if (!isset($user) || !ContactFileImportService::isAllowed($user)) {
    return;
}
$proposals = (int) ($summary['proposals'] ?? 0);
$remaps = (int) ($summary['remaps'] ?? 0);
$conflicts = (int) ($summary['conflicts'] ?? 0);
$staff = (int) ($summary['staff'] ?? 0);
if ($proposals < 1 && $remaps < 1 && $conflicts < 1 && $staff < 1) {
    return;
}
?>
<section class="dg-panel dg-panel--notice dg-mb-4 dg-stack">
  <h2 class="dg-subsection-title">Import-Vorschläge (noch nicht gespeichert)</h2>
  <p class="dg-muted">
    <?= (int) $proposals ?> Kontakt-Vorschlag/Vorschläge in der Zwischenablage.
    <?php if ($remaps > 0) : ?>
      <?= (int) $remaps ?> Nummern-Anpassung(en) unten prüfen.
    <?php endif; ?>
    <?php if ($conflicts > 0) : ?>
      <?= (int) $conflicts ?> Nummernkonflikt(e) unten prüfen.
    <?php endif; ?>
    <?php if ($staff > 0) : ?>
      <?= (int) $staff ?> Mitarbeiter-Verdacht unten prüfen.
    <?php endif; ?>
    <?php if ($remaps < 1 && $conflicts < 1 && $staff < 1) : ?>
      Keine offenen Prüflisten — Speichern folgt in einem späteren Schritt.
    <?php endif; ?>
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_discard" value="1">
    <div class="dg-form-actions">
      <button type="submit" class="dg-button">Import-Vorschläge verwerfen</button>
    </div>
  </form>
</section>
