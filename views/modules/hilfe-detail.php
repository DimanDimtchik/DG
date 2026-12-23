<?php
/** @var array<string, mixed>|null $hilfeEntry */
/** @var string $hilfeEntryId */
/** @var string $hilfeSearch */
/** @var bool $hilfeCareAllowed */
/** @var bool $hilfeFromMask */

$hilfeEntry = is_array($hilfeEntry ?? null) ? $hilfeEntry : null;
$hilfeEntryId = trim((string) ($hilfeEntryId ?? ''));
$hilfeSearch = trim((string) ($hilfeSearch ?? ''));
$hilfeCareAllowed = (bool) ($hilfeCareAllowed ?? false);
$hilfeFromMask = (bool) ($hilfeFromMask ?? false);
$hilfeBackHref = '/app?page=hilfe';
if ($hilfeSearch !== '') {
    $hilfeBackHref .= '&q=' . rawurlencode($hilfeSearch);
}
$hilfeCareHref = $hilfeEntry !== null ? trim((string) ($hilfeEntry['pflegeort_href'] ?? '')) : '';
$hilfeMaskReturn = $hilfeFromMask && $hilfeCareAllowed && $hilfeCareHref !== '';

$hilfeShown = static function (string $value, string $emptyKey, string $emptyGerman): string {
    $value = trim($value);
    if ($value !== '') {
        return $value;
    }

    return UiLocale::text($emptyKey, $emptyGerman);
};
?>
<div class="dg-wrap">
  <header class="dg-page-header">
    <div>
      <?php View::partial('partials/back-nav', [
          'href' => $hilfeBackHref,
          'label' => UiLocale::text('crm.help.back_list', 'Zurück zur Liste'),
      ]); ?>
      <?php if ($hilfeMaskReturn) : ?>
        <?php View::partial('partials/back-nav', [
            'href' => $hilfeCareHref,
            'label' => UiLocale::text('crm.help.back_form', 'Zurück zur Maske'),
        ]); ?>
      <?php endif; ?>
      <h1 class="dg-page-title"><?= View::escape($hilfeEntry !== null ? (string) ($hilfeEntry['label'] ?? '') : UiLocale::text('crm.help.title', 'Hilfe')) ?></h1>
      <?php if ($hilfeEntry !== null && trim((string) ($hilfeEntry['bereich'] ?? '')) !== '') : ?>
        <p class="dg-lead"><?= View::escape((string) $hilfeEntry['bereich']) ?></p>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($hilfeEntry === null) : ?>
    <p class="dg-flash dg-flash--warning"><?= View::escape(UiLocale::text('crm.help.missing', 'Dieser Eintrag ist nicht vorhanden.')) ?></p>
  <?php else : ?>
    <?php
      $hilfeCareText = trim((string) ($hilfeEntry['pflegeort_text'] ?? ''));
      $hilfeDeps = is_array($hilfeEntry['abhaengigkeiten'] ?? null) ? $hilfeEntry['abhaengigkeiten'] : [];
      $hilfeVideos = is_array($hilfeEntry['videos'] ?? null) ? $hilfeEntry['videos'] : [];
    ?>
    <section class="dg-panel">
      <dl class="dg-dl">
        <dt><?= View::escape(UiLocale::text('crm.help.col_label', 'Label')) ?></dt>
        <dd><?= View::escape($hilfeShown((string) ($hilfeEntry['label'] ?? ''), 'crm.help.none', 'Keine Angabe')) ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.help.field', 'Feld')) ?></dt>
        <dd><?= View::escape($hilfeShown((string) ($hilfeEntry['feld'] ?? ''), 'crm.help.none', 'Keine Angabe')) ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.help.type', 'Typ')) ?></dt>
        <dd><?= View::escape($hilfeShown((string) ($hilfeEntry['typ'] ?? ''), 'crm.help.none', 'Keine Angabe')) ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.help.pattern', 'Muster')) ?></dt>
        <dd><?= View::escape($hilfeShown((string) ($hilfeEntry['muster'] ?? ''), 'crm.help.pattern_none', 'Keines geprüft.')) ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.help.validation', 'Validierung')) ?></dt>
        <dd><?= View::escape($hilfeShown((string) ($hilfeEntry['validierung'] ?? ''), 'crm.help.validation_none', 'Keine Prüfung im Programm hinterlegt.')) ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.help.col_purpose', 'Zweck')) ?></dt>
        <dd><?= View::escape($hilfeShown((string) ($hilfeEntry['zweck'] ?? ''), 'crm.help.none', 'Keine Angabe')) ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.help.dependencies', 'Abhängigkeiten')) ?></dt>
        <dd>
          <?php if ($hilfeDeps === []) : ?>
            <?= View::escape(UiLocale::text('crm.help.dependencies_none', 'Keine Abhängigkeit hinterlegt.')) ?>
          <?php else : ?>
            <ul class="dg-list">
              <?php foreach ($hilfeDeps as $hilfeDep) : ?>
                <li><?= View::escape((string) $hilfeDep) ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </dd>
        <dt><?= View::escape(UiLocale::text('crm.help.care_place', 'Pflegeort')) ?></dt>
        <dd>
          <?php if ($hilfeCareAllowed && $hilfeCareHref !== '') : ?>
            <a class="dg-button dg-button--small" href="<?= View::escape($hilfeCareHref) ?>"><?= View::escape($hilfeCareText !== '' ? $hilfeCareText : UiLocale::text('crm.help.care_open', 'Maske öffnen')) ?></a>
          <?php elseif ($hilfeCareText !== '') : ?>
            <?= View::escape($hilfeCareText) ?>
          <?php else : ?>
            <?= View::escape(UiLocale::text('crm.help.none', 'Keine Angabe')) ?>
          <?php endif; ?>
        </dd>
        <dt><?= View::escape(UiLocale::text('crm.help.videos', 'Videos')) ?></dt>
        <dd>
          <?php if ($hilfeVideos === []) : ?>
            <?= View::escape(UiLocale::text('crm.help.videos_none', 'Kein Video hinterlegt.')) ?>
          <?php else : ?>
            <ul class="dg-list">
              <?php foreach ($hilfeVideos as $hilfeVideo) : ?>
                <?php
                  $hilfeVideoTitle = trim((string) ($hilfeVideo['titel'] ?? ''));
                  $hilfeVideoSlug = trim((string) ($hilfeVideo['slug'] ?? ''));
                  $hilfeVideoShown = $hilfeVideoTitle !== '' ? $hilfeVideoTitle : $hilfeVideoSlug;
                  $hilfeVideoHref = trim((string) ($hilfeVideo['href'] ?? ''));
                  $hilfeVideoUser = ($user ?? null) instanceof User ? $user : null;
                  $hilfeVideoLinked = $hilfeVideoHref !== '' && (
                      $hilfeVideoUser === null
                          ? str_starts_with($hilfeVideoHref, '/app?page=akademie&')
                          : HelpCatalog::videoHrefAllowed($hilfeVideoHref, $hilfeVideoUser)
                  );
                ?>
                <?php if ($hilfeVideoShown !== '') : ?>
                  <li>
                    <?php if ($hilfeVideoLinked) : ?>
                      <a class="dg-button dg-button--small" href="<?= View::escape($hilfeVideoHref) ?>"><?= View::escape($hilfeVideoShown) ?></a>
                    <?php else : ?>
                      <?= View::escape($hilfeVideoShown) ?>
                    <?php endif; ?>
                  </li>
                <?php endif; ?>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </dd>
      </dl>
    </section>
  <?php endif; ?>
</div>
