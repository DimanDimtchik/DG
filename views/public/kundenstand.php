<?php
/**
 * Öffentliche Seite Kundenstand. Nur Bezeichnung, Stand und Termin.
 * Kein Login, keine Beträge, keine Namen, keine internen Angaben.
 *
 * @var bool $customerStatusOpen
 * @var string $customerStatusCompany
 * @var array{title?: string, status_label?: string, due_label?: string, appointments?: list<string>}|null $customerStatus
 */
$open = !empty($customerStatusOpen);
$company = trim((string) ($customerStatusCompany ?? ''));
$data = is_array($customerStatus ?? null) ? $customerStatus : [];
$title = trim((string) ($data['title'] ?? ''));
$statusLabel = trim((string) ($data['status_label'] ?? ''));
$dueLabel = trim((string) ($data['due_label'] ?? ''));
$appointments = [];
if (is_array($data['appointments'] ?? null)) {
    foreach ($data['appointments'] as $appointment) {
        $slot = trim((string) $appointment);
        if ($slot !== '') {
            $appointments[] = $slot;
        }
    }
}
$pageTitle = OrderUiText::shown('Kundenstand') . ($company !== '' ? ' – ' . $company : '');
$hasTermin = $dueLabel !== '' || $appointments !== [];
?>
<!DOCTYPE html>
<html lang="<?= View::escape(UiLocale::htmlLang()) ?>">
<head>
<?php View::render('partials/head', compact('pageTitle')); ?>
</head>
<body>
<div class="dg-wrap">
  <header class="dg-page-header">
    <?php if ($company !== '') : ?>
      <p class="dg-muted"><?= View::escape($company) ?></p>
    <?php endif; ?>
    <h1 class="dg-page-title"><?= OrderUiText::e('Kundenstand') ?></h1>
    <p class="dg-lead"><?= OrderUiText::e('Stand und Termin dieses Auftrags.') ?></p>
  </header>

  <section class="dg-panel">
    <?php if (!$open) : ?>
      <p><?= View::escape(OrderUiText::shown(OrderJobCustomerStatusService::CLOSED_MESSAGE)) ?></p>
    <?php else : ?>
      <div class="dg-stack">
        <div>
          <p class="dg-muted"><?= OrderUiText::e('Bezeichnung') ?></p>
          <p class="dg-readonly"><?= View::escape($title !== '' ? $title : '—') ?></p>
        </div>
        <div>
          <p class="dg-muted"><?= OrderUiText::e('Stand') ?></p>
          <p class="dg-readonly"><?= View::escape($statusLabel !== '' ? OrderUiText::shown($statusLabel) : '—') ?></p>
        </div>
        <div>
          <p class="dg-muted"><?= OrderUiText::e('Termin') ?></p>
          <?php if (!$hasTermin) : ?>
            <p class="dg-readonly"><?= OrderUiText::e('Kein Termin hinterlegt.') ?></p>
          <?php else : ?>
            <?php if ($dueLabel !== '') : ?>
              <p class="dg-readonly"><?= View::escape($dueLabel) ?></p>
            <?php endif; ?>
            <?php foreach ($appointments as $appointment) : ?>
              <p class="dg-readonly"><?= View::escape($appointment) ?></p>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>
</div>
</body>
</html>
