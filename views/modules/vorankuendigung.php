<?php
/** @var list<array<string, mixed>> $noticeEntries */
/** @var User $user */

$noticeEntries = is_array($noticeEntries ?? null) ? $noticeEntries : [];
$noticeSavesAck = !isset($noticeSavesAck) || $noticeSavesAck;
$noticeButton = $noticeSavesAck
    ? UiLocale::text('crm.notice.confirm', 'Gelesen und weiter')
    : UiLocale::text('crm.action.next', 'Weiter');
?>
<div class="dg-wrap">
  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= View::escape(UiLocale::text('crm.notice.title', 'Vorankündigung')) ?></h1>
    <p class="dg-lead"><?= View::escape(UiLocale::text('crm.notice.lead', 'Diese Meldungen sind noch ungelesen.')) ?></p>
  </header>

  <div class="dg-stack">
    <?php foreach ($noticeEntries as $noticeEntry) : ?>
      <?php
        $noticeDate = DateDisplay::formatDate((string) ($noticeEntry['datum'] ?? ''));
        $noticeTitle = trim((string) ($noticeEntry['titel'] ?? ''));
        $noticeText = trim((string) ($noticeEntry['text'] ?? ''));
        $noticeHref = trim((string) ($noticeEntry['ziel_href'] ?? ''));
        $noticeZielText = trim((string) ($noticeEntry['ziel_text'] ?? ''));
        $noticeLink = !empty($noticeEntry['ziel_sichtbar']) && $noticeHref !== '' && $noticeZielText !== '';
      ?>
      <section class="dg-panel">
        <?php if ($noticeDate !== '') : ?>
          <p class="dg-muted"><?= View::escape($noticeDate) ?></p>
        <?php endif; ?>
        <h2 class="dg-subsection-title"><?= View::escape($noticeTitle) ?></h2>
        <p><?= nl2br(View::escape($noticeText), false) ?></p>
        <?php if ($noticeLink) : ?>
          <p><a class="dg-button dg-button--small" href="<?= View::escape($noticeHref) ?>"><?= View::escape($noticeZielText) ?></a></p>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>

  <form class="dg-form dg-mt-4" method="post" action="/app?page=vorankuendigung">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="notice_weiter" value="1">
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= View::escape($noticeButton) ?></button>
    </div>
  </form>
</div>
