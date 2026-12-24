<?php
/** @var array<string, mixed> $websiteForm */
/** @var list<array<string, mixed>> $websiteFormSubmissions */
/** @var array<string, mixed>|null $websiteFormSubmission */
/** @var bool $canEdit */
/** @var array{type: string, message: string}|null $flash */
$formRow = $websiteForm ?? null;
$websiteFormSubmissionsPaged = is_array($websiteFormSubmissionsPaged ?? null) ? $websiteFormSubmissionsPaged : null;
if ($websiteFormSubmissionsPaged !== null && isset($websiteFormSubmissionsPaged['items'])) {
    $subs = $websiteFormSubmissionsPaged['items'];
    $inboxTotal = (int) ($websiteFormSubmissionsPaged['total'] ?? count($subs));
    $inboxPageNum = (int) ($websiteFormSubmissionsPaged['page'] ?? 1);
    $inboxTotalPages = (int) ($websiteFormSubmissionsPaged['total_pages'] ?? 1);
    $inboxPerPageKey = (string) ($websiteFormSubmissionsPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $subs = $websiteFormSubmissions ?? [];
    $inboxTotal = count($subs);
    $inboxPageNum = 1;
    $inboxTotalPages = 1;
    $inboxPerPageKey = ListPagination::DEFAULT;
}
$detail = $websiteFormSubmission ?? null;
$formId = (int) ($formRow['id'] ?? 0);
$inboxExtraQuery = ['id' => $formId];
$inboxUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
$inboxLinkedContact = null;
if (is_array($detail)) {
    $linkedContactId = (int) ($detail['contact_id'] ?? 0);
    if ($linkedContactId > 0) {
        $inboxLinkedContact = ContactRepository::findById($linkedContactId);
    }
}
$inboxCanCreateCustomer = $inboxUser instanceof User && ContactAccessResolver::canEditContact($inboxUser);
?>
<div class="dg-wrap">
  <?php
    View::partial('partials/back-nav', [
        'href' => '/app?page=website-formulare',
        'label' => WebsiteUiText::shown('Zurück zu den Formularen'),
    ]);
  ?>
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= WebsiteUiText::e('Eingänge:') ?><?= View::escape((string) ($formRow['title'] ?? 'Formular')) ?></h1>
      <p class="dg-lead"><?= $inboxTotal ?> Einträge</p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="/app?page=website-formular-form&amp;action=edit&amp;id=<?= $formId ?>"><?= WebsiteUiText::e('Formular bearbeiten') ?></a>
    </div>
  </header>

  <?php if ($detail !== null) : ?>
    <section class="dg-panel dg-mb-5">
      <h2><?= WebsiteUiText::e('Einsendung #') ?><?= (int) $detail['id'] ?></h2>
      <p class="dg-muted"><?= View::escape(View::formatDateTimeLabel((string) ($detail['created_at'] ?? ''))) ?>
        · IP <?= View::escape((string) ($detail['ip'] ?? '')) ?></p>
      <dl class="dg-media-meta-dl">
        <?php foreach ((array) ($detail['payload'] ?? []) as $entry) : ?>
          <?php if (!is_array($entry)) continue; ?>
          <div>
            <dt><?= View::escape((string) ($entry['label'] ?? '')) ?></dt>
            <dd><?php
              $v = $entry['value'] ?? '';
              if (is_array($v)) {
                  echo View::escape(implode(', ', array_map('strval', $v)));
              } else {
                  echo nl2br(View::escape((string) $v));
              }
            ?></dd>
          </div>
        <?php endforeach; ?>
      </dl>
      <?php if (!empty($detail['files'])) : ?>
        <h3><?= WebsiteUiText::e('Dateien') ?></h3>
        <ul>
          <?php foreach ((array) $detail['files'] as $file) : ?>
            <?php if (!is_array($file)) continue; ?>
            <li>
              <a href="/app?page=website-formular-inbox&amp;action=download&amp;id=<?= $formId ?>&amp;submission=<?= (int) $detail['id'] ?>&amp;file=<?= rawurlencode((string) ($file['stored_name'] ?? '')) ?>">
                <?= View::escape((string) ($file['original_name'] ?? $file['stored_name'] ?? 'Datei')) ?>
              </a>
              (<?= View::escape(number_format(((int) ($file['size'] ?? 0)) / 1024, 1, ',', '.') . ' KB') ?>)
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if ($inboxLinkedContact instanceof Contact) : ?>
        <p class="dg-mt-3">
          <?= WebsiteUiText::e('Verknüpfter Kunde:') ?>
          <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=view&amp;id=<?= (int) $inboxLinkedContact->id ?>"><?= View::escape($inboxLinkedContact->displayName !== '' ? $inboxLinkedContact->displayName : ('#' . $inboxLinkedContact->id)) ?></a>
        </p>
      <?php elseif ($inboxCanCreateCustomer) : ?>
        <form method="post" action="/app?page=website-formular-inbox&amp;id=<?= $formId ?>&amp;submission=<?= (int) $detail['id'] ?>" class="dg-form dg-mt-3">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="website_form_submission_create_contact" value="1">
          <input type="hidden" name="submission_id" value="<?= (int) $detail['id'] ?>">
          <p class="dg-field-hint"><?= WebsiteUiText::e('Ein Klick legt den Kunden an und übernimmt Name, E-Mail, Telefon, Anschrift, Nachricht und Dateien aus der Einsendung.') ?></p>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"><?= WebsiteUiText::e('Kunde anlegen') ?></button>
          </div>
        </form>
      <?php endif; ?>
      <?php if ($canEdit) : ?>
        <form method="post" action="/app?page=website-formular-inbox&amp;id=<?= $formId ?>" class="dg-mt-3" onsubmit="return confirm(<?= json_encode(WebsiteUiText::shown('Einsendung löschen?'), JSON_UNESCAPED_UNICODE) ?>);">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="website_form_submission_delete" value="1">
          <input type="hidden" name="submission_id" value="<?= (int) $detail['id'] ?>">
          <button type="submit" class="dg-button dg-button--danger"><?= WebsiteUiText::e('Löschen') ?></button>
          <a class="dg-button" href="/app?page=website-formular-inbox&amp;id=<?= $formId ?>"><?= WebsiteUiText::e('Zur Liste') ?></a>
        </form>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <?php
    View::partial('partials/list-per-page', [
        'total' => $inboxTotal,
        'perPageKey' => $inboxPerPageKey,
        'listPage' => 'website-formular-inbox',
        'extraQuery' => $inboxExtraQuery,
    ]);
  ?>
  <div class="dg-table-wrap">
    <table class="dg-table">
      <thead>
        <tr>
          <th></th>
          <th><?= WebsiteUiText::e('Datum') ?></th>
          <th><?= WebsiteUiText::e('Vorschau') ?></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($subs === []) : ?>
          <tr><td colspan="4" class="dg-table__empty"><?= WebsiteUiText::e('Noch keine Eingänge.') ?></td></tr>
        <?php else : ?>
          <?php foreach ($subs as $sub) : ?>
            <?php
              $preview = '';
              foreach ((array) ($sub['payload'] ?? []) as $entry) {
                  if (!is_array($entry)) continue;
                  $val = $entry['value'] ?? '';
                  if (is_array($val)) $val = implode(', ', $val);
                  $val = trim((string) $val);
                  if ($val !== '') {
                      $preview = mb_substr($val, 0, 80);
                      break;
                  }
              }
              $created = (string) ($sub['created_at'] ?? '');
            ?>
            <tr class="<?= empty($sub['is_read']) ? 'is-unread' : '' ?>">
              <td><?= empty($sub['is_read']) ? '<span class="dg-badge dg-badge--ok">' . WebsiteUiText::e('Neu') . '</span>' : '' ?></td>
              <td><?= View::escape(View::formatDateTimeLabel($created)) ?></td>
              <td><?= View::escape($preview !== '' ? $preview : '—') ?></td>
              <td class="dg-table__actions">
                <a class="dg-button dg-button--small" href="/app?page=website-formular-inbox&amp;id=<?= $formId ?>&amp;submission=<?= (int) ($sub['id'] ?? 0) ?>"><?= WebsiteUiText::e('Öffnen') ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php
    View::partial('partials/list-pagination-nav', [
        'total' => $inboxTotal,
        'page' => $inboxPageNum,
        'totalPages' => $inboxTotalPages,
        'perPageKey' => $inboxPerPageKey,
        'listPage' => 'website-formular-inbox',
        'extraQuery' => $inboxExtraQuery,
    ]);
  ?>
</div>
