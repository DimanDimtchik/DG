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
  <h2 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.import.summary_title', 'Import-Vorschläge (noch nicht gespeichert)')) ?></h2>
  <p class="dg-muted">
    <?= View::escape(UiLocale::tf('crm.contacts.import.summary_proposals', ['count' => (string) $proposals], $proposals . ' Kontakt-Vorschlag/Vorschläge in der Zwischenablage.')) ?>
    <?php if ($remaps > 0) : ?>
      <?= View::escape(UiLocale::tf('crm.contacts.import.summary_remaps', ['count' => (string) $remaps], $remaps . ' Nummern-Anpassung(en) unten prüfen.')) ?>
    <?php endif; ?>
    <?php if ($conflicts > 0) : ?>
      <?= View::escape(UiLocale::tf('crm.contacts.import.summary_conflicts', ['count' => (string) $conflicts], $conflicts . ' Nummernkonflikt(e) unten prüfen.')) ?>
    <?php endif; ?>
    <?php if ($staff > 0) : ?>
      <?= View::escape(UiLocale::tf('crm.contacts.import.summary_staff', ['count' => (string) $staff], $staff . ' Mitarbeiter-Verdacht unten prüfen.')) ?>
    <?php endif; ?>
    <?php if ($remaps < 1 && $conflicts < 1 && $staff < 1) : ?>
      <?= View::escape(UiLocale::text('crm.contacts.import.summary_clear', 'Keine offenen Prüflisten — Speichern folgt in einem späteren Schritt.')) ?>
    <?php endif; ?>
  </p>
  <form method="post" action="/app?page=kontakte" class="dg-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="contact_import_sonstiges_discard" value="1">
    <div class="dg-form-actions">
      <button type="submit" class="dg-button"><?= View::escape(UiLocale::text('crm.contacts.import.discard', 'Import-Vorschläge verwerfen')) ?></button>
    </div>
  </form>
</section>
