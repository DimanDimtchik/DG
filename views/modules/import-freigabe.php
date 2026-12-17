<?php
/**
 * Nach-Login-Übersicht offener Import-Staging-Listen.
 *
 * @var User $user
 * @var list<array{id: string, title: string, detail: string, href: string, action_label: string}> $importFreigabeItems
 */
$importFreigabeItems = is_array($importFreigabeItems ?? null) ? $importFreigabeItems : [];
?>
<div class="dg-wrap">
  <header class="dg-page-header">
    <h1 class="dg-page-title">Import-Freigabe</h1>
    <p class="dg-lead">
      Dateien aus der Installation oder dem Massenimport liegen als Vorschläge bereit.
      Speichern oder Übernehmen geschieht erst hier im CRM — nichts wird still gebucht.
    </p>
  </header>

  <?php if ($importFreigabeItems === []) : ?>
    <section class="dg-panel">
      <p class="dg-lead">Derzeit keine offenen Import-Prüfungen.</p>
      <p class="dg-muted">
        Neue Dateien können Sie unter Kontakte bzw. Buchhaltung → Belege hochladen.
      </p>
      <div class="dg-btn-row dg-mt-4">
        <a class="dg-button" href="/app">Zum Dashboard</a>
      </div>
    </section>
  <?php else : ?>
    <div class="dg-stack">
      <?php foreach ($importFreigabeItems as $item) : ?>
        <section class="dg-panel dg-panel--notice">
          <h2 class="dg-subsection-title"><?= View::escape((string) ($item['title'] ?? '')) ?></h2>
          <p><?= View::escape((string) ($item['detail'] ?? '')) ?></p>
          <div class="dg-btn-row dg-mt-3">
            <a class="dg-button dg-button--primary" href="<?= View::escape((string) ($item['href'] ?? '#')) ?>">
              <?= View::escape((string) ($item['action_label'] ?? 'Öffnen')) ?>
            </a>
          </div>
        </section>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
