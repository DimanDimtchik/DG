<?php
/** @var array<string, mixed> $calendarEmbedConfig */
/** @var bool $dbConnected */
$calendarEmbedConfig = $calendarEmbedConfig ?? CalendarEmbedSettings::forForm();
$publicUrl = (string) ($calendarEmbedConfig['public_url'] ?? CalendarEmbedSettings::publicBookingUrl());
$isEnabled = !empty($calendarEmbedConfig['online_booking_enabled']);
$qr = is_array($calendarEmbedConfig['qr'] ?? null) ? $calendarEmbedConfig['qr'] : CalendarEmbedSettings::qrDefaults();
$flyer = is_array($calendarEmbedConfig['flyer'] ?? null) ? $calendarEmbedConfig['flyer'] : CalendarEmbedSettings::flyerDefaults();
$qrLogoUrl = (string) ($calendarEmbedConfig['qr_logo_url'] ?? '');
$qrFaviconUrl = (string) ($calendarEmbedConfig['qr_favicon_url'] ?? '');
$qrCenterCustomUrl = (string) ($calendarEmbedConfig['qr_center_custom_url'] ?? '');
$flyerAccent = (string) ($calendarEmbedConfig['flyer_accent_effective'] ?? ($flyer['accent_color'] ?: '#0f766e'));
$flyerBgMediaUrl = (string) ($calendarEmbedConfig['flyer_bg_media_url'] ?? '');
$centerSource = (string) ($qr['center_image_source'] ?? 'none');
$headlinePresets = [
    'Wunschtermin in 60 Sekunden sichern!',
    'Jetzt online Termin buchen',
    'Scannen – Termin wählen – fertig',
];
$ctaPresets = [
    'Code scannen & Termin buchen',
    'Einfach scannen und Wunschtermin wählen',
    'Jetzt scannen – online buchen',
];
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('kalender-einbindung')) ?>" id="dg-calendar-embed-form">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <p class="dg-lead">
    <?= SettingsUiText::e('Öffentliche Buchungsseite für Kunden — unabhängig vom CRM-Login. Design und Farben kommen aus') ?>
    <a href="<?= View::escape(SettingsRegistry::tabUrl('kalender-darstellung')) ?>"><?= SettingsUiText::e('Kalender Design') ?></a>.
  </p>

  <div class="dg-form-grid">
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
      <span>
        <input type="checkbox" name="online_booking_enabled" value="1"<?= $isEnabled ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
        <?= SettingsUiText::e('Terminvereinbarung online stellen') ?>
      </span>
      <small class="dg-field-hint"><?= SettingsUiText::e('Wenn aktiv, ist die öffentliche Seite erreichbar und Kunden können Termine buchen.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'kalender-einbindung';
      $helpFieldName = 'online_booking_enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Seitentitel') ?></span>
      <input type="text" name="page_title" value="<?= View::escape((string) ($calendarEmbedConfig['page_title'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('Termin online vereinbaren') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'kalender-einbindung';
      $helpFieldName = 'page_title';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Einleitungstext') ?></span>
      <textarea name="intro_text" rows="3"<?= !$dbConnected ? ' disabled' : '' ?>><?= View::escape((string) ($calendarEmbedConfig['intro_text'] ?? '')) ?></textarea>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'kalender-einbindung';
      $helpFieldName = 'intro_text';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Bestätigungstext nach Buchung') ?></span>
      <textarea name="success_message" rows="2"<?= !$dbConnected ? ' disabled' : '' ?>><?= View::escape((string) ($calendarEmbedConfig['success_message'] ?? '')) ?></textarea>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'kalender-einbindung';
      $helpFieldName = 'success_message';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </div>

  <div class="dg-panel dg-mail-signature-rules dg-mt-2">
    <h4 class="dg-subsection-title"><?= SettingsUiText::e('Öffentliche Adresse') ?></h4>
    <p class="dg-field-hint"><?= SettingsUiText::e('Diese URL können Sie auf Ihrer Webseite verlinken oder als QR-Code verwenden.') ?></p>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Link zur Buchungsseite') ?></span>
      <input type="text" class="dg-input-copy" readonly value="<?= View::escape($publicUrl) ?>" onclick="this.select()" id="dg-booking-public-url">
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'kalender-einbindung';
      $helpFieldName = 'dg-booking-public-url';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <p class="dg-form-actions dg-mt-0">
      <a class="dg-button" href="<?= View::escape($publicUrl) ?>" target="_blank" rel="noopener"><?= SettingsUiText::e('Seite öffnen') ?></a>
      <?php if ($isEnabled) : ?>
        <span class="dg-badge dg-badge--ok"><?= SettingsUiText::e('Online-Buchung aktiv') ?></span>
      <?php else : ?>
        <span class="dg-badge"><?= SettingsUiText::e('Deaktiviert — Seite zeigt Hinweis') ?></span>
      <?php endif; ?>
    </p>
  </div>

  <?php if ($publicUrl !== '') : ?>
  <div class="dg-panel dg-booking-qr-designer dg-mt-4"
       data-public-url="<?= View::escape($publicUrl) ?>"
       data-logo-url="<?= View::escape($qrLogoUrl) ?>"
       data-favicon-url="<?= View::escape($qrFaviconUrl) ?>"
       data-center-custom-url="<?= View::escape($qrCenterCustomUrl) ?>"
       data-company-name="<?= View::escape((string) ($calendarEmbedConfig['qr_company_name'] ?? '')) ?>"
       data-flyer-font="<?= View::escape((string) ($calendarEmbedConfig['flyer_font_family'] ?? 'system-ui,sans-serif')) ?>"
       data-flyer-brand="<?= View::escape((string) ($calendarEmbedConfig['flyer_brand_primary'] ?? '#0f766e')) ?>"
       data-flyer-bg-url="<?= View::escape($flyerBgMediaUrl) ?>"
       data-media-list-url="/api/media?action=list"
       data-csrf="<?= View::escape(Csrf::token()) ?>">
    <h4 class="dg-subsection-title"><?= SettingsUiText::e('QR-Code Design & Flyer') ?></h4>
    <p class="dg-field-hint"><?= SettingsUiText::e('QR gestalten und als Flyer drucken: Logo oben, Headline, Code mit Weißraum, klare Handlungsaufforderung.') ?></p>

    <div class="dg-booking-qr-layout">
      <div class="dg-booking-qr-fields">
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Text unter dem Code') ?></span>
          <input type="text" name="qr[caption]" id="dg-qr-caption" value="<?= View::escape((string) $qr['caption']) ?>" data-dg-qr-field maxlength="120">
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'kalender-einbindung';
          $helpFieldName = 'qr[caption]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>

        <div class="dg-form-grid">
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Vordergrund') ?></span>
            <input type="color" name="qr[fg_color]" id="dg-qr-fg" value="<?= View::escape((string) $qr['fg_color']) ?>" data-dg-qr-field>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'qr[fg_color]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Hintergrund') ?></span>
            <input type="color" name="qr[bg_color]" id="dg-qr-bg" value="<?= View::escape((string) $qr['bg_color']) ?>" data-dg-qr-field>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'qr[bg_color]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </div>

        <fieldset class="dg-form-section dg-field dg-field--wide">
          <legend><?= SettingsUiText::e('Mitte (Logo / Icon / Emoji)') ?></legend>
          <label class="dg-radio"><input type="radio" name="qr[center_image_source]" value="none"<?= $centerSource === 'none' ? ' checked' : '' ?> data-dg-qr-field> <?= SettingsUiText::e('Kein Logo') ?></label>
          <label class="dg-radio"><input type="radio" name="qr[center_image_source]" value="logo"<?= $centerSource === 'logo' ? ' checked' : '' ?><?= $qrLogoUrl === '' ? ' disabled' : '' ?> data-dg-qr-field> <?= SettingsUiText::e('CRM-Logo') ?></label>
          <label class="dg-radio"><input type="radio" name="qr[center_image_source]" value="favicon"<?= $centerSource === 'favicon' ? ' checked' : '' ?><?= $qrFaviconUrl === '' ? ' disabled' : '' ?> data-dg-qr-field> <?= SettingsUiText::e('Favicon (klein)') ?></label>
          <label class="dg-radio"><input type="radio" name="qr[center_image_source]" value="custom"<?= $centerSource === 'custom' ? ' checked' : '' ?> data-dg-qr-field> <?= SettingsUiText::e('Bild aus Mediathek') ?></label>
          <label class="dg-radio"><input type="radio" name="qr[center_image_source]" value="lucide"<?= $centerSource === 'lucide' ? ' checked' : '' ?> data-dg-qr-field> <?= SettingsUiText::e('Icon') ?></label>
          <label class="dg-radio"><input type="radio" name="qr[center_image_source]" value="emoji"<?= $centerSource === 'emoji' ? ' checked' : '' ?> data-dg-qr-field> <?= SettingsUiText::e('Emoji') ?></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'kalender-einbindung';
  $helpFieldName = 'qr[center_image_source]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>

          <input type="hidden" name="qr[center_media_id]" id="dg-qr-center-media-id" value="<?= View::escape((string) $qr['center_media_id']) ?>">

          <div id="dg-qr-center-custom-wrap" class="dg-booking-qr-sub"<?= $centerSource === 'custom' ? '' : ' hidden' ?>>
            <button type="button" class="dg-button" id="dg-qr-pick-media"><?= SettingsUiText::e('Bild wählen') ?></button>
            <button type="button" class="dg-button" id="dg-qr-clear-media"><?= SettingsUiText::e('Entfernen') ?></button>
            <span id="dg-qr-center-preview" class="dg-booking-qr-center-preview">
              <?php if ($centerSource === 'custom' && $qrCenterCustomUrl !== '') : ?>
                <img src="<?= View::escape($qrCenterCustomUrl) ?>" alt="" width="48" height="48">
              <?php endif; ?>
            </span>
            <div class="dg-form-section">
      <label class="dg-field dg-mt-2">
              <span><?= SettingsUiText::e('Größe im Code') ?></span>
              <select name="qr[center_image_size]" id="dg-qr-center-size" data-dg-qr-field>
                <option value="tiny"<?= ($qr['center_image_size'] ?? '') === 'tiny' ? ' selected' : '' ?>><?= SettingsUiText::e('Sehr klein (~14 %)') ?></option>
                <option value="small"<?= ($qr['center_image_size'] ?? '') === 'small' ? ' selected' : '' ?>><?= SettingsUiText::e('Klein (~18 %)') ?></option>
              </select>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-einbindung';
              $helpFieldName = 'qr[center_image_size]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </div>

          <div id="dg-qr-center-lucide-wrap" class="dg-booking-qr-sub"<?= $centerSource === 'lucide' ? '' : ' hidden' ?>>
            <div class="dg-field dg-field--wide dg-mt-0 dg-mb-0">
              <span><?= SettingsUiText::e('Icon wählen') ?></span>
              <?php View::partial('partials/website-menu-icon-field', [
                  'name' => 'qr[center_icon]',
                  'value' => (string) ($qr['center_icon'] ?? 'calendar'),
                  'compact' => true,
                  'suggested' => 'calendar',
                  'fieldId' => 'dg-qr-lucide',
                  'websiteMenuIconStyle' => [],
              ]); ?>
            </div>
            <p class="dg-field-hint"><?= SettingsUiText::e('Gleiche Icon-Bibliothek wie beim Website-Menü — lokal, ohne CDN. Farbe folgt dem QR-Vordergrund.') ?></p>
          </div>

          <div id="dg-qr-center-emoji-wrap" class="dg-booking-qr-sub"<?= $centerSource === 'emoji' ? '' : ' hidden' ?>>
            <div class="dg-booking-qr-emoji-toolbar">
              <input type="text" name="qr[center_emoji]" id="dg-qr-emoji" value="<?= View::escape((string) $qr['center_emoji']) ?>" maxlength="32" data-dg-qr-field class="dg-booking-qr-emoji-input" aria-label="<?= SettingsUiText::e('Gewähltes Emoji') ?>">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'kalender-einbindung';
  $helpFieldName = 'qr[center_emoji]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
              <input type="search" id="dg-qr-emoji-search" class="dg-booking-qr-emoji-search" placeholder="<?= SettingsUiText::e('Suchen …') ?>" autocomplete="off">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'kalender-einbindung';
  $helpFieldName = 'dg-qr-emoji-search';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
            </div>
            <div id="dg-qr-emoji-tabs" class="dg-booking-qr-emoji-tabs" role="tablist"></div>
            <div id="dg-qr-emoji-picks" class="dg-booking-qr-emoji-picks" role="listbox" aria-label="<?= SettingsUiText::e('Emoji-Auswahl') ?>"></div>
            <p class="dg-field-hint"><?= SettingsUiText::e('Über') ?> <span id="dg-qr-emoji-count">…</span> <?= SettingsUiText::e('Emojis — Kategorien oder Suche. Beliebiges Emoji auch per Zwischenablage einfügen.') ?></p>
          </div>
          <p class="dg-field-hint" id="dg-qr-ec-note"<?= in_array($centerSource, ['logo', 'favicon', 'custom', 'emoji', 'lucide'], true) ? '' : ' hidden' ?>>
            <?= SettingsUiText::e('Bei Logo/Icon/Emoji wird die Fehlerkorrektur automatisch auf H (max.) gesetzt — bitte einmal mit dem Handy scannen.') ?>
          </p>
        </fieldset>
        <script type="application/json" id="dg-menu-icon-catalog"><?= json_encode([
            'featured' => WebsiteMenuIcons::pickerFeaturedIds(),
            'special' => [
                ['id' => '', 'label' => 'Kein Icon', 'paths' => ''],
            ],
            'icons' => WebsiteMenuIcons::pickerCatalog(),
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?></script>

        <div class="dg-form-grid">
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Modul-Form') ?></span>
            <select name="qr[dots_type]" id="dg-qr-dots" data-dg-qr-field>
              <?php foreach (['square' => 'Quadratisch', 'rounded' => 'Abgerundet', 'dots' => 'Punkte', 'classy' => 'Classy', 'classy-rounded' => 'Classy abgerundet', 'extra-rounded' => 'Extra rund'] as $val => $lab) : ?>
                <option value="<?= $val ?>"<?= ($qr['dots_type'] ?? '') === $val ? ' selected' : '' ?>><?= $lab ?></option>
              <?php endforeach; ?>
            </select>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'qr[dots_type]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Gesamtform') ?></span>
            <select name="qr[shape]" id="dg-qr-shape" data-dg-qr-field>
              <option value="square"<?= ($qr['shape'] ?? '') === 'square' ? ' selected' : '' ?>><?= SettingsUiText::e('Quadratisch') ?></option>
              <option value="circle"<?= ($qr['shape'] ?? '') === 'circle' ? ' selected' : '' ?>><?= SettingsUiText::e('Kreis') ?></option>
            </select>
            <small class="dg-field-hint"><?= SettingsUiText::e('Bei Kreis werden eckige Module automatisch weicher dargestellt.') ?></small>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'qr[shape]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Eck-Rahmen') ?></span>
            <select name="qr[corners_square_type]" id="dg-qr-corners-sq" data-dg-qr-field>
              <option value="square"<?= ($qr['corners_square_type'] ?? '') === 'square' ? ' selected' : '' ?>><?= SettingsUiText::e('Quadrat') ?></option>
              <option value="dot"<?= ($qr['corners_square_type'] ?? '') === 'dot' ? ' selected' : '' ?>><?= SettingsUiText::e('Punkt') ?></option>
              <option value="extra-rounded"<?= ($qr['corners_square_type'] ?? '') === 'extra-rounded' ? ' selected' : '' ?>><?= SettingsUiText::e('Extra rund') ?></option>
            </select>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'qr[corners_square_type]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Eck-Punkt') ?></span>
            <select name="qr[corners_dot_type]" id="dg-qr-corners-dot" data-dg-qr-field>
              <option value="square"<?= ($qr['corners_dot_type'] ?? '') === 'square' ? ' selected' : '' ?>><?= SettingsUiText::e('Quadrat') ?></option>
              <option value="dot"<?= ($qr['corners_dot_type'] ?? '') === 'dot' ? ' selected' : '' ?>><?= SettingsUiText::e('Punkt') ?></option>
            </select>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'qr[corners_dot_type]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </div>

        <fieldset class="dg-form-section dg-field dg-field--wide">
          <legend><?= SettingsUiText::e('Rahmenvorlage') ?></legend>
          <label class="dg-radio"><input type="radio" name="qr[frame_preset]" value="none"<?= ($qr['frame_preset'] ?? '') === 'none' ? ' checked' : '' ?> data-dg-qr-preset data-dg-qr-field> <?= SettingsUiText::e('Kein Rahmen') ?></label>
          <label class="dg-radio"><input type="radio" name="qr[frame_preset]" value="classic"<?= ($qr['frame_preset'] ?? '') === 'classic' ? ' checked' : '' ?> data-dg-qr-preset data-dg-qr-field> <?= SettingsUiText::e('Klassisch') ?></label>
          <label class="dg-radio"><input type="radio" name="qr[frame_preset]" value="soft"<?= ($qr['frame_preset'] ?? '') === 'soft' ? ' checked' : '' ?> data-dg-qr-preset data-dg-qr-field> <?= SettingsUiText::e('Weich') ?></label>
          <label class="dg-radio"><input type="radio" name="qr[frame_preset]" value="bold"<?= ($qr['frame_preset'] ?? '') === 'bold' ? ' checked' : '' ?> data-dg-qr-preset data-dg-qr-field> <?= SettingsUiText::e('Kräftig') ?></label>
          <label class="dg-radio"><input type="radio" name="qr[frame_preset]" value="card"<?= ($qr['frame_preset'] ?? '') === 'card' ? ' checked' : '' ?> data-dg-qr-preset data-dg-qr-field> <?= SettingsUiText::e('Karte') ?></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'kalender-einbindung';
  $helpFieldName = 'qr[frame_preset]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
          <input type="hidden" name="qr[frame_enabled]" id="dg-qr-frame-enabled" value="<?= !empty($qr['frame_enabled']) ? '1' : '0' ?>">
          <div class="dg-form-grid dg-mt-2">
            <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Rahmenfarbe') ?></span><input type="color" name="qr[frame_color]" id="dg-qr-frame-color" value="<?= View::escape((string) $qr['frame_color']) ?>" data-dg-qr-field></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'kalender-einbindung';
  $helpFieldName = 'qr[frame_color]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
            <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Stärke (px)') ?></span><input type="number" name="qr[frame_width]" id="dg-qr-frame-width" value="<?= (int) $qr['frame_width'] ?>" min="0" max="24" data-dg-qr-field></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'kalender-einbindung';
  $helpFieldName = 'qr[frame_width]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
            <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Radius (px)') ?></span><input type="number" name="qr[frame_radius]" id="dg-qr-frame-radius" value="<?= (int) $qr['frame_radius'] ?>" min="0" max="80" data-dg-qr-field></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'kalender-einbindung';
  $helpFieldName = 'qr[frame_radius]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
            <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Innenabstand (px)') ?></span><input type="number" name="qr[frame_padding]" id="dg-qr-frame-padding" value="<?= (int) $qr['frame_padding'] ?>" min="0" max="80" data-dg-qr-field></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'kalender-einbindung';
  $helpFieldName = 'qr[frame_padding]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          </div>
        </fieldset>

        <div class="dg-form-grid">
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Vorschau-Größe (px)') ?></span>
            <input type="number" name="qr[size]" id="dg-qr-size" value="<?= (int) $qr['size'] ?>" min="160" max="800" step="10" data-dg-qr-field>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-einbindung';
              $helpFieldName = 'qr[size]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Quiet Zone / weißer Rand (px)') ?></span>
            <input type="number" name="qr[margin]" id="dg-qr-margin" value="<?= (int) $qr['margin'] ?>" min="0" max="80" data-dg-qr-field>
            <small class="dg-field-hint">
              <?= SettingsUiText::e('Freier weißer Abstand um den QR-Code herum (Ruhezone).
              Scanner brauchen diesen Rand, sonst wird der Code oft nicht erkannt.
              Empfehlung: mindestens 16–24 px; nicht auf 0 setzen.') ?>
            </small>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'qr[margin]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Download-Auflösung (px)') ?></span>
            <input type="number" name="qr[export_size]" id="dg-qr-export-size" value="<?= (int) $qr['export_size'] ?>" min="400" max="2400" step="50" data-dg-qr-field>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'qr[export_size]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Dateiname') ?></span>
            <input type="text" name="qr[download_name]" id="dg-qr-download-name" value="<?= View::escape((string) $qr['download_name']) ?>" data-dg-qr-field>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'qr[download_name]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Fehlerkorrektur') ?></span>
            <select name="qr[error_correction]" id="dg-qr-ec" data-dg-qr-field>
              <option value="L"<?= ($qr['error_correction'] ?? '') === 'L' ? ' selected' : '' ?>><?= SettingsUiText::e('L (~7 %)') ?></option>
              <option value="M"<?= ($qr['error_correction'] ?? '') === 'M' ? ' selected' : '' ?>><?= SettingsUiText::e('M (~15 %)') ?></option>
              <option value="Q"<?= ($qr['error_correction'] ?? '') === 'Q' ? ' selected' : '' ?>><?= SettingsUiText::e('Q (~25 %)') ?></option>
              <option value="H"<?= ($qr['error_correction'] ?? '') === 'H' ? ' selected' : '' ?>><?= SettingsUiText::e('H (~30 %)') ?></option>
            </select>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'qr[error_correction]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </div>
        <fieldset class="dg-form-section dg-field dg-field--wide dg-mt-4">
          <legend><?= SettingsUiText::e('Flyer-Text & Layout') ?></legend>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
            <span><?= SettingsUiText::e('Überschrift (Headline)') ?></span>
            <input type="text" name="flyer[headline]" id="dg-flyer-headline" value="<?= View::escape((string) $flyer['headline']) ?>" maxlength="120" data-dg-qr-field data-dg-flyer-field>
            <small class="dg-field-hint"><?= SettingsUiText::e('Kurz und nutzenorientiert — z. B. „Wunschtermin in 60 Sekunden sichern!“') ?></small>
            <div class="dg-booking-flyer-presets">
              <?php foreach ($headlinePresets as $hp) : ?>
                <button type="button" class="dg-button dg-button--small" data-flyer-set="headline" data-value="<?= View::escape($hp) ?>"><?= View::escape($hp) ?></button>
              <?php endforeach; ?>
            </div>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'flyer[headline]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
            <span><?= SettingsUiText::e('Handlungsaufforderung (CTA)') ?></span>
            <input type="text" name="flyer[cta]" id="dg-flyer-cta" value="<?= View::escape((string) $flyer['cta']) ?>" maxlength="80" data-dg-qr-field data-dg-flyer-field>
            <div class="dg-booking-flyer-presets">
              <?php foreach ($ctaPresets as $cp) : ?>
                <button type="button" class="dg-button dg-button--small" data-flyer-set="cta" data-value="<?= View::escape($cp) ?>"><?= View::escape($cp) ?></button>
              <?php endforeach; ?>
            </div>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'flyer[cta]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-grid">
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('CTA-Position') ?></span>
              <select name="flyer[cta_position]" id="dg-flyer-cta-pos" data-dg-qr-field data-dg-flyer-field>
                <option value="below"<?= ($flyer['cta_position'] ?? '') === 'below' ? ' selected' : '' ?>><?= SettingsUiText::e('Unter dem QR-Code') ?></option>
                <option value="above"<?= ($flyer['cta_position'] ?? '') === 'above' ? ' selected' : '' ?>><?= SettingsUiText::e('Über dem QR-Code') ?></option>
              </select>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-einbindung';
              $helpFieldName = 'flyer[cta_position]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Format') ?></span>
              <select name="flyer[format]" id="dg-flyer-format" data-dg-qr-field data-dg-flyer-field>
                <option value="a6"<?= ($flyer['format'] ?? '') === 'a6' ? ' selected' : '' ?>><?= SettingsUiText::e('A6 Hochformat') ?></option>
                <option value="a5"<?= ($flyer['format'] ?? '') === 'a5' ? ' selected' : '' ?>><?= SettingsUiText::e('A5 Hochformat') ?></option>
                <option value="square"<?= ($flyer['format'] ?? '') === 'square' ? ' selected' : '' ?>><?= SettingsUiText::e('Quadrat (Social/Aufkleber)') ?></option>
              </select>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-einbindung';
              $helpFieldName = 'flyer[format]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Quiet Zone / Weißraum um QR (mm)') ?></span>
              <input type="number" name="flyer[quiet_mm]" id="dg-flyer-quiet" value="<?= (int) ($flyer['quiet_mm'] ?? 8) ?>" min="5" max="20" data-dg-qr-field data-dg-flyer-field>
              <small class="dg-field-hint">
                <?= SettingsUiText::e('Gleicher Sinn wie oben: freier Rand um den Code auf dem Flyer.
                Empfohlen 5–12 mm — zu wenig Rand erschwert das Scannen.') ?>
              </small>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-einbindung';
              $helpFieldName = 'flyer[quiet_mm]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Akzentfarbe (CTA)') ?></span>
              <input type="color" name="flyer[accent_color]" id="dg-flyer-accent" value="<?= View::escape($flyerAccent) ?>" data-dg-qr-field data-dg-flyer-field>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-einbindung';
              $helpFieldName = 'flyer[accent_color]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Headline-Farbe') ?></span>
              <input type="color" name="flyer[text_color]" id="dg-flyer-text" value="<?= View::escape((string) $flyer['text_color']) ?>" data-dg-qr-field data-dg-flyer-field>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-einbindung';
              $helpFieldName = 'flyer[text_color]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Headline-Größe (pt)') ?></span>
              <input type="number" name="flyer[headline_size]" id="dg-flyer-headline-size" value="<?= (int) ($flyer['headline_size'] ?? 18) ?>" min="12" max="32" data-dg-qr-field data-dg-flyer-field>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-einbindung';
              $helpFieldName = 'flyer[headline_size]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('CTA-Größe (pt)') ?></span>
              <input type="number" name="flyer[cta_size]" id="dg-flyer-cta-size" value="<?= (int) ($flyer['cta_size'] ?? 13) ?>" min="10" max="22" data-dg-qr-field data-dg-flyer-field>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-einbindung';
              $helpFieldName = 'flyer[cta_size]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Hintergrundfarbe') ?></span>
              <input type="color" name="flyer[bg_color]" id="dg-flyer-bg" value="<?= View::escape((string) $flyer['bg_color']) ?>" data-dg-qr-field data-dg-flyer-field>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'kalender-einbindung';
              $helpFieldName = 'flyer[bg_color]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </div>
          <div class="dg-field dg-field--wide">
            <span><?= SettingsUiText::e('Hintergrundbild (optional)') ?></span>
            <input type="hidden" name="flyer[bg_media_id]" id="dg-flyer-bg-media-id" value="<?= View::escape((string) ($flyer['bg_media_id'] ?? '')) ?>">
            <div class="dg-booking-flyer-bg-actions">
              <button type="button" class="dg-button" id="dg-flyer-pick-bg"><?= SettingsUiText::e('Bild wählen') ?></button>
              <button type="button" class="dg-button" id="dg-flyer-clear-bg"><?= SettingsUiText::e('Bild entfernen') ?></button>
              <span id="dg-flyer-bg-preview" class="dg-booking-flyer-bg-preview">
                <?php if ($flyerBgMediaUrl !== '') : ?>
                  <img src="<?= View::escape($flyerBgMediaUrl) ?>" alt="" width="64" height="40">
                <?php endif; ?>
              </span>
            </div>
            <small class="dg-field-hint"><?= SettingsUiText::e('Bild deckt den Flyer ab (cover). QR bleibt auf weißem Feld lesbar.') ?></small>
          </div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
            <span>
              <input type="hidden" name="flyer[show_logo]" value="0">
              <input type="checkbox" name="flyer[show_logo]" id="dg-flyer-show-logo" value="1"<?= !empty($flyer['show_logo']) ? ' checked' : '' ?> data-dg-qr-field data-dg-flyer-field>
              <?= SettingsUiText::e('Logo oben anzeigen (CRM-Logo)') ?>
            </span>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'kalender-einbindung';
            $helpFieldName = 'flyer[show_logo]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </fieldset>
      </div>

      <div class="dg-booking-qr-preview-panel">
        <div class="dg-booking-preview-tabs" role="tablist">
          <button type="button" class="dg-booking-preview-tab is-active" data-preview-mode="qr" role="tab"><?= SettingsUiText::e('QR-Code') ?></button>
          <button type="button" class="dg-booking-preview-tab" data-preview-mode="flyer" role="tab"><?= SettingsUiText::e('Flyer') ?></button>
        </div>

        <div id="dg-qr-mode-qr" class="dg-booking-preview-mode">
          <h5 class="dg-subsection-title"><?= SettingsUiText::e('QR-Vorschau') ?></h5>
          <div id="dg-qr-print-area" class="dg-booking-qr-print-area">
            <div id="dg-qr-frame" class="dg-booking-qr-frame">
              <div id="dg-qr-canvas-host"></div>
            </div>
            <p id="dg-qr-caption-preview" class="dg-booking-qr-caption"></p>
          </div>
          <div class="dg-form-actions">
            <button type="button" class="dg-button dg-button--primary" id="dg-qr-download-png"><?= SettingsUiText::e('PNG laden') ?></button>
            <button type="button" class="dg-button" id="dg-qr-download-svg"><?= SettingsUiText::e('SVG laden') ?></button>
            <button type="button" class="dg-button" id="dg-qr-print"><?= SettingsUiText::e('QR drucken') ?></button>
          </div>
        </div>

        <div id="dg-qr-mode-flyer" class="dg-booking-preview-mode" hidden>
          <h5 class="dg-subsection-title"><?= SettingsUiText::e('Flyer-Vorschau') ?></h5>
          <div id="dg-flyer-sheet" class="dg-booking-flyer-sheet dg-booking-flyer-sheet--a6" aria-label="<?= SettingsUiText::e('Flyer-Vorschau') ?>">
            <div class="dg-booking-flyer-brand" id="dg-flyer-brand">
              <img id="dg-flyer-logo" class="dg-booking-flyer-logo" alt="" hidden>
              <p class="dg-booking-flyer-company" id="dg-flyer-company"></p>
            </div>
            <h2 class="dg-booking-flyer-headline" id="dg-flyer-headline-preview"></h2>
            <div class="dg-booking-flyer-qr-block" id="dg-flyer-qr-block">
              <p class="dg-booking-flyer-cta dg-booking-flyer-cta--above" id="dg-flyer-cta-above" hidden></p>
              <div id="dg-flyer-qr-host" class="dg-booking-flyer-qr-host"></div>
              <p class="dg-booking-flyer-cta dg-booking-flyer-cta--below" id="dg-flyer-cta-below"></p>
            </div>
          </div>
          <div class="dg-form-actions">
            <button type="button" class="dg-button dg-button--primary" id="dg-flyer-print"><?= SettingsUiText::e('Flyer drucken') ?></button>
            <button type="button" class="dg-button" id="dg-flyer-download-png"><?= SettingsUiText::e('Flyer als PNG') ?></button>
          </div>
        </div>

        <p id="dg-qr-status" class="dg-field-hint" aria-live="polite"></p>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="dg-form-actions">
    <button type="submit" name="calendar_embed_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Speichern') ?></button>
  </div>
</form>
