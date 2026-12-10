<?php
declare(strict_types=1);

/**
 * Rendert CRM-App-Screens: Shell + Abschnitte (Akkordeon ab 2).
 */
final class CrmAppPageLayout
{
    public const ACCORDION_MIN_SECTIONS = 2;

    public static function shouldUseAccordion(int $sectionCount): bool
    {
        return $sectionCount >= self::ACCORDION_MIN_SECTIONS;
    }

    public static function render(CrmAppScreen $screen): void
    {
        $useAccordion = $screen->useAccordion();
        $sections = $screen->sections();
        $toolbar = $screen->toolbar();
        $hasToolbar = $toolbar !== [];
        ?>
<div class="<?= View::escape($screen->wrapClass()) ?>">
  <?php if ($screen->shouldRenderFlash()) : ?>
    <?php View::render('partials/flash', ['flash' => $screen->flash()]); ?>
  <?php endif; ?>

  <header class="dg-page-header<?= $hasToolbar ? ' dg-page-header--toolbar' : '' ?>">
    <div>
      <h1 class="dg-page-title"><?= View::escape($screen->title()) ?></h1>
      <?php if ($screen->lead() !== '') : ?>
        <p class="dg-lead"><?= $screen->lead() ?></p>
      <?php endif; ?>
    </div>
    <?php if ($hasToolbar) : ?>
      <div class="dg-toolbar">
        <?php foreach ($toolbar as $btn) : ?>
          <?php
            $rawHtml = (string) ($btn['html'] ?? '');
            if ($rawHtml !== '') {
                echo $rawHtml;
                continue;
            }
            $label = (string) ($btn['label'] ?? '');
            $href = (string) ($btn['href'] ?? '#');
            if ($label === '') {
                continue;
            }
            $primary = !empty($btn['primary']);
            $titleAttr = trim((string) ($btn['title'] ?? ''));
          ?>
          <a
            class="dg-button<?= $primary ? ' dg-button--primary' : '' ?>"
            href="<?= View::escape($href) ?>"
            <?php if ($titleAttr !== '') : ?>title="<?= View::escape($titleAttr) ?>"<?php endif; ?>
          ><?= View::escape($label) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </header>

  <?php $screen->renderPreamble(); ?>

  <?php foreach ($sections as $section) : ?>
    <?php if ($useAccordion) : ?>
      <details
        class="dg-collapsible-form"
        id="<?= View::escape($section->id()) ?>"
        <?= $section->isOpen() ? ' open' : '' ?>
      >
        <summary class="dg-subsection-title dg-collapsible-form__summary">
          <?= View::escape($section->summaryLabel()) ?>
        </summary>
        <div class="dg-collapsible-form__body">
          <?php $section->renderBody(); ?>
        </div>
      </details>
    <?php else : ?>
      <?php $section->renderBody(); ?>
    <?php endif; ?>
  <?php endforeach; ?>
</div>
        <?php
    }
}
