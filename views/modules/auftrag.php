<?php
/**
 * Akte der Auftragsbearbeitung. Nur Anzeige. Kein Standwechsel.
 *
 * @var array<string, mixed>|null $orderJobFile
 * @var bool $orderJobCanOpenVoucher
 * @var bool $orderJobCanOpenContact
 * @var array{type: string, message: string}|null $flash
 * @var bool $dbConnected
 */
$file = is_array($orderJobFile ?? null) ? $orderJobFile : [];
$chain = is_array($file['chain'] ?? null) ? $file['chain'] : [];
$canOpenVoucher = !empty($orderJobCanOpenVoucher);
$canOpenContact = !empty($orderJobCanOpenContact);
$number = trim((string) ($file['number'] ?? ''));
$title = trim((string) ($file['title'] ?? ''));
$customer = trim((string) ($file['customer'] ?? ''));
$owner = trim((string) ($file['owner'] ?? ''));
$statusLabel = trim((string) ($file['status_label'] ?? ''));
$contactId = (int) ($file['contact_id'] ?? 0);
$heading = $title !== '' ? $title : ($number !== '' ? $number : 'Auftrag');
$fmtDate = static function (string $iso): string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) !== 1) {
        return $iso !== '' ? $iso : '—';
    }

    return $m[3] . '.' . $m[2] . '.' . $m[1];
};
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <?php View::partial('partials/back-nav', [
          'href' => '/app?page=auftraege',
          'label' => 'Zurück zu Aufträgen',
      ]); ?>
      <h1 class="dg-page-title"><?= View::escape($heading) ?></h1>
      <p class="dg-lead">Kopf, Kunde, Frist und Belege dieses Auftrags.</p>
    </div>
    <?php if ($canOpenContact && $contactId > 0 && $file !== []) : ?>
      <div class="dg-toolbar">
        <a class="dg-button" href="/app?page=kontakte&amp;action=view&amp;id=<?= $contactId ?>">Kontakt öffnen</a>
      </div>
    <?php endif; ?>
  </header>

  <?php if (empty($dbConnected)) : ?>
    <div class="dg-flash dg-flash--warning">
      Datenbank nicht verbunden.
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>">Einstellungen → Datenbank</a>
    </div>
  <?php elseif ($file === []) : ?>
    <div class="dg-flash dg-flash--warning">Auftrag nicht gefunden.</div>
  <?php else : ?>
    <div class="dg-stack">
      <section class="dg-panel">
        <h2 class="dg-subsection-title">Vorgang</h2>
        <dl class="dg-dl">
          <dt>Nummer</dt>
          <dd><?= View::escape($number !== '' ? $number : '—') ?></dd>
          <dt>Kunde</dt>
          <dd><?= View::escape($customer !== '' ? $customer : '—') ?></dd>
          <dt>Stand</dt>
          <dd><?= View::escape($statusLabel !== '' ? $statusLabel : '—') ?></dd>
          <dt>Frist</dt>
          <dd><?= View::escape($fmtDate((string) ($file['due_date'] ?? ''))) ?></dd>
          <dt>Verantwortlich</dt>
          <dd><?= View::escape($owner !== '' ? $owner : '—') ?></dd>
        </dl>
      </section>

      <section class="dg-panel">
        <h2 class="dg-subsection-title">Belegkette</h2>
        <p class="dg-field-hint">Die Belege bleiben in der Buchhaltung. Hier nur der Bezug.</p>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th>Beleg</th>
                <th>Nummer</th>
                <th>Belegstatus</th>
                <th>Aktion</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($chain === []) : ?>
                <tr>
                  <td colspan="4" class="dg-table__empty">Keine Belege in der Kette.</td>
                </tr>
              <?php else : ?>
                <?php foreach ($chain as $doc) : ?>
                  <?php
                    $voucherId = (int) ($doc['id'] ?? 0);
                    $kindLabel = trim((string) ($doc['kind_label'] ?? ''));
                    $docNumber = trim((string) ($doc['number'] ?? ''));
                    $docStatus = trim((string) ($doc['status_label'] ?? ''));
                  ?>
                  <tr>
                    <td>
                      <?= View::escape($kindLabel !== '' ? $kindLabel : 'Beleg') ?>
                      <?php if (!empty($doc['is_root'])) : ?>
                        <span class="dg-badge dg-badge--muted">Kopf</span>
                      <?php endif; ?>
                    </td>
                    <td><?= View::escape($docNumber !== '' ? $docNumber : '—') ?></td>
                    <td><?= View::escape($docStatus !== '' ? $docStatus : '—') ?></td>
                    <td class="dg-table__actions">
                      <div class="dg-table__actions-group">
                        <?php if ($canOpenVoucher && $voucherId > 0) : ?>
                          <a class="dg-button dg-button--small" href="/app?page=buchhaltung-beleg-form&amp;action=edit&amp;id=<?= $voucherId ?>">Öffnen</a>
                        <?php else : ?>
                          —
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  <?php endif; ?>
</div>
