<?php
/**
 * Public website page template.
 *
 * Expected variables: $page, $chrome, $menu, $design, $seoMeta
 */
$title = View::escape($page['title'] ?? '');
$chrome = $chrome ?? WebsiteSettings::chromeDefaults();
$menu = $menu ?? WebsiteSettings::menuDefaults();
$design = $design ?? WebsiteSettings::designDefaults();
$headerIconStyle = WebsiteMenuIcons::headerIconStyleDefaults();
$headerIconVars = WebsiteMenuIcons::iconStyleCssVars($headerIconStyle);
$menuIconRight = $headerIconStyle['position'] === 'right';
$layout = $page['layout'] ?? ['rows' => []];
$pageStyle = WebsitePageStyle::normalize(is_array($layout['page_style'] ?? null) ? $layout['page_style'] : null);
$pageBodyCss = WebsitePageStyle::toBodyCss($pageStyle);
$pageMainCss = WebsitePageStyle::toMainCss($pageStyle);
$bookingPreview = !empty($previewMode);
$needsBookingAssets = PublicBookingPageRenderer::pageNeedsAssets(is_array($page) ? $page : []);
$siteName = View::escape($chrome['header_title'] ?: (string) App::config('crm_name'));
$seoCanonical = trim((string) ($page['canonical_path'] ?? ''));
if ($seoCanonical === '') {
    $seoCanonical = (string) ($page['slug'] ?? '');
}
$seoPage = [
    'title' => (string) ($page['title'] ?? ''),
    'description' => (string) ($page['description'] ?? ''),
    'url' => App::publicBaseUrl() . '/' . ltrim($seoCanonical, '/'),
    'type' => 'website',
];
if (($page['slug'] ?? '') === 'startseite' && $seoCanonical === '') {
    $seoPage['url'] = App::publicBaseUrl() . '/';
}
if ($seoCanonical === 'startseite' || $seoCanonical === '/') {
    $seoPage['url'] = App::publicBaseUrl() . '/';
}
$previewMode = !empty($previewMode);
$previewFrame = !empty($previewFrame);
$isDraft = ($page['status'] ?? '') !== WebsitePageRepository::STATUS_PUBLISHED;
if ($previewMode) {
    $seoPage['noindex'] = true;
}
if ($previewMode && !$previewFrame) {
    require DG_ROOT . '/views/website-preview-shell.php';
    return;
}
WebsitePageviewTracker::trackPublicPage(is_array($page ?? null) ? $page : null, $previewMode);
$formFlashById = [];
$flashFormId = (int) ($_GET['form_id'] ?? 0);
if (!empty($_GET['form_ok']) && $flashFormId > 0) {
    $formFlashById[$flashFormId] = ['ok' => true];
}
if (!empty($_GET['form_err']) && $flashFormId > 0) {
    $formFlashById[$flashFormId] = ['error' => (string) $_GET['form_err']];
}
?>
<!DOCTYPE html>
<html lang="<?= View::escape(UiLocale::htmlLang()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?= SeoMeta::renderHead($seoPage) ?>
  <title><?= $title ?> – <?= $siteName ?></title>
  <?php if (AppearanceSettings::hasFavicon()) : ?>
    <?php if (AppearanceSettings::faviconIsSvg()) : ?>
      <link rel="icon" href="/app/favicon" type="image/svg+xml">
    <?php endif; ?>
    <link rel="icon" href="/app/favicon?size=32" type="image/png" sizes="32x32">
    <link rel="icon" href="/app/favicon?size=16" type="image/png" sizes="16x16">
    <link rel="apple-touch-icon" href="/app/favicon?size=48">
  <?php endif; ?>
  <style>
    :root {
      --ws-primary: <?= View::escape($design['primary']) ?>;
      --ws-bg: <?= View::escape($design['background']) ?>;
      --ws-text: <?= View::escape($design['text']) ?>;
<?php foreach ($headerIconVars as $var => $val) : ?>
      <?= View::escape($var) ?>: <?= View::escape($val) ?>;
<?php endforeach; ?>
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html { height: 100%; }
    body {
      min-height: 100%;
      min-height: 100dvh;
      display: flex;
      flex-direction: column;
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      color: var(--ws-text);
      background: var(--ws-bg);
<?php if ($pageBodyCss !== '') : ?>
      <?= $pageBodyCss ?>;
<?php endif; ?>
      line-height: 1.6;
    }
    a { color: var(--ws-primary); }
    .ws-preview-banner {
      background: #fef3c7;
      color: #92400e;
      text-align: center;
      padding: 8px 16px;
      font-size: 0.85rem;
      border-bottom: 1px solid #fcd34d;
    }
    .ws-preview-banner a { color: #92400e; font-weight: 600; }

    .ws-booking-disabled,
    .ws-booking-preview-hint {
      padding: 16px 18px;
      border-radius: 8px;
      background: #fff7ed;
      border: 1px solid #fed7aa;
      color: #9a3412;
      margin: 12px 0;
    }

    .ws-pricelist { margin: 8px 0 24px; }
    .ws-pricelist__note { font-size: 0.9rem; opacity: 0.85; margin-bottom: 18px; }
    .ws-pricelist__empty {
      padding: 16px 18px; border-radius: 8px; background: #f8fafc;
      border: 1px solid #e2e8f0; color: #475569;
    }
    .ws-pricelist__section { margin: 0 0 28px; }
    .ws-pricelist__heading {
      font-size: 1.25rem; margin: 0 0 10px; color: var(--ws-primary);
      border-bottom: 2px solid var(--ws-primary); padding-bottom: 6px;
    }
    .ws-pricelist__table-wrap { overflow-x: auto; }
    .ws-pricelist__table {
      width: 100%; border-collapse: collapse; font-size: 0.95rem;
      background: #fff;
    }
    .ws-pricelist__table th,
    .ws-pricelist__table td {
      text-align: left; padding: 10px 12px; border-bottom: 1px solid #e2e8f0;
      vertical-align: top;
    }
    .ws-pricelist__table th {
      font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.03em;
      color: #64748b; background: #f8fafc;
    }
    .ws-pricelist__table tbody tr:hover { background: #f8fafc; }
    .ws-pricelist__title { display: block; font-weight: 600; }
    .ws-pricelist__desc {
      display: block; margin-top: 2px; font-size: 0.88rem; color: #64748b;
    }
    .ws-pricelist__price { white-space: nowrap; font-variant-numeric: tabular-nums; font-weight: 600; }
    @media (max-width: 700px) {
      .ws-pricelist__table thead { display: none; }
      .ws-pricelist__table tr {
        display: block; margin-bottom: 12px; border: 1px solid #e2e8f0;
        border-radius: 8px; padding: 8px 0; background: #fff;
      }
      .ws-pricelist__table td {
        display: flex; justify-content: space-between; gap: 12px;
        border-bottom: 1px solid #f1f5f9; padding: 8px 12px;
      }
      .ws-pricelist__table td:last-child { border-bottom: none; }
      .ws-pricelist__table td::before {
        content: attr(data-label); font-weight: 600; color: #64748b; flex: 0 0 35%;
      }
    }
    .tk-book-wrap--embedded .tk-book {
      max-width: 100%;
      padding-left: 0;
      padding-right: 0;
    }

    /* Header */
    .ws-header { flex-shrink: 0; width: 100%; background: var(--ws-primary); color: #fff; padding: 20px 0; }
    .ws-header__inner { max-width: 1140px; margin: 0 auto; padding: 0 20px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
    .ws-header__brand { flex: 1 1 auto; min-width: 0; }
    .ws-header__title { font-size: 1.4rem; font-weight: 700; }
    .ws-header__tagline { font-size: 0.9rem; opacity: 0.85; }
    .ws-nav-toggle {
      display: none; align-items: center; justify-content: center;
      width: 42px; height: 42px; padding: 0; border: 1px solid rgba(255,255,255,0.45);
      border-radius: 6px; background: transparent; color: #fff; cursor: pointer;
    }
    .ws-nav-toggle:hover { background: rgba(255,255,255,0.15); }
    .ws-nav-toggle__bars {
      display: block; width: 18px; height: 2px; background: currentColor; position: relative;
    }
    .ws-nav-toggle__bars::before, .ws-nav-toggle__bars::after {
      content: ''; position: absolute; left: 0; width: 18px; height: 2px; background: currentColor;
    }
    .ws-nav-toggle__bars::before { top: -6px; }
    .ws-nav-toggle__bars::after { top: 6px; }
    .ws-nav { display: flex; gap: 4px; flex-wrap: wrap; align-items: center; }
    .ws-nav a, .ws-nav__toggle {
      color: #fff; text-decoration: none; padding: 6px 14px; border-radius: 4px; font-size: 0.95rem;
      transition: background 0.15s; display: inline-flex; align-items: center; gap: var(--ws-nav-icon-gap, 0.4em);
      background: transparent; border: 0; font: inherit; text-align: left; cursor: pointer;
    }
    .ws-nav.ws-nav--icon-right a,
    .ws-nav.ws-nav--icon-right .ws-nav__toggle { flex-direction: row-reverse; text-align: right; }
    .ws-nav a:hover, .ws-nav a.active { background: rgba(255,255,255,0.18); }
    .ws-nav__item { position: relative; }
    .ws-nav__toggle:hover, .ws-nav__item:hover > .ws-nav__toggle, .ws-nav__item.is-open > .ws-nav__toggle { background: rgba(255,255,255,0.18); }
    .ws-nav__icon, .ws-nav__caret {
      width: var(--ws-nav-icon-size, 1.05em); height: var(--ws-nav-icon-size, 1.05em);
      flex-shrink: 0; display: block; color: var(--ws-nav-icon-color, currentColor);
    }
    .ws-nav__caret {
      width: 0.85em; height: 0.85em; flex-shrink: 0; margin-left: 0.15em;
      transition: transform 0.15s ease;
    }
    .ws-nav__item.is-open > .ws-nav__toggle .ws-nav__caret { transform: rotate(180deg); }
    .ws-nav__sub { display: none; position: absolute; top: 100%; left: 0; min-width: 180px; background: #fff; color: var(--ws-text); border-radius: 6px; box-shadow: 0 8px 24px rgba(0,0,0,0.15); padding: 6px 0; z-index: 40; }
    .ws-nav__item:hover > .ws-nav__sub, .ws-nav__item.is-open > .ws-nav__sub { display: block; }
    .ws-nav__sub a { display: flex; align-items: center; gap: var(--ws-nav-icon-gap, 0.4em); color: var(--ws-text); padding: 8px 14px; border-radius: 0; }
    .ws-nav__sub a.ws-nav__link--icon-right { flex-direction: row-reverse; text-align: right; }
    .ws-nav__sub a .ws-nav__icon { color: var(--ws-nav-icon-color, var(--ws-primary)); stroke-width: var(--ws-nav-icon-stroke, 1.75); }
    .ws-nav__sub a:hover .ws-nav__icon, .ws-nav__sub a.active .ws-nav__icon {
      color: var(--ws-nav-icon-hover-color, var(--ws-nav-icon-color, var(--ws-primary)));
    }
    .ws-nav__sub a:hover, .ws-nav__sub a.active { background: #f3f4f6; color: var(--ws-primary); }
    .ws-nav__badge { font-size: 0.7rem; opacity: 0.85; margin-left: 4px; padding: 1px 6px; border-radius: 999px; background: rgba(110,98,88,0.12); }
    .ws-nav__sub a.ws-nav__link--icon-hide-mobile .ws-nav__icon { display: inline-flex; }
    .ws-header.is-compact .ws-nav__sub a.ws-nav__link--icon-hide-mobile .ws-nav__icon { display: none; }
    .ws-nav__sub a.ws-nav__link--no-icon .ws-nav__icon { display: none !important; }

    /* Mobile / compact nav panel */
    .ws-header.is-compact .ws-nav-toggle { display: inline-flex; }
    .ws-header.is-compact .ws-nav {
      display: none; flex-direction: column; align-items: stretch; flex: 1 1 100%;
      width: 100%; gap: 2px; padding-top: 8px;
    }
    .ws-header.is-compact.is-nav-open .ws-nav { display: flex; }
    .ws-header.is-compact .ws-nav__item { width: 100%; }
    .ws-header.is-compact .ws-nav__sub {
      position: static; box-shadow: none; border-radius: 0; margin: 0 0 4px 12px;
      background: rgba(255,255,255,0.12); padding: 4px 0;
    }
    .ws-header.is-compact .ws-nav__sub a { color: #fff; }
    .ws-header.is-compact .ws-nav__sub a:hover,
    .ws-header.is-compact .ws-nav__sub a.active { background: rgba(255,255,255,0.18); color: #fff; }
    .ws-header.is-compact .ws-nav__item:hover > .ws-nav__sub { display: none; }
    .ws-header.is-compact .ws-nav__item.is-open > .ws-nav__sub { display: block; }

    /* Main */
    .ws-main {
      flex: 1 0 auto;
      width: 100%;
      max-width: 1140px;
      margin: 0 auto;
      padding: 40px 20px;
<?php if ($pageMainCss !== '') : ?>
      <?= $pageMainCss ?>;
<?php endif; ?>
    }
    .ws-legal-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 24px; }
    .ws-legal-tabs a {
      display: inline-block; padding: 8px 14px; border-radius: 6px;
      border: 1px solid rgba(0,0,0,0.12); text-decoration: none; color: inherit;
      background: rgba(255,255,255,0.6);
    }
    .ws-legal-tabs a.is-active { border-color: var(--ws-primary); color: var(--ws-primary); font-weight: 600; }

    /* Row / Col grid */
    .ws-row { display: flex; gap: 24px; margin-bottom: 24px; flex-wrap: wrap; }
    .ws-col { min-width: 0; }
    .ws-col-12 { flex: 0 0 100%; max-width: 100%; }
    .ws-col-6 { flex: 0 0 calc(50% - 12px); max-width: calc(50% - 12px); }
    .ws-col-4 { flex: 0 0 calc(33.333% - 16px); max-width: calc(33.333% - 16px); }
    @media (max-width: 768px) {
      .ws-col-6, .ws-col-4 { flex: 0 0 100%; max-width: 100%; }
    }

    /* Blocks */
    .ws-block { margin-bottom: 16px; }
    .ws-block h1 { --ws-heading-base: 2rem; font-size: var(--ws-heading-base); margin-bottom: 12px; }
    .ws-block h2 { --ws-heading-base: 1.5rem; font-size: var(--ws-heading-base); margin-bottom: 10px; }
    .ws-block h3 { --ws-heading-base: 1.25rem; font-size: var(--ws-heading-base); margin-bottom: 8px; }
    .ws-block h4 { --ws-heading-base: 1.1rem; font-size: var(--ws-heading-base); margin: 16px 0 8px; }
    .ws-block h5 { --ws-heading-base: 1rem; font-size: var(--ws-heading-base); margin: 14px 0 6px; }
    .ws-block h6 { --ws-heading-base: 0.9rem; font-size: var(--ws-heading-base); margin: 12px 0 6px; }
    .ws-block p { margin-bottom: 8px; }
    .ws-block .ws-list { margin: 0 0 12px 1.25rem; padding-left: 1.25rem; }
    .ws-block .ws-list li + li { margin-top: 4px; }
    .ws-block .ws-list.ws-list--custom { list-style: none; padding-left: 0; margin-left: 0; }
    .ws-block .ws-list.ws-list--custom > li { position: relative; padding-left: 1.55em; }
    .ws-block .ws-list.ws-list--custom > li::before {
      position: absolute; left: 0; top: 0; line-height: inherit;
    }
    .ws-block .ws-list--m-heart > li::before { content: "♥"; color: var(--ws-primary, #2563eb); }
    .ws-block .ws-list--m-arrow > li::before { content: "→"; }
    .ws-block .ws-list--m-arrow-bold > li::before { content: "➤"; color: var(--ws-primary, #2563eb); }
    .ws-block .ws-list--m-diamond > li::before { content: "◆"; }
    .ws-block .ws-list--m-check > li::before { content: "✓"; color: #15803d; }
    .ws-block .ws-list--m-star > li::before { content: "★"; color: #ca8a04; }
    .ws-block .ws-list--m-image > li::before {
      content: ""; top: 0.2em; width: 1.1em; height: 1.1em;
      background: var(--ws-list-marker-image) center / contain no-repeat;
    }
    .ws-content-table-wrap { overflow-x: auto; margin: 12px 0 20px; }
    .ws-content-table {
      width: 100%; border-collapse: collapse; font-size: 0.95rem;
      background: #fff; border: 1px solid #cbd5e1;
    }
    .ws-content-table th,
    .ws-content-table td {
      text-align: left; padding: 10px 12px; vertical-align: top;
      border: 1px solid #cbd5e1;
    }
    .ws-content-table th {
      background: #f1f5f9; font-weight: 600; color: #334155;
    }
    .ws-content-table tbody tr:nth-child(even) { background: #f8fafc; }
    .ws-block table:not(.ws-content-table):not(.ws-pricelist__table) {
      width: 100%; border-collapse: collapse; margin: 12px 0 20px; font-size: 0.95rem;
      border: 1px solid #cbd5e1;
    }
    .ws-block table:not(.ws-content-table):not(.ws-pricelist__table) th,
    .ws-block table:not(.ws-content-table):not(.ws-pricelist__table) td {
      border: 1px solid #cbd5e1; padding: 10px 12px; vertical-align: top; text-align: left;
    }
    .ws-block table:not(.ws-content-table):not(.ws-pricelist__table) th {
      background: #f1f5f9; font-weight: 600;
    }
    .ws-block blockquote.ws-quote {
      margin: 0 0 12px;
      padding: 10px 14px;
      border-left: 3px solid var(--ws-primary);
      background: color-mix(in srgb, var(--ws-primary) 8%, transparent);
      border-radius: 0 6px 6px 0;
    }
    .ws-block img { max-width: 100%; height: auto; border-radius: 6px; margin: 0 0 12px; display: block; }
    .ws-feature-icon {
      display: inline-flex; align-items: center; justify-content: center;
      width: 48px; height: 48px; margin: 0 0 10px;
      border-radius: 12px; background: #f3efe9; color: #5c4a3a;
    }
    .ws-feature-icon svg { width: 28px; height: 28px; display: block; }
    .ws-block .ws-btn { display: inline-block; padding: 10px 24px; background: var(--ws-primary); color: #fff; text-decoration: none; border-radius: 6px; font-weight: 600; transition: opacity 0.15s; border: none; cursor: pointer; font: inherit; margin: 0 8px 8px 0; }
    .ws-block .ws-btn:hover { opacity: 0.85; }
    /* App-Store-Buttons ohne Link: im DOM, öffentlich unsichtbar */
    .ws-block .ws-btn--pending { display: none !important; }

    .ws-form { margin: 8px 0 16px; }
    .ws-form__flash { padding: 12px 14px; border-radius: 8px; margin-bottom: 12px; }
    .ws-form__flash--ok { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
    .ws-form__flash--error { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
    .ws-form__form { display: block; padding: 20px; background: #f9f9f9; border: 1px solid #eee; border-radius: 8px; }
    .ws-form__grid { display: flex; flex-wrap: wrap; gap: 12px; }
    .ws-form__cell { min-width: 0; }
    .ws-form__cell--12 { flex: 0 0 100%; max-width: 100%; }
    .ws-form__cell--9 { flex: 0 0 calc(75% - 9px); max-width: calc(75% - 9px); }
    .ws-form__cell--8 { flex: 0 0 calc(66.66% - 8px); max-width: calc(66.66% - 8px); }
    .ws-form__cell--6 { flex: 0 0 calc(50% - 6px); max-width: calc(50% - 6px); }
    .ws-form__cell--4 { flex: 0 0 calc(33.33% - 8px); max-width: calc(33.33% - 8px); }
    .ws-form__cell--3 { flex: 0 0 calc(25% - 9px); max-width: calc(25% - 9px); }
    @media (max-width: 768px) {
      .ws-form__cell--9, .ws-form__cell--8, .ws-form__cell--6, .ws-form__cell--4, .ws-form__cell--3 { flex: 0 0 100%; max-width: 100%; }
    }
    .ws-form__label { display: flex; flex-direction: column; gap: 6px; font-size: 0.95rem; }
    .ws-form input[type="text"], .ws-form input[type="email"], .ws-form input[type="tel"], .ws-form input[type="file"], .ws-form select, .ws-form textarea {
      padding: 10px; border: 1px solid #ddd; border-radius: 4px; font: inherit; width: 100%; background: #fff;
    }
    .ws-form__choices { display: flex; flex-direction: column; gap: 6px; }
    .ws-form__choice {
      display: flex; flex-direction: row; align-items: flex-start; justify-content: flex-start;
      gap: 8px; font-size: 0.95rem; text-align: left; width: 100%;
    }
    .ws-form__choice input[type="checkbox"],
    .ws-form__choice input[type="radio"] {
      width: auto; flex-shrink: 0; margin: 0.25em 0 0; padding: 0;
    }
    .ws-form__consent { margin: 4px 0; }
    .ws-form__appt-status--ok { color: #065f46; }
    .ws-form__appt-status--err { color: #991b1b; }
    .ws-form__help { color: #666; font-size: 0.85rem; }
    .ws-form__req { color: #b91c1c; }
    .ws-form__heading { margin: 4px 0 0; font-size: 1.2rem; }
    .ws-form__paragraph { margin: 0; color: #555; }
    .ws-form__captcha input[type="text"] { max-width: 140px; }

    /* Footer — bei kurzem Inhalt am unteren Fensterrand */
    .ws-footer {
      flex-shrink: 0;
      width: 100%;
      background: #f5f5f5;
      color: #666;
      padding: 24px 0;
      margin-top: 40px;
      border-top: 1px solid #e0e0e0;
    }
    .ws-footer__inner { max-width: 1140px; margin: 0 auto; padding: 0 20px; text-align: center; font-size: 0.9rem; }
  </style>
<?php if ($needsBookingAssets) : ?>
  <link rel="stylesheet" href="<?= View::escape(CalendarFrontendTheme::bookingStylesheetHref()) ?>">
  <style><?= CalendarFrontendTheme::inlineCss() ?></style>
<?php endif; ?>
<?php if (!empty($extraHeadHtml)) : ?>
  <?= $extraHeadHtml ?>
<?php endif; ?>
  <?= WebsiteAnalytics::headHtml() ?>
  <?php if (!empty($chrome['header_js'])): ?>
  <?= $chrome['header_js'] ?>
  <?php endif; ?>
</head>
<body>
<?= WebsiteAnalytics::bodyOpenHtml() ?>

<?php if ($previewMode) : ?>
<div class="ws-preview-banner">
  Vorschau<?= $isDraft ? ' (Entwurf – noch nicht öffentlich)' : '' ?>
  · <a href="/app?page=website-seite-form&amp;action=edit&amp;id=<?= (int) ($page['id'] ?? 0) ?>">Zurück zum Editor</a>
  · Gerätesimulation in der äußeren Vorschau-Leiste
</div>
<?php endif; ?>

<header class="ws-header" id="ws-header"
        data-nav-mode="<?= View::escape((string) ($menu['layout'] ?? 'auto')) ?>"
        data-nav-breakpoint="<?= (int) ($menu['breakpoint'] ?? 768) ?>">
  <div class="ws-header__inner">
    <div class="ws-header__brand">
      <div class="ws-header__title"><?= $siteName ?></div>
      <?php if (!empty($chrome['header_tagline'])): ?>
        <div class="ws-header__tagline"><?= View::escape($chrome['header_tagline']) ?></div>
      <?php endif; ?>
    </div>
    <button type="button" class="ws-nav-toggle" id="ws-nav-toggle" aria-controls="ws-nav" aria-expanded="false" aria-label="Menü öffnen">
      <span class="ws-nav-toggle__bars" aria-hidden="true"></span>
    </button>
    <nav class="ws-nav<?= $menuIconRight ? ' ws-nav--icon-right' : '' ?>" id="ws-nav">
      <?php
        $currentPublicPath = WebsitePageRepository::publicPath((string) ($page['slug'] ?? ''));
        $rewriteHref = static function (string $itemUrl) use ($previewMode, $previewFrame): string {
            $itemUrl = trim($itemUrl);
            if ($itemUrl === '') {
                $itemUrl = '/';
            }
            if (!$previewMode || !str_starts_with($itemUrl, '/') || str_starts_with($itemUrl, '//')) {
                return $itemUrl;
            }
            $slugPart = ltrim($itemUrl, '/');
            if ($slugPart === '' || $slugPart === 'startseite') {
                $path = '/vorschau/startseite';
            } else {
                $path = '/vorschau/' . $slugPart;
            }
            if ($previewFrame) {
                $path .= (str_contains($path, '?') ? '&' : '?') . 'frame=1';
            }

            return $path;
        };
        $isActivePath = static function (string $itemUrl) use ($currentPublicPath): bool {
            $itemUrl = trim($itemUrl);
            if ($itemUrl === '' || $itemUrl === '#') {
                return false;
            }
            return (rtrim($itemUrl, '/') ?: '/') === (rtrim($currentPublicPath, '/') ?: '/');
        };
        foreach ($menu['items'] as $item):
          $children = is_array($item['children'] ?? null) ? $item['children'] : [];
          $itemUrl = trim((string) ($item['url'] ?? '/'));
          $href = $rewriteHref($itemUrl === '' ? '#' : $itemUrl);
          $isActive = $isActivePath($itemUrl);
          foreach ($children as $child) {
              if ($isActivePath((string) ($child['url'] ?? ''))) {
                  $isActive = true;
                  break;
              }
          }
          $iconId = WebsiteMenuIcons::resolve($item);
          $iconHtml = $iconId !== '' ? WebsiteMenuIcons::svg($iconId, 'ws-nav__icon', $headerIconStyle) : '';
          $showCaret = $children !== [] && $iconId !== 'chevron-down';
          $caretHtml = $showCaret ? WebsiteMenuIcons::svg('chevron-down', 'ws-nav__caret', $headerIconStyle) : '';
          $textHtml = '<span>' . View::escape((string) $item['label']) . '</span>'
              . (!empty($item['auth_only']) ? ' <span class="ws-nav__badge">(intern)</span>' : '');
          $labelHtml = $menuIconRight
              ? ($textHtml . $iconHtml . $caretHtml)
              : ($iconHtml . $textHtml . $caretHtml);
      ?>
        <?php if ($children !== []) : ?>
          <div class="ws-nav__item<?= $isActive ? ' is-open' : '' ?>">
            <?php if ($itemUrl !== '' && $itemUrl !== '#') : ?>
              <a class="ws-nav__toggle<?= $isActive ? ' active' : '' ?>" href="<?= View::escape($href) ?>"><?= $labelHtml ?></a>
            <?php else : ?>
              <button type="button" class="ws-nav__toggle" aria-expanded="<?= $isActive ? 'true' : 'false' ?>"><?= $labelHtml ?></button>
            <?php endif; ?>
            <div class="ws-nav__sub">
              <?php foreach ($children as $child):
                $childUrl = trim((string) ($child['url'] ?? '/'));
                $childHref = $rewriteHref($childUrl === '' ? '/' : $childUrl);
                $childActive = $isActivePath($childUrl);
                $childIconStyle = WebsiteMenuIcons::normalizeSubmenuIconStyle(is_array($child['icon_style'] ?? null) ? $child['icon_style'] : []);
                $childIcon = WebsiteMenuIcons::submenuIconVisible($child) ? WebsiteMenuIcons::resolve($child + ['children' => []]) : '';
                $childIconHtml = $childIcon !== '' ? WebsiteMenuIcons::svg($childIcon, 'ws-nav__icon', $childIconStyle) : '';
                $badgeLabel = WebsiteMenuIcons::submenuBadgeLabel($child);
                $childText = '<span>' . View::escape((string) ($child['label'] ?? '')) . '</span>'
                    . ($badgeLabel !== '' ? ' <span class="ws-nav__badge">' . View::escape($badgeLabel) . '</span>' : '')
                    . (!empty($child['auth_only']) ? ' <span class="ws-nav__badge">(intern)</span>' : '');
                $childIconRight = WebsiteMenuIcons::submenuLinkIconRight($child);
                $childLabel = $childIconRight ? ($childText . $childIconHtml) : ($childIconHtml . $childText);
                $childStyleAttr = WebsiteMenuIcons::submenuLinkStyleAttr($child);
                $childClasses = WebsiteMenuIcons::submenuLinkClasses($child, $childActive);
              ?>
                <a href="<?= View::escape($childHref) ?>"<?= $childClasses !== [] ? ' class="' . View::escape(implode(' ', $childClasses)) . '"' : '' ?><?= $childStyleAttr !== '' ? ' style="' . View::escape($childStyleAttr) . '"' : '' ?>><?= $childLabel ?></a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php else : ?>
          <a href="<?= View::escape($href) ?>"<?= $isActive ? ' class="active"' : '' ?>><?= $labelHtml ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
  </div>
</header>
<script>
(function () {
  var header = document.getElementById('ws-header');
  var toggle = document.getElementById('ws-nav-toggle');
  if (!header || !toggle) return;

  var mode = header.getAttribute('data-nav-mode') || 'auto';
  var breakpoint = parseInt(header.getAttribute('data-nav-breakpoint') || '768', 10);
  if (!breakpoint || breakpoint < 320) breakpoint = 768;

  function setOpen(open) {
    header.classList.toggle('is-nav-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    toggle.setAttribute('aria-label', open ? 'Menü schließen' : 'Menü öffnen');
  }

  function applyMode() {
    var compact = mode === 'mobile' || (mode === 'auto' && window.innerWidth <= breakpoint);
    header.classList.toggle('is-compact', compact);
    if (!compact) setOpen(false);
  }

  toggle.addEventListener('click', function () {
    setOpen(!header.classList.contains('is-nav-open'));
  });

  header.querySelectorAll('.ws-nav__item').forEach(function (item) {
    var trigger = item.querySelector('.ws-nav__toggle');
    if (!trigger) return;
    trigger.addEventListener('click', function (event) {
      if (!header.classList.contains('is-compact')) return;
      if (trigger.tagName === 'A' && !event.metaKey && !event.ctrlKey) {
        // Allow navigation, but also open submenu if closed
        if (!item.classList.contains('is-open')) {
          event.preventDefault();
          item.classList.add('is-open');
          if (trigger.getAttribute('aria-expanded') !== null) trigger.setAttribute('aria-expanded', 'true');
          return;
        }
      }
      if (trigger.tagName === 'BUTTON') {
        event.preventDefault();
        var open = !item.classList.contains('is-open');
        item.classList.toggle('is-open', open);
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
      }
    });
  });

  window.addEventListener('resize', applyMode);
  applyMode();
})();
</script>

<main class="ws-main">
<?php if (isset($mainContentHtml) && is_string($mainContentHtml) && $mainContentHtml !== '') : ?>
<?= $mainContentHtml ?>
<?php else : ?>
<?php
$wsInteractionCss = '';
foreach (($layout['rows'] ?? []) as $ixRow) {
    if (!is_array($ixRow)) {
        continue;
    }
    foreach (($ixRow['columns'] ?? []) as $ixCol) {
        if (!is_array($ixCol)) {
            continue;
        }
        foreach (($ixCol['blocks'] ?? []) as $ixBlock) {
            if (!is_array($ixBlock)) {
                continue;
            }
            $ixType = (string) ($ixBlock['type'] ?? '');
            if ($ixType !== 'button' && $ixType !== 'text' && $ixType !== 'heading') {
                continue;
            }
            $ixAdv = WebsiteBlockAdvanced::normalize($ixBlock['advanced'] ?? null);
            $ixClass = WebsiteBlockAdvanced::interactionClassName((string) ($ixBlock['id'] ?? ''), $ixAdv);
            if ($ixClass === '') {
                continue;
            }
            $wsInteractionCss .= WebsiteBlockAdvanced::toInteractionCss($ixClass, $ixAdv);
        }
    }
}
if ($wsInteractionCss !== '') :
?>
  <style id="ws-adv-interaction"><?= $wsInteractionCss ?></style>
<?php endif; ?>
<?php if (!empty($page['legal_variants']) && is_array($page['legal_variants']) && count($page['legal_variants']) > 1) : ?>
  <nav class="ws-legal-tabs" aria-label="Produktgruppe">
    <?php foreach ($page['legal_variants'] as $variant) : ?>
      <?php
        $isActive = ($variant['key'] ?? '') === ($page['legal_active_key'] ?? '');
        $href = (string) ($variant['url'] ?? '#');
      ?>
      <a href="<?= View::escape($href) ?>"<?= $isActive ? ' class="is-active" aria-current="page"' : '' ?>><?= View::escape((string) ($variant['label'] ?? '')) ?></a>
    <?php endforeach; ?>
  </nav>
<?php endif; ?>
<?php foreach ($layout['rows'] as $row): ?>
  <div class="ws-row">
    <?php foreach (($row['columns'] ?? []) as $col):
      $w = (int) ($col['width'] ?? 12);
      $colClass = match ($w) {
          6 => 'ws-col-6',
          4 => 'ws-col-4',
          default => 'ws-col-12',
      };
    ?>
    <div class="ws-col <?= $colClass ?>">
      <?php foreach (($col['blocks'] ?? []) as $block):
        $type = $block['type'] ?? '';
        $adv = WebsiteBlockAdvanced::normalize($block['advanced'] ?? null);
        $advStyle = WebsiteBlockAdvanced::toInlineCss($adv);
        $advExtraClass = WebsiteBlockAdvanced::extraClassNames($adv);
        $blockIdAttr = trim((string) ($block['id'] ?? ''));
        $ixClass = '';
        if ($type === 'button' || $type === 'text' || $type === 'heading') {
            $ixClass = WebsiteBlockAdvanced::interactionClassName($blockIdAttr, $adv);
        }
        $wsBlockClass = 'ws-block';
        if ($advExtraClass !== '') {
            $wsBlockClass .= ' ' . $advExtraClass;
        }
        if ($ixClass !== '') {
            $wsBlockClass .= ' ' . $ixClass;
        }
      ?>
      <div class="<?= View::escape($wsBlockClass) ?>"<?= $blockIdAttr !== '' ? ' data-block-id="' . View::escape($blockIdAttr) . '"' : '' ?><?= $advStyle !== '' ? ' style="' . View::escape($advStyle) . '"' : '' ?><?= WebsiteBlockAdvanced::toHtmlAttributes($adv) ?>>
        <?php switch ($type):
          case 'heading':
            $level = WebsiteHeading::normalizeLevel($block['level'] ?? 'h2');
            $headingSizeStyle = WebsiteHeading::fontSizeStyle($block);
            echo '<' . $level . ($headingSizeStyle !== '' ? ' style="' . View::escape($headingSizeStyle) . '"' : '') . '>'
              . WebsiteContent::renderHeadingText((string) ($block['text'] ?? ''))
              . '</' . $level . '>';
            break;

          case 'text':
            $textBody = WebsiteContent::renderTextHtml((string) ($block['text'] ?? ''));
            if (!empty($block['quote'])) {
                echo '<blockquote class="ws-quote">' . $textBody . '</blockquote>';
            } else {
                echo '<p>' . $textBody . '</p>';
            }
            break;

          case 'list':
            $listType = (string) ($block['list_type'] ?? '') === 'ol' ? 'ol' : 'ul';
            $marker = WebsiteListMarkers::normalize($listType, (string) ($block['marker'] ?? ''));
            $markerImage = WebsiteListMarkers::normalizeImageUrl((string) ($block['marker_image'] ?? ''));
            $listAttrs = WebsiteListMarkers::presentation($listType, $marker, $markerImage);
            $rawItems = preg_split('/\R/u', (string) ($block['items'] ?? '')) ?: [];
            $items = array_values(array_filter(array_map(
                static fn (string $item): string => trim($item),
                $rawItems
            ), static fn (string $item): bool => $item !== ''));
            if ($items !== []) {
                echo '<' . $listType . ' class="' . View::escape($listAttrs['class']) . '"';
                if ($listAttrs['style'] !== '') {
                    echo ' style="' . View::escape($listAttrs['style']) . '"';
                }
                echo '>';
                foreach ($items as $item) {
                    echo '<li>' . WebsiteContent::renderInlineMarkup(WebsiteContent::normalizePlainText($item)) . '</li>';
                }
                echo '</' . $listType . '>';
            }
            break;

          case 'image':
            $src = $block['src'] ?? '';
            $alt = $block['alt'] ?? '';
            if ($src !== '') {
                echo '<img src="' . View::escape($src) . '" alt="' . View::escape($alt) . '">';
            }
            break;

          case 'button':
            $label = $block['label'] ?? $block['text'] ?? 'Klicken';
            $url = trim((string) ($block['url'] ?? ''));
            $pending = !empty($block['pending'])
                || $url === ''
                || $url === '#'
                || strcasecmp($url, 'pending') === 0;
            $btnClass = 'ws-btn' . ($pending ? ' ws-btn--pending' : '');
            $href = $pending ? '#' : $url;
            $platform = strtolower(trim((string) ($block['platform'] ?? '')));
            $dataPlatform = $platform !== '' ? ' data-platform="' . View::escape($platform) . '"' : '';
            echo '<a href="' . View::escape($href) . '" class="' . View::escape($btnClass) . '"'
                . ($pending ? ' hidden aria-hidden="true" tabindex="-1"' : '')
                . $dataPlatform . '>'
                . View::escape($label) . '</a>';
            break;

          case 'spacer':
            $h = max(8, min(160, (int) ($block['height'] ?? 40)));
            echo '<div style="height:' . $h . 'px;"></div>';
            break;

          case 'video':
            $vUrl = WebsiteVideoLibrary::resolvePublicUrl(trim((string) ($block['url'] ?? '')));
            $vLabel = trim((string) ($block['label'] ?? ''));
            $embed = '';
            $isLocalVideo = $vUrl !== '' && (
                preg_match('/\.mp4(\?|$)/i', $vUrl) === 1
                || str_starts_with($vUrl, '/media/')
                || str_starts_with($vUrl, '/app/media')
            );
            if ($vLabel !== '') {
                echo '<p class="ws-video-label">' . View::escape($vLabel) . '</p>';
            }
            if ($isLocalVideo) {
                echo '<video controls playsinline preload="metadata" style="width:100%;max-width:960px;border-radius:6px;background:#000;" src="' . View::escape($vUrl) . '"></video>';
                if (!empty($block['caption'])) {
                    echo '<p class="ws-video-caption">' . View::escape($block['caption']) . '</p>';
                }
            } else {
                if (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/)([\w-]+)/', $vUrl, $m)) {
                    $embed = 'https://www.youtube-nocookie.com/embed/' . $m[1];
                } elseif (preg_match('/vimeo\.com\/(\d+)/', $vUrl, $m)) {
                    $embed = 'https://player.vimeo.com/video/' . $m[1];
                }
                if ($embed !== '') {
                    echo '<div style="position:relative;padding-bottom:56.25%;height:0;overflow:hidden;border-radius:6px;">'
                        . '<iframe src="' . View::escape($embed) . '" style="position:absolute;top:0;left:0;width:100%;height:100%;" frameborder="0" allowfullscreen></iframe></div>';
                    if (!empty($block['caption'])) {
                        echo '<p class="ws-video-caption">' . View::escape($block['caption']) . '</p>';
                    }
                }
            }
            break;

          case 'online_booking':
            PublicBookingPageRenderer::renderWidget($bookingPreview);
            break;

          case 'price_list':
            echo PriceListPageRenderer::renderHtml();
            break;

          case 'divider':
            $dStyle = View::escape($block['style'] ?? 'solid');
            $dColor = View::escape($block['color'] ?? '#ddd');
            echo '<hr class="dg-mt-4 dg-mb-4" style="border:none;border-top:2px ' . $dStyle . ' ' . $dColor . '">';
            break;

          case 'html':
            echo WebsiteFormRenderer::expandShortcodes((string) ($block['code'] ?? ''), $formFlashById ?? null);
            break;

          case 'contact':
            // Legacy blocks: render matching Formular (auto-created if needed)
            try {
                $legacyForm = WebsiteFormRepository::formForLegacyContact(
                    (string) ($block['email'] ?? ''),
                    (string) ($block['subject'] ?? 'Kontaktanfrage')
                );
                $legacyId = (int) ($legacyForm['id'] ?? 0);
                $flash = is_array($formFlashById[$legacyId] ?? null) ? $formFlashById[$legacyId] : null;
                echo WebsiteFormRenderer::render($legacyForm, $flash);
            } catch (Throwable $e) {
                echo '<p class="ws-form__missing">Kontaktformular derzeit nicht verfügbar.</p>';
            }
            break;

          case 'form':
            $embedFormId = (int) ($block['form_id'] ?? 0);
            $embedForm = $embedFormId > 0 ? WebsiteFormRepository::findPublished($embedFormId) : null;
            if ($embedForm) {
                $flash = is_array($formFlashById[$embedFormId] ?? null) ? $formFlashById[$embedFormId] : null;
                echo WebsiteFormRenderer::render($embedForm, $flash);
            } else {
                echo '<p class="ws-form__missing">Formular nicht verfügbar (Entwurf oder nicht gewählt).</p>';
            }
            break;

          case 'gallery':
            $imgs = $block['images'] ?? [];
            if (!empty($imgs)) {
                echo '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px;">';
                foreach ($imgs as $img) {
                    echo '<img src="' . View::escape($img['src'] ?? '') . '" alt="' . View::escape($img['alt'] ?? '') . '" style="width:100%;border-radius:6px;object-fit:cover;aspect-ratio:4/3;">';
                }
                echo '</div>';
            }
            break;
        endswitch; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
<?php endif; ?>
</main>

<footer class="ws-footer">
  <div class="ws-footer__inner">
    <?php if (!empty($chrome['footer_text'])): ?>
      <p><?= View::escape($chrome['footer_text']) ?></p>
    <?php else: ?>
      <p>&copy; <?= date('Y') ?> <?= $siteName ?></p>
    <?php endif; ?>
  </div>
</footer>

<?= CookieConsent::bannerHtml() ?>
<style><?= CookieConsent::bannerCss() ?></style>
<script><?= CookieConsent::bannerJs() ?></script>

<?php if (!empty($chrome['footer_js'])): ?>
<?= $chrome['footer_js'] ?>
<?php endif; ?>

<?= SeoMeta::organizationJsonLd() ?>
<?php if ($previewFrame) : ?>
<script src="<?= View::escape(Asset::url('/assets/js/website-preview-frame-bridge.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
