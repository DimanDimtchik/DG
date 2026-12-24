<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';

// CRM-Login: /Login und /LOGIN → /login (Autocomplete/Lesezeichen)
if (strcasecmp($path, '/login') === 0) {
    $path = '/login';
}

if (preg_match('#^/media/training/([a-z0-9_-]+)/([a-z0-9_.-]+\.mp4)$#', $path, $trainingVideoMatch)) {
    $rel = 'media/training/' . $trainingVideoMatch[1] . '/' . $trainingVideoMatch[2];
    $file = DG_STORAGE . '/' . $rel;
    if (!is_file($file) || !is_readable($file)) {
        http_response_code(404);
        echo 'Nicht gefunden.';
        exit;
    }
    header('Content-Type: video/mp4');
    header('Content-Length: ' . (string) filesize($file));
    header('Cache-Control: public, max-age=86400');
    readfile($file);
    exit;
}

// App-APKs unter /downloads/ — Datei fehlt: klare Meldung (existierende Dateien liefert Apache direkt)
if (preg_match('#^/downloads/(dg-kalender|dg-mitarbeiter|dg-control)\.apk$#', $path, $apkMatch)) {
    $apkFile = DG_ROOT . '/downloads/' . $apkMatch[1] . '.apk';
    if (is_file($apkFile) && is_readable($apkFile)) {
        header('Content-Type: application/vnd.android.package-archive');
        header('Content-Length: ' . (string) filesize($apkFile));
        header('Content-Disposition: attachment; filename="' . $apkMatch[1] . '.apk"');
        header('Cache-Control: private, max-age=0');
        readfile($apkFile);
        exit;
    }
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><title>App noch nicht hinterlegt</title></head><body style="font-family:system-ui,sans-serif;max-width:32rem;margin:3rem auto;padding:0 1rem;">'
        . '<h1>App noch nicht hinterlegt</h1>'
        . '<p>Die Installationsdatei liegt noch nicht auf dem Server. Bitte wenden Sie sich an Ihre Firma oder versuchen Sie es später erneut.</p>'
        . '<p><a href="/apps">Zurück zur App-Download-Seite</a></p>'
        . '</body></html>';
    exit;
}

// DG Control: /dg-control → Website-Seite /dg-controll (sonst Login-Fallback /app).
$dgControlPath = strtolower(rtrim($path, '/'));
if ($dgControlPath === '/dg-control') {
    header('Location: /dg-controll', true, 301);
    exit;
}

if (preg_match('#^/vorschau/([a-z0-9-]+)$#', $path, $previewMatch)) {
    $previewUser = AuthService::user();
    if ($previewUser === null || !MenuRegistry::canAccess($previewUser, 'website-seiten')) {
        header('Location: /login', true, 302);
        exit;
    }
    $previewPage = WebsitePageRepository::findBySlugAnyStatus($previewMatch[1]);
    if ($previewPage === null) {
        http_response_code(404);
        View::render('offline');
        exit;
    }
    View::render('website-public', [
        'page' => LegalPagePublicHelper::enrichPage($previewPage, true),
        'chrome' => WebsiteSettings::chrome(),
        'menu' => WebsiteSettings::publicMenu(true),
        'design' => WebsiteSettings::design(),
        'previewMode' => true,
        'previewFrame' => isset($_GET['frame']) && (string) $_GET['frame'] === '1',
    ]);
    exit;
}

// YouTube OAuth (Session erforderlich)
if ($path === '/oauth/youtube/start' || $path === '/oauth/youtube/callback') {
    $oauthUser = AuthService::user();
    if ($oauthUser === null || !RoleResolver::isAdmin($oauthUser)) {
        header('Location: /login', true, 302);
        exit;
    }
    MigrationRunner::runPending();
    if ($path === '/oauth/youtube/start') {
        try {
            $state = bin2hex(random_bytes(16));
            $_SESSION['youtube_oauth_state'] = $state;
            header('Location: ' . YouTubeOAuthClient::authorizationUrl($state, true), true, 302);
        } catch (Throwable $e) {
            Flash::set('error', $e->getMessage());
            header('Location: ' . SettingsRegistry::tabUrl('youtube-publish'), true, 302);
        }
        exit;
    }
    $stateExpected = (string) ($_SESSION['youtube_oauth_state'] ?? '');
    unset($_SESSION['youtube_oauth_state']);
    $stateGot = (string) ($_GET['state'] ?? '');
    if ($stateExpected === '' || !hash_equals($stateExpected, $stateGot)) {
        Flash::set('error', CommunicationUiText::message('Ungültiger OAuth-State. Bitte erneut verbinden.'));
        header('Location: ' . SettingsRegistry::tabUrl('youtube-publish'), true, 302);
        exit;
    }
    if (isset($_GET['error'])) {
        Flash::set('error', 'Google: ' . (string) ($_GET['error_description'] ?? $_GET['error']));
        header('Location: ' . SettingsRegistry::tabUrl('youtube-publish'), true, 302);
        exit;
    }
    try {
        YouTubeTokenService::completeOAuth((string) ($_GET['code'] ?? ''));
        Flash::set('success', CommunicationUiText::message('YouTube-Kanal verbunden.'));
    } catch (Throwable $e) {
        Flash::set('error', $e->getMessage());
    }
    header('Location: ' . SettingsRegistry::tabUrl('youtube-publish'), true, 302);
    exit;
}

if ($path === '/oauth/linkedin/start' || $path === '/oauth/linkedin/callback') {
    $oauthUser = AuthService::user();
    if ($oauthUser === null || !RoleResolver::isAdmin($oauthUser)) {
        header('Location: /login', true, 302);
        exit;
    }
    MigrationRunner::runPending();
    if ($path === '/oauth/linkedin/start') {
        try {
            $state = bin2hex(random_bytes(16));
            $_SESSION['linkedin_oauth_state'] = $state;
            header('Location: ' . LinkedInOAuthClient::authorizationUrl($state), true, 302);
        } catch (Throwable $e) {
            Flash::set('error', $e->getMessage());
            header('Location: ' . SettingsRegistry::tabUrl('linkedin-publish'), true, 302);
        }
        exit;
    }
    $stateExpected = (string) ($_SESSION['linkedin_oauth_state'] ?? '');
    unset($_SESSION['linkedin_oauth_state']);
    $stateGot = (string) ($_GET['state'] ?? '');
    if ($stateExpected === '' || !hash_equals($stateExpected, $stateGot)) {
        Flash::set('error', CommunicationUiText::message('Ungültiger OAuth-State. Bitte erneut verbinden.'));
        header('Location: ' . SettingsRegistry::tabUrl('linkedin-publish'), true, 302);
        exit;
    }
    if (isset($_GET['error'])) {
        Flash::set('error', 'LinkedIn: ' . (string) ($_GET['error_description'] ?? $_GET['error']));
        header('Location: ' . SettingsRegistry::tabUrl('linkedin-publish'), true, 302);
        exit;
    }
    try {
        $msg = LinkedInTokenService::completeOAuth((string) ($_GET['code'] ?? ''));
        Flash::set('success', $msg);
    } catch (Throwable $e) {
        Flash::set('error', $e->getMessage());
    }
    header('Location: ' . SettingsRegistry::tabUrl('linkedin-publish'), true, 302);
    exit;
}

// Kurzlebige öffentliche Video-URL für Instagram video_url (ohne Session)
if (str_starts_with($path, '/video-publish-public/')) {
    $stored = rawurldecode(substr($path, strlen('/video-publish-public/')));
    $stored = basename(str_replace(['\\', "\0"], '', $stored));
    $exp = (int) ($_GET['e'] ?? 0);
    $sig = (string) ($_GET['s'] ?? '');
    if ($stored === '' || !VideoAssetStorage::verifyPublicSignature($stored, $exp, $sig)) {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
    try {
        $abs = VideoAssetStorage::absolutePath($stored);
    } catch (Throwable) {
        http_response_code(404);
        echo 'Not found';
        exit;
    }
    if (!is_file($abs)) {
        http_response_code(404);
        echo 'Not found';
        exit;
    }
    $mime = 'video/mp4';
    $ext = strtolower(pathinfo($stored, PATHINFO_EXTENSION));
    if ($ext === 'webm') {
        $mime = 'video/webm';
    } elseif ($ext === 'mov') {
        $mime = 'video/quicktime';
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($abs));
    header('Cache-Control: private, max-age=300');
    readfile($abs);
    exit;
}

if ($path === '/oauth/instagram/start' || $path === '/oauth/instagram/callback') {
    $oauthUser = AuthService::user();
    if ($oauthUser === null || !RoleResolver::isAdmin($oauthUser)) {
        header('Location: /login', true, 302);
        exit;
    }
    MigrationRunner::runPending();
    if ($path === '/oauth/instagram/start') {
        try {
            $state = bin2hex(random_bytes(16));
            $_SESSION['instagram_oauth_state'] = $state;
            header('Location: ' . InstagramOAuthClient::authorizationUrl($state), true, 302);
        } catch (Throwable $e) {
            Flash::set('error', $e->getMessage());
            header('Location: ' . SettingsRegistry::tabUrl('instagram-publish'), true, 302);
        }
        exit;
    }
    $stateExpected = (string) ($_SESSION['instagram_oauth_state'] ?? '');
    unset($_SESSION['instagram_oauth_state']);
    $stateGot = (string) ($_GET['state'] ?? '');
    if ($stateExpected === '' || !hash_equals($stateExpected, $stateGot)) {
        Flash::set('error', CommunicationUiText::message('Ungültiger OAuth-State. Bitte erneut verbinden.'));
        header('Location: ' . SettingsRegistry::tabUrl('instagram-publish'), true, 302);
        exit;
    }
    if (isset($_GET['error'])) {
        Flash::set('error', 'Instagram/Meta: ' . (string) ($_GET['error_description'] ?? $_GET['error']));
        header('Location: ' . SettingsRegistry::tabUrl('instagram-publish'), true, 302);
        exit;
    }
    try {
        $msg = InstagramTokenService::completeOAuth((string) ($_GET['code'] ?? ''));
        Flash::set('success', $msg);
    } catch (Throwable $e) {
        Flash::set('error', $e->getMessage());
    }
    header('Location: ' . SettingsRegistry::tabUrl('instagram-publish'), true, 302);
    exit;
}

if ($path === '/oauth/tiktok/start' || $path === '/oauth/tiktok/callback') {
    $oauthUser = AuthService::user();
    if ($oauthUser === null || !RoleResolver::isAdmin($oauthUser)) {
        header('Location: /login', true, 302);
        exit;
    }
    MigrationRunner::runPending();
    if ($path === '/oauth/tiktok/start') {
        try {
            $state = bin2hex(random_bytes(16));
            $_SESSION['tiktok_oauth_state'] = $state;
            header('Location: ' . TikTokOAuthClient::authorizationUrl($state), true, 302);
        } catch (Throwable $e) {
            Flash::set('error', $e->getMessage());
            header('Location: ' . SettingsRegistry::tabUrl('tiktok-publish'), true, 302);
        }
        exit;
    }
    $stateExpected = (string) ($_SESSION['tiktok_oauth_state'] ?? '');
    unset($_SESSION['tiktok_oauth_state']);
    $stateGot = (string) ($_GET['state'] ?? '');
    if ($stateExpected === '' || !hash_equals($stateExpected, $stateGot)) {
        Flash::set('error', CommunicationUiText::message('Ungültiger OAuth-State. Bitte erneut verbinden.'));
        header('Location: ' . SettingsRegistry::tabUrl('tiktok-publish'), true, 302);
        exit;
    }
    if (isset($_GET['error'])) {
        Flash::set('error', 'TikTok: ' . (string) ($_GET['error_description'] ?? $_GET['error']));
        header('Location: ' . SettingsRegistry::tabUrl('tiktok-publish'), true, 302);
        exit;
    }
    try {
        $msg = TikTokTokenService::completeOAuth((string) ($_GET['code'] ?? ''));
        Flash::set('success', $msg);
    } catch (Throwable $e) {
        Flash::set('error', $e->getMessage());
    }
    header('Location: ' . SettingsRegistry::tabUrl('tiktok-publish'), true, 302);
    exit;
}

// Mobile Apps JSON-API (ohne CRM-Session)
if ($path === '/api/mobile' || str_starts_with($path, '/api/mobile/')) {
    MobileApi::handle($path);
    exit;
}

// Postfach-Passwort selbst setzen (Einladungslink)
if ($path === '/postfach-passwort') {
    if (!Database::isConfigured()) {
        http_response_code(503);
        echo 'Nicht verfügbar (keine Datenbank).';
        exit;
    }
    MigrationRunner::runPending();
    $error = null;
    $token = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));
    $tokenValid = $token !== '' && MailboxPasswordTokenRepository::isValid($token);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            $error = UiLocale::text('crm.login.error.csrf', 'Sitzung abgelaufen. Bitte erneut versuchen.');
        } else {
            try {
                StaffAccessInviteService::completeMailboxPasswordSet(
                    $token,
                    (string) ($_POST['password'] ?? ''),
                    (string) ($_POST['password_confirm'] ?? '')
                );
                Flash::set('success', CommunicationUiText::message('Postfach-Passwort gespeichert. Sie können diese Seite schließen.'));
                header('Location: /login', true, 302);
                exit;
            } catch (Throwable $e) {
                $error = $e->getMessage();
                $tokenValid = MailboxPasswordTokenRepository::isValid($token);
            }
        }
    }
    View::render('mailbox-password-set', compact('error', 'token', 'tokenValid'));
    exit;
}

// App mit CRM-Instanz verbinden (Download + Deep-Link)
if ($path === '/app-connect') {
    $base = trim((string) ($_GET['base'] ?? ''));
    if ($base === '') {
        $base = App::publicBaseUrl();
    }
    $base = rtrim($base, '/');
    if ($base !== '' && !preg_match('#^https?://#i', $base)) {
        $base = 'https://' . $base;
    }
    $baseUrl = $base !== '' ? $base : rtrim(App::publicBaseUrl(), '/');
    $connectScheme = 'dg-mitarbeiter://setup?base=' . rawurlencode($baseUrl);
    $apkMitarbeiter = $baseUrl . '/' . MobileAppDownloadService::MITARBEITER_APK;
    $apkKalender = $baseUrl . '/' . MobileAppDownloadService::KALENDER_APK;
    View::render('app-connect', compact('baseUrl', 'connectScheme', 'apkMitarbeiter', 'apkKalender'));
    exit;
}

// Öffentliches Bewerbungsportal — ohne CRM-Login, auch im Wartungsmodus
if ($path === '/rekrut' || str_starts_with($path, '/rekrut/')) {
    if (Database::isConfigured()) {
        try {
            RecruitingPublicService::ensureDraftWebsitePage();
        } catch (Throwable) {
        }
    }
    if (!Database::isConfigured()) {
        http_response_code(503);
        echo PublicUiText::shown('Bewerbungsseite nicht verfügbar (keine Datenbank).');
        exit;
    }
    MigrationRunner::runPending();

    $rekrutRest = trim(substr($path, strlen('/rekrut')), '/');
    $rekrutCompany = RecruitingPublicService::companyLabel();

    if ($rekrutRest === '') {
        $rekrutJobs = RecruitingPublicService::publishedJobs();
        RecruitingPublicService::renderWithWebsiteChrome(
            'public/rekrut-list',
            compact('rekrutJobs', 'rekrutCompany'),
            PublicUiText::shown('Stellenangebote') . ' – ' . $rekrutCompany,
            RecruitingPublicService::PAGE_SLUG
        );
        exit;
    }

    if (str_contains($rekrutRest, '/')) {
        http_response_code(404);
        echo PublicUiText::shown('Nicht gefunden.');
        exit;
    }

    $rekrutJob = RecruitingPublicService::publishedJobBySlug(rawurldecode($rekrutRest));
    if ($rekrutJob === null) {
        http_response_code(404);
        echo PublicUiText::shown('Stelle nicht gefunden oder nicht veröffentlicht.');
        exit;
    }

    $rekrutForm = [
        'first_name' => '',
        'last_name' => '',
        'email' => '',
        'phone' => '',
        'city' => '',
        'cover_letter' => '',
        'privacy_consent' => '',
    ];
    $rekrutError = null;
    $rekrutSuccess = isset($_GET['ok']) && (string) $_GET['ok'] === '1';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rekrut_apply'])) {
        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            $rekrutError = 'Ungültiges Formular. Bitte erneut absenden.';
            $rekrutForm = array_merge($rekrutForm, [
                'first_name' => (string) ($_POST['first_name'] ?? ''),
                'last_name' => (string) ($_POST['last_name'] ?? ''),
                'email' => (string) ($_POST['email'] ?? ''),
                'phone' => (string) ($_POST['phone'] ?? ''),
                'city' => (string) ($_POST['city'] ?? ''),
                'cover_letter' => (string) ($_POST['cover_letter'] ?? ''),
                'privacy_consent' => !empty($_POST['privacy_consent']) ? '1' : '',
            ]);
        } else {
            try {
                $files = isset($_FILES['recruiting_files']) && is_array($_FILES['recruiting_files'])
                    ? $_FILES['recruiting_files']
                    : [];
                RecruitingPublicService::submitApplication($_POST, $files);
                $slugOk = (string) ($rekrutJob['slug'] ?? '');
                header('Location: ' . JobPostingRepository::publicUrl($slugOk) . '?ok=1#bewerben', true, 302);
                exit;
            } catch (Throwable $e) {
                $rekrutError = $e->getMessage();
                $rekrutForm = [
                    'first_name' => (string) ($_POST['first_name'] ?? ''),
                    'last_name' => (string) ($_POST['last_name'] ?? ''),
                    'email' => (string) ($_POST['email'] ?? ''),
                    'phone' => (string) ($_POST['phone'] ?? ''),
                    'city' => (string) ($_POST['city'] ?? ''),
                    'cover_letter' => (string) ($_POST['cover_letter'] ?? ''),
                    'privacy_consent' => !empty($_POST['privacy_consent']) ? '1' : '',
                ];
            }
        }
    }

    $rekrutTitle = (string) ($rekrutJob['title'] ?? 'Stelle') . ' – ' . $rekrutCompany;
    $rekrutPathSlug = RecruitingPublicService::PAGE_SLUG . '/' . (string) ($rekrutJob['slug'] ?? $rekrutRest);
    RecruitingPublicService::renderWithWebsiteChrome(
        'public/rekrut-detail',
        compact(
            'rekrutJob',
            'rekrutCompany',
            'rekrutForm',
            'rekrutError',
            'rekrutSuccess'
        ),
        $rekrutTitle,
        $rekrutPathSlug
    );
    exit;
}

// Öffentliche Stempeluhr (Kiosk) — ohne CRM-Login, auch im Wartungsmodus
if ($path === '/stempeluhr' || str_starts_with($path, '/stempeluhr/')) {
    if (!Database::isConfigured()) {
        http_response_code(503);
        echo PublicUiText::shown('Stempeluhr nicht verfügbar (keine Datenbank).');
        exit;
    }
    MigrationRunner::runPending();
    TimeKioskService::ensureDraftWebsitePage();

    if ($path === '/stempeluhr/pin-anfrage') {
        $token = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));
        $kioskFlash = null;
        $kioskFlashType = 'info';
        $kioskDone = false;
        $kioskReset = [];
        $kioskContact = null;
        $kioskToken = $token;
        try {
            if ($token === '') {
                throw new InvalidArgumentException('Token fehlt.');
            }
            $loaded = TimeKioskService::loadHrRequest($token);
            $kioskReset = $loaded['reset'];
            $kioskContact = $loaded['contact'];
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $decision = (string) ($_POST['decision'] ?? '');
                TimeKioskService::decideHrRequest($token, $decision, AuthService::user());
                $kioskDone = true;
                $kioskFlashType = 'success';
                $kioskFlash = $decision === 'allow'
                    ? 'Erlaubt. Der Mitarbeiter erhält eine E-Mail mit Link zur neuen PIN.'
                    : 'Anfrage blockiert.';
                $kioskReset = TimeKioskService::loadHrRequest($token)['reset'];
            }
        } catch (Throwable $e) {
            $kioskFlash = $e->getMessage();
            $kioskFlashType = 'error';
            $kioskDone = true;
        }
        View::render('website-kiosk-hr', compact('kioskReset', 'kioskContact', 'kioskFlash', 'kioskFlashType', 'kioskDone', 'kioskToken'));
        exit;
    }

    if ($path === '/stempeluhr/pin-setzen') {
        $token = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));
        $kioskFlash = null;
        $kioskFlashType = 'info';
        $kioskDone = false;
        $kioskToken = $token;
        try {
            if ($token === '') {
                throw new InvalidArgumentException('Link ungültig.');
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $pin = (string) ($_POST['pin'] ?? '');
                $pin2 = (string) ($_POST['pin_confirm'] ?? '');
                if ($pin !== $pin2) {
                    throw new InvalidArgumentException('PINs stimmen nicht überein.');
                }
                TimeKioskService::completePinSet($token, $pin);
                $kioskDone = true;
                $kioskFlashType = 'success';
                $kioskFlash = 'PIN gespeichert. Sie können sich an der Stempeluhr anmelden.';
            }
        } catch (Throwable $e) {
            $kioskFlash = $e->getMessage();
            $kioskFlashType = 'error';
        }
        View::render('website-kiosk-pin-set', compact('kioskToken', 'kioskFlash', 'kioskFlashType', 'kioskDone'));
        exit;
    }

    if ($path !== '/stempeluhr') {
        http_response_code(404);
        echo PublicUiText::shown('Nicht gefunden.');
        exit;
    }

    $kioskFlash = null;
    $kioskFlashType = 'info';
    $kioskView = trim((string) ($_GET['view'] ?? ''));
    $allowedViews = ['forgot', 'absence', 'absence_form'];
    if (!in_array($kioskView, $allowedViews, true)) {
        $kioskView = '';
    }
    $kioskAbsenceType = trim((string) ($_GET['type'] ?? $_POST['type'] ?? ''));
    $kioskAbsenceTypes = TimeTrackingSettings::enabledAbsenceTypesForKiosk();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['kiosk_action'] ?? '');
        try {
            if ($action === 'login') {
                TimeKioskService::login((string) ($_POST['identifier'] ?? ''), (string) ($_POST['pin'] ?? ''));
                $kioskFlash = 'Angemeldet.';
                $kioskFlashType = 'success';
                $kioskView = '';
            } elseif ($action === 'logout') {
                TimeKioskService::logout();
                $kioskFlash = 'Abgemeldet.';
                $kioskFlashType = 'success';
            } elseif ($action === 'clock') {
                TimeKioskService::recordClockSafe((string) ($_POST['event_type'] ?? ''));
                $kioskFlash = 'Stempelung erfasst.';
                $kioskFlashType = 'success';
            } elseif ($action === 'forgot') {
                TimeKioskService::requestPinReset((string) ($_POST['identifier'] ?? ''));
                $kioskFlash = 'Wenn der Mitarbeiter bekannt ist, wurde die Personalabteilung benachrichtigt.';
                $kioskFlashType = 'success';
                $kioskView = '';
            } elseif ($action === 'absence_request') {
                $sess = TimeKioskService::currentSession();
                if ($sess === null) {
                    throw new RuntimeException('Bitte zuerst anmelden.');
                }
                $res = TimeAbsenceService::requestFromKiosk(
                    (int) ($sess['contact_id'] ?? 0),
                    (string) ($_POST['type'] ?? ''),
                    (string) ($_POST['date_from'] ?? ''),
                    (string) ($_POST['date_to'] ?? ''),
                    (string) ($_POST['reason'] ?? ''),
                    !empty($_POST['half_day']),
                    is_array($_FILES['evidence'] ?? null) ? $_FILES['evidence'] : [],
                    !empty($_POST['acknowledge'])
                );
                $kioskFlash = $res['message'];
                $kioskFlashType = 'success';
                $kioskView = '';
            }
        } catch (Throwable $e) {
            $kioskFlash = $e->getMessage();
            $kioskFlashType = 'error';
            if ($action === 'forgot') {
                $kioskView = 'forgot';
            } elseif ($action === 'absence_request') {
                $kioskView = 'absence_form';
                $kioskAbsenceType = (string) ($_POST['type'] ?? $kioskAbsenceType);
            }
        }
    }

    $kioskSession = TimeKioskService::currentSession();
    $kioskStatus = null;
    $kioskSummary = null;
    if ($kioskSession !== null) {
        $kioskStatus = TimeClockService::currentStatus($kioskSession['contact_id']);
        $kioskSummary = TimeClockService::daySummary($kioskSession['contact_id']);
        if ($kioskView === 'forgot') {
            $kioskView = 'clock';
        } elseif ($kioskView === 'absence_form') {
            if (!in_array($kioskAbsenceType, $kioskAbsenceTypes, true)) {
                $kioskView = 'absence';
                $kioskAbsenceType = '';
            }
        } elseif ($kioskView === '') {
            $kioskView = 'clock';
        }
    } elseif ($kioskView !== 'forgot') {
        $kioskView = 'login';
    }

    View::render('website-kiosk', compact(
        'kioskSession',
        'kioskSummary',
        'kioskStatus',
        'kioskFlash',
        'kioskFlashType',
        'kioskView',
        'kioskAbsenceTypes',
        'kioskAbsenceType'
    ));
    exit;
}

// Öffentlicher Kundenstand — ohne Login. Wartungsmodus hält die Seite zu, bis die Instanz freigibt.
if ($path === '/kundenstand') {
    if (!Database::isConfigured()) {
        WebsiteMaintenanceSettings::renderPlaceholderMaintenance();
    }
    if (WebsiteMaintenanceSettings::isActive()) {
        WebsiteMaintenanceSettings::renderAndExit();
    }
    MigrationRunner::runPending();
    OrderJobCustomerStatusService::sendPublicPage((string) ($_GET['token'] ?? ''));
}

// Super-Kichel Pretty-URL — vor Website-Slug (CMS-Seite gleichen Slugs nicht nehmen)
if ($path === '/superkihel') {
    $superkihelUser = AuthService::user();
    if (!$superkihelUser) {
        header('Location: /login', true, 302);
        exit;
    }
    if (!MenuRegistry::canAccess($superkihelUser, 'superkihel')) {
        header('Location: ' . RoleResolver::homePath($superkihelUser), true, 302);
        exit;
    }
    $_GET['page'] = 'superkihel';
    $path = '/app';
}

switch ($path) {
    case '/':
        if (AuthService::check()) {
            $u = AuthService::user();
            header('Location: ' . ($u ? RoleResolver::homePath($u) : '/app'), true, 302);
            exit;
        }
        if (!Database::isConfigured()) {
            WebsiteMaintenanceSettings::renderPlaceholderMaintenance();
        }
        // Show published homepage if available, otherwise redirect to login
        if (Database::isConfigured()) {
            if (WebsiteMaintenanceSettings::isActive()) {
                WebsiteMaintenanceSettings::renderAndExit();
            }
            $homepage = WebsitePageRepository::findHomepage();
            if ($homepage !== null) {
                View::render('website-public', [
                    'page' => $homepage,
                    'chrome' => WebsiteSettings::chrome(),
                    'menu' => WebsiteSettings::publicMenu(),
                    'design' => WebsiteSettings::design(),
                ]);
                break;
            }
        }
        header('Location: /login', true, 302);
        exit;

    case '/register':
        if (AuthService::check()) {
            $u = AuthService::user();
            header('Location: ' . ($u ? RoleResolver::homePath($u) : '/app'), true, 302);
            exit;
        }

        $error = null;
        $form = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $form = [
                'username' => trim((string) ($_POST['username'] ?? '')),
                'email' => trim((string) ($_POST['email'] ?? '')),
                'display_name' => trim((string) ($_POST['display_name'] ?? '')),
            ];
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['password_confirm'] ?? '');

            try {
                if ($password !== $confirm) {
                    throw new InvalidArgumentException(UiLocale::text('crm.password.mismatch', 'Passwörter stimmen nicht überein.'));
                }
                $newUser = UserRepository::register($form['username'], $form['email'], $form['display_name'], $password);
                AuthService::loginUser($newUser);
                header('Location: ' . InstallAuthGate::postAuthRedirect($newUser), true, 302);
                exit;
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        View::render('register', compact('error', 'form'));
        break;

    case '/firm-switch':
        // Multi-Firma MF1/MF5: Redirect zur verknüpften Instanz (Allowlist, optional SSO-Token).
        if (!AuthService::check()) {
            header('Location: /login', true, 302);
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /app', true, 302);
            exit;
        }
        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            header('Location: /app', true, 302);
            exit;
        }
        if (class_exists('SupportSession') && SupportSession::isActive()) {
            Flash::set('error', 'Firmenwechsel in der Support-Session nicht erlaubt.');
            header('Location: /app', true, 302);
            exit;
        }
        $switchDomain = (string) ($_POST['domain'] ?? '');
        $switchUser = AuthService::user();
        $targetUrl = FirmSwitcherService::redirectUrlForDomainWithSso($switchDomain, $switchUser);
        if ($targetUrl === null) {
            Flash::set('error', 'Firmenwechsel nicht erlaubt oder bereits aktuelle Firma.');
            header('Location: /app', true, 302);
            exit;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['firm_switch_at'] = time();
        }
        header('Location: ' . $targetUrl, true, 302);
        exit;

    case '/login':
        // MF5c: Token nicht in Referrer weiterreichen
        SecurityHeaders::sendNoReferrer();

        // MF5b: Handoff-Token vor normalem Login prüfen
        $firmSsoToken = trim((string) ($_GET['firm_sso'] ?? ''));
        if ($firmSsoToken !== '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
            if (AuthService::check()) {
                $u = AuthService::user();
                header('Location: ' . ($u ? RoleResolver::homePath($u) : '/app'), true, 302);
                exit;
            }
            $sso = FirmSsoService::consume($firmSsoToken);
            if (!empty($sso['ok']) && isset($sso['user']) && $sso['user'] instanceof User) {
                if (!AuthService::loginUser($sso['user'])) {
                    Flash::set('error', 'Firmenwechsel abgelaufen oder ungültig.');
                    header('Location: /login', true, 302);
                    exit;
                }
                $_SESSION['firm_switched_notice'] = 1;
                header('Location: ' . InstallAuthGate::postAuthRedirect($sso['user']), true, 302);
                exit;
            }
            Flash::set('error', (string) ($sso['message'] ?? 'Firmenwechsel abgelaufen oder ungültig.'));
            header('Location: /login', true, 302);
            exit;
        }

        if (AuthService::check()) {
            $u = AuthService::user();
            $continue = InstallAuthGate::sanitizeContinue((string) ($_GET['continue'] ?? ''));
            header(
                'Location: ' . ($u ? InstallAuthGate::postAuthRedirect($u, $continue) : '/app'),
                true,
                302
            );
            exit;
        }

        $error = null;
        $flash = Flash::pull();
        if (is_array($flash) && ($flash['type'] ?? '') === 'error' && $error === null) {
            $error = (string) ($flash['message'] ?? '');
            $flash = null;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');

            if (!Database::isConfigured() && !is_file(dg_instance_path('config/users.php'))) {
                $error = UiLocale::text('crm.login.error.no_db', 'Anmeldung nicht möglich — für diese Domain ist das CRM noch nicht eingerichtet (keine Datenbank).');
            } elseif ($username === '' || $password === '') {
                $error = UiLocale::text('crm.login.error.empty', 'Bitte Benutzername und Passwort eingeben.');
            } else {
                $result = AuthService::attempt($username, $password);
                if ($result === true) {
                    $loggedIn = UserRepository::findByEmailOrUsername($username);
                    $continue = InstallAuthGate::sanitizeContinue(
                        (string) ($_POST['continue'] ?? $_GET['continue'] ?? '')
                    );
                    $target = $loggedIn
                        ? InstallAuthGate::postAuthRedirect($loggedIn, $continue)
                        : '/app';
                    header('Location: ' . $target, true, 302);
                    exit;
                } elseif (is_string($result)) {
                    $error = $result;
                } else {
                    $user = UserRepository::findByEmailOrUsername($username);
                    if ($user && !RoleResolver::canAccessCrm($user)) {
                        $error = UiLocale::text('crm.login.error.no_access', 'Für dieses Konto ist kein CRM-Zugang freigeschaltet.');
                    } else {
                        $error = UiLocale::text('crm.login.error.failed', 'Anmeldung fehlgeschlagen. Benutzername oder Passwort ist falsch.');
                    }
                }
            }
        } else {
            // GET: Session-Lock freigeben — sonst blockiert ein hängender POST alle weiteren Tabs.
            // CSRF vorher erzeugen, sonst speichert die Login-Seite das Token nicht.
            Csrf::token();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
        }

        View::render('login', ['error' => $error, 'flash' => $flash]);
        break;

    case '/ui-locale':
        $loggedIn = AuthService::check();
        $returnTo = UiLocale::safeReturnPath(
            isset($_POST['return_to']) ? (string) $_POST['return_to'] : null,
            $loggedIn
        );
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . $returnTo, true, 302);
            exit;
        }
        if (!Csrf::verify($_POST['_csrf'] ?? null)) {
            Flash::set('error', UiLocale::t('crm.locale.csrf') !== '' ? UiLocale::t('crm.locale.csrf') : 'Sitzung abgelaufen. Bitte erneut versuchen.');
            header('Location: ' . $returnTo, true, 302);
            exit;
        }
        if (!UiLocale::saveChoice(isset($_POST['ui_locale']) ? (string) $_POST['ui_locale'] : null)) {
            Flash::set('error', UiLocale::t('crm.locale.invalid') !== '' ? UiLocale::t('crm.locale.invalid') : 'Diese Sprache ist nicht verfügbar.');
            header('Location: ' . $returnTo, true, 302);
            exit;
        }
        Flash::set('success', UiLocale::t('crm.locale.saved') !== '' ? UiLocale::t('crm.locale.saved') : 'Sprache gespeichert.');
        header('Location: ' . $returnTo, true, 302);
        exit;

    case '/passwort-vergessen':
        if (AuthService::check()) {
            $u = AuthService::user();
            header('Location: ' . ($u ? RoleResolver::homePath($u) : '/app'), true, 302);
            exit;
        }

        $error = null;
        $success = null;
        $identifier = trim((string) ($_POST['identifier'] ?? ''));

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                $error = UiLocale::text('crm.login.error.csrf', 'Sitzung abgelaufen. Bitte erneut versuchen.');
            } elseif ($identifier === '') {
                $error = UiLocale::text('crm.forgot.error.empty', 'Bitte E-Mail oder Benutzername eingeben.');
            } else {
                try {
                    PasswordResetService::requestReset($identifier);
                    $success = UiLocale::text('crm.forgot.success', PasswordResetService::REQUEST_SUCCESS_MESSAGE);
                    $identifier = '';
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        View::render('forgot-password', compact('error', 'success', 'identifier'));
        break;

    case '/passwort-zuruecksetzen':
        if (AuthService::check()) {
            $u = AuthService::user();
            header('Location: ' . ($u ? RoleResolver::homePath($u) : '/app'), true, 302);
            exit;
        }

        $error = null;
        $token = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));
        $tokenValid = $token !== '' && PasswordResetService::validateToken($token) !== null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                $error = UiLocale::text('crm.login.error.csrf', 'Sitzung abgelaufen. Bitte erneut versuchen.');
            } else {
                $password = (string) ($_POST['password'] ?? '');
                $confirm = (string) ($_POST['password_confirm'] ?? '');
                try {
                    PasswordResetService::resetPassword($token, $password, $confirm);
                    Flash::set('success', UiLocale::text('crm.reset.saved', 'Ihr Passwort wurde geändert. Sie können sich jetzt anmelden.'));
                    header('Location: /login', true, 302);
                    exit;
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                    $tokenValid = PasswordResetService::validateToken($token) !== null;
                }
            }
        }

        View::render('reset-password', compact('error', 'token', 'tokenValid'));
        break;

    case '/konto-aktivieren':
        if (AuthService::check()) {
            $u = AuthService::user();
            header(
                'Location: ' . ($u ? InstallAuthGate::postAuthRedirect($u, InstallAuthGate::CONTINUE_PATH) : '/app'),
                true,
                302
            );
            exit;
        }

        $error = null;
        $activateSuccess = false;
        $token = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));
        $tokenValid = $token !== '' && PasswordResetService::validateToken($token) !== null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                $error = UiLocale::text('crm.login.error.csrf', 'Sitzung abgelaufen. Bitte erneut versuchen.');
            } else {
                $password = (string) ($_POST['password'] ?? '');
                $confirm = (string) ($_POST['password_confirm'] ?? '');
                try {
                    $activateUser = PasswordResetService::validateToken($token);
                    PasswordResetService::resetPassword($token, $password, $confirm);
                    if ($activateUser !== null && AuthService::loginUser($activateUser)) {
                        Flash::set('success', UiLocale::text('crm.activate.success', 'Ihr Konto ist aktiv. Wir leiten Sie zur Einrichtung weiter.'));
                        header(
                            'Location: ' . InstallAuthGate::postAuthRedirect($activateUser, InstallAuthGate::CONTINUE_PATH),
                            true,
                            302
                        );
                        exit;
                    }
                    Flash::set('success', 'Ihr Konto ist jetzt aktiv. Sie können sich anmelden.');
                    header('Location: ' . InstallAuthGate::loginUrlWithContinue(), true, 302);
                    exit;
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                    $tokenValid = PasswordResetService::validateToken($token) !== null;
                }
            }
        }

        $activateMode = true;
        View::render('activate-account', compact('error', 'token', 'tokenValid', 'activateMode'));
        break;

    case '/support-zugang':
        $token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
        $error = null;
        if ($token === '') {
            $error = UiLocale::text('crm.support_page.error.token', 'Kein gültiger Support-Token.');
            View::render('support-zugang', compact('error'));
            break;
        }
        $grant = SupportAccessService::findActiveByToken($token);
        if ($grant === null) {
            $error = UiLocale::text('crm.support_page.error.grant', 'Support-Freigabe ungültig oder abgelaufen.');
            View::render('support-zugang', compact('error'));
            break;
        }
        SupportSession::login($grant, $token);
        header('Location: /app?page=support-zuschauen', true, 302);
        exit;

    case '/logout':
        AuthService::logout();
        header('Location: /', true, 302);
        exit;

    case '/robots.txt':
        header('Content-Type: text/plain; charset=utf-8');
        echo SitemapGenerator::robotsTxt();
        exit;

    case '/sitemap.xml':
        header('Content-Type: application/xml; charset=utf-8');
        echo SitemapGenerator::sitemapXml();
        exit;

    case '/kontakt-formular':
        // Legacy endpoint: map to default published form if possible, else old fixed fields.
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::verify($_POST['_csrf'] ?? null)) {
            header('Location: /', true, 302);
            exit;
        }
        if (!empty($_POST['form_id'])) {
            WebsiteFormSubmitHandler::handle();
        }
        // Fall through to legacy handler below if no form_id — keep old contact block working
        $cfTo = filter_var(trim($_POST['to'] ?? ''), FILTER_VALIDATE_EMAIL);
        $cfName = trim($_POST['name'] ?? '');
        $cfEmail = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
        $cfMsg = trim($_POST['message'] ?? '');
        $cfSubject = trim($_POST['subject'] ?? 'Kontaktanfrage');

        if ($cfTo && $cfEmail && $cfName !== '' && $cfMsg !== '') {
            $html = '<p><strong>Name:</strong> ' . htmlspecialchars($cfName) . '</p>'
                . '<p><strong>E-Mail:</strong> ' . htmlspecialchars($cfEmail) . '</p>'
                . '<p><strong>Nachricht:</strong></p><p>' . nl2br(htmlspecialchars($cfMsg)) . '</p>';
            try {
                if (class_exists('MailService') && MailSettings::isConfigured()) {
                    MailService::send(new MailMessage(to: [$cfTo], subject: $cfSubject . ' von ' . $cfName, htmlBody: $html, replyTo: $cfEmail));
                } else {
                    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nReply-To: $cfEmail\r\nFrom: noreply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";
                    @mail($cfTo, $cfSubject . ' von ' . $cfName, $html, $headers);
                }
            } catch (Throwable $e) {
                // Silently fail
            }
        }
        $ref = $_SERVER['HTTP_REFERER'] ?? '/';
        header('Location: ' . $ref, true, 302);
        exit;

    case '/formular-senden':
        WebsiteFormSubmitHandler::handle();
        exit;

    case '/api/website-form/appointments':
        WebsiteFormPublicApi::appointments();
        exit;

    case '/api/support/signal':
        SupportAccessApi::handleSignal();
        exit;

    case '/api/kdv/provision':
        KdvProvisionApi::handle();
        exit;

    case '/api/kdv/dns-check':
        KdvProvisionApi::handleDnsCheck();
        exit;

    case '/api/kdv/support-grant':
        SupportAccessApi::handleHubGrant();
        exit;

    case '/api/kdv/instance-field-gaps':
        KdvInstanceFieldGapsApi::handle();
        exit;

    case '/api/kdv/instance-proof-gaps':
        KdvInstanceProofGapsApi::handle();
        exit;

    case '/api/kdv/instance-critical-errors':
        KdvInstanceCriticalErrorsApi::handle();
        exit;

    case '/api/kdv/instance-login-attempts':
    case '/api/kdv/instance-login-attempts/clear':
        KdvInstanceLoginAttemptsApi::handle($path);
        exit;

    case '/api/kdv/account/login':
    case '/api/kdv/account/me':
    case '/api/kdv/account/logout':
    case '/api/kdv/account/unlock-request':
    case '/api/kdv/account/password-reset/request':
    case '/api/kdv/account/password-reset/confirm':
        KdvAccountApi::handle($path);
        exit;

    case '/api/recipe-cost':
        RecipeCostApi::handle();
        exit;

    case '/api/kichel':
        KichelApi::handle();
        exit;

    case '/api/finanzamt-lookup':
        FinanzamtLookupApi::handle();
        exit;

    case '/api/website-url-check':
        WebsiteUrlCheckApi::handle();
        exit;

    case '/api/health-insurer-suggest':
        header('Content-Type: application/json; charset=utf-8');
        $apiUser = AuthService::user();
        if (!$apiUser || !RoleResolver::canEdit($apiUser)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.']);
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::verify($_POST['_csrf'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'UngÃ¼ltiges Formular.']);
            exit;
        }
        $value = (string) ($_POST['value'] ?? '');
        $data = HealthInsurerDirectory::suggestResponse($value);
        echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
        exit;

    case '/api/bank-suggest':
        header('Content-Type: application/json; charset=utf-8');
        $apiUser = AuthService::user();
        if (!$apiUser || !RoleResolver::canEdit($apiUser)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.']);
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Csrf::verify($_POST['_csrf'] ?? null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'UngÃ¼ltiges Formular.']);
            exit;
        }
        $field = preg_replace('/[^a-z_]/', '', (string) ($_POST['field'] ?? ''));
        $value = (string) ($_POST['value'] ?? '');
        try {
            $data = BankDirectory::suggestResponse($field, $value);
            echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;

    case '/api/bank-match-suggest':
        header('Content-Type: application/json; charset=utf-8');
        $apiUser = AuthService::user();
        if (
            !$apiUser
            || !RoleResolver::canEdit($apiUser)
            || !MenuRegistry::canAccess($apiUser, 'buchhaltung-bankabgleich')
        ) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Keine Berechtigung.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Nur GET erlaubt.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        echo json_encode([
            'success' => true,
            'data' => ['items' => BankReconciliationService::searchOpenVouchers($q, 15)],
        ], JSON_UNESCAPED_UNICODE);
        exit;

    case '/api/calendar-staff':
        CalendarStaffApi::handle();
        exit;

    case '/api/media':
        MediaApi::handle();
        exit;

    case '/api/writer-assist':
        WriterAssistApi::handle();
        exit;

    case '/api/website-videos':
        if ($_SERVER['REQUEST_METHOD'] !== 'GET' || (string) ($_GET['action'] ?? '') !== 'list') {
            http_response_code(405);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Nur GET action=list'], JSON_THROW_ON_ERROR);
            exit;
        }
        $videoListUser = AuthService::user();
        if ($videoListUser === null || !RoleResolver::canEdit($videoListUser) || !MenuRegistry::canAccessWebsite($videoListUser)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Keine Berechtigung'], JSON_THROW_ON_ERROR);
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['items' => WebsiteVideoLibrary::listForPicker()], JSON_UNESCAPED_UNICODE);
        exit;

    case '/api/chart-account':
        ChartAccountApi::handle();
        exit;

    case '/api/voucher':
        VoucherApi::handle();
        exit;

    case '/api/stock-scan':
        StockScanApi::handle();
        exit;

    case '/api/academy':
        AcademyApi::handle();
        exit;

    case '/api/number-range-preview':
        NumberRangeApi::handlePreview();
        exit;

    case '/api/booking-slots':
        BookingSlotsApi::handle();
        exit;

    case '/api/calendar-email-preview':
        CalendarEmailTemplateApi::handlePreview();
        exit;

    case '/api/email-layout-preview':
        EmailLayoutPreviewApi::handlePreview();
        exit;

    case '/api/mail-inbound':
        MailInboundApi::handle();
        exit;

    case '/api/post-sync':
        PostSyncApi::handle();
        exit;

    case '/api/post-compose':
        PostComposeApi::handle();
        exit;
    case '/api/complaint':
        ComplaintApi::handle();
        exit;

    case '/api/cti':
        CtiApi::handle();
        exit;

    case '/api/mail-address-preview':
        MailAddressPreviewApi::handle();
        exit;

    case '/api/public-booking':
        PublicBookingApi::handle();
        exit;

    case '/termin':
        PublicBookingPageRenderer::render();
        break;

    case '/api/calendar-articles-template.csv':
        $user = AuthService::user();
        if (!$user || !RoleResolver::isAdmin($user)) {
            http_response_code(403);
            exit('Keine Berechtigung.');
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="leistungen-vorlage.csv"');
        echo CalendarArticleImporter::templateCsv();
        exit;

    case '/api/calendar-articles-template.json':
        $user = AuthService::user();
        if (!$user || !RoleResolver::isAdmin($user)) {
            http_response_code(403);
            exit('Keine Berechtigung.');
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="leistungen-vorlage.json"');
        echo CalendarArticleImporter::templateJson();
        exit;

    case '/api/calendar-theme.css':
        header('Content-Type: text/css; charset=UTF-8');
        header('Cache-Control: public, max-age=300');
        echo CalendarFrontendTheme::inlineCss();
        exit;

    case '/app/media':
        $mediaServeId = (string) ($_GET['id'] ?? '');
        MediaApi::serve($mediaServeId);
        exit;

    case '/app/favicon':
    case '/favicon.ico':
        $faviconSize = isset($_GET['size']) ? (int) $_GET['size'] : 32;
        MediaApi::serveFavicon($faviconSize);
        exit;

    case '/app':
        $user = AuthService::user();
        if (!$user) {
            header('Location: /login', true, 302);
            exit;
        }

        if (RoleResolver::canEdit($user) && Database::isConfigured()) {
            try {
                MigrationRunner::runOnCrmAccess();
            } catch (Throwable) {
                // Schema-Updates dÃ¼rfen CRM-Nutzung nicht blockieren
            }
            try {
                $retentionPurgedCount = EmployeeRetentionService::runOnCrmAccess();
                if ($retentionPurgedCount > 0) {
                    Flash::set(
                        'success',
                        $retentionPurgedCount === 1
                            ? UiLocale::text('crm.contacts.flash.retention_one', 'Abgelaufene Mitarbeiterdaten bei 1 Kontakt entfernt — Rolle ist jetzt Kunde.')
                            : UiLocale::tf('crm.contacts.flash.retention_many', ['count' => (string) $retentionPurgedCount], 'Abgelaufene Mitarbeiterdaten bei ' . $retentionPurgedCount . ' Kontakten entfernt — Rolle ist jetzt Kunde.')
                    );
                }
            } catch (Throwable) {
                // Bereinigung darf CRM-Nutzung nicht blockieren
            }
        }

        $navMode = RoleResolver::navMode($user);
        $departments = RoleResolver::departmentsFor($user);
        $menuItems = MenuRegistry::modules($user);
        $settingsItem = MenuRegistry::settingsItem($user);
        $buchhaltungSection = MenuRegistry::buchhaltungSection($user);
        $registerkasseSection = MenuRegistry::registerkasseSection($user);
        $dienstleistungenSection = MenuRegistry::dienstleistungenSection($user);
        $hrSection = MenuRegistry::hrSection($user);
        $lohnSection = MenuRegistry::lohnSection($user);
        $warenwirtschaftSection = MenuRegistry::warenwirtschaftSection($user);
        $websiteSection = MenuRegistry::websiteSection($user);
        $kommunikationSection = MenuRegistry::kommunikationSection($user);
        $kdvSection = MenuRegistry::kdvSection($user);
        $belegeFocus = '';
        $belegeFormFocus = '';
        $flash = Flash::pull();
        $canEdit = RoleResolver::canEdit($user);
        if (class_exists('ImportFreigabeHub')) {
            ImportFreigabeHub::ensureVisible();
        }
        $sidebarItems = MenuRegistry::sidebarItems($user);

        $page = isset($_GET['page']) ? preg_replace('/[^a-z0-9_-]/', '', (string) $_GET['page']) : 'dashboard';
        $area = isset($_GET['area']) ? preg_replace('/[^a-z0-9_-]/', '', (string) $_GET['area']) : null;
        $dept = isset($_GET['dept']) ? preg_replace('/[^a-z0-9_-]/', '', (string) $_GET['dept']) : null;
        $action = isset($_GET['action']) ? preg_replace('/[^a-z]/', '', (string) $_GET['action']) : '';

        if ($area === 'settings') {
            header('Location: /app?page=einstellungen', true, 302);
            exit;
        }

        $noticeEntries = InstallAuthGate::noticeEntries($user);
        if ($page === 'vorankuendigung') {
            if (!InstallAuthGate::noticeAudience($user) || $noticeEntries === []) {
                header('Location: ' . RoleResolver::homePath($user), true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['notice_weiter'])) {
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', UiLocale::text('crm.login.error.csrf', 'Sitzung abgelaufen. Bitte erneut versuchen.'));
                    header('Location: ' . InstallAuthGate::NOTICE_PAGE, true, 302);
                    exit;
                }
                $noticeSupport = class_exists('SupportSession') && SupportSession::isActive();
                if (
                    !$noticeSupport
                    && InstallAuthGate::noticeAudience($user)
                    && $user->id > 0
                    && !RoleResolver::isCustomer($user)
                ) {
                    $noticeIds = [];
                    foreach ($noticeEntries as $noticeEntry) {
                        $noticeId = trim((string) ($noticeEntry['id'] ?? ''));
                        if ($noticeId !== '') {
                            $noticeIds[] = $noticeId;
                        }
                    }
                    $noticeAcked = NoticeAckStore::ack($user->id, $noticeIds);
                    if ($noticeAcked !== []) {
                        AuditLog::record(
                            'notice_ack',
                            $user->id,
                            json_encode(['ids' => $noticeAcked], JSON_UNESCAPED_UNICODE)
                        );
                    }
                }
                AuthService::markNoticeLeft();
                $noticeTarget = InstallAuthGate::safeNoticeReturn(AuthService::noticeTarget(), $user);
                header('Location: ' . $noticeTarget, true, 302);
                exit;
            }
        } elseif ($noticeEntries !== [] && !AuthService::noticeLeft()) {
            if (AuthService::noticeTarget() === '') {
                AuthService::rememberNoticeTarget(
                    InstallAuthGate::safeNoticeReturn(InstallAuthGate::currentAppTarget(), $user)
                );
            }
            header('Location: ' . InstallAuthGate::NOTICE_PAGE, true, 302);
            exit;
        }

        if ($page !== 'vorankuendigung' && !RoleResolver::canAccessArea($user, $page, $area)) {
            header('Location: ' . RoleResolver::homePath($user), true, 302);
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !RoleResolver::canEdit($user)) {
            Flash::set('error', HrUiText::message('Keine Berechtigung zum Bearbeiten.'));
            header('Location: ' . RoleResolver::homePath($user), true, 302);
            exit;
        }

        if ($page === 'einstellungen' && isset($_GET['group'])) {
            $legacyGroup = preg_replace('/[^a-z0-9_-]/', '', (string) $_GET['group']);
            $legacyTab = preg_replace('/[^a-z0-9_-]/', '', (string) ($_GET['tab'] ?? ''));
            $mappedTab = SettingsRegistry::resolveLegacyTab($legacyGroup, $legacyTab !== '' ? $legacyTab : null);
            if ($mappedTab !== null) {
                header('Location: ' . SettingsRegistry::tabUrl($mappedTab), true, 302);
                exit;
            }
        }

        $settingsNav = SettingsRegistry::navigation();
        $settingsTab = SettingsRegistry::resolveActiveTab();
        $settingsSelection = SettingsRegistry::resolve($settingsTab);

        if (
            $page === 'einstellungen'
            && $settingsTab === 'lager-struktur'
            && $_SERVER['REQUEST_METHOD'] === 'GET'
            && trim((string) ($_GET['download'] ?? '')) === 'labels'
            && RoleResolver::isAdmin($user)
        ) {
            try {
                $labelIds = [];
                if (isset($_GET['ids']) && is_array($_GET['ids'])) {
                    $labelIds = array_values(array_filter(array_map('intval', $_GET['ids']), static fn (int $id): bool => $id > 0));
                } elseif (isset($_GET['id'])) {
                    $singleId = (int) $_GET['id'];
                    if ($singleId > 0) {
                        $labelIds = [$singleId];
                    }
                }
                $labels = StockLabelService::collectLabels([
                    'level' => (string) ($_GET['label_level'] ?? StockLabelService::LEVEL_PLACE),
                    'location_id' => (int) ($_GET['location_id'] ?? 0),
                    'hall_id' => (int) ($_GET['hall_id'] ?? 0),
                    'shelf_id' => (int) ($_GET['shelf_id'] ?? 0),
                    'ids' => $labelIds,
                ]);
                if ($labels === []) {
                    Flash::set('warning', SettingsUiText::message('Keine Etiketten für die gewählte Auswahl.'));
                    header('Location: ' . SettingsRegistry::tabUrl('lager-struktur') . '&lager_tab=etiketten', true, 302);
                    exit;
                }
                $html = StockLabelPrintService::render(
                    $labels,
                    (string) ($_GET['label_format'] ?? '100x50'),
                );
                StockLabelPrintService::send('lager-etiketten.html', $html);
            } catch (Throwable $e) {
                Flash::set('error', $e->getMessage());
                header('Location: ' . SettingsRegistry::tabUrl('lager-struktur') . '&lager_tab=etiketten', true, 302);
            }
            exit;
        }

        // POST: Einstellungen Datenbank
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['db_action'])
        ) {
            $redirect = SettingsRegistry::tabUrl('datenbank');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                $dbAction = (string) ($_POST['db_action'] ?? 'save');
                try {
                    if ($dbAction === 'test') {
                        Flash::set('success', DatabaseSettings::test($_POST));
                    } elseif ($dbAction === 'migrate') {
                        DatabaseSettings::save($_POST);
                        $count = DatabaseSettings::runMigrations();
                        Flash::set('success', SettingsUiText::message("Gespeichert. {$count} Migration(en) ausgeführt."));
                    } else {
                        DatabaseSettings::save($_POST);
                        Flash::set('success', SettingsUiText::message('Datenbankverbindung gespeichert.'));
                    }
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Datensicherung
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['backup_action'])
        ) {
            $redirect = SettingsRegistry::tabUrl('backup');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', SettingsUiText::message('Ungueltiges Formular (CSRF).'));
            } elseif (!Database::isConfigured()) {
                Flash::set('error', SettingsUiText::message('Datensicherung erst nach eingerichteter Datenbank moeglich.'));
            } else {
                try {
                    $backupPath = BackupService::createBackup();
                    Flash::set('success', SettingsUiText::message('Datensicherung erstellt: ' . basename($backupPath)));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Firmendaten
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['company_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('firmendaten');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    CompanySettings::save($_POST);
                    CompanyExtendedSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Firmendaten gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Firmen-Nachweis (empfohlen/optional)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['company_proof_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('firmendaten');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    $key = trim((string) ($_POST['proof_key'] ?? ''));
                    $meta = is_array($_POST['proof'] ?? null) ? $_POST['proof'] : [];
                    $file = is_array($_FILES['proof_file'] ?? null) ? $_FILES['proof_file'] : null;
                    CompanyProofStorage::store($key, $meta, $file, (int) $user->id);
                    Flash::set('success', SettingsUiText::message('Nachweis gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect . '#dg-company-proofs', true, 302);
            exit;
        }

        // GET: Firmen-Nachweis Download
        if (
            $page === 'einstellungen'
            && RoleResolver::isAdmin($user)
            && trim((string) ($_GET['download'] ?? '')) === 'company_proof'
        ) {
            $proof = CompanyProofStorage::findById((int) ($_GET['id'] ?? 0));
            $path = $proof !== null ? CompanyProofStorage::absolutePath($proof) : null;
            if ($path === null || $proof === null) {
                Flash::set('error', SettingsUiText::message('Nachweis nicht gefunden.'));
                header('Location: ' . SettingsRegistry::tabUrl('firmendaten'), true, 302);
                exit;
            }
            header('Content-Type: ' . (string) ($proof['file_mime'] ?? 'application/octet-stream'));
            header('Content-Disposition: attachment; filename="' . rawurlencode((string) ($proof['file_original_name'] ?? 'nachweis.pdf')) . '"');
            header('Content-Length: ' . (string) filesize($path));
            readfile($path);
            exit;
        }

        // POST: Soll-/Ist-Versteuerung (FA-Bescheid)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['vat_taxation_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('firmendaten');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    $input = is_array($_POST['vat_taxation'] ?? null) ? $_POST['vat_taxation'] : [];
                    $file = is_array($_FILES['vat_taxation_bescheid'] ?? null) ? $_FILES['vat_taxation_bescheid'] : null;
                    VatTaxationSettings::activate($input, $file, (int) $user->id);
                    Flash::set('success', SettingsUiText::message('Versteuerungsart gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // GET: FA-Bescheid Ist-Versteuerung herunterladen
        if (
            $page === 'einstellungen'
            && RoleResolver::isAdmin($user)
            && trim((string) ($_GET['download'] ?? '')) === 'vat_bescheid'
        ) {
            $regimeId = (int) ($_GET['id'] ?? 0);
            $found = null;
            foreach (VatTaxationSettings::history() as $row) {
                if ((int) ($row['id'] ?? 0) === $regimeId) {
                    $found = $row;
                    break;
                }
            }
            $path = $found !== null ? VatTaxationSettings::absoluteFilePath($found) : null;
            if ($path === null || $found === null) {
                Flash::set('error', SettingsUiText::message('Bescheid-Datei nicht gefunden.'));
                header('Location: ' . SettingsRegistry::tabUrl('firmendaten'), true, 302);
                exit;
            }
            $mime = (string) ($found['file_mime'] ?? 'application/octet-stream');
            $name = (string) ($found['file_original_name'] ?? 'bescheid.pdf');
            header('Content-Type: ' . $mime);
            header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"');
            header('Content-Length: ' . (string) filesize($path));
            readfile($path);
            exit;
        }

        // POST: Einstellungen Steuerkanzlei
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['tax_advisor_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('steuerkanzlei');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    TaxAdvisorSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Steuerkanzlei gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen ELSTER (Vorbereitung)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['elster_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('elster');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    ElsterSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('ELSTER-Vorbereitung gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Registerkasse FiBu (Zahlart → Konto)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['cash_register_fibu_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('registerkasse-fibu');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    CashRegisterFiBuSettings::saveFromPost($_POST);
                    Flash::set('success', CashRegisterUiText::message('Konten für Registerkasse gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen TSE
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (isset($_POST['tse_save']) || isset($_POST['tse_ping']))
        ) {
            $redirect = SettingsRegistry::tabUrl('tse');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } elseif (isset($_POST['tse_save'])) {
                try {
                    TseSettings::saveFromPost($_POST);
                    Flash::set('success', CashRegisterUiText::message('TSE-Einstellungen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            } else {
                try {
                    if (!TseSettings::isReady()) {
                        throw new InvalidArgumentException('Zugangsdaten unvollständig — zuerst speichern.');
                    }
                    $client = new TseSignDeClient();
                    $tss = $client->retrieveTss();
                    $tseClient = $client->retrieveClient();
                    $state = (string) ($tss['state'] ?? '');
                    $clientState = (string) ($tseClient['state'] ?? '');
                    $serial = (string) ($tseClient['serial_number'] ?? '');
                    Flash::set(
                        'success',
                        CashRegisterUiText::message(
                            'TSE erreichbar. Status: ' . ($state !== '' ? $state : 'unbekannt')
                            . ', Kasse: ' . ($clientState !== '' ? $clientState : 'unbekannt')
                            . ($serial !== '' ? ', Nr. ' . $serial : '')
                            . '.'
                        )
                    );
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen ELSTER — Zertifikat / Passwort / Frist
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['elster_certificate_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('elster');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    ElsterCertificateStorage::saveFromPost(
                        $_POST,
                        isset($_FILES['elster_certificate']) && is_array($_FILES['elster_certificate'])
                            ? $_FILES['elster_certificate']
                            : null
                    );
                    Flash::set('success', SettingsUiText::message('ELSTER-Zertifikat gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

// POST: Einstellungen Rechtliches / Mehrprodukt-Tabs
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['legal_products_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('agb');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    LegalProductSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Rechtstext-Einstellungen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Rechtstext-Variante (Produkt-Tab)
        if (
            $page === 'website-recht'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['legal_variant_save'])
            && MenuRegistry::canAccess($user, 'website-recht')
        ) {
            $redirect = '/app?page=website-recht&slug=' . rawurlencode((string) ($_POST['slug'] ?? ''))
                . '&product=' . rawurlencode((string) ($_POST['product'] ?? ''));
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    $slug = LegalProductSettings::sanitizeSlug((string) ($_POST['slug'] ?? ''));
                    $productKey = LegalProductSettings::sanitizeProductKey((string) ($_POST['product'] ?? ''));
                    if (!LegalProductSettings::isLegalSlug($slug) || $productKey === '') {
                        throw new InvalidArgumentException('Ungültige Rechtstext-Variante.');
                    }
                    $label = 'Allgemein';
                    foreach (LegalProductSettings::allProductTabs() as $tab) {
                        if ($tab['key'] === $productKey) {
                            $label = $tab['label'];
                            break;
                        }
                    }
                    WebsiteLegalVariantRepository::saveHtmlVariant(
                        $slug,
                        $productKey,
                        $label,
                        (string) ($_POST['status'] ?? WebsitePageRepository::STATUS_DRAFT),
                        (string) ($_POST['html'] ?? ''),
                        0,
                        false
                    );
                    Flash::set('success', WebsiteUiText::message('Rechtstext gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen LDAP (Vorbereitung)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['ldap_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('ldap');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    LdapSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('LDAP-Vorbereitung gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Xing E-Recruiting
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['xing_recruiting_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('xing-recruiting');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    XingRecruitingSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Xing-Stellenexport gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen LinkedIn Job Posting
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['linkedin_recruiting_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('linkedin-recruiting');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    LinkedInRecruitingSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('LinkedIn-Stellenexport gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen YouTube Publish
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (isset($_POST['youtube_publish_save']) || isset($_POST['youtube_oauth_disconnect']))
        ) {
            $redirect = SettingsRegistry::tabUrl('youtube-publish');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } elseif (isset($_POST['youtube_oauth_disconnect'])) {
                YouTubeTokenService::disconnect();
                Flash::set('success', CommunicationUiText::message('YouTube-Verbindung getrennt.'));
            } else {
                try {
                    YouTubePublishSettings::saveFromPost($_POST);
                    Flash::set('success', CommunicationUiText::message('YouTube-Publish-Einstellungen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen LinkedIn Publish (Video / Community Management)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (isset($_POST['linkedin_publish_save']) || isset($_POST['linkedin_oauth_disconnect']))
        ) {
            $redirect = SettingsRegistry::tabUrl('linkedin-publish');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } elseif (isset($_POST['linkedin_oauth_disconnect'])) {
                LinkedInTokenService::disconnect();
                Flash::set('success', CommunicationUiText::message('LinkedIn-Verbindung getrennt.'));
            } else {
                try {
                    LinkedInPublishSettings::saveFromPost($_POST);
                    Flash::set('success', CommunicationUiText::message('LinkedIn-Publish-Einstellungen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Instagram Publish (Meta / Reels)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (isset($_POST['instagram_publish_save']) || isset($_POST['instagram_oauth_disconnect']))
        ) {
            $redirect = SettingsRegistry::tabUrl('instagram-publish');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } elseif (isset($_POST['instagram_oauth_disconnect'])) {
                InstagramTokenService::disconnect();
                Flash::set('success', CommunicationUiText::message('Instagram-Verbindung getrennt.'));
            } else {
                try {
                    InstagramPublishSettings::saveFromPost($_POST);
                    Flash::set('success', CommunicationUiText::message('Instagram-Publish-Einstellungen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen TikTok Publish
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (isset($_POST['tiktok_publish_save']) || isset($_POST['tiktok_oauth_disconnect']))
        ) {
            $redirect = SettingsRegistry::tabUrl('tiktok-publish');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } elseif (isset($_POST['tiktok_oauth_disconnect'])) {
                TikTokTokenService::disconnect();
                Flash::set('success', CommunicationUiText::message('TikTok-Verbindung getrennt.'));
            } else {
                try {
                    TikTokPublishSettings::saveFromPost($_POST);
                    Flash::set('success', CommunicationUiText::message('TikTok-Publish-Einstellungen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Recruiting E-Mail
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['recruiting_mail_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('recruiting-mail');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    RecruitingMailSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Recruiting-E-Mail-Benachrichtigungen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Recruiting Datenschutz / Fristen
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['recruiting_privacy_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('recruiting-privacy');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    RecruitingPrivacySettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Recruiting-Datenschutz / Löschfristen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Kontenrahmen
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['chart_of_accounts_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('chart-of-accounts');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    ChartOfAccountsSettings::saveFromPost($_POST);
                    DatevExportSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Kontenrahmen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Zahlungsbedingungen & Mahnung
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['accounting_payment_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('payment-terms');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    AccountingPaymentSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Zahlungsbedingungen und Mahnwesen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Dokumentsprache
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['document_locale_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('belegdarstellung');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', SettingsUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    DocumentLocale::saveInstance($_POST);
                    Flash::set('success', SettingsUiText::message('Dokumentsprache gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', SettingsUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Belegdarstellung (Kette)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['document_presentation_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('belegdarstellung');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    DocumentPresentationSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Belegdarstellung gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // GET: Briefpapier-Vorschau (A4 HTML für iframe / Druck)
        if (
            $page === 'einstellungen'
            && ($_GET['tab'] ?? '') === 'briefpapier'
            && isset($_GET['letterhead_preview'])
            && RoleResolver::isAdmin($user)
        ) {
            $cfg = LetterheadSettings::config();
            $guides = array_key_exists('guides', $_GET)
                ? !empty($_GET['guides'])
                : !empty($cfg['page']['show_din_guides']);
            header('Content-Type: text/html; charset=utf-8');
            header('X-Robots-Tag: noindex');
            echo LetterheadRenderer::renderFullHtml(
                LetterheadRenderer::sampleDocument(),
                $cfg,
                ['show_guides' => $guides, 'title' => 'Briefpapier-Vorschau']
            );
            exit;
        }

        // POST: Einstellungen Briefpapier (Dokumentenverfasser)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (
                isset($_POST['letterhead_save'])
                || isset($_POST['letterhead_reset_din'])
                || isset($_POST['writer_assist_save'])
            )
        ) {
            $redirect = SettingsRegistry::tabUrl('briefpapier');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    if (isset($_POST['writer_assist_save'])) {
                        WriterAssistSettings::saveFromPost($_POST);
                        Flash::set('success', CommunicationUiText::message('Text-Assist-Einstellungen gespeichert.'));
                    } elseif (isset($_POST['letterhead_reset_din'])) {
                        LetterheadSettings::resetDinLayoutFromStore();
                        Flash::set('success', CommunicationUiText::message('DIN-Standardlayout wiederhergestellt (Zonen, Ränder, empfohlene Fuß-Schalter).'));
                    } else {
                        LetterheadSettings::saveFromPost($_POST);
                        $report = LetterheadSettings::complianceReport();
                        if (!$report['ok']) {
                            Flash::set('success', CommunicationUiText::message('Briefpapier gespeichert. ' . $report['summary'] . ' — Speichern war erlaubt (Soft-Check).'));
                        } else {
                            Flash::set('success', CommunicationUiText::message('Briefpapier gespeichert. ' . $report['summary'] . '.'));
                        }
                    }
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // GET: Dokumentenverfasser Export (PDF via Dompdf / TXT / MD / DOCX)
        if (
            ($page === 'dokumentenverfasser' || $page === 'dokumentenverfasser-form')
            && isset($_GET['writer_export'])
            && MenuRegistry::canAccess($user, 'dokumentenverfasser')
        ) {
            $exportId = (int) ($_GET['id'] ?? 0);
            $exportFormat = strtolower(trim((string) ($_GET['format'] ?? 'pdf')));
            try {
                WriterDocumentRepository::ensureReady();
                WriterExportService::download($exportId, $exportFormat, $user->id);
            } catch (Throwable $e) {
                Flash::set('error', $e->getMessage());
                $back = $exportId > 0
                    ? '/app?page=dokumentenverfasser-form&action=edit&id=' . $exportId
                    : '/app?page=dokumentenverfasser';
                header('Location: ' . $back, true, 302);
                exit;
            }
        }

        // GET: Dokumentenverfasser A4-Vorschau (gespeichertes Dokument oder Muster)
        if (
            ($page === 'dokumentenverfasser' || $page === 'dokumentenverfasser-form')
            && isset($_GET['writer_preview'])
            && MenuRegistry::canAccess($user, 'dokumentenverfasser')
        ) {
            $cfg = LetterheadSettings::config();
            $docId = (int) ($_GET['id'] ?? 0);
            $renderDoc = LetterheadRenderer::sampleDocument();
            if ($docId > 0) {
                $stored = WriterDocumentRepository::findDocument($docId);
                if ($stored !== null) {
                    $renderDoc = WriterDocument::toRenderDocument($stored);
                }
            }
            header('Content-Type: text/html; charset=utf-8');
            header('X-Robots-Tag: noindex');
            echo LetterheadRenderer::renderFullHtml(
                $renderDoc,
                $cfg,
                [
                    'show_guides' => !empty($cfg['page']['show_din_guides']),
                    'title' => 'Dokument-Vorschau',
                ]
            );
            exit;
        }

        // POST: Dokumentenverfasser — Kontakt / Beleg verknüpfen (D6)
        if (
            $page === 'dokumentenverfasser-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['writer_link_contact'])
                || isset($_POST['writer_unlink_contact'])
                || isset($_POST['writer_link_voucher'])
                || isset($_POST['writer_unlink_voucher'])
            )
            && MenuRegistry::canAccess($user, 'dokumentenverfasser-form')
        ) {
            $linkDocId = (int) ($_POST['id'] ?? 0);
            $redirect = $linkDocId > 0
                ? '/app?page=dokumentenverfasser-form&action=edit&id=' . $linkDocId
                : '/app?page=dokumentenverfasser';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            try {
                WriterDocumentRepository::ensureReady();
                if (isset($_POST['writer_unlink_contact'])) {
                    WriterDocumentLinkService::unlinkContact($user, $linkDocId);
                    Flash::set('success', CommunicationUiText::message('Kontaktverknüpfung entfernt.'));
                } elseif (isset($_POST['writer_link_contact'])) {
                    $ref = trim((string) ($_POST['contact_ref'] ?? ''));
                    $contact = PostMailLinkService::resolveContactRef($ref, $user);
                    if ($contact === null) {
                        throw new InvalidArgumentException(
                            'Kontakt nicht gefunden. Bitte aus der Vorschlagsliste wählen oder ID/E-Mail eingeben.'
                        );
                    }
                    WriterDocumentLinkService::linkContact($user, $linkDocId, $contact->id, true);
                    Flash::set('success', CommunicationUiText::message('Kontakt verknüpft.'));
                } elseif (isset($_POST['writer_unlink_voucher'])) {
                    WriterDocumentLinkService::unlinkVoucher($user, $linkDocId);
                    Flash::set('success', CommunicationUiText::message('Belegverknüpfung entfernt.'));
                } else {
                    WriterDocumentLinkService::linkVoucher($user, $linkDocId, (string) ($_POST['voucher_ref'] ?? ''));
                    Flash::set('success', CommunicationUiText::message('Beleg verknüpft.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', $e->getMessage());
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Dokumentenverfasser speichern / finalisieren / öffnen / archivieren
        if (
            $page === 'dokumentenverfasser-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['writer_save'])
                || isset($_POST['writer_finalize'])
                || isset($_POST['writer_reopen'])
                || isset($_POST['writer_archive'])
            )
            && MenuRegistry::canAccess($user, 'dokumentenverfasser-form')
        ) {
            $editId = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=dokumentenverfasser', true, 302);
                exit;
            }
            try {
                WriterDocumentRepository::ensureReady();
                if (isset($_POST['writer_finalize']) && $editId > 0) {
                    WriterDocumentRepository::saveDraft($_POST, $editId, $user->id);
                    WriterDocumentRepository::finalize($editId, $user->id);
                    Flash::set('success', CommunicationUiText::message('Dokument finalisiert (Version gesichert).'));
                    header('Location: /app?page=dokumentenverfasser-form&action=edit&id=' . $editId, true, 302);
                    exit;
                }
                if (isset($_POST['writer_reopen']) && $editId > 0) {
                    WriterDocumentRepository::reopenAsDraft($editId, $user->id);
                    Flash::set('success', CommunicationUiText::message('Dokument erneut als Entwurf geöffnet (Version erhöht).'));
                    header('Location: /app?page=dokumentenverfasser-form&action=edit&id=' . $editId, true, 302);
                    exit;
                }
                if (isset($_POST['writer_archive']) && $editId > 0) {
                    WriterDocumentRepository::archive($editId, $user->id);
                    Flash::set('success', CommunicationUiText::message('Dokument archiviert.'));
                    header('Location: /app?page=dokumentenverfasser', true, 302);
                    exit;
                }
                $newId = WriterDocumentRepository::saveDraft(
                    $_POST,
                    $editId > 0 ? $editId : null,
                    $user->id
                );
                Flash::set('success', SettingsUiText::message('Entwurf gespeichert.'));
                header('Location: /app?page=dokumentenverfasser-form&action=edit&id=' . $newId, true, 302);
                exit;
            } catch (Throwable $e) {
                $formError = $e->getMessage();
                $writerDocumentId = $editId > 0 ? $editId : null;
                $existingDoc = $editId > 0 ? WriterDocumentRepository::findDocument($editId) : null;
                $writerForm = array_merge(
                    WriterDocument::empty(),
                    WriterDocument::sanitize($_POST),
                    [
                        'id' => $editId,
                        'status' => $existingDoc['status'] ?? WriterDocument::STATUS_DRAFT,
                        'version' => (int) ($existingDoc['version'] ?? 1),
                    ]
                );
            }
        }

        // POST: Einstellungen Auftragsbearbeitung
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['order_fulfillment_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('auftragsbearbeitung');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    OrderFulfillmentSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Auftragsbearbeitung gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Zeiterfassung
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['time_tracking_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('zeiterfassung');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    TimeTrackingSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('Zeiterfassung-Einstellungen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Lohn AG-Stamm (L1c)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['payroll_lohn_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('lohn');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    $changes = PayrollEmployerSettings::saveFromPost($_POST, $user->id);
                    if ($changes === []) {
                        Flash::set('success', SettingsUiText::message('Keine Änderungen an den Lohn-Stammdaten.'));
                    } else {
                        Flash::set('success', SettingsUiText::message('Lohn-Stammdaten Arbeitgeber gespeichert.'));
                    }
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Lohnarten CRUD (L3b)
        if (
            $page === 'lohn-lohnarten'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && PayrollEmployeeAccess::canEdit($user)
        ) {
            $redirect = '/app?page=lohn-lohnarten';
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                $actionWt = trim((string) ($_POST['wage_type_action'] ?? ''));
                try {
                    if ($actionWt === 'save') {
                        $editId = (int) ($_POST['id'] ?? 0);
                        $newId = PayrollWageTypeRepository::save($_POST, $editId > 0 ? $editId : null);
                        Flash::set('success', HrUiText::message('Lohnart gespeichert.'));
                        $redirect = '/app?page=lohn-lohnarten&edit=' . $newId;
                    } elseif ($actionWt === 'deactivate') {
                        PayrollWageTypeRepository::deactivateOrDelete((int) ($_POST['id'] ?? 0));
                        Flash::set('success', HrUiText::message('Lohnart deaktiviert bzw. gelöscht.'));
                    }
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Lohnsteuer ELSTER Test-Payload (L10b)
        if (
            $page === 'lohn-elster'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && PayrollRunAccess::canView($user)
        ) {
            $monthPost = trim((string) ($_POST['month'] ?? $_GET['month'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}$/', $monthPost)) {
                $monthPost = date('Y-m');
            }
            $redirect = '/app?page=lohn-elster&month=' . rawurlencode($monthPost) . '&tab=lsta';
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } elseif (!PayrollRunAccess::canSubmitLstaTest($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung für LStA-Test (lohn full).'));
            } else {
                try {
                    $action = trim((string) ($_POST['elster_action'] ?? ''));
                    if ($action === 'lsta_live') {
                        PayrollElsterService::submitLiveLsta(0, 0, (int) $user->id);
                    }
                    if ($action !== 'lsta_test') {
                        throw new RuntimeException('Unbekannte ELSTER-Aktion.');
                    }
                    [$yy, $mm] = array_map('intval', explode('-', $monthPost));
                    $result = PayrollElsterService::submitTestLsta(
                        $yy,
                        $mm,
                        (int) $user->id,
                        (string) ($_POST['reason'] ?? '')
                    );
                    Flash::set(
                        'success',
                        'LStA-Test-Payload gespeichert'
                        . ($result['submission_id'] ? ' #' . $result['submission_id'] : '')
                        . ' · ' . $result['filename']
                        . ' · ' . $result['worker']
                    );
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Monatslauf Aktionen (L5c)
        if (
            $page === 'lohn-monatslauf'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && PayrollRunAccess::canView($user)
        ) {
            $monthPost = trim((string) ($_POST['month'] ?? $_GET['month'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}$/', $monthPost)) {
                $monthPost = date('Y-m');
            }
            $runIdPost = (int) ($_POST['run_id'] ?? 0);
            $redirect = '/app?page=lohn-monatslauf&month=' . rawurlencode($monthPost)
                . ($runIdPost > 0 ? '&run=' . $runIdPost : '');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                $runAction = trim((string) ($_POST['run_action'] ?? ''));
                $needsApprove = in_array($runAction, ['approve', 'lock', 'storno', 'correction'], true);
                $needsEdit = in_array($runAction, [
                    'create', 'add_employee', 'remove_employee', 'seed_assignments',
                    'calculate', 'reopen', 'delete',
                ], true);
                $needsFibu = $runAction === 'fibu_book';
                $needsSepa = $runAction === 'sepa_export';
                try {
                    if ($needsApprove && !PayrollRunAccess::canApprove($user)) {
                        throw new RuntimeException('Keine Berechtigung für Freigabe/Sperre/Storno.');
                    }
                    if ($needsEdit && !PayrollRunAccess::canEditRun($user)) {
                        throw new RuntimeException('Keine Berechtigung zum Bearbeiten des Monatslaufs.');
                    }
                    if ($needsFibu && !PayrollRunAccess::canPostFibu($user)) {
                        throw new RuntimeException('Keine Berechtigung für FiBu-Übernahme (lohn full + Buchhaltung).');
                    }
                    if ($needsSepa && !PayrollRunAccess::canExportSepa($user)) {
                        throw new RuntimeException('Keine Berechtigung für SEPA-Auszahlung (lohn full).');
                    }
                    if ($runAction === 'create') {
                        [$yy, $mm] = array_map('intval', explode('-', $monthPost));
                        $created = PayrollRunRepository::createRegular($yy, $mm, (int) $user->id);
                        Flash::set('success', HrUiText::message('Monatslauf angelegt.'));
                        $redirect = '/app?page=lohn-monatslauf&month=' . rawurlencode($monthPost)
                            . '&run=' . (int) $created['id'];
                    } elseif ($runAction === 'add_employee') {
                        $cid = (int) ($_POST['contact_id'] ?? 0);
                        PayrollRunRepository::addEmployee($runIdPost, $cid);
                        if (!empty($_POST['seed_assignments'])) {
                            PayrollRunRepository::seedLinesFromAssignments($runIdPost, $cid);
                        }
                        Flash::set('success', HrUiText::message('Mitarbeiter hinzugefügt.'));
                    } elseif ($runAction === 'remove_employee') {
                        PayrollRunRepository::removeEmployee($runIdPost, (int) ($_POST['contact_id'] ?? 0));
                        Flash::set('success', HrUiText::message('Mitarbeiter entfernt.'));
                    } elseif ($runAction === 'seed_assignments') {
                        $n = PayrollRunRepository::seedLinesFromAssignments(
                            $runIdPost,
                            (int) ($_POST['contact_id'] ?? 0)
                        );
                        Flash::set('success', HrUiText::message($n . ' Lohnart-Position(en) aus Stamm übernommen.'));
                    } elseif ($runAction === 'calculate') {
                        $stats = PayrollRunRepository::calculate($runIdPost, (int) $user->id);
                        Flash::set(
                            'success',
                            sprintf(
                                'Berechnet: %d ok, %d blocked, %d skipped.',
                                (int) $stats['ok_count'],
                                (int) $stats['blocked_count'],
                                (int) $stats['skipped_count']
                            )
                        );
                    } elseif ($runAction === 'reopen') {
                        PayrollRunRepository::reopen($runIdPost, (int) $user->id, 'UI reopen');
                        Flash::set('success', HrUiText::message('Lauf zurück auf Entwurf.'));
                    } elseif ($runAction === 'approve') {
                        PayrollRunRepository::approve(
                            $runIdPost,
                            (int) $user->id,
                            (string) ($_POST['reason'] ?? '')
                        );
                        Flash::set('success', HrUiText::message('Lauf freigegeben.'));
                    } elseif ($runAction === 'lock') {
                        PayrollRunRepository::lock(
                            $runIdPost,
                            (int) $user->id,
                            (string) ($_POST['reason'] ?? '')
                        );
                        Flash::set('success', HrUiText::message('Lauf gesperrt.'));
                    } elseif ($runAction === 'storno' || $runAction === 'correction') {
                        $kind = $runAction === 'storno'
                            ? PayrollRunRepository::KIND_STORNO
                            : PayrollRunRepository::KIND_CORRECTION;
                        $newRun = PayrollRunRepository::createSuperseding(
                            $runIdPost,
                            $kind,
                            (int) $user->id,
                            (string) ($_POST['reason'] ?? '')
                        );
                        Flash::set('success', HrUiText::message(($runAction === 'storno' ? 'Storno' : 'Korrektur') . '-Lauf angelegt.'));
                        $redirect = '/app?page=lohn-monatslauf&month=' . rawurlencode($monthPost)
                            . '&run=' . (int) $newRun['id'];
                    } elseif ($runAction === 'delete') {
                        PayrollRunRepository::deleteDraft($runIdPost);
                        Flash::set('success', HrUiText::message('Entwurf gelöscht.'));
                        $redirect = '/app?page=lohn-monatslauf&month=' . rawurlencode($monthPost);
                    } elseif ($runAction === 'fibu_book') {
                        $forceProbe = !empty($_POST['force_probe']) && RoleResolver::isAdmin($user);
                        $postingDate = trim((string) ($_POST['posting_date'] ?? ''));
                        $result = PayrollFibuService::book(
                            $runIdPost,
                            (int) $user->id,
                            (string) ($_POST['reason'] ?? ''),
                            $postingDate !== '' ? $postingDate : null,
                            $forceProbe
                        );
                        if (!empty($result['idempotent'])) {
                            Flash::set(
                                'success',
                                'FiBu bereits vorhanden (Batch #' . (int) ($result['manual_batch_id'] ?? 0) . ') — idempotent.'
                            );
                        } else {
                            Flash::set(
                                'success',
                                'In FiBu übernommen (Batch #' . (int) ($result['manual_batch_id'] ?? 0) . ').'
                            );
                        }
                        $redirect = '/app?page=lohn-monatslauf&month=' . rawurlencode($monthPost)
                            . '&run=' . $runIdPost . '&fibu=1';
                    } elseif ($runAction === 'sepa_export') {
                        $execDate = trim((string) ($_POST['exec_date'] ?? ''));
                        $sepaResult = PayrollSepaService::export(
                            $runIdPost,
                            (int) $user->id,
                            (string) ($_POST['reason'] ?? ''),
                            $execDate !== '' ? $execDate : null
                        );
                        $exportId = (int) ($sepaResult['meta']['id'] ?? 0);
                        $probeNote = !empty($sepaResult['meta']['is_probe']) ? ' (PROBE — nicht produktiv)' : '';
                        Flash::set(
                            'success',
                            'SEPA-XML erzeugt #' . $exportId
                            . ' · ' . (int) ($sepaResult['meta']['tx_count'] ?? 0) . ' Tx'
                            . ' · CtrlSum ' . (string) ($sepaResult['meta']['ctrl_sum'] ?? '0')
                            . $probeNote
                        );
                        $redirect = '/app?page=lohn-monatslauf&month=' . rawurlencode($monthPost)
                            . '&run=' . $runIdPost . '&sepa=1&sepa_dl=' . $exportId;
                    }
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    if ($runAction === 'fibu_book' && $runIdPost > 0) {
                        $redirect = '/app?page=lohn-monatslauf&month=' . rawurlencode($monthPost)
                            . '&run=' . $runIdPost . '&fibu=1';
                    }
                    if ($runAction === 'sepa_export' && $runIdPost > 0) {
                        $redirect = '/app?page=lohn-monatslauf&month=' . rawurlencode($monthPost)
                            . '&run=' . $runIdPost . '&sepa=1';
                    }
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Beitragstabellen Import/Ablösen/Patch (L4b)
        if (
            $page === 'lohn-beitragstabellen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && PayrollEmployeeAccess::canEdit($user)
        ) {
            $redirect = '/app?page=lohn-beitragstabellen';
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                $rateAction = trim((string) ($_POST['rate_action'] ?? ''));
                try {
                    if ($rateAction === 'import') {
                        $text = trim((string) ($_POST['rate_csv_text'] ?? ''));
                        if ($text === '' && isset($_FILES['rate_csv']) && is_array($_FILES['rate_csv'])) {
                            $err = (int) ($_FILES['rate_csv']['error'] ?? UPLOAD_ERR_NO_FILE);
                            if ($err === UPLOAD_ERR_OK) {
                                $tmp = (string) ($_FILES['rate_csv']['tmp_name'] ?? '');
                                $raw = $tmp !== '' ? file_get_contents($tmp) : false;
                                if ($raw === false) {
                                    throw new RuntimeException('CSV-Datei konnte nicht gelesen werden.');
                                }
                                $text = $raw;
                            } elseif ($err !== UPLOAD_ERR_NO_FILE) {
                                throw new RuntimeException('Upload fehlgeschlagen (Code ' . $err . ').');
                            }
                        }
                        if ($text === '') {
                            throw new InvalidArgumentException('Bitte CSV-Datei oder Text angeben.');
                        }
                        $newSetId = PayrollRateTableRepository::importFromText($text, (int) $user->id);
                        Flash::set('success', HrUiText::message('Beitragstabelle importiert.'));
                        $redirect = '/app?page=lohn-beitragstabellen&view=' . $newSetId;
                    } elseif ($rateAction === 'supersede') {
                        PayrollRateTableRepository::supersede((int) ($_POST['id'] ?? 0), (int) $user->id);
                        Flash::set('success', HrUiText::message('Tabellensatz abgelöst (deaktiviert).'));
                    } elseif ($rateAction === 'patch') {
                        $sid = (int) ($_POST['rate_set_id'] ?? 0);
                        PayrollRateTableRepository::patchParam(
                            $sid,
                            (string) ($_POST['param_key'] ?? ''),
                            (string) ($_POST['param_value'] ?? ''),
                            (int) $user->id
                        );
                        Flash::set('success', HrUiText::message('Parameter korrigiert (Audit).'));
                        $redirect = '/app?page=lohn-beitragstabellen&view=' . $sid;
                    }
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Schriften
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['appearance_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('schriften');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    AppearanceSettings::save($_POST);
                    Flash::set('success', SettingsUiText::message('Schriften gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Abteilungen
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['departments_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('abteilungen');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    DepartmentRepository::saveFromPost($_POST);
                    NotificationTemplateSettings::saveDepartmentNotificationFromPost($_POST);
                    Flash::set('success', HrUiText::message('Abteilungen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Lagerstruktur
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (
                isset($_POST['stock_location_save'])
                || isset($_POST['stock_location_delete'])
                || isset($_POST['stock_hall_save'])
                || isset($_POST['stock_hall_delete'])
                || isset($_POST['stock_shelf_save'])
                || isset($_POST['stock_shelf_delete'])
                || isset($_POST['stock_places_save'])
                || isset($_POST['stock_purchase_save'])
                || isset($_POST['amazon_business_save'])
                || isset($_POST['amazon_business_test'])
            )
        ) {
            $lagerTab = isset($_POST['lager_tab'])
                ? preg_replace('/[^a-z]/', '', (string) $_POST['lager_tab'])
                : (isset($_GET['lager_tab']) ? preg_replace('/[^a-z]/', '', (string) $_GET['lager_tab']) : '');
            if ($lagerTab === '') {
                if (isset($_POST['stock_purchase_save']) || isset($_POST['amazon_business_save']) || isset($_POST['amazon_business_test'])) {
                    $lagerTab = 'einkauf';
                } elseif (isset($_POST['stock_hall_save']) || isset($_POST['stock_hall_delete'])) {
                    $lagerTab = 'hallen';
                } elseif (isset($_POST['stock_shelf_save']) || isset($_POST['stock_shelf_delete']) || isset($_POST['stock_places_save'])) {
                    $lagerTab = 'regale';
                } else {
                    $lagerTab = 'orte';
                }
            }
            $redirect = SettingsRegistry::tabUrl('lager-struktur') . '&lager_tab=' . rawurlencode($lagerTab);
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    if (isset($_POST['stock_purchase_save'])) {
                        StockPurchaseSettings::saveFromPost($_POST);
                        Flash::set('success', SettingsUiText::message('Einkaufs-Einstellungen gespeichert.'));
                    } elseif (isset($_POST['amazon_business_save'])) {
                        AmazonBusinessSettings::saveFromPost($_POST);
                        Flash::set('success', SettingsUiText::message('Amazon-Business-Einstellungen gespeichert.'));
                    } elseif (isset($_POST['amazon_business_test'])) {
                        AmazonBusinessSettings::saveFromPost($_POST);
                        $test = AmazonBusinessAuth::testConnection();
                        Flash::set(
                            !empty($test['ok']) ? 'success' : 'error',
                            (string) ($test['message'] ?? 'Verbindungstest fehlgeschlagen.')
                        );
                    } elseif (isset($_POST['stock_location_save'])) {
                        $newId = StockStructureRepository::saveLocation($_POST);
                        Flash::set('success', SettingsUiText::message('Lagerort gespeichert.'));
                        $redirect .= '&edit=' . $newId;
                    } elseif (isset($_POST['stock_location_delete'])) {
                        StockStructureRepository::deleteLocation((int) ($_POST['id'] ?? 0));
                        Flash::set('success', SettingsUiText::message('Lagerort gelöscht.'));
                    } elseif (isset($_POST['stock_hall_save'])) {
                        $newId = StockStructureRepository::saveHall($_POST);
                        Flash::set('success', SettingsUiText::message('Halle gespeichert.'));
                        $redirect .= '&edit=' . $newId;
                    } elseif (isset($_POST['stock_hall_delete'])) {
                        StockStructureRepository::deleteHall((int) ($_POST['id'] ?? 0));
                        Flash::set('success', SettingsUiText::message('Halle gelöscht.'));
                    } elseif (isset($_POST['stock_shelf_save'])) {
                        $newId = StockStructureRepository::saveShelf($_POST);
                        Flash::set('success', SettingsUiText::message('Regal gespeichert.'));
                        $redirect .= '&edit=' . $newId;
                    } elseif (isset($_POST['stock_shelf_delete'])) {
                        StockStructureRepository::deleteShelf((int) ($_POST['id'] ?? 0));
                        Flash::set('success', SettingsUiText::message('Regal gelöscht.'));
                    } elseif (isset($_POST['stock_places_save'])) {
                        $shelfId = (int) ($_POST['shelf_id'] ?? 0);
                        $places = is_array($_POST['places'] ?? null) ? $_POST['places'] : [];
                        StockStructureRepository::savePlacesFromPost($shelfId, $places);
                        Flash::set('success', SettingsUiText::message('Stellplätze gespeichert.'));
                        $redirect .= '&edit=' . $shelfId;
                    }
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Einheiten (Lager)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (
                isset($_POST['units_save_active'])
                || isset($_POST['units_create'])
                || isset($_POST['units_delete'])
            )
        ) {
            $redirect = SettingsRegistry::tabUrl('einheiten');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    if (isset($_POST['units_save_active'])) {
                        $active = is_array($_POST['units_active'] ?? null) ? $_POST['units_active'] : [];
                        UnitCatalogRepository::saveActiveFlags($active);
                        Flash::set('success', SettingsUiText::message('Einheiten-Auswahl gespeichert.'));
                    } elseif (isset($_POST['units_create'])) {
                        UnitCatalogRepository::createCustom(
                            (string) ($_POST['unit_label'] ?? ''),
                            !empty($_POST['unit_active'])
                        );
                        Flash::set('success', SettingsUiText::message('Eigene Einheit angelegt.'));
                    } elseif (isset($_POST['units_delete'])) {
                        UnitCatalogRepository::deleteCustom((int) ($_POST['unit_id'] ?? 0));
                        Flash::set('success', SettingsUiText::message('Eigene Einheit gelöscht.'));
                    }
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Rezeptur speichern/löschen (R1/R3)
        if (
            $page === 'rezeptur-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (isset($_POST['recipe_save']) || isset($_POST['recipe_delete']))
            && MenuRegistry::canAccess($user, 'rezeptur-form')
        ) {
            $editRecipeId = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=rezeptur', true, 302);
                exit;
            }
            try {
                RecipeRepository::ensureReady();
                if (isset($_POST['recipe_delete']) && $editRecipeId > 0) {
                    RecipeRepository::delete($editRecipeId);
                    Flash::set('success', WarehouseUiText::message('Rezept gelöscht.'));
                    header('Location: /app?page=rezeptur', true, 302);
                    exit;
                }
                $newRecipeId = RecipeRepository::save($_POST, $editRecipeId > 0 ? $editRecipeId : null, $user->id);
                Flash::set('success', WarehouseUiText::message('Rezept gespeichert (Kalkulations-Snapshot angelegt).'));
                header('Location: /app?page=rezeptur-form&action=edit&id=' . $newRecipeId, true, 302);
                exit;
            } catch (Throwable $e) {
                $formError = $e->getMessage();
                $recipeId = $editRecipeId > 0 ? $editRecipeId : null;
                $bomPost = is_array($_POST['bom'] ?? null) ? $_POST['bom'] : [];
                $bomLines = [];
                foreach ($bomPost as $line) {
                    if (!is_array($line)) {
                        continue;
                    }
                    $bomLines[] = [
                        'id' => 0,
                        'material_label' => (string) ($line['material_label'] ?? ''),
                        'article_id' => (int) ($line['article_id'] ?? 0),
                        'qty' => (string) ($line['qty'] ?? '1'),
                        'scrap_pct' => (string) ($line['scrap_pct'] ?? '0'),
                        'unit' => (string) ($line['unit'] ?? 'Stk'),
                        'unit_cost' => (string) ($line['unit_cost'] ?? ''),
                    ];
                }
                if ($bomLines === []) {
                    $bomLines = [RecipeRepository::emptyBomLine()];
                }
                $routingPost = is_array($_POST['routing'] ?? null) ? $_POST['routing'] : [];
                $routingLines = [];
                foreach ($routingPost as $step) {
                    if (!is_array($step)) {
                        continue;
                    }
                    $routingLines[] = [
                        'id' => 0,
                        'work_center_id' => (int) ($step['work_center_id'] ?? 0),
                        'setup_min' => (string) ($step['setup_min'] ?? '0'),
                        'run_min' => (string) ($step['run_min'] ?? '0'),
                        'label' => (string) ($step['label'] ?? ''),
                    ];
                }
                if ($routingLines === []) {
                    $routingLines = [RecipeRepository::emptyRoutingLine()];
                }
                $recipeForm = [
                    'title' => (string) ($_POST['title'] ?? ''),
                    'target_qty' => (string) ($_POST['target_qty'] ?? '1'),
                    'labor_minutes' => (string) ($_POST['labor_minutes'] ?? '0'),
                    'margin_pct' => (string) ($_POST['margin_pct'] ?? '0'),
                    'status' => (string) ($_POST['status'] ?? RecipeRepository::STATUS_DRAFT),
                    'version' => max(1, (int) ($_POST['version'] ?? 1)),
                    'notes' => (string) ($_POST['notes'] ?? ''),
                    'bom' => $bomLines,
                    'routing' => $routingLines,
                ];
            }
        }

        // POST: Rezeptur Zusatz-/Verpackungsmaterial (M1b)
        if (
            $page === 'rezeptur-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (isset($_POST['recipe_auxiliary_save']) || isset($_POST['recipe_auxiliary_deactivate']))
            && MenuRegistry::canAccess($user, 'rezeptur-form')
        ) {
            $editRecipeId = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user) || $editRecipeId <= 0) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=rezeptur', true, 302);
                exit;
            }
            try {
                if (RecipeRepository::find($editRecipeId) === null) {
                    throw new InvalidArgumentException('Rezept nicht gefunden.');
                }
                if (isset($_POST['recipe_auxiliary_deactivate'])) {
                    MachinePlanningRepository::deactivateAuxiliaryMaterial((int) ($_POST['auxiliary_material_id'] ?? $_POST['recipe_auxiliary_deactivate'] ?? 0));
                    Flash::set('success', WarehouseUiText::message('Zusatzmaterial deaktiviert.'));
                } else {
                    $data = $_POST;
                    $data['recipe_id'] = $editRecipeId;
                    $data['is_active'] = 1;
                    MachinePlanningRepository::createAuxiliaryMaterial($data);
                    Flash::set('success', WarehouseUiText::message('Zusatz-/Verpackungsmaterial gespeichert.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', WarehouseUiText::message($e->getMessage()));
            }
            header('Location: /app?page=rezeptur-form&action=edit&id=' . $editRecipeId . '#auxiliary', true, 302);
            exit;
        }

        // POST: Rezeptur Produktionslauf-Snapshot + Soll/Ist (R3/R6)
        if (
            $page === 'rezeptur-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['recipe_run_snapshot'])
            && MenuRegistry::canAccess($user, 'rezeptur-form')
        ) {
            $runId = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user) || $runId <= 0) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=rezeptur', true, 302);
                exit;
            }
            try {
                $formSnap = RecipeRepository::formForId($runId);
                if (RecipeRepository::find($runId) === null) {
                    throw new InvalidArgumentException('Rezept nicht gefunden.');
                }
                $formSnap['id'] = $runId;
                $auxiliary = MachinePlanningRepository::listAuxiliaryMaterials($runId, true);
                $calc = RecipeCostService::calculate($formSnap, $formSnap['bom'] ?? [], $formSnap['routing'] ?? [], null, $auxiliary);
                $payload = RecipeCostService::snapshotPayload($formSnap, $formSnap['bom'] ?? [], $formSnap['routing'] ?? [], $calc, $auxiliary);
                $snapshotId = RecipeSnapshotRepository::create(
                    $runId,
                    RecipeSnapshotRepository::KIND_RUN,
                    $payload['inputs'],
                    $payload['result'],
                    $user->id
                );
                $planned = RecipeActualRepository::plannedFromRecipe(
                    $formSnap,
                    $formSnap['routing'] ?? [],
                    $calc
                );
                RecipeActualRepository::createForSnapshot($snapshotId, [
                    'planned_qty' => $planned['planned_qty'],
                    'planned_setup_min' => $planned['planned_setup_min'],
                    'planned_run_min' => $planned['planned_run_min'],
                    'planned_self_cost' => $planned['planned_self_cost'],
                    'actual_qty' => $_POST['actual_qty'] ?? $planned['planned_qty'],
                    'actual_setup_min' => $_POST['actual_setup_min'] ?? $planned['planned_setup_min'],
                    'actual_run_min' => $_POST['actual_run_min'] ?? $planned['planned_run_min'],
                    'actual_self_cost' => $_POST['actual_self_cost'] ?? null,
                    'note' => (string) ($_POST['actual_note'] ?? ''),
                ], $user->id);
                Flash::set('success', WarehouseUiText::message('Produktionsdurchlauf protokolliert (Soll/Ist, ohne Buchung).'));
            } catch (Throwable $e) {
                Flash::set('error', WarehouseUiText::message($e->getMessage()));
            }
            header('Location: /app?page=rezeptur-form&action=edit&id=' . $runId, true, 302);
            exit;
        }

        // POST: Rezeptur Soll/Ist nachträglich anpassen (R6)
        if (
            $page === 'rezeptur-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['recipe_actual_update'])
            && MenuRegistry::canAccess($user, 'rezeptur-form')
        ) {
            $runId = (int) ($_POST['id'] ?? 0);
            $actualId = (int) ($_POST['actual_id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user) || $runId <= 0 || $actualId <= 0) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=rezeptur', true, 302);
                exit;
            }
            try {
                if (RecipeRepository::find($runId) === null) {
                    throw new InvalidArgumentException('Rezept nicht gefunden.');
                }
                $map = RecipeActualRepository::mapForRecipe($runId);
                $owned = false;
                foreach ($map as $row) {
                    if ((int) ($row['id'] ?? 0) === $actualId) {
                        $owned = true;
                        break;
                    }
                }
                if (!$owned) {
                    throw new InvalidArgumentException('Soll/Ist gehört nicht zu diesem Rezept.');
                }
                RecipeActualRepository::updateFromPost($actualId, $_POST);
                Flash::set('success', WarehouseUiText::message('Soll/Ist aktualisiert (ohne Buchung).'));
            } catch (Throwable $e) {
                Flash::set('error', WarehouseUiText::message($e->getMessage()));
            }
            header('Location: /app?page=rezeptur-form&action=edit&id=' . $runId, true, 302);
            exit;
        }

        // POST: Registerkasse Filiale speichern (K4c)
        if (
            $page === 'registerkasse-filiale-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['cash_location_save'])
            && MenuRegistry::canAccess($user, 'registerkasse-filiale-form')
        ) {
            $locId = max(0, (int) ($_POST['cash_location_id'] ?? $_GET['id'] ?? 0));
            $back = '/app?page=registerkasse-filiale-form' . ($locId > 0 ? '&id=' . $locId : '');
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . $back, true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $back, true, 302);
                exit;
            }
            try {
                $payload = [
                    'code' => trim((string) ($_POST['code'] ?? '')),
                    'name' => trim((string) ($_POST['name'] ?? '')),
                    'street' => trim((string) ($_POST['street'] ?? '')),
                    'zip' => trim((string) ($_POST['zip'] ?? '')),
                    'city' => trim((string) ($_POST['city'] ?? '')),
                    'country' => trim((string) ($_POST['country'] ?? 'DE')),
                    'notes' => trim((string) ($_POST['notes'] ?? '')),
                    'is_active' => isset($_POST['is_active']) ? 1 : 0,
                ];
                if ($payload['code'] === '' || $payload['name'] === '') {
                    throw new RuntimeException('Kürzel und Name sind Pflicht.');
                }
                if ($locId > 0) {
                    $existing = CashLocationRepository::findById($locId);
                    if ($existing === null) {
                        throw new RuntimeException('Filiale nicht gefunden.');
                    }
                    unset($payload['code']);
                    CashLocationRepository::update($locId, $payload);
                    Flash::set('success', CashRegisterUiText::message('Filiale gespeichert.'));
                    header('Location: /app?page=registerkasse-filiale-form&id=' . $locId, true, 302);
                    exit;
                }
                $dup = CashLocationRepository::findByCode($payload['code']);
                if ($dup !== null) {
                    throw new RuntimeException('Kürzel ist bereits vergeben.');
                }
                $newId = CashLocationRepository::insert($payload);
                Flash::set('success', CashRegisterUiText::message('Filiale angelegt.'));
                header('Location: /app?page=registerkasse-filiale-form&id=' . $newId, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header('Location: ' . $back, true, 302);
                exit;
            }
        }

        // POST: Registerkasse Kasse speichern (K5c)
        if (
            $page === 'registerkasse-kasse-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['cash_register_save'])
            && MenuRegistry::canAccess($user, 'registerkasse-kasse-form')
        ) {
            $regId = max(0, (int) ($_POST['cash_register_id'] ?? $_GET['id'] ?? 0));
            $back = '/app?page=registerkasse-kasse-form' . ($regId > 0 ? '&id=' . $regId : '');
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . $back, true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $back, true, 302);
                exit;
            }
            try {
                $locationId = (int) ($_POST['location_id'] ?? 0);
                $payload = [
                    'location_id' => $locationId,
                    'code' => trim((string) ($_POST['code'] ?? '')),
                    'name' => trim((string) ($_POST['name'] ?? '')),
                    'register_type' => CashRegisterRepository::sanitizeType((string) ($_POST['register_type'] ?? 'store')),
                    'next_receipt_number' => max(1, (int) ($_POST['next_receipt_number'] ?? 1)),
                    'receipt_number_prefix' => trim((string) ($_POST['receipt_number_prefix'] ?? '')),
                    'notes' => trim((string) ($_POST['notes'] ?? '')),
                    'is_active' => isset($_POST['is_active']) ? 1 : 0,
                ];
                if ($payload['code'] === '' || $payload['name'] === '') {
                    throw new RuntimeException('Kassen-ID und Name sind Pflicht.');
                }
                if ($locationId <= 0 || CashLocationRepository::findById($locationId) === null) {
                    throw new RuntimeException('Bitte eine gültige Filiale wählen.');
                }
                if ($regId > 0) {
                    $existingReg = CashRegisterRepository::findById($regId);
                    if ($existingReg === null) {
                        throw new RuntimeException('Kasse nicht gefunden.');
                    }
                    unset($payload['code']);
                    CashRegisterRepository::update($regId, $payload);
                    Flash::set('success', CashRegisterUiText::message('Kasse gespeichert.'));
                    header('Location: /app?page=registerkasse-kasse-form&id=' . $regId, true, 302);
                    exit;
                }
                $dupReg = CashRegisterRepository::findByCode($payload['code']);
                if ($dupReg !== null) {
                    throw new RuntimeException('Kassen-ID ist bereits vergeben.');
                }
                $newRegId = CashRegisterRepository::insert($payload);
                Flash::set('success', CashRegisterUiText::message('Kasse angelegt.'));
                header('Location: /app?page=registerkasse-kasse-form&id=' . $newRegId, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                $locQs = max(0, (int) ($_POST['location_id'] ?? 0));
                if ($regId <= 0 && $locQs > 0) {
                    $back .= '&location_id=' . $locQs;
                }
                header('Location: ' . $back, true, 302);
                exit;
            }
        }

        // POST: Registerkasse Sitzung öffnen (K11a)
        if (
            $page === 'registerkasse-sitzung-oeffnen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['cash_session_open'])
            && MenuRegistry::canAccess($user, 'registerkasse-sitzung-oeffnen')
        ) {
            $openRegId = max(0, (int) ($_POST['register_id'] ?? $_GET['register_id'] ?? 0));
            $backOpen = '/app?page=registerkasse-sitzung-oeffnen' . ($openRegId > 0 ? '&register_id=' . $openRegId : '');
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . $backOpen, true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $backOpen, true, 302);
                exit;
            }
            try {
                $sessionId = CashSessionService::open(
                    max(0, (int) ($_POST['register_id'] ?? 0)),
                    max(0, (int) ($_POST['opened_by'] ?? 0)),
                    $_POST['opening_balance'] ?? 0,
                    trim((string) ($_POST['business_date'] ?? '')),
                    trim((string) ($_POST['notes'] ?? ''))
                );
                Flash::set('success', CashRegisterUiText::message('Kasse geöffnet (Sitzung #' . $sessionId . ').'));
                header('Location: /app?page=registerkasse-kassen', true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header('Location: ' . $backOpen, true, 302);
                exit;
            }
        }

        // POST: Registerkasse Sitzung schließen (K11c)
        if (
            $page === 'registerkasse-sitzung-schliessen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['cash_session_close'])
            && MenuRegistry::canAccess($user, 'registerkasse-sitzung-schliessen')
        ) {
            $closeRegId = max(0, (int) ($_POST['register_id'] ?? $_GET['register_id'] ?? 0));
            $backClose = '/app?page=registerkasse-sitzung-schliessen' . ($closeRegId > 0 ? '&register_id=' . $closeRegId : '');
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . $backClose, true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $backClose, true, 302);
                exit;
            }
            try {
                $closedId = CashSessionService::close(
                    $closeRegId,
                    (int) $user->id,
                    trim((string) ($_POST['notes'] ?? ''))
                );
                Flash::set('success', CashRegisterUiText::message('Sitzung geschlossen (#' . $closedId . ').'));
                header('Location: /app?page=registerkasse-kassen', true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header('Location: ' . $backClose, true, 302);
                exit;
            }
        }

        // POST: Registerkasse Tagesabschluss (K12a)
        if (
            $page === 'registerkasse-tagesabschluss'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['cash_day_closing_save'])
            && MenuRegistry::canAccess($user, 'registerkasse-tagesabschluss')
        ) {
            $closeRegId = max(0, (int) ($_POST['register_id'] ?? $_GET['register_id'] ?? 0));
            $closeDate = trim((string) ($_POST['business_date'] ?? $_GET['business_date'] ?? date('Y-m-d')));
            $closeLocId = max(0, (int) ($_POST['location_id'] ?? $_GET['location_id'] ?? 0));
            $backCloseDay = '/app?page=registerkasse-tagesabschluss'
                . ($closeRegId > 0 ? '&register_id=' . $closeRegId : '')
                . ($closeLocId > 0 ? '&location_id=' . $closeLocId : '')
                . '&business_date=' . rawurlencode($closeDate);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . $backCloseDay, true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $backCloseDay, true, 302);
                exit;
            }
            try {
                $closingId = CashRegisterDayClosingService::close(
                    $closeRegId,
                    $closeDate,
                    (int) $user->id,
                    $_POST['counted_balance'] ?? null,
                    trim((string) ($_POST['notes'] ?? ''))
                );
                Flash::set('success', CashRegisterUiText::message('Tagesabschluss gespeichert (#' . $closingId . ').'));
                header('Location: ' . $backCloseDay, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header('Location: ' . $backCloseDay, true, 302);
                exit;
            }
        }

        // POST: Registerkasse Bon starten (K7a)
        if (
            $page === 'registerkasse-bons'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['cash_receipt_start'])
            && MenuRegistry::canAccess($user, 'registerkasse-bons')
        ) {
            $backList = '/app?page=registerkasse-bons';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . $backList, true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $backList, true, 302);
                exit;
            }
            try {
                $startRegId = max(0, (int) ($_POST['register_id'] ?? 0));
                $fromVoucherId = max(0, (int) ($_POST['voucher_id'] ?? 0));
                if ($fromVoucherId > 0) {
                    // K9c: Auftrag/Rechnung → Bon
                    $receiptId = CashVoucherToReceiptService::createDraftFromVoucher(
                        $fromVoucherId,
                        $startRegId,
                        (int) $user->id
                    );
                    Flash::set('success', CashRegisterUiText::message('Bon aus Beleg erzeugt — bitte Zahlung erfassen und festschreiben.'));
                } else {
                    $receiptId = CashReceiptService::startDraft($startRegId, (int) $user->id);
                    Flash::set('success', CashRegisterUiText::message('Bon als Entwurf gestartet.'));
                }
                header('Location: /app?page=registerkasse-bon&id=' . $receiptId, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header('Location: ' . $backList, true, 302);
                exit;
            }
        }

        // POST: Registerkasse Bon-Positionen (K7b) / Zahlungen (K7c) / Festschreiben (K7d)
        if (
            $page === 'registerkasse-bon'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['cash_receipt_line_add'])
                || isset($_POST['cash_receipt_line_save'])
                || isset($_POST['cash_receipt_line_delete'])
                || isset($_POST['cash_receipt_payment_add'])
                || isset($_POST['cash_receipt_payment_delete'])
                || isset($_POST['cash_receipt_finalize'])
                || isset($_POST['cash_receipt_storno'])
            )
            && MenuRegistry::canAccess($user, 'registerkasse-bon')
        ) {
            $lineReceiptId = max(0, (int) ($_GET['id'] ?? $_POST['receipt_id'] ?? 0));
            $backBon = '/app?page=registerkasse-bon&id=' . $lineReceiptId;
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . ($lineReceiptId > 0 ? $backBon : '/app?page=registerkasse-bons'), true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $backBon, true, 302);
                exit;
            }
            try {
                if ($lineReceiptId <= 0) {
                    throw new RuntimeException('Bon fehlt.');
                }
                if (isset($_POST['cash_receipt_storno'])) {
                    $stornoId = CashReceiptService::stornoFromFinalized(
                        $lineReceiptId,
                        (int) ($user->id ?? 0),
                        trim((string) ($_POST['storno_notes'] ?? '')),
                        null,
                        true
                    );
                    Flash::set('success', CashRegisterUiText::message('Storno-Bon erzeugt und TSE-signiert.'));
                    header('Location: /app?page=registerkasse-bon&id=' . $stornoId, true, 302);
                    exit;
                } elseif (isset($_POST['cash_receipt_finalize'])) {
                    CashReceiptService::finalizeWithTse($lineReceiptId);
                    Flash::set('success', CashRegisterUiText::message('Bon festgeschrieben und TSE-signiert.'));
                } elseif (isset($_POST['cash_receipt_payment_delete'])) {
                    CashReceiptService::removePayment($lineReceiptId, max(0, (int) ($_POST['payment_id'] ?? 0)));
                    Flash::set('success', CashRegisterUiText::message('Zahlung entfernt.'));
                } elseif (isset($_POST['cash_receipt_payment_add'])) {
                    CashReceiptService::addPayment($lineReceiptId, $_POST);
                    Flash::set('success', CashRegisterUiText::message('Zahlung erfasst — Bon ist zahlend.'));
                } elseif (isset($_POST['cash_receipt_line_delete'])) {
                    CashReceiptService::removeLine($lineReceiptId, max(0, (int) ($_POST['line_id'] ?? 0)));
                    Flash::set('success', CashRegisterUiText::message('Position entfernt.'));
                } elseif (isset($_POST['cash_receipt_line_save'])) {
                    CashReceiptService::updateLine(
                        $lineReceiptId,
                        max(0, (int) ($_POST['line_id'] ?? 0)),
                        $_POST
                    );
                    Flash::set('success', CashRegisterUiText::message('Position gespeichert.'));
                } else {
                    CashReceiptService::addLine($lineReceiptId, $_POST);
                    Flash::set('success', CashRegisterUiText::message('Position hinzugefügt.'));
                }
                header('Location: ' . $backBon, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                $editQs = '';
                if (isset($_POST['cash_receipt_line_save'])) {
                    $editQs = '&line_id=' . max(0, (int) ($_POST['line_id'] ?? 0));
                }
                header('Location: ' . $backBon . $editQs, true, 302);
                exit;
            }
        }

        // POST: Registerkasse TSE-Zuordnung speichern (K6a) / Verbindung prüfen (K6c)
        if (
            $page === 'registerkasse-tse-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (isset($_POST['cash_tse_save']) || isset($_POST['cash_tse_ping']))
            && MenuRegistry::canAccess($user, 'registerkasse-tse-form')
        ) {
            $tseRegId = max(0, (int) ($_POST['register_id'] ?? $_GET['register_id'] ?? 0));
            $back = '/app?page=registerkasse-tse-form&register_id=' . $tseRegId;
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . ($tseRegId > 0 ? $back : '/app?page=registerkasse-tse'), true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $back, true, 302);
                exit;
            }
            try {
                if ($tseRegId <= 0 || CashRegisterRepository::findById($tseRegId) === null) {
                    throw new RuntimeException('Kasse nicht gefunden.');
                }
                if (isset($_POST['cash_tse_ping'])) {
                    $ping = CashTseConnectionCheck::runForRegister($tseRegId);
                    Flash::set(!empty($ping['ok']) ? 'success' : 'error', (string) ($ping['message'] ?? 'Prüfung fehlgeschlagen.'));
                    header('Location: ' . $back, true, 302);
                    exit;
                }
                $provider = strtolower(trim((string) ($_POST['provider'] ?? 'mock')));
                if (!in_array($provider, ['mock', 'fiskaly'], true)) {
                    throw new RuntimeException('Unbekannter Provider.');
                }
                $environment = strtolower(trim((string) ($_POST['environment'] ?? 'test')));
                if (!in_array($environment, ['test', 'live'], true)) {
                    $environment = 'test';
                }
                CashTseAssignmentRepository::upsertForRegister([
                    'register_id' => $tseRegId,
                    'provider' => $provider,
                    'environment' => $environment,
                    'tss_id' => trim((string) ($_POST['tss_id'] ?? '')),
                    'client_id' => trim((string) ($_POST['client_id'] ?? '')),
                    'notes' => trim((string) ($_POST['notes'] ?? '')),
                    'is_active' => isset($_POST['is_active']) ? 1 : 0,
                ]);
                Flash::set('success', CashRegisterUiText::message('TSE-Zuordnung gespeichert.'));
                header('Location: ' . $back, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header('Location: ' . ($tseRegId > 0 ? $back : '/app?page=registerkasse-tse'), true, 302);
                exit;
            }
        }

        // POST: Kassenmeldung Steuerpflichtiger (K19a)
        if (
            $page === 'registerkasse-meldung'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['cash_ers_taxpayer_save'])
            && MenuRegistry::canAccess($user, 'registerkasse-meldung')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: /app?page=registerkasse-meldung', true, 302);
                exit;
            }
            try {
                if (!Database::isConfigured()) {
                    throw new RuntimeException('Datenbank nicht verbunden.');
                }
                CashErsTaxpayerRepository::save([
                    'tax_number' => (string) ($_POST['tax_number'] ?? ''),
                    'tax_office_number' => (string) ($_POST['tax_office_number'] ?? ''),
                    'notes' => (string) ($_POST['notes'] ?? ''),
                ], (int) ($user->id ?? 0));
                Flash::set('success', CashRegisterUiText::message('Steuerdaten für die Kassenmeldung gespeichert (noch nicht gesendet).'));
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: /app?page=registerkasse-meldung', true, 302);
            exit;
        }

        // POST: Kassenmeldung Meldefelder je Kasse (K19a)
        if (
            $page === 'registerkasse-meldung-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['cash_ers_client_save'])
            && MenuRegistry::canAccess($user, 'registerkasse-meldung-form')
        ) {
            $ersRegId = max(0, (int) ($_POST['register_id'] ?? $_GET['register_id'] ?? 0));
            $back = '/app?page=registerkasse-meldung-form&register_id=' . $ersRegId;
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . ($ersRegId > 0 ? $back : '/app?page=registerkasse-meldung'), true, 302);
                exit;
            }
            try {
                if (!Database::isConfigured()) {
                    throw new RuntimeException('Datenbank nicht verbunden.');
                }
                CashErsClientRepository::upsertForRegister([
                    'register_id' => $ersRegId,
                    'ers_type' => (string) ($_POST['ers_type'] ?? '1'),
                    'manufacturer' => (string) ($_POST['manufacturer'] ?? ''),
                    'model' => (string) ($_POST['model'] ?? ''),
                    'serial_number' => (string) ($_POST['serial_number'] ?? ''),
                    'software' => (string) ($_POST['software'] ?? ''),
                    'software_version' => (string) ($_POST['software_version'] ?? ''),
                    'date_acquisition' => (string) ($_POST['date_acquisition'] ?? ''),
                    'date_commissioning' => (string) ($_POST['date_commissioning'] ?? ''),
                    'date_tss_commissioning' => (string) ($_POST['date_tss_commissioning'] ?? ''),
                    'date_decommissioning' => (string) ($_POST['date_decommissioning'] ?? ''),
                    'decommissioning_reason' => (string) ($_POST['decommissioning_reason'] ?? ''),
                    'remarks' => (string) ($_POST['remarks'] ?? ''),
                    'notes' => (string) ($_POST['notes'] ?? ''),
                ], (int) ($user->id ?? 0));
                Flash::set('success', CashRegisterUiText::message('Meldefelder gespeichert (noch nicht gesendet).'));
                header('Location: ' . $back, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header('Location: ' . ($ersRegId > 0 ? $back : '/app?page=registerkasse-meldung'), true, 302);
                exit;
            }
        }

        // POST: Gutscheine
        if (
            ($page === 'gutscheine-form')
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'gutscheine-form')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: /app?page=gutscheine', true, 302);
                exit;
            }
            try {
                if (isset($_POST['gift_cancel'])) {
                    GiftVoucherRepository::cancel((int) ($_POST['gift_voucher_id'] ?? 0));
                    Flash::set('success', AccountingUiText::message('Gutschein storniert.'));
                    header('Location: /app?page=gutscheine', true, 302);
                    exit;
                }
                if (isset($_POST['gift_create'])) {
                    $newGiftId = GiftVoucherRepository::create([
                        'voucher_type' => GiftVoucherRepository::TYPE_SALE,
                        'amount' => $_POST['amount'] ?? 0,
                        'valid_until' => (string) ($_POST['valid_until'] ?? ''),
                        'title' => (string) ($_POST['title'] ?? ''),
                        'notes' => (string) ($_POST['notes'] ?? ''),
                        'contact_id' => (int) ($_POST['contact_id'] ?? 0),
                        'flyer_template_id' => (int) ($_POST['flyer_template_id'] ?? 0),
                    ], $user->id);
                    Flash::set('success', AccountingUiText::message('Gutschein ausgestellt.'));
                    header('Location: /app?page=gutscheine-form&action=view&id=' . $newGiftId, true, 302);
                    exit;
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header('Location: /app?page=gutscheine-form&action=new', true, 302);
                exit;
            }
        }

        // POST: Gutschein-Flyer-Vorlagen
        if (
            ($page === 'gutscheine-flyer-vorlagen')
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'gutscheine-flyer-vorlagen')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: /app?page=gutscheine-flyer-vorlagen', true, 302);
                exit;
            }
            try {
                if (isset($_POST['flyer_template_save'])) {
                    $editId = (int) ($_POST['id'] ?? 0);
                    $savedId = FlyerService::saveGiftTemplate($_POST, $editId > 0 ? $editId : null);
                    Flash::set('success', SettingsUiText::message('Flyer-Vorlage gespeichert.'));
                    header('Location: /app?page=gutscheine-flyer-vorlagen&action=edit&id=' . $savedId, true, 302);
                    exit;
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                $backId = (int) ($_POST['id'] ?? 0);
                $back = $backId > 0
                    ? '/app?page=gutscheine-flyer-vorlagen&action=edit&id=' . $backId
                    : '/app?page=gutscheine-flyer-vorlagen&action=new';
                header('Location: ' . $back, true, 302);
                exit;
            }
        }

        // POST: Reklamation
        if (
            ($page === 'reklamation-form')
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'reklamation-form')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: /app?page=reklamation', true, 302);
                exit;
            }
            $editComplaintId = (int) ($_POST['complaint_id'] ?? 0);
            try {
                if (isset($_POST['complaint_rework'])) {
                    $rework = ComplaintReworkService::createFromComplaint($editComplaintId, $user->id);
                    Flash::set(
                        'success',
                        WarehouseUiText::message(
                            !empty($rework['created'])
                                ? 'Kostenlose Nachbesserung angelegt.'
                                : 'Die Nachbesserung ist schon angelegt.'
                        )
                    );
                    header('Location: /app?page=reklamation-form&action=edit&id=' . $editComplaintId, true, 302);
                    exit;
                }
                if (isset($_POST['complaint_apology'])) {
                    $giftId = ComplaintRepository::issueApologyVoucher(
                        $editComplaintId,
                        (float) str_replace(',', '.', (string) ($_POST['apology_amount'] ?? 0)),
                        $user->id
                    );
                    Flash::set('success', WarehouseUiText::message('Entschuldigungs-Gutschein ausgestellt.'));
                    header('Location: /app?page=gutscheine-form&action=view&id=' . $giftId, true, 302);
                    exit;
                }
                if (isset($_POST['complaint_delete_attachment'])) {
                    $attId = (int) ($_POST['complaint_delete_attachment'] ?? 0);
                    $att = ComplaintFileStorage::find($attId);
                    if ($att === null || (int) ($att['complaint_id'] ?? 0) !== $editComplaintId) {
                        throw new InvalidArgumentException('Anhang nicht gefunden.');
                    }
                    ComplaintFileStorage::delete($attId);
                    ComplaintRepository::addEvent($editComplaintId, 'file', 'Anhang gelöscht: ' . (string) ($att['original_name'] ?? ''), $user->id);
                    Flash::set('success', WarehouseUiText::message('Anhang gelöscht.'));
                    header('Location: /app?page=reklamation-form&action=edit&id=' . $editComplaintId, true, 302);
                    exit;
                }
                if (isset($_POST['complaint_save'])) {
                    $savedId = ComplaintRepository::save($_POST, $editComplaintId > 0 ? $editComplaintId : null, $user->id);
                    $uploadCount = 0;
                    if (!empty($_FILES['complaint_files'])) {
                        $uploadCount = ComplaintFileStorage::storeUploads(
                            $savedId,
                            is_array($_FILES['complaint_files']) ? $_FILES['complaint_files'] : [],
                            $user->id
                        );
                    }
                    if ($uploadCount > 0) {
                        ComplaintRepository::addEvent(
                            $savedId,
                            'file',
                            $uploadCount === 1 ? '1 Datei hochgeladen' : $uploadCount . ' Dateien hochgeladen',
                            $user->id
                        );
                    }
                    Flash::set(
                        'success',
                        WarehouseUiText::message($uploadCount > 0
                            ? 'Reklamation gespeichert (' . $uploadCount . ' Datei' . ($uploadCount === 1 ? '' : 'en') . ').'
                            : 'Reklamation gespeichert.'));
                    header('Location: /app?page=reklamation-form&action=edit&id=' . $savedId, true, 302);
                    exit;
                }
            } catch (Throwable $e) {
                Flash::set('error', WarehouseUiText::message($e->getMessage()));
                $redir = $editComplaintId > 0
                    ? '/app?page=reklamation-form&action=edit&id=' . $editComplaintId
                    : '/app?page=reklamation-form&action=new';
                header('Location: ' . $redir, true, 302);
                exit;
            }
        }

        // POST: Rezeptur Kostensätze (R2)
        if (
            $page === 'rezeptur-maschinen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['recipe_cost_rates_save'])
            && MenuRegistry::canAccess($user, 'rezeptur-maschinen')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    RecipeCostSettings::saveFromPost($_POST);
                    Flash::set('success', WarehouseUiText::message('Kostensätze gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', WarehouseUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=rezeptur-maschinen', true, 302);
            exit;
        }

        // POST: Maschinen-Gemeinkosten (E1e) — gleicher Gate wie Kostensätze; keine FiBu-Buchung
        if (
            $page === 'rezeptur-maschinen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['machine_overhead_save'])
            && MenuRegistry::canAccess($user, 'rezeptur-maschinen')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    MachineOverheadSettings::saveFromPost($_POST);
                    Flash::set('success', WarehouseUiText::message('Gemeinkosten-Einstellungen gespeichert (nur Kalkulationsvorschlag).'));
                } catch (Throwable $e) {
                    Flash::set('error', WarehouseUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=rezeptur-maschinen#dg-machine-overhead', true, 302);
            exit;
        }

        // POST: Maschinen-Kapazitätsprofil (M1a)
        if (
            $page === 'rezeptur-maschinen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (isset($_POST['machine_capacity_save']) || isset($_POST['machine_capacity_deactivate']))
            && MenuRegistry::canAccess($user, 'rezeptur-maschinen')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    if (isset($_POST['machine_capacity_deactivate'])) {
                        MachinePlanningRepository::deactivateCapacityProfile((int) ($_POST['capacity_profile_id'] ?? 0));
                        Flash::set('success', WarehouseUiText::message('Kapazitätsprofil deaktiviert.'));
                    } else {
                        MachinePlanningRepository::createCapacityProfile($_POST);
                        Flash::set('success', WarehouseUiText::message('Kapazitätsprofil gespeichert.'));
                    }
                } catch (Throwable $e) {
                    Flash::set('error', WarehouseUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=rezeptur-maschinen#capacity', true, 302);
            exit;
        }

        // POST: Maschinen-Wartungsplan (M2a)
        if (
            $page === 'rezeptur-maschinen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (isset($_POST['machine_maintenance_plan_save']) || isset($_POST['machine_maintenance_plan_deactivate']))
            && MenuRegistry::canAccess($user, 'rezeptur-maschinen')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    if (isset($_POST['machine_maintenance_plan_deactivate'])) {
                        MachinePlanningRepository::deactivateMaintenancePlan((int) ($_POST['maintenance_plan_id'] ?? 0));
                        Flash::set('success', WarehouseUiText::message('Wartungsplan deaktiviert.'));
                    } else {
                        $data = $_POST;
                        $helperLines = array_values(array_filter(array_map(
                            static fn (string $line): string => trim($line),
                            preg_split('/\R/u', (string) ($_POST['helper_materials_text'] ?? '')) ?: []
                        )));
                        $data['helper_materials_json'] = $helperLines === [] ? null : $helperLines;
                        $data['is_active'] = 1;
                        MachinePlanningRepository::createMaintenancePlan($data);
                        Flash::set('success', WarehouseUiText::message('Wartungsplan gespeichert.'));
                    }
                } catch (Throwable $e) {
                    Flash::set('error', WarehouseUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=rezeptur-maschinen#maintenance', true, 302);
            exit;
        }

        // POST: Maschinen-Wartungsprotokoll (M2b)
        if (
            $page === 'rezeptur-maschinen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['machine_maintenance_log_save'])
            && MenuRegistry::canAccess($user, 'rezeptur-maschinen')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    MachinePlanningRepository::createMaintenanceLog($_POST);
                    Flash::set('success', WarehouseUiText::message('Wartung protokolliert.'));
                } catch (Throwable $e) {
                    Flash::set('error', WarehouseUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=rezeptur-maschinen#maintenance-log', true, 302);
            exit;
        }

        // POST: Maschinen-Belegungsfenster (M3b)
        if (
            $page === 'rezeptur-maschinen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['machine_booking_save'])
                || isset($_POST['machine_booking_cancel'])
                || isset($_POST['machine_booking_status'])
            )
            && MenuRegistry::canAccess($user, 'rezeptur-maschinen')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    $bookingWindowId = (int) ($_POST['booking_window_id'] ?? 0);
                    if (isset($_POST['machine_booking_cancel'])) {
                        MachinePlanningRepository::cancelBookingWindow($bookingWindowId);
                        Flash::set('success', WarehouseUiText::message('Belegungsfenster storniert.'));
                    } elseif (isset($_POST['machine_booking_status'])) {
                        MachinePlanningRepository::setBookingWindowStatus(
                            $bookingWindowId,
                            (string) ($_POST['booking_status'] ?? '')
                        );
                        Flash::set('success', WarehouseUiText::message('Status aktualisiert.'));
                    } else {
                        $bookingConflicts = MachinePlanningRepository::listBookingConflicts(
                            (int) ($_POST['work_center_id'] ?? 0),
                            (string) ($_POST['starts_at'] ?? ''),
                            (string) ($_POST['ends_at'] ?? ''),
                            $bookingWindowId > 0 ? $bookingWindowId : null
                        );
                        if ($bookingWindowId > 0) {
                            MachinePlanningRepository::updateBookingWindow($bookingWindowId, $_POST);
                            Flash::set(
                                $bookingConflicts !== [] ? 'warning' : 'success',
                                WarehouseUiText::message($bookingConflicts !== []
                                    ? 'Belegungsfenster aktualisiert, aber es gibt ' . count($bookingConflicts) . ' Überschneidung(en) für diese Maschine.'
                                    : 'Belegungsfenster aktualisiert.'));
                        } else {
                            MachinePlanningRepository::createBookingWindow($_POST);
                            Flash::set(
                                $bookingConflicts !== [] ? 'warning' : 'success',
                                WarehouseUiText::message($bookingConflicts !== []
                                    ? 'Belegungsfenster gespeichert, aber es gibt ' . count($bookingConflicts) . ' Überschneidung(en) für diese Maschine.'
                                    : 'Belegungsfenster gespeichert.'));
                        }
                    }
                } catch (Throwable $e) {
                    Flash::set('error', WarehouseUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=rezeptur-maschinen#booking', true, 302);
            exit;
        }

        // POST: Fließlinie speichern / Stationen / Puffer (FL7a)
        if (
            $page === 'rezeptur-fliesslinien'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['production_line_save'])
                || isset($_POST['production_line_stations_save'])
                || isset($_POST['production_line_buffers_save'])
            )
            && MenuRegistry::canAccess($user, 'rezeptur-fliesslinien')
        ) {
            $lineIdPost = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=rezeptur-fliesslinien' . ($lineIdPost > 0 ? '&id=' . $lineIdPost : ''), true, 302);
                exit;
            }
            try {
                ProductionLineStore::ensureReady();
                if (isset($_POST['production_line_save'])) {
                    $savedId = ProductionLineStore::saveLine([
                        'name' => (string) ($_POST['name'] ?? ''),
                        'code' => (string) ($_POST['code'] ?? ''),
                        'notes' => (string) ($_POST['notes'] ?? ''),
                        'is_active' => !empty($_POST['is_active']) || $lineIdPost <= 0,
                        'recipe_id' => $_POST['recipe_id'] ?? null,
                    ], $lineIdPost > 0 ? $lineIdPost : null);
                    Flash::set('success', WarehouseUiText::message('Linie gespeichert.'));
                    header('Location: /app?page=rezeptur-fliesslinien&id=' . $savedId, true, 302);
                    exit;
                }
                if (isset($_POST['production_line_stations_save'])) {
                    if ($lineIdPost <= 0) {
                        throw new InvalidArgumentException('Linie fehlt.');
                    }
                    $wcIds = $_POST['work_center_id'] ?? [];
                    $labels = $_POST['station_label'] ?? [];
                    if (!is_array($wcIds)) {
                        $wcIds = [];
                    }
                    if (!is_array($labels)) {
                        $labels = [];
                    }
                    $stationPayload = [];
                    foreach ($wcIds as $i => $wcRaw) {
                        $wc = (int) $wcRaw;
                        if ($wc <= 0) {
                            continue;
                        }
                        $stationPayload[] = [
                            'work_center_id' => $wc,
                            'label' => (string) ($labels[$i] ?? ''),
                        ];
                    }
                    ProductionLineStore::saveStations($lineIdPost, $stationPayload);
                    Flash::set('success', WarehouseUiText::message('Stationen gespeichert.'));
                    header('Location: /app?page=rezeptur-fliesslinien&id=' . $lineIdPost, true, 302);
                    exit;
                }
                if (isset($_POST['production_line_buffers_save'])) {
                    if ($lineIdPost <= 0) {
                        throw new InvalidArgumentException('Linie fehlt.');
                    }
                    $orders = $_POST['after_station_order'] ?? [];
                    $caps = $_POST['capacity_qty'] ?? [];
                    $mins = $_POST['min_qty'] ?? [];
                    $curs = $_POST['current_qty'] ?? [];
                    $units = $_POST['unit'] ?? [];
                    if (!is_array($orders)) {
                        $orders = [];
                    }
                    $bufPayload = [];
                    foreach ($orders as $i => $ordRaw) {
                        $bufPayload[] = [
                            'after_station_order' => (int) $ordRaw,
                            'capacity_qty' => (string) ($caps[$i] ?? '0'),
                            'min_qty' => (string) ($mins[$i] ?? '0'),
                            'current_qty' => (string) ($curs[$i] ?? '0'),
                            'unit' => (string) ($units[$i] ?? 'Stk'),
                        ];
                    }
                    ProductionLineStore::saveBuffers($lineIdPost, $bufPayload);
                    Flash::set('success', WarehouseUiText::message('Puffer gespeichert.'));
                    header('Location: /app?page=rezeptur-fliesslinien&id=' . $lineIdPost, true, 302);
                    exit;
                }
            } catch (Throwable $e) {
                Flash::set('error', WarehouseUiText::message($e->getMessage()));
                header('Location: /app?page=rezeptur-fliesslinien' . ($lineIdPost > 0 ? '&id=' . $lineIdPost : ''), true, 302);
                exit;
            }
        }

        // POST: Work Center speichern/löschen (R2)
        if (
            $page === 'rezeptur-maschine-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (isset($_POST['work_center_save']) || isset($_POST['work_center_delete']))
            && MenuRegistry::canAccess($user, 'rezeptur-maschine-form')
        ) {
            $editWcId = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=rezeptur-maschinen', true, 302);
                exit;
            }
            try {
                WorkCenterRepository::ensureReady();
                if (isset($_POST['work_center_delete']) && $editWcId > 0) {
                    WorkCenterRepository::delete($editWcId);
                    Flash::set('success', WarehouseUiText::message('Maschine / Arbeitsplatz gelöscht.'));
                    header('Location: /app?page=rezeptur-maschinen', true, 302);
                    exit;
                }
                $newWcId = WorkCenterRepository::save($_POST, $editWcId > 0 ? $editWcId : null);
                Flash::set('success', WarehouseUiText::message('Maschine / Arbeitsplatz gespeichert.'));
                header('Location: /app?page=rezeptur-maschine-form&action=edit&id=' . $newWcId, true, 302);
                exit;
            } catch (Throwable $e) {
                $formError = $e->getMessage();
                $workCenterId = $editWcId > 0 ? $editWcId : null;
                $workCenterForm = [
                    'name' => (string) ($_POST['name'] ?? ''),
                    'purchase_price' => (string) ($_POST['purchase_price'] ?? '0'),
                    'life_hours' => (string) ($_POST['life_hours'] ?? '1'),
                    'kw' => (string) ($_POST['kw'] ?? '0'),
                    'space_m2' => (string) ($_POST['space_m2'] ?? '0'),
                    'operators' => (string) ($_POST['operators'] ?? '1'),
                    'is_active' => !empty($_POST['is_active']),
                    'notes' => (string) ($_POST['notes'] ?? ''),
                ];
            }
        }

        // POST: Maschinenwissen speichern/deaktivieren (E2c) — gleicher Gate wie Work-Center-CRUD
        if (
            $page === 'rezeptur-maschine-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (isset($_POST['machine_knowledge_save']) || isset($_POST['machine_knowledge_deactivate']))
            && MenuRegistry::canAccess($user, 'rezeptur-maschine-form')
        ) {
            $knowledgeWcId = (int) ($_POST['work_center_id'] ?? $_POST['id'] ?? 0);
            $knowledgeRedirect = $knowledgeWcId > 0
                ? '/app?page=rezeptur-maschine-form&action=edit&id=' . $knowledgeWcId . '#dg-machine-knowledge'
                : '/app?page=rezeptur-maschinen';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', WarehouseUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $knowledgeRedirect, true, 302);
                exit;
            }
            try {
                if (isset($_POST['machine_knowledge_deactivate'])) {
                    MachineKnowledgeRepository::deactivate((int) ($_POST['machine_knowledge_id'] ?? 0));
                    Flash::set('success', WarehouseUiText::message('Wissenseintrag deaktiviert.'));
                } else {
                    $payload = $_POST;
                    if ($knowledgeWcId > 0) {
                        $payload['work_center_id'] = $knowledgeWcId;
                    }
                    MachineKnowledgeRepository::save($payload);
                    Flash::set('success', WarehouseUiText::message('Wissenseintrag gespeichert.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', WarehouseUiText::message($e->getMessage()));
            }
            header('Location: ' . $knowledgeRedirect, true, 302);
            exit;
        }

        // POST: Einstellungen Kalender-E-Mail-Vorlagen
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (isset($_POST['notification_templates_save']) || isset($_POST['calendar_notifications_save']))
        ) {
            $redirect = SettingsRegistry::tabUrl('benachrichtigungen');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    NotificationTemplateSettings::saveAllTemplatesFromPost($_POST);
                    CalendarNotificationSettings::saveFromPost($_POST);
                    EmailLayoutSettings::saveFromPost($_POST);
                    Flash::set('success', SettingsUiText::message('E-Mail-Einstellungen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Nummernkreise
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['number_ranges_save'])
        ) {
            $type = (string) ($_POST['number_range_type'] ?? 'invoice');
            if (!NumberRangeSettings::isValidType($type)) {
                $type = 'invoice';
            }
            $redirect = SettingsRegistry::tabUrl('nummernkreise') . '&ntype=' . rawurlencode($type);
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    NumberRangeSettings::saveFromPost($type, $_POST);
                    Flash::set('success', SettingsUiText::message('Nummernkreis gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Datum und Uhrzeit
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['date_display_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('datum-uhrzeit');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    DateDisplaySettings::save($_POST);
                    Flash::set('success', SettingsUiText::message('Datum und Uhrzeit gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen CRM-Farbschema
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['crm_theme_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('crm-darstellung');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    CrmThemeSettings::save($_POST);
                    Flash::set('success', SettingsUiText::message('Software Design gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Kalender-Einbindung (Online-Buchung)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['calendar_embed_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('kalender-einbindung');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    CalendarEmbedSettings::save($_POST);
                    Flash::set('success', SettingsUiText::message('Online-Terminbuchung gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Kalender-Darstellung
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['calendar_appearance_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('kalender-darstellung');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    CalendarAppearanceSettings::save($_POST);
                    Flash::set('success', SettingsUiText::message('Kalender Design gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen Arbeitszeiten (Terminkalender)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (isset($_POST['working_hours_save']) || isset($_POST['working_hours_delete']))
        ) {
            $redirect = SettingsRegistry::tabUrl('arbeitszeiten');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    if (isset($_POST['working_hours_delete'])) {
                        CalendarWorkingHoursRepository::delete((int) ($_POST['working_hours_id'] ?? 0));
                        Flash::set('success', SettingsUiText::message('Arbeitszeit gelöscht.'));
                    } else {
                        CalendarWorkingHoursRepository::save($_POST);
                        Flash::set('success', SettingsUiText::message('Arbeitszeit gespeichert.'));
                    }
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Artikel & Leistungen
        if (
            $page === 'artikel-leistungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && DepartmentAccess::userCanManageArticleCatalog($user)
            && (
                isset($_POST['articles_save'])
                || isset($_POST['articles_delete'])
                || isset($_POST['articles_import'])
                || isset($_POST['articles_standard_import'])
                || isset($_POST['articles_standard_apply'])
                || isset($_POST['articles_standard_close'])
                || isset($_POST['articles_standard_discard'])
                || isset($_POST['article_property_group_activate'])
                || isset($_POST['article_property_group_deactivate'])
                || isset($_POST['purchase_list_ignore'])
                || isset($_POST['purchase_list_restore'])
                || isset($_POST['purchase_list_ordered'])
                || isset($_POST['purchase_list_amazon_order'])
                || isset($_POST['purchase_list_done'])
                || isset($_POST['purchase_list_qty'])
                || isset($_POST['purchase_list_manual_order'])
                || isset($_POST['purchase_list_rebuild'])
            )
        ) {
            $redirect = '/app?page=artikel-leistungen';
            $groupAnchor = '#dg-article-property-groups';
            $listKind = trim((string) ($_POST['list_kind'] ?? ''));
            if ($listKind === CalendarArticleCatalog::KIND_PRODUCT || $listKind === CalendarArticleCatalog::KIND_SERVICE) {
                $redirect .= '&kind=' . rawurlencode($listKind);
            }
            $listView = trim((string) ($_POST['list'] ?? $_GET['list'] ?? ''));
            if ($listView === 'purchase' || $listView === 'ignored' || $listView === 'ordered') {
                $redirect .= '&list=' . rawurlencode($listView);
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', WarehouseUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    if (isset($_POST['article_property_group_activate']) || isset($_POST['article_property_group_deactivate'])) {
                        $groupId = (int) ($_POST['group_id'] ?? 0);
                        $active = isset($_POST['article_property_group_activate']);
                        ArticlePropertyRepository::setGroupActive($groupId, $active);
                        Flash::set(
                            'success',
                            WarehouseUiText::message($active ? 'Gruppe aktiviert.' : 'Gruppe deaktiviert.'));
                        $redirect .= $groupAnchor;
                    } elseif (isset($_POST['purchase_list_rebuild'])) {
                        $n = PurchaseListService::rebuildFromStock();
                        Flash::set('success', WarehouseUiText::message('Einkaufsliste aktualisiert (' . $n . ' Einträge).'));
                        $redirect = '/app?page=artikel-leistungen&list=purchase';
                    } elseif (isset($_POST['purchase_list_ignore'])) {
                        PurchaseListService::ignore((int) ($_POST['purchase_list_id'] ?? 0), $user->id);
                        Flash::set('success', WarehouseUiText::message('Eintrag ignoriert.'));
                        $redirect = '/app?page=artikel-leistungen&list=purchase';
                    } elseif (isset($_POST['purchase_list_restore'])) {
                        PurchaseListService::restore((int) ($_POST['purchase_list_id'] ?? 0));
                        Flash::set('success', WarehouseUiText::message('Eintrag wieder aktiv.'));
                        $redirect = '/app?page=artikel-leistungen&list=ignored';
                    } elseif (isset($_POST['purchase_list_qty'])) {
                        $qty = PurchaseListService::parseQtyInput($_POST['suggested_qty'] ?? '');
                        if ($qty === null) {
                            Flash::set('error', WarehouseUiText::message('Bitte eine gültige Menge eingeben (größer 0).'));
                        } elseif (PurchaseListService::updateQty((int) ($_POST['purchase_list_id'] ?? 0), $qty)) {
                            Flash::set('success', WarehouseUiText::message('Nachbestellte Menge aktualisiert.'));
                        } else {
                            Flash::set('error', WarehouseUiText::message('Menge konnte nicht gespeichert werden.'));
                        }
                        $redirect = '/app?page=artikel-leistungen&list=ordered';
                    } elseif (isset($_POST['purchase_list_manual_order'])) {
                        $articleId = (int) ($_POST['manual_order_article_id'] ?? 0);
                        $qty = PurchaseListService::parseQtyInput($_POST['manual_order_qty'] ?? '');
                        $note = trim((string) ($_POST['manual_order_note'] ?? ''));
                        if ($articleId < 1) {
                            Flash::set('error', WarehouseUiText::message('Bitte einen Artikel wählen.'));
                        } elseif ($qty === null) {
                            Flash::set('error', WarehouseUiText::message('Bitte eine gültige Bestellmenge eingeben (größer 0).'));
                        } elseif (PurchaseListService::registerManualOrder($articleId, $qty, $note)) {
                            Flash::set('success', WarehouseUiText::message('Nachbestellung eingetragen — erscheint unter „Nachbestellt“ und im Bestand.'));
                        } else {
                            Flash::set('error', WarehouseUiText::message('Nachbestellung konnte nicht gespeichert werden (Artikel mit Lagerführung nötig).'));
                        }
                        $redirect = '/app?page=artikel-leistungen&list=ordered';
                    } elseif (isset($_POST['purchase_list_ordered'])) {
                        $orderedQty = PurchaseListService::parseQtyInput($_POST['suggested_qty'] ?? '');
                        $orderUrl = PurchaseListService::markOrdered(
                            (int) ($_POST['purchase_list_id'] ?? 0),
                            $orderedQty
                        );
                        $redirect = '/app?page=artikel-leistungen&list=ordered';
                        if ($orderUrl !== '' && preg_match('#^https?://#i', $orderUrl)) {
                            Flash::set('success', WarehouseUiText::message('Als bestellt markiert — Shop wird geöffnet. Menge ggf. unter „Nachbestellt“ korrigieren.'));
                            $redirect .= '&open_order_url=' . rawurlencode($orderUrl);
                        } else {
                            Flash::set(
                                'success',
                                WarehouseUiText::message('Als bestellt markiert. Menge ggf. unter „Nachbestellt“ korrigieren.'));
                        }
                    } elseif (isset($_POST['purchase_list_amazon_order'])) {
                        // Rechte/CSRF: gleicher Block-Gate wie purchase_list_* (userCanManageArticleCatalog + Csrf::verify oben).
                        $orderedQty = PurchaseListService::parseQtyInput($_POST['suggested_qty'] ?? '');
                        $amazonResult = AmazonBusinessOrderService::orderPurchaseListItem(
                            (int) ($_POST['purchase_list_id'] ?? 0),
                            $orderedQty
                        );
                        if (!empty($amazonResult['ok'])) {
                            $ref = trim((string) ($amazonResult['external_order_id'] ?? ''));
                            Flash::set(
                                'success',
                                WarehouseUiText::message((string) ($amazonResult['message'] ?? 'Bei Amazon Business bestellt.')
                                . ($ref !== '' ? ' Bestellnr.: ' . $ref : '')));
                            $redirect = '/app?page=artikel-leistungen&list=ordered';
                        } else {
                            Flash::set(
                                'error',
                                WarehouseUiText::message((string) ($amazonResult['message'] ?? 'Amazon-Bestellung fehlgeschlagen.')));
                            $redirect = '/app?page=artikel-leistungen&list=purchase';
                        }
                    } elseif (isset($_POST['purchase_list_done'])) {
                        PurchaseListService::markDone((int) ($_POST['purchase_list_id'] ?? 0));
                        Flash::set('success', WarehouseUiText::message('Als erledigt markiert (Wareneingang verbuchen nicht vergessen).'));
                        $fromList = trim((string) ($_POST['list'] ?? 'ordered'));
                        $redirect = '/app?page=artikel-leistungen&list='
                            . ($fromList === 'purchase' ? 'purchase' : 'ordered');
                    } elseif (isset($_POST['articles_delete'])) {
                        CalendarArticleRepository::delete((int) ($_POST['article_id'] ?? 0));
                        Flash::set('success', WarehouseUiText::message('Eintrag gelöscht.'));
                    } elseif (isset($_POST['articles_import'])) {
                        $result = CalendarArticleImporter::importUploadedFile(
                            $_FILES['import_file'] ?? [],
                            (int) ($_POST['import_area_id'] ?? 0)
                        );
                        Flash::set($result['errors'] === [] ? 'success' : 'warning', WarehouseUiText::message($result['message']));
                    } elseif (isset($_POST['articles_standard_import'])) {
                        $result = ArticleStandardImportService::importUploadedFile(
                            $_FILES['standard_import_file'] ?? [],
                            $user->id
                        );
                        Flash::set('success', WarehouseUiText::message($result['message']));
                        $redirect .= '#dg-article-standard-import';
                    } elseif (isset($_POST['articles_standard_apply'])) {
                        $applyIds = $_POST['standard_import_apply'] ?? [];
                        $choices = $_POST['standard_import_conflict'] ?? [];
                        $result = ArticleStandardImportService::applyConfirmed(
                            (int) ($_POST['standard_import_id'] ?? 0),
                            is_array($applyIds) ? $applyIds : [],
                            is_array($choices) ? $choices : [],
                            !empty($_POST['standard_import_confirm']),
                            $user->id
                        );
                        Flash::set('success', WarehouseUiText::message($result['message']));
                        $redirect .= '#dg-article-standard-import';
                    } elseif (isset($_POST['articles_standard_close'])) {
                        Flash::set('success', WarehouseUiText::message(ArticleStandardImportService::closeRun((int) ($_POST['standard_import_id'] ?? 0))));
                        $redirect .= '#dg-article-standard-import';
                    } elseif (isset($_POST['articles_standard_discard'])) {
                        Flash::set('success', WarehouseUiText::message(ArticleStandardImportService::discardRun((int) ($_POST['standard_import_id'] ?? 0))));
                        $redirect .= '#dg-article-standard-import';
                    } else {
                        CalendarArticleRepository::save($_POST);
                        Flash::set('success', WarehouseUiText::message('Eintrag gespeichert.'));
                    }
                } catch (Throwable $e) {
                    Flash::set('error', WarehouseUiText::message($e->getMessage()));
                    if (isset($_POST['articles_save'])) {
                        $editArticleId = (int) ($_POST['article_id'] ?? 0);
                        if ($editArticleId > 0) {
                            $redirect .= '&edit_article=' . $editArticleId;
                        } else {
                            $redirect .= '&focus=article_form';
                        }
                    }
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Lager (Korrektur, Inventur)
        if (
            $page === 'lager'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'lager')
            && RoleResolver::canEdit($user)
        ) {
            $redirect = '/app?page=lager';
            $view = trim((string) ($_POST['view'] ?? $_GET['view'] ?? 'overview'));
            if ($view !== '') {
                $redirect .= '&view=' . rawurlencode($view);
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', WarehouseUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    if (isset($_POST['stock_adjust'])) {
                        StockMovementService::manualAdjust(
                            (int) ($_POST['article_id'] ?? 0),
                            (float) str_replace(',', '.', (string) ($_POST['quantity_delta'] ?? '0')),
                            trim((string) ($_POST['adjust_note'] ?? '')),
                            $user->id,
                        );
                        Flash::set('success', WarehouseUiText::message('Lagerkorrektur gebucht.'));
                    } elseif (isset($_POST['inventory_start'])) {
                        $invId = StockInventoryService::start(
                            (string) ($_POST['inventory_date'] ?? date('Y-m-d')),
                            (string) ($_POST['inventory_note'] ?? ''),
                            $user->id,
                        );
                        Flash::set('success', WarehouseUiText::message('Inventur #' . $invId . ' gestartet.'));
                        $redirect = '/app?page=lager&view=inventur';
                    } elseif (isset($_POST['inventory_save'])) {
                        $invId = (int) ($_POST['inventory_id'] ?? 0);
                        $counted = is_array($_POST['counted'] ?? null) ? $_POST['counted'] : [];
                        StockInventoryService::saveCounts($invId, $counted);
                        Flash::set('success', WarehouseUiText::message('Zählung gespeichert.'));
                        $redirect = '/app?page=lager&view=inventur';
                    } elseif (isset($_POST['inventory_close'])) {
                        $invId = (int) ($_POST['inventory_id'] ?? 0);
                        $applied = StockInventoryService::close($invId, $user->id);
                        Flash::set('success', WarehouseUiText::message('Inventur abgeschlossen — ' . $applied . ' Differenz(en) gebucht.'));
                        $redirect = '/app?page=lager&view=inventur';
                    } elseif (isset($_POST['stock_receipt'])) {
                        $count = StockReceiptIssueService::receiptFromPost($_POST, $user->id);
                        Flash::set('success', WarehouseUiText::message($count . ' Position(en) als Wareneingang gebucht.'));
                        $redirect = '/app?page=lager&view=wareneingang';
                    } elseif (isset($_POST['stock_issue'])) {
                        $count = StockReceiptIssueService::issueFromPost($_POST, $user->id);
                        Flash::set('success', WarehouseUiText::message($count . ' Position(en) als Warenausgang gebucht.'));
                        $redirect = '/app?page=lager&view=warenausgang';
                    }
                } catch (Throwable $e) {
                    Flash::set('error', WarehouseUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Akademie
        if (
            $page === 'akademie'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'akademie')
        ) {
            $redirect = '/app?page=akademie';
            $view = trim((string) ($_POST['view'] ?? 'meine'));
            if ($view !== '') {
                $redirect .= '&view=' . rawurlencode($view);
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    if (isset($_POST['academy_accept_rules'])) {
                        if (empty($_POST['confirm_rules'])) {
                            throw new InvalidArgumentException('Bitte Schulungsregeln bestätigen.');
                        }
                        $courseId = (int) ($_POST['course_id'] ?? 0);
                        $course = AcademyRepository::findCourseById($courseId);
                        if ($course === null) {
                            throw new InvalidArgumentException('Kurs nicht gefunden.');
                        }
                        $assignment = AcademyRepository::ensureAssignment((int) $user->id, $courseId, (int) $user->id);
                        AcademyRepository::recordRulesAcceptance(
                            (int) $user->id,
                            $courseId,
                            (string) ($course['version'] ?? '1.0'),
                            (string) ($_SERVER['REMOTE_ADDR'] ?? '')
                        );
                        Flash::set('success', HrUiText::message('Schulungsregeln bestätigt.'));
                        $openModule = (int) ($_POST['open_module'] ?? 0);
                        if ($openModule > 0) {
                            $allowed = AcademyRepository::moduleIdsForCourse($courseId);
                            if (in_array($openModule, $allowed, true)) {
                                $redirect = '/app?page=akademie&view=modul&slug='
                                    . rawurlencode((string) $course['slug'])
                                    . '&module_id=' . $openModule;
                            } else {
                                $redirect = '/app?page=akademie&view=kurs&slug='
                                    . rawurlencode((string) $course['slug']);
                            }
                        } else {
                            $redirect = '/app?page=akademie&view=kurs&slug='
                                . rawurlencode((string) $course['slug']);
                        }
                    } elseif (isset($_POST['academy_enroll']) && RoleResolver::isAdmin($user)) {
                        $courseId = (int) ($_POST['course_id'] ?? 0);
                        AcademyRepository::ensureAssignment((int) $user->id, $courseId, (int) $user->id);
                        Flash::set('success', HrUiText::message('Kurs zu „Meine Schulungen“ hinzugefügt.'));
                    } elseif (isset($_POST['academy_upload_video']) && RoleResolver::isAdmin($user)) {
                        $moduleId = AcademyVideoService::saveFromUpload($_POST, $_FILES);
                        Flash::set('success', CommunicationUiText::message('Video in Bibliothek gespeichert.'));
                        $dept = trim((string) ($_POST['department_id'] ?? ''));
                        $redirect = '/app?page=akademie&view=admin&admin_tab=videos';
                        if ($dept !== '') {
                            $redirect .= '&department_id=' . rawurlencode($dept);
                        }
                        if ($moduleId > 0) {
                            $redirect .= '&video_id=' . $moduleId;
                        }
                    } elseif (isset($_POST['academy_save_course']) && RoleResolver::isAdmin($user)) {
                        $courseId = AcademyRepository::saveCourse($_POST);
                        $moduleIds = [];
                        if (!empty($_POST['module_ids']) && is_array($_POST['module_ids'])) {
                            $moduleIds = array_map('intval', $_POST['module_ids']);
                        }
                        AcademyRepository::saveCourseModules($courseId, $moduleIds);
                        Flash::set('success', HrUiText::message('Kurs gespeichert.'));
                        $redirect = '/app?page=akademie&view=admin&course_id=' . $courseId;
                    } elseif (isset($_POST['academy_delete_course']) && RoleResolver::isAdmin($user)) {
                        $courseId = (int) ($_POST['course_id'] ?? $_POST['id'] ?? 0);
                        AcademyRepository::deleteCourse($courseId);
                        Flash::set('success', HrUiText::message('Kurs gelöscht.'));
                        $redirect = '/app?page=akademie&view=admin&admin_tab=kurse';
                    } elseif (isset($_POST['academy_assign']) && RoleResolver::isAdmin($user)) {
                        AcademyRepository::assignUser(
                            (int) ($_POST['user_id'] ?? 0),
                            (int) ($_POST['course_id'] ?? 0),
                            (int) $user->id,
                            (string) ($_POST['access_mode'] ?? AcademyAccessMode::COMPARE)
                        );
                        Flash::set('success', HrUiText::message('Schulung zugewiesen.'));
                        $redirect = '/app?page=akademie&view=admin&course_id=' . (int) ($_POST['course_id'] ?? 0);
                    } elseif (isset($_POST['academy_set_gate']) && RoleResolver::isAdmin($user)) {
                        AcademyRepository::setGate(
                            (string) ($_POST['module_key'] ?? ''),
                            (int) ($_POST['course_id'] ?? 0),
                            !empty($_POST['gate_active'])
                        );
                        Flash::set('success', HrUiText::message('Modul-Sperre aktualisiert.'));
                        $redirect = '/app?page=akademie&view=admin&course_id=' . (int) ($_POST['course_id'] ?? 0);
                    } elseif (isset($_POST['academy_hr_approve']) && RoleResolver::isAdmin($user)) {
                        AcademyHrService::approve((int) ($_POST['assignment_id'] ?? 0), (int) $user->id, (string) ($_POST['review_note'] ?? ''));
                        Flash::set('success', HrUiText::message('Schulung freigegeben — E-Mail an Mitarbeiter gesendet (falls Mail konfiguriert).'));
                        $redirect = '/app?page=akademie&view=hr';
                    } elseif (isset($_POST['academy_hr_reject']) && RoleResolver::isAdmin($user)) {
                        AcademyHrService::reject((int) ($_POST['assignment_id'] ?? 0), (int) $user->id, (string) ($_POST['review_note'] ?? ''));
                        Flash::set('success', HrUiText::message('Schulung abgelehnt — E-Mail an Mitarbeiter gesendet (falls Mail konfiguriert).'));
                        $redirect = '/app?page=akademie&view=hr';
                    }
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // Legacy: alte Einstellungs-URL fÃ¼r Leistungen
        if (
            $page === 'einstellungen'
            && isset($_GET['tab'])
            && $_GET['tab'] === 'leistungen'
            && $_SERVER['REQUEST_METHOD'] === 'GET'
        ) {
            header('Location: /app?page=artikel-leistungen', true, 302);
            exit;
        }

        // POST: Einstellungen Leistungen (veraltet â€” weiterleiten)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && (isset($_POST['articles_save']) || isset($_POST['articles_delete']) || isset($_POST['articles_import']))
        ) {
            header('Location: /app?page=artikel-leistungen', true, 302);
            exit;
        }

        // GET: E-Mail-Archiv (.eml)
        if (
            $page === 'einstellungen'
            && RoleResolver::isAdmin($user)
            && isset($_GET['mail_archive'])
        ) {
            $mailId = (int) $_GET['mail_archive'];
            $row = MailLogRepository::findById($mailId);
            if ($row === null || ($row['status'] ?? '') !== 'sent' || empty($row['storage_path'])) {
                http_response_code(404);
                exit('Archiv nicht gefunden.');
            }
            $absolute = MailArchiveStorage::absolutePath((string) $row['storage_path']);
            if (!is_readable($absolute)) {
                http_response_code(404);
                exit('Datei nicht gefunden.');
            }
            $name = 'mail-' . $mailId . '.eml';
            header('Content-Type: message/rfc822');
            header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Content-Length: ' . (string) filesize($absolute));
            readfile($absolute);
            exit;
        }

        // POST: Vertragsvorlagen speichern / freigeben / Vorschau (HR V1–V4)
        if (
            ($page === 'hr-vertragsvorlage-form' || $page === 'hr-vertragsvorlagen')
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['contract_template_save'])
                || isset($_POST['contract_template_publish'])
                || isset($_POST['contract_template_preview'])
            )
            && MenuRegistry::canAccess($user, 'hr-vertragsvorlage-form')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=hr-vertragsvorlagen', true, 302);
                exit;
            }
            $tplId = (int) ($_POST['id'] ?? 0);
            if (isset($_POST['contract_template_preview'])) {
                try {
                    MigrationRunner::runPending();
                    ContractTemplateRepository::ensureSeeded((int) ($user->id ?? 0));
                    $pdf = ContractTemplatePreviewService::renderPdf($tplId, $_POST);
                    $safe = 'Vertragsvorlage-Vorschau-' . $tplId . '.pdf';
                    header('Content-Type: application/pdf');
                    header('Content-Disposition: inline; filename="' . $safe . '"');
                    header('Content-Length: ' . (string) strlen($pdf));
                    echo $pdf;
                    exit;
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                    header('Location: /app?page=hr-vertragsvorlage-form&id=' . $tplId, true, 302);
                    exit;
                }
            }
            if (!RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung.'));
                header('Location: /app?page=hr-vertragsvorlagen', true, 302);
                exit;
            }
            try {
                MigrationRunner::runPending();
                ContractTemplateRepository::ensureSeeded((int) ($user->id ?? 0));
                if (isset($_POST['contract_template_publish'])) {
                    $result = ContractTemplateRepository::publish($tplId, (int) ($user->id ?? 0));
                } else {
                    $result = ContractTemplateRepository::saveDraft($tplId, $_POST, (int) ($user->id ?? 0));
                }
                if (!empty($result['ok'])) {
                    Flash::set('success', (string) $result['message']);
                    header('Location: /app?page=hr-vertragsvorlage-form&id=' . (int) $result['id'], true, 302);
                    exit;
                }
                Flash::set('error', (string) ($result['message'] ?? 'Aktion fehlgeschlagen.'));
                header('Location: /app?page=hr-vertragsvorlage-form&id=' . $tplId, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header('Location: /app?page=hr-vertragsvorlage-form&id=' . $tplId, true, 302);
                exit;
            }
        }

        // POST: HR-Teams
        if (
            ($page === 'hr-team-form' || $page === 'hr-teams')
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'hr-team-form')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=hr-teams', true, 302);
                exit;
            }
            $editTeamId = (int) ($_POST['id'] ?? 0);
            $existingTeam = $editTeamId > 0 ? TeamRepository::findById($editTeamId) : null;
            $departmentIdPost = trim((string) ($_POST['department_id'] ?? ($existingTeam['department_id'] ?? '')));

            if (isset($_POST['team_delete'])) {
                if ($existingTeam === null || !TeamAccess::canManageTeam($user, $existingTeam)) {
                    Flash::set('error', HrUiText::message('Keine Berechtigung zum Löschen.'));
                    header('Location: /app?page=hr-teams', true, 302);
                    exit;
                }
                try {
                    TeamRepository::delete($editTeamId);
                    Flash::set('success', HrUiText::message('Team gelöscht.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=hr-teams', true, 302);
                exit;
            }

            if (isset($_POST['team_save'])) {
                if ($editTeamId > 0) {
                    if ($existingTeam === null || !TeamAccess::canManageTeam($user, $existingTeam)) {
                        Flash::set('error', HrUiText::message('Keine Berechtigung zum Bearbeiten.'));
                        header('Location: /app?page=hr-teams', true, 302);
                        exit;
                    }
                } elseif (!TeamAccess::canManageDepartment($user, $departmentIdPost)) {
                    Flash::set('error', HrUiText::message('Keine Berechtigung, Teams in dieser Abteilung anzulegen (Admin, HR oder Abteilungsleiter/Planner).'));
                    header('Location: /app?page=hr-team-form&action=new', true, 302);
                    exit;
                }
                try {
                    $saved = TeamRepository::save($_POST, $editTeamId > 0 ? $editTeamId : null, $user->id);
                    Flash::set('success', HrUiText::message('Team gespeichert. Mitglieder sind am Kontakt verknüpft.'));
                    header('Location: /app?page=hr-team-form&action=edit&id=' . (int) $saved['id'], true, 302);
                    exit;
                } catch (Throwable $e) {
                    Flash::set('error', 'Team nicht gespeichert: ' . $e->getMessage());
                    if ($editTeamId > 0) {
                        header('Location: /app?page=hr-team-form&action=edit&id=' . $editTeamId, true, 302);
                    } else {
                        header('Location: /app?page=hr-team-form&action=new', true, 302);
                    }
                    exit;
                }
            }
        }

        // POST: Recruiting Stellen
        if (
            $page === 'hr-stelle-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'hr-stelle-form')
            && isset($_POST['job_posting_save'])
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=hr-stellen', true, 302);
                exit;
            }
            $editJobId = (int) ($_POST['id'] ?? 0);
            try {
                $savedId = JobPostingRepository::save($_POST, $editJobId > 0 ? $editJobId : null, $user->id);
                $flashMsg = 'Stelle gespeichert.';
                $wantXingNow = !empty($_POST['xing_publish_now']);
                $wantLinkedInNow = !empty($_POST['linkedin_publish_now']);
                $cfgXing = XingRecruitingSettings::config();
                $cfgLi = LinkedInRecruitingSettings::config();
                $rowAfter = JobPostingRepository::find($savedId);
                $xingQueued = is_array($rowAfter)
                    && !empty($rowAfter['export_xing'])
                    && (string) ($rowAfter['xing_publish_status'] ?? '') === JobPostingRepository::PUBLISH_QUEUED;
                $liQueued = is_array($rowAfter)
                    && !empty($rowAfter['export_linkedin'])
                    && (string) ($rowAfter['linkedin_publish_status'] ?? '') === JobPostingRepository::PUBLISH_QUEUED;
                $publishFailed = false;
                if ($wantXingNow || ($xingQueued && !empty($cfgXing['auto_publish_queued']))) {
                    $pub = XingRecruitingPublishService::publishJob($savedId, $user->id);
                    $flashMsg .= ' ' . $pub['message'];
                    if (!$pub['ok']) {
                        $publishFailed = true;
                    }
                }
                if ($wantLinkedInNow || ($liQueued && !empty($cfgLi['auto_publish_queued']))) {
                    $pubLi = LinkedInRecruitingPublishService::publishJob($savedId, $user->id);
                    $flashMsg .= ' ' . $pubLi['message'];
                    if (!$pubLi['ok']) {
                        $publishFailed = true;
                    }
                }
                if ($publishFailed) {
                    Flash::set('error', $flashMsg);
                    header('Location: /app?page=hr-stelle-form&action=edit&id=' . $savedId, true, 302);
                    exit;
                }
                Flash::set('success', $flashMsg);
                header('Location: /app?page=hr-stelle-form&action=edit&id=' . $savedId, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header(
                    'Location: ' . ($editJobId > 0
                        ? '/app?page=hr-stelle-form&action=edit&id=' . $editJobId
                        : '/app?page=hr-stelle-form&action=new'),
                    true,
                    302
                );
                exit;
            }
        }

        // POST: Recruiting Bewerbung
        if (
            $page === 'hr-bewerber-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'hr-bewerber-form')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=hr-bewerber', true, 302);
                exit;
            }
            $editAppId = (int) ($_POST['id'] ?? 0);
            if (isset($_POST['recruiting_file_delete']) && $editAppId > 0) {
                try {
                    RecruitingFileStorage::delete((int) $_POST['recruiting_file_delete'], $user->id);
                    Flash::set('success', HrUiText::message('Datei gelöscht.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=hr-bewerber-form&action=edit&id=' . $editAppId, true, 302);
                exit;
            }
            if (isset($_POST['job_application_save'])) {
                try {
                    $savedId = JobApplicationRepository::save($_POST, $editAppId > 0 ? $editAppId : null, $user->id);
                    $uploadField = isset($_FILES['recruiting_files']) && is_array($_FILES['recruiting_files'])
                        ? $_FILES['recruiting_files']
                        : [];
                    if ($uploadField !== []) {
                        RecruitingFileStorage::storeUploads(
                            $savedId,
                            $uploadField,
                            $user->id,
                            (string) ($_POST['file_kind'] ?? RecruitingFileStorage::KIND_OTHER)
                        );
                    }
                    $flashMsg = 'Bewerbung gespeichert.';
                    $savedRow = JobApplicationRepository::find($savedId);
                    if (
                        is_array($savedRow)
                        && (string) ($savedRow['status'] ?? '') === JobApplicationRepository::STATUS_HIRED
                        && (int) ($savedRow['applicant_contact_id'] ?? 0) > 0
                    ) {
                        $cid = (int) $savedRow['applicant_contact_id'];
                        $flashMsg = 'Bewerbung gespeichert. Mitarbeiter-Kontakt #' . $cid . ' verknüpft.';
                    }
                    Flash::set('success', $flashMsg);
                    header('Location: /app?page=hr-bewerber-form&action=edit&id=' . $savedId, true, 302);
                    exit;
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                    header(
                        'Location: ' . ($editAppId > 0
                            ? '/app?page=hr-bewerber-form&action=edit&id=' . $editAppId
                            : '/app?page=hr-bewerber-form&action=new'),
                        true,
                        302
                    );
                    exit;
                }
            }
        }

        // POST: Videos (Upload / Publish / Edit / Delete)
        if (
            ($page === 'videos' || $page === 'videos-form')
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'videos')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
                header('Location: /app?page=videos', true, 302);
                exit;
            }
            MigrationRunner::runPending();
            if (isset($_POST['video_asset_upload'])) {
                try {
                    $meta = VideoAssetStorage::storeUpload($_FILES['video_file'] ?? []);
                    $id = VideoAssetRepository::create($meta, $user->id);
                    Flash::set('success', CommunicationUiText::message('Video hochgeladen.'));
                    header('Location: /app?page=videos-form&id=' . $id, true, 302);
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                    header('Location: /app?page=videos', true, 302);
                }
                exit;
            }
            $assetId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
            if (isset($_POST['video_asset_delete']) && $assetId > 0) {
                try {
                    VideoAssetRepository::delete($assetId);
                    Flash::set('success', CommunicationUiText::message('Video lokal gelöscht.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos', true, 302);
                exit;
            }
            if (isset($_POST['video_youtube_publish']) && $assetId > 0) {
                try {
                    if (!OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_YOUTUBE)) {
                        throw new RuntimeException('YouTube ist nicht verbunden.');
                    }
                    $publishAt = trim((string) ($_POST['publishAt'] ?? ''));
                    if ($publishAt !== '') {
                        $publishAt = str_replace('T', ' ', $publishAt);
                    }
                    $jobId = PublishJobRepository::create($assetId, PublishJobRepository::PLATFORM_YOUTUBE, [
                        'title' => trim((string) ($_POST['title'] ?? '')),
                        'description' => (string) ($_POST['description'] ?? ''),
                        'privacy' => (string) ($_POST['privacy'] ?? 'private'),
                        'publishAt' => $publishAt,
                        'tags' => (string) ($_POST['tags'] ?? ''),
                        'categoryId' => '22',
                    ], $user->id);
                    // Sofort ersten Chunk anstoßen
                    $step = YouTubeResumableUploadService::processJob($jobId);
                    Flash::set(
                        !empty($step['ok']) ? 'success' : 'error',
                        'Job #' . $jobId . ': ' . $step['message']
                    );
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId, true, 302);
                exit;
            }
            if (isset($_POST['video_youtube_update']) && $assetId > 0) {
                try {
                    YouTubeResumableUploadService::updatePublished((int) ($_POST['job_id'] ?? 0), $_POST);
                    Flash::set('success', CommunicationUiText::message('YouTube-Metadaten aktualisiert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId, true, 302);
                exit;
            }
            if (isset($_POST['video_youtube_delete']) && $assetId > 0) {
                try {
                    YouTubeResumableUploadService::deletePublished((int) ($_POST['job_id'] ?? 0));
                    Flash::set('success', CommunicationUiText::message('Video auf YouTube gelöscht.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId, true, 302);
                exit;
            }
            if (isset($_POST['video_linkedin_publish']) && $assetId > 0) {
                try {
                    if (!OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_LINKEDIN)) {
                        throw new RuntimeException('LinkedIn ist nicht verbunden.');
                    }
                    if (LinkedInPublishSettings::organizationUrn() === '') {
                        throw new RuntimeException('Organization-ID in den LinkedIn-Publish-Einstellungen setzen.');
                    }
                    $scheduled = trim((string) ($_POST['scheduled_at'] ?? ''));
                    if ($scheduled !== '') {
                        $scheduled = str_replace('T', ' ', $scheduled);
                    }
                    $title = trim((string) ($_POST['li_title'] ?? $_POST['title'] ?? ''));
                    $commentary = (string) ($_POST['li_commentary'] ?? $_POST['commentary'] ?? '');
                    $jobId = PublishJobRepository::create($assetId, PublishJobRepository::PLATFORM_LINKEDIN, [
                        'title' => $title,
                        'commentary' => $commentary,
                        'description' => $commentary,
                        'scheduled_at' => $scheduled,
                        'li_phase' => 'init',
                    ], $user->id);
                    $step = LinkedInResumableUploadService::processJob($jobId);
                    Flash::set(
                        !empty($step['ok']) ? 'success' : 'error',
                        'LinkedIn-Job #' . $jobId . ': ' . $step['message']
                    );
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId, true, 302);
                exit;
            }
            if (isset($_POST['video_linkedin_update']) && $assetId > 0) {
                try {
                    LinkedInResumableUploadService::updatePublished((int) ($_POST['job_id'] ?? 0), $_POST);
                    Flash::set('success', CommunicationUiText::message('LinkedIn-Beitrag aktualisiert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId, true, 302);
                exit;
            }
            if (isset($_POST['video_linkedin_delete']) && $assetId > 0) {
                try {
                    LinkedInResumableUploadService::deletePublished((int) ($_POST['job_id'] ?? 0));
                    Flash::set('success', CommunicationUiText::message('Beitrag auf LinkedIn gelöscht.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId, true, 302);
                exit;
            }
            if (isset($_POST['video_linkedin_comment_reply']) && $assetId > 0) {
                try {
                    LinkedInEngagementService::reply(
                        (int) ($_POST['job_id'] ?? 0),
                        (string) ($_POST['comment_text'] ?? '')
                    );
                    Flash::set('success', SettingsUiText::message('Kommentar als Unternehmensseite gesendet.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId . '#linkedin-engagement', true, 302);
                exit;
            }
            if (isset($_POST['video_instagram_publish']) && $assetId > 0) {
                try {
                    if (!OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_INSTAGRAM)) {
                        throw new RuntimeException('Instagram ist nicht verbunden.');
                    }
                    $scheduled = trim((string) ($_POST['ig_scheduled_at'] ?? ''));
                    if ($scheduled !== '') {
                        $scheduled = str_replace('T', ' ', $scheduled);
                    }
                    $title = trim((string) ($_POST['ig_title'] ?? $_POST['title'] ?? ''));
                    $caption = (string) ($_POST['ig_caption'] ?? $_POST['caption'] ?? '');
                    $shareToFeed = !empty($_POST['ig_share_to_feed']);
                    $jobId = PublishJobRepository::create($assetId, PublishJobRepository::PLATFORM_INSTAGRAM, [
                        'title' => $title !== '' ? $title : 'Reel',
                        'caption' => $caption,
                        'description' => $caption,
                        'scheduled_at' => $scheduled,
                        'share_to_feed' => $shareToFeed ? 1 : 0,
                        'ig_phase' => 'init',
                    ], $user->id);
                    $step = InstagramReelsPublishService::processJob($jobId);
                    Flash::set(
                        !empty($step['ok']) ? 'success' : 'error',
                        'Instagram-Job #' . $jobId . ': ' . $step['message']
                    );
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId, true, 302);
                exit;
            }
            if (isset($_POST['video_tiktok_publish']) && $assetId > 0) {
                try {
                    if (!OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_TIKTOK)) {
                        throw new RuntimeException('TikTok ist nicht verbunden.');
                    }
                    $scheduled = trim((string) ($_POST['tt_scheduled_at'] ?? ''));
                    if ($scheduled !== '') {
                        $scheduled = str_replace('T', ' ', $scheduled);
                    }
                    $title = trim((string) ($_POST['tt_title'] ?? $_POST['title'] ?? ''));
                    $caption = (string) ($_POST['tt_caption'] ?? $_POST['caption'] ?? $title);
                    $privacy = trim((string) ($_POST['tt_privacy_level'] ?? ''));
                    $jobId = PublishJobRepository::create($assetId, PublishJobRepository::PLATFORM_TIKTOK, [
                        'title' => $title !== '' ? $title : 'TikTok',
                        'caption' => $caption,
                        'description' => $caption,
                        'scheduled_at' => $scheduled,
                        'privacy_level' => $privacy,
                        'disable_duet' => !empty($_POST['tt_disable_duet']) ? 1 : 0,
                        'disable_stitch' => !empty($_POST['tt_disable_stitch']) ? 1 : 0,
                        'disable_comment' => !empty($_POST['tt_disable_comment']) ? 1 : 0,
                        'brand_content_toggle' => !empty($_POST['tt_brand_content']) ? 1 : 0,
                        'brand_organic_toggle' => !empty($_POST['tt_brand_organic']) ? 1 : 0,
                        'is_aigc' => !empty($_POST['tt_is_aigc']) ? 1 : 0,
                        'tt_phase' => 'init',
                    ], $user->id);
                    $step = TikTokPublishService::processJob($jobId);
                    Flash::set(
                        !empty($step['ok']) ? 'success' : 'error',
                        'TikTok-Job #' . $jobId . ': ' . $step['message']
                    );
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId, true, 302);
                exit;
            }
            if (isset($_POST['video_instagram_delete']) && $assetId > 0) {
                try {
                    InstagramReelsPublishService::deletePublished((int) ($_POST['job_id'] ?? 0));
                    Flash::set('success', CommunicationUiText::message('Beitrag auf Instagram gelöscht.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId, true, 302);
                exit;
            }
            if (isset($_POST['video_instagram_comment_reply']) && $assetId > 0) {
                try {
                    InstagramEngagementService::reply(
                        (int) ($_POST['job_id'] ?? 0),
                        (string) ($_POST['comment_text'] ?? '')
                    );
                    Flash::set('success', CommunicationUiText::message('Kommentar auf Instagram gesendet.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId . '#instagram-engagement', true, 302);
                exit;
            }
            if (isset($_POST['video_instagram_comment_delete']) && $assetId > 0) {
                try {
                    InstagramEngagementService::deleteComment(
                        (int) ($_POST['job_id'] ?? 0),
                        (string) ($_POST['comment_id'] ?? '')
                    );
                    Flash::set('success', SettingsUiText::message('Kommentar gelöscht.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId . '#instagram-engagement', true, 302);
                exit;
            }
            if (isset($_POST['video_instagram_comment_hide']) && $assetId > 0) {
                try {
                    InstagramEngagementService::hideComment(
                        (int) ($_POST['job_id'] ?? 0),
                        (string) ($_POST['comment_id'] ?? ''),
                        true
                    );
                    Flash::set('success', SettingsUiText::message('Kommentar ausgeblendet.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId . '#instagram-engagement', true, 302);
                exit;
            }
            if (isset($_POST['video_linkedin_comment_delete']) && $assetId > 0) {
                try {
                    LinkedInEngagementService::deleteComment(
                        (int) ($_POST['job_id'] ?? 0),
                        (string) ($_POST['comment_id'] ?? '')
                    );
                    Flash::set('success', SettingsUiText::message('Kommentar gelöscht.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
                header('Location: /app?page=videos-form&id=' . $assetId . '#linkedin-engagement', true, 302);
                exit;
            }
        }

        // POST: Einstellungen E-Mail / SMTP
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['mail_action'])
        ) {
            $redirect = SettingsRegistry::tabUrl('email');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                $mailAction = (string) $_POST['mail_action'];
                try {
                    if ($mailAction === 'test') {
                        $report = MailSettings::testConnectionReport($_POST);
                        SmtpTestReport::store($report);
                        if ($report['ok']) {
                            MailSettings::save($_POST);
                            $saved = MailSettings::saveSummary($_POST);
                            Flash::set(
                                'success',
                                'SMTP-Verbindung OK und gespeichert: '
                                . $saved['host'] . ':' . $saved['port'] . ' als ' . $saved['username']
                                . ($saved['password_saved'] ? ' (Passwort gespeichert).' : '.')
                            );
                        } else {
                            Flash::set('error', $report['summary']);
                        }
                    } elseif ($mailAction === 'send_test') {
                        $testTo = trim((string) ($_POST['mail_test_to'] ?? $_POST['test_recipient'] ?? ''));
                        MailService::sendTest($testTo, $user);
                        Flash::set('success', SettingsUiText::message('Test-E-Mail wurde versendet und archiviert.'));
                    } else {
                        MailSettings::save($_POST);
                        $saved = MailSettings::saveSummary($_POST);
                        Flash::set(
                            'success',
                            'E-Mail-Einstellungen gespeichert: '
                            . $saved['host'] . ':' . $saved['port'] . ' als ' . $saved['username']
                            . ($saved['password_saved'] ? ' (Passwort gespeichert).' : ' (Passwort unverÃ¤ndert).')
                        );
                    }
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen â€” Mitarbeiter-Mail-Formel
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['mail_address_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('email');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular (CSRF).'));
            } else {
                try {
                    MailAddressSettings::save([
                        'enabled' => $_POST['mail_address_enabled'] ?? '',
                        'auto_on_contact_create' => $_POST['auto_on_contact_create'] ?? '',
                        'domain' => $_POST['mail_domain'] ?? '',
                        'preset' => $_POST['mail_preset'] ?? '',
                        'separator' => $_POST['mail_separator'] ?? '',
                        'local_pattern' => $_POST['local_pattern'] ?? '',
                    ]);
                    Flash::set('success', SettingsUiText::message('Formel für Mitarbeiter-E-Mail-Adressen gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen — Postfächer (KAS IMAP-Passwort zurücksetzen)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['postbox_repair_imap'])
        ) {
            $redirect = SettingsRegistry::tabUrl('postfaecher');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    $mailboxId = (int) ($_POST['mailbox_id'] ?? 0);
                    $result = MailboxProvisioner::repairKasImapPassword($mailboxId);
                    Flash::set('success', $result['message'] . ' (' . $result['email'] . ')');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen — Postfächer (KAS-Nachprovisionierung)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['postbox_provision_kas'])
        ) {
            $redirect = SettingsRegistry::tabUrl('postfaecher');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    $mailboxId = (int) ($_POST['mailbox_id'] ?? 0);
                    $result = MailboxProvisioner::provisionKasForMailbox($mailboxId);
                    Flash::set('success', $result['message'] . ' (' . $result['email'] . ')');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen — Postfach löschen
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['postbox_delete'])
        ) {
            $redirect = SettingsRegistry::tabUrl('postfaecher');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    $mailboxId = (int) ($_POST['mailbox_id'] ?? 0);
                    $existing = MailboxRepository::findById($mailboxId);
                    if ($existing === null) {
                        throw new RuntimeException('Postfach nicht gefunden.');
                    }
                    $email = (string) ($existing['email_address'] ?? '');
                    MailboxRepository::deleteById($mailboxId);
                    Flash::set('success', CommunicationUiText::message('Postfach gelöscht' . ($email !== '' ? ': ' . $email : '') . '.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen — Post-Darstellung (Mails pro Seite)
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['post_ui_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('postfaecher');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    PostUiSettings::saveFromPost($_POST);
                    Flash::set('success', CommunicationUiText::message('Post-Darstellung gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Einstellungen — Postfächer
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['postbox_save'])
        ) {
            $mailboxId = (int) ($_POST['mailbox_id'] ?? 0);
            $redirect = SettingsRegistry::tabUrl('postfaecher');
            if ($mailboxId > 0) {
                $redirect .= '&edit=' . $mailboxId;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                try {
                    $members = MailboxRepository::membersFromPost($_POST);
                    if ($mailboxId > 0) {
                        $existing = MailboxRepository::findById($mailboxId);
                        if ($existing === null) {
                            throw new RuntimeException('Postfach nicht gefunden.');
                        }
                        $data = MailboxProvisioner::normalizePostInput($_POST, $existing);
                        $data['type'] = $existing['type'];
                        MailboxRepository::save($data, $mailboxId, ($existing['type'] ?? '') === 'shared' ? $members : []);
                        Flash::set('success', CommunicationUiText::message('Postfach gespeichert. IMAP/SMTP-Anmeldung geprüft.'));
                        $redirect = SettingsRegistry::tabUrl('postfaecher');
                    } elseif (!empty($_POST['provision_kas']) && KasSettings::isConfigured()) {
                        MailboxProvisioner::createSharedFromForm($_POST, $members);
                        Flash::set('success', CommunicationUiText::message('Postfach angelegt (KAS). IMAP/SMTP-Anmeldung geprüft.'));
                    } else {
                        $data = MailboxProvisioner::normalizePostInput($_POST);
                        MailboxRepository::save($data, null, $members);
                        Flash::set('success', CommunicationUiText::message('Postfach angelegt. IMAP/SMTP-Anmeldung geprüft.'));
                    }
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Post — Nachricht senden
        if (
            $page === 'post'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['post_send'])
            && MenuRegistry::canAccess($user, 'post')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
                header('Location: /app?page=post&compose=1', true, 302);
                exit;
            }
            try {
                PostMailComposer::sendFromPost($user, $_POST);
                Flash::set('success', SettingsUiText::message('Nachricht wurde gesendet.'));
                $sentMailbox = (int) ($_POST['mailbox_id'] ?? 0);
                $redirect = $sentMailbox > 0
                    ? '/app?page=post&mailbox=' . $sentMailbox . '&folder=' . rawurlencode('__sent__')
                    : '/app?page=post';
                header('Location: ' . $redirect, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                $_SESSION['dg_post_compose'] = [
                    'mailbox_id' => (string) ($_POST['mailbox_id'] ?? ''),
                    'to' => (string) ($_POST['to'] ?? ''),
                    'subject' => (string) ($_POST['subject'] ?? ''),
                    'body' => (string) ($_POST['body'] ?? ''),
                    'reply_to_id' => (string) ($_POST['reply_to_id'] ?? ''),
                    'forward_from_id' => (string) ($_POST['forward_from_id'] ?? ''),
                    'mode' => (string) ($_POST['compose_mode'] ?? 'new'),
                    'contact_id' => (string) ($_POST['contact_id'] ?? ''),
                ];
                header('Location: /app?page=post&compose=1', true, 302);
                exit;
            }
        }

        // POST: Post — Kontakt / Beleg verknüpfen
        if (
            $page === 'post'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['post_link_contact'])
                || isset($_POST['post_unlink_contact'])
                || isset($_POST['post_create_contact'])
                || isset($_POST['post_link_voucher'])
                || isset($_POST['post_unlink_voucher'])
            )
            && MenuRegistry::canAccess($user, 'post')
        ) {
            $mailId = (int) ($_POST['mail_id'] ?? 0);
            $redirect = $mailId > 0 ? '/app?page=post&id=' . $mailId : '/app?page=post';
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            try {
                if (isset($_POST['post_unlink_contact'])) {
                    PostMailLinkService::unlinkContact($user, $mailId);
                    Flash::set('success', CommunicationUiText::message('Kontaktverknüpfung entfernt.'));
                } elseif (isset($_POST['post_link_contact'])) {
                    $ref = trim((string) ($_POST['contact_ref'] ?? ''));
                    if ($ref === '' && !empty($_POST['suggested_contact_id'])) {
                        $ref = (string) (int) $_POST['suggested_contact_id'];
                    }
                    $contact = PostMailLinkService::resolveContactRef($ref, $user);
                    if ($contact === null) {
                        throw new InvalidArgumentException(
                            'Kontakt nicht gefunden. Bitte aus der Vorschlagsliste wählen oder ID/E-Mail eingeben.'
                        );
                    }
                    PostMailLinkService::linkContact($user, $mailId, $contact->id);
                    Flash::set('success', CommunicationUiText::message('Kontakt verknüpft.'));
                } elseif (isset($_POST['post_create_contact'])) {
                    $result = PostMailLinkService::createAndLinkContact($user, $mailId, [
                        'name' => (string) ($_POST['new_contact_name'] ?? ''),
                        'email' => (string) ($_POST['new_contact_email'] ?? ''),
                    ]);
                    Flash::set(
                        'success',
                        !empty($result['created'])
                            ? 'Kunde angelegt und verknüpft.'
                            : 'Vorhandener Kunde mit dieser E-Mail verknüpft.'
                    );
                } elseif (isset($_POST['post_unlink_voucher'])) {
                    PostMailLinkService::unlinkVoucher($user, $mailId);
                    Flash::set('success', CommunicationUiText::message('Belegverknüpfung entfernt.'));
                } else {
                    PostMailLinkService::linkVoucher($user, $mailId, (string) ($_POST['voucher_ref'] ?? ''));
                    Flash::set('success', CommunicationUiText::message('Beleg verknüpft.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // Kundenkopie eines Mail-Anhangs: Download nur mit Kontaktrecht
        if (
            $page === 'kontakte'
            && $action === 'download'
            && isset($_GET['mail_file'])
            && MenuRegistry::canAccess($user, 'kontakte')
        ) {
            ContactMailFileStorage::sendDownload(
                $user,
                (int) ($_GET['id'] ?? 0),
                (int) $_GET['mail_file']
            );
        }

        // Mitarbeiter-Dokument: Browseransicht (inline) oder Download (nur mit ?doc=)
        if (
            $page === 'kontakte'
            && in_array($action, ['view', 'download'], true)
            && isset($_GET['doc'])
            && MenuRegistry::canAccess($user, 'kontakte')
        ) {
            $docId = (int) ($_GET['id'] ?? 0);
            $docType = preg_replace('/[^a-z_]/', '', (string) ($_GET['doc'] ?? ''));
            $contact = $docId > 0 ? ContactRepository::findById($docId) : null;
            $allowedDocs = EmployeeData::allDocumentTypes();
            $fileIndex = isset($_GET['file']) ? (int) $_GET['file'] : null;
            if (
                !$contact
                || !ContactAccessResolver::canViewEmployeeHrData($user, $contact)
                || !isset($allowedDocs[$docType])
            ) {
                http_response_code(404);
                exit(UiLocale::text('crm.contacts.flash.file_missing', 'Datei nicht gefunden.'));
            }
            $filesEntry = $contact->employeeFiles[$docType] ?? [];
            if (ContactFileStorage::isMultiType($docType)) {
                if (!is_array($filesEntry) || $fileIndex === null || !isset($filesEntry[$fileIndex])) {
                    http_response_code(404);
                    exit(UiLocale::text('crm.contacts.flash.file_missing', 'Datei nicht gefunden.'));
                }
                $entry = $filesEntry[$fileIndex];
            } else {
                $entry = is_array($filesEntry) ? $filesEntry : [];
            }
            $absolute = !empty($entry['path']) ? ContactFileStorage::resolveAbsolute((string) $entry['path']) : null;
            if ($absolute === null) {
                http_response_code(404);
                exit(UiLocale::text('crm.contacts.flash.file_missing', 'Datei nicht gefunden.'));
            }
            $mime = (string) ($entry['mime'] ?? 'application/octet-stream');
            $name = (string) ($entry['original_name'] ?? basename($absolute));
            $safeName = str_replace(['"', "\r", "\n"], '', $name);
            $inline = $action === 'view';
            header('Content-Type: ' . $mime);
            header(
                'Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $safeName . '"'
            );
            header('Content-Length: ' . (string) filesize($absolute));
            header('X-Content-Type-Options: nosniff');
            readfile($absolute);
            exit;
        }

        // SV-Anmeldung: Entwurf als JSON herunterladen (nur Vorbereitung, nicht versendet)
        if (
            $page === 'kontakte'
            && $action === 'sv-draft'
            && MenuRegistry::canAccess($user, 'kontakte')
        ) {
            $docId = (int) ($_GET['id'] ?? 0);
            $contact = $docId > 0 ? ContactRepository::findById($docId) : null;
            if (
                !$contact
                || !ContactAccessResolver::canViewEmployeeHrData($user, $contact)
            ) {
                http_response_code(404);
                exit(UiLocale::text('crm.contacts.flash.sv_missing', 'Entwurf nicht gefunden.'));
            }
            $json = trim($contact->employeeData['social_registration_draft_json'] ?? '');
            if ($json === '') {
                http_response_code(404);
                exit(UiLocale::text('crm.contacts.flash.sv_none', 'Noch kein Anmeldungs-Entwurf vorhanden.'));
            }
            $name = 'sv-anmeldung-entwurf-' . $contact->login . '.json';
            $safeName = str_replace(['"', "\r", "\n"], '', $name);
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $safeName . '"');
            header('X-Content-Type-Options: nosniff');
            echo $json;
            exit;
        }

        // POST: SV-Anmeldung vorbereiten (Entwurf, nicht absenden)
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['prepare_sv_registration'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte') || !RoleResolver::canEdit($user)) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid', 'Ungültiges Formular.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $editId = (int) ($_POST['id'] ?? 0);
            if ($editId <= 0) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.save_before_sv', 'Bitte Kontakt zuerst speichern, dann Anmeldung vorbereiten.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $svContact = ContactRepository::findById($editId);
            if ($svContact === null || !ContactAccessResolver::canViewEmployeeHrData($user, $svContact)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_employee_right', 'Keine Berechtigung für Mitarbeiterdaten.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            try {
                $uploads = is_array($_FILES['employee_files'] ?? null) ? $_FILES['employee_files'] : [];
                $result = ContactRepository::prepareSocialSecurityRegistrationDraft($_POST, $editId, $uploads);
                if ($result['ok']) {
                    $msg = UiLocale::text('crm.contacts.flash.sv_prepared', 'SV-Anmeldung als Entwurf vorbereitet — noch nicht an die Meldestelle übermittelt.');
                    if ($result['warnings'] !== []) {
                        $hints = array_map(static fn ($hint): string => ContactUiText::message((string) $hint), $result['warnings']);
                        $msg .= ' ' . UiLocale::tf('crm.contacts.flash.hints', ['hints' => implode(' ', $hints)], 'Hinweise: ' . implode(' ', $result['warnings']));
                    }
                    Flash::set('success', $msg);
                } else {
                    Flash::set(
                        'error',
                        UiLocale::tf('crm.contacts.flash.sv_incomplete', ['fields' => implode(', ', array_map(static fn ($field): string => ContactUiText::message((string) $field), $result['missing']))], 'Entwurf unvollständig. Fehlende Angaben: ' . implode(', ', $result['missing']))
                    );
                }
                header('Location: /app?page=kontakte&action=edit&id=' . $result['contact_id'], true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', ContactUiText::message($e->getMessage()));
                header('Location: /app?page=kontakte&action=edit&id=' . $editId, true, 302);
                exit;
            }
        }

        // POST: Multi-Firma MF6b — Kontakte JSON-Export für Org-Schwester
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_org_export'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactExportService::isExportAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.org_export_off', 'Kontakt-Export für Org-Schwester ist hier nicht freigeschaltet.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            try {
                $exportSearch = trim((string) ($_POST['s'] ?? ''));
                ContactExportService::sendDownload($exportSearch, $user);
            } catch (Throwable $e) {
                Flash::set('error', ContactUiText::message($e->getMessage()));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
        }

        // GET: CSV-Vorlage Kontakt-Massenimport
        if ($page === 'kontakte' && ($_GET['action'] ?? '') === 'import-csv-template') {
            if (!MenuRegistry::canAccess($user, 'kontakte') || !ContactFileImportService::isAllowed($user)) {
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            ContactFileImportService::sendTemplateDownload();
        }

        // GET: Kontakte als CSV exportieren (Import-kompatibel)
        if ($page === 'kontakte' && ($_GET['action'] ?? '') === 'export-csv') {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            try {
                ContactFileImportService::sendCsvExport($user, trim((string) ($_GET['s'] ?? '')));
            } catch (Throwable $e) {
                Flash::set('error', ContactUiText::message($e->getMessage()));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
        }

        // POST: Multi-Firma MF6c — Kontakte JSON-Import von Org-Schwester
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_org_import'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactImportService::isImportAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            try {
                $result = ContactImportService::importUpload(
                    is_array($_FILES['contact_export_file'] ?? null) ? $_FILES['contact_export_file'] : [],
                    $user,
                    !empty($_POST['overwrite_fields']),
                    !empty($_POST['confirm_warnings'])
                );
                $msg = ContactUiText::message((string) $result['message']);
                if ($result['errors'] !== []) {
                    $shownErrors = array_map(static fn ($err): string => ContactUiText::message((string) $err), array_slice($result['errors'], 0, 5));
                    $msg .= ' ' . implode(' ', $shownErrors);
                }
                Flash::set($result['errors'] !== [] ? 'warning' : 'success', $msg);
            } catch (Throwable $e) {
                Flash::set('error', ContactUiText::message($e->getMessage()));
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Kontakte CSV/Excel-Massenimport (Install-Engine)
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_file_import'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                unset($_SESSION['dg_contact_import_errors']);
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                unset($_SESSION['dg_contact_import_errors']);
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            // Vor jedem Lauf leeren — sonst bleiben Duplikat-Hinweise vom vorherigen Import stehen
            unset($_SESSION['dg_contact_import_errors']);
            try {
                $result = ContactFileImportService::importUpload(
                    is_array($_FILES['contact_import_file'] ?? null) ? $_FILES['contact_import_file'] : [],
                    $user,
                    $_POST
                );
                if ($result['errors'] !== []) {
                    $_SESSION['dg_contact_import_errors'] = array_slice($result['errors'], 0, 40);
                    $importMessage = ContactUiText::message((string) $result['message']);
                    Flash::set('warning', UiLocale::tf('crm.contacts.flash.import_details', ['message' => $importMessage], $importMessage . ' Details siehe Hinweise unten.'));
                } else {
                    Flash::set('success', ContactUiText::message((string) $result['message']));
                }
            } catch (Throwable $e) {
                unset($_SESSION['dg_contact_import_errors']);
                Flash::set('error', ContactUiText::message($e->getMessage()));
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Sonstiges-Import CI3 — Format-Remaps übernehmen
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_sonstiges_remap_accept'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $postedRows = is_array($_POST['remap_row'] ?? null) ? $_POST['remap_row'] : [];
            $result = ContactImportSonstigesNumbers::acceptRemapsFromPost($postedRows);
            if ($result === null) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.no_proposals', 'Keine offenen Import-Vorschläge vorhanden.'));
            } else {
                $remapErrors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
                if ($remapErrors !== []) {
                    $_SESSION['dg_contact_import_errors'] = array_slice($remapErrors, 0, 40);
                    Flash::set('warning', UiLocale::text('crm.contacts.flash.remap_invalid', 'Einige Neu-Nummern ungültig — bitte Hinweise prüfen.'));
                } elseif ($result['accepted'] < 1) {
                    Flash::set('warning', UiLocale::text('crm.contacts.flash.remap_none', 'Keine Zeile zum Übernehmen markiert.'));
                } elseif ($result['pending'] > 0) {
                    Flash::set('success', UiLocale::tf('crm.contacts.flash.remap_open', ['count' => (string) $result['accepted']], $result['accepted'] . ' Nummern-Anpassung(en) übernommen. Es bleiben noch offene Zeilen.'));
                } elseif (ContactImportSonstigesNumbers::isReadyToCommit()) {
                    Flash::set('success', UiLocale::tf('crm.contacts.flash.remap_ready', ['count' => (string) $result['accepted']], $result['accepted'] . ' Nummern-Anpassung(en) übernommen. Import kann gespeichert werden.'));
                } else {
                    Flash::set('success', UiLocale::tf('crm.contacts.flash.remap_more', ['count' => (string) $result['accepted']], $result['accepted'] . ' Nummern-Anpassung(en) übernommen. Weitere Prüflisten folgen.'));
                }
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Sonstiges-Import — Nummernkonflikte lösen
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_sonstiges_conflict_resolve'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $posted = is_array($_POST['conflict'] ?? null) ? $_POST['conflict'] : [];
            $bulkAction = trim((string) ($_POST['conflict_bulk_action'] ?? ''));
            $selected = is_array($_POST['conflict_sel'] ?? null) ? $_POST['conflict_sel'] : [];
            $result = ContactImportSonstigesNumbers::resolveConflictsFromPost($posted, $bulkAction, $selected);
            if ($result === null) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.no_proposals', 'Keine offenen Import-Vorschläge vorhanden.'));
            } else {
                $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
                if ($errors !== []) {
                    $_SESSION['dg_contact_import_errors'] = array_slice($errors, 0, 40);
                    Flash::set('warning', UiLocale::text('crm.contacts.flash.conflict_invalid', 'Einige Korrekturen ungültig — bitte Hinweise prüfen.'));
                } elseif ($bulkAction === '') {
                    Flash::set('warning', UiLocale::text('crm.contacts.flash.conflict_action', 'Bitte eine Aktion für die markierten Zeilen wählen.'));
                } elseif ($selected === [] || ($result['resolved'] < 1 && $result['skipped_rows'] < 1)) {
                    Flash::set('warning', UiLocale::text('crm.contacts.flash.conflict_mark', 'Bitte mindestens eine Zeile markieren und eine Aktion wählen.'));
                } elseif ($result['pending'] > 0) {
                    Flash::set(
                        'success',
                        $result['skipped_rows'] > 0
                            ? UiLocale::tf('crm.contacts.flash.conflict_open_skipped', ['count' => (string) $result['skipped_rows']], 'Konflikte bearbeitet, ' . $result['skipped_rows'] . ' Zeile(n) nicht importiert. Es bleiben noch offene Konflikte.')
                            : UiLocale::text('crm.contacts.flash.conflict_open', 'Konflikte bearbeitet. Es bleiben noch offene Konflikte.')
                    );
                } elseif (ContactImportSonstigesNumbers::isReadyToCommit()) {
                    Flash::set(
                        'success',
                        $result['skipped_rows'] > 0
                            ? UiLocale::tf('crm.contacts.flash.conflict_ready_skipped', ['count' => (string) $result['skipped_rows']], 'Nummernkonflikte erledigt, ' . $result['skipped_rows'] . ' Zeile(n) nicht importiert. Import kann gespeichert werden.')
                            : UiLocale::text('crm.contacts.flash.conflict_ready', 'Nummernkonflikte erledigt. Import kann gespeichert werden.')
                    );
                } else {
                    Flash::set(
                        'success',
                        $result['skipped_rows'] > 0
                            ? UiLocale::tf('crm.contacts.flash.conflict_more_skipped', ['count' => (string) $result['skipped_rows']], 'Nummernkonflikte erledigt, ' . $result['skipped_rows'] . ' Zeile(n) nicht importiert. Weitere Prüflisten folgen.')
                            : UiLocale::text('crm.contacts.flash.conflict_more', 'Nummernkonflikte erledigt. Weitere Prüflisten folgen.')
                    );
                }
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Sonstiges-Import — ausgelassene Zeilen wieder aufnehmen
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_sonstiges_skip_restore'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $posted = is_array($_POST['skipped_row'] ?? null) ? $_POST['skipped_row'] : [];
            $result = ContactImportSonstigesNumbers::restoreSkippedFromPost($posted);
            if ($result === null) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.no_proposals', 'Keine offenen Import-Vorschläge vorhanden.'));
            } elseif ($result['restored'] < 1) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.skip_none', 'Keine ausgelassene Zeile markiert.'));
            } else {
                Flash::set(
                    'success',
                    UiLocale::tf('crm.contacts.flash.skip_restored', ['count' => (string) $result['restored']], $result['restored'] . ' Zeile(n) wieder aufgenommen — bitte Prüflisten prüfen.')
                );
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Sonstiges-Import — alle Nummernkonflikte neu vergeben
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_sonstiges_conflict_reallocate_all'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $result = ContactImportSonstigesNumbers::reallocateAllOpenConflictsFromPost();
            if ($result === null) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.no_proposals', 'Keine offenen Import-Vorschläge vorhanden.'));
            } elseif ($result['resolved'] < 1) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.reallocate_none', 'Keine offenen Konflikte zum Neuvergeben.'));
            } elseif ($result['pending'] > 0) {
                Flash::set(
                    'success',
                    UiLocale::tf('crm.contacts.flash.reallocate_open', ['resolved' => (string) $result['resolved'], 'pending' => (string) $result['pending']], $result['resolved'] . ' Konflikt(e) neu vergeben. Es bleiben noch ' . $result['pending'] . ' offen.')
                );
            } else {
                Flash::set(
                    'success',
                    UiLocale::tf('crm.contacts.flash.reallocate_done', ['resolved' => (string) $result['resolved']], $result['resolved'] . ' Konflikt(e) neu vergeben. Kontakte noch nicht gespeichert.')
                );
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Sonstiges-Import CI5 — Mitarbeiter-Verdacht entscheiden
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_sonstiges_staff_resolve'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $posted = is_array($_POST['staff_row'] ?? null) ? $_POST['staff_row'] : [];
            $result = ContactImportSonstigesNumbers::resolveStaffFromPost($posted);
            if ($result === null) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.no_proposals', 'Keine offenen Import-Vorschläge vorhanden.'));
            } elseif ($result['decided'] < 1) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.staff_choose', 'Bitte für die Zeilen Mitarbeiter oder Geschäftspartner wählen.'));
            } elseif ($result['pending'] > 0) {
                Flash::set(
                    'success',
                    UiLocale::tf('crm.contacts.flash.staff_open', ['count' => (string) $result['decided']], $result['decided'] . ' Entscheidung(en) übernommen. Es bleiben noch offene Zeilen.')
                );
            } else {
                $parts = [];
                if ($result['as_employee'] > 0) {
                    $parts[] = UiLocale::tf('crm.contacts.flash.staff_as_employee', ['count' => (string) $result['as_employee']], $result['as_employee'] . ' als Mitarbeiter');
                }
                if ($result['as_partner'] > 0) {
                    $parts[] = UiLocale::tf('crm.contacts.flash.staff_as_partner', ['count' => (string) $result['as_partner']], $result['as_partner'] . ' als Geschäftspartner');
                }
                $partText = $parts !== [] ? (' (' . implode(', ', $parts) . ')') : '';
                $staffKey = ContactImportSonstigesNumbers::isReadyToCommit()
                    ? 'crm.contacts.flash.staff_done_ready'
                    : 'crm.contacts.flash.staff_done';
                $staffFallback = 'Mitarbeiter-Prüfung erledigt' . $partText . (ContactImportSonstigesNumbers::isReadyToCommit() ? '. Import kann gespeichert werden.' : '. Weitere Prüflisten folgen.');
                Flash::set('success', UiLocale::tf($staffKey, ['parts' => $partText], $staffFallback));
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Sonstiges-Import CI8 — endgültig speichern
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_sonstiges_commit'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            try {
                $result = ContactFileImportService::commitSonstigesStaging($user);
                if ($result['errors'] !== []) {
                    $_SESSION['dg_contact_import_errors'] = array_slice($result['errors'], 0, 40);
                }
                if ($result['ok']) {
                    Flash::set('success', ContactUiText::message((string) $result['message']));
                } elseif (!empty($result['blocked_by_reviews'])) {
                    Flash::set('warning', ContactUiText::message((string) $result['message']));
                } else {
                    Flash::set($result['imported'] + $result['updated'] > 0 ? 'warning' : 'error', ContactUiText::message((string) $result['message']));
                }
            } catch (Throwable $e) {
                Flash::set('error', ContactUiText::message($e->getMessage()));
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Sonstiges-Import Staging verwerfen
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_sonstiges_discard'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            ContactImportSonstigesNumbers::clearStaging();
            Flash::set('success', UiLocale::text('crm.contacts.flash.discarded', 'Import-Vorschläge verworfen.'));
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Soft-Match — Entscheidungen speichern (Zuordnen/Neu/Skip anwenden)
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_soft_match_commit'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $result = ContactImportSoftMatch::commitStaging();
            if ($result === null) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.soft_none', 'Keine ähnlichen Kontakte zum Speichern vorhanden.'));
            } elseif (!$result['ok']) {
                Flash::set('warning', ContactUiText::message((string) $result['message']));
                foreach ($result['errors'] as $err) {
                    if (count($_SESSION['dg_contact_import_errors'] ?? []) < 40) {
                        $_SESSION['dg_contact_import_errors'][] = (string) $err;
                    }
                }
            } else {
                Flash::set('success', ContactUiText::message((string) $result['message']));
                if ($result['errors'] !== []) {
                    $_SESSION['dg_contact_import_errors'] = $result['errors'];
                }
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Soft-Match-Staging verwerfen
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_soft_match_discard'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            ContactImportSoftMatch::clearStaging();
            Flash::set('success', UiLocale::text('crm.contacts.flash.soft_discarded', 'Ähnliche-Kontakte-Prüfung verworfen.'));
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Kontakt-Import CV5 — Name/Steuernummer bei Update entscheiden
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_sonstiges_identity_resolve'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $posted = is_array($_POST['identity_row'] ?? null) ? $_POST['identity_row'] : [];
            $result = ContactImportSonstigesNumbers::resolveIdentityFromPost($posted);
            if ($result === null) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.no_proposals', 'Keine offenen Import-Vorschläge vorhanden.'));
            } elseif ($result['decided'] < 1) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.identity_choose', 'Bitte für die Abweichungen eine Entscheidung wählen.'));
            } elseif ($result['pending'] > 0) {
                Flash::set(
                    'success',
                    UiLocale::tf('crm.contacts.flash.identity_open', ['count' => (string) $result['decided']], $result['decided'] . ' Identitäts-Entscheidung(en) übernommen. Es bleiben noch offene Zeilen.')
                );
            } else {
                $parts = [];
                if ($result['accepted'] > 0) {
                    $parts[] = UiLocale::tf('crm.contacts.flash.identity_file', ['count' => (string) $result['accepted']], $result['accepted'] . ' Datei übernommen');
                }
                if ($result['kept'] > 0) {
                    $parts[] = UiLocale::tf('crm.contacts.flash.identity_kept', ['count' => (string) $result['kept']], $result['kept'] . ' Bestand behalten');
                }
                if ($result['skipped_rows'] > 0) {
                    $parts[] = UiLocale::tf('crm.contacts.flash.identity_skipped', ['count' => (string) $result['skipped_rows']], $result['skipped_rows'] . ' übersprungen');
                }
                $partText = $parts !== [] ? (' (' . implode(', ', $parts) . ')') : '';
                Flash::set('success', UiLocale::tf('crm.contacts.flash.identity_done', ['parts' => $partText], 'Identität geprüft' . $partText . '.'));
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Soft-Match-Import — ähnliche Kontakte entscheiden (noch kein Speichern)
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_import_soft_match_resolve'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid_csrf', 'Ungültiges Formular (CSRF).'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            if (!ContactFileImportService::isAllowed($user)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.no_import_right', 'Kein Recht zum Kontakt-Import.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $posted = is_array($_POST['soft_row'] ?? null) ? $_POST['soft_row'] : [];
            $result = ContactImportSoftMatch::resolveSoftFromPost($posted);
            if ($result === null) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.soft_open_none', 'Keine offenen ähnlichen Kontakte vorhanden.'));
            } elseif ($result['decided'] < 1) {
                Flash::set('warning', UiLocale::text('crm.contacts.flash.soft_choose', 'Bitte für die Zeilen Zuordnen, Neu anlegen oder Überspringen wählen.'));
            } elseif ($result['pending'] > 0) {
                Flash::set(
                    'success',
                    UiLocale::tf('crm.contacts.flash.soft_open', ['count' => (string) $result['decided']], $result['decided'] . ' Entscheidung(en) übernommen. Es bleiben noch offene Zeilen.')
                );
            } else {
                $parts = [];
                if ($result['assigned'] > 0) {
                    $parts[] = UiLocale::tf('crm.contacts.flash.soft_assign', ['count' => (string) $result['assigned']], $result['assigned'] . ' zuordnen');
                }
                if ($result['created'] > 0) {
                    $parts[] = UiLocale::tf('crm.contacts.flash.soft_new', ['count' => (string) $result['created']], $result['created'] . ' neu');
                }
                if ($result['skipped'] > 0) {
                    $parts[] = UiLocale::tf('crm.contacts.flash.soft_skipped', ['count' => (string) $result['skipped']], $result['skipped'] . ' übersprungen');
                }
                $partText = $parts !== [] ? (' (' . implode(', ', $parts) . ')') : '';
                Flash::set('success', UiLocale::tf('crm.contacts.flash.soft_done', ['parts' => $partText], 'Ähnliche Kontakte geprüft' . $partText . '. Noch nicht gespeichert — bitte „Import speichern“.'));
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Kontakt löschen
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_delete'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte') || !RoleResolver::canEdit($user)) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid', 'Ungültiges Formular.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $deleteId = (int) ($_POST['id'] ?? 0);
            try {
                $deleteContact = $deleteId > 0 ? ContactRepository::findById($deleteId) : null;
                if ($deleteContact === null) {
                    throw new InvalidArgumentException(UiLocale::text('crm.contacts.flash.no_contact', 'Kontakt nicht gefunden.'));
                }
                ContactAccessResolver::assertCanDelete($user, $deleteContact);
                ContactRepository::delete($deleteId);
                Flash::set('success', UiLocale::text('crm.contacts.flash.deleted', 'Kontakt gelöscht.'));
            } catch (Throwable $e) {
                Flash::set('error', ContactUiText::message($e->getMessage()));
            }
            header('Location: /app?page=kontakte', true, 302);
            exit;
        }

        // POST: Unterschrift Upload (ES2b) / Canvas (ES3a) — appendNew, kein Löschen
        if (
            $page === 'kontakte'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['contact_signature_upload'])
                || isset($_POST['contact_signature_canvas'])
            )
        ) {
            if (!MenuRegistry::canAccess($user, 'kontakte') || !RoleResolver::canEdit($user)) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid', 'Ungültiges Formular.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $sigContactId = (int) ($_POST['id'] ?? 0);
            $redirectSig = $sigContactId > 0
                ? '/app?page=kontakte&action=edit&id=' . $sigContactId . '#contact-signatures'
                : '/app?page=kontakte';
            try {
                $sigContact = $sigContactId > 0 ? ContactRepository::findById($sigContactId) : null;
                if ($sigContact === null) {
                    throw new InvalidArgumentException(UiLocale::text('crm.contacts.flash.no_contact', 'Kontakt nicht gefunden.'));
                }
                ContactAccessResolver::assertCanEdit($user, $sigContact);
                $ownerUserId = DepartmentRepository::resolveUserIdForContact($sigContactId);
                if ($ownerUserId <= 0) {
                    throw new InvalidArgumentException(
                        UiLocale::text('crm.contacts.flash.no_linked_user', 'Kein CRM-Benutzer mit diesem Kontakt verknüpft (E-Mail oder Login).')
                    );
                }
                $actorId = (int) $user->id > 0 ? (int) $user->id : null;
                if (isset($_POST['contact_signature_canvas'])) {
                    UserSignatureStore::appendFromCanvasDataUrl(
                        $ownerUserId,
                        $sigContactId,
                        (string) ($_POST['signature_png'] ?? ''),
                        $actorId
                    );
                    Flash::set('success', UiLocale::text('crm.contacts.flash.sig_draw', 'Zeichnung gespeichert. Vorherige Version bleibt in der Historie (kein Löschen).'));
                } else {
                    $file = is_array($_FILES['signature_file'] ?? null) ? $_FILES['signature_file'] : [];
                    UserSignatureStore::appendFromUpload(
                        $ownerUserId,
                        $sigContactId,
                        $file,
                        $actorId
                    );
                    Flash::set('success', UiLocale::text('crm.contacts.flash.sig_upload', 'Unterschrift gespeichert. Vorherige Version bleibt in der Historie (kein Löschen).'));
                }
            } catch (Throwable $e) {
                Flash::set('error', ContactUiText::message($e->getMessage()));
            }
            header('Location: ' . $redirectSig, true, 302);
            exit;
        }

        // POST: Mitarbeiter-Zugangseinladungen (Link/Manuell)
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['staff_access_action'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid', 'Ungültiges Formular.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $accessContactId = (int) ($_POST['id'] ?? 0);
            $accessAction = (string) ($_POST['staff_access_action'] ?? '');
            try {
                $msg = match ($accessAction) {
                    'crm_invite' => StaffAccessInviteService::sendCrmInvite($user, $accessContactId),
                    'crm_manual' => StaffAccessInviteService::setCrmPasswordManual(
                        $user,
                        $accessContactId,
                        (string) ($_POST['password'] ?? ''),
                        (string) ($_POST['password_confirm'] ?? ''),
                        !empty($_POST['dsgvo_confirm'])
                    ),
                    'pin_invite' => StaffAccessInviteService::sendPinInvite($user, $accessContactId),
                    'pin_manual' => StaffAccessInviteService::setPinManual(
                        $user,
                        $accessContactId,
                        (string) ($_POST['pin'] ?? ''),
                        !empty($_POST['dsgvo_confirm'])
                    ),
                    'mailbox_invite' => StaffAccessInviteService::sendMailboxInvite($user, $accessContactId),
                    'mailbox_manual' => StaffAccessInviteService::setMailboxPasswordManual(
                        $user,
                        $accessContactId,
                        (string) ($_POST['mailbox_password'] ?? ''),
                        (string) ($_POST['mailbox_password_confirm'] ?? ''),
                        !empty($_POST['dsgvo_confirm'])
                    ),
                    'app_invite' => StaffAccessInviteService::sendAppInvite($user, $accessContactId),
                    default => throw new InvalidArgumentException(UiLocale::text('crm.contacts.flash.unknown_action', 'Unbekannte Aktion.')),
                };
                Flash::set('success', ContactUiText::message((string) $msg));
            } catch (Throwable $e) {
                Flash::set('error', ContactUiText::message($e->getMessage()));
            }
            header('Location: /app?page=kontakte&action=edit&id=' . $accessContactId . '#staff-access-invite', true, 302);
            exit;
        }

        // POST: Personalvorgänge (Abmahnung / Kündigung / Akte)
        if (
            $page === 'kontakte'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['hr_personnel_add_note'])
                || isset($_POST['hr_personnel_generate_warning'])
                || isset($_POST['hr_personnel_generate_termination'])
                || isset($_POST['hr_personnel_update_delivery'])
            )
        ) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid', 'Ungültiges Formular.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $editId = (int) ($_POST['id'] ?? 0);
            $redirectEdit = '/app?page=kontakte&action=edit&id=' . $editId;
            try {
                if (!RoleResolver::canEdit($user)) {
                    throw new RuntimeException(UiLocale::text('crm.contacts.flash.no_edit_right', 'Keine Berechtigung zum Bearbeiten.'));
                }
                $existingContact = $editId > 0 ? ContactRepository::findById($editId) : null;
                if ($existingContact === null) {
                    throw new RuntimeException(UiLocale::text('crm.contacts.flash.no_contact', 'Kontakt nicht gefunden.'));
                }
                ContactAccessResolver::assertCanEdit($user, $existingContact);
                $uid = $user instanceof User ? $user->id : null;
                if (isset($_POST['hr_personnel_add_note'])) {
                    $upload = is_array($_FILES['hr_event_file'] ?? null) ? $_FILES['hr_event_file'] : [];
                    $result = HrPersonnelEventService::addNote($editId, $_POST, $uid, $upload);
                } elseif (isset($_POST['hr_personnel_generate_warning'])) {
                    $result = HrPersonnelEventService::generateWarning($editId, $_POST, $uid);
                } elseif (isset($_POST['hr_personnel_generate_termination'])) {
                    $result = HrPersonnelEventService::generateTermination($editId, $_POST, $uid);
                } else {
                    $result = HrPersonnelEventService::updateDelivery($editId, (int) ($_POST['event_id'] ?? 0), $_POST);
                }
                if (empty($result['ok'])) {
                    Flash::set('error', ContactUiText::message((string) ($result['message'] ?? UiLocale::text('crm.contacts.flash.action_failed', 'Aktion fehlgeschlagen.'))));
                } else {
                    Flash::set('success', ContactUiText::message((string) ($result['message'] ?? UiLocale::text('crm.contacts.flash.saved', 'Gespeichert.'))));
                }
                header('Location: ' . $redirectEdit, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', ContactUiText::message($e->getMessage()));
                header('Location: ' . ($editId > 0 ? $redirectEdit : '/app?page=kontakte'), true, 302);
                exit;
            }
        }

        // POST: Arbeitsvertrag-PDF erzeugen
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_generate_employment_contract'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid', 'Ungültiges Formular.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $editId = (int) ($_POST['id'] ?? 0);
            $redirectEdit = '/app?page=kontakte&action=edit&id=' . $editId;
            try {
                if (!RoleResolver::canEdit($user)) {
                    throw new RuntimeException(UiLocale::text('crm.contacts.flash.no_edit_right', 'Keine Berechtigung zum Bearbeiten.'));
                }
                $existingContact = $editId > 0 ? ContactRepository::findById($editId) : null;
                if ($existingContact === null) {
                    throw new RuntimeException(UiLocale::text('crm.contacts.flash.no_contact', 'Kontakt nicht gefunden.'));
                }
                ContactAccessResolver::assertCanEdit($user, $existingContact);
                $result = EmploymentContractService::generate($editId, [
                    'contract_type' => (string) ($_POST['contract_type'] ?? ''),
                    'annex_training' => !empty($_POST['annex_training']),
                    'annex_pension' => !empty($_POST['annex_pension']),
                    'annex_ifsg' => !empty($_POST['annex_ifsg']),
                    'annex_video' => !empty($_POST['annex_video']),
                    'force' => !empty($_POST['force']),
                ]);
                if (!$result['ok']) {
                    $msg = ContactUiText::message((string) ($result['message'] ?? UiLocale::text('crm.contacts.flash.contract_failed', 'Vertrag konnte nicht erzeugt werden.')));
                    if (!empty($result['missing']) && is_array($result['missing'])) {
                        $labels = [];
                        foreach ($result['missing'] as $row) {
                            if (is_array($row) && isset($row['label'])) {
                                $labels[] = ContactUiText::message((string) $row['label']);
                            }
                        }
                        if ($labels !== []) {
                            $msg .= UiLocale::tf('crm.contacts.contract.missing_suffix', ['fields' => implode('; ', $labels)], ' Fehlt: ' . implode('; ', $labels) . '.');
                        }
                    }
                    Flash::set('error', $msg);
                    header('Location: ' . $redirectEdit, true, 302);
                    exit;
                }
                Flash::set('success', ContactUiText::message((string) ($result['message'] ?? UiLocale::text('crm.contacts.flash.contract_created', 'Arbeitsvertrag erzeugt. Siehe Dokumente am Kontakt.'))));
                header('Location: ' . $redirectEdit, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', ContactUiText::message($e->getMessage()));
                header('Location: ' . ($editId > 0 ? $redirectEdit : '/app?page=kontakte'), true, 302);
                exit;
            }
        }

        // POST: Kontakt speichern
        if ($page === 'kontakte' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_save'])) {
            if (!MenuRegistry::canAccess($user, 'kontakte')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', UiLocale::text('crm.contacts.flash.invalid', 'Ungültiges Formular.'));
                header('Location: /app?page=kontakte', true, 302);
                exit;
            }
            $editId = (int) ($_POST['id'] ?? 0);
            try {
                if (!RoleResolver::canEdit($user)) {
                    throw new RuntimeException(UiLocale::text('crm.contacts.flash.no_edit_right', 'Keine Berechtigung zum Bearbeiten.'));
                }
                $existingContact = $editId > 0 ? ContactRepository::findById($editId) : null;
                if ($existingContact !== null) {
                    ContactAccessResolver::assertCanEdit($user, $existingContact);
                } elseif (!ContactAccessResolver::canEditContact($user)) {
                    throw new RuntimeException(UiLocale::text('crm.contacts.flash.no_create_right', 'Keine Berechtigung zum Anlegen von Kontakten.'));
                }
                $_POST = ContactAccessResolver::enforceContactRoleOnSave($user, $_POST, $existingContact);
                $uploads = is_array($_FILES['employee_files'] ?? null) ? $_FILES['employee_files'] : [];
                $isNewContact = $editId === 0;
                $newId = ContactRepository::save($_POST, $editId ?: null, $uploads);
                $flashMessage = UiLocale::text('crm.contacts.flash.saved_contact', 'Kontakt gespeichert.');
                if ($isNewContact && !empty($_POST['auto_create_mailbox'])) {
                    $savedContact = ContactRepository::findById($newId);
                    if ($savedContact !== null && CrmRole::hasEmployeeProfile($savedContact->contactRole)) {
                        try {
                            $mailboxResult = MailboxProvisioner::createPrivateForContact($savedContact);
                            if (!empty($mailboxResult['skipped'])) {
                                $flashMessage .= ' ' . ContactUiText::message((string) $mailboxResult['message']);
                            } else {
                                ContactRepository::setPrimaryEmailIfEmpty($newId, $mailboxResult['email']);
                                $flashMessage .= ' ' . ContactUiText::message((string) $mailboxResult['message']) . ' (' . $mailboxResult['email'] . ')';
                            }
                        } catch (Throwable $mailboxError) {
                            $flashMessage .= ' ' . UiLocale::tf('crm.contacts.flash.mailbox_prefix', ['message' => ContactUiText::message($mailboxError->getMessage())], 'Postfach: ' . $mailboxError->getMessage());
                        }
                    }
                }
                if ($isNewContact) {
                    foreach (StaffAccessInviteService::processCreateInvites($user, $newId, $_POST) as $inviteMsg) {
                        $flashMessage .= ' ' . ContactUiText::message((string) $inviteMsg);
                    }
                }
                Flash::set('success', $flashMessage);
                $returnTo = trim((string) ($_POST['return_to'] ?? ''));
                if ($returnTo !== '' && str_starts_with($returnTo, '/app?') && !str_contains($returnTo, '//')) {
                    $separator = str_contains($returnTo, '?') ? '&' : '?';
                    $redirectUrl = $returnTo . $separator . 'contact_id=' . $newId;
                    $savedContact = ContactRepository::findById($newId);
                    if ($savedContact !== null) {
                        $contactLabel = trim($savedContact->companyName);
                        if ($contactLabel === '') {
                            $contactLabel = trim($savedContact->displayName);
                        }
                        if ($contactLabel !== '') {
                            $redirectUrl .= '&contact_label=' . rawurlencode($contactLabel);
                        }
                    }
                    header('Location: ' . $redirectUrl, true, 302);
                    exit;
                }
                header('Location: /app?page=kontakte', true, 302);
                exit;
            } catch (Throwable $e) {
                $contentTemplate = 'modules/kontakte-form';
                $title = $editId ? UiLocale::text('crm.contacts.edit', 'Kontakt bearbeiten') : UiLocale::text('crm.contacts.new', 'Neuer Kontakt');
                $currentPage = 'kontakte';
                $contactId = $editId ?: null;
                $form = array_merge(ContactRepository::emptyForm(), $_POST);
                $formError = ContactUiText::message($e->getMessage());
                $kontakteReturnTo = trim((string) ($_POST['return_to'] ?? ''));
                if ($kontakteReturnTo !== '' && (!str_starts_with($kontakteReturnTo, '/app?') || str_contains($kontakteReturnTo, '//'))) {
                    $kontakteReturnTo = '';
                }
                $bankAccounts = ContactRepository::parseBankAccountsFromPost($_POST);
                if ($bankAccounts === []) {
                    $bankAccounts = ContactRepository::defaultBankAccounts();
                }
                $employeeData = EmployeeData::fromPost($_POST);
                $employeeFiles = $editId > 0 && ($existing = ContactRepository::findById($editId))
                    ? $existing->employeeFiles
                    : ContactFileStorage::emptyFiles();
                $existingForForm = $editId > 0 ? ContactRepository::findById($editId) : null;
                $showEmployeeFields = CrmRole::hasEmployeeProfile(CrmRole::normalize((string) ($_POST['contact_role'] ?? 'dg_kunde')))
                    && ($existingForForm === null
                        ? ContactAccessResolver::canViewAllContactTypes($user)
                        : ContactAccessResolver::canViewEmployeeHrData($user, $existingForForm));
                $allowedContactRoles = ContactAccessResolver::allowedContactRoleOptions($user);
                $canDeleteContact = $existingForForm !== null && ContactAccessResolver::canDeleteContact($user, $existingForForm);
                $linkFormContext = ContactCompanyLinkRepository::formContext($existingForForm, $_POST);
                extract($linkFormContext);
                $payrollWageTypeOptions = PayrollWageTypeRepository::all(false);
                $payrollWageAssignments = [];
                $rawAssign = $_POST['payroll_wage_assignments'] ?? null;
                if (is_array($rawAssign)) {
                    foreach ($rawAssign as $row) {
                        if (!is_array($row)) {
                            continue;
                        }
                        $payrollWageAssignments[] = [
                            'id' => (int) ($row['id'] ?? 0),
                            'wage_type_id' => (int) ($row['wage_type_id'] ?? 0),
                            'amount' => (string) ($row['amount'] ?? ''),
                            'valid_from' => (string) ($row['valid_from'] ?? ''),
                            'valid_to' => (string) ($row['valid_to'] ?? ''),
                            'priority' => (int) ($row['priority'] ?? 0),
                            'notes' => (string) ($row['notes'] ?? ''),
                            'delete' => !empty($row['delete']),
                        ];
                    }
                }
                $dbConfig = DatabaseSettings::forForm();
                $dbConnected = Database::isConfigured();
                try {
                    if ($dbConnected) {
                        Database::pdo()->query('SELECT 1');
                    }
                } catch (Throwable) {
                    $dbConnected = false;
                }
                View::render('layout/app', compact(
                    'title', 'user', 'navMode', 'departments', 'contentTemplate', 'area', 'dept',
                    'menuItems', 'settingsItem', 'currentPage', 'settingsNav', 'settingsSelection',
                    'flash', 'dbConfig', 'dbConnected', 'canEdit', 'sidebarItems', 'contactId', 'form', 'formError', 'bankAccounts', 'employeeData', 'employeeFiles', 'showEmployeeFields', 'allowedContactRoles', 'canDeleteContact', 'companyEmployees', 'employerForm', 'companyContactOptions', 'personContactOptions', 'kontakteReturnTo', 'payrollWageAssignments', 'payrollWageTypeOptions'
                ));
                break;
            }
        }

        // POST: CRM-Belege-Massenupload → Entwürfe (BI2c)
        if (
            $page === 'buchhaltung-belege'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['crm_beleg_import'])
            && MenuRegistry::canAccess($user, 'buchhaltung-belege')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=buchhaltung-belege', true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: /app?page=buchhaltung-belege', true, 302);
                exit;
            }
            $files = $_FILES['beleg_files'] ?? null;
            if (!is_array($files)) {
                Flash::set('error', 'Keine Datei hochgeladen.');
                header('Location: /app?page=buchhaltung-belege', true, 302);
                exit;
            }
            try {
                $result = VoucherDraftImportService::importCrmUploads($files, $user->id);
                if ($result['imported'] > 0) {
                    Flash::set('success', $result['message']);
                } else {
                    Flash::set('error', $result['message']);
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: /app?page=buchhaltung-belege&section=action&status=drafts', true, 302);
            exit;
        }

        // POST: DATEV EXTF Buchungsstapel Übernahme (BI9d) → manuelle Buchungsstapel
        if (
            $page === 'buchhaltung-steuerberater-export'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['crm_datev_extf_commit'])
            && MenuRegistry::canAccess($user, 'buchhaltung-steuerberater-export')
        ) {
            $extfYear = max(2000, (int) ($_GET['year'] ?? $_POST['year'] ?? (int) date('Y')));
            $extfRedirect = '/app?page=buchhaltung-steuerberater-export&year=' . $extfYear
                . '#dg-datev-extf-booking-import';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $extfRedirect, true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $extfRedirect, true, 302);
                exit;
            }
            try {
                $result = DatevExtfBookingImportService::commitPending((int) $user->id, [
                    'confirm_mismatch' => !empty($_POST['confirm_mismatch']),
                    'confirm_duplicate' => !empty($_POST['confirm_duplicate']),
                ]);
                if (!empty($result['ok'])) {
                    Flash::set('success', (string) $result['message']);
                    $batchYear = $extfYear;
                    $planLines = is_array($result['plan']['lines'] ?? null) ? $result['plan']['lines'] : [];
                    if ($planLines !== [] && !empty($planLines[0]['posting_date'])) {
                        $batchYear = max(2000, (int) substr((string) $planLines[0]['posting_date'], 0, 4));
                    }
                    $batchIds = is_array($result['batch_ids'] ?? null) ? $result['batch_ids'] : [];
                    if ($batchIds !== []) {
                        $extfRedirect = '/app?page=buchhaltung-manuelle-buchung&year=' . $batchYear;
                    }
                } else {
                    Flash::set('error', (string) ($result['error'] ?? $result['message'] ?? 'Übernahme fehlgeschlagen.'));
                    $extfRedirect = '/app?page=buchhaltung-steuerberater-export&year=' . $extfYear
                        . '&extf_preview=1#dg-datev-extf-booking-import';
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $extfRedirect, true, 302);
            exit;
        }

        // POST: DATEV EXTF Buchungsstapel Vorschau (BI9c) — kein stilles Journal
        if (
            $page === 'buchhaltung-steuerberater-export'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['crm_datev_extf_preview'])
            && MenuRegistry::canAccess($user, 'buchhaltung-steuerberater-export')
        ) {
            $extfYear = max(2000, (int) ($_GET['year'] ?? $_POST['year'] ?? (int) date('Y')));
            $extfRedirect = '/app?page=buchhaltung-steuerberater-export&year=' . $extfYear
                . '#dg-datev-extf-booking-import';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $extfRedirect, true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $extfRedirect, true, 302);
                exit;
            }
            try {
                $extfFile = $_FILES['datev_extf_file'] ?? null;
                if (!is_array($extfFile)) {
                    Flash::set('error', 'Keine Datei hochgeladen.');
                    header('Location: ' . $extfRedirect, true, 302);
                    exit;
                }
                $staged = DatevExtfBookingImportService::stageUploadedFile($extfFile);
                if (!$staged['ok'] || $staged['path'] === null) {
                    Flash::set('error', (string) ($staged['error'] ?? 'Upload fehlgeschlagen.'));
                    header('Location: ' . $extfRedirect, true, 302);
                    exit;
                }
                $previousHash = DatevExtfBookingImportService::loadLastContentHash();
                $preview = DatevExtfBookingImportService::buildPreview($staged['path'], [
                    'previous_content_hash' => $previousHash,
                ]);
                DatevExtfBookingImportService::clearPending(true);
                if (!$preview['ok']) {
                    @unlink($staged['path']);
                    Flash::set('error', (string) ($preview['error'] ?? 'Vorschau fehlgeschlagen.'));
                } else {
                    DatevExtfBookingImportService::storePending(
                        $staged['path'],
                        (string) ($staged['filename'] ?? basename($staged['path'])),
                        (string) ($preview['content_hash'] ?? '')
                    );
                    Flash::set(
                        'success',
                        sprintf(
                            'Vorschau: %d prüfbare von %d Zeilen. %s',
                            (int) ($preview['stats']['candidates'] ?? 0),
                            (int) ($preview['stats']['total'] ?? 0),
                            DatevExtfBookingImportService::userPhrasePreviewOnly()
                        )
                    );
                    $extfRedirect = '/app?page=buchhaltung-steuerberater-export&year=' . $extfYear
                        . '&extf_preview=1#dg-datev-extf-booking-import';
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $extfRedirect, true, 302);
            exit;
        }

        // POST: Belege aus Tabelle → Staging (ohne Entwürfe)
        if (
            $page === 'buchhaltung-belege'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['crm_voucher_table_import'])
            && MenuRegistry::canAccess($user, 'buchhaltung-belege')
        ) {
            $tableRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $tableRedirect, true, 302);
                exit;
            }
            if (!Database::isConfigured()) {
                Flash::set('error', HrUiText::message('Datenbank nicht verbunden.'));
                header('Location: ' . $tableRedirect, true, 302);
                exit;
            }
            $treatAll = !empty($_POST['treat_all_as_open']);
            try {
                $tableFile = $_FILES['voucher_table_file'] ?? null;
                if (!is_array($tableFile)) {
                    Flash::set('error', 'Keine Datei hochgeladen.');
                    header('Location: ' . $tableRedirect, true, 302);
                    exit;
                }
                $result = VoucherTableImportService::stageFromUpload($tableFile, [
                    'treat_all_as_open' => $treatAll,
                ]);
                // Altes BI8-Pending aufräumen — ein Weg für Tabellenimport.
                VoucherOposCsvImportService::clearPending(true);
                if (!$result['ok']) {
                    Flash::set('error', (string) ($result['error'] ?? 'Prüfung fehlgeschlagen.'));
                    if (!empty($result['needs_treat_all_as_open'])) {
                        $tableRedirect = '/app?page=buchhaltung-belege&table_treat=1#dg-belege-table-import';
                    }
                } else {
                    $persisted = VoucherTableImportService::tryPersistIfReady(
                        is_array($result['staging'] ?? null) ? $result['staging'] : null,
                        (int) $user->id
                    );
                    if ($persisted !== null) {
                        Flash::set('success', (string) ($persisted['message'] ?? 'Entwürfe angelegt.'));
                    } else {
                        $sum = is_array($result['summary'] ?? null) ? $result['summary'] : [];
                        $open = (int) ($sum['gaps'] ?? 0)
                            + (int) ($sum['duplicates'] ?? 0)
                            + (int) ($sum['contact_hints'] ?? 0);
                        Flash::set(
                            'success',
                            sprintf(
                                'Tabelle geprüft: %d in Prüfung, %d übersprungen%s.',
                                (int) ($sum['candidates'] ?? 0),
                                (int) ($sum['skipped'] ?? 0),
                                $open > 0 ? (', ' . $open . ' offene Prüfung' . ($open === 1 ? '' : 'en')) : ''
                            )
                        );
                    }
                    $tableRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $tableRedirect, true, 302);
            exit;
        }

        // POST: Tabellen-Import Pflichtlücken korrigieren / überspringen
        if (
            $page === 'buchhaltung-belege'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['crm_voucher_table_import_gaps'])
            && MenuRegistry::canAccess($user, 'buchhaltung-belege')
        ) {
            $gapsRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import-gaps';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $gapsRedirect, true, 302);
                exit;
            }
            $sessionKey = VoucherTableImportService::sessionKey();
            $staging = VoucherTableImportStagingStore::load($sessionKey);
            if ($staging === null) {
                Flash::set('error', 'Keine offene Tabellen-Prüfung.');
                header('Location: /app?page=buchhaltung-belege#dg-belege-table-import', true, 302);
                exit;
            }
            try {
                $result = VoucherTableImportService::applyGapActions(
                    $staging,
                    VoucherTableImportService::gapActionsFromPost($_POST),
                    $sessionKey
                );
                if (!$result['ok']) {
                    Flash::set('error', (string) ($result['error'] ?? 'Korrektur fehlgeschlagen.'));
                } else {
                    $persisted = VoucherTableImportService::tryPersistIfReady(
                        is_array($result['staging'] ?? null) ? $result['staging'] : null,
                        (int) $user->id,
                        $sessionKey
                    );
                    if ($persisted !== null) {
                        Flash::set('success', (string) ($persisted['message'] ?? 'Entwürfe angelegt.'));
                        $gapsRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
                    } else {
                        $left = count(VoucherTableImportService::gapReviewRows($result['staging']));
                        Flash::set(
                            'success',
                            sprintf(
                                'Pflichtfelder: %d gespeichert, %d übersprungen%s.',
                                (int) ($result['saved'] ?? 0),
                                (int) ($result['skipped'] ?? 0),
                                $left > 0
                                    ? (', noch ' . $left . ' offen')
                                    : ''
                            )
                        );
                        if ($left === 0) {
                            $gapsRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
                        }
                    }
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $gapsRedirect, true, 302);
            exit;
        }

        // POST: Tabellen-Import Belegnummer-Konflikte entscheiden
        if (
            $page === 'buchhaltung-belege'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['crm_voucher_table_import_conflicts'])
            && MenuRegistry::canAccess($user, 'buchhaltung-belege')
        ) {
            $conflictRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import-conflicts';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $conflictRedirect, true, 302);
                exit;
            }
            $sessionKey = VoucherTableImportService::sessionKey();
            $staging = VoucherTableImportStagingStore::load($sessionKey);
            if ($staging === null) {
                Flash::set('error', 'Keine offene Tabellen-Prüfung.');
                header('Location: /app?page=buchhaltung-belege#dg-belege-table-import', true, 302);
                exit;
            }
            try {
                $result = VoucherTableImportService::applyNumberConflictActions(
                    $staging,
                    VoucherTableImportService::numberConflictActionsFromPost($_POST),
                    $sessionKey
                );
                if (!$result['ok']) {
                    Flash::set('error', (string) ($result['error'] ?? 'Nummernentscheidung fehlgeschlagen.'));
                } else {
                    $persisted = VoucherTableImportService::tryPersistIfReady(
                        is_array($result['staging'] ?? null) ? $result['staging'] : null,
                        (int) $user->id,
                        $sessionKey
                    );
                    if ($persisted !== null) {
                        Flash::set('success', (string) ($persisted['message'] ?? 'Entwürfe angelegt.'));
                        $conflictRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
                    } else {
                        $left = count(VoucherTableImportService::numberConflictReviewRows($result['staging']));
                        Flash::set(
                            'success',
                            sprintf(
                                'Nummernkonflikte: %d geändert, %d freigegeben, %d übersprungen%s.',
                                (int) ($result['remapped'] ?? 0),
                                (int) ($result['forced'] ?? 0),
                                (int) ($result['skipped'] ?? 0),
                                $left > 0
                                    ? (', noch ' . $left . ' offen')
                                    : ''
                            )
                        );
                        if ($left === 0) {
                            $conflictRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
                        }
                    }
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $conflictRedirect, true, 302);
            exit;
        }

        // POST: Tabellen-Import Kontakt-Prüfliste entscheiden
        if (
            $page === 'buchhaltung-belege'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['crm_voucher_table_import_contacts'])
            && MenuRegistry::canAccess($user, 'buchhaltung-belege')
        ) {
            $contactRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import-contacts';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $contactRedirect, true, 302);
                exit;
            }
            $sessionKey = VoucherTableImportService::sessionKey();
            $staging = VoucherTableImportStagingStore::load($sessionKey);
            if ($staging === null) {
                Flash::set('error', 'Keine offene Tabellen-Prüfung.');
                header('Location: /app?page=buchhaltung-belege#dg-belege-table-import', true, 302);
                exit;
            }
            try {
                $result = VoucherTableImportService::applyContactActions(
                    $staging,
                    VoucherTableImportService::contactActionsFromPost($_POST),
                    $sessionKey
                );
                if (!$result['ok']) {
                    Flash::set('error', (string) ($result['error'] ?? 'Kontaktentscheidung fehlgeschlagen.'));
                } else {
                    $persisted = VoucherTableImportService::tryPersistIfReady(
                        is_array($result['staging'] ?? null) ? $result['staging'] : null,
                        (int) $user->id,
                        $sessionKey
                    );
                    if ($persisted !== null) {
                        Flash::set('success', (string) ($persisted['message'] ?? 'Entwürfe angelegt.'));
                        $contactRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
                    } else {
                        $left = count(VoucherTableImportService::contactReviewRows($result['staging']));
                        Flash::set(
                            'success',
                            sprintf(
                                'Kontakte: %d zugeordnet, %d später, %d übersprungen%s.',
                                (int) ($result['assigned'] ?? 0),
                                (int) ($result['later'] ?? 0),
                                (int) ($result['skipped'] ?? 0),
                                $left > 0
                                    ? (', noch ' . $left . ' offen')
                                    : ''
                            )
                        );
                        if ($left === 0) {
                            $contactRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
                        }
                    }
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $contactRedirect, true, 302);
            exit;
        }

        // POST: Tabellen-Import Übersprungen-Liste (optional doch als Entwurf)
        if (
            $page === 'buchhaltung-belege'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['crm_voucher_table_import_skipped'])
            && MenuRegistry::canAccess($user, 'buchhaltung-belege')
        ) {
            $skippedRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import-skipped';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $skippedRedirect, true, 302);
                exit;
            }
            $sessionKey = VoucherTableImportService::sessionKey();
            $staging = VoucherTableImportStagingStore::load($sessionKey);
            if ($staging === null) {
                Flash::set('error', 'Keine offene Tabellen-Prüfung.');
                header('Location: /app?page=buchhaltung-belege#dg-belege-table-import', true, 302);
                exit;
            }
            try {
                $result = VoucherTableImportService::applySkippedActions(
                    $staging,
                    VoucherTableImportService::skippedActionsFromPost($_POST),
                    $sessionKey
                );
                if (!$result['ok']) {
                    Flash::set('error', (string) ($result['error'] ?? 'Freigabe fehlgeschlagen.'));
                } else {
                    $persisted = VoucherTableImportService::tryPersistIfReady(
                        is_array($result['staging'] ?? null) ? $result['staging'] : null,
                        (int) $user->id,
                        $sessionKey
                    );
                    if ($persisted !== null) {
                        Flash::set('success', (string) ($persisted['message'] ?? 'Entwürfe angelegt.'));
                        $skippedRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
                    } else {
                        $left = count(VoucherTableImportService::skippedReviewRows($result['staging']));
                        Flash::set(
                            'success',
                            sprintf(
                                'Übersprungene Zeilen: %d als Entwurf freigegeben%s.',
                                (int) ($result['forced'] ?? 0),
                                $left > 0
                                    ? (', noch ' . $left . ' sichtbar')
                                    : ''
                            )
                        );
                        if ($left === 0) {
                            $skippedRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
                        }
                    }
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $skippedRedirect, true, 302);
            exit;
        }

        // POST: Tabellen-Import optionale Anhänge (Dateiname enthält Belegnummer)
        if (
            $page === 'buchhaltung-belege'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['crm_voucher_table_import_attachments'])
            && MenuRegistry::canAccess($user, 'buchhaltung-belege')
        ) {
            $attachRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import-attachments';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $attachRedirect, true, 302);
                exit;
            }
            $sessionKey = VoucherTableImportService::sessionKey();
            $staging = VoucherTableImportStagingStore::load($sessionKey);
            if ($staging === null) {
                Flash::set('error', 'Keine offene Tabellen-Prüfung.');
                header('Location: /app?page=buchhaltung-belege#dg-belege-table-import', true, 302);
                exit;
            }
            try {
                $fileGroup = $_FILES['voucher_table_attachments'] ?? null;
                if (!is_array($fileGroup)) {
                    Flash::set('error', 'Keine Anhang-Datei hochgeladen.');
                    header('Location: ' . $attachRedirect, true, 302);
                    exit;
                }
                $result = VoucherTableImportService::stageAttachmentsFromUpload($fileGroup, $sessionKey);
                if (!$result['ok']) {
                    Flash::set('error', (string) ($result['error'] ?? 'Anhänge konnten nicht zugeordnet werden.'));
                } else {
                    $matched = (int) ($result['matched'] ?? 0);
                    $unmatched = (int) ($result['unmatched'] ?? 0);
                    $msg = sprintf(
                        'Anhänge: %d zugeordnet, %d ohne passende Belegnummer.',
                        $matched,
                        $unmatched
                    );
                    $extraErrors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
                    if ($extraErrors !== []) {
                        $msg .= ' ' . $extraErrors[0];
                    }
                    Flash::set($unmatched > 0 || $extraErrors !== [] ? 'warning' : 'success', $msg);
                    $persisted = VoucherTableImportService::tryPersistIfReady(
                        is_array($result['staging'] ?? null) ? $result['staging'] : null,
                        (int) $user->id,
                        $sessionKey
                    );
                    if ($persisted !== null) {
                        Flash::set('success', (string) ($persisted['message'] ?? 'Entwürfe angelegt.'));
                        $attachRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
                    }
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $attachRedirect, true, 302);
            exit;
        }

        // POST: Tabellen-Import-Staging verwerfen
        if (
            $page === 'buchhaltung-belege'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['crm_voucher_table_import_discard'])
            && MenuRegistry::canAccess($user, 'buchhaltung-belege')
        ) {
            $tableDiscardRedirect = '/app?page=buchhaltung-belege#dg-belege-table-import';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $tableDiscardRedirect, true, 302);
                exit;
            }
            VoucherTableImportStagingStore::clear(VoucherTableImportService::sessionKey());
            if (class_exists('InstallVoucherTableImporter')) {
                InstallVoucherTableImporter::clearPending();
            }
            VoucherOposCsvImportService::clearPending(true);
            Flash::set('success', 'Tabellen-Prüfung verworfen.');
            header('Location: ' . $tableDiscardRedirect, true, 302);
            exit;
        }

        // POST: Legacy OPOS-Direkt-Commit abfangen (kein stilles Anlegen mehr)
        if (
            $page === 'buchhaltung-belege'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['crm_opos_csv_commit'])
                || isset($_POST['crm_opos_csv_preview'])
            )
            && MenuRegistry::canAccess($user, 'buchhaltung-belege')
        ) {
            VoucherOposCsvImportService::clearPending(true);
            Flash::set(
                'error',
                'Bitte unter „Belege aus Tabelle importieren“ die Datei erneut prüfen. Sofortiges Anlegen von Entwürfen ist nicht mehr möglich.'
            );
            header('Location: /app?page=buchhaltung-belege#dg-belege-table-import', true, 302);
            exit;
        }

        // POST: Import-Review — geprüft / ausblenden / wieder anzeigen (ohne Buchung)
        if (
            $page === 'buchhaltung-belege'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST[VoucherImportReviewService::ACTION_MARK])
                || isset($_POST[VoucherImportReviewService::ACTION_HIDE])
                || isset($_POST[VoucherImportReviewService::ACTION_REOPEN])
            )
            && MenuRegistry::canAccess($user, 'buchhaltung-belege')
        ) {
            $reviewRedirect = '/app?page=buchhaltung-belege#dg-belege-import-review';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: ' . $reviewRedirect, true, 302);
                exit;
            }
            $reviewVoucherId = (int) ($_POST['voucher_id'] ?? 0);
            try {
                if (isset($_POST[VoucherImportReviewService::ACTION_MARK])) {
                    VoucherImportReviewService::markReviewed($reviewVoucherId, $user->id);
                    Flash::set('success', 'Import-Entwurf als geprüft markiert — nicht gebucht.');
                } elseif (isset($_POST[VoucherImportReviewService::ACTION_HIDE])) {
                    VoucherImportReviewService::hideFromReview($reviewVoucherId, $user->id);
                    Flash::set('success', 'Import-Entwurf ausgeblendet — nicht gebucht.');
                } else {
                    VoucherImportReviewService::reopen($reviewVoucherId, $user->id);
                    Flash::set('success', 'Import-Entwurf wieder in der offenen Prüfung.');
                    $reviewRedirect = '/app?page=buchhaltung-belege&'
                        . VoucherImportReviewService::STATUS_PARAM . '=' . VoucherImportReviewService::STATUS_OPEN
                        . '#dg-belege-import-review';
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $reviewRedirect, true, 302);
            exit;
        }

        // GET: Beleg-Datei anzeigen / herunterladen
        if (
            $page === 'buchhaltung-beleg-form'
            && ($_GET['action'] ?? '') === 'beleg-file'
            && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')
        ) {
            $fileMeta = VoucherFileStorage::resolveForDownload((int) ($_GET['file'] ?? 0));
            if ($fileMeta === null) {
                http_response_code(404);
                exit('Datei nicht gefunden.');
            }
            $inline = ($_GET['disp'] ?? '') !== 'download';
            $safeName = str_replace(['"', "\r", "\n"], '', $fileMeta['name']);
            header('Content-Type: ' . $fileMeta['mime']);
            header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $safeName . '"');
            header('Content-Length: ' . (string) filesize($fileMeta['path']));
            header('X-Content-Type-Options: nosniff');
            readfile($fileMeta['path']);
            exit;
        }

        // POST: Kontakt-Stammdaten aus Beleg-Import ergänzen (nur leere Felder)
        if (
            $page === 'buchhaltung-beleg-form'
            && ($_GET['action'] ?? '') === 'contact-patch'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')
        ) {
            header('Content-Type: application/json; charset=utf-8');
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Keine Berechtigung bzw. ungültiges Formular.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $contactId = (int) ($_POST['contact_id'] ?? 0);
            if ($contactId < 1) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Kein Kontakt ausgewählt.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            try {
                $updated = ContactRepository::patchMasterDataIfEmpty($contactId, [
                    'tax_number' => (string) ($_POST['tax_number'] ?? ''),
                    'vat_id' => (string) ($_POST['vat_id'] ?? ''),
                    'commercial_register' => (string) ($_POST['commercial_register'] ?? ''),
                    'weee_registration' => (string) ($_POST['weee_registration'] ?? ''),
                    'supplier_customer_number' => (string) ($_POST['supplier_customer_number'] ?? ''),
                    'website' => (string) ($_POST['website'] ?? ''),
                    'phone_1' => (string) ($_POST['phone_1'] ?? ''),
                    'address1_street' => (string) ($_POST['address1_street'] ?? ''),
                    'address1_postal' => (string) ($_POST['address1_postal'] ?? ''),
                    'address1_city' => (string) ($_POST['address1_city'] ?? ''),
                ]);
                echo json_encode(['success' => true, 'updated' => $updated], JSON_UNESCAPED_UNICODE);
            } catch (Throwable $e) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }

        // POST: Beleg-Datei löschen
        if (
            $page === 'buchhaltung-beleg-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['voucher_file_delete'])
            && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')
        ) {
            $fileId = (int) ($_POST['file_id'] ?? 0);
            $backVoucherId = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                $fileMeta = VoucherFileStorage::resolveForDownload($fileId);
                if ($fileMeta !== null) {
                    $backVoucherId = $fileMeta['voucher_id'];
                    VoucherFileStorage::deleteFile($fileId);
                    Flash::set('success', HrUiText::message('Datei gelöscht.'));
                }
            }
            header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $backVoucherId, true, 302);
            exit;
        }

        // POST: Beleg speichern
        if (
            $page === 'buchhaltung-beleg-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['voucher_save'])
            && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=buchhaltung-belege', true, 302);
                exit;
            }
            if (!RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung zum Bearbeiten.'));
                header('Location: /app?page=buchhaltung-belege', true, 302);
                exit;
            }
            $editId = (int) ($_POST['id'] ?? 0);
            $postedVoucherId = $editId;
            $draftVoucherId = (int) ($_POST['draft_voucher_id'] ?? 0);
            if ($editId < 1 && $draftVoucherId > 0) {
                $editId = $draftVoucherId;
            }
            $previousStatus = '';
            if ($editId > 0) {
                $beforeSave = VoucherRepository::findById($editId);
                if ($beforeSave !== null) {
                    $previousStatus = VoucherDocumentStatus::sanitize((string) ($beforeSave['document_status'] ?? ''));
                }
            }
            try {
                $beforeSave = $editId > 0 ? VoucherRepository::findById($editId) : null;
                if (
                    VoucherDocumentRevisionService::isImmutable($beforeSave)
                    && is_array($beforeSave)
                    && !VoucherDocumentRevisionService::isStatusOnlyChange($beforeSave, $_POST)
                ) {
                    $revision = VoucherDocumentRevisionService::reviseInsteadOfOverwrite(
                        $editId,
                        $_POST,
                        $user->id
                    );
                    Flash::set('success', $revision['message']);
                    header(
                        'Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . (int) $revision['new_id'],
                        true,
                        302
                    );
                    exit;
                }
                $newId = VoucherRepository::save($_POST, $editId > 0 ? $editId : null, $user->id);
                $uploadWarning = '';
                if (isset($_FILES['voucher_files']) && is_array($_FILES['voucher_files'])) {
                    try {
                        VoucherFileStorage::processUploads($newId, $_FILES['voucher_files'], $user->id);
                    } catch (Throwable $fileError) {
                        $uploadWarning = ' Hinweis zum Datei-Upload: ' . $fileError->getMessage();
                    }
                }
                $stockWarnings = StockReservationService::takeLastWarnings();
                $stockNote = $stockWarnings !== [] ? ' ' . implode(' ', $stockWarnings) : '';
                if ($uploadWarning !== '' || $stockNote !== '') {
                    Flash::set('warning', AccountingUiText::message('Beleg gespeichert.' . $uploadWarning . $stockNote));
                } else {
                    Flash::set('success', AccountingUiText::message('Beleg gespeichert.'));
                }
                $savedRow = VoucherRepository::findById($newId);
                $savedKind = VoucherDocumentKind::sanitize((string) ($savedRow['document_kind'] ?? $_POST['document_kind'] ?? ''));
                $savedStatus = VoucherDocumentStatus::sanitize((string) ($savedRow['document_status'] ?? $_POST['document_status'] ?? ''));
                $wantPrint = isset($_POST['voucher_save_and_print']) || isset($_POST['voucher_save_print']);

                // Angebot → angenommen: Auftragsbestätigung falls sie fehlt, Auftrag auf Planung
                if (
                    !$wantPrint
                    && $savedKind === VoucherDocumentKind::OFFER
                    && $savedStatus === VoucherDocumentStatus::ACCEPTED
                    && $previousStatus !== VoucherDocumentStatus::ACCEPTED
                    && !VoucherDocumentStatus::isClosed($previousStatus)
                ) {
                    $accepted = OfferAcceptanceMailService::completeCrmAcceptance($newId, (int) $user->id);
                    $confirmId = (int) ($accepted['confirmation_id'] ?? 0);
                    if ($confirmId > 0) {
                        $planningNote = '';
                        if (($accepted['fulfillment_status'] ?? '') === OrderJobService::planningStatusKey()) {
                            $planningNote = ' Der Auftrag steht auf '
                                . OrderJobService::catalogStatusLabel((string) $accepted['fulfillment_status'])
                                . '.';
                        }
                        Flash::set('success', 'Angebot angenommen. Die Auftragsbestätigung ist angelegt.' . $planningNote);
                        header(
                            'Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $confirmId,
                            true,
                            302
                        );
                        exit;
                    }
                    Flash::set('success', 'Angebot als angenommen gespeichert — bitte Auftragsbestätigung prüfen/speichern.');
                    header(
                        'Location: ' . VoucherDocumentChain::orderConfirmationFollowUpUrl($newId),
                        true,
                        302
                    );
                    exit;
                }

                // Neue manuelle Auftragsbestätigung → sofort Druck/Unterschrift
                if ($wantPrint || ($postedVoucherId < 1 && $savedKind === VoucherDocumentKind::ORDER_CONFIRMATION)) {
                    header(
                        'Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $newId . '&download=print',
                        true,
                        302
                    );
                    exit;
                }
                header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $newId, true, 302);
                exit;
            } catch (Throwable $e) {
                $contentTemplate = 'modules/buchhaltung-beleg-form';
                $belegeFormFocus = VoucherBelegeBoard::sanitizeFocus((string) ($_POST['focus'] ?? $_GET['focus'] ?? ''));
                $title = $editId > 0
                    ? AccountingUiText::shown('Beleg bearbeiten')
                    : ($belegeFormFocus === VoucherBelegeBoard::FOCUS_DIENSTLEISTUNGEN
                        ? AccountingUiText::shown('Neues Auftrag/Angebot')
                        : AccountingUiText::shown('Neuer Beleg'));
                $currentPage = 'buchhaltung-belege';
                $voucherId = $editId > 0 ? $editId : null;
                $form = array_merge(VoucherRepository::emptyForm(), $_POST);
                if ($editId > 0) {
                    $form['files'] = VoucherFileStorage::listForVoucher($editId);
                }
                $formError = $e->getMessage();
                Flash::set('error', AccountingUiText::message('Beleg nicht gespeichert: ' . $e->getMessage()));
                $flash = Flash::get();
                $chartOfAccountsConfig = ChartOfAccountsSettings::forForm();
                $dbConfig = DatabaseSettings::forForm();
                $dbConnected = Database::isConfigured();
                try {
                    if ($dbConnected) {
                        Database::pdo()->query('SELECT 1');
                    }
                } catch (Throwable) {
                    $dbConnected = false;
                }
                $voucherChain = ['documents' => [], 'current_id' => 0];
                $followUpKinds = [];
                $chainSummary = null;
                $calendarAreas = CalendarStaffRepository::getAreas();
                View::render('layout/app', compact(
                    'title', 'user', 'navMode', 'departments', 'contentTemplate', 'area', 'dept',
                    'menuItems', 'settingsItem', 'dienstleistungenSection', 'hrSection', 'lohnSection', 'warenwirtschaftSection', 'buchhaltungSection', 'registerkasseSection', 'websiteSection', 'kommunikationSection', 'kdvSection',
                    'currentPage', 'settingsNav', 'settingsSelection',
                    'flash', 'dbConfig', 'dbConnected', 'canEdit', 'sidebarItems', 'voucherId', 'form', 'formError',
                    'chartOfAccountsConfig', 'voucherChain', 'followUpKinds', 'chainSummary', 'calendarAreas',
                    'belegeFormFocus'
                ));
                break;
            }
        }

        $guardWebsitePost = static function () use ($user, $page): void {
            if (!MenuRegistry::canAccess($user, $page)) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', WebsiteUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=' . $page, true, 302);
                exit;
            }
            if (!RoleResolver::canEdit($user)) {
                Flash::set('error', WebsiteUiText::message('Keine Berechtigung zum Bearbeiten.'));
                header('Location: /app?page=' . $page, true, 302);
                exit;
            }
        };

        // Image upload for website builder → Mediathek (öffentlich über /app/media)
        if ($page === 'website-seite-form' && $action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['website_image_upload'])) {
            $guardWebsitePost();
            header('Content-Type: application/json; charset=utf-8');
            try {
                if (empty($_FILES['file']) || (int) ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('Upload fehlgeschlagen.');
                }
                MediaRepository::ensureTables();
                $mediaId = MediaId::generate();
                $stored = MediaStorage::storeUpload($mediaId, $_FILES['file']);
                $stored['source_note'] = 'Website-Builder';
                $stored['title'] = pathinfo((string) ($stored['original_name'] ?? ''), PATHINFO_FILENAME);
                $stored['alt_text'] = '';
                MediaRepository::insert($mediaId, $stored, $user->id);
                echo json_encode([
                    'url' => MediaStorage::publicUrl($mediaId),
                    'media_id' => $mediaId,
                    'alt' => (string) ($stored['alt_text'] ?? ''),
                ], JSON_UNESCAPED_UNICODE);
            } catch (Throwable $e) {
                http_response_code(400);
                echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            }
            exit;
        }

        if ($page === 'website-seite-form' && $_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['website_page_save']) || isset($_POST['website_page_delete']))) {
            $guardWebsitePost();
            $editId = (int) ($_POST['id'] ?? 0);
            try {
                if (isset($_POST['website_page_delete']) && $editId > 0) {
                    WebsitePageRepository::delete($editId);
                    Flash::set('success', WebsiteUiText::message('Seite gelöscht.'));
                    header('Location: /app?page=website-seiten', true, 302);
                    exit;
                }
                $newId = WebsitePageRepository::save($_POST, $editId > 0 ? $editId : null, $user->id);
                Flash::set('success', WebsiteUiText::message('Seite gespeichert.'));
                header('Location: /app?page=website-seite-form&action=edit&id=' . $newId, true, 302);
                exit;
            } catch (Throwable $e) {
                $contentTemplate = 'modules/website-seite-form';
                $title = $editId > 0 ? WebsiteUiText::shown('Seite bearbeiten') : WebsiteUiText::shown('Neue Seite');
                $currentPage = 'website-seite-form';
                $websitePageId = $editId > 0 ? $editId : null;
                $form = [
                    'title' => (string) ($_POST['title'] ?? ''),
                    'slug' => (string) ($_POST['slug'] ?? ''),
                    'status' => (string) ($_POST['status'] ?? 'draft'),
                    'layout' => json_decode((string) ($_POST['layout'] ?? ''), true) ?: WebsitePageRepository::emptyLayout(),
                ];
                $formError = $e->getMessage();
                $websiteFormOptions = WebsiteFormRepository::listPublishedOptions();
            }
        }

        if (
            $page === 'website-seiten'
            && $_SERVER['REQUEST_METHOD'] === 'GET'
            && isset($_GET['legal_ensure'])
            && Database::isConfigured()
            && MenuRegistry::canAccess($user, 'website-seiten')
        ) {
            $legalSlug = preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string) $_GET['legal_ensure']))) ?? '';
            if ($legalSlug !== '' && in_array($legalSlug, LegalPageGenerator::legalSlugs(), true)) {
                try {
                    $legalPageId = LegalPageGenerator::ensurePage($legalSlug, $user->id);
                    if ($legalPageId !== null && $legalPageId > 0) {
                        Flash::set('success', WebsiteUiText::message('Pflichtseite angelegt — bitte Inhalt prüfen und anpassen.'));
                        header('Location: /app?page=website-seite-form&action=edit&id=' . $legalPageId, true, 302);
                        exit;
                    }
                } catch (Throwable $e) {
                    Flash::set('error', WebsiteUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=website-seiten', true, 302);
            exit;
        }

        if ($page === 'website-seiten' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['website_bootstrap_defaults'])) {
            $guardWebsitePost();
            try {
                $overwrite = !empty($_POST['bootstrap_overwrite']);
                // Wartungsmodus nur über das eigene Formular (name=enabled) — Bootstrap ändert ihn nicht.
                $result = WebsiteBootstrapService::bootstrap($user->id, [
                    'overwrite' => $overwrite,
                    'maintenance' => false,
                ]);
                $summary = [];
                foreach ($result['legal'] as $legalPage) {
                    $summary[] = $legalPage['title'] . ': ' . $legalPage['action'];
                }
                if (is_array($result['homepage'])) {
                    $summary[] = 'Startseite: ' . $result['homepage']['action'];
                }
                if (is_array($result['contact_page'])) {
                    $summary[] = 'Kontakt: ' . $result['contact_page']['action'];
                }
                if (is_array($result['terminkalender_page'])) {
                    $summary[] = 'Terminkalender: ' . $result['terminkalender_page']['action'];
                }
                Flash::set('success', WebsiteUiText::message('Pflichtseiten eingerichtet. ' . implode(' · ', $summary)));
            } catch (Throwable $e) {
                Flash::set('error', WebsiteUiText::message($e->getMessage()));
            }
            header('Location: /app?page=website-seiten', true, 302);
            exit;
        }

        if ($page === 'website-seiten' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['website_maintenance_save'])) {
            $guardWebsitePost();
            try {
                $upload = null;
                if (!empty($_FILES['maintenance_image']) && is_array($_FILES['maintenance_image'])) {
                    $upload = $_FILES['maintenance_image'];
                }
                WebsiteMaintenanceSettings::save($_POST, $upload, $user->id);
                Flash::set('success', WebsiteUiText::message('Wartungsmodus gespeichert.'));
            } catch (Throwable $e) {
                Flash::set('error', WebsiteUiText::message($e->getMessage()));
            }
            header('Location: /app?page=website-seiten', true, 302);
            exit;
        }

        // IM10: Website-Import Freigabe (Übernehmen / Verwerfen / Bearbeiten)
        if (
            $page === 'website-import-freigabe'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (
                isset($_POST['crm_website_import_accept'])
                || isset($_POST['crm_website_import_accept_one'])
                || isset($_POST['crm_website_import_reject'])
                || isset($_POST['crm_website_import_reject_one'])
                || isset($_POST['crm_website_import_update'])
                || isset($_POST['crm_website_import_update_one'])
            )
        ) {
            $guardWebsitePost();
            ImportFreigabeHub::ensureVisible();
            $redirectFreigabe = WebsiteImportStagingService::pageHref();
            $titlesRaw = is_array($_POST['titles'] ?? null) ? $_POST['titles'] : [];
            $slugsRaw = is_array($_POST['slugs'] ?? null) ? $_POST['slugs'] : [];
            $titles = [];
            $slugs = [];
            foreach ($titlesRaw as $tid => $tval) {
                $titles[(string) $tid] = (string) $tval;
            }
            foreach ($slugsRaw as $sid => $sval) {
                $slugs[(string) $sid] = (string) $sval;
            }

            $selectedIds = [];
            if (isset($_POST['crm_website_import_accept_one']) || isset($_POST['crm_website_import_reject_one']) || isset($_POST['crm_website_import_update_one'])) {
                $one = (string) (
                    $_POST['crm_website_import_accept_one']
                    ?? $_POST['crm_website_import_reject_one']
                    ?? $_POST['crm_website_import_update_one']
                    ?? ''
                );
                if (trim($one) !== '') {
                    $selectedIds[] = trim($one);
                }
            } else {
                $rawIds = is_array($_POST['website_import_ids'] ?? null) ? $_POST['website_import_ids'] : [];
                foreach ($rawIds as $rid) {
                    $rid = trim((string) $rid);
                    if ($rid !== '') {
                        $selectedIds[] = $rid;
                    }
                }
            }

            try {
                if (isset($_POST['crm_website_import_update']) || isset($_POST['crm_website_import_update_one'])) {
                    $ids = $selectedIds;
                    if ($ids === [] && isset($_POST['crm_website_import_update'])) {
                        $ids = array_values(array_unique(array_merge(array_keys($titles), array_keys($slugs))));
                    }
                    $updated = 0;
                    foreach ($ids as $pid) {
                        $fields = [];
                        if (isset($titles[$pid])) {
                            $fields['title'] = $titles[$pid];
                        }
                        if (isset($slugs[$pid])) {
                            $fields['slug'] = $slugs[$pid];
                        }
                        if ($fields === []) {
                            continue;
                        }
                        $upd = WebsiteImportStagingService::updatePageMeta($pid, $fields);
                        if (!$upd['ok']) {
                            throw new RuntimeException(KdvUiText::message((string) ($upd['error'] ?? 'Speichern fehlgeschlagen.')));
                        }
                        $updated++;
                    }
                    Flash::set('success', KdvUiText::message($updated === 1
                        ? 'Vorschlag gespeichert.'
                        : $updated . ' Vorschläge gespeichert.'));
                } elseif (isset($_POST['crm_website_import_reject']) || isset($_POST['crm_website_import_reject_one'])) {
                    $rej = WebsiteImportStagingService::rejectPages($selectedIds);
                    if (!$rej['ok']) {
                        throw new RuntimeException(KdvUiText::message((string) ($rej['error'] ?? 'Verwerfen fehlgeschlagen.')));
                    }
                    $n = (int) ($rej['rejected'] ?? 0);
                    Flash::set('success', KdvUiText::message($n === 1
                        ? '1 Vorschlag verworfen.'
                        : $n . ' Vorschläge verworfen.'));
                } else {
                    $acc = WebsiteImportStagingService::acceptPages($selectedIds, [
                        'user_id' => (int) ($user->id ?? 0),
                        'titles' => $titles,
                        'slugs' => $slugs,
                    ]);
                    if (!$acc['ok']) {
                        throw new RuntimeException(KdvUiText::message((string) ($acc['error'] ?? 'Übernehmen fehlgeschlagen.')));
                    }
                    $n = (int) ($acc['accepted'] ?? 0);
                    Flash::set(
                        'success',
                        KdvUiText::message(
                            ($n === 1
                                ? '1 Seite als Entwurf übernommen.'
                                : $n . ' Seiten als Entwurf übernommen.')
                            . ' Wartungsmodus unverändert — Veröffentlichung nur unter Website → Seiten.'
                        )
                    );
                    if ($n > 0) {
                        $redirectFreigabe = '/app?page=website-seiten';
                    }
                }
            } catch (Throwable $e) {
                Flash::set('error', KdvUiText::message($e->getMessage()));
            }
            header('Location: ' . $redirectFreigabe, true, 302);
            exit;
        }

        if ($page === 'support-freigabe' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::isAdmin($user) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=support-freigabe', true, 302);
                exit;
            }
            try {
                if (isset($_POST['support_access_stop'])) {
                    SupportAccessService::stop($user->id, 'manual');
                    Flash::set('success', KdvUiText::message('Support-Freigabe beendet.'));
                } elseif (isset($_POST['support_access_start'])) {
                    $hours = (int) ($_POST['duration_hours'] ?? SupportAccessService::DEFAULT_HOURS);
                    $screen = !empty($_POST['screen_share']);
                    $started = SupportAccessService::start($hours, $user->id, $screen);
                    Flash::set('success', KdvUiText::message('Support-Freigabe gestartet (' . $hours . ' Std.).'));
                    $supportTokenOnce = $started['token'];
                }
            } catch (Throwable $e) {
                Flash::set('error', KdvUiText::message($e->getMessage()));
            }
            if (!isset($supportTokenOnce)) {
                header('Location: /app?page=support-freigabe', true, 302);
                exit;
            }
        }

        if ($page === 'website-menu' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['website_menu_save'])) {
            $guardWebsitePost();
            try {
                WebsiteSettings::saveMenu($_POST);
                Flash::set('success', WebsiteUiText::message('Menü gespeichert.'));
            } catch (Throwable $e) {
                Flash::set('error', WebsiteUiText::message($e->getMessage()));
            }
            header('Location: /app?page=website-menu', true, 302);
            exit;
        }

        if ($page === 'website-chrome' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['website_chrome_save'])) {
            $guardWebsitePost();
            try {
                WebsiteSettings::saveChrome($_POST);
                Flash::set('success', WebsiteUiText::message('Kopf und Fuß gespeichert.'));
            } catch (Throwable $e) {
                Flash::set('error', WebsiteUiText::message($e->getMessage()));
            }
            header('Location: /app?page=website-chrome', true, 302);
            exit;
        }

        if ($page === 'website-formular-form' && $_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['website_form_save']) || isset($_POST['website_form_delete']))) {
            $guardWebsitePost();
            $editFormId = (int) ($_POST['id'] ?? 0);
            try {
                if (isset($_POST['website_form_delete']) && $editFormId > 0) {
                    WebsiteFormRepository::delete($editFormId);
                    Flash::set('success', WebsiteUiText::message('Formular gelöscht.'));
                    header('Location: /app?page=website-formulare', true, 302);
                    exit;
                }
                $newFormId = WebsiteFormRepository::save($_POST, $editFormId > 0 ? $editFormId : null, $user->id);
                Flash::set('success', WebsiteUiText::message('Formular gespeichert.'));
                header('Location: /app?page=website-formular-form&action=edit&id=' . $newFormId, true, 302);
                exit;
            } catch (Throwable $e) {
                $contentTemplate = 'modules/website-formular-form';
                $title = $editFormId > 0 ? WebsiteUiText::shown('Formular bearbeiten') : WebsiteUiText::shown('Neues Formular');
                $currentPage = 'website-formular-form';
                $websiteFormId = $editFormId > 0 ? $editFormId : null;
                $form = [
                    'title' => (string) ($_POST['title'] ?? ''),
                    'status' => (string) ($_POST['status'] ?? 'draft'),
                    'definition' => json_decode((string) ($_POST['definition'] ?? ''), true) ?: WebsiteFormRepository::emptyDefinition(),
                ];
                $formError = $e->getMessage();
            }
        }

        if ($page === 'website-formular-inbox' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['website_form_submission_create_contact'])) {
            $guardWebsitePost();
            $inboxFormId = (int) ($_GET['id'] ?? $_POST['form_id'] ?? 0);
            $subId = (int) ($_POST['submission_id'] ?? 0);
            $redirect = '/app?page=website-formular-inbox&id=' . $inboxFormId . ($subId > 0 ? '&submission=' . $subId : '');
            try {
                $submission = $subId > 0 ? WebsiteFormSubmissionRepository::find($subId) : null;
                if ($submission === null || (int) ($submission['form_id'] ?? 0) !== $inboxFormId) {
                    throw new InvalidArgumentException('Einsendung nicht gefunden.');
                }
                $result = PostMailLinkService::createAndLinkFromSubmission($user, $subId);
                Flash::set(
                    'success',
                    WebsiteUiText::message(
                        !empty($result['created'])
                            ? 'Kunde angelegt und mit der Einsendung verknüpft.'
                            : 'Vorhandener Kunde mit dieser E-Mail verknüpft.'
                    )
                );
            } catch (Throwable $e) {
                Flash::set('error', WebsiteUiText::message($e->getMessage()));
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        if ($page === 'website-formular-inbox' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['website_form_submission_delete'])) {
            $guardWebsitePost();
            $inboxFormId = (int) ($_GET['id'] ?? $_POST['form_id'] ?? 0);
            $subId = (int) ($_POST['submission_id'] ?? 0);
            if ($subId > 0) {
                WebsiteFormSubmissionRepository::delete($subId);
                Flash::set('success', WebsiteUiText::message('Einsendung gelöscht.'));
            }
            header('Location: /app?page=website-formular-inbox&id=' . $inboxFormId, true, 302);
            exit;
        }

        if ($page === 'website-design' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['website_design_save'])) {
            $guardWebsitePost();
            try {
                WebsiteSettings::saveDesign($_POST);
                Flash::set('success', WebsiteUiText::message('Website-Design gespeichert.'));
            } catch (Throwable $e) {
                Flash::set('error', WebsiteUiText::message($e->getMessage()));
            }
            header('Location: /app?page=website-design', true, 302);
            exit;
        }

        // POST: Ausgangsbeleg per E-Mail senden
        if (
            $page === 'buchhaltung-beleg-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['voucher_email_send'])
            && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')
        ) {
            $voucherId = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    VoucherDocumentMailService::send(
                        $voucherId,
                        (string) ($_POST['email_to'] ?? ''),
                        (string) ($_POST['email_subject'] ?? ''),
                        (string) ($_POST['email_intro'] ?? ''),
                        $user,
                        !empty($_POST['email_mark_sent']),
                        !empty($_POST['email_attach_document']),
                    );
                    Flash::set('success', CommunicationUiText::message('Dokument per E-Mail versendet.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId, true, 302);
            exit;
        }

        // POST: Teilzahlung erfassen
        if (
            $page === 'buchhaltung-beleg-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['voucher_payment_add'])
            && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')
        ) {
            $voucherId = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    $amount = round((float) str_replace(',', '.', (string) ($_POST['payment_new_amount'] ?? '0')), 2);
                    VoucherPaymentRepository::addPayment(
                        $voucherId,
                        $amount,
                        (string) ($_POST['payment_new_date'] ?? ''),
                        (string) ($_POST['payment_new_method'] ?? VoucherPaymentRepository::METHOD_BANK),
                        (string) ($_POST['payment_new_reference'] ?? ''),
                        null,
                        null,
                        $user->id,
                        max(0, (int) ($_POST['payment_new_cash_register_id'] ?? 0)) ?: null,
                    );
                    Flash::set('success', 'Zahlung erfasst.');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId, true, 302);
            exit;
        }

        // POST: Teilzahlung löschen
        if (
            $page === 'buchhaltung-beleg-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['voucher_payment_delete'])
            && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')
        ) {
            $voucherId = (int) ($_POST['id'] ?? 0);
            $paymentId = (int) ($_POST['payment_id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    VoucherPaymentRepository::deletePayment($paymentId, $voucherId);
                    Flash::set('success', CashRegisterUiText::message('Zahlung entfernt.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId, true, 302);
            exit;
        }

        // POST: Mahnung senden
        if (
            $page === 'buchhaltung-beleg-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['voucher_dunning_send'])
            && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')
        ) {
            $voucherId = (int) ($_POST['id'] ?? 0);
            $level = max(1, (int) ($_POST['dunning_level'] ?? 0));
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    DunningService::sendLevel($voucherId, $level, $user);
                    Flash::set('success', 'Mahnung versendet.');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId, true, 302);
            exit;
        }

        // POST: Dokumentstatus schnell ändern (Workflow)
        if (
            $page === 'buchhaltung-beleg-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['voucher_status_change'])
            && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')
        ) {
            $voucherId = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId, true, 302);
                exit;
            }
            try {
                $before = VoucherRepository::findById($voucherId);
                $previousStatus = $before !== null
                    ? VoucherDocumentStatus::sanitize((string) ($before['document_status'] ?? ''))
                    : '';
                $kind = $before !== null
                    ? VoucherDocumentKind::sanitize((string) ($before['document_kind'] ?? ''))
                    : '';
                $newStatus = VoucherDocumentStatus::sanitize((string) ($_POST['document_status'] ?? ''));
                VoucherRepository::updateDocumentStatus($voucherId, $newStatus, $user->id, 'workflow');
                $stockWarnings = StockReservationService::takeLastWarnings();
                if (
                    $kind === VoucherDocumentKind::OFFER
                    && $newStatus === VoucherDocumentStatus::ACCEPTED
                    && $previousStatus !== VoucherDocumentStatus::ACCEPTED
                ) {
                    $accepted = OfferAcceptanceMailService::completeCrmAcceptance($voucherId, (int) $user->id);
                    $confirmId = (int) ($accepted['confirmation_id'] ?? 0);
                    $planningNote = '';
                    if (($accepted['fulfillment_status'] ?? '') === OrderJobService::planningStatusKey()) {
                        $planningNote = ' Der Auftrag steht auf '
                            . OrderJobService::catalogStatusLabel((string) $accepted['fulfillment_status'])
                            . '.';
                    }
                    if ($confirmId > 0) {
                        Flash::set(
                            $stockWarnings !== [] ? 'warning' : 'success',
                            'Angebot angenommen. Die Auftragsbestätigung ist angelegt.'
                                . $planningNote
                                . ($stockWarnings !== [] ? ' ' . implode(' ', $stockWarnings) : '')
                        );
                        header(
                            'Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $confirmId,
                            true,
                            302
                        );
                        exit;
                    }
                    Flash::set(
                        $stockWarnings !== [] ? 'warning' : 'success',
                        'Angebot als angenommen markiert — bitte Auftragsbestätigung prüfen/speichern.'
                            . ($stockWarnings !== [] ? ' ' . implode(' ', $stockWarnings) : '')
                    );
                    header(
                        'Location: ' . VoucherDocumentChain::orderConfirmationFollowUpUrl($voucherId),
                        true,
                        302
                    );
                    exit;
                }
                if ($stockWarnings !== []) {
                    Flash::set('warning', 'Dokumentstatus aktualisiert. ' . implode(' ', $stockWarnings));
                } else {
                    Flash::set('success', 'Dokumentstatus aktualisiert.');
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId, true, 302);
            exit;
        }

        // POST: Überweisung aus Beleg vorbereiten
        if (
            $page === 'buchhaltung-beleg-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['voucher_transfer_prepare'])
            && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')
        ) {
            $voucherId = (int) ($_POST['id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId, true, 302);
                exit;
            }
            try {
                $existing = BankTransferRepository::findByVoucher($voucherId);
                $transferId = $existing !== null
                    ? (int) $existing['id']
                    : BankTransferRepository::prepareFromVoucher($voucherId, $user->id);
                Flash::set('success', $existing !== null
                    ? 'Überweisung ist bereits vorbereitet.'
                    : 'Überweisung vorbereitet.');
                header('Location: /app?page=buchhaltung-ueberweisungen&open=' . $transferId . '#transfer-' . $transferId, true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId, true, 302);
                exit;
            }
        }

        // POST: Überweisung Status ändern / löschen
        if (
            $page === 'buchhaltung-ueberweisungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'buchhaltung-ueberweisungen')
        ) {
            $transferId = (int) ($_POST['transfer_id'] ?? 0);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } elseif (isset($_POST['transfer_mark_executed'])) {
                try {
                    VoucherSettlementService::settleFromTransfer($transferId);
                    Flash::set('success', AccountingUiText::message('Überweisung ausgeführt — Beleg als bezahlt verbucht.'));
                } catch (Throwable $e) {
                    Flash::set('error', 'Ausführung fehlgeschlagen: ' . $e->getMessage());
                }
            } elseif (isset($_POST['transfer_mark_prepared'])) {
                BankTransferRepository::markPrepared($transferId);
                Flash::set('success', AccountingUiText::message('Überweisung zurück auf „vorbereitet“ gesetzt.'));
            } elseif (isset($_POST['transfer_delete'])) {
                BankTransferRepository::delete($transferId);
                Flash::set('success', AccountingUiText::message('Überweisung gelöscht.'));
            }
            header('Location: /app?page=buchhaltung-ueberweisungen', true, 302);
            exit;
        }

        // POST: Anlagenbuch Liste — Beleg-Vorschlag ablehnen (legt nichts an)
        if (
            $page === 'buchhaltung-anlagenbuch'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'buchhaltung-anlagenbuch')
            && isset($_POST['fixed_asset_voucher_reject'])
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: /app?page=buchhaltung-anlagenbuch', true, 302);
                exit;
            }
            try {
                FixedAssetService::rejectVoucherSuggestion((int) ($_POST['voucher_id'] ?? 0));
                Flash::set('success', AccountingUiText::message('Vorschlag nicht übernommen — keine Anlagenkarte angelegt.'));
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: /app?page=buchhaltung-anlagenbuch', true, 302);
            exit;
        }

        // POST: Anlagenbuch — AfA-Vorschau freigeben (Ledger source=depreciation)
        if (
            $page === 'buchhaltung-anlagenbuch'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'buchhaltung-anlagenbuch')
            && isset($_POST['fixed_asset_afa_post'])
        ) {
            $afaYearRedirect = (int) ($_POST['afa_year'] ?? date('Y'));
            if ($afaYearRedirect < 1900 || $afaYearRedirect > 2100) {
                $afaYearRedirect = (int) date('Y');
            }
            $afaRedirect = '/app?page=buchhaltung-anlagenbuch&afa_year=' . $afaYearRedirect;
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . $afaRedirect, true, 302);
                exit;
            }
            try {
                $posted = FixedAssetDepreciationPostingService::postAsset(
                    (int) ($_POST['asset_id'] ?? 0),
                    $afaYearRedirect,
                    (int) $user->id
                );
                Flash::set(
                    'success',
                    'Abschreibung gebucht ('
                    . number_format((float) ($posted['amount'] ?? 0), 2, ',', '.')
                    . ' €, Stapel #'
                    . (int) ($posted['manual_batch_id'] ?? 0)
                    . ').'
                );
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $afaRedirect, true, 302);
            exit;
        }

        // POST: Anlagenbuch — Abgang/Verkauf freigeben (Ledger source=asset_disposal)
        if (
            $page === 'buchhaltung-anlagenbuch-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'buchhaltung-anlagenbuch-form')
            && isset($_POST['fixed_asset_disposal_post'])
        ) {
            $disposalAssetId = (int) ($_POST['asset_id'] ?? 0);
            $disposalRedirect = '/app?page=buchhaltung-anlagenbuch-form&action=edit&id=' . max(0, $disposalAssetId);
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: ' . ($disposalAssetId > 0 ? $disposalRedirect : '/app?page=buchhaltung-anlagenbuch'), true, 302);
                exit;
            }
            try {
                $posted = FixedAssetDisposalPostingService::post(
                    $disposalAssetId,
                    [
                        'disposal_date' => (string) ($_POST['disposal_date'] ?? ''),
                        'sale_proceeds' => $_POST['sale_proceeds'] ?? 0,
                        'proceeds_account' => (string) ($_POST['proceeds_account'] ?? ''),
                        'pnl_account' => (string) ($_POST['pnl_account'] ?? ''),
                        'disposal_note' => (string) ($_POST['disposal_note'] ?? ''),
                    ],
                    (int) $user->id
                );
                $batchPart = isset($posted['manual_batch_id']) && (int) $posted['manual_batch_id'] > 0
                    ? (', Stapel #' . (int) $posted['manual_batch_id'])
                    : '';
                Flash::set(
                    'success',
                    'Abgang gebucht (Restbuchwert '
                    . number_format((float) ($posted['book_value'] ?? 0), 2, ',', '.')
                    . ' €'
                    . $batchPart
                    . ').'
                );
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $disposalRedirect, true, 302);
            exit;
        }

        // POST: Anlagenbuch (Anlagenkarte anlegen / speichern — ohne Ledger)
        if (
            $page === 'buchhaltung-anlagenbuch-form'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'buchhaltung-anlagenbuch-form')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF) bzw. keine Berechtigung.'));
                header('Location: /app?page=buchhaltung-anlagenbuch', true, 302);
                exit;
            }
            $payload = [
                'asset_number' => (string) ($_POST['asset_number'] ?? ''),
                'name' => (string) ($_POST['name'] ?? ''),
                'acquisition_date' => (string) ($_POST['acquisition_date'] ?? ''),
                'acquisition_cost_net' => $_POST['acquisition_cost_net'] ?? '',
                'useful_life_years' => $_POST['useful_life_years'] ?? '',
                'afa_method' => (string) ($_POST['afa_method'] ?? ''),
                'afa_preset' => (string) ($_POST['afa_preset'] ?? ''),
                'asset_account' => (string) ($_POST['asset_account'] ?? ''),
                'expense_account' => (string) ($_POST['expense_account'] ?? ''),
                'article_id' => $_POST['article_id'] ?? '',
                'source_voucher_id' => $_POST['source_voucher_id'] ?? '',
            ];
            try {
                if (isset($_POST['fixed_asset_create'])) {
                    $sourceVoucherId = (int) ($_POST['source_voucher_id'] ?? 0);
                    if ($sourceVoucherId > 0) {
                        $newAssetId = FixedAssetService::acceptVoucherSuggestion(
                            $sourceVoucherId,
                            $payload,
                            (int) $user->id
                        );
                    } else {
                        $newAssetId = FixedAssetService::create($payload, (int) $user->id);
                    }
                    Flash::set('success', AccountingUiText::message('Anlagenkarte angelegt.'));
                    header('Location: /app?page=buchhaltung-anlagenbuch-form&action=edit&id=' . $newAssetId, true, 302);
                    exit;
                }
                if (isset($_POST['fixed_asset_save'])) {
                    $editAssetId = (int) ($_POST['fixed_asset_id'] ?? 0);
                    FixedAssetService::update($editAssetId, $payload);
                    Flash::set('success', AccountingUiText::message('Anlagenkarte gespeichert.'));
                    header('Location: /app?page=buchhaltung-anlagenbuch-form&action=edit&id=' . $editAssetId, true, 302);
                    exit;
                }
                Flash::set('error', 'Unbekannte Aktion.');
                header('Location: /app?page=buchhaltung-anlagenbuch', true, 302);
                exit;
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                $backId = (int) ($_POST['fixed_asset_id'] ?? 0);
                if (isset($_POST['fixed_asset_save']) && $backId > 0) {
                    header('Location: /app?page=buchhaltung-anlagenbuch-form&action=edit&id=' . $backId, true, 302);
                } else {
                    $backVoucher = (int) ($_POST['source_voucher_id'] ?? 0);
                    if ($backVoucher > 0) {
                        header(
                            'Location: /app?page=buchhaltung-anlagenbuch-form&action=new&apply_voucher=1&voucher_id='
                            . $backVoucher,
                            true,
                            302
                        );
                    } else {
                        header('Location: /app?page=buchhaltung-anlagenbuch-form&action=new', true, 302);
                    }
                }
                exit;
            }
        }

        // POST: Manuelle Buchung
        if (
            $page === 'buchhaltung-manuelle-buchung'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'buchhaltung-manuelle-buchung')
        ) {
            $manualYear = max(2000, (int) ($_GET['year'] ?? $_POST['year'] ?? (int) date('Y')));
            $redirect = '/app?page=buchhaltung-manuelle-buchung&year=' . $manualYear;
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } elseif (isset($_POST['manual_journal_delete']) || isset($_POST['manual_journal_void'])) {
                try {
                    ManualLedgerService::voidBatch(
                        (int) ($_POST['manual_batch_id'] ?? 0),
                        (int) $user->id,
                        (string) ($_POST['void_reason'] ?? 'Storno')
                    );
                    Flash::set('success', 'Manuelle Buchung storniert (Gegenbuchung erzeugt).');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            } elseif (isset($_POST['manual_journal_save'])) {
                try {
                    $lines = is_array($_POST['lines'] ?? null) ? $_POST['lines'] : [];
                    ManualLedgerService::createBatch(
                        (string) ($_POST['batch_date'] ?? date('Y-m-d')),
                        (string) ($_POST['batch_description'] ?? ''),
                        $lines,
                        (int) $user->id
                    );
                    Flash::set('success', 'Manuelle Buchung gespeichert.');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Bankabgleich (CAMT / manuelle Zuordnung)
        if (
            $page === 'buchhaltung-bankabgleich'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'buchhaltung-bankabgleich')
        ) {
            $redirect = '/app?page=buchhaltung-bankabgleich';
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } elseif (isset($_POST['camt_import'])) {
                try {
                    $file = $_FILES['camt_file'] ?? null;
                    if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        throw new InvalidArgumentException('Bitte eine gültige CAMT.053 XML-Datei wählen.');
                    }
                    $xml = (string) file_get_contents((string) ($file['tmp_name'] ?? ''));
                    $res = Camt053Importer::import($xml);
                    $message = sprintf(
                        'CAMT importiert: %d Umsätze (%d übersprungen',
                        $res['imported'],
                        $res['skipped']
                    );
                    if (($res['duplicates'] ?? 0) > 0) {
                        $message .= sprintf(', %d Duplikate ausgeblendet', (int) $res['duplicates']);
                    }
                    $message .= '). Automatischer Abgleich durchgeführt.';
                    Flash::set('success', $message);
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            } elseif (isset($_POST['mt940_import'])) {
                try {
                    $file = $_FILES['mt940_file'] ?? null;
                    if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        throw new InvalidArgumentException('Bitte eine gültige MT940-Datei wählen.');
                    }
                    $content = (string) file_get_contents((string) ($file['tmp_name'] ?? ''));
                    $res = Mt940Importer::import($content);
                    $message = sprintf(
                        'MT940 importiert: %d Umsätze (%d übersprungen',
                        $res['imported'],
                        $res['skipped']
                    );
                    if (($res['duplicates'] ?? 0) > 0) {
                        $message .= sprintf(', %d Duplikate ausgeblendet', (int) $res['duplicates']);
                    }
                    $message .= '). Automatischer Abgleich durchgeführt.';
                    Flash::set('success', $message);
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            } elseif (isset($_POST['bank_match_manual'])) {
                try {
                    BankReconciliationService::matchManually(
                        (int) ($_POST['bank_tx_id'] ?? 0),
                        (int) ($_POST['bank_match_voucher_id'] ?? 0)
                    );
                    Flash::set('success', AccountingUiText::message('Bankumsatz zugeordnet — Beleg als bezahlt verbucht.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            } elseif (isset($_POST['bank_tx_ignore'])) {
                BankTransactionRepository::markIgnored((int) ($_POST['bank_tx_id'] ?? 0));
                Flash::set('success', 'Umsatz ignoriert.');
            } elseif (isset($_POST['bank_ghost_hide'])) {
                // Geisterumsätze: nur manuelle Nutzeraktion — kein Cron, keine Automatik.
                try {
                    BankGhostDetectionService::hideGhost((int) ($_POST['bank_tx_id'] ?? 0));
                    Flash::set('success', 'Geisterumsatz ausgeblendet.');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            } elseif (isset($_POST['bank_ghost_hide_all'])) {
                $hidden = BankGhostDetectionService::hideAllGhosts();
                Flash::set('success', $hidden > 0
                    ? sprintf('%d Geisterumsätze ausgeblendet.', $hidden)
                    : 'Keine Geisterumsätze gefunden.');
            } elseif (isset($_POST['bank_ghost_link'])) {
                try {
                    BankGhostDetectionService::linkExistingSettlement((int) ($_POST['bank_tx_id'] ?? 0));
                    Flash::set('success', 'Geisterumsatz mit bestehender Zahlung verknüpft.');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Kassenbuch Tagesabschluss
        if (
            $page === 'buchhaltung-kassenbuch'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'buchhaltung-kassenbuch')
        ) {
            $redirect = '/app?page=buchhaltung-kassenbuch&year=' . max(2000, (int) ($_POST['year'] ?? date('Y')));
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } elseif (isset($_POST['cash_day_close'])) {
                try {
                    CashDayCloseService::closeDay(
                        trim((string) ($_POST['closing_date'] ?? '')),
                        (float) ($_POST['counted_balance'] ?? 0),
                        trim((string) ($_POST['closing_note'] ?? '')),
                        (int) ($user->id ?? 0) ?: null
                    );
                    Flash::set('success', 'Kassentagesabschluss gespeichert.');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Jahresabschluss (Jahr abschließen / Abschluss zurücknehmen)
        if (
            $page === 'buchhaltung-jahresabschluss'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'buchhaltung-jahresabschluss')
        ) {
            $closeYear = max(2000, (int) ($_POST['year'] ?? 0));
            $redirect = '/app?page=buchhaltung-jahresabschluss&year=' . $closeYear;
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } elseif (isset($_POST['fiscal_year_close'])) {
                if (!RoleResolver::isAdmin($user)) {
                    Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                } else {
                try {
                    $res = FiscalYearService::closeYear($closeYear, (int) $user->id);
                    Flash::set('success', sprintf(
                        'Geschäftsjahr %d abgeschlossen. %d Bestandskonten nach %d vorgetragen.',
                        $closeYear,
                        $res['carried'],
                        $res['next_year']
                    ));
                } catch (Throwable $e) {
                    Flash::set('error', 'Abschluss fehlgeschlagen: ' . $e->getMessage());
                }
                }
            } elseif (isset($_POST['fiscal_year_reopen'])) {
                if (!RoleResolver::isAdmin($user)) {
                    Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                } else {
                try {
                    FiscalYearService::reopenYear($closeYear);
                    Flash::set('success', 'Abschluss ' . $closeYear . ' zurückgenommen.');
                } catch (Throwable $e) {
                    Flash::set('error', 'Rücknahme fehlgeschlagen: ' . $e->getMessage());
                }
                }
            } elseif (isset($_POST['fiscal_close_mark_na'])) {
                try {
                    if (!RoleResolver::canEdit($user)) {
                        throw new RuntimeException('Keine Berechtigung.');
                    }
                    FiscalCloseService::markNa(
                        (string) ($_POST['checklist_item'] ?? ''),
                        $closeYear,
                        (string) ($_POST['na_note'] ?? ''),
                        (int) ($user->id ?? 0)
                    );
                    Flash::set('success', 'Checklisten-Punkt als n. a. markiert.');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            } elseif (isset($_POST['fiscal_close_clear_na'])) {
                try {
                    if (!RoleResolver::canEdit($user)) {
                        throw new RuntimeException('Keine Berechtigung.');
                    }
                    FiscalCloseService::clearNa(
                        (string) ($_POST['checklist_item'] ?? ''),
                        $closeYear
                    );
                    Flash::set('success', 'n. a.-Markierung entfernt.');
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Verwendungszweck-Formel speichern
        if (
            $page === 'einstellungen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && RoleResolver::isAdmin($user)
            && isset($_POST['payment_reference_save'])
        ) {
            $redirect = SettingsRegistry::tabUrl('nummernkreise');
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
            } else {
                PaymentReferenceFormula::save((string) ($_POST['payment_reference_formula'] ?? ''));
                Flash::set('success', SettingsUiText::message('Verwendungszweck-Formel gespeichert.'));
            }
            header('Location: ' . $redirect, true, 302);
            exit;
        }

        // POST: Zeiterfassung Stempel
        if (
            $page === 'zeiterfassung'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['time_clock_action'])
            && MenuRegistry::canAccess($user, 'zeiterfassung')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    $contactId = ContactRepository::findStaffContactIdForUser($user);
                    if ($contactId === null) {
                        throw new InvalidArgumentException('Kein Mitarbeiter-Kontakt verknüpft.');
                    }
                    TimeClockService::recordEvent($contactId, (string) ($_POST['time_clock_action'] ?? ''), $user);
                    Flash::set('success', HrUiText::message('Stempelung erfasst.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=zeiterfassung', true, 302);
            exit;
        }

        // POST: Eigene Kiosk-PIN ändern
        if (
            $page === 'zeiterfassung'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['kiosk_own_pin'])
            && MenuRegistry::canAccess($user, 'zeiterfassung')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !RoleResolver::canEdit($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
            } else {
                try {
                    $contactId = ContactRepository::findStaffContactIdForUser($user);
                    if ($contactId === null) {
                        throw new InvalidArgumentException('Kein Mitarbeiter-Kontakt verknüpft.');
                    }
                    $pin = (string) ($_POST['pin'] ?? '');
                    $pin2 = (string) ($_POST['pin_confirm'] ?? '');
                    if ($pin !== $pin2) {
                        throw new InvalidArgumentException('PINs stimmen nicht überein.');
                    }
                    TimeKioskService::setPin($contactId, $pin, $user);
                    Flash::set('success', HrUiText::message('Stempeluhr-PIN gespeichert.'));
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                }
            }
            header('Location: /app?page=zeiterfassung', true, 302);
            exit;
        }

        // POST: HR Kiosk-PIN / Freigaben
        if (
            $page === 'zeiterfassung-kiosk'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && MenuRegistry::canAccess($user, 'zeiterfassung-kiosk')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null) || !TimeKioskService::canManagePins($user)) {
                Flash::set('error', HrUiText::message('Keine Berechtigung bzw. ungültiges Formular.'));
                header('Location: /app?page=zeiterfassung-kiosk', true, 302);
                exit;
            }
            try {
                if (isset($_POST['kiosk_hr_decide'])) {
                    TimeKioskService::decideHrRequestById(
                        (int) ($_POST['reset_id'] ?? 0),
                        (string) ($_POST['decision'] ?? ''),
                        $user
                    );
                    Flash::set('success', HrUiText::message('Anfrage bearbeitet.'));
                } elseif (isset($_POST['kiosk_set_pin'])) {
                    $pin = (string) ($_POST['pin'] ?? '');
                    $pin2 = (string) ($_POST['pin_confirm'] ?? '');
                    if ($pin !== $pin2) {
                        throw new InvalidArgumentException('PINs stimmen nicht überein.');
                    }
                    TimeKioskService::setPin((int) ($_POST['contact_id'] ?? 0), $pin, $user);
                    Flash::set('success', HrUiText::message('PIN für Mitarbeiter gespeichert.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: /app?page=zeiterfassung-kiosk', true, 302);
            exit;
        }

        // POST: Arbeitsstunden Excel/CSV-Import (Shiftbase/Crewmeister/…)
        if (
            $page === 'zeiterfassung-stundenimport'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['time_hours_import'])
        ) {
            if (!MenuRegistry::canAccess($user, 'zeiterfassung-stundenimport') || !TimeHoursImportService::canImport($user)) {
                Flash::set('error', SettingsUiText::message('Kein Recht zum Stunden-Import.'));
                header('Location: /app?page=zeiterfassung', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                unset($_SESSION['dg_time_hours_import_errors']);
                Flash::set('error', CashRegisterUiText::message('Ungültiges Formular (CSRF).'));
                header('Location: /app?page=zeiterfassung-stundenimport', true, 302);
                exit;
            }
            // Vor jedem Lauf leeren — sonst bleiben Duplikat-/Skip-Hinweise vom vorherigen Import stehen
            unset($_SESSION['dg_time_hours_import_errors']);
            try {
                $result = TimeHoursImportService::importUpload(
                    is_array($_FILES['time_hours_file'] ?? null) ? $_FILES['time_hours_file'] : [],
                    $user,
                    $_POST
                );
                $msg = $result['message'];
                if ($result['errors'] !== []) {
                    $_SESSION['dg_time_hours_import_errors'] = array_slice($result['errors'], 0, 40);
                    $msg .= ' Details siehe Hinweise unten.';
                    Flash::set('warning', $msg);
                } else {
                    Flash::set('success', $msg);
                }
            } catch (Throwable $e) {
                unset($_SESSION['dg_time_hours_import_errors']);
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: /app?page=zeiterfassung-stundenimport', true, 302);
            exit;
        }

        // POST: Lohn-Export Überstunden-Auszahlung (Z6e)
        if (
            $page === 'zeiterfassung-lohnexport'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['payroll_ot_payout_action'])
            && MenuRegistry::canAccess($user, 'zeiterfassung-lohnexport')
        ) {
            $ymPost = TimeMonthReportService::normalizeYearMonth(
                isset($_POST['month']) ? (string) $_POST['month'] : (isset($_GET['month']) ? (string) $_GET['month'] : null)
            );
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=zeiterfassung-lohnexport&month=' . rawurlencode($ymPost), true, 302);
                exit;
            }
            try {
                $raw = $_POST['auszahlung'] ?? [];
                if (!is_array($raw)) {
                    $raw = [];
                }
                $changed = TimePayrollExportService::saveOtPayoutDrafts($user, $ymPost, $raw);
                $_SESSION['dg_payroll_month'] = $ymPost;
                Flash::set(
                    'success',
                    $changed > 0
                        ? sprintf('Auszahlung gespeichert (%d Einträge). Beim Export wird vom Überstundenkonto abgebucht.', $changed)
                        : 'Keine Änderungen an der Auszahlung.'
                );
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header(
                'Location: /app?page=zeiterfassung-lohnexport&month=' . rawurlencode($ymPost) . '&saved=1',
                true,
                302
            );
            exit;
        }

        // POST: Zeiterfassung Korrektur / Überstunden-Abbau (Z2e)
        if (
            $page === 'zeiterfassung-konto'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['time_konto_action'])
            && MenuRegistry::canAccess($user, 'zeiterfassung-konto')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=zeiterfassung-konto', true, 302);
                exit;
            }
            $kontoContactId = (int) ($_POST['contact_id'] ?? 0);
            $actionKonto = (string) ($_POST['time_konto_action'] ?? '');
            try {
                if ($actionKonto === 'correction') {
                    $res = TimeCorrectionService::addWorkedMinutesCorrection(
                        $user,
                        $kontoContactId,
                        (string) ($_POST['work_date'] ?? ''),
                        (int) ($_POST['delta_minutes'] ?? 0),
                        (string) ($_POST['reason'] ?? ''),
                        isset($_FILES['evidence']) && is_array($_FILES['evidence']) ? $_FILES['evidence'] : null
                    );
                    Flash::set('success', $res['message']);
                } elseif ($actionKonto === 'reduce') {
                    $res = TimeCorrectionService::reduceOvertime(
                        $user,
                        $kontoContactId,
                        (int) ($_POST['minutes'] ?? 0),
                        (string) ($_POST['reason'] ?? '')
                    );
                    Flash::set('success', $res['message']);
                } else {
                    Flash::set('error', SettingsUiText::message('Unbekannte Aktion.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header(
                'Location: /app?page=zeiterfassung-konto&contact_id=' . max(0, $kontoContactId),
                true,
                302
            );
            exit;
        }

        // POST: Schicht-Vorlagen (Z3b)
        if (
            $page === 'zeiterfassung-schicht-vorlagen'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['shift_template_action'])
            && MenuRegistry::canAccess($user, 'zeiterfassung-schicht-vorlagen')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=zeiterfassung-schicht-vorlagen', true, 302);
                exit;
            }
            $tplAction = (string) ($_POST['shift_template_action'] ?? '');
            $tplId = (int) ($_POST['id'] ?? 0);
            try {
                if ($tplAction === 'save') {
                    $savedId = TimeShiftTemplateRepository::save($_POST, $tplId > 0 ? $tplId : null);
                    Flash::set('success', $tplId > 0 ? 'Vorlage gespeichert.' : 'Vorlage angelegt.');
                    header('Location: /app?page=zeiterfassung-schicht-vorlagen&id=' . $savedId, true, 302);
                    exit;
                }
                if ($tplAction === 'toggle') {
                    TimeShiftTemplateRepository::setActive($tplId, !empty($_POST['active']));
                    Flash::set('success', HrUiText::message('Status aktualisiert.'));
                } elseif ($tplAction === 'delete') {
                    TimeShiftTemplateRepository::delete($tplId);
                    Flash::set('success', HrUiText::message('Vorlage gelöscht.'));
                } else {
                    Flash::set('error', SettingsUiText::message('Unbekannte Aktion.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: /app?page=zeiterfassung-schicht-vorlagen', true, 302);
            exit;
        }

        // POST: Arbeitsplan Woche (Day-Windows → Buchungsslots)
        if (
            $page === 'zeiterfassung-arbeitsplan'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['arbeitsplan_action'])
            && MenuRegistry::canAccess($user, 'zeiterfassung-arbeitsplan')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=zeiterfassung-arbeitsplan', true, 302);
                exit;
            }
            $weekMonday = TimeShiftAssignmentRepository::mondayOfWeek(
                (string) ($_POST['week_monday'] ?? date('Y-m-d'))
            );
            $empId = (int) ($_POST['employee_id'] ?? 0);
            try {
                $ownContact = ContactRepository::findStaffContactIdForUser($user);
                $ownEmpId = $ownContact !== null
                    ? CalendarStaffRepository::findEmployeeIdByContactId((int) $ownContact)
                    : 0;
                $canTeam = TimeClockService::canViewTeam($user);
                if ($empId < 1 || (!$canTeam && $empId !== $ownEmpId)) {
                    throw new RuntimeException('Keine Berechtigung für diesen Mitarbeiter.');
                }
                if ((string) ($_POST['arbeitsplan_action'] ?? '') === 'save_week') {
                    MigrationRunner::runPending();
                    $rawDays = is_array($_POST['days'] ?? null) ? $_POST['days'] : [];
                    $map = [];
                    foreach ($rawDays as $date => $windows) {
                        $date = (string) $date;
                        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !is_array($windows)) {
                            continue;
                        }
                        $list = [];
                        foreach ($windows as $w) {
                            if (!is_array($w)) {
                                continue;
                            }
                            $list[] = [
                                'start_time' => trim((string) ($w['start_time'] ?? '')),
                                'end_time' => trim((string) ($w['end_time'] ?? '')),
                            ];
                        }
                        $map[$date] = $list;
                    }
                    $res = CalendarStaffRepository::replaceDayWindowsMap(
                        $empId,
                        $map,
                        (int) ($user->id ?? 0)
                    );
                    Flash::set('success', (string) ($res['message'] ?? 'Arbeitsplan gespeichert.'));
                } else {
                    Flash::set('error', SettingsUiText::message('Unbekannte Aktion.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header(
                'Location: /app?page=zeiterfassung-arbeitsplan&week=' . rawurlencode($weekMonday)
                . '&employee_id=' . $empId,
                true,
                302
            );
            exit;
        }

        // POST: Schichtplan Woche (Z3c)
        if (
            $page === 'zeiterfassung-schichten'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['shift_plan_action'])
            && MenuRegistry::canAccess($user, 'zeiterfassung-schichten')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=zeiterfassung-schichten', true, 302);
                exit;
            }
            $weekMonday = TimeShiftAssignmentRepository::mondayOfWeek(
                (string) ($_POST['week_monday'] ?? date('Y-m-d'))
            );
            try {
                if ((string) ($_POST['shift_plan_action'] ?? '') === 'save_week') {
                    $grid = is_array($_POST['assignments'] ?? null) ? $_POST['assignments'] : [];
                    $n = TimeShiftAssignmentRepository::saveWeekGrid($grid);
                    Flash::set('success', SettingsUiText::message('Schichtplan gespeichert (' . $n . ' Zellen).'));
                } else {
                    Flash::set('error', SettingsUiText::message('Unbekannte Aktion.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: /app?page=zeiterfassung-schichten&week=' . rawurlencode($weekMonday), true, 302);
            exit;
        }

        // POST: Urlaub Antrag/Freigabe (Z4c)
        if (
            $page === 'zeiterfassung-urlaub'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['vacation_action'])
            && MenuRegistry::canAccess($user, 'zeiterfassung-urlaub')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=zeiterfassung-urlaub', true, 302);
                exit;
            }
            $vacAction = (string) ($_POST['vacation_action'] ?? '');
            $redirectYear = max(2000, min(2100, (int) ($_POST['year'] ?? date('Y'))));
            $redirectEnt = max(0, (int) ($_POST['contact_id'] ?? $_POST['ent_contact_id'] ?? 0));
            try {
                if ($vacAction === 'request') {
                    $ownCid = ContactRepository::findStaffContactIdForUser($user);
                    if ($ownCid === null) {
                        throw new InvalidArgumentException('Kein Mitarbeiter-Kontakt verknüpft.');
                    }
                    $res = TimeVacationService::request(
                        $user,
                        $ownCid,
                        (string) ($_POST['date_from'] ?? ''),
                        (string) ($_POST['date_to'] ?? ''),
                        (string) ($_POST['reason'] ?? ''),
                        !empty($_POST['half_day']),
                        !empty($_POST['acknowledge'])
                    );
                    Flash::set('success', $res['message']);
                } elseif ($vacAction === 'cancel') {
                    TimeVacationService::cancelOwn($user, (int) ($_POST['absence_id'] ?? 0));
                    Flash::set('success', HrUiText::message('Antrag zurückgezogen.'));
                } elseif ($vacAction === 'approve') {
                    $res = TimeVacationService::approve($user, (int) ($_POST['absence_id'] ?? 0));
                    Flash::set('success', $res['message']);
                } elseif ($vacAction === 'reject') {
                    TimeVacationService::reject(
                        $user,
                        (int) ($_POST['absence_id'] ?? 0),
                        (string) ($_POST['reason'] ?? '')
                    );
                    Flash::set('success', HrUiText::message('Antrag abgelehnt.'));
                } elseif ($vacAction === 'save_entitlement') {
                    TimeVacationService::saveEntitlement(
                        $user,
                        (int) ($_POST['contact_id'] ?? 0),
                        $redirectYear,
                        [
                            'days_entitled' => $_POST['days_entitled'] ?? 0,
                            'days_carried' => $_POST['days_carried'] ?? 0,
                            'note' => $_POST['note'] ?? null,
                        ]
                    );
                    Flash::set('success', HrUiText::message('Urlaubsanspruch gespeichert.'));
                } elseif ($vacAction === 'send_planning_reminder') {
                    $onlyCid = isset($_POST['reminder_contact_id']) ? (int) $_POST['reminder_contact_id'] : 0;
                    $res = VacationPlanningReminderService::sendManual(
                        $user,
                        $redirectYear,
                        $onlyCid > 0 ? $onlyCid : null
                    );
                    $msg = sprintf(
                        'Erinnerungen: %d gesendet, %d übersprungen.',
                        (int) ($res['sent'] ?? 0),
                        (int) ($res['skipped'] ?? 0)
                    );
                    if (($res['errors'] ?? []) !== []) {
                        $msg .= ' ' . implode(' ', array_slice($res['errors'], 0, 3));
                    }
                    Flash::set(($res['sent'] ?? 0) > 0 ? 'success' : 'error', $msg);
                } else {
                    Flash::set('error', SettingsUiText::message('Unbekannte Aktion.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            $loc = '/app?page=zeiterfassung-urlaub&year=' . $redirectYear;
            if ($redirectEnt > 0) {
                $loc .= '&ent_contact_id=' . $redirectEnt;
            }
            header('Location: ' . $loc, true, 302);
            exit;
        }

        // POST: Abwesenheit Krankheit/Team (Z4d)
        if (
            $page === 'zeiterfassung-abwesenheit'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['absence_action'])
            && MenuRegistry::canAccess($user, 'zeiterfassung-abwesenheit')
        ) {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: /app?page=zeiterfassung-abwesenheit', true, 302);
                exit;
            }
            $absAction = (string) ($_POST['absence_action'] ?? '');
            $redirectMonth = TimeMonthReportService::normalizeYearMonth(
                isset($_POST['month'])
                    ? (string) $_POST['month']
                    : (isset($_GET['month']) ? (string) $_GET['month'] : null)
            );
            try {
                if ($absAction === 'request_sick') {
                    $res = TimeAbsenceService::requestOwnSick(
                        $user,
                        (string) ($_POST['date_from'] ?? ''),
                        (string) ($_POST['date_to'] ?? ''),
                        (string) ($_POST['reason'] ?? ''),
                        trim((string) ($_POST['document_ref'] ?? '')) !== ''
                            ? (string) $_POST['document_ref']
                            : null,
                        is_array($_FILES['evidence'] ?? null) ? $_FILES['evidence'] : [],
                        !empty($_POST['acknowledge'])
                    );
                    Flash::set('success', $res['message']);
                } elseif ($absAction === 'cancel') {
                    TimeAbsenceService::cancelOwn($user, (int) ($_POST['absence_id'] ?? 0));
                    Flash::set('success', HrUiText::message('Meldung zurückgezogen.'));
                } elseif ($absAction === 'record') {
                    $res = TimeAbsenceService::recordApproved(
                        $user,
                        (int) ($_POST['contact_id'] ?? 0),
                        (string) ($_POST['type'] ?? 'sick'),
                        (string) ($_POST['date_from'] ?? ''),
                        (string) ($_POST['date_to'] ?? ''),
                        (string) ($_POST['reason'] ?? ''),
                        trim((string) ($_POST['document_ref'] ?? '')) !== ''
                            ? (string) $_POST['document_ref']
                            : null,
                        !empty($_POST['half_day']),
                        is_array($_FILES['evidence'] ?? null) ? $_FILES['evidence'] : []
                    );
                    Flash::set('success', $res['message']);
                } elseif ($absAction === 'approve') {
                    $res = TimeAbsenceService::approve($user, (int) ($_POST['absence_id'] ?? 0));
                    Flash::set('success', $res['message']);
                } elseif ($absAction === 'reject') {
                    TimeAbsenceService::reject(
                        $user,
                        (int) ($_POST['absence_id'] ?? 0),
                        (string) ($_POST['reason'] ?? '')
                    );
                    Flash::set('success', HrUiText::message('Meldung abgelehnt.'));
                } elseif ($absAction === 'hr_update') {
                    $res = TimeAbsenceService::updateByHr(
                        $user,
                        (int) ($_POST['absence_id'] ?? 0),
                        (string) ($_POST['date_from'] ?? ''),
                        (string) ($_POST['date_to'] ?? ''),
                        (string) ($_POST['type'] ?? ''),
                        (string) ($_POST['status'] ?? ''),
                        (string) ($_POST['reason'] ?? '')
                    );
                    Flash::set('success', $res['message']);
                    $hrLoc = '/app?page=zeiterfassung-abwesenheit&month=' . rawurlencode($redirectMonth)
                        . '&hr_contact=' . (int) ($_POST['hr_contact'] ?? 0)
                        . '&hr_type=' . rawurlencode((string) ($_POST['hr_type'] ?? ''))
                        . '&hr_status=' . rawurlencode((string) ($_POST['hr_status'] ?? ''))
                        . '#hr-abwesenheiten';
                    header('Location: ' . $hrLoc, true, 302);
                    exit;
                } else {
                    Flash::set('error', SettingsUiText::message('Unbekannte Aktion.'));
                }
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header(
                'Location: /app?page=zeiterfassung-abwesenheit&month=' . rawurlencode($redirectMonth),
                true,
                302
            );
            exit;
        }

        // POST: Rückstellung buchen (Z5c)
        if (
            $page === 'zeiterfassung-rueckstellung'
            && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['provision_action'])
            && MenuRegistry::canAccess($user, 'zeiterfassung-rueckstellung')
        ) {
            $provYear = max(2000, min(2100, (int) ($_POST['year'] ?? date('Y'))));
            $loc = '/app?page=zeiterfassung-rueckstellung&year=' . $provYear;
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('Ungültiges Formular.'));
                header('Location: ' . $loc, true, 302);
                exit;
            }
            try {
                if ((string) ($_POST['provision_action'] ?? '') !== 'book') {
                    throw new InvalidArgumentException('Unbekannte Aktion.');
                }
                if (empty($_POST['confirm_book'])) {
                    throw new InvalidArgumentException('Bitte die Buchung ausdrücklich bestätigen.');
                }
                $res = TimeProvisionService::confirmBooking($user, $provYear);
                Flash::set('success', $res['message']);
            } catch (Throwable $e) {
                Flash::set('error', CashRegisterUiText::message($e->getMessage()));
            }
            header('Location: ' . $loc, true, 302);
            exit;
        }

        // POST: Termin speichern
        if ($page === 'terminkalender' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['booking_save'])) {
            if (!MenuRegistry::canAccess($user, 'terminkalender')) {
                header('Location: /app', true, 302);
                exit;
            }
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                Flash::set('error', HrUiText::message('UngÃ¼ltiges Formular.'));
                header('Location: /app?page=terminkalender', true, 302);
                exit;
            }
            $editId = (int) ($_POST['id'] ?? 0);
            try {
                $previousBooking = $editId > 0 ? BookingRepository::findById($editId) : null;
                $newId = BookingRepository::save($_POST, $editId ?: null);
                $savedBooking = BookingRepository::findById($newId);
                if ($savedBooking !== null) {
                    BookingEmailNotifier::afterSave($previousBooking, $savedBooking, $user);
                }
                Flash::set('success', HrUiText::message('Termin gespeichert.'));
                header('Location: /app?page=terminkalender', true, 302);
                exit;
            } catch (Throwable $e) {
                $contentTemplate = 'modules/terminkalender-form';
                $title = $editId ? HrUiText::shown('Termin bearbeiten') : HrUiText::shown('Neuer Termin');
                $currentPage = 'terminkalender';
                $bookingId = $editId ?: null;
                $form = array_merge(BookingRepository::emptyForm(), $_POST);
                $formError = $e->getMessage();
                $dbConfig = DatabaseSettings::forForm();
                $dbConnected = Database::isConfigured();
                try {
                    if ($dbConnected) {
                        Database::pdo()->query('SELECT 1');
                    }
                } catch (Throwable) {
                    $dbConnected = false;
                }
                View::render('layout/app', compact(
                    'title', 'user', 'navMode', 'departments', 'contentTemplate', 'area', 'dept',
                    'menuItems', 'settingsItem', 'currentPage', 'settingsNav', 'settingsSelection',
                    'flash', 'dbConfig', 'dbConnected', 'canEdit', 'sidebarItems', 'bookingId', 'form', 'formError',
                    'bookingArticleOptions', 'bookingEmployeeOptions'
                ));
                break;
            }
        }

        $contentTemplate = 'dashboard';
        $title = 'Dashboard';
        $currentPage = 'dashboard';
        $importFreigabeItems = [];
        $dbConfig = DatabaseSettings::forForm();
        $dbConnected = false;
        if (Database::isConfigured()) {
            try {
                Database::pdo()->query('SELECT 1');
                $dbConnected = true;
            } catch (Throwable) {
                $dbConnected = false;
            }
        }
        $mailConfig = MailSettings::forForm();
        $backupInfo = BackupService::info();
        $mailReady = MailSettings::isConfigured();
        $mailRecent = MailLogRepository::recent();
        $mailAddressConfig = MailAddressSettings::forForm();
        $postboxes = MailboxRepository::allForAdmin();
        $postboxMemberOptions = MailboxMemberResolver::staffOptions();
        $kasConfigured = KasSettings::isConfigured();
        $postUiConfig = PostUiSettings::config();
        $smtpTestReport = SmtpTestReport::pull();
        $appearanceConfig = AppearanceSettings::forForm();
        $crmThemeConfig = CrmThemeSettings::forForm();
        $dateDisplayConfig = DateDisplaySettings::forForm();
        $departmentsData = DepartmentRepository::allWithMembers();
        $departmentStaffContacts = DepartmentRepository::assignableStaffContacts();
        $departmentEmployees = DepartmentRepository::assignableEmployees();
        $lagerStrukturTab = isset($_GET['lager_tab']) && in_array($_GET['lager_tab'], ['orte', 'hallen', 'regale', 'etiketten', 'einkauf'], true)
            ? (string) $_GET['lager_tab']
            : 'orte';
        $stockPurchaseForm = StockPurchaseSettings::forForm();
        $amazonBusinessForm = AmazonBusinessSettings::forForm();
        $stockLocations = StockStructureRepository::allLocations();
        $stockHalls = StockStructureRepository::allHalls();
        $stockShelves = StockStructureRepository::allShelves();
        $stockLocationOptions = StockStructureRepository::locationOptions();
        if (Database::isConfigured()) {
            try {
                CalendarStaffRepository::ensureSeeded();
                CalendarWorkingHoursRepository::ensureSeeded();
            } catch (Throwable) {
                // Kalender-Tabellen optional bis Migration
            }
        }
        $calendarTeamTab = isset($_GET['ctab']) && $_GET['ctab'] === 'mitarbeiter' ? 'mitarbeiter' : 'bereiche';
        $calendarAreas = CalendarStaffRepository::getAreas();
        $calendarEmployees = CalendarStaffRepository::getEmployees();
        $calendarAbsences = CalendarStaffRepository::getAllAbsences();
        $calendarLinkUsers = CalendarStaffRepository::linkableUsers();
        $companyConfig = CompanySettings::forForm();
        $companyExtended = CompanyExtendedSettings::forForm();
        $taxAdvisorConfig = TaxAdvisorSettings::forForm();
        $taxAdvisorCompanyOptions = ContactCompanyLinkRepository::companyOptions();
        $elsterConfig = ElsterSettings::forForm();
        $tseConfig = TseSettings::forForm();
        $cashRegisterFiBuConfig = CashRegisterFiBuSettings::forForm();
        $legalProductsConfig = LegalProductSettings::config();
        $ldapConfig = LdapSettings::forForm();
        $recruitingPrivacyForm = RecruitingPrivacySettings::forForm();
        $recruitingMailForm = RecruitingMailSettings::forForm();
        $xingRecruitingForm = XingRecruitingSettings::forForm();
        $linkedinRecruitingForm = LinkedInRecruitingSettings::forForm();
        $youtubePublishForm = YouTubePublishSettings::forForm();
        $linkedinPublishForm = LinkedInPublishSettings::forForm();
        $instagramPublishForm = InstagramPublishSettings::forForm();
        $tiktokPublishForm = TikTokPublishSettings::forForm();
        $accountingPaymentSettings = AccountingPaymentSettings::forForm();
        $documentPresentationSettings = DocumentPresentationSettings::forForm();
        $letterheadSettings = LetterheadSettings::forForm();
        $letterheadCompany = LetterheadSettings::resolvedCompany($letterheadSettings);
        $letterheadMissingMandatory = LetterheadSettings::missingMandatoryFields($letterheadSettings);
        $letterheadCompliance = LetterheadSettings::complianceReport($letterheadSettings);
        $timeTrackingSettings = TimeTrackingSettings::forForm();
        $orderFulfillmentSettings = OrderFulfillmentSettings::forForm();
        $payrollEmployerForm = PayrollEmployerSettings::forForm();
        $chartOfAccountsConfig = ChartOfAccountsSettings::forForm();
        if (Database::isConfigured()) {
            try {
                ChartAccountRepository::ensureSeeded($chartOfAccountsConfig['skr_type']);
            } catch (Throwable) {
                // Konten optional bis Migration
            }
        }
        $numberRangeTypes = NumberRangeSettings::documentTypes();
        $numberRangeType = isset($_GET['ntype']) && is_string($_GET['ntype']) && NumberRangeSettings::isValidType($_GET['ntype'])
            ? $_GET['ntype']
            : 'invoice';
        $numberRangeDoc = NumberRangeSettings::document($numberRangeType);
        $numberRangeHistory = NumberRangeHistory::listAll();
        $calendarEmailTemplates = NotificationTemplateSettings::forForm();
        $notificationTemplateData = $calendarEmailTemplates;
        $emailLayout = EmailLayoutSettings::forForm();
        $calendarNotificationDelivery = CalendarNotificationSettings::forForm();
        $calendarWorkingHours = CalendarWorkingHoursRepository::all();
        $calendarAppearanceConfig = CalendarAppearanceSettings::forForm();
        $calendarEmbedConfig = CalendarEmbedSettings::forForm();
        $calendarArticles = CalendarArticleRepository::all();
        $catalogFilter = 'all';
        $calendarDepartmentOptions = DepartmentRepository::optionsForSelect();
        $calendarLinkContacts = CalendarStaffRepository::linkableContacts();
        $calendarDepartmentSuggestions = CalendarStaffRepository::departmentMemberSuggestions();
        $bookingArticleOptions = CalendarArticleRepository::bookingOptions();
        $bookingEmployeeOptions = CalendarStaffRepository::bookingEmployeeOptions();

        if ($area === 'profile') {
            $contentTemplate = 'modules/profile';
            $title = 'Mein Profil';
            $currentPage = 'profile';
        } elseif ($area === 'users') {
            if (!RoleResolver::isAdmin($user)) {
                header('Location: /app', true, 302);
                exit;
            }
            $contentTemplate = 'modules/users';
            $title = 'Benutzer & Rollen';
            $currentPage = 'dashboard';
            $crmUsers = UserRepository::all();
        } elseif ($area === 'departments') {
            if (!RoleResolver::isAdmin($user)) {
                header('Location: /app', true, 302);
                exit;
            }
            header('Location: ' . SettingsRegistry::tabUrl('abteilungen'), true, 302);
            exit;
        } elseif ($page === 'import-freigabe' && MenuRegistry::canAccess($user, 'import-freigabe')) {
            ImportFreigabeHub::ensureVisible();
            $importFreigabeItems = ImportFreigabeHub::items();
            $contentTemplate = 'modules/import-freigabe';
            $title = KdvUiText::shown('Import-Freigabe');
            $currentPage = ImportFreigabeHub::PAGE_SLUG;
        } elseif ($page === 'website-import-freigabe' && MenuRegistry::canAccess($user, 'website-import-freigabe')) {
            ImportFreigabeHub::ensureVisible();
            $websiteImportStaging = WebsiteImportStagingService::loadStaging();
            $websiteImportPendingPages = WebsiteImportStagingService::pendingPages();
            $canEdit = RoleResolver::canEdit($user);
            $contentTemplate = 'modules/website-import-freigabe';
            $title = KdvUiText::shown('Website-Import prüfen');
            $currentPage = 'website-import-freigabe';
        } elseif ($page === 'auftraege' && MenuRegistry::canAccess($user, 'auftraege')) {
            $orderJobStatusFilter = OrderJobService::normalizeStatusFilter((string) ($_GET['status'] ?? ''));
            $orderJobOwnLocked = DepartmentAccess::moduleLevel($user, 'auftragsbearbeitung') === 'partial';
            $orderJobOwnOnly = $orderJobOwnLocked || (string) ($_GET['eigene'] ?? '') === '1';
            OrderJobService::ensureMissingHeads((int) $user->id);
            $orderJobList = OrderJobService::listJobs([
                'status' => $orderJobStatusFilter,
                'own' => $orderJobOwnOnly,
                'user_id' => $user->id,
            ]);
            $contentTemplate = 'modules/auftraege';
            $title = OrderUiText::shown('Aufträge');
            $currentPage = 'auftraege';
        } elseif ($page === 'auftraege') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'auftrag' && MenuRegistry::canAccess($user, 'auftrag')) {
            $orderJobId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
            $orderJobFile = $orderJobId > 0 ? OrderJobService::fileById($orderJobId) : null;
            $orderJobOwnLocked = DepartmentAccess::moduleLevel($user, 'auftragsbearbeitung') === 'partial';
            if (
                $orderJobFile === null
                || ($orderJobOwnLocked && (int) ($orderJobFile['owner_user_id'] ?? 0) !== (int) $user->id)
            ) {
                header('Location: /app?page=auftraege', true, 302);
                exit;
            }
            $downloadAcceptancePhoto = (int) ($_GET['download_acceptance_photo'] ?? 0);
            if ($downloadAcceptancePhoto > 0) {
                try {
                    OrderJobAcceptancePhotoStorage::sendDownload($orderJobId, $downloadAcceptancePhoto);
                } catch (Throwable $e) {
                    Flash::set('error', OrderUiText::message($e->getMessage()));
                    header('Location: /app?page=auftrag&id=' . $orderJobId, true, 302);
                    exit;
                }
            }
            $downloadJobPhoto = (int) ($_GET['download_job_photo'] ?? 0);
            if ($downloadJobPhoto > 0) {
                try {
                    OrderJobPhotoStorage::sendDownload($orderJobId, $downloadJobPhoto);
                } catch (Throwable $e) {
                    Flash::set('error', OrderUiText::message($e->getMessage()));
                    header('Location: /app?page=auftrag&id=' . $orderJobId, true, 302);
                    exit;
                }
            }
            $downloadAcceptanceFile = (int) ($_GET['download_acceptance_file'] ?? 0);
            if ($downloadAcceptanceFile > 0) {
                try {
                    OrderJobAcceptanceFileStorage::sendDownload($orderJobId, $downloadAcceptanceFile);
                } catch (Throwable $e) {
                    Flash::set('error', OrderUiText::message($e->getMessage()));
                    header('Location: /app?page=auftrag&id=' . $orderJobId, true, 302);
                    exit;
                }
            }
            $downloadJobSignature = (int) ($_GET['download_job_signature'] ?? 0);
            if ($downloadJobSignature > 0) {
                try {
                    OrderJobSignatureStorage::sendDownload($orderJobId, $downloadJobSignature, true);
                } catch (Throwable $e) {
                    Flash::set('error', OrderUiText::message($e->getMessage()));
                    header('Location: /app?page=auftrag&id=' . $orderJobId, true, 302);
                    exit;
                }
            }
            $downloadAcceptanceSignature = (int) ($_GET['download_acceptance_signature'] ?? 0);
            if ($downloadAcceptanceSignature > 0) {
                try {
                    OrderJobSignatureStorage::sendDownload($orderJobId, $downloadAcceptanceSignature, false);
                } catch (Throwable $e) {
                    Flash::set('error', OrderUiText::message($e->getMessage()));
                    header('Location: /app?page=auftrag&id=' . $orderJobId, true, 302);
                    exit;
                }
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_status_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobService::changeStatus(
                            $orderJobId,
                            (string) ($_POST['fulfillment_status'] ?? ''),
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Stand gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_schedule_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } elseif (!OrderJobScheduleService::moduleOn()) {
                    Flash::set('error', OrderUiText::message('Der Zeitplan ist ausgeschaltet.'));
                } else {
                    try {
                        OrderJobScheduleService::save(
                            $orderJobId,
                            (string) ($_POST['start_date'] ?? ''),
                            (string) ($_POST['due_date'] ?? ''),
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Zeitraum gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && (
                isset($_POST['order_job_schedule_move_preview'])
                || isset($_POST['order_job_schedule_move_confirm'])
            )) {
                $kind = (string) ($_POST['kind'] ?? '') === 'step' ? 'step' : 'job';
                $stepId = (int) ($_POST['step_id'] ?? 0);
                $start = (string) ($_POST['beginn'] ?? '');
                $end = $kind === 'step'
                    ? (string) ($_POST['ende'] ?? '')
                    : (string) ($_POST['frist'] ?? '');
                $moveQuery = $kind === 'step'
                    ? '&verschieben=schritt&schritt_id=' . $stepId
                    : '&verschieben=vorgang';
                $formRedirect = '/app?page=auftrag&id=' . $orderJobId . $moveQuery
                    . '&beginn=' . rawurlencode($start)
                    . ($kind === 'step' ? '&ende=' : '&frist=') . rawurlencode($end);
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } elseif (!OrderJobScheduleMoveService::moduleOn()) {
                    Flash::set('error', OrderUiText::message('Der Zeitplan ist ausgeschaltet.'));
                } elseif (isset($_POST['order_job_schedule_move_preview'])) {
                    try {
                        if ($kind === 'step') {
                            OrderJobScheduleMoveService::previewStep($orderJobId, $stepId, $start, $end);
                        } else {
                            OrderJobScheduleMoveService::previewJob($orderJobId, $start, $end);
                        }
                        $redirect = $formRedirect . '&zeigen=1';
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                        $redirect = $formRedirect;
                    }
                } else {
                    try {
                        $confirmed = (string) ($_POST['schedule_move_confirmed'] ?? '') === '1';
                        if ($kind === 'step') {
                            OrderJobScheduleMoveService::confirmStep(
                                $orderJobId,
                                $stepId,
                                $start,
                                $end,
                                $confirmed,
                                (int) $user->id
                            );
                        } else {
                            OrderJobScheduleMoveService::confirmJob(
                                $orderJobId,
                                $start,
                                $end,
                                $confirmed,
                                (int) $user->id
                            );
                        }
                        Flash::set('success', OrderUiText::message('Balken verschoben.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                        $redirect = $formRedirect . '&zeigen=1';
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && (
                isset($_POST['order_job_step_create'])
                || isset($_POST['order_job_step_save'])
                || isset($_POST['order_job_step_done'])
                || isset($_POST['order_job_step_reopen'])
                || isset($_POST['order_job_step_remove'])
            )) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } elseif (!OrderJobStepService::moduleOn()) {
                    Flash::set('error', OrderUiText::message('Der Zeitplan ist ausgeschaltet.'));
                } else {
                    $stepId = (int) ($_POST['step_id'] ?? 0);
                    try {
                        if (isset($_POST['order_job_step_create'])) {
                            OrderJobStepService::create(
                                $orderJobId,
                                (string) ($_POST['step_title'] ?? ''),
                                (string) ($_POST['step_start_date'] ?? ''),
                                (string) ($_POST['step_end_date'] ?? ''),
                                (int) $user->id
                            );
                            Flash::set('success', OrderUiText::message('Schritt angelegt.'));
                        } elseif (isset($_POST['order_job_step_save'])) {
                            OrderJobStepService::save(
                                $orderJobId,
                                $stepId,
                                (string) ($_POST['step_title'] ?? ''),
                                (string) ($_POST['step_start_date'] ?? ''),
                                (string) ($_POST['step_end_date'] ?? ''),
                                (int) $user->id
                            );
                            Flash::set('success', OrderUiText::message('Schritt gespeichert.'));
                        } elseif (isset($_POST['order_job_step_done'])) {
                            OrderJobStepService::markDone($orderJobId, $stepId, (int) $user->id);
                            Flash::set('success', OrderUiText::message('Schritt ist fertig.'));
                        } elseif (isset($_POST['order_job_step_reopen'])) {
                            OrderJobStepService::reopen($orderJobId, $stepId, (int) $user->id);
                            Flash::set('success', OrderUiText::message('Schritt ist wieder offen.'));
                        } else {
                            OrderJobStepService::remove($orderJobId, $stepId, (int) $user->id);
                            Flash::set('success', OrderUiText::message('Schritt entfernt.'));
                        }
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                        if (isset($_POST['order_job_step_save']) && $stepId > 0) {
                            $redirect .= '&schritt=' . $stepId;
                        }
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && (
                isset($_POST['order_job_step_link_add'])
                || isset($_POST['order_job_step_link_remove'])
            )) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } elseif (!OrderJobStepLinkService::moduleOn()) {
                    Flash::set('error', OrderUiText::message('Der Zeitplan ist ausgeschaltet.'));
                } else {
                    try {
                        if (isset($_POST['order_job_step_link_add'])) {
                            OrderJobStepLinkService::add(
                                $orderJobId,
                                (int) ($_POST['predecessor_step_id'] ?? 0),
                                (int) ($_POST['successor_step_id'] ?? 0),
                                (int) $user->id
                            );
                            Flash::set('success', OrderUiText::message('Abhängigkeit gespeichert.'));
                        } else {
                            OrderJobStepLinkService::remove(
                                $orderJobId,
                                (int) ($_POST['link_id'] ?? 0),
                                (int) $user->id
                            );
                            Flash::set('success', OrderUiText::message('Abhängigkeit gelöst.'));
                        }
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_time_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobTimeService::add(
                            $orderJobId,
                            [
                                'contact_id' => (int) ($_POST['contact_id'] ?? 0),
                                'work_date' => (string) ($_POST['work_date'] ?? ''),
                                'minutes' => (string) ($_POST['minutes'] ?? ''),
                                'note' => (string) ($_POST['note'] ?? ''),
                                'time_clock_event_id' => (int) ($_POST['time_clock_event_id'] ?? 0),
                            ],
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Stunden gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_material_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobMaterialService::add(
                            $orderJobId,
                            [
                                'article_id' => (int) ($_POST['article_id'] ?? 0),
                                'quantity' => (string) ($_POST['quantity'] ?? ''),
                                'source' => (string) ($_POST['source'] ?? ''),
                                'stock_movement_id' => (int) ($_POST['stock_movement_id'] ?? 0),
                            ],
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Material gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_equipment_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        $savedEquipment = OrderJobEquipmentService::add(
                            $orderJobId,
                            [
                                'team_asset_id' => (int) ($_POST['team_asset_id'] ?? 0),
                                'start_date' => (string) ($_POST['start_date'] ?? ''),
                                'end_date' => (string) ($_POST['end_date'] ?? ''),
                                'note' => (string) ($_POST['note'] ?? ''),
                            ],
                            (int) $user->id
                        );
                        $equipmentHint = trim((string) ($savedEquipment['overlap_hint'] ?? ''));
                        Flash::set(
                            'success',
                            $equipmentHint !== ''
                                ? OrderUiText::message('Einsatzmittel gespeichert. ' . $equipmentHint)
                                : OrderUiText::message('Einsatzmittel gespeichert.')
                        );
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_assignee_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobAssigneeService::assign(
                            $orderJobId,
                            (int) ($_POST['contact_id'] ?? 0),
                            (int) $user->id,
                            $orderJobOwnLocked
                        );
                        Flash::set('success', OrderUiText::message('Mitarbeiter zugewiesen.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_assignee_release'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobAssigneeService::release(
                            $orderJobId,
                            (int) ($_POST['assignment_id'] ?? 0),
                            (int) $user->id,
                            $orderJobOwnLocked
                        );
                        Flash::set('success', OrderUiText::message('Zuweisung gelöst.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_equipment_release'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobEquipmentService::release(
                            $orderJobId,
                            (int) ($_POST['equipment_id'] ?? 0),
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Einsatzmittel freigegeben.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_acceptance_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobAcceptanceService::addManual(
                            $orderJobId,
                            (string) ($_POST['acceptance_item_label'] ?? ''),
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Zusatzkriterium gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_acceptance_fulfill'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobAcceptanceService::fulfill(
                            $orderJobId,
                            (int) ($_POST['acceptance_item_id'] ?? 0),
                            is_array($_FILES['acceptance_photo'] ?? null) ? $_FILES['acceptance_photo'] : [],
                            (int) $user->id,
                            is_array($_FILES['acceptance_file'] ?? null) ? $_FILES['acceptance_file'] : [],
                            (string) ($_POST['signature_png'] ?? ''),
                            (string) ($_POST['acceptance_signer_name'] ?? '')
                        );
                        Flash::set('success', OrderUiText::message('Kriterium erfüllt.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_acceptance_photo_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobAcceptanceService::attachPhoto(
                            $orderJobId,
                            (int) ($_POST['acceptance_item_id'] ?? 0),
                            is_array($_FILES['acceptance_photo'] ?? null) ? $_FILES['acceptance_photo'] : [],
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Foto gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_photo_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobAcceptanceService::attachJobPhoto(
                            $orderJobId,
                            is_array($_FILES['job_photo'] ?? null) ? $_FILES['job_photo'] : [],
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Foto am Auftrag gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_signature_required_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobAcceptanceService::setRequiresCustomerSignature(
                            $orderJobId,
                            !empty($_POST['requires_customer_signature'])
                        );
                        Flash::set('success', OrderUiText::message('Unterschriftspflicht gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_signature_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobAcceptanceService::saveJobSignature(
                            $orderJobId,
                            (string) ($_POST['signature_png'] ?? ''),
                            (string) ($_POST['job_signer_name'] ?? ''),
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Unterschrift am Auftrag gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_acceptance_file_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobAcceptanceService::attachFile(
                            $orderJobId,
                            (int) ($_POST['acceptance_item_id'] ?? 0),
                            is_array($_FILES['acceptance_file'] ?? null) ? $_FILES['acceptance_file'] : [],
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Datei gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_milestone_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobMilestoneService::add(
                            $orderJobId,
                            (string) ($_POST['milestone_label'] ?? ''),
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Meilenstein gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_milestone_reach'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        OrderJobMilestoneService::markReached(
                            $orderJobId,
                            (int) ($_POST['milestone_id'] ?? 0),
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Meilenstein erreicht.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_customer_token_save'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } elseif (!OrderJobCustomerTokenService::canManage($user)) {
                    Flash::set('error', OrderUiText::message('Den Kundenstand darf nur anlegen, wer das volle Recht hat.'));
                } else {
                    try {
                        $createdToken = OrderJobCustomerTokenService::create(
                            $orderJobId,
                            (string) ($_POST['customer_token_expires'] ?? ''),
                            (int) $user->id
                        );
                        OrderJobCustomerTokenService::rememberOnce(
                            $orderJobId,
                            (string) ($createdToken['token'] ?? '')
                        );
                        Flash::set('success', OrderUiText::message('Schlüssel angelegt. Er steht nur jetzt auf dieser Seite.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_customer_token_revoke'])) {
                $redirect = '/app?page=auftrag&id=' . $orderJobId;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } elseif (!OrderJobCustomerTokenService::canManage($user)) {
                    Flash::set('error', OrderUiText::message('Den Kundenstand darf nur widerrufen, wer das volle Recht hat.'));
                } else {
                    try {
                        OrderJobCustomerTokenService::revoke(
                            $orderJobId,
                            (int) ($_POST['customer_token_id'] ?? 0),
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Schlüssel widerrufen.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            $orderJobCanOpenVoucher = MenuRegistry::canAccess($user, 'buchhaltung-beleg-form');
            $orderJobCanOpenContact = MenuRegistry::canAccess($user, 'kontakte');
            $orderJobCustomerTokenOnce = OrderJobCustomerTokenService::pullOnce($orderJobId);
            $contentTemplate = 'modules/auftrag';
            $title = OrderUiText::shown('Auftrag');
            $currentPage = 'auftrag';
        } elseif ($page === 'auftrag') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'auftraege-board' && MenuRegistry::canAccess($user, 'auftraege-board')) {
            $orderJobOwnLocked = DepartmentAccess::moduleLevel($user, 'auftragsbearbeitung') === 'partial';
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_job_status_save'])) {
                $orderJobId = (int) ($_POST['id'] ?? 0);
                $redirect = '/app?page=auftraege-board';
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    $orderJobRow = $orderJobId > 0 ? OrderJobService::findById($orderJobId) : null;
                    if (
                        $orderJobRow === null
                        || ($orderJobOwnLocked && (int) ($orderJobRow['owner_user_id'] ?? 0) !== (int) $user->id)
                    ) {
                        Flash::set('error', OrderUiText::message('Auftrag nicht gefunden.'));
                    } else {
                        try {
                            OrderJobService::changeStatus(
                                $orderJobId,
                                (string) ($_POST['fulfillment_status'] ?? ''),
                                (int) $user->id
                            );
                            Flash::set('success', OrderUiText::message('Stand gespeichert.'));
                        } catch (Throwable $e) {
                            Flash::set('error', OrderUiText::message($e->getMessage()));
                        }
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            $orderJobOwnOnly = $orderJobOwnLocked;
            OrderJobService::ensureMissingHeads((int) $user->id);
            $orderJobList = OrderJobService::listJobs([
                'own' => $orderJobOwnOnly,
                'user_id' => $user->id,
            ]);
            $orderJobBoardColumns = OrderFulfillmentSettings::boardColumns();
            $contentTemplate = 'modules/auftraege-board';
            $title = OrderUiText::shown('Board');
            $currentPage = 'auftraege-board';
        } elseif ($page === 'auftraege-board') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'auftraege-auswertung' && MenuRegistry::canAccess($user, 'auftraege-auswertung')) {
            OrderJobService::ensureMissingHeads((int) $user->id);
            $orderJobOverview = OrderJobResultService::overview([
                'from' => (string) ($_GET['von'] ?? ''),
                'to' => (string) ($_GET['bis'] ?? ''),
                'contact_id' => (int) ($_GET['kunde'] ?? 0),
                'owner_user_id' => (int) ($_GET['verantwortlich'] ?? 0),
            ]);
            if (trim((string) ($_GET['download'] ?? '')) === 'csv') {
                if (!OrderJobResultService::canSeeOverview($user)) {
                    header('Location: /app', true, 302);
                    exit;
                }
                $csvFrom = (string) ($orderJobOverview['from'] ?? '');
                $csvTo = (string) ($orderJobOverview['to'] ?? '');
                $csvName = 'auftragsauswertung';
                if ($csvFrom !== '') {
                    $csvName .= '-' . $csvFrom;
                }
                if ($csvTo !== '') {
                    $csvName .= '-' . $csvTo;
                }
                $csvName .= '.csv';
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $csvName . '"');
                echo OrderJobResultService::overviewCsv($orderJobOverview);
                exit;
            }
            $orderJobCanExportCsv = OrderJobResultService::canSeeOverview($user);
            $contentTemplate = 'modules/auftraege-auswertung';
            $title = OrderUiText::shown('Auswertung');
            $currentPage = 'auftraege-auswertung';
        } elseif ($page === 'auftraege-auswertung') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'auftraege-pipeline' && MenuRegistry::canAccess($user, 'auftraege-pipeline')) {
            $orderPipelineFilter = OrderJobService::normalizePipelineFilter((string) ($_GET['stand'] ?? ''));
            if ((string) ($_GET['nachfassen'] ?? '') === '1') {
                $orderPipelineFilter = 'nachfassen';
            }
            $orderPipelineList = OrderJobService::listPipelineOffers([
                'status' => $orderPipelineFilter,
            ]);
            $orderPipelineCanOpenVoucher = MenuRegistry::canAccess($user, 'buchhaltung-beleg-form');
            $contentTemplate = 'modules/auftraege-pipeline';
            $title = OrderUiText::shown('Angebote');
            $currentPage = 'auftraege-pipeline';
        } elseif ($page === 'auftraege-pipeline') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'auftraege-zeitplan' && MenuRegistry::canAccess($user, 'auftraege-zeitplan')) {
            $orderScheduleOwnLocked = DepartmentAccess::moduleLevel($user, 'auftragsbearbeitung') === 'partial';
            $scheduleFilterQuery = static function (array $source): string {
                return 'von=' . rawurlencode((string) ($source['von'] ?? ''))
                    . '&bis=' . rawurlencode((string) ($source['bis'] ?? ''))
                    . '&massstab=' . rawurlencode((string) ($source['massstab'] ?? ''))
                    . '&status=' . rawurlencode((string) ($source['status'] ?? ''))
                    . '&verantwortlich=' . rawurlencode((string) ($source['verantwortlich'] ?? ''))
                    . '&ueberfaellig=' . rawurlencode((string) ($source['ueberfaellig'] ?? ''));
            };
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && (
                isset($_POST['order_job_schedule_move_preview'])
                || isset($_POST['order_job_schedule_move_confirm'])
            )) {
                $moveJobId = (int) ($_POST['id'] ?? 0);
                $start = (string) ($_POST['beginn'] ?? '');
                $due = (string) ($_POST['frist'] ?? '');
                $base = '/app?page=auftraege-zeitplan&' . $scheduleFilterQuery($_POST);
                $formRedirect = $base . '&verschieben=' . $moveJobId
                    . '&beginn=' . rawurlencode($start)
                    . '&frist=' . rawurlencode($due);
                $redirect = $base;
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', OrderUiText::message('Ungültiges Formular (CSRF).'));
                } elseif (!OrderJobScheduleMoveService::moduleOn()) {
                    Flash::set('error', OrderUiText::message('Der Zeitplan ist ausgeschaltet.'));
                } elseif (!OrderJobScheduleMoveService::visibleTo($moveJobId, (int) $user->id, $orderScheduleOwnLocked)) {
                    Flash::set('error', OrderUiText::message('Auftrag nicht gefunden.'));
                } elseif (isset($_POST['order_job_schedule_move_preview'])) {
                    try {
                        OrderJobScheduleMoveService::previewJob($moveJobId, $start, $due);
                        $redirect = $formRedirect . '&zeigen=1';
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                        $redirect = $formRedirect;
                    }
                } else {
                    try {
                        OrderJobScheduleMoveService::confirmJob(
                            $moveJobId,
                            $start,
                            $due,
                            (string) ($_POST['schedule_move_confirmed'] ?? '') === '1',
                            (int) $user->id
                        );
                        Flash::set('success', OrderUiText::message('Balken verschoben.'));
                    } catch (Throwable $e) {
                        Flash::set('error', OrderUiText::message($e->getMessage()));
                        $redirect = $formRedirect . '&zeigen=1';
                    }
                }
                header('Location: ' . $redirect, true, 302);
                exit;
            }
            OrderJobService::ensureMissingHeads((int) $user->id);
            $orderScheduleOverview = OrderJobScheduleService::overview([
                'status' => (string) ($_GET['status'] ?? ''),
                'own' => $orderScheduleOwnLocked,
                'user_id' => (int) $user->id,
                'owner_user_id' => $orderScheduleOwnLocked ? (int) $user->id : (int) ($_GET['verantwortlich'] ?? 0),
                'overdue' => (string) ($_GET['ueberfaellig'] ?? '') === '1',
                'from' => (string) ($_GET['von'] ?? ''),
                'to' => (string) ($_GET['bis'] ?? ''),
                'scale' => (string) ($_GET['massstab'] ?? ''),
            ]);
            $orderScheduleMove = null;
            $moveJobId = (int) ($_GET['verschieben'] ?? 0);
            if (
                $moveJobId > 0
                && OrderJobScheduleMoveService::visibleTo($moveJobId, (int) $user->id, $orderScheduleOwnLocked)
            ) {
                $orderScheduleMove = OrderJobScheduleMoveService::screen(
                    $moveJobId,
                    'job',
                    0,
                    (string) ($_GET['beginn'] ?? ''),
                    (string) ($_GET['frist'] ?? ''),
                    (string) ($_GET['zeigen'] ?? '') === '1'
                );
            }
            $contentTemplate = 'modules/auftraege-zeitplan';
            $title = OrderUiText::shown('Zeitplan');
            $currentPage = 'auftraege-zeitplan';
        } elseif ($page === 'auftraege-zeitplan') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'artikel-leistungen' && MenuRegistry::canAccess($user, 'artikel-leistungen')) {
            if (MenuRegistry::isGutscheinEnabled()) {
                GiftVoucherRepository::ensureReady();
            }
            PurchaseListService::rebuildFromStock();
            $rawList = strtolower(trim((string) ($_GET['list'] ?? $_GET['catalog_view'] ?? '')));
            $catalogView = match ($rawList) {
                'purchase', 'einkauf' => 'purchase',
                'ordered', 'nachbestellt' => 'ordered',
                'ignored', 'ignore' => 'ignored',
                default => 'catalog',
            };
            $rawKind = isset($_GET['kind']) ? strtolower(trim((string) $_GET['kind'])) : 'all';
            if ($rawKind === 'product' || $rawKind === 'article') {
                $catalogFilter = CalendarArticleCatalog::KIND_PRODUCT;
            } elseif ($rawKind === 'service' || $rawKind === 'leistung') {
                $catalogFilter = CalendarArticleCatalog::KIND_SERVICE;
            } else {
                $catalogFilter = 'all';
            }
            $calendarArticles = CalendarArticleRepository::all(false, $catalogFilter === 'all' ? null : $catalogFilter);
            $catalogSearchQuery = trim((string) ($_GET['q'] ?? ''));
            $catalogSearchNeedsQuery = false;
            $catalogSearchMatchCount = count($calendarArticles);
            $catalogSearchLimit = ArticlePropertyRepository::CATALOG_SEARCH_LIMIT;
            $catalogFilterFields = ArticlePropertyRepository::catalogFilterFields();
            $catalogFilterValues = ArticlePropertyRepository::catalogFilterValuesFromRequest($_GET, $catalogFilterFields);
            if ($catalogView === 'catalog') {
                $calendarArticles = ArticlePropertyRepository::filterCatalog($calendarArticles, $catalogFilterValues);
                $catalogSearch = ArticlePropertyRepository::searchCatalog($calendarArticles, $catalogSearchQuery);
                $calendarArticles = $catalogSearch['articles'];
                $catalogSearchQuery = $catalogSearch['query'];
                $catalogSearchNeedsQuery = $catalogSearch['needs_query'];
                $catalogSearchMatchCount = $catalogSearch['match_count'];
                $catalogSearchLimit = $catalogSearch['limit'];
            }
            $catalogSort = CalendarArticleCatalogSorter::normalizeColumn(
                isset($_GET['sort']) ? (string) $_GET['sort'] : ''
            );
            $catalogSortDir = CalendarArticleCatalogSorter::normalizeDir(
                isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc'
            );
            $articlePropertyGroups = ArticlePropertyRepository::listGroups();
            foreach ($articlePropertyGroups as &$propertyGroup) {
                $propertyGroup['property_count'] = count(ArticlePropertyRepository::listProperties((int) ($propertyGroup['id'] ?? 0), false));
            }
            unset($propertyGroup);
            $articlePropertyFormGroups = ArticlePropertyRepository::activeFormGroups();
            $articleIds = array_map(static fn (array $a): int => (int) ($a['id'] ?? 0), $calendarArticles);
            $purchaseSourcesByArticle = ArticlePurchaseSourceRepository::forArticles($articleIds);
            $packUnitsByArticle = ArticlePackUnitRepository::forArticles($articleIds);
            $articlePropertyValuesByArticle = ArticlePropertyRepository::valuesMapsForArticles($articleIds, true);
            foreach ($calendarArticles as &$articleRow) {
                $aid = (int) ($articleRow['id'] ?? 0);
                $sources = $purchaseSourcesByArticle[$aid] ?? [];
                $articleRow['purchase_sources'] = $sources;
                $articleRow['pack_units'] = $packUnitsByArticle[$aid] ?? [];
                $articleRow['property_values'] = $articlePropertyValuesByArticle[$aid] ?? [];
                $articleRow['stock_lots'] = (!empty($articleRow['track_lot']) || !empty($articleRow['track_serial']))
                    ? StockLotRepository::forArticle($aid, true)
                    : [];
                $preferred = null;
                foreach ($sources as $src) {
                    if (!empty($src['is_preferred'])) {
                        $preferred = $src;
                        break;
                    }
                }
                if ($preferred === null && $sources !== []) {
                    $preferred = $sources[0];
                }
                $articleRow['reorder_url'] = (string) ($preferred['order_url'] ?? '');
                $articleRow['reorder_label'] = (string) ($preferred['label'] ?? '');
                $articleRow['reorder_price'] = $preferred !== null ? (float) ($preferred['purchase_price'] ?? 0) : null;
                $articleRow['has_purchase_source'] = $preferred !== null;
            }
            unset($articleRow);
            if ($catalogSort !== '') {
                $areaNamesForSort = [];
                foreach ($calendarAreas as $areaRow) {
                    $areaNamesForSort[(int) ($areaRow['id'] ?? 0)] = (string) ($areaRow['name'] ?? '');
                }
                $calendarArticles = CalendarArticleCatalogSorter::sort(
                    $calendarArticles,
                    $catalogSort,
                    $catalogSortDir,
                    $areaNamesForSort
                );
            }
            $supplierContactOptions = ArticlePurchaseSourceRepository::supplierContactOptions();
            $purchaseListOpen = $catalogView === 'purchase' ? PurchaseListService::listOpen() : [];
            $purchaseListOrdered = $catalogView === 'ordered' ? PurchaseListService::listOrdered() : [];
            $purchaseListIgnored = $catalogView === 'ignored' ? PurchaseListService::listIgnored() : [];
            $purchaseOrderArticleOptions = [];
            if ($catalogView === 'ordered') {
                foreach (CalendarArticleRepository::all(true, CalendarArticleCatalog::KIND_PRODUCT) as $prod) {
                    if (empty($prod['track_stock'])) {
                        continue;
                    }
                    $purchaseOrderArticleOptions[] = [
                        'id' => (int) ($prod['id'] ?? 0),
                        'label' => trim((string) ($prod['article_number'] ?? '')) . ' — ' . trim((string) ($prod['title'] ?? '')),
                    ];
                }
            }
            $openOrderUrl = '';
            $rawOpenOrder = trim((string) ($_GET['open_order_url'] ?? ''));
            if ($rawOpenOrder !== '' && preg_match('#^https?://#i', $rawOpenOrder) && filter_var($rawOpenOrder, FILTER_VALIDATE_URL)) {
                $openOrderUrl = $rawOpenOrder;
            }
            $contentTemplate = 'modules/artikel-leistungen';
            $title = WarehouseUiText::shown('Artikel & Leistungen');
            $currentPage = 'artikel-leistungen';
        } elseif ($page === 'artikel-leistungen') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'lager' && MenuRegistry::canAccess($user, 'lager')) {
            $lagerGate = AcademyGateService::gateStatus($user, 'lager');
            if ($lagerGate !== null && ($lagerGate['blocked'] ?? false)) {
                header(
                    'Location: /app?page=akademie&view=kurs&slug=' . rawurlencode((string) ($lagerGate['course_slug'] ?? '')),
                    true,
                    302
                );
                exit;
            }
            PurchaseListService::rebuildFromStock();
            $lagerView = trim((string) ($_GET['view'] ?? 'overview'));
            if (!in_array($lagerView, ['overview', 'bewegungen', 'wareneingang', 'warenausgang', 'platz-check', 'inventur'], true)) {
                $lagerView = 'overview';
            }
            $download = trim((string) ($_GET['download'] ?? ''));
            if ($download === 'csv') {
                $rows = StockMovementService::exportOverviewCsvRows();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="lagerbestand-' . date('Y-m-d') . '.csv"');
                $out = fopen('php://output', 'w');
                if ($out !== false) {
                    fprintf($out, "\xEF\xBB\xBF");
                    fputcsv($out, ['Artikelnummer', 'Bezeichnung', 'Positionscode', 'Einheit', 'Bestand', 'Reserviert', 'In Auslieferung', 'Nachbestellt', 'Verfügbar', 'Mindestbestand', 'Unter Mindest'], ';');
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            $row['article_number'],
                            $row['title'],
                            $row['position_code'],
                            $row['unit'],
                            $row['stock_qty'],
                            $row['reserved_qty'] ?? '0',
                            $row['in_transit_qty'] ?? '0',
                            $row['on_order_qty'] ?? '0',
                            $row['available_qty'] ?? $row['stock_qty'],
                            $row['min_stock'],
                            $row['low_stock'],
                        ], ';');
                    }
                    fclose($out);
                }
                exit;
            }
            if ($download === 'inventory') {
                $invId = (int) ($_GET['id'] ?? 0);
                $rows = StockInventoryService::exportInventoryCsv($invId);
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="inventur-' . $invId . '.csv"');
                $out = fopen('php://output', 'w');
                if ($out !== false) {
                    fprintf($out, "\xEF\xBB\xBF");
                    fputcsv($out, ['Artikelnummer', 'Bezeichnung', 'Positionscode', 'Einheit', 'Buchbestand', 'Gezählt', 'Differenz'], ';');
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            $row['article_number'],
                            $row['title'],
                            $row['position_code'],
                            $row['unit'],
                            $row['book_quantity'],
                            $row['counted_quantity'],
                            $row['diff_quantity'],
                        ], ';');
                    }
                    fclose($out);
                }
                exit;
            }
            if ($download === 'inventur-print') {
                $mode = trim((string) ($_GET['mode'] ?? 'blank'));
                $invId = (int) ($_GET['id'] ?? 0);
                $ort = trim((string) ($_GET['ort'] ?? ''));
                $halle = trim((string) ($_GET['halle'] ?? ''));
                $regal = trim((string) ($_GET['regal'] ?? ''));
                try {
                    StockInventoryPrintService::send(
                        $invId > 0 ? $invId : null,
                        $mode,
                        $ort,
                        $halle,
                        $regal
                    );
                } catch (Throwable $e) {
                    Flash::set('error', WarehouseUiText::message($e->getMessage()));
                    header('Location: /app?page=lager&view=inventur', true, 302);
                }
                exit;
            }
            $canEdit = RoleResolver::canEdit($user);
            $stockItems = StockMovementService::stockOverview(false);
            $stockReorderMap = ArticlePurchaseSourceRepository::forArticles(
                array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $stockItems)
            );
            foreach ($stockItems as &$stockItem) {
                $sid = (int) ($stockItem['id'] ?? 0);
                $sources = $stockReorderMap[$sid] ?? [];
                $preferred = null;
                foreach ($sources as $src) {
                    if (!empty($src['is_preferred'])) {
                        $preferred = $src;
                        break;
                    }
                }
                if ($preferred === null && $sources !== []) {
                    $preferred = $sources[0];
                }
                $stockItem['reorder_url'] = (string) ($preferred['order_url'] ?? '');
                $stockItem['reorder_label'] = (string) ($preferred['label'] ?? '');
                $stockItem['reorder_price'] = $preferred !== null ? (float) ($preferred['purchase_price'] ?? 0) : null;
                $stockItem['has_purchase_source'] = $preferred !== null;
            }
            unset($stockItem);
            $lagerListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $lagerPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $lagerSort = TableSort::normalizeColumn(
                isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                ['number', 'title', 'position', 'stock', 'available', 'min']
            );
            $lagerSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
            if ($lagerSort !== '') {
                $stockItems = (new TableSort(
                    ['number', 'title', 'position', 'stock', 'available', 'min'],
                    '/app?page=lager',
                    $lagerSort,
                    $lagerSortDir,
                    ['view' => $lagerView]
                ))->sortRows($stockItems, [
                    'number' => static fn (array $a, array $b): int => TableSort::naturalCompare(
                        trim((string) ($a['article_number'] ?? '')),
                        trim((string) ($b['article_number'] ?? ''))
                    ),
                    'title' => 'string',
                    'position' => static fn (array $a, array $b): int => strnatcasecmp(
                        (string) ($a['stock_position_code'] ?? ''),
                        (string) ($b['stock_position_code'] ?? '')
                    ),
                    'stock' => static fn (array $a, array $b): int =>
                        ((float) ($a['stock_qty'] ?? 0)) <=> ((float) ($b['stock_qty'] ?? 0)),
                    'available' => static fn (array $a, array $b): int =>
                        ((float) ($a['available_qty'] ?? $a['stock_qty'] ?? 0))
                        <=> ((float) ($b['available_qty'] ?? $b['stock_qty'] ?? 0)),
                    'min' => static fn (array $a, array $b): int =>
                        ((float) ($a['min_stock'] ?? 0)) <=> ((float) ($b['min_stock'] ?? 0)),
                ]);
            }
            $stockList = ListPagination::paginateArray($stockItems, $lagerListPage, $lagerPerPage);
            $stockItems = $stockList['items'];
            $stockMovementList = StockMovementRepository::paginate($lagerListPage, $lagerPerPage);
            $stockMovements = $stockMovementList['items'];
            $openInventories = StockInventoryService::openInventories();
            $activeInventory = $openInventories[0] ?? null;
            $activeInventoryLines = $activeInventory !== null
                ? StockInventoryService::linesForInventory((int) $activeInventory['id'])
                : [];
            $stockInventories = Database::isConfigured()
                ? (Database::pdo()->query(
                    "SELECT * FROM dg_stock_inventories ORDER BY inventory_date DESC, id DESC LIMIT 20"
                )->fetchAll(PDO::FETCH_ASSOC) ?: [])
                : [];
            $stockOutboundVouchers = in_array($lagerView, ['warenausgang'], true)
                ? StockReceiptIssueService::outboundVoucherOptions()
                : [];
            if ($lagerView === 'platz-check') {
                $stockPlaces = StockStructureRepository::allPlaces();
            }
            $contentTemplate = 'modules/lager';
            $title = WarehouseUiText::shown('Lager');
            $currentPage = 'lager';
        } elseif ($page === 'lager') {
            header('Location: /app', true, 302);
            exit;
        } elseif (
            (
                $page === 'rezeptur'
                || $page === 'rezeptur-form'
                || $page === 'rezeptur-maschinen'
                || $page === 'rezeptur-maschine-form'
                || $page === 'rezeptur-fliesslinien'
            )
            && MenuRegistry::canAccess($user, $page)
        ) {
            RecipeRepository::ensureReady();
            WorkCenterRepository::ensureReady();
            if ($page === 'rezeptur-fliesslinien') {
                ProductionLineStore::ensureReady();
                $productionLineList = ProductionLineStore::listLines(false);
                $productionLineDetail = null;
                $productionLineBuffers = [];
                $productionLineStatus = null;
                $lineViewId = max(0, (int) ($_GET['id'] ?? 0));
                if ($lineViewId > 0) {
                    $productionLineDetail = ProductionLineStore::getLineWithStations($lineViewId);
                    if ($productionLineDetail === null) {
                        Flash::set('error', WarehouseUiText::message('Linie nicht gefunden.'));
                        header('Location: /app?page=rezeptur-fliesslinien', true, 302);
                        exit;
                    }
                    $productionLineBuffers = ProductionLineStore::listBuffers($lineViewId);
                    $statusOpts = [];
                    $downMerged = ProductionLineStationDownGate::mergeIntoEvaluateOptions(
                        $productionLineDetail['stations'] ?? [],
                        $statusOpts
                    );
                    $productionLineStatus = ProductionLineStatusService::evaluate(
                        $lineViewId,
                        $downMerged['options'] ?? []
                    );
                }
                $workCenterOptions = WorkCenterRepository::listAll(true);
                $canEdit = RoleResolver::canEdit($user);
                $dbConnected = Database::isConfigured();
                $contentTemplate = 'modules/rezeptur-fliesslinien';
                $title = WarehouseUiText::shown('Fließlinien');
                $currentPage = 'rezeptur';
            } elseif ($page === 'rezeptur-form') {
                if (empty($formError)) {
                    $recipeId = (int) ($_GET['id'] ?? 0);
                    $action = (string) ($_GET['action'] ?? ($recipeId > 0 ? 'edit' : 'new'));
                    if ($action === 'edit' && $recipeId > 0) {
                        if (RecipeRepository::find($recipeId) === null) {
                            Flash::set('error', WarehouseUiText::message('Rezept nicht gefunden.'));
                            header('Location: /app?page=rezeptur', true, 302);
                            exit;
                        }
                        $recipeForm = RecipeRepository::formForId($recipeId);
                    } else {
                        $recipeId = null;
                        $recipeForm = RecipeRepository::emptyForm();
                    }
                }
                $recipeArticleOptions = [];
                $recipeWorkCenterOptions = [];
                if ($dbConnected) {
                    foreach (CalendarArticleRepository::all(true) as $artRow) {
                        if (!is_array($artRow)) {
                            continue;
                        }
                        $aid = (int) ($artRow['id'] ?? 0);
                        if ($aid <= 0) {
                            continue;
                        }
                        $recipeArticleOptions[] = [
                            'id' => $aid,
                            'title' => (string) ($artRow['title'] ?? ('#' . $aid)),
                        ];
                    }
                    foreach (WorkCenterRepository::listAll(true) as $wcRow) {
                        if (!is_array($wcRow)) {
                            continue;
                        }
                        $wid = (int) ($wcRow['id'] ?? 0);
                        if ($wid <= 0) {
                            continue;
                        }
                        $recipeWorkCenterOptions[] = [
                            'id' => $wid,
                            'name' => (string) ($wcRow['name'] ?? ('#' . $wid)),
                        ];
                    }
                }
                if (!isset($recipeForm) || !is_array($recipeForm)) {
                    $recipeForm = RecipeRepository::emptyForm();
                }
                $recipeCalc = null;
                $recipeSnapshots = [];
                $recipeActuals = [];
                $recipeAuxiliaryMaterials = [];
                if (($recipeId ?? 0) > 0) {
                    try {
                        $recipeAuxiliaryMaterials = MachinePlanningRepository::listAuxiliaryMaterials((int) $recipeId, false);
                    } catch (Throwable) {
                        $recipeAuxiliaryMaterials = [];
                    }
                    try {
                        $recipeForm['id'] = (int) $recipeId;
                        $recipeCalc = RecipeCostService::calculate(
                            $recipeForm,
                            $recipeForm['bom'] ?? [],
                            $recipeForm['routing'] ?? [],
                            null,
                            array_values(array_filter($recipeAuxiliaryMaterials, static fn (array $row): bool => !empty($row['is_active'])))
                        );
                    } catch (Throwable) {
                        $recipeCalc = null;
                    }
                    try {
                        $recipeSnapshots = RecipeSnapshotRepository::listForRecipe((int) $recipeId, 15);
                        $recipeActuals = RecipeActualRepository::mapForRecipe((int) $recipeId);
                    } catch (Throwable) {
                        $recipeSnapshots = [];
                        $recipeActuals = [];
                    }
                }
                $contentTemplate = 'modules/rezeptur-form';
                $title = WarehouseUiText::shown((($recipeId ?? 0) > 0) ? 'Rezept bearbeiten' : 'Neues Rezept');
                $currentPage = 'rezeptur';
            } elseif ($page === 'rezeptur-maschinen') {
                $workCenterList = WorkCenterRepository::listAll(false);
                $machineCapacityProfiles = MachinePlanningRepository::listCapacityProfiles(null, false);
                $machineMaintenancePlans = MachinePlanningRepository::listMaintenancePlans(null, false);
                $machineMaintenanceLogs = MachinePlanningRepository::listMaintenanceLogs();
                $machineBookingFilterWorkCenterId = max(0, (int) ($_GET['booking_work_center_id'] ?? 0));
                $machineBookingFilterFrom = trim((string) ($_GET['booking_from'] ?? ''));
                $machineBookingFilterTo = trim((string) ($_GET['booking_to'] ?? ''));
                $machineBookingStartsBefore = $machineBookingFilterTo !== '' ? $machineBookingFilterTo . ' 23:59:59' : null;
                $machineBookingEndsAfter = $machineBookingFilterFrom !== '' ? $machineBookingFilterFrom . ' 00:00:00' : null;
                $machineBookingWindows = MachinePlanningRepository::listBookingWindows(
                    $machineBookingFilterWorkCenterId > 0 ? $machineBookingFilterWorkCenterId : null,
                    $machineBookingStartsBefore,
                    $machineBookingEndsAfter,
                    false
                );
                $machineBookingCalMode = trim((string) ($_GET['booking_cal_mode'] ?? 'month'));
                if (!in_array($machineBookingCalMode, ['month', 'week'], true)) {
                    $machineBookingCalMode = 'month';
                }
                $machineBookingCalYm = trim((string) ($_GET['booking_cal_ym'] ?? ''));
                if (!preg_match('/^\d{4}-\d{2}$/', $machineBookingCalYm)) {
                    $machineBookingCalYm = $machineBookingFilterFrom !== ''
                        ? substr($machineBookingFilterFrom, 0, 7)
                        : date('Y-m');
                }
                $machineBookingCalWeek = trim((string) ($_GET['booking_cal_week'] ?? ''));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $machineBookingCalWeek)) {
                    $machineBookingCalWeek = $machineBookingFilterFrom !== ''
                        ? $machineBookingFilterFrom
                        : (($machineBookingCalYm !== '' ? $machineBookingCalYm . '-01' : date('Y-m-d')));
                }
                if ($machineBookingCalMode === 'week') {
                    $calWeekTs = strtotime($machineBookingCalWeek . ' 12:00:00') ?: time();
                    $calDow = (int) date('N', $calWeekTs);
                    $calWeekStartTs = strtotime('-' . ($calDow - 1) . ' days', strtotime(date('Y-m-d', $calWeekTs) . ' 12:00:00'));
                    $calRangeStart = date('Y-m-d 00:00:00', $calWeekStartTs);
                    $calRangeEnd = date('Y-m-d 23:59:59', strtotime('+6 days', $calWeekStartTs));
                    $machineBookingCalYm = date('Y-m', $calWeekStartTs);
                } else {
                    $calMonthTs = strtotime($machineBookingCalYm . '-01 12:00:00') ?: time();
                    $machineBookingCalYm = date('Y-m', $calMonthTs);
                    $calRangeStart = date('Y-m-01 00:00:00', $calMonthTs);
                    $calRangeEnd = date('Y-m-t 23:59:59', $calMonthTs);
                }
                $machineBookingCalendarWindows = MachinePlanningRepository::listBookingWindows(
                    $machineBookingFilterWorkCenterId > 0 ? $machineBookingFilterWorkCenterId : null,
                    $calRangeEnd,
                    $calRangeStart,
                    false
                );
                $machineBookingCalendar = MachinePlanningRepository::buildBookingCalendarGrid(
                    $machineBookingCalendarWindows,
                    $machineBookingCalMode,
                    $machineBookingCalYm,
                    $machineBookingCalWeek
                );
                $machineBookingEditId = max(0, (int) ($_GET['booking_edit_id'] ?? 0));
                $machineBookingEdit = $machineBookingEditId > 0
                    ? MachinePlanningRepository::findBookingWindow($machineBookingEditId)
                    : null;
                if ($machineBookingEditId > 0 && $machineBookingEdit === null) {
                    Flash::set('error', WarehouseUiText::message('Belegungsfenster zum Bearbeiten nicht gefunden.'));
                    header('Location: /app?page=rezeptur-maschinen#booking', true, 302);
                    exit;
                }
                if (
                    is_array($machineBookingEdit)
                    && (string) ($machineBookingEdit['booking_status'] ?? '') === 'cancelled'
                ) {
                    Flash::set('error', WarehouseUiText::message('Stornierte Belegungsfenster können nicht bearbeitet werden.'));
                    header('Location: /app?page=rezeptur-maschinen#booking', true, 302);
                    exit;
                }
                $machineRecipeOptions = RecipeRepository::listAll();
                if (($_GET['booking_export'] ?? '') === 'csv') {
                    $exportRates = RecipeCostSettings::get();
                    $workCenterNames = [];
                    $workCenterHourlyCosts = [];
                    foreach ($workCenterList as $center) {
                        $centerId = (int) ($center['id'] ?? 0);
                        $workCenterNames[$centerId] = (string) ($center['name'] ?? '');
                        $workCenterHourlyCosts[$centerId] = RecipeCostService::breakdown($center, $exportRates);
                    }
                    $maintenancePlanNames = [];
                    $maintenancePlanEstimatedCosts = [];
                    foreach ($machineMaintenancePlans as $plan) {
                        $planId = (int) ($plan['id'] ?? 0);
                        $maintenancePlanNames[$planId] = (string) ($plan['title'] ?? '');
                        $maintenancePlanEstimatedCosts[$planId] = (float) ($plan['estimated_material_cost'] ?? 0) + (float) ($plan['estimated_service_cost'] ?? 0);
                    }
                    $recipeNames = [];
                    foreach ($machineRecipeOptions as $recipe) {
                        $recipeNames[(int) ($recipe['id'] ?? 0)] = (string) ($recipe['title'] ?? '');
                    }
                    $typeLabels = [
                        'production' => 'Produktion',
                        'maintenance' => 'Wartung',
                        'blocked' => 'Sperrzeit',
                        'other' => 'Sonstiges',
                    ];
                    $statusLabels = [
                        'planned' => 'geplant',
                        'done' => 'erledigt',
                        'cancelled' => 'storniert',
                    ];
                    $csvCell = static function (mixed $value): string {
                        $text = (string) $value;
                        $trimmed = ltrim($text);
                        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
                            return "'" . $text;
                        }

                        return $text;
                    };
                    $exportSummary = [
                        'total_hours' => 0.0,
                        'production_hours' => 0.0,
                        'maintenance_hours' => 0.0,
                        'blocked_hours' => 0.0,
                        'other_hours' => 0.0,
                        'estimated_maintenance_cost' => 0.0,
                        'machine_cost' => 0.0,
                        'loaded_cost' => 0.0,
                    ];
                    foreach ($machineBookingWindows as $booking) {
                        if (($booking['booking_status'] ?? '') === 'cancelled') {
                            continue;
                        }
                        $bookingStart = strtotime((string) ($booking['starts_at'] ?? ''));
                        $bookingEnd = strtotime((string) ($booking['ends_at'] ?? ''));
                        if ($bookingStart === false || $bookingEnd === false || $bookingEnd <= $bookingStart) {
                            continue;
                        }
                        $hours = ($bookingEnd - $bookingStart) / 3600;
                        $exportSummary['total_hours'] += $hours;
                        $hourlyCosts = $workCenterHourlyCosts[(int) ($booking['work_center_id'] ?? 0)] ?? null;
                        if (is_array($hourlyCosts)) {
                            $exportSummary['machine_cost'] += $hours * (float) ($hourlyCosts['machine_per_h'] ?? 0);
                            $exportSummary['loaded_cost'] += $hours * (float) ($hourlyCosts['loaded_per_h'] ?? 0);
                        }
                        $type = (string) ($booking['booking_type'] ?? 'other');
                        if ($type === 'production') {
                            $exportSummary['production_hours'] += $hours;
                        } elseif ($type === 'maintenance') {
                            $exportSummary['maintenance_hours'] += $hours;
                        } elseif ($type === 'blocked') {
                            $exportSummary['blocked_hours'] += $hours;
                        } else {
                            $exportSummary['other_hours'] += $hours;
                        }
                        $planId = (int) ($booking['maintenance_plan_id'] ?? 0);
                        if ($planId > 0) {
                            $exportSummary['estimated_maintenance_cost'] += $maintenancePlanEstimatedCosts[$planId] ?? 0.0;
                        }
                    }
                    $exportMachineCount = $machineBookingFilterWorkCenterId > 0 ? 1 : max(0, count($workCenterList));
                    $exportAvailableHours = MachinePlanningRepository::bookingAvailableHours(
                        $machineBookingWindows,
                        $machineBookingFilterFrom,
                        $machineBookingFilterTo,
                        $exportMachineCount
                    );
                    $exportUtilizationPct = MachinePlanningRepository::bookingUtilizationPercent(
                        (float) $exportSummary['total_hours'],
                        $exportAvailableHours
                    );
                    $exportProductionUtilizationPct = MachinePlanningRepository::bookingUtilizationPercent(
                        (float) $exportSummary['production_hours'],
                        $exportAvailableHours
                    );
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="maschinen-belegung.csv"');
                    $out = fopen('php://output', 'wb');
                    if ($out === false) {
                        exit;
                    }
                    fwrite($out, "\xEF\xBB\xBF");
                    fputcsv($out, ['Auswertung', 'Maschinenbelegung'], ';');
                    fputcsv($out, ['Filter Maschine', $csvCell($machineBookingFilterWorkCenterId > 0 ? ($workCenterNames[$machineBookingFilterWorkCenterId] ?? ('#' . $machineBookingFilterWorkCenterId)) : 'Alle')], ';');
                    fputcsv($out, ['Filter von', $machineBookingFilterFrom], ';');
                    fputcsv($out, ['Filter bis', $machineBookingFilterTo], ';');
                    fputcsv($out, ['Maschinenanzahl Auslastung', (string) $exportMachineCount], ';');
                    fputcsv($out, ['Gesamtstunden', number_format($exportSummary['total_hours'], 2, ',', '.')], ';');
                    fputcsv($out, ['Produktionsstunden', number_format($exportSummary['production_hours'], 2, ',', '.')], ';');
                    fputcsv($out, ['Wartungsstunden', number_format($exportSummary['maintenance_hours'], 2, ',', '.')], ';');
                    fputcsv($out, ['Sperrzeitstunden', number_format($exportSummary['blocked_hours'], 2, ',', '.')], ';');
                    fputcsv($out, ['Sonstige Stunden', number_format($exportSummary['other_hours'], 2, ',', '.')], ';');
                    fputcsv($out, ['Verfügbare Stunden', $exportAvailableHours !== null ? number_format($exportAvailableHours, 2, ',', '.') : ''], ';');
                    fputcsv($out, ['Auslastung belegt %', $exportUtilizationPct !== null ? number_format($exportUtilizationPct, 1, ',', '.') : ''], ';');
                    fputcsv($out, ['Auslastung Produktion %', $exportProductionUtilizationPct !== null ? number_format($exportProductionUtilizationPct, 1, ',', '.') : ''], ';');
                    fputcsv($out, ['Wartungskosten geschätzt', number_format($exportSummary['estimated_maintenance_cost'], 2, ',', '.')], ';');
                    fputcsv($out, ['Maschinenkosten Vorschlag', number_format($exportSummary['machine_cost'], 2, ',', '.')], ';');
                    fputcsv($out, ['inkl. Lohn Vorschlag', number_format($exportSummary['loaded_cost'], 2, ',', '.')], ';');
                    fputcsv($out, [], ';');
                    fputcsv($out, ['Maschine', 'Typ', 'Titel', 'Start', 'Ende', 'Rezeptur', 'Wartungsplan', 'Output', 'Einheit', 'Status', 'Notiz'], ';');
                    foreach ($machineBookingWindows as $booking) {
                        $recipeId = (int) ($booking['recipe_id'] ?? 0);
                        $planId = (int) ($booking['maintenance_plan_id'] ?? 0);
                        $type = (string) ($booking['booking_type'] ?? 'other');
                        $status = (string) ($booking['booking_status'] ?? 'planned');
                        fputcsv($out, [
                            $csvCell($workCenterNames[(int) ($booking['work_center_id'] ?? 0)] ?? ('#' . (int) ($booking['work_center_id'] ?? 0))),
                            $csvCell($typeLabels[$type] ?? $type),
                            $csvCell($booking['title'] ?? ''),
                            (string) ($booking['starts_at'] ?? ''),
                            (string) ($booking['ends_at'] ?? ''),
                            $csvCell($recipeId > 0 ? ($recipeNames[$recipeId] ?? ('#' . $recipeId)) : ''),
                            $csvCell($planId > 0 ? ($maintenancePlanNames[$planId] ?? ('#' . $planId)) : ''),
                            (string) ($booking['planned_output_qty'] ?? '0'),
                            $csvCell($booking['unit'] ?? ''),
                            $csvCell($statusLabels[$status] ?? $status),
                            $csvCell($booking['notes'] ?? ''),
                        ], ';');
                    }
                    exit;
                }
                $recipeCostRates = RecipeCostSettings::get();
                $recipeCostRatesForm = RecipeCostSettings::forForm();
                $machineOverheadForm = MachineOverheadSettings::forForm();
                $machineOverheadPreview = MachineOverheadService::compute();
                $machineKnowledgeErrorFilter = trim((string) ($_GET['knowledge_error'] ?? ''));
                $machineKnowledgeHits = $machineKnowledgeErrorFilter !== ''
                    ? MachineKnowledgeRepository::searchByErrorCode($machineKnowledgeErrorFilter, null, true)
                    : [];
                $contentTemplate = 'modules/rezeptur-maschinen';
                $title = WarehouseUiText::shown('Maschinen & Arbeitsplätze');
                $currentPage = 'rezeptur';
            } elseif ($page === 'rezeptur-maschine-form') {
                if (empty($formError)) {
                    $workCenterId = (int) ($_GET['id'] ?? 0);
                    $action = (string) ($_GET['action'] ?? ($workCenterId > 0 ? 'edit' : 'new'));
                    if ($action === 'edit' && $workCenterId > 0) {
                        if (WorkCenterRepository::find($workCenterId) === null) {
                            Flash::set('error', WarehouseUiText::message('Maschine / Arbeitsplatz nicht gefunden.'));
                            header('Location: /app?page=rezeptur-maschinen', true, 302);
                            exit;
                        }
                        $workCenterForm = WorkCenterRepository::formForId($workCenterId);
                    } else {
                        $workCenterId = null;
                        $workCenterForm = WorkCenterRepository::emptyForm();
                    }
                }
                if (!isset($workCenterForm) || !is_array($workCenterForm)) {
                    $workCenterForm = WorkCenterRepository::emptyForm();
                }
                $recipeCostRates = RecipeCostSettings::get();
                $machineKnowledgeList = [];
                $machineKnowledgeErrorFilter = trim((string) ($_GET['knowledge_error'] ?? ''));
                if (($workCenterId ?? 0) > 0) {
                    if ($machineKnowledgeErrorFilter !== '') {
                        $machineKnowledgeList = MachineKnowledgeRepository::searchByErrorCode(
                            $machineKnowledgeErrorFilter,
                            (int) $workCenterId,
                            false
                        );
                    } else {
                        $machineKnowledgeList = MachineKnowledgeRepository::list((int) $workCenterId, false);
                    }
                }
                $contentTemplate = 'modules/rezeptur-maschine-form';
                $title = WarehouseUiText::shown((($workCenterId ?? 0) > 0) ? 'Maschine bearbeiten' : 'Maschine hinzufügen');
                $currentPage = 'rezeptur';
            } else {
                $recipePage = ListPagination::parsePage($_GET['paged'] ?? null);
                $recipePerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
                $recipeSort = TableSort::normalizeColumn(
                    isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                    array_keys(RecipeRepository::LIST_SORT_COLUMNS)
                );
                $recipeSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
                $recipePaged = RecipeRepository::paginate(
                    $recipePage,
                    $recipePerPage,
                    5000,
                    $recipeSort,
                    $recipeSortDir
                );
                $recipeList = $recipePaged['items'];
                $contentTemplate = 'modules/rezeptur';
                $title = WarehouseUiText::shown('Rezeptur');
                $currentPage = 'rezeptur';
            }
        } elseif (
            $page === 'rezeptur'
            || $page === 'rezeptur-form'
            || $page === 'rezeptur-maschinen'
            || $page === 'rezeptur-maschine-form'
            || $page === 'rezeptur-fliesslinien'
        ) {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'akademie' && MenuRegistry::canAccess($user, 'akademie')) {
            $academyDownload = trim((string) ($_GET['download'] ?? ''));
            if ($academyDownload === 'video' || $academyDownload === 'vtt') {
                $moduleId = (int) ($_GET['module_id'] ?? 0);
                $module = AcademyRepository::findModule($moduleId);
                if ($module === null) {
                    http_response_code(404);
                    exit;
                }
                $rel = $academyDownload === 'vtt'
                    ? (string) ($module['subtitle_vtt_path'] ?? '')
                    : (string) ($module['video_path'] ?? '');
                $rel = ltrim(str_replace(['..', '\\'], '', $rel), '/');
                if ($rel === '' || !str_starts_with($rel, 'media/training/')) {
                    http_response_code(404);
                    exit;
                }
                $path = DG_STORAGE . '/' . $rel;
                if (!is_file($path)) {
                    http_response_code(404);
                    exit;
                }
                header('Content-Type: ' . ($academyDownload === 'vtt' ? 'text/vtt; charset=utf-8' : 'video/mp4'));
                header('Content-Length: ' . (string) filesize($path));
                readfile($path);
                exit;
            }
            $academyView = trim((string) ($_GET['view'] ?? 'meine'));
            if (!in_array($academyView, ['meine', 'katalog', 'kurs', 'modul', 'clip', 'admin', 'hr', 'video-vorschau'], true)) {
                $academyView = 'meine';
            }
            if ($academyView === 'admin' || $academyView === 'hr' || $academyView === 'video-vorschau') {
                if (!RoleResolver::isAdmin($user)) {
                    header('Location: /app?page=akademie&view=meine', true, 302);
                    exit;
                }
            }
            $canManageAcademy = RoleResolver::isAdmin($user);
            $canAcademyHr = RoleResolver::isAdmin($user);
            $academyTierPlan = AcademyTier::currentPlan();
            $academyAreas = AcademyRepository::allDepartments();
            $academyDepartments = $academyAreas;
            $academyAssignments = AcademyRepository::assignmentsForUser((int) $user->id);
            $academyCatalog = array_values(array_filter(
                AcademyRepository::publishedCoursesWithPlayableModules(),
                static fn (array $c): bool => AcademyTier::allows((string) ($c['min_tier'] ?? AcademyTier::STARTER))
            ));
            $academyPendingHr = $canAcademyHr ? AcademyRepository::pendingHrReviews() : [];
            $academyCourse = null;
            $academyModule = null;
            $academyAssignment = null;
            $academySummary = null;
            $academyRulesAccepted = false;
            $academyCourseSlug = trim((string) ($_GET['slug'] ?? ''));
            if ($academyCourseSlug !== '') {
                $academyCourse = AcademyRepository::findCourseBySlug($academyCourseSlug);
            }
            if ($academyCourse !== null) {
                $academyAssignment = AcademyRepository::findAssignment((int) $user->id, (int) $academyCourse['id']);
                if ($academyAssignment === null && $academyView !== 'katalog') {
                    $academyAssignment = AcademyRepository::ensureAssignment((int) $user->id, (int) $academyCourse['id'], (int) $user->id);
                }
                $academyRulesAccepted = AcademyRepository::hasAcceptedRules(
                    (int) $user->id,
                    (int) $academyCourse['id'],
                    (string) ($academyCourse['version'] ?? '1.0')
                );
                if ($academyAssignment !== null) {
                    $academySummary = AcademyProgressService::assignmentSummary((int) $academyAssignment['id']);
                }
            }
            $academyModuleId = (int) ($_GET['module_id'] ?? 0);
            if ($academyModuleId > 0) {
                $academyModule = AcademyRepository::findModule($academyModuleId);
            }
            if ($academyView === 'modul') {
                $kursRedirect = $academyCourseSlug !== ''
                    ? '/app?page=akademie&view=kurs&slug=' . rawurlencode($academyCourseSlug)
                    : '/app?page=akademie&view=katalog';
                if ($academyCourse === null || $academyModule === null) {
                    Flash::set('error', HrUiText::message('Video oder Kurs nicht gefunden.'));
                    header('Location: ' . $kursRedirect, true, 302);
                    exit;
                }
                $courseModuleIds = AcademyRepository::moduleIdsForCourse((int) $academyCourse['id']);
                if (!in_array($academyModuleId, $courseModuleIds, true)) {
                    Flash::set('error', 'Dieses Video gehört nicht zu diesem Kurs.');
                    header('Location: ' . $kursRedirect, true, 302);
                    exit;
                }
                if (!$academyRulesAccepted) {
                    Flash::set(
                        'info',
                        'Bitte zuerst die Schulungsregeln bestätigen — danach öffnet sich das Video.'
                    );
                    header(
                        'Location: ' . $kursRedirect . '&open_module=' . $academyModuleId,
                        true,
                        302
                    );
                    exit;
                }
                if ($academyAssignment === null) {
                    Flash::set('error', HrUiText::message('Kurszuweisung fehlt.'));
                    header('Location: ' . $kursRedirect, true, 302);
                    exit;
                }
            }
            if ($academyView === 'video-vorschau') {
                if ($academyModule === null) {
                    Flash::set('error', CommunicationUiText::message('Video nicht gefunden.'));
                    header('Location: /app?page=akademie&view=admin&admin_tab=videos', true, 302);
                    exit;
                }
            }
            if ($academyView === 'clip') {
                $clipReady = $academyModule !== null
                    && !empty($academyModule['is_active'])
                    && AcademyRepository::moduleHasPlayableVideo($academyModule);
                if (!$clipReady) {
                    Flash::set('error', HrUiText::message('Video nicht gefunden.'));
                    header('Location: /app?page=akademie', true, 302);
                    exit;
                }
            }
            $academyAdminTab = trim((string) ($_GET['admin_tab'] ?? 'kurse'));
            if (!in_array($academyAdminTab, ['kurse', 'videos', 'kurs'], true)) {
                $academyAdminTab = 'kurse';
            }
            $academyAdminDepartmentId = trim((string) ($_GET['department_id'] ?? ''));
            $academyAdminCourseId = (int) ($_GET['course_id'] ?? 0);
            $academyAdminCourse = null;
            if (array_key_exists('course_id', $_GET) && $academyAdminTab !== 'videos') {
                $academyAdminTab = 'kurs';
                if ($academyAdminCourseId > 0) {
                    $academyAdminCourse = AcademyRepository::findCourseById($academyAdminCourseId);
                } else {
                    $defaultDept = $academyAdminDepartmentId !== ''
                        ? $academyAdminDepartmentId
                        : (string) (($academyDepartments[0]['id'] ?? '') ?: '');
                    $academyAdminCourse = [
                        'id' => 0,
                        'department_id' => $defaultDept,
                        'title' => '',
                        'slug' => '',
                        'description' => '',
                        'version' => '1.0',
                        'min_tier' => AcademyTier::STARTER,
                        'access_mode_default' => AcademyAccessMode::COMPARE,
                        'certificate_enabled' => 0,
                        'is_published' => 0,
                    ];
                }
            }
            $academyAdminVideoId = (int) ($_GET['video_id'] ?? 0);
            $academyAdminVideo = $academyAdminVideoId > 0 ? AcademyRepository::findModule($academyAdminVideoId) : null;
            $academyUserOptions = $canManageAcademy ? AcademyRepository::userOptions() : [];
            $academyCoursesByDepartment = $canManageAcademy ? AcademyRepository::coursesGroupedByDepartment() : [];
            $academyAllCourses = $canManageAcademy ? AcademyRepository::allCourses() : [];
            $academyCourseModuleIds = $academyAdminCourse !== null && (int) ($academyAdminCourse['id'] ?? 0) > 0
                ? AcademyRepository::moduleIdsForCourse((int) $academyAdminCourse['id'])
                : [];
            $academyCourseDepartmentIds = $academyAdminCourse !== null && (int) ($academyAdminCourse['id'] ?? 0) > 0
                ? AcademyRepository::courseDepartmentIds((int) $academyAdminCourse['id'])
                : [];
            $academyModuleDepartmentIds = $academyAdminVideo !== null
                ? AcademyRepository::moduleDepartmentIds((int) ($academyAdminVideo['id'] ?? 0))
                : [];
            $academyLibraryVideos = $canManageAcademy ? AcademyRepository::libraryVideos(true, true) : [];
            $academyAllVideos = ($canManageAcademy && $academyAdminTab === 'videos')
                ? AcademyRepository::allVideos()
                : [];
            $academyListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $academyListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $academyAllVideosPaged = null;
            $academyAllCoursesPaged = null;
            if ($canManageAcademy && $academyView === 'admin' && $academyAdminTab === 'videos') {
                $academyAllVideosPaged = ListPagination::paginateArray($academyAllVideos, $academyListPage, $academyListPerPage);
                $academyAllVideos = $academyAllVideosPaged['items'];
            }
            if ($canManageAcademy && $academyView === 'admin' && $academyAdminTab === 'kurse') {
                $academyAllCoursesPaged = ListPagination::paginateArray($academyAllCourses, $academyListPage, $academyListPerPage);
            }
            $contentTemplate = 'modules/akademie';
            $title = HrUiText::shown('Akademie');
            $currentPage = 'akademie';
        } elseif ($page === 'akademie') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'hr-abteilungen' && MenuRegistry::canAccess($user, 'hr-abteilungen')) {
            MigrationRunner::runPending();
            $hrDepartments = HrDepartmentBoard::build();
            $canManageTeams = TeamAccess::canManageAny($user);
            $contentTemplate = 'modules/hr-abteilungen';
            $title = HrUiText::shown('Abteilungen');
            $currentPage = 'hr-abteilungen';
        } elseif ($page === 'hr-abteilungen') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'hr-teams' && MenuRegistry::canAccess($user, 'hr-teams')) {
            MigrationRunner::runPending();
            $hrTeams = TeamRepository::list();
            $canManageTeams = TeamAccess::canManageAny($user);
            $contentTemplate = 'modules/hr-teams';
            $title = HrUiText::shown('Teams');
            $currentPage = 'hr-teams';
        } elseif ($page === 'hr-teams') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'hr-team-form' && MenuRegistry::canAccess($user, 'hr-team-form')) {
            MigrationRunner::runPending();
            $action = trim((string) ($_GET['action'] ?? 'new'));
            $teamId = (int) ($_GET['id'] ?? 0);
            $departmentOptions = DepartmentRepository::optionsForSelect();
            if (!RoleResolver::isAdmin($user) && !DepartmentAccess::userInHrDepartment($user)) {
                $departmentOptions = array_values(array_filter(
                    $departmentOptions,
                    static fn (array $d): bool => TeamAccess::canManageDepartment($user, (string) ($d['id'] ?? ''))
                ));
            }
            $employeeContactOptions = HrDepartmentBoard::employeeContactOptions();
            $formError = $formError ?? null;
            if ($action === 'edit' && $teamId > 0) {
                $team = TeamRepository::findById($teamId);
                if ($team === null) {
                    Flash::set('error', HrUiText::message('Team nicht gefunden.'));
                    header('Location: /app?page=hr-teams', true, 302);
                    exit;
                }
                if (!isset($form)) {
                    $form = TeamRepository::toForm($team);
                }
                $canEditTeam = TeamAccess::canManageTeam($user, $team);
                $readOnly = !$canEditTeam;
                $title = $readOnly ? 'Team anzeigen' : 'Team bearbeiten';
            } else {
                if (!isset($form)) {
                    $form = TeamRepository::emptyForm();
                    $prefillDept = trim((string) ($_GET['department_id'] ?? ''));
                    if ($prefillDept !== '') {
                        $form['department_id'] = $prefillDept;
                    }
                }
                $teamId = null;
                $canEditTeam = TeamAccess::canManageAny($user);
                $readOnly = !$canEditTeam;
                $title = HrUiText::shown('Neues Team');
                if (!$canEditTeam) {
                    Flash::set('error', HrUiText::message('Keine Berechtigung, Teams anzulegen.'));
                    header('Location: /app?page=hr-teams', true, 302);
                    exit;
                }
            }
            $contentTemplate = 'modules/hr-team-form';
            $currentPage = 'hr-teams';
        } elseif ($page === 'hr-team-form') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'hr-stellen' && MenuRegistry::canAccess($user, 'hr-stellen')) {
            MigrationRunner::runPending();
            try {
                RecruitingPublicService::ensureDraftWebsitePage((int) ($user->id ?? 0));
            } catch (Throwable) {
            }
            $jobPostings = JobPostingRepository::listAll();
            $jobSort = TableSort::normalizeColumn(
                isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                ['title', 'location', 'type', 'status', 'applications']
            );
            $jobSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
            if ($jobSort !== '') {
                $jobPostings = (new TableSort(
                    ['title', 'location', 'type', 'status', 'applications'],
                    '/app?page=hr-stellen',
                    $jobSort,
                    $jobSortDir
                ))->sortRows($jobPostings, [
                    'title' => 'string',
                    'location' => 'string',
                    'type' => static fn (array $a, array $b): int => strcasecmp(
                        (string) ($a['employment_type'] ?? ''),
                        (string) ($b['employment_type'] ?? '')
                    ),
                    'status' => 'string',
                    'applications' => static fn (array $a, array $b): int =>
                        ((int) ($a['application_count'] ?? 0)) <=> ((int) ($b['application_count'] ?? 0)),
                ]);
            }
            $dbConnected = Database::isConfigured();
            $contentTemplate = 'modules/hr-stellen';
            $title = HrUiText::shown('Stellen');
            $currentPage = 'hr-stellen';
        } elseif ($page === 'hr-stellen') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'hr-stelle-form' && MenuRegistry::canAccess($user, 'hr-stelle-form')) {
            MigrationRunner::runPending();
            $action = trim((string) ($_GET['action'] ?? 'new'));
            $jobPostingId = (int) ($_GET['id'] ?? 0);
            $departmentOptions = DepartmentRepository::optionsForSelect();
            $formError = $formError ?? null;
            $publishEvents = [];
            if ($action === 'edit' && $jobPostingId > 0) {
                if (JobPostingRepository::find($jobPostingId) === null) {
                    Flash::set('error', HrUiText::message('Stelle nicht gefunden.'));
                    header('Location: /app?page=hr-stellen', true, 302);
                    exit;
                }
                $jobForm = JobPostingRepository::formForId($jobPostingId);
                $publishEvents = JobPostingRepository::publishEvents($jobPostingId);
                $title = HrUiText::shown('Stelle bearbeiten');
            } else {
                $jobPostingId = null;
                $jobForm = JobPostingRepository::emptyForm();
                $title = HrUiText::shown('Neue Stelle');
            }
            $contentTemplate = 'modules/hr-stelle-form';
            $currentPage = 'hr-stellen';
        } elseif ($page === 'hr-stelle-form') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'hr-bewerber' && MenuRegistry::canAccess($user, 'hr-bewerber')) {
            MigrationRunner::runPending();
            $jobAppListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $jobAppListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $jobAppSort = TableSort::normalizeColumn(
                isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                array_keys(JobApplicationRepository::LIST_SORT_COLUMNS)
            );
            $jobAppSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
            $jobApplicationsPaged = JobApplicationRepository::paginate(
                $jobAppListPage,
                $jobAppListPerPage,
                10000,
                $jobAppSort,
                $jobAppSortDir
            );
            $jobApplications = $jobApplicationsPaged['items'];
            $dbConnected = Database::isConfigured();
            $contentTemplate = 'modules/hr-bewerber';
            $title = HrUiText::shown('Bewerber');
            $currentPage = 'hr-bewerber';
        } elseif ($page === 'hr-bewerber') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'hr-vertragsvorlagen' && MenuRegistry::canAccess($user, 'hr-vertragsvorlagen')) {
            MigrationRunner::runPending();
            $dbConnected = Database::isConfigured();
            if ($dbConnected) {
                ContractTemplateRepository::ensureSeeded((int) ($user->id ?? 0));
            }
            $contractTemplates = $dbConnected ? ContractTemplateRepository::allTemplates() : [];
            $contentTemplate = 'modules/hr-vertragsvorlagen';
            $title = HrUiText::shown('Vertragsvorlagen');
            $currentPage = 'hr-vertragsvorlagen';
        } elseif ($page === 'hr-vertragsvorlagen') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'hr-vertragsvorlage-form' && MenuRegistry::canAccess($user, 'hr-vertragsvorlage-form')) {
            MigrationRunner::runPending();
            $dbConnected = Database::isConfigured();
            if ($dbConnected) {
                ContractTemplateRepository::ensureSeeded((int) ($user->id ?? 0));
            }
            $tplId = (int) ($_GET['id'] ?? 0);
            $contractTemplate = $tplId > 0 ? ContractTemplateRepository::findById($tplId) : null;
            if ($contractTemplate === null) {
                Flash::set('error', HrUiText::message('Vorlage nicht gefunden.'));
                header('Location: /app?page=hr-vertragsvorlagen', true, 302);
                exit;
            }
            if (isset($_GET['preview'])) {
                try {
                    $pdf = ContractTemplatePreviewService::renderPdf((int) $contractTemplate['id'], null);
                    $safe = 'Vertragsvorlage-Vorschau-' . (int) $contractTemplate['id'] . '.pdf';
                    header('Content-Type: application/pdf');
                    header('Content-Disposition: inline; filename="' . $safe . '"');
                    header('Content-Length: ' . (string) strlen($pdf));
                    echo $pdf;
                    exit;
                } catch (Throwable $e) {
                    Flash::set('error', CashRegisterUiText::message($e->getMessage()));
                    header('Location: /app?page=hr-vertragsvorlage-form&id=' . $tplId, true, 302);
                    exit;
                }
            }
            $contractBlocks = ContractTemplateRepository::blocksForTemplate((int) $contractTemplate['id']);
            $canEdit = RoleResolver::canEdit($user);
            $formError = $formError ?? null;
            $contentTemplate = 'modules/hr-vertragsvorlage-form';
            $title = HrUiText::shown('Vertragsvorlage');
            $currentPage = 'hr-vertragsvorlagen';
        } elseif ($page === 'hr-vertragsvorlage-form') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'videos' && MenuRegistry::canAccess($user, 'videos')) {
            MigrationRunner::runPending();
            VideoPublishQueueService::runIfDue();
            $videoPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $videoPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $videoSort = TableSort::normalizeColumn(
                isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                array_keys(VideoAssetRepository::LIST_SORT_COLUMNS)
            );
            $videoSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
            $videoList = VideoAssetRepository::paginate(
                $videoPage,
                $videoPerPage,
                5000,
                $videoSort,
                $videoSortDir
            );
            $videoAssets = $videoList['items'];
            $youtubeConnected = OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_YOUTUBE);
            $linkedinConnected = OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_LINKEDIN);
            $instagramConnected = OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_INSTAGRAM);
            $tiktokConnected = OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_TIKTOK);
            $dbConnected = Database::isConfigured();
            $contentTemplate = 'modules/videos';
            $title = CommunicationUiText::shown('Social-Video');
            $currentPage = 'videos';
        } elseif ($page === 'videos') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'videos-form' && MenuRegistry::canAccess($user, 'videos-form')) {
            MigrationRunner::runPending();
            VideoPublishQueueService::runIfDue();
            $assetId = (int) ($_GET['id'] ?? 0);
            $videoAsset = VideoAssetRepository::find($assetId);
            if ($videoAsset === null) {
                Flash::set('error', CommunicationUiText::message('Video nicht gefunden.'));
                header('Location: /app?page=videos', true, 302);
                exit;
            }
            $publishJobs = PublishJobRepository::listForAsset($assetId);
            $latestYoutubePost = null;
            $latestLinkedinPost = null;
            $latestInstagramPost = null;
            $latestTiktokPost = null;
            foreach ($publishJobs as $j) {
                if ((string) ($j['state'] ?? '') !== PublishJobRepository::STATE_PUBLISHED) {
                    continue;
                }
                $plat = (string) ($j['platform'] ?? '');
                if ($plat === PublishJobRepository::PLATFORM_YOUTUBE && $latestYoutubePost === null) {
                    $latestYoutubePost = PublishPostRepository::findByJob((int) ($j['id'] ?? 0));
                }
                if ($plat === PublishJobRepository::PLATFORM_LINKEDIN && $latestLinkedinPost === null) {
                    $latestLinkedinPost = PublishPostRepository::findByJob((int) ($j['id'] ?? 0));
                }
                if ($plat === PublishJobRepository::PLATFORM_INSTAGRAM && $latestInstagramPost === null) {
                    $latestInstagramPost = PublishPostRepository::findByJob((int) ($j['id'] ?? 0));
                }
                if ($plat === PublishJobRepository::PLATFORM_TIKTOK && $latestTiktokPost === null) {
                    $latestTiktokPost = PublishPostRepository::findByJob((int) ($j['id'] ?? 0));
                }
            }
            $latestPost = $latestYoutubePost; // Abwärtskompatibilität View
            $youtubeConnected = OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_YOUTUBE);
            $linkedinConnected = OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_LINKEDIN);
            $instagramConnected = OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_INSTAGRAM);
            $tiktokConnected = OAuthConnectionRepository::isConnected(OAuthConnectionRepository::PLATFORM_TIKTOK);
            $instagramCanDelete = (InstagramPublishSettings::config()['login_path'] ?? '')
                === InstagramPublishSettings::LOGIN_FACEBOOK;
            $tiktokPostingMode = (string) (TikTokPublishSettings::config()['posting_mode']
                ?? TikTokPublishSettings::MODE_INBOX);
            $tiktokCreatorInfo = [
                'privacy_level_options' => [],
                'max_video_post_duration_sec' => 0,
                'creator_username' => '',
                'error' => '',
            ];
            if ($tiktokConnected) {
                try {
                    $ttInfo = TikTokApiClient::queryCreatorInfo(TikTokTokenService::accessToken());
                    $tiktokCreatorInfo = [
                        'privacy_level_options' => $ttInfo['privacy_level_options'],
                        'max_video_post_duration_sec' => $ttInfo['max_video_post_duration_sec'],
                        'creator_username' => $ttInfo['creator_username'],
                        'error' => '',
                    ];
                } catch (Throwable $e) {
                    $tiktokCreatorInfo['error'] = $e->getMessage();
                }
            }
            $linkedinEngagement = [
                'post_urn' => '',
                'comments' => [],
                'summary' => ['likes' => 0, 'comments' => 0],
                'insights' => [
                    'video_views' => 0,
                    'viewers' => 0,
                    'time_watched_ms' => 0,
                    'time_watched_label' => '—',
                ],
                'error' => '',
            ];
            $instagramEngagement = [
                'media_id' => '',
                'comments' => [],
                'insights' => [
                    'plays' => 0,
                    'reach' => 0,
                    'likes' => 0,
                    'comments' => 0,
                    'shares' => 0,
                    'saved' => 0,
                    'total_interactions' => 0,
                ],
                'error' => '',
            ];
            $tiktokEngagement = [
                'video_id' => '',
                'share_url' => '',
                'title' => '',
                'insights' => [
                    'views' => 0,
                    'likes' => 0,
                    'comments' => 0,
                    'shares' => 0,
                    'duration' => 0,
                ],
                'account' => [
                    'follower_count' => 0,
                    'following_count' => 0,
                    'likes_count' => 0,
                    'video_count' => 0,
                    'display_name' => '',
                ],
                'comments_available' => false,
                'comments_note' => '',
                'error' => '',
            ];
            foreach ($publishJobs as $j) {
                if (
                    (string) ($j['platform'] ?? '') === PublishJobRepository::PLATFORM_LINKEDIN
                    && (string) ($j['state'] ?? '') === PublishJobRepository::STATE_PUBLISHED
                    && (string) ($j['external_id'] ?? '') !== ''
                ) {
                    $linkedinEngagement = LinkedInEngagementService::loadForJob((int) ($j['id'] ?? 0));
                    break;
                }
            }
            foreach ($publishJobs as $j) {
                if (
                    (string) ($j['platform'] ?? '') === PublishJobRepository::PLATFORM_INSTAGRAM
                    && (string) ($j['state'] ?? '') === PublishJobRepository::STATE_PUBLISHED
                    && (string) ($j['external_id'] ?? '') !== ''
                ) {
                    $instagramEngagement = InstagramEngagementService::loadForJob((int) ($j['id'] ?? 0));
                    break;
                }
            }
            foreach ($publishJobs as $j) {
                if (
                    (string) ($j['platform'] ?? '') === PublishJobRepository::PLATFORM_TIKTOK
                    && (string) ($j['state'] ?? '') === PublishJobRepository::STATE_PUBLISHED
                    && (string) ($j['external_id'] ?? '') !== ''
                ) {
                    $tiktokEngagement = TikTokEngagementService::loadForJob((int) ($j['id'] ?? 0));
                    break;
                }
            }
            $formError = $formError ?? null;
            $contentTemplate = 'modules/videos-form';
            $title = (string) ($videoAsset['original_name'] ?? 'Video');
            $currentPage = 'videos';
        } elseif ($page === 'videos-form') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'hr-bewerber-form' && MenuRegistry::canAccess($user, 'hr-bewerber-form')) {
            MigrationRunner::runPending();
            $action = trim((string) ($_GET['action'] ?? 'new'));
            $applicationId = (int) ($_GET['id'] ?? 0);
            $jobPostingOptions = JobPostingRepository::optionsForSelect();
            $applicationEvents = [];
            $applicationFiles = [];
            $formError = $formError ?? null;
            if ($action === 'edit' && $applicationId > 0) {
                if (JobApplicationRepository::find($applicationId) === null) {
                    Flash::set('error', HrUiText::message('Bewerbung nicht gefunden.'));
                    header('Location: /app?page=hr-bewerber', true, 302);
                    exit;
                }
                $applicationForm = JobApplicationRepository::formForId($applicationId);
                $applicationEvents = JobApplicationRepository::events($applicationId);
                $applicationFiles = RecruitingFileStorage::listForApplication($applicationId);
                $title = HrUiText::shown('Bewerbung bearbeiten');
            } else {
                $applicationId = null;
                $applicationForm = JobApplicationRepository::emptyForm();
                $prefillJob = (int) ($_GET['job_posting_id'] ?? 0);
                if ($prefillJob > 0) {
                    $applicationForm['job_posting_id'] = (string) $prefillJob;
                }
                $title = HrUiText::shown('Neue Bewerbung');
            }
            $contentTemplate = 'modules/hr-bewerber-form';
            $currentPage = 'hr-bewerber';
        } elseif ($page === 'hr-bewerber-form') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-konten' && MenuRegistry::canAccess($user, 'buchhaltung-konten')) {
            $chartAccountCount = 0;
            $chartCatalogCount = ChartAccountCatalog::catalogCount(ChartOfAccountsSettings::activeSkrType());
            $chartHintCount = ChartAccountRepository::countWithDetailedHints(ChartOfAccountsSettings::activeSkrType());
            if (Database::isConfigured()) {
                try {
                    ChartAccountRepository::ensureSeeded(ChartOfAccountsSettings::activeSkrType());
                    $chartAccountCount = ChartAccountRepository::countForSkr();
                } catch (Throwable) {
                    // Konten optional bis Migration
                }
            }
            $chartOfAccountsConfig = ChartOfAccountsSettings::forForm();
            $contentTemplate = 'modules/buchhaltung-konten';
            $title = AccountingUiText::shown('Konten');
            $currentPage = 'buchhaltung-konten';
        } elseif ($page === 'buchhaltung-konten') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-belege' && MenuRegistry::canAccess($user, 'buchhaltung-belege')) {
            $voucherSearch = trim((string) ($_GET['s'] ?? ''));
            $voucherPage = max(1, (int) ($_GET['paged'] ?? 1));
            $voucherPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $voucherPeriod = AccountingPeriodFilter::fromRequest($_GET, (int) date('Y'));
            $voucherYear = $voucherPeriod->year;

            // Legacy-Deep-Links: draft=1 / doc_kind / doc_status → Board-Parameter
            $sectionParam = trim((string) ($_GET['section'] ?? ''));
            $statusParam = trim((string) ($_GET['status'] ?? ''));
            $belegeFocus = VoucherBelegeBoard::sanitizeFocus((string) ($_GET['focus'] ?? ''));
            $legacyDraft = (string) ($_GET['draft'] ?? '');
            $legacyDocKind = VoucherDocumentKind::sanitize((string) ($_GET['doc_kind'] ?? ''));
            $legacyDocStatus = VoucherDocumentStatus::sanitize((string) ($_GET['doc_status'] ?? ''));
            if ($sectionParam === '' && $legacyDraft === '1') {
                $sectionParam = VoucherBelegeBoard::SECTION_ACTION;
                $statusParam = 'drafts';
            } elseif ($sectionParam === '' && $legacyDocKind !== '') {
                $sectionParam = match ($legacyDocKind) {
                    VoucherDocumentKind::OFFER => VoucherBelegeBoard::SECTION_OFFERS,
                    VoucherDocumentKind::ORDER_CONFIRMATION => VoucherBelegeBoard::SECTION_ORDER_CONFIRMATIONS,
                    VoucherDocumentKind::DELIVERY_NOTE => VoucherBelegeBoard::SECTION_DELIVERY_NOTES,
                    VoucherDocumentKind::PARTIAL_INVOICE,
                    VoucherDocumentKind::INVOICE,
                    VoucherDocumentKind::FINAL_INVOICE => VoucherBelegeBoard::SECTION_INVOICES,
                    default => VoucherBelegeBoard::SECTION_ACTION,
                };
                if ($legacyDocStatus !== '') {
                    $statusParam = $legacyDocStatus;
                }
                if (in_array($legacyDocKind, [
                    VoucherDocumentKind::PARTIAL_INVOICE,
                    VoucherDocumentKind::INVOICE,
                    VoucherDocumentKind::FINAL_INVOICE,
                ], true)) {
                    $_GET['invoice_kind'] = $legacyDocKind;
                }
            }

            $voucherBoard = VoucherBelegeBoard::build([
                'date_from' => $voucherPeriod->dateFrom,
                'date_to' => $voucherPeriod->dateTo,
                'year' => $voucherPeriod->year,
                'month' => $voucherPeriod->month,
                'date_from_raw' => (!$voucherPeriod->isFullYear() || $voucherPeriod->month !== null)
                    ? $voucherPeriod->dateFrom : '',
                'date_to_raw' => (!$voucherPeriod->isFullYear() || $voucherPeriod->month !== null)
                    ? $voucherPeriod->dateTo : '',
                'search' => $voucherSearch,
                'contact_id' => (int) ($_GET['contact_id'] ?? 0),
                'amount_min' => trim((string) ($_GET['amount_min'] ?? '')),
                'amount_max' => trim((string) ($_GET['amount_max'] ?? '')),
                'section' => $sectionParam,
                'status' => $statusParam,
                'invoice_kind' => (string) ($_GET['invoice_kind'] ?? ''),
                'pay' => (string) ($_GET['pay'] ?? ''),
                'page' => $voucherPage,
                'per_page_key' => $voucherPerPage,
                'actionable_only' => (string) ($_GET['actionable'] ?? ''),
                'focus' => $belegeFocus,
            ]);
            $voucherList = $voucherBoard['list'];
            $voucherYears = VoucherRepository::availableYears();
            $voucherDraftCount = VoucherRepository::countDrafts();
            $voucherImportPending = SettingsStore::get('install_voucher_import_pending', []);
            $voucherFileCounts = VoucherFileStorage::countsForVouchers(
                array_map(static fn (array $v): int => (int) ($v['id'] ?? 0), $voucherList['items'] ?? [])
            );
            $voucherImportReview = $belegeFocus === VoucherBelegeBoard::FOCUS_DIENSTLEISTUNGEN
                ? [
                    'items' => [],
                    'total' => 0,
                    'gap_filter' => VoucherImportReviewService::GAP_ANY,
                    'status_filter' => VoucherImportReviewService::STATUS_OPEN,
                    'gap_counts' => [
                        'any' => 0,
                        'contact' => 0,
                        'amount' => 0,
                        'date' => 0,
                        'file' => 0,
                    ],
                    'status_counts' => [
                        'open' => 0,
                        'reviewed' => 0,
                        'hidden' => 0,
                    ],
                ]
                : VoucherImportReviewService::listImportDrafts([
                    'gap' => (string) ($_GET[VoucherImportReviewService::FILTER_PARAM] ?? VoucherImportReviewService::GAP_ANY),
                    'status' => (string) ($_GET[VoucherImportReviewService::STATUS_PARAM] ?? VoucherImportReviewService::STATUS_OPEN),
                ]);
            $voucherTableImportStaging = null;
            $voucherTableImportNeedsTreatAll = (string) ($_GET['table_treat'] ?? '') === '1'
                || (string) ($_GET['opos_treat'] ?? '') === '1';
            if ($belegeFocus !== VoucherBelegeBoard::FOCUS_DIENSTLEISTUNGEN) {
                if (class_exists('ImportFreigabeHub')) {
                    ImportFreigabeHub::ensureVisible();
                }
                $voucherTableImportStaging = VoucherTableImportStagingStore::load(
                    VoucherTableImportService::sessionKey()
                );
            }
            $voucherTypeFilter = '';
            $voucherDocumentKindFilter = '';
            $voucherDocumentStatusFilter = '';
            $voucherDraftFilter = '';
            $contentTemplate = 'modules/buchhaltung-belege';
            $title = $belegeFocus === VoucherBelegeBoard::FOCUS_DIENSTLEISTUNGEN
                ? OrderUiText::shown('Auftrag/Angebot')
                : OrderUiText::shown('Belege');
            $currentPage = 'buchhaltung-belege';
        } elseif ($page === 'buchhaltung-belege') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-gutscheine') {
            // Alt-URL: Gutscheine liegen jetzt unter /app?page=gutscheine
            header('Location: /app?page=gutscheine', true, 302);
            exit;
        } elseif (
            ($page === 'gutscheine' || $page === 'gutscheine-form')
            && MenuRegistry::canAccess($user, $page)
        ) {
            GiftVoucherRepository::ensureReady();
            if ($page === 'gutscheine-form') {
                $giftVoucherId = (int) ($_GET['id'] ?? 0);
                $giftFormMode = (string) ($_GET['action'] ?? ($giftVoucherId > 0 ? 'view' : 'new'));
                $giftFlyerTemplates = FlyerService::listGiftTemplates(true);
                $giftFlyerTemplate = null;
                if ($giftFormMode === 'view' && $giftVoucherId > 0) {
                    $giftVoucherForm = GiftVoucherRepository::find($giftVoucherId);
                    if ($giftVoucherForm === null) {
                        Flash::set('error', AccountingUiText::message('Gutschein nicht gefunden.'));
                        header('Location: /app?page=gutscheine', true, 302);
                        exit;
                    }
                    $giftFlyerTemplate = FlyerService::findTemplate((int) ($giftVoucherForm['flyer_template_id'] ?? 0));
                } else {
                    $giftVoucherId = null;
                    $giftVoucherForm = [];
                    $giftFormMode = 'new';
                }
                $contentTemplate = 'modules/gutscheine-form';
                $title = $giftFormMode === 'view' ? AccountingUiText::shown('Gutschein') : AccountingUiText::shown('Gutschein ausstellen');
                $currentPage = 'gutscheine';
            } else {
                $giftPage = ListPagination::parsePage($_GET['paged'] ?? null);
                $giftPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
                $giftSort = TableSort::normalizeColumn(
                    isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                    array_keys(GiftVoucherRepository::LIST_SORT_COLUMNS)
                );
                $giftSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
                $giftVoucherPaged = GiftVoucherRepository::paginate(
                    $giftPage,
                    $giftPerPage,
                    null,
                    5000,
                    $giftSort,
                    $giftSortDir
                );
                $giftVoucherList = $giftVoucherPaged['items'];
                $contentTemplate = 'modules/gutscheine';
                $title = AccountingUiText::shown('Gutscheine');
                $currentPage = 'gutscheine';
            }
        } elseif ($page === 'gutscheine' || $page === 'gutscheine-form') {
            header('Location: /app', true, 302);
            exit;
        } elseif (
            $page === 'gutscheine-flyer-vorlagen'
            && MenuRegistry::canAccess($user, 'gutscheine-flyer-vorlagen')
        ) {
            FlyerService::ensureReady();
            $flyerTemplateAction = (string) ($_GET['action'] ?? 'list');
            $flyerTemplateId = (int) ($_GET['id'] ?? 0);
            $flyerTemplateList = FlyerService::listGiftTemplates(false);
            $flyerTemplateForm = null;
            $flyerTemplateMode = 'list';
            if ($flyerTemplateAction === 'new') {
                $flyerTemplateMode = 'new';
                $flyerTemplateId = null;
                $flyerTemplateForm = [
                    'title' => '',
                    'occasion' => 'general',
                    'sort_order' => 40,
                    'is_active' => 1,
                    'layout_json' => null,
                ];
            } elseif ($flyerTemplateAction === 'edit' && $flyerTemplateId > 0) {
                $flyerTemplateForm = FlyerService::findTemplate($flyerTemplateId);
                if ($flyerTemplateForm === null || (string) ($flyerTemplateForm['purpose'] ?? '') !== FlyerService::PURPOSE_GIFT_FORM) {
                    Flash::set('error', HrUiText::message('Vorlage nicht gefunden.'));
                    header('Location: /app?page=gutscheine-flyer-vorlagen', true, 302);
                    exit;
                }
                $flyerTemplateMode = 'edit';
            } else {
                $flyerTemplateId = null;
            }
            $contentTemplate = 'modules/gutscheine-flyer-vorlagen';
            $title = $flyerTemplateMode === 'list' ? 'Flyer-Vorlagen' : ($flyerTemplateMode === 'new' ? 'Neue Flyer-Vorlage' : 'Flyer-Vorlage bearbeiten');
            $currentPage = 'gutscheine-flyer-vorlagen';
        } elseif ($page === 'gutscheine-flyer-vorlagen') {
            header('Location: /app', true, 302);
            exit;
        } elseif (
            ($page === 'reklamation' || $page === 'reklamation-form')
            && MenuRegistry::canAccess($user, $page)
        ) {
            ComplaintRepository::ensureReady();
            if ($page === 'reklamation-form') {
                $complaintId = (int) ($_GET['id'] ?? 0);
                $action = (string) ($_GET['action'] ?? ($complaintId > 0 ? 'edit' : 'new'));
                $downloadAtt = (int) ($_GET['download_attachment'] ?? 0);
                if ($downloadAtt > 0 && $complaintId > 0) {
                    $att = ComplaintFileStorage::find($downloadAtt);
                    if ($att === null || (int) ($att['complaint_id'] ?? 0) !== $complaintId) {
                        Flash::set('error', WarehouseUiText::message('Anhang nicht gefunden.'));
                        header('Location: /app?page=reklamation-form&action=edit&id=' . $complaintId, true, 302);
                        exit;
                    }
                    $abs = ComplaintFileStorage::absolutePath($att);
                    if (!is_file($abs)) {
                        Flash::set('error', WarehouseUiText::message('Datei fehlt auf dem Server.'));
                        header('Location: /app?page=reklamation-form&action=edit&id=' . $complaintId, true, 302);
                        exit;
                    }
                    $safeName = preg_replace('/[^\w.\- ()äöüÄÖÜß]+/u', '_', (string) ($att['original_name'] ?? 'anhang')) ?: 'anhang';
                    header('Content-Type: ' . ((string) ($att['mime'] ?? '') !== '' ? (string) $att['mime'] : 'application/octet-stream'));
                    header('Content-Length: ' . (string) filesize($abs));
                    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $safeName) . '"');
                    readfile($abs);
                    exit;
                }
                if ($action === 'edit' && $complaintId > 0) {
                    if (ComplaintRepository::find($complaintId) === null) {
                        Flash::set('error', WarehouseUiText::message('Reklamation nicht gefunden.'));
                        header('Location: /app?page=reklamation', true, 302);
                        exit;
                    }
                    $complaintForm = ComplaintRepository::formForId($complaintId);
                    $complaintEvents = ComplaintRepository::events($complaintId);
                    $complaintAttachments = ComplaintFileStorage::listForComplaint($complaintId);
                    $complaintContactLabel = ComplaintRepository::contactLabel((int) ($complaintForm['contact_id'] ?? 0));
                    $complaintVoucherLabel = ComplaintRepository::voucherLabel((int) ($complaintForm['source_voucher_id'] ?? 0));
                } else {
                    $complaintId = null;
                    $complaintForm = ComplaintRepository::emptyForm();
                    $complaintEvents = [];
                    $complaintAttachments = [];
                    $complaintContactLabel = '';
                    $complaintVoucherLabel = '';
                }
                $contentTemplate = 'modules/reklamation-form';
                $title = ($complaintId ?? 0) > 0 ? WarehouseUiText::shown('Reklamation bearbeiten') : WarehouseUiText::shown('Neue Reklamation');
                $currentPage = 'reklamation';
            } else {
                $complaintPage = ListPagination::parsePage($_GET['paged'] ?? null);
                $complaintPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
                $complaintSort = TableSort::normalizeColumn(
                    isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                    array_keys(ComplaintRepository::LIST_SORT_COLUMNS)
                );
                $complaintSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
                $complaintPaged = ComplaintRepository::paginate(
                    $complaintPage,
                    $complaintPerPage,
                    5000,
                    $complaintSort,
                    $complaintSortDir
                );
                $complaintList = $complaintPaged['items'];
                $contentTemplate = 'modules/reklamation';
                $title = WarehouseUiText::shown('Reklamation');
                $currentPage = 'reklamation';
            }
        } elseif ($page === 'reklamation' || $page === 'reklamation-form') {
            header('Location: /app', true, 302);
            exit;
        } elseif (
            $page === 'website-gutschein-flyer'
            && MenuRegistry::canAccess($user, 'website-gutschein-flyer')
        ) {
            GiftVoucherRepository::ensureReady();
            FlyerService::ensureReady();
            $giftVoucherList = GiftVoucherRepository::listAll(GiftVoucherRepository::STATUS_ACTIVE);
            $flyerId = (int) ($_GET['id'] ?? 0);
            $previewTemplateId = (int) ($_GET['preview_template'] ?? 0);
            $flyerGift = $flyerId > 0 ? GiftVoucherRepository::find($flyerId) : null;
            $companyName = '';
            try {
                $firm = CompanySettings::config();
                $companyName = (string) ($firm['name'] ?? '');
            } catch (Throwable) {
                $companyName = '';
            }
            $companyLogoUrl = class_exists('AppearanceSettings') ? (string) AppearanceSettings::logoUrl() : '';
            $flyerPrint = null;
            if (is_array($flyerGift)) {
                $tpl = FlyerService::findTemplate((int) ($flyerGift['flyer_template_id'] ?? 0));
                $flyerPrint = FlyerService::giftPrintModel($flyerGift, $tpl, $companyName, $companyLogoUrl);
            } elseif ($previewTemplateId > 0) {
                $tpl = FlyerService::findTemplate($previewTemplateId);
                if ($tpl !== null) {
                    $flyerGift = [
                        'id' => 0,
                        'code' => 'VORSCHAU-DEMO',
                        'face_value_gross' => 50.0,
                        'amount' => 50.0,
                        'title' => (string) ($tpl['title'] ?? 'Gutschein'),
                        'valid_until' => date('Y-m-d', strtotime('+1 year')),
                        'flyer_template_id' => $previewTemplateId,
                        'status' => 'active',
                    ];
                    $flyerPrint = FlyerService::giftPrintModel($flyerGift, $tpl, $companyName, $companyLogoUrl);
                }
            }
            $contentTemplate = 'modules/website-gutschein-flyer';
            $title = WebsiteUiText::shown('Gutschein-Flyer');
            $currentPage = 'website-gutschein-flyer';
        } elseif ($page === 'website-gutschein-flyer') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-beleg-form' && MenuRegistry::canAccess($user, 'buchhaltung-beleg-form')) {
            if (MenuRegistry::isGutscheinEnabled()) {
                GiftVoucherRepository::ensureReady();
            }
            $applyBelegContactPrefill = static function (array &$form): void {
                $prefillContactId = (int) ($_GET['contact_id'] ?? 0);
                if ($prefillContactId < 1) {
                    return;
                }
                $prefillContact = ContactRepository::findById($prefillContactId);
                if ($prefillContact === null) {
                    return;
                }
                $label = trim($prefillContact->companyName);
                if ($label === '') {
                    $label = trim($prefillContact->displayName);
                }
                if ($label === '') {
                    $label = trim((string) ($_GET['contact_label'] ?? ''));
                }
                $form['contact_id'] = (string) $prefillContactId;
                $form['contact_label'] = $label;
                if (trim((string) ($form['document_locale'] ?? '')) === '') {
                    $form['document_locale'] = DocumentLocale::forContact($prefillContact->documentLocale);
                }
                $supplierName = trim((string) ($form['supplier_name'] ?? ''));
                $getLabel = trim((string) ($_GET['contact_label'] ?? ''));
                if ($supplierName === '' || ($getLabel !== '' && strcasecmp($supplierName, $getLabel) === 0)) {
                    $form['supplier_name'] = $label;
                }
            };
            $voucherId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
            $voucherChain = ['documents' => [], 'current_id' => 0];
            $followUpKinds = [];
            $canCreateCreditNote = false;
            $chainSummary = null;
            $voucherMailConfigured = MailSettings::isConfigured();
            $voucherMailCanSend = false;
            $voucherMailTo = '';
            $voucherMailSubject = '';
            $voucherMailIntro = '';
            $voucherDunningCanSend = false;
            $voucherDunningNextLevel = 0;
            $voucherDunningNextLabel = '';
            $voucherDunningFee = 0.0;
            if ($action === 'new') {
                if (!$canEdit) {
                    header('Location: ' . RoleResolver::homePath($user), true, 302);
                    exit;
                }
                $contentTemplate = 'modules/buchhaltung-beleg-form';
                $title = AccountingUiText::shown('Neuer Beleg');
                $currentPage = 'buchhaltung-belege';
                $isDraftVoucher = false;
                $form = VoucherRepository::emptyForm();
                $applyBelegContactPrefill($form);
                $belegeFormFocus = VoucherBelegeBoard::sanitizeFocus((string) ($_GET['focus'] ?? ''));
                $prefillKind = VoucherDocumentKind::sanitize((string) ($_GET['document_kind'] ?? ''));
                $prefillVoucherType = VoucherRepository::normalizeVoucherType((string) ($_GET['voucher_type'] ?? 'income'));
                if ($belegeFormFocus === VoucherBelegeBoard::FOCUS_DIENSTLEISTUNGEN) {
                    $form['voucher_type'] = 'income';
                    if ($prefillKind === '' || !VoucherDocumentKind::isDienstleistungenKind($prefillKind)) {
                        $prefillKind = VoucherDocumentKind::WORK_ORDER;
                    }
                    $form['document_kind'] = $prefillKind;
                    $title = 'Neues Auftrag/Angebot';
                } elseif ($prefillKind !== '' && VoucherDocumentKind::voucherTypeSupportsDocumentKind($prefillVoucherType)) {
                    $form['voucher_type'] = $prefillVoucherType;
                    $form['document_kind'] = $prefillKind;
                    if ($prefillKind === VoucherDocumentKind::OFFER) {
                        $title = 'Neues Angebot';
                    } elseif ($prefillKind === VoucherDocumentKind::WORK_ORDER) {
                        $title = 'Neuer Auftrag';
                    }
                }
                $formError = null;
                $ledgerPostings = [];
                $followFromId = (int) ($_GET['follow_from'] ?? 0);
                $followDocumentKind = VoucherDocumentKind::sanitize((string) ($_GET['document_kind'] ?? ''));
                $followCreditNote = VoucherRepository::normalizeVoucherType((string) ($_GET['voucher_type'] ?? '')) === 'credit';
                $reanimate = trim((string) ($_GET['reanimate'] ?? '')) === '1';
                if ($followFromId > 0 && $followCreditNote) {
                    try {
                        $form = VoucherDocumentChain::prefillCreditNote($followFromId);
                        $title = 'Kundengutschrift';
                        $voucherChain = VoucherDocumentChain::chainView($followFromId);
                    } catch (Throwable $e) {
                        $formError = $e->getMessage();
                    }
                } elseif ($followFromId > 0 && $followDocumentKind !== '') {
                    try {
                        if ($reanimate && $followDocumentKind === VoucherDocumentKind::OFFER) {
                            $form = VoucherDocumentChain::prefillReanimatedOffer($followFromId);
                            $title = 'Neu anbieten (aktuelle Preise)';
                        } else {
                            $followPaymentId = (int) ($_GET['payment_id'] ?? 0);
                            $form = VoucherDocumentChain::prefillFollowUp(
                                $followFromId,
                                $followDocumentKind,
                                $followPaymentId > 0 ? $followPaymentId : null
                            );
                            $title = AccountingUiText::message('Folgebeleg: ' . VoucherDocumentKind::label($followDocumentKind));
                        }
                        $chainSummary = is_array($form['chain_summary'] ?? null) ? $form['chain_summary'] : null;
                        unset($form['chain_summary']);
                        $voucherChain = VoucherDocumentChain::chainView($followFromId);
                    } catch (Throwable $e) {
                        $formError = $e->getMessage();
                    }
                }
            } elseif ($action === 'edit' && $voucherId > 0) {
                $voucher = VoucherRepository::findById($voucherId);
                if ($voucher === null) {
                    Flash::set('error', AccountingUiText::message('Beleg nicht gefunden.'));
                    header('Location: /app?page=buchhaltung-belege', true, 302);
                    exit;
                }
                $voucher = VoucherDocumentStatus::markOfferExpiredIfDue($voucher);
                if (trim((string) ($_GET['download'] ?? '')) === 'print') {
                    try {
                        DocumentLocale::freezeOnIssue($voucherId);
                        VoucherDocumentRevisionService::markSentOnPrint($voucherId, $user->id);
                        $voucher = VoucherRepository::findById($voucherId) ?? $voucher;
                        $showChainInternal = trim((string) ($_GET['show_chain'] ?? '')) === '1';
                        $html = VoucherDocumentPrintService::render($voucher, [
                            'show_chain' => $showChainInternal,
                            'customer_facing' => !$showChainInternal,
                        ]);
                        AccountingPrintService::send(
                            VoucherDocumentPrintService::attachmentFilename($voucher),
                            $html
                        );
                    } catch (Throwable $printError) {
                        Flash::set('error', 'Druckansicht konnte nicht erzeugt werden: ' . $printError->getMessage());
                        header('Location: /app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId, true, 302);
                    }
                    exit;
                }
                $isDraftVoucher = !empty($voucher['is_draft']);
                $contentTemplate = 'modules/buchhaltung-beleg-form';
                $title = $isDraftVoucher ? AccountingUiText::shown('Neuer Beleg') : ($canEdit ? AccountingUiText::shown('Beleg bearbeiten') : AccountingUiText::shown('Beleg anzeigen'));
                $currentPage = 'buchhaltung-belege';
                $form = VoucherRepository::toForm($voucher);
                $form['files'] = VoucherFileStorage::listForVoucher($voucherId);
                $ledgerPostings = $isDraftVoucher ? [] : LedgerRepository::postingsForVoucher($voucherId);
                $applyBelegContactPrefill($form);
                $formError = null;
                $voucherChain = VoucherDocumentChain::chainView($voucherId);
                $documentKind = (string) ($form['document_kind'] ?? '');
                $documentStatus = VoucherDocumentStatus::sanitize((string) ($form['document_status'] ?? ''));
                if (
                    $canEdit
                    && !$isDraftVoucher
                    && VoucherRepository::normalizeVoucherType((string) ($form['voucher_type'] ?? '')) === 'income'
                    && !VoucherDocumentStatus::isClosed($documentStatus)
                ) {
                    $followUpKinds = VoucherDocumentKind::followUpKinds($documentKind);
                    if (
                        $voucherId > 0
                        && class_exists('ComplaintReworkService')
                        && ComplaintReworkService::blocksCustomerInvoice($voucherId)
                    ) {
                        $followUpKinds = array_values(array_filter(
                            $followUpKinds,
                            static fn (string $kind): bool => !in_array($kind, [
                                VoucherDocumentKind::PARTIAL_INVOICE,
                                VoucherDocumentKind::INVOICE,
                                VoucherDocumentKind::FINAL_INVOICE,
                            ], true)
                        ));
                    }
                }
                $canCreateCreditNote = $canEdit
                    && !$isDraftVoucher
                    && VoucherDocumentChain::creditNoteParentAllowed($voucher);
                $canReanimateOffer = $canEdit
                    && !$isDraftVoucher
                    && $documentKind === VoucherDocumentKind::OFFER
                    && VoucherDocumentStatus::isClosed($documentStatus);
                if ($documentKind === VoucherDocumentKind::FINAL_INVOICE) {
                    $parentId = (int) ($form['parent_voucher_id'] ?? 0);
                    if ($parentId > 0) {
                        $chainSummary = VoucherDocumentChain::finalInvoiceSummary($parentId, $voucherId);
                    }
                }
                $voucherMailCanSend = VoucherDocumentMailService::canSend($voucher);
                $voucherMailTo = VoucherDocumentMailService::defaultRecipient((int) ($form['contact_id'] ?? 0));
                if ($voucherMailCanSend) {
                    $voucherMailSubject = VoucherDocumentPrintService::defaultEmailSubject($voucher);
                    $voucherMailIntro = VoucherDocumentPrintService::defaultEmailIntro($voucher);
                }
                $voucherLinkedMails = MailLogRepository::listForVoucher($voucherId, 30);
                $dunningConfig = AccountingPaymentSettings::dunningConfig();
                $dunningLevels = is_array($dunningConfig['levels'] ?? null) ? $dunningConfig['levels'] : [];
                $currentDunningLevel = (int) ($form['dunning_level'] ?? 0);
                $dueDate = (string) ($form['payment_due_date'] ?? '');
                $isOpenReceivable = VoucherRepository::normalizeVoucherType((string) ($form['voucher_type'] ?? '')) === 'income'
                    && VoucherPaymentStatus::countsAsOpenPayable(
                        VoucherPaymentStatus::sanitize((string) ($form['payment_status'] ?? ''))
                    );
                if (
                    $canEdit
                    && !$isDraftVoucher
                    && $isOpenReceivable
                    && $dueDate !== ''
                    && PaymentTermsService::daysOverdue($dueDate) > 0
                    && $currentDunningLevel < count($dunningLevels)
                    && MailSettings::isConfigured()
                ) {
                    $voucherDunningCanSend = true;
                    $voucherDunningNextLevel = $currentDunningLevel + 1;
                    $nextLevelConfig = $dunningLevels[$currentDunningLevel];
                    $voucherDunningNextLabel = (string) ($nextLevelConfig['label'] ?? 'Mahnung');
                    $voucherDunningFee = (float) ($nextLevelConfig['fee_amount'] ?? 0);
                }
            } else {
                header('Location: /app?page=buchhaltung-belege', true, 302);
                exit;
            }
        } elseif ($page === 'buchhaltung-beleg-form') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-ueberweisungen' && MenuRegistry::canAccess($user, 'buchhaltung-ueberweisungen')) {
            $transfersPrepared = BankTransferRepository::list('prepared');
            $transfersExecuted = BankTransferRepository::list('executed');
            $openTransferId = (int) ($_GET['open'] ?? 0);
            $contentTemplate = 'modules/buchhaltung-ueberweisungen';
            $title = AccountingUiText::shown('Überweisungen');
            $currentPage = 'buchhaltung-ueberweisungen';
        } elseif ($page === 'buchhaltung-ueberweisungen') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-kontenuebersicht' && MenuRegistry::canAccess($user, 'buchhaltung-kontenuebersicht')) {
            $ledgerYears = LedgerRepository::availableYears();
            $ledgerPeriod = AccountingPeriodFilter::fromRequest($_GET, (int) date('Y'));
            $ledgerYear = $ledgerPeriod->year;
            $ledgerAccount = preg_replace('/[^0-9A-Za-z]/', '', (string) ($_GET['account'] ?? '')) ?? '';
            $ledgerSearch = trim((string) ($_GET['s'] ?? ''));
            $ledgerShowEmpty = !empty($_GET['empty']);
            $ledgerYearStatus = FiscalYearService::status($ledgerYear);
            $periodOpts = [
                'search' => $ledgerSearch,
                'show_empty' => $ledgerShowEmpty,
                'date_from' => $ledgerPeriod->dateFrom,
                'date_to' => $ledgerPeriod->dateTo,
            ];
            if ($ledgerAccount !== '') {
                $ledgerStatement = LedgerRepository::accountStatement($ledgerAccount, $ledgerYear, $periodOpts);
            } else {
                $ledgerOverview = LedgerRepository::accountOverview($ledgerYear, $periodOpts);
            }
            $download = trim((string) ($_GET['download'] ?? ''));
            if ($download === 'print' && $ledgerAccount !== '' && Database::isConfigured()) {
                $html = AccountingPrintService::render('kontoauszug', [
                    'statement' => $ledgerStatement ?? [],
                    'periodLabel' => $ledgerPeriod->label,
                ], 'Kontoauszug ' . $ledgerAccount);
                AccountingPrintService::send('Kontoauszug_' . $ledgerAccount . '.html', $html);
                exit;
            }
            $contentTemplate = 'modules/buchhaltung-kontenuebersicht';
            $title = AccountingUiText::shown('Kontenübersicht');
            $currentPage = 'buchhaltung-kontenuebersicht';
        } elseif ($page === 'buchhaltung-kontenuebersicht') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-jahresabschluss' && MenuRegistry::canAccess($user, 'buchhaltung-jahresabschluss')) {
            $ledgerYears = LedgerRepository::availableYears();
            $jaYear = max(2000, (int) ($_GET['year'] ?? (int) date('Y')));
            $jaPreview = FiscalYearService::profitLossPreview($jaYear);
            $jaYearStatus = FiscalYearService::status($jaYear);
            $fiscalYears = FiscalYearService::list();
            $closeChecklist = FiscalCloseService::checklist($jaYear);
            $closeSummary = FiscalCloseService::summary($jaYear);
            $canCloseYear = FiscalCloseService::canClose($jaYear);
            $isDiyMode = TaxAdvisorSettings::isDiyMode();
            $isAdmin = RoleResolver::isAdmin($user);
            $contentTemplate = 'modules/buchhaltung-jahresabschluss';
            $title = AccountingUiText::shown('Jahresabschluss');
            $currentPage = 'buchhaltung-jahresabschluss';
        } elseif ($page === 'buchhaltung-jahresabschluss') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-anschaffungsrechner' && MenuRegistry::canAccess($user, 'buchhaltung-anschaffungsrechner')) {
            $acqAreas = AfaCatalog::areas();
            $acqPresets = AfaCatalog::presets();
            $acqCompanyCfg = CompanyExtendedSettings::config();
            $acqCompany = [
                'company_type' => (string) ($acqCompanyCfg['company_type'] ?? ''),
                'company_type_label' => CompanyTypes::labels()[(string) ($acqCompanyCfg['company_type'] ?? '')] ?? '',
                'tax_rates' => CompanyExtendedSettings::taxRates(),
            ];
            $presetId = trim((string) ($_GET['preset'] ?? 'pc'));
            $preset = AfaCatalog::presetById($presetId) ?? AfaCatalog::presetById('pc');
            $acqInput = [
                'area' => trim((string) ($_GET['area'] ?? ($preset['area'] ?? 'it'))),
                'preset' => (string) ($preset['id'] ?? 'pc'),
                'net' => isset($_GET['net']) ? (float) $_GET['net'] : (float) ($preset['default_net'] ?? 1200),
                'vat_rate' => isset($_GET['vat_rate']) ? (float) $_GET['vat_rate'] : 19.0,
                'useful_life_years' => isset($_GET['useful_life_years'])
                    ? (int) $_GET['useful_life_years']
                    : (int) ($preset['useful_life_years'] ?? 3),
                'non_deductible_share' => isset($_GET['non_deductible_share']) ? (float) $_GET['non_deductible_share'] : 0.0,
                'down_payment' => isset($_GET['down_payment']) ? (float) $_GET['down_payment'] : 0.0,
                'term_months' => isset($_GET['term_months']) ? (int) $_GET['term_months'] : 36,
                'interest_pa' => isset($_GET['interest_pa']) ? (float) $_GET['interest_pa'] : 6.0,
                'lease_rate' => isset($_GET['lease_rate']) ? (float) $_GET['lease_rate'] : 0.0,
                'rent_rate' => isset($_GET['rent_rate']) ? (float) $_GET['rent_rate'] : 0.0,
                'residual' => isset($_GET['residual']) ? (float) $_GET['residual'] : 0.0,
            ];
            $acqResult = null;
            if (!empty($_GET['calc'])) {
                try {
                    $acqResult = AcquisitionCompareService::compare($acqInput, $acqCompanyCfg);
                } catch (Throwable $e) {
                    Flash::set('error', 'Berechnung fehlgeschlagen: ' . $e->getMessage());
                }
            }
            $contentTemplate = 'modules/buchhaltung-anschaffungsrechner';
            $title = AccountingUiText::shown('Anschaffungsrechner');
            $currentPage = 'buchhaltung-anschaffungsrechner';
        } elseif ($page === 'buchhaltung-anschaffungsrechner') {
            header('Location: /app', true, 302);
            exit;
        } elseif (
            ($page === 'buchhaltung-anlagenbuch' || $page === 'buchhaltung-anlagenbuch-form')
            && MenuRegistry::canAccess($user, $page)
        ) {
            FixedAssetRepository::ensureReady();
            if ($page === 'buchhaltung-anlagenbuch-form') {
                $fixedAssetId = (int) ($_GET['id'] ?? 0);
                $fixedAssetFormMode = (string) ($_GET['action'] ?? ($fixedAssetId > 0 ? 'edit' : 'new'));
                $fixedAssetPresets = AfaCatalog::presets();
                $fixedAssetArticleQuery = trim((string) ($_GET['article_q'] ?? ''));
                $applyArticlePrefill = !empty($_GET['apply_article']);
                $requestArticleId = (int) ($_GET['article_id'] ?? 0);
                if ($fixedAssetFormMode === 'edit' && $fixedAssetId > 0) {
                    $fixedAssetForm = FixedAssetService::get($fixedAssetId);
                    if ($fixedAssetForm === null) {
                        Flash::set('error', AccountingUiText::message('Anlage nicht gefunden.'));
                        header('Location: /app?page=buchhaltung-anlagenbuch', true, 302);
                        exit;
                    }
                } else {
                    $fixedAssetId = null;
                    $fixedAssetForm = [];
                    $fixedAssetFormMode = 'new';
                    if ($requestArticleId > 0) {
                        $fixedAssetForm['article_id'] = $requestArticleId;
                    }
                }
                if ($applyArticlePrefill) {
                    $prefillArticleId = $requestArticleId > 0
                        ? $requestArticleId
                        : (int) ($fixedAssetForm['article_id'] ?? 0);
                    if ($prefillArticleId > 0) {
                        try {
                            $articlePrefill = FixedAssetService::prefillFromArticleId($prefillArticleId);
                            $fixedAssetForm['article_id'] = $articlePrefill['article_id'];
                            if (($articlePrefill['name'] ?? '') !== '') {
                                $fixedAssetForm['name'] = $articlePrefill['name'];
                            }
                            if (($articlePrefill['afa_preset'] ?? '') !== '') {
                                $fixedAssetForm['afa_preset'] = $articlePrefill['afa_preset'];
                            }
                            if (($articlePrefill['useful_life_years'] ?? null) !== null) {
                                $fixedAssetForm['useful_life_years'] = $articlePrefill['useful_life_years'];
                            }
                            if (($articlePrefill['afa_method'] ?? null) !== null) {
                                $fixedAssetForm['afa_method'] = $articlePrefill['afa_method'];
                            }
                        } catch (Throwable $e) {
                            Flash::set('error', $e->getMessage());
                        }
                    }
                }
                $applyVoucherPrefill = !empty($_GET['apply_voucher']);
                $requestVoucherId = (int) ($_GET['voucher_id'] ?? 0);
                if ($fixedAssetFormMode === 'new' && $requestVoucherId > 0 && empty($fixedAssetForm['source_voucher_id'])) {
                    $fixedAssetForm['source_voucher_id'] = $requestVoucherId;
                }
                if ($applyVoucherPrefill && $fixedAssetFormMode === 'new') {
                    $prefillVoucherId = $requestVoucherId > 0
                        ? $requestVoucherId
                        : (int) ($fixedAssetForm['source_voucher_id'] ?? 0);
                    if ($prefillVoucherId > 0) {
                        try {
                            $voucherPrefill = FixedAssetService::prefillFromVoucherId($prefillVoucherId);
                            $fixedAssetForm['source_voucher_id'] = $voucherPrefill['source_voucher_id'];
                            if (($voucherPrefill['name'] ?? '') !== '') {
                                $fixedAssetForm['name'] = $voucherPrefill['name'];
                            }
                            if (($voucherPrefill['acquisition_date'] ?? '') !== '') {
                                $fixedAssetForm['acquisition_date'] = $voucherPrefill['acquisition_date'];
                            }
                            if (array_key_exists('acquisition_cost_net', $voucherPrefill)) {
                                $fixedAssetForm['acquisition_cost_net'] = $voucherPrefill['acquisition_cost_net'];
                            }
                            if (($voucherPrefill['useful_life_years'] ?? null) !== null) {
                                $fixedAssetForm['useful_life_years'] = $voucherPrefill['useful_life_years'];
                            }
                            if (($voucherPrefill['afa_method'] ?? '') !== '') {
                                $fixedAssetForm['afa_method'] = $voucherPrefill['afa_method'];
                            }
                            if (($voucherPrefill['afa_preset'] ?? '') !== '') {
                                $fixedAssetForm['afa_preset'] = $voucherPrefill['afa_preset'];
                            }
                        } catch (Throwable $e) {
                            Flash::set('error', $e->getMessage());
                        }
                    }
                }
                $fixedAssetSourceVoucher = null;
                $sourceVoucherId = (int) ($fixedAssetForm['source_voucher_id'] ?? 0);
                if ($sourceVoucherId > 0) {
                    $fixedAssetSourceVoucher = FixedAssetService::findVoucherForSuggestion($sourceVoucherId);
                }
                $fixedAssetArticleOptions = FixedAssetService::searchArticlesForLink($fixedAssetArticleQuery, 40);
                $linkedId = (int) ($fixedAssetForm['article_id'] ?? 0);
                $fixedAssetLinkedArticle = $linkedId > 0 ? FixedAssetService::findArticleForLink($linkedId) : null;
                if ($fixedAssetLinkedArticle !== null) {
                    $already = false;
                    foreach ($fixedAssetArticleOptions as $opt) {
                        if ((int) ($opt['id'] ?? 0) === $linkedId) {
                            $already = true;
                            break;
                        }
                    }
                    if (!$already) {
                        array_unshift($fixedAssetArticleOptions, $fixedAssetLinkedArticle);
                    }
                }
                $fixedAssetDisposalForm = [
                    'disposal_date' => trim((string) ($_GET['disposal_date'] ?? date('Y-m-d'))),
                    'sale_proceeds' => trim((string) ($_GET['sale_proceeds'] ?? '')),
                    'proceeds_account' => trim((string) ($_GET['proceeds_account'] ?? '')),
                    'pnl_account' => trim((string) ($_GET['pnl_account'] ?? '')),
                    'disposal_note' => trim((string) ($_GET['disposal_note'] ?? '')),
                ];
                if ($fixedAssetDisposalForm['pnl_account'] === '' && is_array($fixedAssetForm)) {
                    $fixedAssetDisposalForm['pnl_account'] = trim((string) ($fixedAssetForm['expense_account'] ?? ''));
                }
                $fixedAssetDisposalPreview = null;
                if (
                    $fixedAssetFormMode === 'edit'
                    && (int) ($fixedAssetId ?? 0) > 0
                    && !empty($_GET['dispose_preview'])
                    && (string) ($fixedAssetForm['status'] ?? '') !== FixedAssetRepository::STATUS_DISPOSED
                ) {
                    try {
                        $fixedAssetDisposalPreview = FixedAssetDisposalPostingService::preview(
                            (int) $fixedAssetId,
                            $fixedAssetDisposalForm
                        );
                    } catch (Throwable $e) {
                        Flash::set('error', $e->getMessage());
                    }
                }
                $contentTemplate = 'modules/buchhaltung-anlagenbuch-form';
                $title = $fixedAssetFormMode === 'edit' ? AccountingUiText::shown('Anlage bearbeiten') : AccountingUiText::shown('Anlage anlegen');
                $currentPage = 'buchhaltung-anlagenbuch';
            } else {
                $fixedAssetStatusFilter = trim((string) ($_GET['status'] ?? ''));
                if ($fixedAssetStatusFilter !== '' && !isset(FixedAssetRepository::statusOptions()[$fixedAssetStatusFilter])) {
                    $fixedAssetStatusFilter = '';
                }
                $fixedAssetYearFilter = (int) ($_GET['year'] ?? 0);
                if ($fixedAssetYearFilter < 1900 || $fixedAssetYearFilter > 2100) {
                    $fixedAssetYearFilter = 0;
                }
                $listFilters = [];
                if ($fixedAssetStatusFilter !== '') {
                    $listFilters['status'] = $fixedAssetStatusFilter;
                }
                if ($fixedAssetYearFilter > 0) {
                    $listFilters['year'] = $fixedAssetYearFilter;
                }
                $fixedAssetList = FixedAssetService::list($listFilters);
                $fixedAssetVoucherSuggestions = FixedAssetService::listVoucherSuggestions(25);
                $fixedAssetAfaYear = (int) ($_GET['afa_year'] ?? date('Y'));
                if ($fixedAssetAfaYear < 1900 || $fixedAssetAfaYear > 2100) {
                    $fixedAssetAfaYear = (int) date('Y');
                }
                $fixedAssetAfaYearClosed = FiscalYearService::isClosed($fixedAssetAfaYear);
                $fixedAssetAfaPreview = FixedAssetDepreciationPostingService::previewYear($fixedAssetAfaYear);
                $contentTemplate = 'modules/buchhaltung-anlagenbuch';
                $title = AccountingUiText::shown('Anlagenbuch');
                $currentPage = 'buchhaltung-anlagenbuch';
            }
        } elseif ($page === 'buchhaltung-anlagenbuch' || $page === 'buchhaltung-anlagenbuch-form') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-ustva' && MenuRegistry::canAccess($user, 'buchhaltung-ustva')) {
            $ustvaPeriod = AccountingPeriodFilter::fromRequest($_GET, (int) date('Y'));
            $ustvaYear = $ustvaPeriod->year;
            $ustvaMonth = $ustvaPeriod->month;
            $ustvaBerichtigung = !empty($_GET['berichtigung']);
            $download = trim((string) ($_GET['download'] ?? ''));
            if ($download !== '' && Database::isConfigured()) {
                try {
                    if ($download === 'print') {
                        $report = UstvaReportService::report(
                            $ustvaYear,
                            $ustvaMonth,
                            ['berichtigung' => $ustvaBerichtigung]
                        );
                        $html = AccountingPrintService::render('ustva', ['report' => $report], 'UStVA ' . $report['period_label']);
                        AccountingPrintService::send('UStVA_' . $ustvaYear . '.html', $html);
                        exit;
                    }
                    $export = match ($download) {
                        'ustva' => ElsterExportService::exportUstva(
                            $ustvaYear,
                            $ustvaMonth
                        ),
                        'euer' => ElsterExportService::exportEuer($ustvaYear),
                        default => throw new InvalidArgumentException('Unbekannter Export-Typ.'),
                    };
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $export['filename'] . '"');
                    echo $export['content'];
                    exit;
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    header(
                        'Location: /app?page=buchhaltung-ustva&year=' . $ustvaYear . '&month=' . ($ustvaMonth ?? 0),
                        true,
                        302
                    );
                    exit;
                }
            }
            $ustvaYears = LedgerRepository::availableYears();
            $ustvaReport = UstvaReportService::report(
                $ustvaYear,
                $ustvaMonth,
                ['berichtigung' => $ustvaBerichtigung]
            );
            $isDiyMode = TaxAdvisorSettings::isDiyMode();
            $contentTemplate = 'modules/buchhaltung-ustva';
            $title = AccountingUiText::shown('UStVA');
            $currentPage = 'buchhaltung-ustva';
        } elseif ($page === 'buchhaltung-ustva') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-opos' && MenuRegistry::canAccess($user, 'buchhaltung-opos')) {
            $oposDirection = trim((string) ($_GET['direction'] ?? ''));
            $oposSearch = trim((string) ($_GET['s'] ?? ''));
            $oposData = OpenItemsRepository::list([
                'direction' => $oposDirection,
                'search' => $oposSearch,
            ]);
            $oposListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $oposListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $oposPaged = ListPagination::paginateArray($oposData['items'], $oposListPage, $oposListPerPage);
            $oposData['items'] = $oposPaged['items'];
            $contentTemplate = 'modules/buchhaltung-opos';
            $title = AccountingUiText::shown('Offene Posten');
            $currentPage = 'buchhaltung-opos';
        } elseif ($page === 'buchhaltung-opos') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-datev-export') {
            header('Location: /app?page=buchhaltung-steuerberater-export' . (isset($_GET['year']) ? '&year=' . (int) $_GET['year'] : ''), true, 302);
            exit;
        } elseif ($page === 'buchhaltung-steuerberater-export' && MenuRegistry::canAccess($user, 'buchhaltung-steuerberater-export')) {
            $exportYear = max(2000, (int) ($_GET['year'] ?? (int) date('Y')));
            $download = trim((string) ($_GET['download'] ?? ''));
            if ($download !== '' && Database::isConfigured()) {
                try {
                    if ($download === 'belege') {
                        $zip = DatevBelegExportService::buildZip($exportYear);
                        header('Content-Type: application/zip');
                        header('Content-Disposition: attachment; filename="' . $zip['filename'] . '"');
                        readfile($zip['path']);
                        @unlink($zip['path']);
                        exit;
                    }
                    if ($download === 'paket') {
                        $zip = SteuerberaterPaketService::buildZip($exportYear);
                        header('Content-Type: application/zip');
                        header('Content-Disposition: attachment; filename="' . $zip['filename'] . '"');
                        readfile($zip['path']);
                        @unlink($zip['path']);
                        exit;
                    }
                    if ($download === 'gobd') {
                        $zip = GobdAuditExportService::buildZip($exportYear);
                        header('Content-Type: application/zip');
                        header('Content-Disposition: attachment; filename="' . $zip['filename'] . '"');
                        header('X-Content-SHA256: ' . $zip['sha256']);
                        readfile($zip['path']);
                        @unlink($zip['path']);
                        exit;
                    }
                    if ($download === 'verfahrensdoku') {
                        VerfahrensdokumentationExport::downloadZipAndExit((int) ($user->id ?? 0));
                    }
                    if ($download === 'verfahrensdoku-fibu') {
                        VerfahrensdokumentationExport::downloadMarkdownAndExit('fibu');
                    }
                    if ($download === 'verfahrensdoku-kasse') {
                        VerfahrensdokumentationExport::downloadMarkdownAndExit('registerkasse');
                    }
                    $export = match ($download) {
                        'datev' => DatevExtfExporter::export($exportYear, includeManual: true),
                        'agenda' => AgendaExporter::export($exportYear),
                        'addison' => AddisonExporter::export($exportYear),
                        'stammdaten' => DatevStammdatenExporter::exportAccounts($exportYear),
                        'personen' => DatevStammdatenExporter::exportPersonAccounts(),
                        default => throw new InvalidArgumentException('Unbekannter Export-Typ.'),
                    };
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $export['filename'] . '"');
                    echo $export['content'];
                    exit;
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    header('Location: /app?page=buchhaltung-steuerberater-export&year=' . $exportYear, true, 302);
                    exit;
                }
            }
            $datevExportYear = $exportYear;
            $datevExportSettings = DatevExportSettings::forForm();
            $datevExportYears = LedgerRepository::availableYears();
            $datevExtfPreview = null;
            $datevExtfHasPending = false;
            $datevExtfPending = DatevExtfBookingImportService::loadPending();
            $datevExtfHasPending = $datevExtfPending !== null;
            if ((string) ($_GET['extf_preview'] ?? '') === '1' && $datevExtfPending !== null) {
                $datevExtfPreview = DatevExtfBookingImportService::buildPreview($datevExtfPending['path']);
            }
            $contentTemplate = 'modules/buchhaltung-steuerberater-export';
            $title = AccountingUiText::shown('Steuerberater-Export');
            $currentPage = 'buchhaltung-steuerberater-export';
        } elseif ($page === 'buchhaltung-steuerberater-export') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-manuelle-buchung' && MenuRegistry::canAccess($user, 'buchhaltung-manuelle-buchung')) {
            $manualYear = max(2000, (int) ($_GET['year'] ?? (int) date('Y')));
            $manualYears = LedgerRepository::availableYears();
            $manualBatches = ManualLedgerService::listBatches($manualYear);
            $manualListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $manualListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $manualBatchesPaged = ListPagination::paginateArray($manualBatches, $manualListPage, $manualListPerPage);
            $manualBatches = $manualBatchesPaged['items'];
            $contentTemplate = 'modules/buchhaltung-manuelle-buchung';
            $title = AccountingUiText::shown('Manuelle Buchungen');
            $currentPage = 'buchhaltung-manuelle-buchung';
        } elseif ($page === 'buchhaltung-manuelle-buchung') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-auswertungen' && MenuRegistry::canAccess($user, 'buchhaltung-auswertungen')) {
            $reportPeriod = AccountingPeriodFilter::fromRequest($_GET, (int) date('Y'));
            $reportYear = $reportPeriod->year;
            $reportYears = LedgerRepository::availableYears();
            $reportType = in_array($_GET['type'] ?? '', ['bilanz', 'guv'], true) ? (string) $_GET['type'] : 'guv';
            $balanceSheet = FinancialReportsService::balanceSheet($reportYear);
            $profitLoss = FinancialReportsService::profitLoss($reportYear);
            $download = trim((string) ($_GET['download'] ?? ''));
            if ($download === 'print' && Database::isConfigured()) {
                $html = AccountingPrintService::render('auswertungen', [
                    'reportType' => $reportType,
                    'balanceSheet' => $balanceSheet,
                    'profitLoss' => $profitLoss,
                    'periodLabel' => $reportPeriod->label,
                ], ($reportType === 'bilanz' ? 'Bilanz ' : 'GuV ') . $reportPeriod->label);
                AccountingPrintService::send('Auswertung_' . $reportYear . '.html', $html);
                exit;
            }
            $contentTemplate = 'modules/buchhaltung-auswertungen';
            $title = AccountingUiText::shown('Bilanz & GuV');
            $currentPage = 'buchhaltung-auswertungen';
        } elseif ($page === 'buchhaltung-auswertungen') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-bwa' && MenuRegistry::canAccess($user, 'buchhaltung-bwa')) {
            $bwaPeriod = AccountingPeriodFilter::fromRequest($_GET, (int) date('Y'));
            $bwaYears = LedgerRepository::availableYears();
            $bwaReport = BwaReportService::report($bwaPeriod);
            $download = trim((string) ($_GET['download'] ?? ''));
            if ($download === 'print' && Database::isConfigured()) {
                $html = AccountingPrintService::render('bwa', ['report' => $bwaReport], 'BWA ' . $bwaPeriod->label);
                AccountingPrintService::send('BWA_' . $bwaPeriod->year . '.html', $html);
                exit;
            }
            $contentTemplate = 'modules/buchhaltung-bwa';
            $title = AccountingUiText::shown('BWA');
            $currentPage = 'buchhaltung-bwa';
        } elseif ($page === 'buchhaltung-bwa') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-susa' && MenuRegistry::canAccess($user, 'buchhaltung-susa')) {
            $susaPeriod = AccountingPeriodFilter::fromRequest($_GET, (int) date('Y'));
            $susaYears = LedgerRepository::availableYears();
            $susaReport = SusaReportService::report($susaPeriod);
            $download = trim((string) ($_GET['download'] ?? ''));
            if ($download === 'print' && Database::isConfigured()) {
                $html = AccountingPrintService::render('susa', ['report' => $susaReport], 'SuSa ' . $susaPeriod->label);
                AccountingPrintService::send('SuSa_' . $susaPeriod->year . '.html', $html);
                exit;
            }
            $contentTemplate = 'modules/buchhaltung-susa';
            $title = AccountingUiText::shown('SuSa');
            $currentPage = 'buchhaltung-susa';
        } elseif ($page === 'buchhaltung-susa') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-bankabgleich' && MenuRegistry::canAccess($user, 'buchhaltung-bankabgleich')) {
            BankTransactionRepository::backfillFingerprints();
            // Nur Klassifikation zur Anzeige — Geisterumsätze werden nie automatisch ausgeblendet.
            $bankTxClassified = BankGhostDetectionService::classifyOpenTransactions();
            $bankTransactionsOpen = $bankTxClassified['open'];
            $bankTransactionsGhosts = $bankTxClassified['ghosts'];
            $bankTransactionsMatched = BankTransactionRepository::list('matched');
            $bankListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $bankListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $bankTransactionsOpenPaged = ListPagination::paginateArray($bankTransactionsOpen, $bankListPage, $bankListPerPage);
            $bankTransactionsOpen = $bankTransactionsOpenPaged['items'];
            $bankTransactionsMatchedPaged = ListPagination::paginateArray($bankTransactionsMatched, $bankListPage, $bankListPerPage);
            $bankTransactionsMatched = $bankTransactionsMatchedPaged['items'];
            $contentTemplate = 'modules/buchhaltung-bankabgleich';
            $title = AccountingUiText::shown('Bankabgleich');
            $currentPage = 'buchhaltung-bankabgleich';
        } elseif ($page === 'buchhaltung-bankabgleich') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'buchhaltung-kassenbuch' && MenuRegistry::canAccess($user, 'buchhaltung-kassenbuch')) {
            $cashPeriod = AccountingPeriodFilter::fromRequest($_GET, (int) date('Y'));
            $cashYear = $cashPeriod->year;
            $cashYears = LedgerRepository::availableYears();
            $cashEntriesAll = CashJournalRepository::listForPeriod($cashPeriod);
            $cashTotals = CashJournalRepository::totalsForPeriod($cashPeriod);
            $cashClosings = CashDayCloseService::listClosings($cashYear);
            $cashCloseDate = DateDisplay::parseDateDe(trim((string) ($_GET['close_date'] ?? ''))) ?? date('Y-m-d');
            $cashDaySummary = CashDayCloseService::daySummary($cashCloseDate);
            $download = trim((string) ($_GET['download'] ?? ''));
            if ($download === 'print' && Database::isConfigured()) {
                $html = AccountingPrintService::render('kassenbuch', [
                    'entries' => $cashEntriesAll,
                    'totals' => $cashTotals,
                    'periodLabel' => $cashPeriod->label,
                ], 'Kassenbuch ' . $cashPeriod->label);
                AccountingPrintService::send('Kassenbuch_' . $cashYear . '.html', $html);
                exit;
            }
            $cashListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $cashListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $cashEntriesPaged = ListPagination::paginateArray($cashEntriesAll, $cashListPage, $cashListPerPage);
            $cashEntries = $cashEntriesPaged['items'];
            $contentTemplate = 'modules/buchhaltung-kassenbuch';
            $title = AccountingUiText::shown('Kassenbuch');
            $currentPage = 'buchhaltung-kassenbuch';
        } elseif ($page === 'buchhaltung-kassenbuch') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'registerkasse-filialen' && MenuRegistry::canAccess($user, 'registerkasse-filialen')) {
            $cashLocationStatus = strtolower(trim((string) ($_GET['status'] ?? 'all')));
            if (!in_array($cashLocationStatus, ['all', 'active', 'inactive'], true)) {
                $cashLocationStatus = 'all';
            }
            $cashLocations = Database::isConfigured()
                ? CashLocationRepository::listFiltered($cashLocationStatus)
                : [];
            $contentTemplate = 'modules/registerkasse-filialen';
            $title = CashRegisterUiText::shown('Filialen');
            $currentPage = 'registerkasse-filialen';
        } elseif ($page === 'registerkasse-filiale-form' && MenuRegistry::canAccess($user, 'registerkasse-filiale-form')) {
            $cashLocationId = max(0, (int) ($_GET['id'] ?? 0));
            $cashLocationForm = [
                'code' => '',
                'name' => '',
                'street' => '',
                'zip' => '',
                'city' => '',
                'country' => 'DE',
                'notes' => '',
                'is_active' => 1,
            ];
            if ($cashLocationId > 0 && Database::isConfigured()) {
                $existing = CashLocationRepository::findById($cashLocationId);
                if ($existing === null) {
                    Flash::set('error', CashRegisterUiText::message('Filiale nicht gefunden.'));
                    header('Location: /app?page=registerkasse-filialen', true, 302);
                    exit;
                }
                $cashLocationForm = $existing;
            }
            $contentTemplate = 'modules/registerkasse-filiale-form';
            $title = $cashLocationId > 0 ? CashRegisterUiText::shown('Filiale bearbeiten') : CashRegisterUiText::shown('Filiale anlegen');
            $currentPage = 'registerkasse-filialen';
        } elseif ($page === 'registerkasse-kassen' && MenuRegistry::canAccess($user, 'registerkasse-kassen')) {
            $cashRegisterLocationId = max(0, (int) ($_GET['location_id'] ?? 0));
            $cashLocationOptions = Database::isConfigured() ? CashLocationRepository::listAll(false) : [];
            $cashRegisters = [];
            $cashOpenSessionsByRegister = [];
            if (Database::isConfigured()) {
                $cashRegisters = $cashRegisterLocationId > 0
                    ? CashRegisterRepository::listByLocation($cashRegisterLocationId, false)
                    : CashRegisterRepository::listAll(null, false);
                $regIds = [];
                foreach ($cashRegisters as $regRow) {
                    $regIds[] = (int) ($regRow['id'] ?? 0);
                }
                $cashOpenSessionsByRegister = CashSessionRepository::mapOpenByRegisterIds($regIds);
            }
            $cashTseOutages = Database::isConfigured() ? CashTseOutageService::listActiveOutages() : [];
            $cashTseOutageByRegister = [];
            foreach ($cashTseOutages as $outageRow) {
                $oid = (int) ($outageRow['register_id'] ?? 0);
                if ($oid > 0) {
                    $cashTseOutageByRegister[$oid] = true;
                }
            }
            $contentTemplate = 'modules/registerkasse-kassen';
            $title = CashRegisterUiText::shown('Kassen');
            $currentPage = 'registerkasse-kassen';
        } elseif ($page === 'registerkasse-sitzung-oeffnen' && MenuRegistry::canAccess($user, 'registerkasse-sitzung-oeffnen')) {
            $cashSessionRegisterId = max(0, (int) ($_GET['register_id'] ?? 0));
            $cashRegisterOptions = Database::isConfigured()
                ? CashRegisterRepository::listAll(null, true)
                : [];
            $cashSessionRegister = null;
            $cashSessionOpen = null;
            if ($cashSessionRegisterId > 0 && Database::isConfigured()) {
                $cashSessionRegister = CashRegisterRepository::findById($cashSessionRegisterId);
                if ($cashSessionRegister === null) {
                    Flash::set('error', CashRegisterUiText::message('Kasse nicht gefunden.'));
                    header('Location: /app?page=registerkasse-kassen', true, 302);
                    exit;
                }
                $locRow = CashLocationRepository::findById((int) ($cashSessionRegister['location_id'] ?? 0));
                if ($locRow !== null) {
                    $cashSessionRegister['location_code'] = (string) ($locRow['code'] ?? '');
                    $cashSessionRegister['location_name'] = (string) ($locRow['name'] ?? '');
                }
                $cashSessionOpen = CashSessionRepository::findOpenByRegister($cashSessionRegisterId);
            }
            $cashSessionOperators = Database::isConfigured() ? UserRepository::all() : [];
            $cashSessionOpenedBy = (int) $user->id;
            $cashSessionOpeningBalance = '0,00';
            $cashSessionBusinessDate = date('Y-m-d');
            $cashSessionNotes = '';
            $contentTemplate = 'modules/registerkasse-sitzung-oeffnen';
            $title = CashRegisterUiText::shown('Kasse öffnen');
            $currentPage = 'registerkasse-kassen';
        } elseif ($page === 'registerkasse-sitzung-schliessen' && MenuRegistry::canAccess($user, 'registerkasse-sitzung-schliessen')) {
            $cashSessionRegisterId = max(0, (int) ($_GET['register_id'] ?? 0));
            $cashSessionRegister = null;
            $cashSessionOpen = null;
            $cashSessionUnfinishedCount = 0;
            $cashSessionNotes = '';
            if ($cashSessionRegisterId > 0 && Database::isConfigured()) {
                $cashSessionRegister = CashRegisterRepository::findById($cashSessionRegisterId);
                if ($cashSessionRegister === null) {
                    Flash::set('error', CashRegisterUiText::message('Kasse nicht gefunden.'));
                    header('Location: /app?page=registerkasse-kassen', true, 302);
                    exit;
                }
                $cashSessionOpen = CashSessionRepository::findOpenByRegister($cashSessionRegisterId);
                if ($cashSessionOpen !== null) {
                    $cashSessionUnfinishedCount = CashReceiptRepository::countUnfinishedBySession(
                        (int) ($cashSessionOpen['id'] ?? 0)
                    );
                }
            } elseif ($cashSessionRegisterId <= 0) {
                Flash::set('error', CashRegisterUiText::message('Bitte eine Kasse wählen.'));
                header('Location: /app?page=registerkasse-kassen', true, 302);
                exit;
            }
            $contentTemplate = 'modules/registerkasse-sitzung-schliessen';
            $title = CashRegisterUiText::shown('Kasse schließen');
            $currentPage = 'registerkasse-kassen';
        } elseif ($page === 'registerkasse-tagesabschluss' && MenuRegistry::canAccess($user, 'registerkasse-tagesabschluss')) {
            $cashDayClosingRegisterId = max(0, (int) ($_GET['register_id'] ?? 0));
            $cashDayClosingLocationId = max(0, (int) ($_GET['location_id'] ?? 0));
            $cashDayClosingDate = trim((string) ($_GET['business_date'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cashDayClosingDate)) {
                $cashDayClosingDate = date('Y-m-d');
            }
            $cashLocationOptions = Database::isConfigured() ? CashLocationRepository::listAll(false) : [];
            $cashRegisterOptions = Database::isConfigured()
                ? CashRegisterRepository::listAll(null, false)
                : [];
            $cashDayClosingPreview = null;
            $cashLocationDaySummary = null;
            $cashDayClosingCounted = '';
            $cashDayClosingNotes = '';
            if ($cashDayClosingRegisterId > 0 && Database::isConfigured()) {
                try {
                    $cashDayClosingPreview = CashRegisterDayClosingService::preview(
                        $cashDayClosingRegisterId,
                        $cashDayClosingDate
                    );
                    $cashDayClosingCounted = number_format(
                        (float) $cashDayClosingPreview['expected_balance'],
                        2,
                        ',',
                        ''
                    );
                    if ($cashDayClosingLocationId <= 0) {
                        $cashDayClosingLocationId = (int) ($cashDayClosingPreview['location_id'] ?? 0);
                    }
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    $cashDayClosingPreview = null;
                }
            } elseif ($cashDayClosingLocationId > 0 && Database::isConfigured()) {
                try {
                    $cashLocationDaySummary = CashRegisterDayClosingService::locationSummary(
                        $cashDayClosingLocationId,
                        $cashDayClosingDate
                    );
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    $cashLocationDaySummary = null;
                }
            }
            $cashDayClosings = Database::isConfigured()
                ? CashRegisterDayClosingRepository::listRecent(
                    30,
                    $cashDayClosingRegisterId > 0 ? $cashDayClosingRegisterId : null,
                    $cashDayClosingRegisterId <= 0 && $cashDayClosingLocationId > 0
                        ? $cashDayClosingLocationId
                        : null
                )
                : [];
            $contentTemplate = 'modules/registerkasse-tagesabschluss';
            $title = CashRegisterUiText::shown('Tagesabschluss');
            $currentPage = 'registerkasse-tagesabschluss';
        } elseif ($page === 'registerkasse-kasse-form' && MenuRegistry::canAccess($user, 'registerkasse-kasse-form')) {
            $cashRegisterId = max(0, (int) ($_GET['id'] ?? 0));
            $cashLocationOptions = Database::isConfigured() ? CashLocationRepository::listAll(false) : [];
            $prefillLocation = max(0, (int) ($_GET['location_id'] ?? 0));
            $cashRegisterForm = [
                'location_id' => $prefillLocation,
                'code' => '',
                'name' => '',
                'register_type' => 'store',
                'next_receipt_number' => 1,
                'receipt_number_prefix' => '',
                'notes' => '',
                'is_active' => 1,
            ];
            if ($cashRegisterId > 0 && Database::isConfigured()) {
                $existingReg = CashRegisterRepository::findById($cashRegisterId);
                if ($existingReg === null) {
                    Flash::set('error', CashRegisterUiText::message('Kasse nicht gefunden.'));
                    header('Location: /app?page=registerkasse-kassen', true, 302);
                    exit;
                }
                $cashRegisterForm = $existingReg;
            }
            $contentTemplate = 'modules/registerkasse-kasse-form';
            $title = $cashRegisterId > 0 ? CashRegisterUiText::shown('Kasse bearbeiten') : CashRegisterUiText::shown('Kasse anlegen');
            $currentPage = 'registerkasse-kassen';
        } elseif ($page === 'registerkasse-bons' && MenuRegistry::canAccess($user, 'registerkasse-bons')) {
            $cashReceiptRegisterId = max(0, (int) ($_GET['register_id'] ?? 0));
            $cashRegisterOptions = Database::isConfigured()
                ? CashRegisterRepository::listAll(null, true)
                : [];
            $cashOpenRegisterOptions = [];
            if ($cashRegisterOptions !== []) {
                $openMap = CashSessionRepository::mapOpenByRegisterIds(array_map(
                    static fn (array $r): int => (int) ($r['id'] ?? 0),
                    $cashRegisterOptions
                ));
                foreach ($cashRegisterOptions as $regOpt) {
                    $ridOpt = (int) ($regOpt['id'] ?? 0);
                    if ($ridOpt > 0 && isset($openMap[$ridOpt])) {
                        $cashOpenRegisterOptions[] = $regOpt;
                    }
                }
            }
            $bonsListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $bonsListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $cashReceiptsPaged = Database::isConfigured()
                ? CashReceiptRepository::paginateRecent(
                    $bonsListPage,
                    $bonsListPerPage,
                    $cashReceiptRegisterId > 0 ? $cashReceiptRegisterId : null
                )
                : ListPagination::emptyResult($bonsListPerPage);
            $cashReceipts = $cashReceiptsPaged['items'];
            $cashTseOutages = Database::isConfigured() ? CashTseOutageService::listActiveOutages() : [];
            $contentTemplate = 'modules/registerkasse-bons';
            $title = CashRegisterUiText::shown('Bons');
            $currentPage = 'registerkasse-bons';
        } elseif ($page === 'registerkasse-journal' && MenuRegistry::canAccess($user, 'registerkasse-journal')) {
            $cashJournalRegisterId = max(0, (int) ($_GET['register_id'] ?? 0));
            $cashJournalDate = trim((string) ($_GET['business_date'] ?? date('Y-m-d')));
            if ($cashJournalDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $cashJournalDate)) {
                $cashJournalDate = date('Y-m-d');
            }
            $cashJournalDateFrom = trim((string) ($_GET['date_from'] ?? $cashJournalDate));
            $cashJournalDateTo = trim((string) ($_GET['date_to'] ?? $cashJournalDate));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cashJournalDateFrom)) {
                $cashJournalDateFrom = $cashJournalDate;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cashJournalDateTo)) {
                $cashJournalDateTo = $cashJournalDate;
            }

            if (isset($_GET['export']) && Database::isConfigured()) {
                $exportKind = (string) $_GET['export'];
                try {
                    if ($exportKind === 'csv') {
                        CashReceiptJournalCsvExport::downloadAndExit(
                            $cashJournalDateFrom,
                            $cashJournalDateTo,
                            $cashJournalRegisterId,
                            (int) ($user->id ?? 0)
                        );
                    }
                    if ($exportKind === 'dsfinvk') {
                        // K17c: befüllter Export; Stub bleibt für Selftests/Struktur
                        CashDsfinvkExport::downloadAndExit(
                            $cashJournalDateFrom,
                            $cashJournalDateTo,
                            (int) ($user->id ?? 0),
                            $cashJournalRegisterId > 0 ? $cashJournalRegisterId : null
                        );
                    }
                    if ($exportKind === 'pruefer') {
                        CashPrueferpaketExport::downloadAndExit(
                            $cashJournalDateFrom,
                            $cashJournalDateTo,
                            $cashJournalRegisterId,
                            (int) ($user->id ?? 0)
                        );
                    }
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    header(
                        'Location: /app?page=registerkasse-journal'
                        . '&register_id=' . $cashJournalRegisterId
                        . '&business_date=' . rawurlencode($cashJournalDate)
                        . '&date_from=' . rawurlencode($cashJournalDateFrom)
                        . '&date_to=' . rawurlencode($cashJournalDateTo),
                        true,
                        302
                    );
                    exit;
                }
            }

            $cashRegisterOptions = Database::isConfigured()
                ? CashRegisterRepository::listAll(null, false)
                : [];
            $journalListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $journalListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $cashJournalReceiptsPaged = Database::isConfigured()
                ? CashReceiptRepository::paginateJournal(
                    $journalListPage,
                    $journalListPerPage,
                    $cashJournalRegisterId > 0 ? $cashJournalRegisterId : null,
                    $cashJournalDate !== '' ? $cashJournalDate : null
                )
                : ListPagination::emptyResult($journalListPerPage);
            $cashJournalReceipts = $cashJournalReceiptsPaged['items'];
            $contentTemplate = 'modules/registerkasse-journal';
            $title = CashRegisterUiText::shown('Bon-Journal');
            $currentPage = 'registerkasse-journal';
        } elseif ($page === 'registerkasse-bon' && MenuRegistry::canAccess($user, 'registerkasse-bon')) {
            $cashReceiptId = max(0, (int) ($_GET['id'] ?? 0));
            $cashReceipt = null;
            if ($cashReceiptId > 0 && Database::isConfigured()) {
                $cashReceipt = CashReceiptRepository::findById($cashReceiptId);
            }
            if ($cashReceipt === null) {
                Flash::set('error', 'Bon nicht gefunden.');
                header('Location: /app?page=registerkasse-bons', true, 302);
                exit;
            }
            $cashReceiptLines = CashReceiptRepository::listLines($cashReceiptId);
            $cashReceiptPayments = CashPaymentRepository::listByReceipt($cashReceiptId);
            $cashReceiptRegister = CashRegisterRepository::findById((int) ($cashReceipt['register_id'] ?? 0));

            // K7e: Bon-Druck HTML/PDF (Pflichtfelder + QR-Platz)
            $cashBonDownload = strtolower(trim((string) ($_GET['download'] ?? '')));
            if (in_array($cashBonDownload, ['pdf', 'html'], true)) {
                try {
                    if ($cashBonDownload === 'html') {
                        $html = CashReceiptPrintService::renderHtml(
                            $cashReceipt,
                            $cashReceiptLines,
                            $cashReceiptPayments,
                            is_array($cashReceiptRegister) ? $cashReceiptRegister : null
                        );
                        $name = CashReceiptPrintService::filename($cashReceipt, 'html');
                        header('Content-Type: text/html; charset=UTF-8');
                        header('Content-Disposition: inline; filename="' . rawurlencode($name) . '"');
                        echo $html;
                        exit;
                    }
                    $pdf = CashReceiptPdfService::renderPdf(
                        $cashReceipt,
                        $cashReceiptLines,
                        $cashReceiptPayments,
                        is_array($cashReceiptRegister) ? $cashReceiptRegister : null
                    );
                    $name = CashReceiptPrintService::filename($cashReceipt, 'pdf');
                    header('Content-Type: application/pdf');
                    header('Content-Disposition: inline; filename="' . rawurlencode($name) . '"');
                    header('Content-Length: ' . (string) strlen($pdf));
                    echo $pdf;
                    exit;
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    header('Location: /app?page=registerkasse-bon&id=' . $cashReceiptId, true, 302);
                    exit;
                }
            }

            $cashReceiptEditLine = null;
            $editLineId = max(0, (int) ($_GET['line_id'] ?? 0));
            if ($editLineId > 0 && ($cashReceipt['status'] ?? '') === 'draft') {
                $maybeLine = CashReceiptRepository::findLineById($editLineId);
                if ($maybeLine !== null && (int) ($maybeLine['receipt_id'] ?? 0) === $cashReceiptId) {
                    $cashReceiptEditLine = $maybeLine;
                }
            }
            $cashTseOutages = [];
            $bonRegId = (int) ($cashReceipt['register_id'] ?? 0);
            if ($bonRegId > 0 && CashTseOutageService::isOutageActive($bonRegId)) {
                foreach (CashTseOutageService::listActiveOutages() as $outageRow) {
                    if ((int) ($outageRow['register_id'] ?? 0) === $bonRegId) {
                        $cashTseOutages[] = $outageRow;
                        break;
                    }
                }
            }
            $cashReceiptStorno = CashReceiptRepository::findStornoOf($cashReceiptId);
            $cashReceiptHasStorno = $cashReceiptStorno !== null;
            $cashReceiptStornoId = $cashReceiptHasStorno ? (int) ($cashReceiptStorno['id'] ?? 0) : 0;
            $contentTemplate = 'modules/registerkasse-bon';
            $title = CashRegisterUiText::shown('Bon');
            $currentPage = 'registerkasse-bons';
        } elseif ($page === 'registerkasse-tse' && MenuRegistry::canAccess($user, 'registerkasse-tse')) {
            $cashTseRows = Database::isConfigured() ? CashTseAssignmentRepository::listWithRegisters() : [];
            $contentTemplate = 'modules/registerkasse-tse';
            $title = CashRegisterUiText::shown('TSE-Zuordnung');
            $currentPage = 'registerkasse-tse';
        } elseif ($page === 'registerkasse-tse-form' && MenuRegistry::canAccess($user, 'registerkasse-tse-form')) {
            $cashTseRegisterId = max(0, (int) ($_GET['register_id'] ?? 0));
            $cashTseRegister = null;
            if ($cashTseRegisterId > 0 && Database::isConfigured()) {
                $cashTseRegister = CashRegisterRepository::findById($cashTseRegisterId);
            }
            if ($cashTseRegister === null) {
                Flash::set('error', CashRegisterUiText::message('Kasse nicht gefunden.'));
                header('Location: /app?page=registerkasse-tse', true, 302);
                exit;
            }
            $existingTse = Database::isConfigured()
                ? CashTseAssignmentRepository::findByRegisterId($cashTseRegisterId)
                : null;
            $cashTseForm = $existingTse ?? [
                'provider' => 'mock',
                'environment' => 'test',
                'tss_id' => '',
                'client_id' => '',
                'notes' => '',
                'is_active' => 1,
            ];
            $contentTemplate = 'modules/registerkasse-tse-form';
            $title = CashRegisterUiText::shown('TSE zuordnen');
            $currentPage = 'registerkasse-tse';
        } elseif ($page === 'registerkasse-meldung' && MenuRegistry::canAccess($user, 'registerkasse-meldung')) {
            $cashErsLocationId = max(0, (int) ($_GET['location_id'] ?? 0));
            $cashLocationOptions = Database::isConfigured()
                ? CashLocationRepository::listAll(false)
                : [];
            $cashErsTaxpayer = Database::isConfigured()
                ? CashErsTaxpayerRepository::get()
                : ['tax_number' => '', 'tax_office_number' => '', 'notes' => ''];
            $cashErsRows = Database::isConfigured()
                ? CashErsClientRepository::listWithRegisters(
                    $cashErsLocationId > 0 ? $cashErsLocationId : null
                )
                : [];
            $contentTemplate = 'modules/registerkasse-meldung';
            $title = CashRegisterUiText::shown('Kassenmeldung');
            $currentPage = 'registerkasse-meldung';
        } elseif ($page === 'registerkasse-meldung-form' && MenuRegistry::canAccess($user, 'registerkasse-meldung-form')) {
            $cashErsRegisterId = max(0, (int) ($_GET['register_id'] ?? 0));
            $cashErsRegister = $cashErsRegisterId > 0 && Database::isConfigured()
                ? CashRegisterRepository::findById($cashErsRegisterId)
                : null;
            if ($cashErsRegister === null) {
                Flash::set('error', CashRegisterUiText::message('Kasse nicht gefunden.'));
                header('Location: /app?page=registerkasse-meldung', true, 302);
                exit;
            }
            $cashErsForm = CashErsClientRepository::formDefaults($cashErsRegisterId);
            $contentTemplate = 'modules/registerkasse-meldung-form';
            $title = CashRegisterUiText::shown('Meldefelder Kasse');
            $currentPage = 'registerkasse-meldung';
        } elseif (
            $page === 'registerkasse-bons'
            || $page === 'registerkasse-bon'
            || $page === 'registerkasse-filialen'
            || $page === 'registerkasse-filiale-form'
            || $page === 'registerkasse-kassen'
            || $page === 'registerkasse-kasse-form'
            || $page === 'registerkasse-sitzung-oeffnen'
            || $page === 'registerkasse-sitzung-schliessen'
            || $page === 'registerkasse-tagesabschluss'
            || $page === 'registerkasse-tse'
            || $page === 'registerkasse-tse-form'
            || $page === 'registerkasse-meldung'
            || $page === 'registerkasse-meldung-form'
        ) {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'vorankuendigung') {
            $noticeVisible = [];
            foreach ($noticeEntries as $noticeEntry) {
                $noticeHref = trim((string) ($noticeEntry['ziel_href'] ?? ''));
                $noticeZielText = trim((string) ($noticeEntry['ziel_text'] ?? ''));
                $noticeEntry['ziel_sichtbar'] = $noticeHref !== ''
                    && $noticeZielText !== ''
                    && InstallAuthGate::noticeHrefAllowed($noticeHref, $user);
                $noticeVisible[] = $noticeEntry;
            }
            $noticeEntries = $noticeVisible;
            $noticeSavesAck = !(class_exists('SupportSession') && SupportSession::isActive());
            $contentTemplate = 'modules/vorankuendigung';
            $title = UiLocale::text('crm.notice.title', 'Vorankündigung');
            $currentPage = 'vorankuendigung';
        } elseif ($page === 'hilfe') {
            if (!MenuRegistry::canAccess($user, 'hilfe')) {
                header('Location: /app', true, 302);
                exit;
            }
            $hilfeSearch = trim((string) ($_GET['q'] ?? ''));
            $hilfeEntryId = trim((string) ($_GET['eintrag'] ?? ''));
            $hilfeCatalogEmpty = HelpCatalog::all() === [];
            $hilfeEntries = HelpCatalog::search($hilfeSearch);
            $hilfeEntry = null;
            $hilfeCareAllowed = false;
            $hilfeFromMask = false;
            if ($hilfeEntryId !== '') {
                $hilfeEntry = HelpCatalog::find($hilfeEntryId);
                if (is_array($hilfeEntry)) {
                    $hilfeCareAllowed = HelpCatalog::careHrefAllowed((string) ($hilfeEntry['pflegeort_href'] ?? ''), $user);
                    $hilfeFromMask = trim((string) ($_GET['von'] ?? '')) === 'maske';
                }
                $contentTemplate = 'modules/hilfe-detail';
            } else {
                $contentTemplate = 'modules/hilfe';
            }
            $title = 'Hilfe';
            $currentPage = 'hilfe';
        } elseif ($page === 'einstellungen') {
            if (!MenuRegistry::canAccess($user, 'einstellungen')) {
                header('Location: /app', true, 302);
                exit;
            }
            $contentTemplate = 'modules/einstellungen';
            $title = 'Einstellungen';
            $currentPage = 'einstellungen';
        } elseif ($page === 'sicherheitsprotokoll') {
            if (!RoleResolver::isAdmin($user)) {
                header('Location: /app', true, 302);
                exit;
            }
            $auditListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $auditListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $auditEntriesPaged = AuditLog::paginate($auditListPage, $auditListPerPage);
            $auditEntries = $auditEntriesPaged['items'];
            $contentTemplate = 'modules/sicherheitsprotokoll';
            $title = 'Sicherheitsprotokoll';
            $currentPage = 'einstellungen';
        } elseif ($page === 'kontakte' && MenuRegistry::canAccess($user, 'kontakte')) {
            $contactId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
            $contactSearch = trim((string) ($_GET['s'] ?? ''));
            $contactPage = max(1, (int) ($_GET['paged'] ?? 1));
            $contactPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $contactRoleFilter = strtolower(trim((string) ($_GET['role'] ?? '')));
            if (!in_array($contactRoleFilter, ['mitarbeiter', 'kunde', 'lieferant'], true)) {
                $contactRoleFilter = '';
            }
            $contactSort = TableSort::normalizeColumn(
                isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                array_keys(ContactRepository::LIST_SORT_COLUMNS)
            );
            $contactSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
            $allowedContactRoles = ContactAccessResolver::allowedContactRoleOptions($user);
            $canDeleteContact = false;
            $contact = null;

            if ($action === 'new') {
                if (!ContactAccessResolver::canEditContact($user)) {
                    header('Location: ' . RoleResolver::homePath($user), true, 302);
                    exit;
                }
                $contentTemplate = 'modules/kontakte-form';
                $title = UiLocale::text('crm.contacts.new', 'Neuer Kontakt');
                $currentPage = 'kontakte';
                $form = ContactRepository::emptyForm();
                $kontakteReturnTo = trim((string) ($_GET['return_to'] ?? ''));
                if ($kontakteReturnTo !== '' && (!str_starts_with($kontakteReturnTo, '/app?') || str_contains($kontakteReturnTo, '//'))) {
                    $kontakteReturnTo = '';
                }
                $kontakteSupplierNumberPreview = '';
                if ($kontakteReturnTo !== '' && str_contains($kontakteReturnTo, 'buchhaltung-beleg-form')) {
                    try {
                        $kontakteSupplierNumberPreview = NumberRangeSettings::preview('supplier');
                    } catch (Throwable) {
                        $kontakteSupplierNumberPreview = '';
                    }
                }
                $formError = null;
                $bankAccounts = ContactRepository::defaultBankAccounts();
                $employeeData = EmployeeData::empty();
                $employeeFiles = ContactFileStorage::emptyFiles();
                $showEmployeeFields = ContactAccessResolver::canEditContact($user);
                $linkFormContext = ContactCompanyLinkRepository::formContext(null, []);
                extract($linkFormContext);
                $payrollWageTypeOptions = PayrollWageTypeRepository::all(true);
                $payrollWageAssignments = PayrollEmployeeWageAssignmentRepository::formRows([]);
            } elseif ($action === 'edit' && $contactId > 0) {
                if (!RoleResolver::canEdit($user)) {
                    header('Location: /app?page=kontakte&id=' . $contactId, true, 302);
                    exit;
                }
                $contact = ContactRepository::findById($contactId);
                if (ContactRepository::consumeRetentionPurged()) {
                    Flash::set(
                        'success',
                        UiLocale::text('crm.contacts.flash.retention_purged', 'Mitarbeiterdaten wurden nach Ablauf der 10-jährigen Aufbewahrungsfrist entfernt. Rolle ist jetzt Kunde.')
                    );
                }
                if (!$contact || !ContactAccessResolver::canViewContact($user, $contact)) {
                    Flash::set('error', $contact ? UiLocale::text('crm.contacts.flash.no_contact_right', 'Keine Berechtigung für diesen Kontakt.') : UiLocale::text('crm.contacts.flash.no_contact', 'Kontakt nicht gefunden.'));
                    header('Location: /app?page=kontakte', true, 302);
                    exit;
                }
                if (!ContactAccessResolver::canEditContact($user, $contact)) {
                    header('Location: /app?page=kontakte&id=' . $contactId, true, 302);
                    exit;
                }
                $contentTemplate = 'modules/kontakte-form';
                $title = UiLocale::text('crm.contacts.edit', 'Kontakt bearbeiten');
                $currentPage = 'kontakte';
                $form = ContactRepository::toForm($contact);
                $formError = null;
                $kontakteReturnTo = trim((string) ($_GET['return_to'] ?? ''));
                if ($kontakteReturnTo !== '' && (!str_starts_with($kontakteReturnTo, '/app?') || str_contains($kontakteReturnTo, '//'))) {
                    $kontakteReturnTo = '';
                }
                $bankAccounts = $contact->bankAccounts !== [] ? $contact->bankAccounts : ContactRepository::defaultBankAccounts();
                $employeeData = $contact->employeeData;
                $employeeFiles = $contact->employeeFiles;
                $showEmployeeFields = ContactAccessResolver::canViewEmployeeHrData($user, $contact);
                $canDeleteContact = ContactAccessResolver::canDeleteContact($user, $contact);
                $linkFormContext = ContactCompanyLinkRepository::formContext($contact, []);
                extract($linkFormContext);
                $payrollWageTypeOptions = PayrollWageTypeRepository::all(false);
                $payrollWageAssignments = PayrollEmployeeWageAssignmentRepository::formRows(
                    PayrollEmployeeWageAssignmentRepository::forContact($contactId)
                );
                $contactSignatures = UserSignatureStore::listForContact($contactId);
                $signatureOwnerUserId = DepartmentRepository::resolveUserIdForContact($contactId);
                $canUploadContactSignature = $signatureOwnerUserId > 0
                    && ContactAccessResolver::canEditContact($user, $contact);
                $signatureOwnerMissing = $signatureOwnerUserId <= 0;
                $contactTeams = TeamRepository::teamsForContact($contactId);
                $staffAccessStatus = StaffAccessInviteService::status($contactId);
                $uidForMb = MailboxMemberResolver::findUserIdForContact($contact);
                $staffAccessHasMailbox = ($uidForMb !== null && MailboxRepository::findPrivateForUser($uidForMb) !== null)
                    || MailboxRepository::findPrivateForContact($contactId) !== null;
                $contactAkte = ContactAkteService::build($user, $contact);
            } elseif ($contactId > 0) {
                $contact = ContactRepository::findById($contactId);
                if (ContactRepository::consumeRetentionPurged()) {
                    Flash::set(
                        'success',
                        UiLocale::text('crm.contacts.flash.retention_purged', 'Mitarbeiterdaten wurden nach Ablauf der 10-jährigen Aufbewahrungsfrist entfernt. Rolle ist jetzt Kunde.')
                    );
                }
                if (!$contact || !ContactAccessResolver::canViewContact($user, $contact)) {
                    Flash::set('error', $contact ? UiLocale::text('crm.contacts.flash.no_contact_right', 'Keine Berechtigung für diesen Kontakt.') : UiLocale::text('crm.contacts.flash.no_contact', 'Kontakt nicht gefunden.'));
                    header('Location: /app?page=kontakte', true, 302);
                    exit;
                }
                // Explizite Ansicht (action=view) nie auf Bearbeiten umleiten —
                // sonst wirkt „Zurück“ / „Anzeigen“ wie ein toter Link.
                if (
                    $action !== 'view'
                    && $canEdit
                    && ContactAccessResolver::canEditContact($user, $contact)
                ) {
                    header('Location: /app?page=kontakte&action=edit&id=' . $contactId, true, 302);
                    exit;
                }
                $contentTemplate = 'modules/kontakte-detail';
                $title = $contact->listLabel();
                $currentPage = 'kontakte';
                $showEmployeeFields = ContactAccessResolver::canViewEmployeeHrData($user, $contact);
                $canDeleteContact = false;
                $companyEmployees = $contact->isCompany()
                    ? ContactCompanyLinkRepository::employeesForCompany($contact->id)
                    : [];
                $employerLink = !$contact->isCompany()
                    ? ContactCompanyLinkRepository::employerForPerson($contact->id)
                    : null;
                $payrollWageAssignments = $showEmployeeFields
                    ? PayrollEmployeeWageAssignmentRepository::forContact($contact->id)
                    : [];
                $payrollCrmDocuments = [];
                if (
                    $showEmployeeFields
                    && PayrollEmployeeAccess::canView($user)
                    && class_exists('PayrollDocumentRepository')
                ) {
                    PayrollDocumentRepository::ensureReady();
                    if (PayrollDocumentRepository::tableReady()) {
                        $payrollCrmDocuments = array_values(array_filter(
                            PayrollDocumentRepository::listForContact($contact->id),
                            static fn (array $d): bool => (string) ($d['kind'] ?? '') === PayrollDocumentRepository::KIND_PAYSLIP
                                && (int) ($d['is_final'] ?? 0) === 1
                        ));
                    }
                }
                $contactSignatures = UserSignatureStore::listForContact($contact->id);
                $contactAkte = ContactAkteService::build($user, $contact);
            } else {
                $contactList = ContactRepository::paginate(
                    $contactSearch,
                    $contactPage,
                    $user,
                    $contactRoleFilter,
                    $contactPerPage,
                    $contactSort,
                    $contactSortDir
                );
                $contactImportErrors = [];
                if (isset($_SESSION['dg_contact_import_errors']) && is_array($_SESSION['dg_contact_import_errors'])) {
                    $contactImportErrors = $_SESSION['dg_contact_import_errors'];
                    unset($_SESSION['dg_contact_import_errors']);
                }
                $sonstigesStaging = ContactImportSonstigesNumbers::getStaging();
                if (is_array($sonstigesStaging)) {
                    $formatGate = ContactImportSonstigesNumbers::ensureFormatRemaps($sonstigesStaging);
                    if (($formatGate['added'] ?? 0) > 0) {
                        ContactImportSonstigesNumbers::storeStaging($formatGate['staging']);
                    }
                }
                $contactImportSonstigesRemaps = ContactImportSonstigesNumbers::remapReviewRows();
                $contactImportSonstigesConflicts = ContactImportSonstigesNumbers::conflictReviewRows();
                $contactImportSonstigesStaffSuspects = ContactImportSonstigesNumbers::staffSuspectReviewRows();
                $contactImportSonstigesSkipped = ContactImportSonstigesNumbers::skippedReviewRows();
                $contactImportSonstigesReady = ContactImportSonstigesNumbers::isReadyToCommit();
                $contactImportSonstigesReadyCount = count(ContactImportSonstigesNumbers::committableProposals());
                $contactImportSonstigesStaging = ContactImportSonstigesNumbers::getStaging();
                $contactImportSoftMatches = ContactImportSoftMatch::reviewRows();
                $contactImportSoftDecided = ContactImportSoftMatch::hasPendingReview()
                    ? []
                    : ContactImportSoftMatch::decidedProposals();
                $contactImportSonstigesIdentities = ContactImportSonstigesNumbers::identityReviewRows();
                $contactImportSonstigesSummary = null;
                if (is_array($contactImportSonstigesStaging)) {
                    $proposalCount = 0;
                    foreach ($contactImportSonstigesStaging['proposals'] ?? [] as $p) {
                        if (is_array($p) && empty($p['skipped'])) {
                            $proposalCount++;
                        }
                    }
                    $contactImportSonstigesSummary = [
                        'proposals' => $proposalCount,
                        'remaps' => count($contactImportSonstigesRemaps),
                        'conflicts' => count($contactImportSonstigesConflicts),
                        'staff' => count($contactImportSonstigesStaffSuspects),
                    ];
                }
                $contentTemplate = 'modules/kontakte';
                $title = 'Kontakte';
                $currentPage = 'kontakte';
            }
        } elseif (
            (
                $page === 'website-seiten'
                || $page === 'website-seite-form'
                || $page === 'website-recht'
                || $page === 'website-formulare'
                || $page === 'website-formular-form'
                || $page === 'website-formular-inbox'
                || $page === 'website-statistik'
                || $page === 'website-menu'
                || $page === 'website-chrome'
                || $page === 'website-design'
            )
            && MenuRegistry::canAccess($user, $page)
        ) {
            if ($page === 'website-seiten') {
                if (Database::isConfigured()) {
                    WebsiteFormRepository::ensureTables();
                    try {
                        TimeKioskService::ensureDraftWebsitePage((int) ($user->id ?? 0));
                    } catch (Throwable) {
                    }
                    try {
                        RecruitingPublicService::ensureDraftWebsitePage((int) ($user->id ?? 0));
                    } catch (Throwable) {
                    }
                    $migratedPages = WebsiteFormRepository::migrateLegacyContactBlocksInPages($user->id);
                    if ($migratedPages > 0) {
                        Flash::set('success', WebsiteUiText::message($migratedPages . ' Seite(n): klassische Kontaktblöcke → Formulare umgestellt.'));
                        header('Location: /app?page=website-seiten', true, 302);
                        exit;
                    }
                }
                $websiteListPage = ListPagination::parsePage($_GET['paged'] ?? null);
                $websiteListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
                $websitePagesAll = WebsitePageRepository::list();
                $websiteSort = TableSort::normalizeColumn(
                    isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                    ['title', 'slug', 'status']
                );
                $websiteSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
                if ($websiteSort !== '') {
                    $websitePagesAll = (new TableSort(
                        ['title', 'slug', 'status'],
                        '/app?page=website-seiten',
                        $websiteSort,
                        $websiteSortDir
                    ))->sortRows($websitePagesAll, [
                        'title' => 'string',
                        'slug' => 'string',
                        'status' => 'string',
                    ]);
                }
                $websitePagePaged = ListPagination::paginateArray(
                    $websitePagesAll,
                    $websiteListPage,
                    $websiteListPerPage
                );
                $websitePageList = $websitePagePaged['items'];
                $websiteMaintenance = WebsiteMaintenanceSettings::config();
                $contentTemplate = 'modules/website-seiten';
                $title = WebsiteUiText::shown('Seiten');
                $currentPage = 'website-seiten';
            } elseif ($page === 'website-recht') {
                $legalSlug = LegalProductSettings::sanitizeSlug((string) ($_GET['slug'] ?? ''));
                $legalProductKey = LegalProductSettings::sanitizeProductKey((string) ($_GET['product'] ?? LegalProductSettings::DEFAULT_PRODUCT_KEY));
                if (!LegalProductSettings::isLegalSlug($legalSlug)) {
                    Flash::set('error', WebsiteUiText::message('Unbekannte Rechtstext-Seite.'));
                    header('Location: ' . SettingsRegistry::tabUrl('agb'), true, 302);
                    exit;
                }
                WebsiteLegalVariantRepository::ensureDefaultsForPage($legalSlug);
                WebsiteLegalVariantRepository::ensureVariant(
                    $legalSlug,
                    $legalProductKey,
                    $legalProductKey === LegalProductSettings::DEFAULT_PRODUCT_KEY
                        ? 'Allgemein'
                        : ucfirst(str_replace('-', ' ', $legalProductKey))
                );
                $variant = WebsiteLegalVariantRepository::find($legalSlug, $legalProductKey);
                $legalPageTitle = LegalProductSettings::LEGAL_PAGES[$legalSlug] ?? $legalSlug;
                $legalProductLabel = 'Allgemein';
                foreach (LegalProductSettings::allProductTabs() as $tab) {
                    if ($tab['key'] === $legalProductKey) {
                        $legalProductLabel = $tab['label'];
                        break;
                    }
                }
                $legalHtml = $variant !== null
                    ? WebsiteLegalVariantRepository::extractHtmlFromLayout($variant['layout'])
                    : '';
                $legalStatus = $variant['status'] ?? WebsitePageRepository::STATUS_DRAFT;
                $canEdit = RoleResolver::isAdmin($user) || MenuRegistry::canAccessWebsite($user);
                $contentTemplate = 'modules/website-recht-variant';
                $title = $legalPageTitle;
                $currentPage = 'website-recht';
            } elseif ($page === 'website-seite-form') {
                if (empty($formError)) {
                    $websitePageId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
                    if ($action === 'edit' && $websitePageId > 0) {
                        $pageRow = WebsitePageRepository::findById($websitePageId);
                        if ($pageRow === null) {
                            Flash::set('error', WebsiteUiText::message('Seite nicht gefunden.'));
                            header('Location: /app?page=website-seiten', true, 302);
                            exit;
                        }
                        $form = $pageRow;
                        $websiteFormOptions = WebsiteFormRepository::listPublishedOptions();
                        $contentTemplate = 'modules/website-seite-form';
                        $title = WebsiteUiText::shown('Seite bearbeiten');
                        $currentPage = 'website-seite-form';
                    } elseif ($action === 'new') {
                        $websitePageId = null;
                        $form = WebsitePageRepository::emptyForm();
                        $websiteFormOptions = WebsiteFormRepository::listPublishedOptions();
                        $contentTemplate = 'modules/website-seite-form';
                        $title = WebsiteUiText::shown('Neue Seite');
                        $currentPage = 'website-seite-form';
                    } else {
                        header('Location: /app?page=website-seiten', true, 302);
                        exit;
                    }
                }
            } elseif ($page === 'website-formulare') {
                if (Database::isConfigured()) {
                    WebsiteFormRepository::ensureTables();
                    $migratedPages = WebsiteFormRepository::migrateLegacyContactBlocksInPages($user->id);
                    if ($migratedPages > 0) {
                        Flash::set('success', WebsiteUiText::message($migratedPages . ' Seite(n): klassische Kontaktblöcke → Formulare umgestellt.'));
                        header('Location: /app?page=website-formulare', true, 302);
                        exit;
                    }
                }
                $websiteFormListPage = ListPagination::parsePage($_GET['paged'] ?? null);
                $websiteFormListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
                $websiteFormPaged = ListPagination::paginateArray(WebsiteFormRepository::list(), $websiteFormListPage, $websiteFormListPerPage);
                $websiteFormList = $websiteFormPaged['items'];
                $contentTemplate = 'modules/website-formulare';
                $title = WebsiteUiText::shown('Formulare');
                $currentPage = 'website-formulare';
            } elseif ($page === 'website-formular-form') {
                if (empty($formError)) {
                    $websiteFormId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
                    if ($action === 'edit' && $websiteFormId > 0) {
                        $formRow = WebsiteFormRepository::findById($websiteFormId);
                        if ($formRow === null) {
                            Flash::set('error', WebsiteUiText::message('Formular nicht gefunden.'));
                            header('Location: /app?page=website-formulare', true, 302);
                            exit;
                        }
                        $form = $formRow;
                        $contentTemplate = 'modules/website-formular-form';
                        $title = WebsiteUiText::shown('Formular bearbeiten');
                        $currentPage = 'website-formular-form';
                    } elseif ($action === 'new') {
                        $websiteFormId = null;
                        $form = WebsiteFormRepository::emptyForm();
                        $contentTemplate = 'modules/website-formular-form';
                        $title = WebsiteUiText::shown('Neues Formular');
                        $currentPage = 'website-formular-form';
                    } else {
                        header('Location: /app?page=website-formulare', true, 302);
                        exit;
                    }
                }
            } elseif ($page === 'website-formular-inbox') {
                $websiteFormId = (int) ($_GET['id'] ?? 0);
                $websiteForm = WebsiteFormRepository::findById($websiteFormId);
                if ($websiteForm === null) {
                    Flash::set('error', WebsiteUiText::message('Formular nicht gefunden.'));
                    header('Location: /app?page=website-formulare', true, 302);
                    exit;
                }
                if ($action === 'download') {
                    $subId = (int) ($_GET['submission'] ?? 0);
                    $fileName = basename((string) ($_GET['file'] ?? ''));
                    $sub = WebsiteFormSubmissionRepository::find($subId);
                    if ($sub === null || (int) $sub['form_id'] !== $websiteFormId || $fileName === '') {
                        http_response_code(404);
                        echo 'Datei nicht gefunden.';
                        exit;
                    }
                    $rel = $websiteFormId . '/' . $subId . '/' . $fileName;
                    $abs = WebsiteFormFileStorage::absolutePath($rel);
                    $meta = null;
                    foreach ((array) ($sub['files'] ?? []) as $f) {
                        if (is_array($f) && (string) ($f['stored_name'] ?? '') === $fileName) {
                            $meta = $f;
                            break;
                        }
                    }
                    if ($abs === null || $meta === null) {
                        http_response_code(404);
                        echo 'Datei nicht gefunden.';
                        exit;
                    }
                    header('Content-Type: ' . (string) ($meta['mime'] ?? 'application/octet-stream'));
                    header('Content-Disposition: attachment; filename="' . str_replace('"', '', (string) ($meta['original_name'] ?? $fileName)) . '"');
                    header('Content-Length: ' . (string) filesize($abs));
                    readfile($abs);
                    exit;
                }
                $submissionId = (int) ($_GET['submission'] ?? 0);
                $websiteFormSubmission = null;
                if ($submissionId > 0) {
                    $websiteFormSubmission = WebsiteFormSubmissionRepository::find($submissionId);
                    if ($websiteFormSubmission !== null && (int) $websiteFormSubmission['form_id'] === $websiteFormId) {
                        WebsiteFormSubmissionRepository::markRead($submissionId, true);
                    } else {
                        $websiteFormSubmission = null;
                    }
                }
                $inboxListPage = ListPagination::parsePage($_GET['paged'] ?? null);
                $inboxListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
                $websiteFormSubmissionsPaged = WebsiteFormSubmissionRepository::paginateForForm(
                    $websiteFormId,
                    $inboxListPage,
                    $inboxListPerPage
                );
                $websiteFormSubmissions = $websiteFormSubmissionsPaged['items'];
                $contentTemplate = 'modules/website-formular-inbox';
                $title = WebsiteUiText::shown('Formulareingänge');
                $currentPage = 'website-formular-inbox';
            } elseif ($page === 'website-statistik') {
                $websiteStatsDays = (int) ($_GET['days'] ?? 30);
                if (!in_array($websiteStatsDays, [7, 30, 90], true)) {
                    $websiteStatsDays = 30;
                }
                $websiteStatsSummary = ['total' => 0, 'today' => 0, 'days7' => 0, 'days30' => 0];
                $websiteStatsByDay = [];
                $websiteStatsTopPaths = [];
                $websiteStatsTopReferrers = [];
                $websiteAnalyticsLinks = WebsitePageviewTracker::externalDashboardLinks();
                if (Database::isConfigured()) {
                    WebsitePageviewRepository::ensureTables();
                    $websiteStatsSummary = WebsitePageviewRepository::summary();
                    $websiteStatsByDay = WebsitePageviewRepository::viewsByDay($websiteStatsDays);
                    $websiteStatsTopPaths = WebsitePageviewRepository::topPaths($websiteStatsDays);
                    $websiteStatsTopReferrers = WebsitePageviewRepository::topReferrers($websiteStatsDays);
                }
                $contentTemplate = 'modules/website-statistik';
                $title = WebsiteUiText::shown('Statistik');
                $currentPage = 'website-statistik';
            } elseif ($page === 'website-menu') {
                $websiteMenuForm = WebsiteSettings::menu();
                $websiteMenuSuggestions = WebsitePageRepository::unusedInMenu($websiteMenuForm);
                $contentTemplate = 'modules/website-menu';
                $title = WebsiteUiText::shown('Menü');
                $currentPage = 'website-menu';
            } elseif ($page === 'website-chrome') {
                $websiteChromeForm = WebsiteSettings::chrome();
                $contentTemplate = 'modules/website-chrome';
                $title = WebsiteUiText::shown('Kopf & Fuß');
                $currentPage = 'website-chrome';
            } else {
                $websiteDesignForm = WebsiteSettings::design();
                $contentTemplate = 'modules/website-design';
                $title = WebsiteUiText::shown('Design');
                $currentPage = 'website-design';
            }
        } elseif ($page === 'website-seiten' || $page === 'website-seite-form' || $page === 'website-formulare' || $page === 'website-formular-form' || $page === 'website-formular-inbox' || $page === 'website-statistik' || $page === 'website-menu' || $page === 'website-chrome' || $page === 'website-design') {
            header('Location: /app', true, 302);
            exit;
        } elseif ($page === 'kichel-protokoll' && MenuRegistry::canAccess($user, 'kichel-protokoll')) {
            $kichelQualityFilter = trim((string) ($_GET['quality'] ?? 'all'));
            if (!in_array($kichelQualityFilter, ['all', 'bad', 'queued', 'done', 'open'], true)) {
                $kichelQualityFilter = 'all';
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && Csrf::verify($_POST['_csrf'] ?? null) && RoleResolver::isAdmin($user)) {
                $qualityId = (int) ($_POST['kichel_quality_id'] ?? 0);
                $qualityAction = trim((string) ($_POST['kichel_quality_action'] ?? ''));
                $qualityInput = [
                    'title' => (string) ($_POST['title'] ?? ''),
                    'keywords' => (string) ($_POST['keywords'] ?? ''),
                    'answer' => (string) ($_POST['answer'] ?? ''),
                    'href' => (string) ($_POST['href'] ?? ''),
                ];
                $qualityResult = match ($qualityAction) {
                    'apply' => KichelQualityService::applyToKnowledge($qualityId, $user->id, $qualityInput),
                    'bad', 'queued', 'done' => KichelQualityService::mark($qualityId, $qualityAction, $user->id, $qualityInput),
                    default => ['ok' => false, 'message' => 'Unbekannte Aktion.'],
                };
                Flash::set($qualityResult['ok'] ? 'success' : 'error', KichelUiText::message((string) $qualityResult['message']));
                $redir = '/app?page=kichel-protokoll';
                if ($kichelQualityFilter !== 'all') {
                    $redir .= '&quality=' . rawurlencode($kichelQualityFilter);
                }
                if ($qualityId > 0) {
                    $redir .= '&edit=' . $qualityId;
                }
                header('Location: ' . $redir, true, 302);
                exit;
            }
            $kichelListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $kichelListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $kichelLogPaged = KichelProtocolRepository::paginate(
                $kichelListPage,
                $kichelListPerPage,
                10000,
                $kichelQualityFilter === 'all' ? null : $kichelQualityFilter
            );
            $kichelLogRows = $kichelLogPaged['items'];
            $kichelEditId = (int) ($_GET['edit'] ?? 0);
            $kichelEditRow = $kichelEditId > 0 ? KichelProtocolRepository::find($kichelEditId) : null;
            $contentTemplate = 'modules/kichel-protokoll';
            $title = KichelUiText::shown('Kichel-Protokoll');
            $currentPage = 'kichel-protokoll';
        } elseif ($page === 'superkihel' && RoleResolver::isStaff($user)) {
            $contentTemplate = 'modules/superkihel';
            $title = KichelUiText::shown('Super-Kichel');
            $currentPage = 'superkihel';
        } elseif ($page === 'support-freigabe' && MenuRegistry::canAccess($user, 'support-freigabe')) {
            $supportGrant = SupportAccessService::activeGrant();
            $contentTemplate = 'modules/support-freigabe';
            $title = KdvUiText::shown('Support-Freigabe');
            $currentPage = 'support-freigabe';
        } elseif ($page === 'support-zuschauen' && MenuRegistry::canAccess($user, 'support-zuschauen')) {
            $supportGrant = SupportSession::grant();
            $contentTemplate = 'modules/support-zuschauen';
            $title = KdvUiText::shown('Bildschirm zuschauen');
            $currentPage = 'support-zuschauen';
        } elseif ($page === 'kdv-dashboard' && MenuRegistry::canAccessKdv($user)) {
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && Csrf::verify($_POST['_csrf'] ?? null)) {
                if (isset($_POST['kdv_generate_api_key'])) {
                    KdvProvisionApi::generateApiKey();
                    Flash::set('success', KdvUiText::message('Neuer API-Schlüssel wurde generiert.'));
                    header('Location: /app?page=kdv-dashboard', true, 302);
                    exit;
                }
                if (isset($_POST['kdv_save_kas'])) {
                    $kasL = trim($_POST['kdv_kas_login'] ?? '');
                    $kasP = trim($_POST['kdv_kas_pass'] ?? '');
                    if ($kasL !== '') {
                        KdvConfig::set('kas_login', $kasL);
                    }
                    if ($kasP !== '') {
                        KdvConfig::set('kas_pass', $kasP);
                    }
                    Flash::set('success', KdvUiText::message('KAS-Zugangsdaten gespeichert.'));
                    header('Location: /app?page=kdv-dashboard', true, 302);
                    exit;
                }
                if (isset($_POST['kdv_save_license_server'])) {
                    $licUrl = trim((string) ($_POST['kdv_license_server_url'] ?? ''));
                    $licToken = trim((string) ($_POST['kdv_license_admin_token'] ?? ''));
                    $supportEmail = trim((string) ($_POST['kdv_support_email'] ?? ''));
                    $shopPublicUrl = trim((string) ($_POST['kdv_shop_public_url'] ?? ''));
                    if ($licUrl !== '') {
                        KdvConfig::set('license_server_url', rtrim($licUrl, '/'));
                    }
                    if ($licToken !== '') {
                        KdvConfig::set('license_admin_token', $licToken);
                    }
                    if ($supportEmail !== '') {
                        KdvConfig::set('support_email', $supportEmail);
                    }
                    if ($shopPublicUrl !== '') {
                        KdvConfig::set('shop_public_url', rtrim($shopPublicUrl, '/'));
                    }
                    Flash::set('success', KdvUiText::message('Lizenzserver-Einstellungen gespeichert.'));
                    header('Location: /app?page=kdv-dashboard', true, 302);
                    exit;
                }
            }
            $customers = KdvCustomerRepository::list();
            $stats = KdvCustomerRepository::stats();
            $contentTemplate = 'modules/kdv-dashboard';
            $title = KdvUiText::shown('KDV – SaaS-Kunden');
            $currentPage = 'kdv-dashboard';
        } elseif ($page === 'kdv-support' && MenuRegistry::canAccessKdv($user)) {
            $kdvSupportSessions = KdvSupportSessionRepository::listActive();
            $contentTemplate = 'modules/kdv-support';
            $title = KdvUiText::shown('Support-Freigaben');
            $currentPage = 'kdv-support';
        } elseif ($page === 'kdv-rumpf-wj' && MenuRegistry::canAccessKdv($user)) {
            $rumpfOrgId = (int) ($_GET['org_id'] ?? $_POST['org_id'] ?? 0);
            if (
                $_SERVER['REQUEST_METHOD'] === 'POST'
                && isset($_POST['mf_share_contacts_save'])
                && Csrf::verify($_POST['_csrf'] ?? null)
                && RoleResolver::canEdit($user)
                && $rumpfOrgId > 0
                && KdvOrgRepository::shareContactsColumnReady()
            ) {
                $orgRow = KdvOrgRepository::findById($rumpfOrgId);
                if ($orgRow !== null) {
                    KdvOrgRepository::save([
                        'name' => (string) ($orgRow['name'] ?? ''),
                        'billing_email' => (string) ($orgRow['billing_email'] ?? ''),
                        'notes' => (string) ($orgRow['notes'] ?? ''),
                        'share_contacts' => !empty($_POST['share_contacts']) ? 1 : 0,
                    ], $rumpfOrgId);
                    Flash::set('success', KdvUiText::message('Shared-Contacts-Kennzeichnung gespeichert.'));
                }
                header('Location: /app?page=kdv-rumpf-wj&org_id=' . $rumpfOrgId, true, 302);
                exit;
            }
            $report = RumpfWjReportService::forOrg($rumpfOrgId);
            $rumpfOrg = $report['org'];
            $rumpfFirms = $report['firms'];
            $rumpfPairs = $report['pairs'];
            $kdvOrgOptions = KdvOrgRepository::options();
            $contentTemplate = 'modules/kdv-rumpf-wj';
            $title = KdvUiText::shown('Rumpf-WJ / Umfirmierung');
            $currentPage = 'kdv-kunden';
        } elseif ($page === 'kdv-umfirmierung' && MenuRegistry::canAccessKdv($user)) {
            $formError = null;
            $fromId = (int) ($_GET['from_id'] ?? $_POST['from_id'] ?? 0);
            $predecessor = $fromId > 0 ? KdvCustomerRepository::findById($fromId) : null;
            if ($predecessor === null) {
                Flash::set('error', KdvUiText::message('Vorgänger-Firma für Umfirmierung nicht gefunden.'));
                header('Location: /app?page=kdv-kunden', true, 302);
                exit;
            }
            $umfirmForm = [
                'stichtag' => (string) ($_POST['stichtag'] ?? ''),
                'company_name' => (string) ($_POST['company_name'] ?? ''),
                'domain' => (string) ($_POST['domain'] ?? ''),
                'company_type' => (string) ($_POST['company_type'] ?? 'GmbH'),
                'gewinnermittlung' => (string) ($_POST['gewinnermittlung'] ?? 'bilanz'),
                'tax_number_note' => (string) ($_POST['tax_number_note'] ?? ''),
                'tariff' => (string) ($_POST['tariff'] ?? ($predecessor['tariff'] ?? 'basic')),
                'db_name' => (string) ($_POST['db_name'] ?? ''),
                'contact_name' => (string) ($_POST['contact_name'] ?? ($predecessor['contact_name'] ?? '')),
                'contact_email' => (string) ($_POST['contact_email'] ?? ($predecessor['contact_email'] ?? '')),
                'contact_phone' => (string) ($_POST['contact_phone'] ?? ($predecessor['contact_phone'] ?? '')),
                'provision_now' => !empty($_POST['provision_now']),
                'kas_login' => (string) ($_POST['kas_login'] ?? ($predecessor['kas_login'] ?? '')),
                'confirm_dns' => !empty($_POST['confirm_dns']),
            ];
            if (
                $_SERVER['REQUEST_METHOD'] === 'POST'
                && isset($_POST['mf_umfirmierung_start'])
                && Csrf::verify($_POST['_csrf'] ?? null)
                && RoleResolver::canEdit($user)
            ) {
                try {
                    $result = UmfirmierungService::start($fromId, $_POST);
                    $flashMsg = 'Umfirmierung angelegt: Nachfolger #' . $result['successor_id']
                        . ' · Vorgänger #' . $result['predecessor_id'] . ' ist Archiv-Slot.';
                    if (!empty($_POST['provision_now'])) {
                        $prov = KdvProvisionGateService::run((int) $result['successor_id'], [
                            'mode' => 'auto',
                            'kas_login' => trim((string) ($_POST['kas_login'] ?? '')),
                            'kas_pass' => (string) ($_POST['kas_pass'] ?? ''),
                            'confirm_dns' => !empty($_POST['confirm_dns']),
                        ]);
                        if ($prov['ok']) {
                            $flashMsg .= ' Provision OK.';
                            if (!empty($prov['result']['install_url'])) {
                                $flashMsg .= ' Install: ' . $prov['result']['install_url'];
                            }
                            Flash::set('success', KdvUiText::message($flashMsg));
                        } else {
                            Flash::set(
                                'warning',
                                KdvUiText::message(
                                    $flashMsg . ' Provision nicht ausgeführt: ' . $prov['message']
                                    . ' — bitte unter CRM bereitstellen nachziehen.'
                                )
                            );
                        }
                    } else {
                        Flash::set('success', KdvUiText::message($flashMsg . ' Bitte Instanz bei Bedarf manuell provisionieren.'));
                    }
                    header('Location: /app?page=kdv-kunden&action=edit&id=' . (int) $result['successor_id'], true, 302);
                    exit;
                } catch (Throwable $e) {
                    $formError = $e->getMessage();
                }
            }
            $umfirmChecklist = UmfirmierungService::checklist();
            $contentTemplate = 'modules/kdv-umfirmierung';
            $title = KdvUiText::shown('Umfirmierung');
            $currentPage = 'kdv-kunden';
        } elseif ($page === 'kdv-kunden' && MenuRegistry::canAccessKdv($user)) {
            $formError = null;

            if ($_SERVER['REQUEST_METHOD'] === 'POST' && Csrf::verify($_POST['_csrf'] ?? null)) {
                $editId = ($action === 'edit' && !empty($_GET['id'])) ? (int) $_GET['id'] : null;
                $licenseAction = trim((string) ($_POST['kdv_license_action'] ?? ''));
                $loginAttemptsAction = trim((string) ($_POST['kdv_login_attempts_action'] ?? ''));
                $provisionAction = trim((string) ($_POST['kdv_provision_action'] ?? ''));

                if ($editId && $provisionAction === 'mark_installed') {
                    try {
                        if (!RoleResolver::canEdit($user)) {
                            throw new RuntimeException(KdvUiText::message('Keine Berechtigung.'));
                        }
                        $mark = KdvProvisionGateService::markCrmInstalled($editId);
                        if (empty($mark['ok'])) {
                            throw new RuntimeException(KdvUiText::message((string) ($mark['message'] ?? 'Status konnte nicht gesetzt werden.')));
                        }
                        Flash::set('success', KdvUiText::message((string) ($mark['message'] ?? 'Status → CRM installiert.')));
                    } catch (Throwable $e) {
                        Flash::set('error', KdvUiText::message($e->getMessage()));
                    }
                    header('Location: /app?page=kdv-kunden&action=edit&id=' . $editId, true, 302);
                    exit;
                }

                if ($editId && $provisionAction === 'dns_check') {
                    try {
                        if (!RoleResolver::canEdit($user)) {
                            throw new RuntimeException(KdvUiText::message('Keine Berechtigung.'));
                        }
                        $dnsCheck = KdvWegBDnsService::checkAndAdvance($editId);
                        if (!empty($dnsCheck['install_ready'])) {
                            Flash::set('success', KdvUiText::message((string) ($dnsCheck['message'] ?? 'DNS OK — Installation freigegeben.')));
                        } else {
                            Flash::set('info', KdvUiText::message((string) ($dnsCheck['message'] ?? 'DNS noch ausstehend.')));
                        }
                    } catch (Throwable $e) {
                        Flash::set('error', KdvUiText::message($e->getMessage()));
                    }
                    header('Location: /app?page=kdv-kunden&action=edit&id=' . $editId . '#kdv-dns-warte', true, 302);
                    exit;
                }

                if ($editId && $licenseAction !== '') {
                    try {
                        if ($licenseAction === 'issue') {
                            $res = KdvLicenseService::issueNew($editId, trim((string) ($_POST['valid_to'] ?? '')) ?: null);
                            if (!$res['ok']) {
                                throw new RuntimeException(KdvUiText::message((string) ($res['error'] ?? 'Lizenzanlage fehlgeschlagen.')));
                            }
                            Flash::set('success', KdvUiText::message('Neuer Lizenzschlüssel: ' . ($res['license_key'] ?? '')));
                        } elseif ($licenseAction === 'assign') {
                            $res = KdvLicenseService::assignExisting($editId, (string) ($_POST['license_key'] ?? ''));
                            if (!$res['ok']) {
                                throw new RuntimeException(KdvUiText::message((string) ($res['error'] ?? 'Zuweisung fehlgeschlagen.')));
                            }
                            Flash::set('success', KdvUiText::message('Lizenzschlüssel zugewiesen.'));
                        } elseif ($licenseAction === 'suspend') {
                            $res = KdvLicenseService::suspend(
                                $editId,
                                (string) ($_POST['block_reason'] ?? 'manual'),
                                trim((string) ($_POST['block_note'] ?? '')) ?: null,
                                !isset($_POST['skip_license_suspend'])
                            );
                            if (!$res['ok']) {
                                throw new RuntimeException(KdvUiText::message((string) ($res['error'] ?? 'Sperre fehlgeschlagen.')));
                            }
                            Flash::set('success', KdvUiText::message('SaaS-Kunde und Lizenz gesperrt.'));
                        } elseif ($licenseAction === 'unsuspend') {
                            $res = KdvLicenseService::unsuspend($editId, !isset($_POST['skip_license_activate']));
                            if (!$res['ok']) {
                                throw new RuntimeException(KdvUiText::message((string) ($res['error'] ?? 'Entsperrung fehlgeschlagen.')));
                            }
                            Flash::set('success', KdvUiText::message('SaaS-Kunde und Lizenz entsperrt.'));
                        } elseif ($licenseAction === 'check') {
                            $res = KdvLicenseService::checkOrRepair($editId);
                            if (!$res['ok']) {
                                throw new RuntimeException(KdvUiText::message((string) ($res['error'] ?? 'Lizenzprüfung fehlgeschlagen.')));
                            }
                            Flash::set('success', KdvUiText::message((string) ($res['message'] ?? 'Lizenz geprüft.')));
                        } else {
                            throw new InvalidArgumentException(KdvUiText::message('Unbekannte Lizenz-Aktion.'));
                        }
                        header('Location: /app?page=kdv-kunden&action=edit&id=' . $editId, true, 302);
                        exit;
                    } catch (Throwable $e) {
                        $formError = $e->getMessage();
                    }
                } elseif ($editId && $loginAttemptsAction === 'clear') {
                    try {
                        $customerForClear = KdvCustomerRepository::findById($editId);
                        if ($customerForClear === null) {
                            throw new RuntimeException(KdvUiText::message('SaaS-Kunde nicht gefunden.'));
                        }
                        $clearRes = KdvInstanceLoginAttemptsClient::clearForCustomer($customerForClear);
                        if (empty($clearRes['ok'])) {
                            throw new RuntimeException(KdvUiText::message((string) ($clearRes['error'] ?? 'Fehlversuche konnten nicht gelöscht werden.')));
                        }
                        $deleted = (int) ($clearRes['deleted'] ?? 0);
                        Flash::set(
                            'success',
                            KdvUiText::message(
                                $deleted > 0
                                    ? ('Fehlversuche gelöscht / IP entsperrt (' . $deleted . ').')
                                    : 'Keine Fehlversuche zum Löschen gefunden.'
                            )
                        );
                        header('Location: /app?page=kdv-kunden&action=edit&id=' . $editId, true, 302);
                        exit;
                    } catch (Throwable $e) {
                        $formError = $e->getMessage();
                    }
                } else {
                    try {
                        KdvCustomerRepository::save($_POST, $editId);
                        Flash::set('success', KdvUiText::message($editId ? 'SaaS-Kunde aktualisiert.' : 'SaaS-Kunde angelegt.'));
                        header('Location: /app?page=kdv-kunden', true, 302);
                        exit;
                    } catch (Throwable $e) {
                        $formError = $e->getMessage();
                    }
                }
            }

            if ($action === 'delete' && !empty($_GET['id']) && Csrf::verify($_GET['_csrf'] ?? null)) {
                KdvCustomerRepository::delete((int) $_GET['id']);
                Flash::set('success', KdvUiText::message('SaaS-Kunde gelöscht.'));
                header('Location: /app?page=kdv-kunden', true, 302);
                exit;
            }

            if ($action === 'new' || $action === 'edit') {
                $customer = ($action === 'edit' && !empty($_GET['id']))
                    ? KdvCustomerRepository::findById((int) $_GET['id'])
                    : null;
                if ($action === 'edit' && $customer === null && empty($formError)) {
                    Flash::set('error', KdvUiText::message('SaaS-Kunde nicht gefunden.'));
                    header('Location: /app?page=kdv-kunden', true, 302);
                    exit;
                }
                if ($formError !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
                    $customer = array_merge(is_array($customer) ? $customer : [], $_POST);
                }
                $kdvOrgOptions = KdvOrgRepository::options();
                $kdvFirmOptions = KdvCustomerRepository::list();
                $kdvCrmContact = null;
                $crmContactId = (int) ($customer['contact_id'] ?? 0);
                if ($crmContactId > 0 && KdvCustomerRepository::contactIdColumnReady()) {
                    $kdvCrmContact = ContactRepository::findById($crmContactId);
                }
                $kdvFieldGapsResult = null;
                $kdvProofGapsResult = null;
                $kdvReachabilityResult = null;
                $kdvCriticalErrorsResult = null;
                $kdvLoginAttemptsResult = null;
                $kdvHostingInvoices = [];
                $kdvCommunication = [
                    'contact_id' => 0,
                    'calls' => [],
                    'mails' => [],
                    'documents' => [],
                ];
                $kdvSupportView = [
                    'url' => KdvSupportViewService::DEFAULT_URL,
                    'source' => 'default',
                ];
                if ($action === 'edit' && is_array($customer) && !empty($customer['id'])) {
                    $kdvFieldGapsResult = KdvInstanceFieldGapsClient::fetchForCustomer($customer);
                    $kdvProofGapsResult = KdvInstanceProofGapsClient::fetchForCustomer($customer);
                    $kdvReachabilityResult = KdvInstanceReachabilityClient::checkForCustomer($customer);
                    $kdvCriticalErrorsResult = KdvInstanceCriticalErrorsClient::fetchForCustomer($customer);
                    $kdvLoginAttemptsResult = KdvInstanceLoginAttemptsClient::fetchForCustomer($customer);
                    $kdvHostingInvoices = KdvHostingInvoiceService::listForCustomer($customer);
                    $kdvCommunication = KdvContactCommunicationService::buildForCustomer($customer, $user);
                    $kdvSupportView = KdvSupportViewService::buildForCustomer($customer);
                }
                $contentTemplate = 'modules/kdv-kunde-form';
                $title = KdvUiText::shown($action === 'edit' ? 'Kundenakte' : 'Neuer SaaS-Kunde');
                $currentPage = 'kdv-kunden';
            } else {
                $kdvListPage = ListPagination::parsePage($_GET['paged'] ?? null);
                $kdvListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
                $kdvSort = TableSort::normalizeColumn(
                    isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                    array_keys(KdvCustomerRepository::LIST_SORT_COLUMNS)
                );
                $kdvSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
                $customersPaged = KdvCustomerRepository::paginate(
                    $kdvListPage,
                    $kdvListPerPage,
                    10000,
                    $kdvSort,
                    $kdvSortDir
                );
                $customers = $customersPaged['items'];
                $contentTemplate = 'modules/kdv-kunden';
                $title = KdvUiText::shown('SaaS-Kunden');
                $currentPage = 'kdv-kunden';
            }
        } elseif ($page === 'kdv-provision' && MenuRegistry::canAccessKdv($user)) {
            $provisionId = (int) ($_GET['id'] ?? 0);
            $customer = KdvCustomerRepository::findById($provisionId);
            $result = null;
            $provisionGateError = null;

            if ($customer === null) {
                Flash::set('error', KdvUiText::message('SaaS-Kunde nicht gefunden.'));
                header('Location: /app?page=kdv-kunden', true, 302);
                exit;
            }

            if ($_SERVER['REQUEST_METHOD'] === 'POST' && Csrf::verify($_POST['_csrf'] ?? null)) {
                if (!RoleResolver::canEdit($user)) {
                    Flash::set('error', HrUiText::message('Keine Berechtigung.'));
                    header('Location: /app?page=kdv-provision&id=' . $provisionId, true, 302);
                    exit;
                }
                $provOpts = [
                    'mode' => ((string) ($customer['firm_relation'] ?? '') === 'nachfolger') ? 'auto' : 'manual',
                    'engine' => strtolower(trim((string) ($_POST['engine'] ?? 'gex'))) === 'kas' ? 'kas' : 'gex',
                    'kas_login' => trim((string) ($_POST['kas_login'] ?? '')),
                    'kas_pass' => (string) ($_POST['kas_pass'] ?? ''),
                    'confirm_dns' => !empty($_POST['confirm_dns']),
                ];
                // NP5: Live-Apply Default; Dry-Run nur mit Checkbox „Nur planen“
                if (!empty($_POST['gex_dry_run'])) {
                    $provOpts['gex_dry_run'] = true;
                }
                if (array_key_exists('gex_tls', $_POST)) {
                    $provOpts['gex_tls'] = !empty($_POST['gex_tls']);
                }
                $prov = KdvProvisionGateService::run($provisionId, $provOpts);
                if ($prov['result'] !== null) {
                    $result = $prov['result'];
                } elseif (!$prov['ok']) {
                    $provisionGateError = $prov['message'];
                }
            }

            $contentTemplate = 'modules/kdv-provision';
            $title = KdvUiText::shown('CRM bereitstellen');
            $currentPage = 'kdv-kunden';
        } elseif ($page === 'bilder' && RoleResolver::isAdmin($user)) {
            MediaRepository::ensureTables();
            $mediaId = trim((string) ($_GET['id'] ?? ''));
            $mediaIsNew = false;

            if ($action === 'new') {
                $mediaIsNew = true;
                $mediaItem = null;
                $contentTemplate = 'modules/bilder-edit';
                $title = 'Bild hochladen';
                $currentPage = 'bilder';
            } elseif ($action === 'preview' && MediaId::isValid($mediaId)) {
                MediaApi::streamForEditor($user, $mediaId);
            } elseif ($action === 'edit' && MediaId::isValid($mediaId)) {
                $mediaItem = MediaRepository::find($mediaId);
                if (!$mediaItem) {
                    Flash::set('error', 'Bild nicht gefunden.');
                    header('Location: /app?page=bilder', true, 302);
                    exit;
                }
                $contentTemplate = 'modules/bilder-edit';
                $title = 'Bild bearbeiten';
                $currentPage = 'bilder';
            } else {
                $mediaPage = max(1, (int) ($_GET['paged'] ?? 1));
                $mediaPerPage = strtolower(trim((string) ($_GET['per_page'] ?? MediaRepository::DEFAULT_PER_PAGE)));
                if (!in_array($mediaPerPage, MediaRepository::PER_PAGE_OPTIONS, true)) {
                    $mediaPerPage = MediaRepository::DEFAULT_PER_PAGE;
                }
                $mediaSort = TableSort::normalizeColumn(
                    isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                    array_keys(MediaRepository::LIST_SORT_COLUMNS)
                );
                $mediaSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
                $mediaList = MediaRepository::paginateWithUsage(
                    $mediaPage,
                    $mediaPerPage,
                    $mediaSort,
                    $mediaSortDir
                );
                $contentTemplate = 'modules/bilder';
                $title = 'Media';
                $currentPage = 'bilder';
            }
        } elseif ($page === 'zeiterfassung-urlaub' && MenuRegistry::canAccess($user, 'zeiterfassung-urlaub')) {
            MigrationRunner::runPending();
            $timeVacYear = max(2000, min(2100, (int) ($_GET['year'] ?? date('Y'))));
            $timeVacCanTeam = TimeClockService::canViewTeam($user);
            $timeVacContactId = ContactRepository::findStaffContactIdForUser($user);
            $timeVacContactLabel = '';
            $timeVacBalance = [
                'days_entitled' => 0.0,
                'days_carried' => 0.0,
                'days_used' => 0.0,
                'days_rest' => 0.0,
            ];
            $timeVacOwnList = [];
            if ($timeVacContactId !== null && $timeVacContactId > 0) {
                $sc = ContactRepository::findById($timeVacContactId);
                $timeVacContactLabel = $sc !== null
                    ? (trim($sc->displayName) !== ''
                        ? trim($sc->displayName)
                        : trim($sc->firstName . ' ' . $sc->lastName))
                    : '';
                $timeVacBalance = TimeVacationEntitlementRepository::balance($timeVacContactId, $timeVacYear);
                $timeVacOwnList = TimeAbsenceRepository::listForContact($timeVacContactId, $timeVacYear);
            }
            $timeVacPending = [];
            foreach (TimeAbsenceRepository::listByStatus('requested', 200) as $pend) {
                if ((string) ($pend['type'] ?? '') !== 'vacation') {
                    continue;
                }
                $pendCid = (int) ($pend['contact_id'] ?? 0);
                if ($pendCid > 0 && AbsenceApprovalService::canDecide($user, $pendCid)) {
                    $timeVacPending[] = $pend;
                }
            }
            $timeVacCanApprove = $timeVacPending !== [];
            $timeVacStaffOptions = ($timeVacCanTeam || $timeVacCanApprove)
                ? TimeMonthReportService::staffOptions()
                : [];
            $timeVacEntContactId = isset($_GET['ent_contact_id']) ? (int) $_GET['ent_contact_id'] : 0;
            $timeVacEntBalance = null;
            if ($timeVacCanTeam && $timeVacEntContactId > 0) {
                $timeVacEntBalance = TimeVacationEntitlementRepository::balance($timeVacEntContactId, $timeVacYear);
            }
            $timeVacPlanningStats = $timeVacCanTeam
                ? VacationPlanningReminderService::statsForYear($timeVacYear)
                : [];
            $timeVacPlanningThreshold = VacationPlanningReminderService::thresholdPercent();
            $timeVacListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $timeVacListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $timeVacOwnForPage = array_values(array_filter(
                $timeVacOwnList,
                static fn (array $r): bool => (string) ($r['type'] ?? '') === 'vacation'
            ));
            $timeVacOwnPaged = ListPagination::paginateArray($timeVacOwnForPage, $timeVacListPage, $timeVacListPerPage);
            $timeVacPendingPaged = ListPagination::paginateArray($timeVacPending, $timeVacListPage, $timeVacListPerPage);
            $contentTemplate = 'modules/zeiterfassung-urlaub';
            $title = HrUiText::shown('Urlaub');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'zeiterfassung-abwesenheit' && MenuRegistry::canAccess($user, 'zeiterfassung-abwesenheit')) {
            MigrationRunner::runPending();
            $attDl = (int) ($_GET['download_attachment'] ?? 0);
            if ($attDl > 0) {
                try {
                    TimeAbsenceEvidenceStorage::sendDownload($user, $attDl);
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    header('Location: /app?page=zeiterfassung-abwesenheit', true, 302);
                    exit;
                }
            }
            $timeAbsCanTeam = TimeClockService::canViewTeam($user);
            $timeAbsYearMonth = TimeMonthReportService::normalizeYearMonth(
                isset($_GET['month']) ? (string) $_GET['month'] : null
            );
            $timeAbsContactId = ContactRepository::findStaffContactIdForUser($user);
            $timeAbsContactLabel = '';
            $timeAbsOwnList = [];
            if ($timeAbsContactId !== null && $timeAbsContactId > 0) {
                $sc = ContactRepository::findById($timeAbsContactId);
                $timeAbsContactLabel = $sc !== null
                    ? (trim($sc->displayName) !== ''
                        ? trim($sc->displayName)
                        : trim($sc->firstName . ' ' . $sc->lastName))
                    : '';
                $timeAbsOwnList = TimeAbsenceRepository::listForContact(
                    $timeAbsContactId,
                    (int) substr($timeAbsYearMonth, 0, 4)
                );
            }
            $timeAbsPending = [];
            foreach (TimeAbsenceRepository::listByStatus('requested', 200) as $pend) {
                if ((string) ($pend['type'] ?? '') === 'vacation') {
                    continue;
                }
                $pendCid = (int) ($pend['contact_id'] ?? 0);
                if ($pendCid > 0 && AbsenceApprovalService::canDecide($user, $pendCid)) {
                    $timeAbsPending[] = $pend;
                }
            }
            $timeAbsCanApprove = $timeAbsPending !== [];
            $timeAbsStaffOptions = ($timeAbsCanTeam || $timeAbsCanApprove)
                ? TimeMonthReportService::staffOptions()
                : [];
            $timeAbsHrCanEdit = $timeAbsCanTeam;
            if (!$timeAbsHrCanEdit) {
                foreach ($timeAbsStaffOptions as $opt) {
                    if (AbsenceApprovalService::canDecide($user, (int) ($opt['id'] ?? 0))) {
                        $timeAbsHrCanEdit = true;
                        break;
                    }
                }
            }
            if ($timeAbsHrCanEdit && $timeAbsStaffOptions === []) {
                $timeAbsStaffOptions = TimeMonthReportService::staffOptions();
            }
            $timeAbsHrFilterContact = (int) ($_GET['hr_contact'] ?? 0);
            $timeAbsHrFilterType = trim((string) ($_GET['hr_type'] ?? ''));
            $timeAbsHrFilterStatus = trim((string) ($_GET['hr_status'] ?? ''));
            $timeAbsHrEditId = (int) ($_GET['edit_id'] ?? 0);
            $timeAbsHrList = [];
            $timeAbsHrEdit = null;
            if ($timeAbsHrCanEdit) {
                $timeAbsHrList = TimeAbsenceRepository::listForHrFilter(
                    $timeAbsYearMonth,
                    $timeAbsHrFilterContact,
                    $timeAbsHrFilterType,
                    $timeAbsHrFilterStatus
                );
                if ($timeAbsHrEditId > 0) {
                    $timeAbsHrEdit = TimeAbsenceRepository::findById($timeAbsHrEditId);
                    if ($timeAbsHrEdit !== null) {
                        $editCid = (int) ($timeAbsHrEdit['contact_id'] ?? 0);
                        if (!AbsenceApprovalService::canDecide($user, $editCid) && !TimeClockService::canViewTeam($user)) {
                            $timeAbsHrEdit = null;
                        }
                    }
                }
            }
            $timeAbsCalendar = null;
            if ($timeAbsCanTeam) {
                $timeAbsCalendar = TimeAbsenceService::monthCalendar($timeAbsYearMonth, $timeAbsStaffOptions);
            }
            $absIdsForAtt = [];
            foreach ($timeAbsOwnList as $row) {
                if (is_array($row)) {
                    $absIdsForAtt[] = (int) ($row['id'] ?? 0);
                }
            }
            foreach ($timeAbsPending as $row) {
                if (is_array($row)) {
                    $absIdsForAtt[] = (int) ($row['id'] ?? 0);
                }
            }
            foreach ($timeAbsHrList as $row) {
                if (is_array($row)) {
                    $absIdsForAtt[] = (int) ($row['id'] ?? 0);
                }
            }
            $timeAbsAttachments = TimeAbsenceEvidenceStorage::mapForAbsences($absIdsForAtt);
            $timeAbsListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $timeAbsListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $timeAbsOwnForPage = array_values(array_filter(
                $timeAbsOwnList,
                static fn (array $r): bool => (string) ($r['type'] ?? '') !== 'vacation'
            ));
            $timeAbsOwnPaged = ListPagination::paginateArray($timeAbsOwnForPage, $timeAbsListPage, $timeAbsListPerPage);
            $timeAbsPendingPaged = ListPagination::paginateArray($timeAbsPending, $timeAbsListPage, $timeAbsListPerPage);
            $timeAbsHrPaged = ListPagination::paginateArray($timeAbsHrList, $timeAbsListPage, $timeAbsListPerPage);
            $contentTemplate = 'modules/zeiterfassung-abwesenheit';
            $title = HrUiText::shown('Abwesenheit');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'zeiterfassung-rueckstellung' && MenuRegistry::canAccess($user, 'zeiterfassung-rueckstellung')) {
            MigrationRunner::runPending();
            $timeProvisionYear = max(2000, min(2100, (int) ($_GET['year'] ?? date('Y'))));
            $timeProvisionPreview = TimeProvisionService::preview($timeProvisionYear);
            $timeProvisionConfig = TimeTrackingSettings::config();
            $timeProvisionCanBook = TimeProvisionService::canBook($user);
            $timeProvisionExistingBatchId = TimeProvisionService::existingBatchId($timeProvisionYear);
            $timeProvisionDraft = null;
            try {
                if ($timeProvisionExistingBatchId === null) {
                    $timeProvisionDraft = TimeProvisionService::bookingDraft($timeProvisionPreview);
                }
            } catch (Throwable) {
                $timeProvisionDraft = null;
            }
            if (trim((string) ($_GET['download'] ?? '')) === 'csv') {
                $csv = TimeProvisionService::toCsv($timeProvisionPreview);
                $fname = sprintf('rueckstellung-urlaub-%d.csv', $timeProvisionYear);
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $fname . '"');
                echo $csv;
                exit;
            }
            $timeProvListPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $timeProvListPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $timeProvisionRows = is_array($timeProvisionPreview['rows'] ?? null) ? $timeProvisionPreview['rows'] : [];
            $timeProvisionRowsPaged = ListPagination::paginateArray($timeProvisionRows, $timeProvListPage, $timeProvListPerPage);
            $timeProvisionPreview['rows'] = $timeProvisionRowsPaged['items'];
            $contentTemplate = 'modules/zeiterfassung-rueckstellung';
            $title = HrUiText::shown('Rückstellungen');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'lohn-lohnarten' && MenuRegistry::canAccess($user, 'lohn-lohnarten')) {
            MigrationRunner::runPending();
            PayrollWageTypeRepository::ensureReady();
            $payrollWageTypes = PayrollWageTypeRepository::all(false);
            $editWageId = (int) ($_GET['edit'] ?? 0);
            $payrollWageTypeEdit = $editWageId > 0 ? PayrollWageTypeRepository::find($editWageId) : null;
            $payrollWageCanEdit = PayrollEmployeeAccess::canEdit($user);
            $contentTemplate = 'modules/lohn-lohnarten';
            $title = HrUiText::shown('Lohnarten');
            $currentPage = 'lohn-lohnarten';
        } elseif ($page === 'lohn-beitragstabellen' && MenuRegistry::canAccess($user, 'lohn-beitragstabellen')) {
            MigrationRunner::runPending();
            PayrollRateTableRepository::ensureReady();
            if (trim((string) ($_GET['download'] ?? '')) === 'example') {
                $csv = PayrollRateTableRepository::exampleImportCsv();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="payroll-rate-example.csv"');
                echo $csv;
                exit;
            }
            $payrollRateSets = PayrollRateTableRepository::all(false);
            $viewRateId = (int) ($_GET['view'] ?? 0);
            $payrollRateSetView = $viewRateId > 0 ? PayrollRateTableRepository::find($viewRateId) : null;
            $payrollRateParams = $payrollRateSetView !== null
                ? PayrollRateTableRepository::paramsForSet($viewRateId)
                : [];
            $payrollRateCanEdit = PayrollEmployeeAccess::canEdit($user);
            $contentTemplate = 'modules/lohn-beitragstabellen';
            $title = HrUiText::shown('Beitragstabellen');
            $currentPage = 'lohn-beitragstabellen';
        } elseif ($page === 'lohn-monatslauf' && MenuRegistry::canAccess($user, 'lohn-monatslauf')) {
            MigrationRunner::runPending();
            PayrollRunRepository::ensureReady();
            $payrollRunMonth = trim((string) ($_GET['month'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}$/', $payrollRunMonth)) {
                $payrollRunMonth = date('Y-m');
            }
            [$py, $pm] = array_map('intval', explode('-', $payrollRunMonth));
            $payrollRuns = PayrollRunRepository::listForPeriod($py, $pm);
            $runViewId = (int) ($_GET['run'] ?? 0);
            $payrollRun = $runViewId > 0 ? PayrollRunRepository::find($runViewId) : null;
            if ($payrollRun !== null
                && ((int) ($payrollRun['period_year'] ?? 0) !== $py
                    || (int) ($payrollRun['period_month'] ?? 0) !== $pm)
            ) {
                // Run aus anderem Monat: Monat anpassen
                $payrollRunMonth = sprintf(
                    '%04d-%02d',
                    (int) $payrollRun['period_year'],
                    (int) $payrollRun['period_month']
                );
                $payrollRuns = PayrollRunRepository::listForPeriod(
                    (int) $payrollRun['period_year'],
                    (int) $payrollRun['period_month']
                );
            }
            $payrollRunEmployees = $payrollRun !== null
                ? PayrollRunRepository::employees((int) $payrollRun['id'])
                : [];
            $payrollRunEvents = $payrollRun !== null
                ? PayrollRunRepository::events((int) $payrollRun['id'])
                : [];
            $payrollRunLinesByContact = [];
            foreach ($payrollRunEmployees as $empRow) {
                $cid = (int) ($empRow['contact_id'] ?? 0);
                if ($cid > 0 && $payrollRun !== null) {
                    $payrollRunLinesByContact[$cid] = PayrollRunRepository::linesForEmployee(
                        (int) $payrollRun['id'],
                        $cid
                    );
                }
            }
            $payrollStaffOptions = PayrollRunRepository::staffContactOptions();
            $payrollRunCanEdit = PayrollRunAccess::canEditRun($user);
            $payrollRunCanApprove = PayrollRunAccess::canApprove($user);
            $payrollRunCanPostFibu = PayrollRunAccess::canPostFibu($user);
            $payrollRunCanExportSepa = PayrollRunAccess::canExportSepa($user);
            $payrollFibuLive = PayrollFibuService::isLive();
            $payrollFibuMeta = null;
            $payrollFibuPreview = null;
            $payrollFibuPreviewError = null;
            $payrollFibuShow = trim((string) ($_GET['fibu'] ?? '')) === '1'
                || ($payrollRun !== null
                    && (string) ($payrollRun['status'] ?? '') === PayrollRunRepository::STATUS_LOCKED);
            if ($payrollRun !== null) {
                PayrollFibuService::ensureReady();
                $payrollFibuMeta = PayrollFibuService::findMetaByRunId((int) $payrollRun['id']);
                if ($payrollFibuShow || $payrollFibuMeta !== null) {
                    try {
                        $st = (string) ($payrollRun['status'] ?? '');
                        if (in_array($st, [
                            PayrollRunRepository::STATUS_APPROVED,
                            PayrollRunRepository::STATUS_LOCKED,
                        ], true)) {
                            $payrollFibuPreview = PayrollFibuService::preview((int) $payrollRun['id']);
                        }
                    } catch (Throwable $e) {
                        $payrollFibuPreviewError = $e->getMessage();
                    }
                }
            }
            $payrollFibuRoleLabels = PayrollFibuService::roleLabels();
            $payrollFibuChecklist = PayrollFibuService::auditorChecklist();

            $payrollSepaLive = PayrollSepaService::isLive();
            $payrollSepaExports = [];
            $payrollSepaPreview = null;
            $payrollSepaPreviewError = null;
            $payrollSepaShow = trim((string) ($_GET['sepa'] ?? '')) === '1'
                || ($payrollRun !== null
                    && (string) ($payrollRun['status'] ?? '') === PayrollRunRepository::STATUS_LOCKED);
            $payrollSepaChecklist = PayrollSepaService::auditorChecklist();
            if ($payrollRun !== null) {
                PayrollSepaService::ensureReady();
                $payrollSepaExports = PayrollSepaService::listExportsForRun((int) $payrollRun['id']);
                $sepaDlId = (int) ($_GET['sepa_dl'] ?? 0);
                if ($sepaDlId > 0 && PayrollRunAccess::canExportSepa($user)) {
                    $sepaMeta = PayrollSepaService::findExport($sepaDlId);
                    if (
                        $sepaMeta !== null
                        && (int) ($sepaMeta['run_id'] ?? 0) === (int) $payrollRun['id']
                    ) {
                        try {
                            $xml = PayrollSepaService::readStoredXml($sepaDlId);
                        } catch (Throwable $e) {
                            Flash::set('error', $e->getMessage());
                            header(
                                'Location: /app?page=lohn-monatslauf&month=' . rawurlencode($payrollRunMonth)
                                . '&run=' . (int) $payrollRun['id'] . '&sepa=1',
                                true,
                                302
                            );
                            exit;
                        }
                        if ($xml === null) {
                            http_response_code(404);
                            exit('SEPA-Datei nicht gefunden.');
                        }
                        $dlName = (string) ($sepaMeta['filename'] ?? ('lohn-sepa-' . $sepaDlId . '.xml'));
                        header('Content-Type: application/xml; charset=UTF-8');
                        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $dlName) . '"');
                        header('Content-Length: ' . (string) strlen($xml));
                        header('X-Content-Type-Options: nosniff');
                        echo $xml;
                        exit;
                    }
                }
                if ($payrollSepaShow || $payrollSepaExports !== []) {
                    try {
                        $st = (string) ($payrollRun['status'] ?? '');
                        if ($st === PayrollRunRepository::STATUS_LOCKED) {
                            $execQ = trim((string) ($_GET['exec_date'] ?? ''));
                            $payrollSepaPreview = PayrollSepaService::preview(
                                (int) $payrollRun['id'],
                                $execQ !== '' ? $execQ : null
                            );
                        }
                    } catch (Throwable $e) {
                        $payrollSepaPreviewError = $e->getMessage();
                    }
                }
            }

            $contentTemplate = 'modules/lohn-monatslauf';
            $title = HrUiText::shown('Monatslauf');
            $currentPage = 'lohn-monatslauf';
        } elseif ($page === 'lohn-lohnkonto' && MenuRegistry::canAccess($user, 'lohn-lohnkonto')) {
            MigrationRunner::runPending();
            PayrollDocumentRepository::ensureReady();
            $lohnkontoYear = (int) ($_GET['year'] ?? date('Y'));
            if ($lohnkontoYear < 2000 || $lohnkontoYear > 2100) {
                $lohnkontoYear = (int) date('Y');
            }
            $lohnkontoContactId = (int) ($_GET['contact_id'] ?? 0);
            $lohnkontoIncludeDrafts = trim((string) ($_GET['drafts'] ?? '')) === '1';
            $lohnkontoStaffOptions = PayrollRunRepository::staffContactOptions();
            $lohnkontoContactLabel = '';
            if ($lohnkontoContactId > 0) {
                $lohnkontoContactLabel = PayrollRunRepository::contactLabel($lohnkontoContactId);
            }

            $dl = trim((string) ($_GET['download'] ?? ''));
            if ($dl === 'pdf') {
                $docId = (int) ($_GET['doc'] ?? 0);
                $doc = $docId > 0 ? PayrollDocumentRepository::find($docId) : null;
                if ($doc === null || (int) ($doc['is_final'] ?? 0) !== 1) {
                    http_response_code(404);
                    exit('PDF nicht gefunden.');
                }
                try {
                    $bin = PayrollDocumentRepository::readBinary($docId);
                } catch (Throwable $e) {
                    http_response_code(500);
                    exit($e->getMessage());
                }
                if ($bin === null) {
                    http_response_code(404);
                    exit('PDF-Datei fehlt.');
                }
                $fname = basename((string) ($doc['storage_path'] ?? ('lohn-' . $docId . '.pdf')));
                $safe = str_replace(['"', "\r", "\n"], '', $fname);
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="' . $safe . '"');
                header('Content-Length: ' . (string) strlen($bin));
                header('X-Content-Type-Options: nosniff');
                echo $bin;
                exit;
            }
            if ($dl === 'csv') {
                if ($lohnkontoContactId < 1) {
                    Flash::set('error', 'Für CSV bitte Mitarbeiter wählen.');
                    header('Location: /app?page=lohn-lohnkonto&year=' . $lohnkontoYear, true, 302);
                    exit;
                }
                $csvRows = PayrollLohnkontoService::rowsForContactYear(
                    $lohnkontoContactId,
                    $lohnkontoYear,
                    $lohnkontoIncludeDrafts
                );
                $csvTotals = PayrollLohnkontoService::yearTotals($csvRows);
                $csv = PayrollLohnkontoService::toCsv(
                    $lohnkontoContactId,
                    $lohnkontoContactLabel !== '' ? $lohnkontoContactLabel : ('#' . $lohnkontoContactId),
                    $lohnkontoYear,
                    $csvRows,
                    $csvTotals
                );
                $csvName = PayrollLohnkontoService::csvFilename($lohnkontoContactId, $lohnkontoYear);
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $csvName . '"');
                echo $csv;
                exit;
            }

            $lohnkontoRows = $lohnkontoContactId > 0
                ? PayrollLohnkontoService::rowsForContactYear(
                    $lohnkontoContactId,
                    $lohnkontoYear,
                    $lohnkontoIncludeDrafts
                )
                : [];
            $lohnkontoTotals = PayrollLohnkontoService::yearTotals($lohnkontoRows);
            $contentTemplate = 'modules/lohn-lohnkonto';
            $title = HrUiText::shown('Lohnkonto');
            $currentPage = 'lohn-lohnkonto';
        } elseif ($page === 'lohn-auswertungen' && MenuRegistry::canAccess($user, 'lohn-auswertungen')) {
            MigrationRunner::runPending();
            PayrollRunRepository::ensureReady();
            PayrollSvPortalService::ensureReady();
            $payrollSvMonth = trim((string) ($_GET['month'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}$/', $payrollSvMonth)) {
                $payrollSvMonth = date('Y-m');
            }
            [$svY, $svM] = array_map('intval', explode('-', $payrollSvMonth));
            $payrollSvRuns = PayrollRunRepository::listForPeriod($svY, $svM);
            $payrollSvRunId = (int) ($_GET['run'] ?? 0);
            $payrollSvRun = $payrollSvRunId > 0 ? PayrollRunRepository::find($payrollSvRunId) : null;
            if ($payrollSvRun === null) {
                foreach ($payrollSvRuns as $cand) {
                    if (
                        (string) ($cand['status'] ?? '') === PayrollRunRepository::STATUS_LOCKED
                        && empty($cand['is_superseded'])
                    ) {
                        $payrollSvRun = $cand;
                        $payrollSvRunId = (int) ($cand['id'] ?? 0);
                        break;
                    }
                }
            }
            $payrollSvTab = trim((string) ($_GET['tab'] ?? 'beitrag'));
            if (!in_array($payrollSvTab, ['beitrag', 'stamm'], true)) {
                $payrollSvTab = 'beitrag';
            }
            $payrollSvBeitrag = null;
            $payrollSvStamm = null;
            $payrollSvError = null;
            $payrollSvExports = [];
            $payrollSvChecklist = PayrollSvPortalService::auditorChecklist();

            if ($payrollSvRun !== null) {
                $payrollSvExports = PayrollSvPortalService::listExportsForRun((int) $payrollSvRun['id']);
                $svDl = (int) ($_GET['sv_dl'] ?? 0);
                if ($svDl > 0) {
                    $svMeta = PayrollSvPortalService::findExport($svDl);
                    if (
                        $svMeta !== null
                        && (int) ($svMeta['run_id'] ?? 0) === (int) $payrollSvRun['id']
                    ) {
                        try {
                            $csvBin = PayrollSvPortalService::readStoredCsv($svDl);
                        } catch (Throwable $e) {
                            Flash::set('error', $e->getMessage());
                            header(
                                'Location: /app?page=lohn-auswertungen&month=' . rawurlencode($payrollSvMonth)
                                . '&run=' . (int) $payrollSvRun['id'],
                                true,
                                302
                            );
                            exit;
                        }
                        if ($csvBin === null) {
                            http_response_code(404);
                            exit('SV-CSV nicht gefunden.');
                        }
                        $dlName = (string) ($svMeta['filename'] ?? ('lohn-sv-' . $svDl . '.csv'));
                        header('Content-Type: text/csv; charset=utf-8');
                        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $dlName) . '"');
                        header('X-Content-Type-Options: nosniff');
                        echo $csvBin;
                        exit;
                    }
                }
                if (trim((string) ($_GET['download'] ?? '')) === 'csv') {
                    $kind = trim((string) ($_GET['kind'] ?? PayrollSvPortalService::KIND_COMBINED));
                    try {
                        $exported = PayrollSvPortalService::exportCsv(
                            (int) $payrollSvRun['id'],
                            $kind,
                            (int) $user->id,
                            'Kontroll-CSV SV-Portal'
                        );
                        header('Content-Type: text/csv; charset=utf-8');
                        header(
                            'Content-Disposition: attachment; filename="'
                            . str_replace('"', '', (string) $exported['filename']) . '"'
                        );
                        header('X-Content-Type-Options: nosniff');
                        echo $exported['csv'];
                        exit;
                    } catch (Throwable $e) {
                        $payrollSvError = $e->getMessage();
                    }
                }
                try {
                    $combined = PayrollSvPortalService::previewCombined((int) $payrollSvRun['id']);
                    $payrollSvBeitrag = $combined['beitrag'];
                    $payrollSvStamm = $combined['stamm'];
                } catch (Throwable $e) {
                    $payrollSvError = $e->getMessage();
                }
            }

            $contentTemplate = 'modules/lohn-auswertungen';
            $title = HrUiText::shown('SV-Portal / Auswertungen');
            $currentPage = 'lohn-auswertungen';
        } elseif ($page === 'lohn-elster' && MenuRegistry::canAccess($user, 'lohn-elster')) {
            MigrationRunner::runPending();
            PayrollRunRepository::ensureReady();
            PayrollElsterService::ensureReady();
            $payrollElsterMonth = trim((string) ($_GET['month'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}$/', $payrollElsterMonth)) {
                $payrollElsterMonth = date('Y-m');
            }
            [$elY, $elM] = array_map('intval', explode('-', $payrollElsterMonth));
            $payrollElsterTab = trim((string) ($_GET['tab'] ?? 'lsta'));
            if (!in_array($payrollElsterTab, ['lsta', 'lstb'], true)) {
                $payrollElsterTab = 'lsta';
            }
            $payrollElsterLsta = null;
            $payrollElsterLstb = null;
            $payrollElsterError = null;
            $payrollElsterChecklist = PayrollElsterService::auditorChecklist();
            $payrollElsterGateChecklist = PayrollElsterService::productionGateChecklist();
            $payrollElsterCanTest = PayrollRunAccess::canSubmitLstaTest($user);
            $payrollElsterLstaLive = PayrollElsterService::isLstaLiveFlag();
            $payrollElsterServerOk = class_exists('ElsterSettings') && ElsterSettings::serverSupportsEric();
            $payrollElsterEricReady = PayrollElsterService::canAttemptEricTest();
            $payrollElsterSubmissions = PayrollElsterService::listRecentSubmissions(30);

            if (trim((string) ($_GET['download'] ?? '')) === 'csv') {
                try {
                    if ($payrollElsterTab === 'lstb') {
                        $prev = PayrollElsterService::previewLstb($elY);
                        $csv = PayrollElsterService::toCsvLstb($prev);
                        $fname = sprintf('lohn-lstb-%04d.csv', $elY);
                    } else {
                        $prev = PayrollElsterService::previewLsta($elY, $elM);
                        $csv = PayrollElsterService::toCsvLsta($prev);
                        $fname = sprintf('lohn-lsta-%04d-%02d.csv', $elY, $elM);
                    }
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $fname . '"');
                    header('X-Content-Type-Options: nosniff');
                    echo $csv;
                    exit;
                } catch (Throwable $e) {
                    $payrollElsterError = $e->getMessage();
                }
            }

            try {
                $payrollElsterLsta = PayrollElsterService::previewLsta($elY, $elM);
            } catch (Throwable $e) {
                $payrollElsterError = $e->getMessage();
            }
            try {
                $payrollElsterLstb = PayrollElsterService::previewLstb($elY);
            } catch (Throwable $e) {
                if ($payrollElsterError === null) {
                    $payrollElsterError = $e->getMessage();
                }
            }

            $contentTemplate = 'modules/lohn-elster';
            $title = HrUiText::shown('Lohnsteuer ELSTER');
            $currentPage = 'lohn-elster';
        } elseif ($page === 'zeiterfassung-lohnexport' && MenuRegistry::canAccess($user, 'zeiterfassung-lohnexport')) {
            MigrationRunner::runPending();
            $rawMonth = isset($_GET['month']) ? trim((string) $_GET['month']) : '';
            if ($rawMonth === '' && isset($_SESSION['dg_payroll_month'])) {
                $rawMonth = (string) $_SESSION['dg_payroll_month'];
            }
            $timePayrollYearMonth = TimeMonthReportService::normalizeYearMonth($rawMonth !== '' ? $rawMonth : null);
            $_SESSION['dg_payroll_month'] = $timePayrollYearMonth;

            $isFetchDl = trim((string) ($_GET['fetch_download'] ?? '')) === '1';
            $isExportDl = in_array(trim((string) ($_GET['download'] ?? '')), ['csv', 'datev', 'lexoffice'], true);
            $getMonthRaw = isset($_GET['month']) ? trim((string) $_GET['month']) : null;
            if (!$isFetchDl && !$isExportDl && ($getMonthRaw === null || $getMonthRaw === '')) {
                $qs = 'page=zeiterfassung-lohnexport&month=' . rawurlencode($timePayrollYearMonth);
                if (trim((string) ($_GET['autodl'] ?? '')) === '1') {
                    $qs .= '&autodl=1';
                }
                if (trim((string) ($_GET['saved'] ?? '')) === '1') {
                    $qs .= '&saved=1';
                }
                header('Location: /app?' . $qs, true, 302);
                exit;
            }

            // Fertige Export-Datei aus Session ausliefern (nach Redirect, damit Protokoll sichtbar ist)
            if ($isFetchDl) {
                $pending = $_SESSION['dg_payroll_pending_download'] ?? null;
                unset($_SESSION['dg_payroll_pending_download']);
                if (is_array($pending)
                    && isset($pending['csv'], $pending['filename'])
                    && is_string($pending['csv'])
                    && is_string($pending['filename'])
                    && $pending['filename'] !== ''
                ) {
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $pending['filename'] . '"');
                    header('Cache-Control: no-store');
                    echo $pending['csv'];
                    exit;
                }
                header(
                    'Location: /app?page=zeiterfassung-lohnexport&month=' . rawurlencode($timePayrollYearMonth),
                    true,
                    302
                );
                exit;
            }

            $dl = trim((string) ($_GET['download'] ?? ''));
            $timePayrollAutoDownload = false;
            if ($dl === 'csv' || $dl === 'datev' || $dl === 'lexoffice') {
                try {
                    $exported = match ($dl) {
                        'datev' => TimePayrollExportService::exportDatev($user, $timePayrollYearMonth),
                        'lexoffice' => TimePayrollExportService::exportLexoffice($user, $timePayrollYearMonth),
                        default => TimePayrollExportService::exportCsv($user, $timePayrollYearMonth),
                    };
                    $_SESSION['dg_payroll_pending_download'] = [
                        'filename' => (string) $exported['filename'],
                        'csv' => (string) $exported['csv'],
                    ];
                    Flash::set(
                        'success',
                        sprintf(
                            'Export „%s“ erstellt (%d Zeilen). Überstunden-Auszahlung abgebucht (soweit vorgesehen).',
                            (string) $exported['filename'],
                            (int) ($exported['row_count'] ?? 0)
                        )
                    );
                    header(
                        'Location: /app?page=zeiterfassung-lohnexport&month='
                        . rawurlencode($timePayrollYearMonth)
                        . '&autodl=1',
                        true,
                        302
                    );
                    exit;
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    header(
                        'Location: /app?page=zeiterfassung-lohnexport&month=' . rawurlencode($timePayrollYearMonth),
                        true,
                        302
                    );
                    exit;
                }
            }

            header('Cache-Control: no-store, no-cache, must-revalidate');
            $timePayrollDataset = TimePayrollExportService::monthDataset($timePayrollYearMonth);
            $timePayrollExports = TimePayrollExportRepository::listRecent(40);
            $timePayrollDatevSettings = DatevExportSettings::config();
            $timePayrollDatevConfigured = DatevExportSettings::isConfigured();
            $timePayrollAutoDownload = trim((string) ($_GET['autodl'] ?? '')) === '1'
                && isset($_SESSION['dg_payroll_pending_download']);
            $contentTemplate = 'modules/zeiterfassung-lohnexport';
            $title = HrUiText::shown('Lohn-Export');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'zeiterfassung-stundenimport' && MenuRegistry::canAccess($user, 'zeiterfassung-stundenimport')) {
            MigrationRunner::runPending();
            if (trim((string) ($_GET['action'] ?? '')) === 'template') {
                TimeHoursImportService::sendTemplateDownload();
            }
            $timeHoursImportErrors = [];
            if (isset($_SESSION['dg_time_hours_import_errors']) && is_array($_SESSION['dg_time_hours_import_errors'])) {
                $timeHoursImportErrors = $_SESSION['dg_time_hours_import_errors'];
                unset($_SESSION['dg_time_hours_import_errors']);
            }
            $contentTemplate = 'modules/zeiterfassung-stundenimport';
            $title = HrUiText::shown('Stunden-Import');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'zeiterfassung-schichten' && MenuRegistry::canAccess($user, 'zeiterfassung-schichten')) {
            MigrationRunner::runPending();
            $weekRaw = isset($_GET['week']) ? (string) $_GET['week'] : date('Y-m-d');
            $timeShiftWeekMonday = TimeShiftAssignmentRepository::mondayOfWeek($weekRaw);
            $timeShiftWeekDates = TimeShiftAssignmentRepository::weekDates($timeShiftWeekMonday);
            $timeShiftStaff = TimeMonthReportService::staffOptions();
            $timeShiftActiveTemplates = TimeShiftTemplateRepository::all(true);
            $sunday = $timeShiftWeekDates[6] ?? $timeShiftWeekMonday;
            $timeShiftAssignmentMap = TimeShiftAssignmentRepository::mapForRange($timeShiftWeekMonday, $sunday);
            $contentTemplate = 'modules/zeiterfassung-schichten';
            $title = HrUiText::shown('Schichtplan');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'zeiterfassung-arbeitsplan' && MenuRegistry::canAccess($user, 'zeiterfassung-arbeitsplan')) {
            MigrationRunner::runPending();
            $arbeitsplanTableReady = CalendarStaffRepository::dayWindowsTableReady();
            $weekRaw = isset($_GET['week']) ? (string) $_GET['week'] : date('Y-m-d');
            $arbeitsplanWeekMonday = TimeShiftAssignmentRepository::mondayOfWeek($weekRaw);
            $arbeitsplanWeekDates = TimeShiftAssignmentRepository::weekDates($arbeitsplanWeekMonday);
            $arbeitsplanCanPickEmployee = TimeClockService::canViewTeam($user);
            $arbeitsplanEmployeeOptions = [];
            foreach (CalendarStaffRepository::getEmployees(true) as $emp) {
                if (!is_array($emp) || (int) ($emp['contact_id'] ?? 0) < 1) {
                    continue;
                }
                $arbeitsplanEmployeeOptions[] = [
                    'id' => (int) ($emp['id'] ?? 0),
                    'name' => (string) ($emp['name'] ?? ''),
                ];
            }
            $ownContact = ContactRepository::findStaffContactIdForUser($user);
            $ownEmpId = $ownContact !== null
                ? CalendarStaffRepository::findEmployeeIdByContactId((int) $ownContact)
                : 0;
            $reqEmp = isset($_GET['employee_id']) ? (int) $_GET['employee_id'] : 0;
            if ($arbeitsplanCanPickEmployee && $reqEmp > 0) {
                $arbeitsplanEmployeeId = $reqEmp;
            } elseif ($ownEmpId > 0) {
                $arbeitsplanEmployeeId = $ownEmpId;
            } elseif ($arbeitsplanCanPickEmployee && $arbeitsplanEmployeeOptions !== []) {
                $arbeitsplanEmployeeId = (int) ($arbeitsplanEmployeeOptions[0]['id'] ?? 0);
            } else {
                $arbeitsplanEmployeeId = 0;
            }
            if (!$arbeitsplanCanPickEmployee && $ownEmpId > 0 && $arbeitsplanEmployeeId !== $ownEmpId) {
                $arbeitsplanEmployeeId = $ownEmpId;
            }
            $arbeitsplanEmployeeName = '';
            if ($arbeitsplanEmployeeId > 0) {
                $arbeitsplanEmployeeName = CalendarStaffRepository::employeeName($arbeitsplanEmployeeId);
            }
            $sundayAp = $arbeitsplanWeekDates[6] ?? $arbeitsplanWeekMonday;
            $arbeitsplanWindowsByDate = [];
            if ($arbeitsplanEmployeeId > 0 && $arbeitsplanTableReady) {
                foreach (CalendarStaffRepository::listDayWindows(
                    $arbeitsplanEmployeeId,
                    $arbeitsplanWeekMonday,
                    $sundayAp
                ) as $row) {
                    $d = (string) ($row['work_date'] ?? '');
                    if ($d === '') {
                        continue;
                    }
                    if (!isset($arbeitsplanWindowsByDate[$d])) {
                        $arbeitsplanWindowsByDate[$d] = [];
                    }
                    $arbeitsplanWindowsByDate[$d][] = [
                        'start_time' => (string) ($row['start_time'] ?? ''),
                        'end_time' => (string) ($row['end_time'] ?? ''),
                    ];
                }
            }
            $contentTemplate = 'modules/zeiterfassung-arbeitsplan';
            $title = HrUiText::shown('Arbeitsplan');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'zeiterfassung-schicht-vorlagen' && MenuRegistry::canAccess($user, 'zeiterfassung-schicht-vorlagen')) {
            MigrationRunner::runPending();
            $editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
            $timeShiftTemplateEdit = $editId > 0 ? TimeShiftTemplateRepository::findById($editId) : null;
            $timeShiftTemplates = TimeShiftTemplateRepository::all(false);
            $contentTemplate = 'modules/zeiterfassung-schicht-vorlagen';
            $title = HrUiText::shown('Schicht-Vorlagen');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'zeiterfassung-konto' && MenuRegistry::canAccess($user, 'zeiterfassung-konto')) {
            MigrationRunner::runPending();
            $attDl = (int) ($_GET['download_attachment'] ?? 0);
            if ($attDl > 0) {
                try {
                    TimeCorrectionEvidenceStorage::sendDownload($user, $attDl);
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    $backCid = (int) ($_GET['contact_id'] ?? 0);
                    header(
                        'Location: /app?page=zeiterfassung-konto'
                        . ($backCid > 0 ? '&contact_id=' . $backCid : ''),
                        true,
                        302
                    );
                    exit;
                }
            }
            $timeKontoStaffOptions = TimeMonthReportService::staffOptions();
            $requested = isset($_GET['contact_id']) ? (int) $_GET['contact_id'] : 0;
            $timeKontoContactId = TimeMonthReportService::resolveContactId(
                $user,
                $requested > 0 ? $requested : null
            );
            if ($timeKontoContactId === null && $timeKontoStaffOptions !== []) {
                $timeKontoContactId = (int) ($timeKontoStaffOptions[0]['id'] ?? 0);
            }
            $timeKontoContactLabel = '';
            $timeKontoBalanceMinutes = 0;
            $timeKontoLots = [];
            $timeKontoCorrections = [];
            $timeKontoReductions = [];
            if ($timeKontoContactId !== null && $timeKontoContactId > 0) {
                foreach ($timeKontoStaffOptions as $opt) {
                    if ((int) ($opt['id'] ?? 0) === $timeKontoContactId) {
                        $timeKontoContactLabel = (string) ($opt['label'] ?? '');
                        break;
                    }
                }
                OvertimeLotRepository::syncAccrualsFromWorkDays($timeKontoContactId);
                $timeKontoBalanceMinutes = OvertimeLotRepository::sumRemainingMinutes($timeKontoContactId);
                $timeKontoLots = OvertimeLotRepository::listOpenLots($timeKontoContactId);
                $timeKontoCorrections = TimeCorrectionRepository::listForContact($timeKontoContactId);
                $corrIds = [];
                foreach ($timeKontoCorrections as $corrRow) {
                    $corrIds[] = (int) ($corrRow['id'] ?? 0);
                }
                $attMap = TimeCorrectionEvidenceStorage::mapForCorrections($corrIds);
                foreach ($timeKontoCorrections as $i => $corrRow) {
                    $cid = (int) ($corrRow['id'] ?? 0);
                    $timeKontoCorrections[$i]['attachments'] = $attMap[$cid] ?? [];
                }
                $timeKontoReductions = OvertimeLotRepository::listReductions($timeKontoContactId);
            }
            $contentTemplate = 'modules/zeiterfassung-konto';
            $title = HrUiText::shown('Korrektur & Überstundenkonto');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'zeiterfassung-monat' && MenuRegistry::canAccess($user, 'zeiterfassung-monat')) {
            $timeMonthYearMonth = TimeMonthReportService::normalizeYearMonth(
                isset($_GET['month']) ? (string) $_GET['month'] : null
            );
            $timeMonthCanTeam = TimeClockService::canViewTeam($user);
            $timeMonthStaffOptions = $timeMonthCanTeam ? TimeMonthReportService::staffOptions() : [];
            $requestedContact = isset($_GET['contact_id']) ? (int) $_GET['contact_id'] : 0;
            $timeMonthContactId = TimeMonthReportService::resolveContactId(
                $user,
                $requestedContact > 0 ? $requestedContact : null
            );
            $timeMonthReport = null;
            if ($timeMonthContactId !== null && $timeMonthContactId > 0) {
                try {
                    $timeMonthReport = TimeMonthReportService::monthReport($timeMonthContactId, $timeMonthYearMonth);
                } catch (Throwable $e) {
                    Flash::set('error', $e->getMessage());
                    $timeMonthReport = null;
                }
            }
            if (
                trim((string) ($_GET['download'] ?? '')) === 'csv'
                && is_array($timeMonthReport)
            ) {
                $csv = TimeMonthReportService::toCsv($timeMonthReport);
                $fname = sprintf(
                    'zeiterfassung-%s-%d.csv',
                    $timeMonthYearMonth,
                    (int) ($timeMonthReport['contact_id'] ?? 0)
                );
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $fname . '"');
                echo $csv;
                exit;
            }
            $contentTemplate = 'modules/zeiterfassung-monat';
            $title = HrUiText::shown('Monatsblatt');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'zeiterfassung-team' && MenuRegistry::canAccess($user, 'zeiterfassung-team')) {
            $contentTemplate = 'modules/zeiterfassung-team';
            $title = HrUiText::shown('Team heute');
            $currentPage = 'zeiterfassung';
            $timeClockTeam = TimeClockService::teamToday();
            $overtimeReminders = OvertimeReminderService::pendingForUi();
        } elseif ($page === 'zeiterfassung' && MenuRegistry::canAccess($user, 'zeiterfassung')) {
            $timeClockContactId = ContactRepository::findStaffContactIdForUser($user);
            $timeClockEmployeeLabel = '';
            if ($timeClockContactId !== null) {
                $staffContact = ContactRepository::findById($timeClockContactId);
                if ($staffContact !== null) {
                    $timeClockEmployeeLabel = trim($staffContact->displayName);
                    if ($timeClockEmployeeLabel === '') {
                        $timeClockEmployeeLabel = trim($staffContact->companyName);
                    }
                }
            }
            $timeClockSummary = $timeClockContactId !== null
                ? TimeClockService::daySummary($timeClockContactId)
                : ['events' => [], 'worked_display' => '0:00', 'break_display' => '0:00', 'scheduled_display' => '0:00', 'warnings' => [], 'status' => ['state' => 'off', 'label' => 'Nicht eingestempelt', 'since_display' => null]];
            $timeClockStatus = is_array($timeClockSummary['status'] ?? null)
                ? $timeClockSummary['status']
                : TimeClockService::currentStatus((int) $timeClockContactId);
            $timeClockCanTeam = TimeClockService::canViewTeam($user);
            $timeClockHasKioskPin = $timeClockContactId !== null && TimeKioskPinRepository::hasPin($timeClockContactId);
            $contentTemplate = 'modules/zeiterfassung';
            $title = HrUiText::shown('Zeiterfassung');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'zeiterfassung-kiosk' && MenuRegistry::canAccess($user, 'zeiterfassung-kiosk')) {
            MigrationRunner::runPending();
            TimeKioskService::ensureDraftWebsitePage((int) ($user->id ?? 0));
            $kioskPendingResets = TimeKioskPinRepository::listPending(50);
            $kioskStaffOptions = TimeMonthReportService::staffOptions();
            $contentTemplate = 'modules/zeiterfassung-kiosk';
            $title = HrUiText::shown('Stempeluhr-PIN');
            $currentPage = 'zeiterfassung';
        } elseif ($page === 'terminkalender' && MenuRegistry::canAccess($user, 'terminkalender')) {
            $bookingId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
            $bookingSearch = trim((string) ($_GET['s'] ?? ''));
            $bookingPage = max(1, (int) ($_GET['paged'] ?? 1));
            $bookingPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $bookingPeriodFilter = strtolower(trim((string) ($_GET['period'] ?? '')));
            if (!in_array($bookingPeriodFilter, BookingRepository::PERIOD_FILTERS, true)) {
                $bookingPeriodFilter = '';
            }
            $bookingSort = TableSort::normalizeColumn(
                isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                array_keys(BookingRepository::LIST_SORT_COLUMNS)
            );
            $bookingSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');

            if ($action === 'new') {
                if (!$canEdit) {
                    header('Location: ' . RoleResolver::homePath($user), true, 302);
                    exit;
                }
                $contentTemplate = 'modules/terminkalender-form';
                $title = HrUiText::shown('Neuer Termin');
                $currentPage = 'terminkalender';
                $form = BookingRepository::emptyForm();
                $formError = null;
            } elseif ($action === 'edit' && $bookingId > 0) {
                if (!$canEdit) {
                    header('Location: /app?page=terminkalender&action=view&id=' . $bookingId, true, 302);
                    exit;
                }
                $booking = BookingRepository::findById($bookingId);
                if (!$booking) {
                    header('Location: /app?page=terminkalender', true, 302);
                    exit;
                }
                $contentTemplate = 'modules/terminkalender-form';
                $title = HrUiText::shown('Termin bearbeiten');
                $currentPage = 'terminkalender';
                $form = BookingRepository::toForm($booking);
                $formError = null;
            } elseif ($action === 'view' && $bookingId > 0) {
                // Explizite Ansicht (Zurück zum Termin) nie auf Bearbeiten umleiten.
                $booking = BookingRepository::findById($bookingId);
                if (!$booking) {
                    header('Location: /app?page=terminkalender', true, 302);
                    exit;
                }
                $contentTemplate = 'modules/terminkalender-detail';
                $title = $booking->customerName;
                $currentPage = 'terminkalender';
            } elseif ($bookingId > 0) {
                if ($canEdit) {
                    header('Location: /app?page=terminkalender&action=edit&id=' . $bookingId, true, 302);
                    exit;
                }
                $booking = BookingRepository::findById($bookingId);
                if (!$booking) {
                    header('Location: /app?page=terminkalender', true, 302);
                    exit;
                }
                $contentTemplate = 'modules/terminkalender-detail';
                $title = $booking->customerName;
                $currentPage = 'terminkalender';
            } else {
                $bookingList = BookingRepository::paginate(
                    $bookingSearch,
                    $bookingPage,
                    $bookingPeriodFilter,
                    $bookingPerPage,
                    $bookingSort,
                    $bookingSortDir
                );
                $contentTemplate = 'modules/terminkalender';
                $title = HrUiText::shown('Terminkalender');
                $currentPage = 'terminkalender';
            }
        } elseif ($page === 'post') {
            if (!MenuRegistry::canAccess($user, 'post')) {
                header('Location: /app', true, 302);
                exit;
            }

            if (isset($_GET['mail_archive'])) {
                $mailId = (int) $_GET['mail_archive'];
                $row = MailLogRepository::findById($mailId);
                $mailboxId = (int) ($row['mailbox_id'] ?? 0);
                if (is_array($row)) {
                    $row = MailInboundArchive::ensure($row);
                    $mailboxId = (int) ($row['mailbox_id'] ?? 0);
                }
                if (
                    $row === null
                    || empty($row['storage_path'])
                    || !MailboxRepository::userCanAccess($user, $mailboxId)
                ) {
                    http_response_code(404);
                    header('Content-Type: text/plain; charset=utf-8');
                    exit('Archiv nicht gefunden.');
                }
                $absolute = MailArchiveStorage::absolutePath((string) $row['storage_path']);
                MailAttachmentGuard::sendFile($absolute, 'mail-' . $mailId . '.eml', 'message/rfc822');
            }

            if (isset($_GET['mail_attachment'])) {
                $partIndex = max(0, (int) $_GET['mail_attachment']);
                $mailId = (int) ($_GET['id'] ?? 0);
                $imapUid = (int) ($_GET['uid'] ?? 0);
                $attMailboxId = max(0, (int) ($_GET['mailbox'] ?? 0));
                $attFolder = trim((string) ($_GET['folder'] ?? 'INBOX'));
                $attachments = [];
                if ($mailId > 0) {
                    $row = MailLogRepository::findById($mailId);
                    $mailboxId = (int) ($row['mailbox_id'] ?? 0);
                    if (is_array($row)) {
                        $row = MailInboundArchive::ensure($row);
                        $mailboxId = (int) ($row['mailbox_id'] ?? 0);
                    }
                    if ($row === null || empty($row['storage_path']) || !MailboxRepository::userCanAccess($user, $mailboxId)) {
                        http_response_code(404);
                        header('Content-Type: text/plain; charset=utf-8');
                        exit('Anhang nicht gefunden.');
                    }
                    $absolute = MailArchiveStorage::absolutePath((string) $row['storage_path']);
                    $attachments = MailMimeReader::parseFile($absolute)['attachments'] ?? [];
                } elseif ($imapUid > 0 && $attMailboxId > 0 && MailboxRepository::userCanAccess($user, $attMailboxId)) {
                    $imapMailbox = MailboxRepository::findById($attMailboxId);
                    if ($imapMailbox !== null) {
                        $imapPath = MailFolderCatalog::imapPathForView($attFolder !== '' ? $attFolder : 'INBOX', $imapMailbox);
                        $raw = ImapMailboxClient::fetchRawMessage($imapMailbox, $imapPath, $imapUid);
                        if ($raw !== null) {
                            if (strlen($raw) > MailAttachmentGuard::MAX_BYTES * 2) {
                                http_response_code(413);
                                header('Content-Type: text/plain; charset=utf-8');
                                exit('Nachricht zu groß für Anhang-Download.');
                            }
                            $attachments = MailMimeReader::parse($raw)['attachments'] ?? [];
                        }
                    }
                }
                if (!isset($attachments[$partIndex])) {
                    http_response_code(404);
                    header('Content-Type: text/plain; charset=utf-8');
                    exit('Anhang nicht gefunden.');
                }
                $att = $attachments[$partIndex];
                MailAttachmentGuard::sendContent(
                    (string) ($att['filename'] ?? 'anhang.bin'),
                    (string) ($att['mime'] ?? 'application/octet-stream'),
                    (string) ($att['content'] ?? '')
                );
            }

            $contentTemplate = 'modules/post';
            $title = CommunicationUiText::shown('E-Mail-Postfächer');
            $currentPage = 'post';
            $postMailboxes = MailboxRepository::accessibleForUser($user);
            $postSendableMailboxes = MailboxRepository::sendableForUser($user);
            $mailboxIds = array_values(array_filter(array_map(
                static fn(array $b): int => (int) ($b['id'] ?? 0),
                $postMailboxes
            )));
            $postMailboxFilter = max(0, (int) ($_GET['mailbox'] ?? 0));
            if ($postMailboxFilter > 0 && !MailboxRepository::userCanAccess($user, $postMailboxFilter)) {
                Flash::set('error', CommunicationUiText::message('Kein Zugriff auf dieses Postfach.'));
                header('Location: /app?page=post', true, 302);
                exit;
            }
            $postFolder = trim((string) ($_GET['folder'] ?? 'INBOX'));
            if ($postFolder === '') {
                $postFolder = 'INBOX';
            }
            $postCompose = !empty($_GET['compose']);
            $postSearchQuery = trim((string) ($_GET['q'] ?? ''));
            $postSearchContactId = max(0, (int) ($_GET['contact'] ?? 0));
            $postSearchMode = $postSearchQuery !== '' || $postSearchContactId > 0;
            $postListMode = !$postCompose
                && !$postSearchMode
                && $postMailboxFilter <= 0
                && (int) ($_GET['id'] ?? 0) <= 0
                && (int) ($_GET['uid'] ?? 0) <= 0
                && (int) ($_GET['reply'] ?? 0) <= 0
                && (int) ($_GET['forward'] ?? 0) <= 0;
            $postLinkContext = [
                'contact' => null,
                'suggested' => null,
                'voucher' => null,
                'party_email' => '',
                'party_name' => '',
            ];
            $postMailboxCards = $postListMode ? MailboxListService::cardsForUser($user) : [];
            $postFolders = $postListMode ? [] : MailFolderCatalog::foldersForView($postMailboxes, $postMailboxFilter);
            $postFolderLabel = MailFolderLabels::labelForPath($postFolder);
            $postIsSentFolder = MailFolderCatalog::usesLocalSent($postFolder);
            $postImapLive = false;
            $postUnreadCount = MailLogRepository::countUnreadForMailboxes($mailboxIds);
            $postMessage = null;
            $postInbox = [];
            $postComposeForm = [];
            if ($postCompose && isset($_SESSION['dg_post_compose']) && is_array($_SESSION['dg_post_compose'])) {
                $postComposeForm = $_SESSION['dg_post_compose'];
                unset($_SESSION['dg_post_compose']);
            }

            $replyId = (int) ($_GET['reply'] ?? 0);
            if ($replyId > 0) {
                $replyMsg = MailLogRepository::findById($replyId);
                $replyMailboxId = (int) ($replyMsg['mailbox_id'] ?? 0);
                if (
                    $replyMsg !== null
                    && ($replyMsg['direction'] ?? '') === 'in'
                    && MailboxRepository::userCanAccess($user, $replyMailboxId)
                ) {
                    $postCompose = true;
                    $postComposeForm = PostMailComposer::composeFromMessage($replyMsg, 'reply');
                } else {
                    header('Location: /app?page=post', true, 302);
                    exit;
                }
            }

            $forwardId = (int) ($_GET['forward'] ?? 0);
            if ($forwardId > 0) {
                $forwardMsg = MailLogRepository::findById($forwardId);
                $forwardMailboxId = (int) ($forwardMsg['mailbox_id'] ?? 0);
                if (
                    $forwardMsg !== null
                    && MailboxRepository::userCanAccess($user, $forwardMailboxId)
                ) {
                    $postCompose = true;
                    $postComposeForm = PostMailComposer::composeFromMessage($forwardMsg, 'forward');
                } else {
                    header('Location: /app?page=post', true, 302);
                    exit;
                }
            }

            if ($postCompose && $postComposeForm === []) {
                $composeTo = EmailNormalizer::normalize((string) ($_GET['to'] ?? ''));
                $defaultMailbox = '';
                if ($postMailboxFilter > 0 && MailboxRepository::userCanAccess($user, $postMailboxFilter, 'send')) {
                    $defaultMailbox = (string) $postMailboxFilter;
                } elseif (count($postSendableMailboxes) === 1) {
                    $defaultMailbox = (string) (int) ($postSendableMailboxes[0]['id'] ?? 0);
                }
                $postComposeForm = [
                    'mailbox_id' => $defaultMailbox,
                    'to' => $composeTo !== '' && EmailNormalizer::isValidSyntax($composeTo) ? $composeTo : '',
                    'subject' => '',
                    'body' => '',
                    'reply_to_id' => '',
                    'forward_from_id' => '',
                    'mode' => 'new',
                ];
            }

            $mailViewId = (int) ($_GET['id'] ?? 0);
            $imapUid = (int) ($_GET['uid'] ?? 0);
            if (!$postCompose && $imapUid > 0 && $postMailboxFilter > 0) {
                $imapMailbox = null;
                foreach ($postMailboxes as $box) {
                    if ((int) ($box['id'] ?? 0) === $postMailboxFilter) {
                        $imapMailbox = $box;
                        break;
                    }
                }
                if ($imapMailbox === null || !MailboxRepository::userCanAccess($user, $postMailboxFilter)) {
                    header('Location: /app?page=post', true, 302);
                    exit;
                }
                $imapPath = MailFolderCatalog::imapPathForView($postFolder, $imapMailbox);
                $postMessage = ImapMailboxClient::fetchMessage($imapMailbox, $imapPath, $imapUid);
                if ($postMessage === null) {
                    header(
                        'Location: /app?page=post&mailbox=' . $postMailboxFilter . '&folder=' . rawurlencode($postFolder),
                        true,
                        302
                    );
                    exit;
                }
                $postImapLive = true;
                if (!empty($postMessage['body_html'])) {
                    $postMessage['body_html'] = MailHtmlSanitizer::clean((string) $postMessage['body_html']);
                }
                if (!empty($postMessage['attachments']) && is_array($postMessage['attachments'])) {
                    $postMessage['attachments'] = array_map(
                        static fn(array $a): array => [
                            'filename' => (string) ($a['filename'] ?? 'anhang.bin'),
                            'mime' => (string) ($a['mime'] ?? 'application/octet-stream'),
                            'size' => (int) ($a['size'] ?? strlen((string) ($a['content'] ?? ''))),
                        ],
                        $postMessage['attachments']
                    );
                }
            } elseif (!$postCompose && $mailViewId > 0) {
                $postMessage = MailLogRepository::findById($mailViewId);
                if (is_array($postMessage)) {
                    $postMessage = MailInboundArchive::ensure($postMessage);
                }
                $msgMailboxId = (int) ($postMessage['mailbox_id'] ?? 0);
                if (
                    $postMessage === null
                    || !MailboxRepository::userCanAccess($user, $msgMailboxId)
                    || (
                        ($postMessage['direction'] ?? '') === 'in'
                        && ($postMessage['status'] ?? '') !== 'received'
                    )
                    || (
                        ($postMessage['direction'] ?? '') === 'out'
                        && ($postMessage['status'] ?? '') !== 'sent'
                    )
                    || !in_array($postMessage['direction'] ?? '', ['in', 'out'], true)
                ) {
                    header('Location: /app?page=post', true, 302);
                    exit;
                }
                $wasUnread = empty($postMessage['is_read']);
                MailLogRepository::markRead($mailViewId, ($postMessage['direction'] ?? '') === 'in');
                PostMailLinkService::recordOpen($user, $postMessage);
                if ($wasUnread && ($postMessage['direction'] ?? '') === 'in') {
                    AuditLog::record('mail_mark_read', $user->id, json_encode([
                        'mail_log_id' => $mailViewId,
                        'mailbox_id' => $msgMailboxId,
                    ], JSON_UNESCAPED_UNICODE));
                }
                $postLinkContext = PostMailLinkService::contextForMessage($postMessage);
                $postMessage['body_html'] = '';
                $postMessage['body_text'] = '';
                $postMessage['attachments'] = [];
                if (!empty($postMessage['storage_path'])) {
                    try {
                        $archivePath = MailArchiveStorage::absolutePath((string) $postMessage['storage_path']);
                        $parsed = MailMimeReader::parseFile($archivePath);
                        $postMessage['body_html'] = MailHtmlSanitizer::clean((string) ($parsed['html'] ?? ''));
                        $postMessage['body_text'] = (string) ($parsed['text'] ?? '');
                        $postMessage['attachments'] = array_map(
                            static fn(array $a): array => [
                                'filename' => (string) ($a['filename'] ?? 'anhang.bin'),
                                'mime' => (string) ($a['mime'] ?? 'application/octet-stream'),
                                'size' => (int) ($a['size'] ?? 0),
                            ],
                            $parsed['attachments'] ?? []
                        );
                    } catch (Throwable) {
                        // Archiv optional — Vorschau bleibt Fallback
                    }
                }
                if ($postMessage['body_html'] === '' && $postMessage['body_text'] === '') {
                    $postMessage['body_text'] = MailMessage::bodyPreview((string) ($postMessage['body_preview'] ?? ''));
                } else {
                    $postMessage['body_html'] = MailHtmlSanitizer::clean((string) $postMessage['body_html']);
                }
                $messageId = (string) ($postMessage['message_id'] ?? '');
                if (
                    $postMessage !== null
                    && str_starts_with($messageId, 'imap:')
                    && trim((string) ($postMessage['body_preview'] ?? '')) === ''
                ) {
                    $imapMailbox = MailboxRepository::findById($msgMailboxId);
                    if ($imapMailbox !== null && preg_match('/^imap:\d+:(.+):\d+$/', $messageId, $imapMatch) === 1) {
                        $imapFolder = (string) ($postMessage['imap_folder'] ?? $imapMatch[1]);
                        $imapUid = (int) substr($messageId, (int) strrpos($messageId, ':') + 1);
                        $imapBody = ImapMailboxClient::fetchMessage($imapMailbox, $imapFolder, $imapUid);
                        if ($imapBody !== null) {
                            $postMessage['body_preview'] = (string) ($imapBody['body_preview'] ?? '');
                            $postMessage['body_html'] = MailHtmlSanitizer::clean((string) ($imapBody['body_html'] ?? ''));
                            $postMessage['body_text'] = (string) ($imapBody['body_text'] ?? '');
                            $postMessage['attachments'] = array_map(
                                static fn(array $a): array => [
                                    'filename' => (string) ($a['filename'] ?? 'anhang.bin'),
                                    'mime' => (string) ($a['mime'] ?? 'application/octet-stream'),
                                    'size' => (int) ($a['size'] ?? 0),
                                ],
                                is_array($imapBody['attachments'] ?? null) ? $imapBody['attachments'] : []
                            );
                        }
                    }
                }
            } elseif (!$postCompose && !$postListMode) {
                $filter = $postMailboxFilter > 0 ? $postMailboxFilter : null;
                $postPerPageKey = isset($_GET['per_page'])
                    ? ListPagination::parsePerPageKey((string) $_GET['per_page'])
                    : ListPagination::parsePerPageKey((string) max(1, (int) PostUiSettings::messagesPerPage()));
                $postPageNum = max(1, (int) ($_GET['paged'] ?? $_GET['p'] ?? 1));
                // Limit vor Count: bei „all“ großzügig; nach Count ggf. neu setzen
                $postPageLimit = $postPerPageKey === 'all' ? 50000 : (int) ListPagination::sliceMeta(1, 1, $postPerPageKey)['limit'];
                $postPageOffset = $postPerPageKey === 'all' ? 0 : (($postPageNum - 1) * $postPageLimit);
                $postTotalCount = 0;
                if ($postSearchMode) {
                    // Eine Seite + „hat mehr“; Gesamtsumme nicht exakt nötig für Suche
                    $postInbox = MailLogRepository::searchForMailboxes(
                        $mailboxIds,
                        $postSearchQuery,
                        $postSearchContactId > 0 ? $postSearchContactId : null,
                        $filter,
                        $postPageLimit + 1,
                        $postPageOffset
                    );
                    $postHasMore = count($postInbox) > $postPageLimit;
                    if ($postHasMore) {
                        $postInbox = array_slice($postInbox, 0, $postPageLimit);
                    }
                    $postTotalCount = $postPageOffset + count($postInbox) + ($postHasMore ? 1 : 0);
                    $postImapAsync = false;
                    $postFolderLabel = $postSearchQuery !== ''
                        ? ('Suche: ' . $postSearchQuery)
                        : ('Kontakt #' . $postSearchContactId);
                } else {
                    $postTotalCount = MailLogRepository::countFolderMessagesForMailboxes(
                        $mailboxIds,
                        $postFolder,
                        $filter
                    );
                    $postPageCount = max(1, (int) ceil($postTotalCount / $postPageLimit));
                    if ($postPageNum > $postPageCount) {
                        $postPageNum = $postPageCount;
                        $postPageOffset = ($postPageNum - 1) * $postPageLimit;
                    }
                    $postInbox = MailLogRepository::folderMessagesForMailboxes(
                        $mailboxIds,
                        $postFolder,
                        $postPageLimit,
                        $filter,
                        $postPageOffset
                    );
                    $postHasMore = $postPageNum < $postPageCount;
                    $postImapAsync = false;
                    if ($postMailboxFilter > 0) {
                        foreach ($postMailboxes as $box) {
                            if ((int) ($box['id'] ?? 0) === $postMailboxFilter
                                && ImapMailboxClient::hasCredentials($box)) {
                                $postImapAsync = true;
                                break;
                            }
                        }
                    }
                }
                if (!isset($postPageCount)) {
                    $postPageCount = max(1, (int) ceil(max($postTotalCount, 1) / $postPageLimit));
                    if (!$postHasMore && $postPageNum >= $postPageCount) {
                        $postPageCount = max(1, $postPageNum);
                    } elseif ($postHasMore) {
                        $postPageCount = max($postPageCount, $postPageNum + 1);
                    }
                }
            }
        } elseif ($page === 'telefon' && MenuRegistry::canAccess($user, 'telefon')) {
            if (
                $_SERVER['REQUEST_METHOD'] === 'POST'
                && RoleResolver::isAdmin($user)
                && isset($_POST['cti_save'])
            ) {
                if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                    Flash::set('error', CommunicationUiText::message('Ungültiges Formular (CSRF).'));
                } else {
                    try {
                        CtiSettings::saveFromPost($_POST);
                        Flash::set('success', CommunicationUiText::message('CTI-Einstellungen gespeichert.'));
                    } catch (Throwable $e) {
                        Flash::set('error', $e->getMessage());
                    }
                }
                header('Location: /app?page=telefon', true, 302);
                exit;
            }
            CallLogRepository::ensureReady();
            $ctiConfig = CtiSettings::config();
            $callLogPage = ListPagination::parsePage($_GET['paged'] ?? null);
            $callLogPerPage = ListPagination::parsePerPageKey($_GET['per_page'] ?? null);
            $callLogList = CallLogRepository::paginate($callLogPage, $callLogPerPage);
            $callLog = $callLogList['items'];
            $telefonDial = trim((string) ($_GET['dial'] ?? ''));
            $contentTemplate = 'modules/telefon';
            $title = CommunicationUiText::shown('Telefon');
            $currentPage = 'telefon';
        } elseif (
            ($page === 'dokumentenverfasser' || $page === 'dokumentenverfasser-form')
            && MenuRegistry::canAccess($user, $page === 'dokumentenverfasser-form' ? 'dokumentenverfasser-form' : 'dokumentenverfasser')
        ) {
            WriterDocumentRepository::ensureReady();
            $dbConnected = Database::isConfigured();
            $canEdit = RoleResolver::canEdit($user);
            $writerExportFormats = WriterExportService::enabledFormats();
            if ($page === 'dokumentenverfasser-form') {
                if (empty($formError)) {
                    $writerDocumentId = (int) ($_GET['id'] ?? 0);
                    $action = (string) ($_GET['action'] ?? ($writerDocumentId > 0 ? 'edit' : 'new'));
                    if ($action === 'edit' && $writerDocumentId > 0) {
                        $writerForm = WriterDocumentRepository::findDocument($writerDocumentId);
                        if ($writerForm === null) {
                            Flash::set('error', CommunicationUiText::message('Dokument nicht gefunden.'));
                            header('Location: /app?page=dokumentenverfasser', true, 302);
                            exit;
                        }
                        $writerVersions = WriterDocumentRepository::listVersions($writerDocumentId);
                    } else {
                        $writerDocumentId = null;
                        $writerForm = WriterDocument::empty();
                        $writerVersions = [];
                    }
                    // ?contact= / ?contact_id= — Empfänger + Verknüpfung (auch nach Rückkehr vom Kontaktformular)
                    $prefillContactId = (int) ($_GET['contact'] ?? $_GET['contact_id'] ?? 0);
                    if ($prefillContactId > 0 && Database::isConfigured() && is_array($writerForm ?? null)) {
                        $prefillContact = ContactRepository::findById($prefillContactId);
                        if (
                            $prefillContact !== null
                            && ContactAccessResolver::canViewContact($user, $prefillContact)
                        ) {
                            $writerForm['contact_id'] = $prefillContact->id;
                            $writerForm['recipient_lines'] = WriterDocumentLinkService::recipientLinesFromContact(
                                $prefillContact
                            );
                            $currentGreeting = trim((string) ($writerForm['greeting'] ?? ''));
                            if (
                                $currentGreeting === ''
                                || str_contains($currentGreeting, '…')
                                || $currentGreeting === 'Sehr geehrte/r '
                                || $currentGreeting === 'Sehr geehrte Damen und Herren,'
                            ) {
                                $writerForm['greeting'] = WriterDocument::defaultGreetingText($prefillContact);
                            }
                        }
                    }
                } else {
                    $writerDocumentId = $writerDocumentId ?? null;
                    $writerForm = $writerForm ?? WriterDocument::empty();
                    $writerVersions = ($writerDocumentId ?? 0) > 0
                        ? WriterDocumentRepository::listVersions((int) $writerDocumentId)
                        : [];
                }
                $writerLinkContext = WriterDocumentLinkService::contextForDocument(
                    is_array($writerForm ?? null) ? $writerForm : WriterDocument::empty()
                );
                $greetingContact = ($writerLinkContext['contact'] ?? null) instanceof Contact
                    ? $writerLinkContext['contact']
                    : null;
                if (is_array($writerForm ?? null)) {
                    $writerForm['greeting'] = WriterDocument::resolveGreeting(
                        (string) ($writerForm['greeting'] ?? ''),
                        $greetingContact
                    );
                }
                $writerCanLinkVoucher = MenuRegistry::canAccess($user, 'buchhaltung-belege')
                    || MenuRegistry::canAccess($user, 'buchhaltung-beleg-form');
                $contentTemplate = 'modules/dokumentenverfasser-form';
                $title = (($writerDocumentId ?? 0) > 0) ? CommunicationUiText::shown('Dokument bearbeiten') : CommunicationUiText::shown('Neues Dokument');
                $currentPage = 'dokumentenverfasser';
            } else {
                $writerStatusFilter = trim((string) ($_GET['status'] ?? ''));
                if ($writerStatusFilter !== '' && !isset(WriterDocument::statusOptions()[$writerStatusFilter])) {
                    $writerStatusFilter = '';
                }
                $writerContactFilter = (int) ($_GET['contact'] ?? 0);
                if ($writerContactFilter < 1) {
                    $writerContactFilter = 0;
                }
                $writerPage = max(1, (int) ($_GET['paged'] ?? 1));
                $writerPerPage = strtolower(trim((string) ($_GET['per_page'] ?? WriterDocumentRepository::DEFAULT_PER_PAGE)));
                if (!in_array($writerPerPage, WriterDocumentRepository::PER_PAGE_OPTIONS, true)) {
                    $writerPerPage = WriterDocumentRepository::DEFAULT_PER_PAGE;
                }
                $writerSort = TableSort::normalizeColumn(
                    isset($_GET['sort']) ? (string) $_GET['sort'] : '',
                    array_keys(WriterDocumentRepository::LIST_SORT_COLUMNS)
                );
                $writerSortDir = TableSort::normalizeDir(isset($_GET['dir']) ? (string) $_GET['dir'] : 'asc');
                $writerDocumentList = $dbConnected
                    ? WriterDocumentRepository::paginate(
                        $writerPage,
                        $writerPerPage,
                        $writerStatusFilter !== '' ? $writerStatusFilter : null,
                        $writerContactFilter > 0 ? $writerContactFilter : null,
                        $writerSort,
                        $writerSortDir
                    )
                    : [
                        'items' => [],
                        'total' => 0,
                        'page' => 1,
                        'per_page' => 10,
                        'total_pages' => 1,
                        'per_page_key' => $writerPerPage,
                    ];
                $writerFilterContact = $writerContactFilter > 0
                    ? ContactRepository::findById($writerContactFilter)
                    : null;
                $contentTemplate = 'modules/dokumentenverfasser';
                $title = CommunicationUiText::shown('Dokumentenverfasser');
                $currentPage = 'dokumentenverfasser';
            }
        } elseif ($page !== 'dashboard' && MenuRegistry::canAccess($user, $page)) {
            $contentTemplate = 'modules/' . $page;
            $title = ucfirst($page);
            $currentPage = $page;
        } elseif ($page !== 'dashboard') {
            header('Location: /app', true, 302);
            exit;
        }

        $hilfeSearch = $hilfeSearch ?? '';
        $hilfeEntries = $hilfeEntries ?? [];
        $hilfeCatalogEmpty = $hilfeCatalogEmpty ?? true;
        $hilfeEntryId = $hilfeEntryId ?? '';
        $hilfeEntry = $hilfeEntry ?? null;
        $hilfeCareAllowed = $hilfeCareAllowed ?? false;
        $hilfeFromMask = $hilfeFromMask ?? false;
        $noticeEntries = $noticeEntries ?? [];
        $noticeSavesAck = $noticeSavesAck ?? true;
        $contactSearch = $contactSearch ?? '';
        $contactRoleFilter = $contactRoleFilter ?? '';
        $contactPage = $contactPage ?? 1;
        $contactSort = $contactSort ?? '';
        $contactSortDir = $contactSortDir ?? 'asc';
        $contactList = $contactList ?? [
            'items' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 20,
            'total_pages' => 1,
        ];
        $bookingSearch = $bookingSearch ?? '';
        $bookingPeriodFilter = $bookingPeriodFilter ?? '';
        $bookingPage = $bookingPage ?? 1;
        $bookingSort = $bookingSort ?? '';
        $bookingSortDir = $bookingSortDir ?? 'asc';
        $jobSort = $jobSort ?? '';
        $jobSortDir = $jobSortDir ?? 'asc';
        $jobAppSort = $jobAppSort ?? '';
        $jobAppSortDir = $jobAppSortDir ?? 'asc';
        $giftSort = $giftSort ?? '';
        $giftSortDir = $giftSortDir ?? 'asc';
        $videoSort = $videoSort ?? '';
        $videoSortDir = $videoSortDir ?? 'asc';
        $lagerSort = $lagerSort ?? '';
        $lagerSortDir = $lagerSortDir ?? 'asc';
        $kdvSort = $kdvSort ?? '';
        $kdvSortDir = $kdvSortDir ?? 'asc';
        $mediaSort = $mediaSort ?? '';
        $mediaSortDir = $mediaSortDir ?? 'asc';
        $writerSort = $writerSort ?? '';
        $writerSortDir = $writerSortDir ?? 'asc';
        $recipeSort = $recipeSort ?? '';
        $recipeSortDir = $recipeSortDir ?? 'asc';
        $complaintSort = $complaintSort ?? '';
        $complaintSortDir = $complaintSortDir ?? 'asc';
        $websiteSort = $websiteSort ?? '';
        $websiteSortDir = $websiteSortDir ?? 'asc';
        $bookingList = $bookingList ?? [
            'items' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 20,
            'total_pages' => 1,
        ];
        $contactId = $contactId ?? null;
        $contact = $contact ?? null;
        $form = $form ?? null;
        $hrDepartments = $hrDepartments ?? [];
        $hrTeams = $hrTeams ?? [];
        $canManageTeams = $canManageTeams ?? false;
        $teamId = $teamId ?? null;
        $employeeContactOptions = $employeeContactOptions ?? [];
        $canEditTeam = $canEditTeam ?? false;
        $readOnly = $readOnly ?? false;
        $departmentOptions = $departmentOptions ?? [];
        $formError = $formError ?? null;
        $contactTeams = $contactTeams ?? [];
        $formError = $formError ?? null;
        $bankAccounts = $bankAccounts ?? ContactRepository::defaultBankAccounts();
        $employeeData = $employeeData ?? EmployeeData::empty();
        $employeeFiles = $employeeFiles ?? ContactFileStorage::emptyFiles();
        $showEmployeeFields = $showEmployeeFields ?? false;
        $payrollWageAssignments = $payrollWageAssignments ?? [];
        $payrollWageTypeOptions = $payrollWageTypeOptions ?? [];
        $staffAccessStatus = $staffAccessStatus ?? [];
        $staffAccessHasMailbox = $staffAccessHasMailbox ?? false;
        $bookingId = $bookingId ?? null;
        $booking = $booking ?? null;
        $smtpTestReport = $smtpTestReport ?? null;
        $appearanceConfig = $appearanceConfig ?? AppearanceSettings::forForm();
        $crmThemeConfig = $crmThemeConfig ?? CrmThemeSettings::forForm();
        $dateDisplayConfig = $dateDisplayConfig ?? DateDisplaySettings::forForm();
        $departmentsData = $departmentsData ?? DepartmentRepository::allWithMembers();
        $departmentStaffContacts = $departmentStaffContacts ?? DepartmentRepository::assignableStaffContacts();
        $departmentEmployees = $departmentEmployees ?? DepartmentRepository::assignableEmployees();
        $lagerStrukturTab = $lagerStrukturTab ?? 'orte';
        $stockPurchaseForm = $stockPurchaseForm ?? StockPurchaseSettings::forForm();
        $amazonBusinessForm = $amazonBusinessForm ?? AmazonBusinessSettings::forForm();
        $stockLocations = $stockLocations ?? StockStructureRepository::allLocations();
        $stockHalls = $stockHalls ?? StockStructureRepository::allHalls();
        $stockShelves = $stockShelves ?? StockStructureRepository::allShelves();
        $stockLocationOptions = $stockLocationOptions ?? StockStructureRepository::locationOptions();
        $stockPlaces = $stockPlaces ?? [];
        $catalogUnits = $catalogUnits ?? (
            (($settingsSelection['template'] ?? '') === 'einheiten')
                ? UnitCatalogRepository::all()
                : []
        );
        $calendarTeamTab = $calendarTeamTab ?? 'bereiche';
        $calendarAreas = $calendarAreas ?? [];
        $calendarEmployees = $calendarEmployees ?? [];
        $calendarAbsences = $calendarAbsences ?? [];
        $calendarLinkUsers = $calendarLinkUsers ?? [];
        $calendarDepartmentOptions = $calendarDepartmentOptions ?? DepartmentRepository::optionsForSelect();
        $calendarLinkContacts = $calendarLinkContacts ?? CalendarStaffRepository::linkableContacts();
        $calendarDepartmentSuggestions = $calendarDepartmentSuggestions ?? CalendarStaffRepository::departmentMemberSuggestions();
        $calendarWorkingHours = $calendarWorkingHours ?? CalendarWorkingHoursRepository::all();
        $calendarAppearanceConfig = $calendarAppearanceConfig ?? CalendarAppearanceSettings::forForm();
        $calendarEmbedConfig = $calendarEmbedConfig ?? CalendarEmbedSettings::forForm();
        $bookingArticleOptions = $bookingArticleOptions ?? CalendarArticleRepository::bookingOptions();
        $bookingEmployeeOptions = $bookingEmployeeOptions ?? CalendarStaffRepository::bookingEmployeeOptions();
        $mediaList = $mediaList ?? [
            'items' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 10,
            'total_pages' => 1,
            'per_page_key' => MediaRepository::DEFAULT_PER_PAGE,
        ];
        $mediaItem = $mediaItem ?? null;
        $mediaIsNew = $mediaIsNew ?? false;
        $mailAddressConfig = $mailAddressConfig ?? MailAddressSettings::forForm();
        $postboxes = $postboxes ?? [];
        $postboxMemberOptions = $postboxMemberOptions ?? [];
        $kasConfigured = $kasConfigured ?? KasSettings::isConfigured();
        $postMailboxes = $postMailboxes ?? [];
        $postInbox = $postInbox ?? [];
        $postMailboxFilter = $postMailboxFilter ?? 0;
        $postUnreadCount = $postUnreadCount ?? 0;
        $postMessage = $postMessage ?? null;
        $postCompose = $postCompose ?? false;
        $postComposeForm = $postComposeForm ?? [];
        $postListMode = $postListMode ?? false;
        $postMailboxCards = $postMailboxCards ?? [];
        $postHasMore = $postHasMore ?? false;
        $postPageNum = $postPageNum ?? 1;
        $postPageCount = $postPageCount ?? 1;
        $postPageLimit = $postPageLimit ?? PostUiSettings::messagesPerPage();
        $postPerPageKey = $postPerPageKey ?? ListPagination::parsePerPageKey((string) $postPageLimit);
        $postTotalCount = $postTotalCount ?? 0;
        $postUiConfig = $postUiConfig ?? PostUiSettings::config();
        $postSendableMailboxes = $postSendableMailboxes ?? [];
        $postFolder = $postFolder ?? 'INBOX';
        $postFolders = $postFolders ?? [];
        $postFolderLabel = $postFolderLabel ?? 'Posteingang';
        $postIsSentFolder = $postIsSentFolder ?? false;
        $postImapLive = $postImapLive ?? false;
        $postImapAsync = $postImapAsync ?? false;
        $postSearchQuery = $postSearchQuery ?? '';
        $postSearchContactId = $postSearchContactId ?? 0;
        $postSearchMode = $postSearchMode ?? false;
        $postLinkContext = $postLinkContext ?? [
            'contact' => null,
            'suggested' => null,
            'voucher' => null,
            'party_email' => '',
            'party_name' => '',
        ];
        $voucherLinkedMails = $voucherLinkedMails ?? [];
        $buchhaltungSection = $buchhaltungSection ?? MenuRegistry::buchhaltungSection($user);
        $registerkasseSection = $registerkasseSection ?? MenuRegistry::registerkasseSection($user);
        $cashLocations = $cashLocations ?? [];
        $cashLocationStatus = $cashLocationStatus ?? 'all';
        $cashLocationForm = $cashLocationForm ?? [];
        $cashLocationId = $cashLocationId ?? 0;
        $cashRegisters = $cashRegisters ?? [];
        $cashLocationOptions = $cashLocationOptions ?? [];
        $cashRegisterLocationId = $cashRegisterLocationId ?? 0;
        $cashRegisterForm = $cashRegisterForm ?? [];
        $cashRegisterId = $cashRegisterId ?? 0;
        $cashTseRows = $cashTseRows ?? [];
        $cashTseForm = $cashTseForm ?? [];
        $cashTseRegister = $cashTseRegister ?? [];
        $cashTseRegisterId = $cashTseRegisterId ?? 0;
        $cashTseOutages = $cashTseOutages ?? [];
        $cashTseOutageByRegister = $cashTseOutageByRegister ?? [];
        $cashOpenSessionsByRegister = $cashOpenSessionsByRegister ?? [];
        $cashReceipts = $cashReceipts ?? [];
        $cashReceipt = $cashReceipt ?? [];
        $cashReceiptLines = $cashReceiptLines ?? [];
        $cashReceiptPayments = $cashReceiptPayments ?? [];
        $cashReceiptRegister = $cashReceiptRegister ?? null;
        $cashReceiptEditLine = $cashReceiptEditLine ?? null;
        $cashReceiptRegisterId = $cashReceiptRegisterId ?? 0;
        $cashJournalReceipts = $cashJournalReceipts ?? [];
        $cashJournalRegisterId = $cashJournalRegisterId ?? 0;
        $cashJournalDate = $cashJournalDate ?? date('Y-m-d');
        $cashJournalDateFrom = $cashJournalDateFrom ?? $cashJournalDate;
        $cashJournalDateTo = $cashJournalDateTo ?? $cashJournalDate;
        $cashRegisterOptions = $cashRegisterOptions ?? [];
        $cashOpenRegisterOptions = $cashOpenRegisterOptions ?? [];
        $dienstleistungenSection = $dienstleistungenSection ?? MenuRegistry::dienstleistungenSection($user);
        $hrSection = $hrSection ?? MenuRegistry::hrSection($user);
        $lohnSection = $lohnSection ?? MenuRegistry::lohnSection($user);
        $warenwirtschaftSection = $warenwirtschaftSection ?? MenuRegistry::warenwirtschaftSection($user);
        $websiteSection = $websiteSection ?? MenuRegistry::websiteSection($user);
        $kommunikationSection = $kommunikationSection ?? MenuRegistry::kommunikationSection($user);
        $kdvSection = $kdvSection ?? MenuRegistry::kdvSection($user);
        $belegeFocus = $belegeFocus ?? '';
        $belegeFormFocus = $belegeFormFocus ?? '';
        $websitePageList = $websitePageList ?? [];
        $websitePageId = $websitePageId ?? null;
        $websiteMenuForm = $websiteMenuForm ?? ['items' => [['label' => '', 'url' => '']]];
        $websiteMenuSuggestions = $websiteMenuSuggestions ?? [];
        $websiteChromeForm = $websiteChromeForm ?? [];
        $websiteDesignForm = $websiteDesignForm ?? [];
        $chartOfAccountsConfig = $chartOfAccountsConfig ?? ChartOfAccountsSettings::forForm();
        $chartAccountCount = $chartAccountCount ?? 0;
        $chartCatalogCount = $chartCatalogCount ?? ChartAccountCatalog::catalogCount(ChartOfAccountsSettings::activeSkrType());
        $chartHintCount = $chartHintCount ?? ChartAccountRepository::countWithDetailedHints(ChartOfAccountsSettings::activeSkrType());
        $voucherSearch = $voucherSearch ?? '';
        $voucherPage = $voucherPage ?? 1;
        $voucherYear = $voucherYear ?? (int) date('Y');
        $voucherTypeFilter = $voucherTypeFilter ?? '';
        $voucherDocumentKindFilter = $voucherDocumentKindFilter ?? '';
        $voucherDocumentStatusFilter = $voucherDocumentStatusFilter ?? '';
        $voucherYears = $voucherYears ?? [(int) date('Y')];
        $voucherFileCounts = $voucherFileCounts ?? [];
        $voucherList = $voucherList ?? [
            'items' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 25,
            'total_pages' => 1,
            'gross_sum' => 0.0,
        ];
        $voucherBoard = $voucherBoard ?? [
            'section' => VoucherBelegeBoard::SECTION_ACTION,
            'status' => '',
            'invoice_kind' => '',
            'pay' => '',
            'actionable_only' => false,
            'contact_id' => 0,
            'contact_label' => '',
            'amount_min' => '',
            'amount_max' => '',
            'search' => '',
            'sections' => [],
            'chips' => [],
            'invoice_kind_chips' => [],
            'pay_chips' => [],
            'list' => $voucherList,
            'contacts' => [],
            'action_total' => 0,
        ];
        $voucherPeriod = $voucherPeriod ?? AccountingPeriodFilter::fromRequest(['year' => $voucherYear]);
        $voucherDraftCount = $voucherDraftCount ?? 0;
        $voucherImportPending = $voucherImportPending ?? [];
        $voucherImportReview = $voucherImportReview ?? [
            'items' => [],
            'total' => 0,
            'gap_filter' => VoucherImportReviewService::GAP_ANY,
            'status_filter' => VoucherImportReviewService::STATUS_OPEN,
            'gap_counts' => [
                'any' => 0,
                'contact' => 0,
                'amount' => 0,
                'date' => 0,
                'file' => 0,
            ],
            'status_counts' => [
                'open' => 0,
                'reviewed' => 0,
                'hidden' => 0,
            ],
        ];
        $voucherTableImportStaging = $voucherTableImportStaging ?? null;
        $voucherTableImportNeedsTreatAll = $voucherTableImportNeedsTreatAll ?? false;
        $voucherId = $voucherId ?? null;
        $transfersPrepared = $transfersPrepared ?? [];
        $transfersExecuted = $transfersExecuted ?? [];
        $openTransferId = $openTransferId ?? 0;
        $ledgerYear = $ledgerYear ?? (int) date('Y');
        $ledgerYears = $ledgerYears ?? [(int) date('Y')];
        $ledgerSearch = $ledgerSearch ?? '';
        $ledgerShowEmpty = $ledgerShowEmpty ?? false;
        $ledgerAccount = $ledgerAccount ?? '';
        $ledgerYearStatus = $ledgerYearStatus ?? 'open';
        $ledgerOverview = $ledgerOverview ?? ['accounts' => [], 'totals' => ['debit' => 0.0, 'credit' => 0.0, 'opening' => 0.0, 'balance' => 0.0]];
        $ledgerStatement = $ledgerStatement ?? ['account' => ['account_number' => '', 'name' => '', 'section' => ''], 'opening' => 0.0, 'rows' => [], 'closing' => 0.0, 'debit' => 0.0, 'credit' => 0.0];
        $jaYear = $jaYear ?? (int) date('Y');
        $jaPreview = $jaPreview ?? ['income' => 0.0, 'expense' => 0.0, 'result' => 0.0];
        $fiscalYears = $fiscalYears ?? [];
        $jaYearStatus = $jaYearStatus ?? 'open';
        $ledgerPostings = $ledgerPostings ?? [];
        $voucherChain = $voucherChain ?? ['documents' => [], 'current_id' => 0];
        $followUpKinds = $followUpKinds ?? [];
        $canReanimateOffer = $canReanimateOffer ?? false;
        $canCreateCreditNote = $canCreateCreditNote ?? false;
        $chainSummary = $chainSummary ?? null;
        $voucherMailConfigured = $voucherMailConfigured ?? MailSettings::isConfigured();
        $voucherMailCanSend = $voucherMailCanSend ?? false;
        $voucherMailTo = $voucherMailTo ?? '';
        $voucherMailSubject = $voucherMailSubject ?? '';
        $voucherMailIntro = $voucherMailIntro ?? '';
        $voucherDunningCanSend = $voucherDunningCanSend ?? false;
        $voucherDunningNextLevel = $voucherDunningNextLevel ?? 0;
        $voucherDunningNextLabel = $voucherDunningNextLabel ?? '';
        $voucherDunningFee = $voucherDunningFee ?? 0.0;
        $oposDirection = $oposDirection ?? '';
        $oposSearch = $oposSearch ?? '';
        $oposData = $oposData ?? ['items' => [], 'totals' => ['receivable' => 0.0, 'payable' => 0.0]];
        $datevExportYear = $datevExportYear ?? (int) date('Y');
        $datevExportSettings = $datevExportSettings ?? DatevExportSettings::forForm();
        $datevExtfPreview = $datevExtfPreview ?? null;
        $datevExtfHasPending = $datevExtfHasPending ?? false;
        $accountingPaymentSettings = $accountingPaymentSettings ?? AccountingPaymentSettings::forForm();
        $documentPresentationSettings = $documentPresentationSettings ?? DocumentPresentationSettings::forForm();
        $letterheadSettings = $letterheadSettings ?? LetterheadSettings::forForm();
        $letterheadCompany = $letterheadCompany ?? LetterheadSettings::resolvedCompany($letterheadSettings);
        $letterheadMissingMandatory = $letterheadMissingMandatory ?? LetterheadSettings::missingMandatoryFields($letterheadSettings);
        $letterheadCompliance = $letterheadCompliance ?? LetterheadSettings::complianceReport($letterheadSettings);
        $timeTrackingSettings = $timeTrackingSettings ?? TimeTrackingSettings::forForm();
        $orderFulfillmentSettings = $orderFulfillmentSettings ?? OrderFulfillmentSettings::forForm();
        $orderJobList = $orderJobList ?? [];
        $orderJobStatusFilter = $orderJobStatusFilter ?? '';
        $orderJobOwnOnly = $orderJobOwnOnly ?? false;
        $orderJobOwnLocked = $orderJobOwnLocked ?? false;
        $orderJobBoardColumns = $orderJobBoardColumns ?? OrderFulfillmentSettings::BOARD_COLUMN_KEYS;
        $orderJobFile = $orderJobFile ?? null;
        $orderJobCanOpenVoucher = $orderJobCanOpenVoucher ?? false;
        $orderJobCanOpenContact = $orderJobCanOpenContact ?? false;
        $orderJobCustomerTokenOnce = $orderJobCustomerTokenOnce ?? '';
        $orderPipelineList = $orderPipelineList ?? [];
        $orderPipelineFilter = $orderPipelineFilter ?? '';
        $orderPipelineCanOpenVoucher = $orderPipelineCanOpenVoucher ?? false;
        $payrollEmployerForm = $payrollEmployerForm ?? PayrollEmployerSettings::forForm();
        $recruitingPrivacyForm = $recruitingPrivacyForm ?? RecruitingPrivacySettings::forForm();
        $recruitingMailForm = $recruitingMailForm ?? RecruitingMailSettings::forForm();
        $xingRecruitingForm = $xingRecruitingForm ?? XingRecruitingSettings::forForm();
        $linkedinRecruitingForm = $linkedinRecruitingForm ?? LinkedInRecruitingSettings::forForm();
        $youtubePublishForm = $youtubePublishForm ?? YouTubePublishSettings::forForm();
        $linkedinPublishForm = $linkedinPublishForm ?? LinkedInPublishSettings::forForm();
        $instagramPublishForm = $instagramPublishForm ?? InstagramPublishSettings::forForm();
        $tiktokPublishForm = $tiktokPublishForm ?? TikTokPublishSettings::forForm();
        $datevExportYears = $datevExportYears ?? [(int) date('Y')];
        $cashYear = $cashYear ?? (int) date('Y');
        $cashYears = $cashYears ?? [(int) date('Y')];
        $cashEntries = $cashEntries ?? [];
        $cashTotals = $cashTotals ?? ['in' => 0.0, 'out' => 0.0, 'balance' => 0.0];
        $manualYear = $manualYear ?? (int) date('Y');
        $manualYears = $manualYears ?? [(int) date('Y')];
        $manualBatches = $manualBatches ?? [];
        $reportYear = $reportYear ?? (int) date('Y');
        $reportYears = $reportYears ?? [(int) date('Y')];
        $reportType = $reportType ?? 'guv';
        $balanceSheet = $balanceSheet ?? ['aktiva' => [], 'passiva' => [], 'totals' => ['aktiva' => 0.0, 'passiva' => 0.0], 'result' => 0.0];
        $profitLoss = $profitLoss ?? ['income' => [], 'expense' => [], 'totals' => ['income' => 0.0, 'expense' => 0.0, 'result' => 0.0]];
        $bankTransactionsOpen = $bankTransactionsOpen ?? [];
        $bankTransactionsGhosts = $bankTransactionsGhosts ?? [];
        $bankTransactionsMatched = $bankTransactionsMatched ?? [];
        $isAdmin = $isAdmin ?? RoleResolver::isAdmin($user);
        $kontakteReturnTo = $kontakteReturnTo ?? '';
        $kontakteSupplierNumberPreview = $kontakteSupplierNumberPreview ?? '';
        $isDraftVoucher = $isDraftVoucher ?? false;
        $websiteStatsSummary = $websiteStatsSummary ?? ['total' => 0, 'today' => 0, 'days7' => 0, 'days30' => 0];
        $websiteStatsByDay = $websiteStatsByDay ?? [];
        $websiteStatsTopPaths = $websiteStatsTopPaths ?? [];
        $websiteStatsTopReferrers = $websiteStatsTopReferrers ?? [];
        $websiteAnalyticsLinks = $websiteAnalyticsLinks ?? [];
        $websiteStatsDays = $websiteStatsDays ?? 30;
        $timeClockSummary = $timeClockSummary ?? null;
        $timeClockStatus = $timeClockStatus ?? null;
        $timeClockContactId = $timeClockContactId ?? null;
        $timeClockEmployeeLabel = $timeClockEmployeeLabel ?? '';
        $timeClockCanTeam = $timeClockCanTeam ?? false;
        $timeClockTeam = $timeClockTeam ?? [];
        $timeClockHasKioskPin = $timeClockHasKioskPin ?? false;
        $kioskPendingResets = $kioskPendingResets ?? [];
        $kioskStaffOptions = $kioskStaffOptions ?? [];
        $overtimeReminders = $overtimeReminders ?? ['violations' => []];
        $timeMonthReport = $timeMonthReport ?? null;
        $timeMonthYearMonth = $timeMonthYearMonth ?? date('Y-m');
        $timeMonthContactId = $timeMonthContactId ?? null;
        $timeMonthCanTeam = $timeMonthCanTeam ?? false;
        $timeMonthStaffOptions = $timeMonthStaffOptions ?? [];
        $timeKontoContactId = $timeKontoContactId ?? null;
        $timeKontoContactLabel = $timeKontoContactLabel ?? '';
        $timeKontoBalanceMinutes = $timeKontoBalanceMinutes ?? 0;
        $timeKontoLots = $timeKontoLots ?? [];
        $timeKontoCorrections = $timeKontoCorrections ?? [];
        $timeKontoReductions = $timeKontoReductions ?? [];
        $timeKontoStaffOptions = $timeKontoStaffOptions ?? [];
        $timeShiftTemplates = $timeShiftTemplates ?? [];
        $payrollWageTypes = $payrollWageTypes ?? [];
        $payrollWageTypeEdit = $payrollWageTypeEdit ?? null;
        $payrollWageCanEdit = $payrollWageCanEdit ?? false;
        $payrollRateSets = $payrollRateSets ?? [];
        $payrollRateSetView = $payrollRateSetView ?? null;
        $payrollRateParams = $payrollRateParams ?? [];
        $payrollRateCanEdit = $payrollRateCanEdit ?? false;
        $payrollRunMonth = $payrollRunMonth ?? date('Y-m');
        $payrollRuns = $payrollRuns ?? [];
        $payrollRun = $payrollRun ?? null;
        $payrollRunEmployees = $payrollRunEmployees ?? [];
        $payrollRunEvents = $payrollRunEvents ?? [];
        $payrollRunLinesByContact = $payrollRunLinesByContact ?? [];
        $payrollStaffOptions = $payrollStaffOptions ?? [];
        $payrollRunCanEdit = $payrollRunCanEdit ?? false;
        $payrollRunCanApprove = $payrollRunCanApprove ?? false;
        $payrollRunCanPostFibu = $payrollRunCanPostFibu ?? false;
        $payrollFibuLive = $payrollFibuLive ?? false;
        $payrollFibuMeta = $payrollFibuMeta ?? null;
        $payrollFibuPreview = $payrollFibuPreview ?? null;
        $payrollFibuPreviewError = $payrollFibuPreviewError ?? null;
        $payrollFibuShow = $payrollFibuShow ?? false;
        $payrollFibuRoleLabels = $payrollFibuRoleLabels ?? [];
        $payrollFibuChecklist = $payrollFibuChecklist ?? [];
        $lohnkontoYear = $lohnkontoYear ?? (int) date('Y');
        $lohnkontoContactId = $lohnkontoContactId ?? 0;
        $lohnkontoContactLabel = $lohnkontoContactLabel ?? '';
        $lohnkontoIncludeDrafts = $lohnkontoIncludeDrafts ?? false;
        $lohnkontoRows = $lohnkontoRows ?? [];
        $lohnkontoTotals = $lohnkontoTotals ?? [
            'gross_total' => 0.0, 'lst' => 0.0, 'sv_an' => 0.0, 'net_pay' => 0.0, 'count' => 0,
        ];
        $lohnkontoStaffOptions = $lohnkontoStaffOptions ?? [];
        $payrollCrmDocuments = $payrollCrmDocuments ?? [];
        $contactSignatures = $contactSignatures ?? [];
        $canUploadContactSignature = $canUploadContactSignature ?? false;
        $signatureOwnerMissing = $signatureOwnerMissing ?? false;
        $contactAkte = $contactAkte ?? null;
        $timeShiftTemplateEdit = $timeShiftTemplateEdit ?? null;
        $timeShiftWeekMonday = $timeShiftWeekMonday ?? date('Y-m-d');
        $timeShiftWeekDates = $timeShiftWeekDates ?? [];
        $timeShiftStaff = $timeShiftStaff ?? [];
        $timeShiftActiveTemplates = $timeShiftActiveTemplates ?? [];
        $timeShiftAssignmentMap = $timeShiftAssignmentMap ?? [];
        $arbeitsplanWeekMonday = $arbeitsplanWeekMonday ?? date('Y-m-d');
        $arbeitsplanWeekDates = $arbeitsplanWeekDates ?? [];
        $arbeitsplanEmployeeId = $arbeitsplanEmployeeId ?? 0;
        $arbeitsplanEmployeeName = $arbeitsplanEmployeeName ?? '';
        $arbeitsplanEmployeeOptions = $arbeitsplanEmployeeOptions ?? [];
        $arbeitsplanCanPickEmployee = $arbeitsplanCanPickEmployee ?? false;
        $arbeitsplanWindowsByDate = $arbeitsplanWindowsByDate ?? [];
        $arbeitsplanTableReady = $arbeitsplanTableReady ?? false;
        $timeVacContactId = $timeVacContactId ?? null;
        $timeVacContactLabel = $timeVacContactLabel ?? '';
        $timeVacYear = $timeVacYear ?? (int) date('Y');
        $timeVacBalance = $timeVacBalance ?? [];
        $timeVacOwnList = $timeVacOwnList ?? [];
        $timeVacPending = $timeVacPending ?? [];
        $timeVacStaffOptions = $timeVacStaffOptions ?? [];
        $timeVacEntContactId = $timeVacEntContactId ?? null;
        $timeVacEntBalance = $timeVacEntBalance ?? null;
        $timeVacCanTeam = $timeVacCanTeam ?? false;
        $timeVacCanApprove = $timeVacCanApprove ?? false;
        $timeAbsContactId = $timeAbsContactId ?? null;
        $timeAbsContactLabel = $timeAbsContactLabel ?? '';
        $timeAbsOwnList = $timeAbsOwnList ?? [];
        $timeAbsPending = $timeAbsPending ?? [];
        $timeAbsStaffOptions = $timeAbsStaffOptions ?? [];
        $timeAbsCanTeam = $timeAbsCanTeam ?? false;
        $timeAbsCanApprove = $timeAbsCanApprove ?? false;
        $timeAbsYearMonth = $timeAbsYearMonth ?? date('Y-m');
        $timeAbsCalendar = $timeAbsCalendar ?? null;
        $timeAbsAttachments = $timeAbsAttachments ?? [];
        $timeProvisionYear = $timeProvisionYear ?? (int) date('Y');
        $timeProvisionPreview = $timeProvisionPreview ?? [];
        $timeProvisionConfig = $timeProvisionConfig ?? [];
        $timeProvisionDraft = $timeProvisionDraft ?? null;
        $timeProvisionExistingBatchId = $timeProvisionExistingBatchId ?? null;
        $timeProvisionCanBook = $timeProvisionCanBook ?? false;
        $timePayrollYearMonth = $timePayrollYearMonth ?? date('Y-m');
        $timePayrollDataset = $timePayrollDataset ?? ['rows' => [], 'totals' => []];
        $timePayrollExports = $timePayrollExports ?? [];
        $timePayrollDatevSettings = $timePayrollDatevSettings ?? DatevExportSettings::defaults();
        $timePayrollDatevConfigured = $timePayrollDatevConfigured ?? false;
        $timePayrollAutoDownload = $timePayrollAutoDownload ?? false;
        $timeHoursImportErrors = $timeHoursImportErrors ?? [];
        $contactImportErrors = $contactImportErrors ?? [];
        $contactImportSonstigesRemaps = $contactImportSonstigesRemaps ?? [];
        $contactImportSonstigesConflicts = $contactImportSonstigesConflicts ?? [];
        $contactImportSonstigesStaffSuspects = $contactImportSonstigesStaffSuspects ?? [];
        $contactImportSonstigesSkipped = $contactImportSonstigesSkipped ?? [];
        $contactImportSonstigesReady = $contactImportSonstigesReady ?? false;
        $contactImportSonstigesReadyCount = $contactImportSonstigesReadyCount ?? 0;
        $contactImportSonstigesSummary = $contactImportSonstigesSummary ?? null;
        $contactImportSoftMatches = $contactImportSoftMatches ?? [];
        $contactImportSoftDecided = $contactImportSoftDecided ?? [];
        $contactImportSonstigesIdentities = $contactImportSonstigesIdentities ?? [];
        $recipeList = $recipeList ?? [];
        $recipeForm = $recipeForm ?? null;
        $recipeId = $recipeId ?? null;
        $recipeArticleOptions = $recipeArticleOptions ?? [];
        $recipeWorkCenterOptions = $recipeWorkCenterOptions ?? [];
        $recipeCalc = $recipeCalc ?? null;
        $recipeSnapshots = $recipeSnapshots ?? [];
        $recipeActuals = $recipeActuals ?? [];
        $recipeAuxiliaryMaterials = $recipeAuxiliaryMaterials ?? [];
        $workCenterList = $workCenterList ?? [];
        $machineCapacityProfiles = $machineCapacityProfiles ?? [];
        $machineMaintenancePlans = $machineMaintenancePlans ?? [];
        $machineMaintenanceLogs = $machineMaintenanceLogs ?? [];
        $machineBookingWindows = $machineBookingWindows ?? [];
        $machineRecipeOptions = $machineRecipeOptions ?? [];
        $machineBookingFilterWorkCenterId = $machineBookingFilterWorkCenterId ?? 0;
        $machineBookingFilterFrom = $machineBookingFilterFrom ?? '';
        $machineBookingFilterTo = $machineBookingFilterTo ?? '';
        $machineBookingEdit = $machineBookingEdit ?? null;
        $machineBookingCalendar = $machineBookingCalendar ?? null;
        $machineBookingCalMode = $machineBookingCalMode ?? 'month';
        $machineBookingCalYm = $machineBookingCalYm ?? date('Y-m');
        $machineBookingCalWeek = $machineBookingCalWeek ?? date('Y-m-d');
        $workCenterForm = $workCenterForm ?? null;
        $workCenterId = $workCenterId ?? null;
        $recipeCostRates = $recipeCostRates ?? null;
        $recipeCostRatesForm = $recipeCostRatesForm ?? null;
        $catalogFilter = $catalogFilter ?? 'all';
        $catalogSort = $catalogSort ?? '';
        $catalogSortDir = $catalogSortDir ?? 'asc';
        $catalogView = $catalogView ?? 'catalog';
        $catalogSearchQuery = $catalogSearchQuery ?? '';
        $catalogSearchNeedsQuery = $catalogSearchNeedsQuery ?? false;
        $catalogSearchMatchCount = $catalogSearchMatchCount ?? 0;
        $catalogSearchLimit = $catalogSearchLimit ?? ArticlePropertyRepository::CATALOG_SEARCH_LIMIT;
        $catalogFilterFields = $catalogFilterFields ?? [];
        $catalogFilterValues = $catalogFilterValues ?? [];
        $purchaseListOpen = $purchaseListOpen ?? [];
        $purchaseListOrdered = $purchaseListOrdered ?? [];
        $purchaseListIgnored = $purchaseListIgnored ?? [];
        $purchaseOrderArticleOptions = $purchaseOrderArticleOptions ?? [];
        $openOrderUrl = $openOrderUrl ?? '';
        $supplierContactOptions = $supplierContactOptions ?? [];
        $lagerView = $lagerView ?? 'overview';
        $academyView = $academyView ?? 'meine';
        $academyAreas = $academyAreas ?? [];
        $academyAssignments = $academyAssignments ?? [];
        $academyCatalog = $academyCatalog ?? [];
        $academyPendingHr = $academyPendingHr ?? [];
        $academyCourse = $academyCourse ?? null;
        $academyModule = $academyModule ?? null;
        $academyAssignment = $academyAssignment ?? null;
        $academySummary = $academySummary ?? null;
        $academyRulesAccepted = $academyRulesAccepted ?? false;
        $academyTierPlan = $academyTierPlan ?? AcademyTier::currentPlan();
        $canManageAcademy = $canManageAcademy ?? false;
        $canAcademyHr = $canAcademyHr ?? false;
        $academyAdminCourse = $academyAdminCourse ?? null;
        $academyAllCourses = $academyAllCourses ?? [];
        $academyUserOptions = $academyUserOptions ?? [];
        $academyAdminTab = $academyAdminTab ?? 'kurse';
        $academyDepartments = $academyDepartments ?? ($academyAreas ?? []);
        $academyCoursesByDepartment = $academyCoursesByDepartment ?? [];
        $academyAdminDepartmentId = $academyAdminDepartmentId ?? '';
        $academyDepartmentVideos = $academyDepartmentVideos ?? [];
        $academyAllVideos = $academyAllVideos ?? [];
        $academyCourseModuleIds = $academyCourseModuleIds ?? [];
        $academyAdminVideo = $academyAdminVideo ?? null;
        $academyLibraryVideos = $academyLibraryVideos ?? [];
        $academyCourseDepartmentIds = $academyCourseDepartmentIds ?? [];
        $academyModuleDepartmentIds = $academyModuleDepartmentIds ?? [];
        $stockItems = $stockItems ?? [];
        $stockList = $stockList ?? null;
        $stockMovements = $stockMovements ?? [];
        $stockMovementList = $stockMovementList ?? null;
        $stockInventories = $stockInventories ?? [];
        $giftVoucherPaged = $giftVoucherPaged ?? null;
        $complaintPaged = $complaintPaged ?? null;
        $recipePaged = $recipePaged ?? null;
        $websitePagePaged = $websitePagePaged ?? null;
        $websiteFormPaged = $websiteFormPaged ?? null;
        $websiteFormSubmissionsPaged = $websiteFormSubmissionsPaged ?? null;
        $cashReceiptsPaged = $cashReceiptsPaged ?? null;
        $cashJournalReceiptsPaged = $cashJournalReceiptsPaged ?? null;
        $oposPaged = $oposPaged ?? null;
        $cashEntriesPaged = $cashEntriesPaged ?? null;
        $bankTransactionsOpenPaged = $bankTransactionsOpenPaged ?? null;
        $bankTransactionsMatchedPaged = $bankTransactionsMatchedPaged ?? null;
        $manualBatchesPaged = $manualBatchesPaged ?? null;
        $auditEntriesPaged = $auditEntriesPaged ?? null;
        $kichelLogPaged = $kichelLogPaged ?? null;
        $jobApplicationsPaged = $jobApplicationsPaged ?? null;
        $customersPaged = $customersPaged ?? null;
        $timeVacOwnPaged = $timeVacOwnPaged ?? null;
        $timeVacPendingPaged = $timeVacPendingPaged ?? null;
        $timeAbsOwnPaged = $timeAbsOwnPaged ?? null;
        $timeAbsPendingPaged = $timeAbsPendingPaged ?? null;
        $timeAbsHrPaged = $timeAbsHrPaged ?? null;
        $timeProvisionRowsPaged = $timeProvisionRowsPaged ?? null;
        $academyAllVideosPaged = $academyAllVideosPaged ?? null;
        $academyAllCoursesPaged = $academyAllCoursesPaged ?? null;
        $jobApplications = $jobApplications ?? [];
        $auditEntries = $auditEntries ?? [];
        $kichelLogRows = $kichelLogRows ?? [];
        $callLogList = $callLogList ?? null;
        $videoList = $videoList ?? null;
        $videoAssets = $videoAssets ?? [];
        $youtubeConnected = $youtubeConnected ?? false;
        $linkedinConnected = $linkedinConnected ?? false;
        $instagramConnected = $instagramConnected ?? false;
        $tiktokConnected = $tiktokConnected ?? false;
        $stockOutboundVouchers = $stockOutboundVouchers ?? [];
        $activeInventory = $activeInventory ?? null;
        $activeInventoryLines = $activeInventoryLines ?? [];
        $websiteFormList = $websiteFormList ?? [];
        $websiteFormId = $websiteFormId ?? null;
        $websiteForm = $websiteForm ?? null;
        $websiteFormSubmissions = $websiteFormSubmissions ?? [];
        $websiteFormSubmission = $websiteFormSubmission ?? null;
        $websiteFormOptions = $websiteFormOptions ?? [];
        $crmUsers = $crmUsers ?? [];
        $allowedContactRoles = $allowedContactRoles ?? ContactAccessResolver::allowedContactRoleOptions($user);
        $canDeleteContact = $canDeleteContact ?? false;
        $companyEmployees = $companyEmployees ?? [];
        $employerForm = $employerForm ?? ContactCompanyLinkRepository::emptyEmployerForm();
        $employerLink = $employerLink ?? null;
        $companyContactOptions = $companyContactOptions ?? [];
        $personContactOptions = $personContactOptions ?? [];
        $websiteMaintenance = $websiteMaintenance ?? WebsiteMaintenanceSettings::config();
        $supportGrant = $supportGrant ?? null;
        $supportTokenOnce = $supportTokenOnce ?? null;
        $kdvSupportSessions = $kdvSupportSessions ?? [];
        $customer = $customer ?? null;
        $customers = $customers ?? [];
        $kdvOrgOptions = $kdvOrgOptions ?? [];
        $kdvFirmOptions = $kdvFirmOptions ?? [];
        $kdvReachabilityResult = $kdvReachabilityResult ?? null;
        $kdvCriticalErrorsResult = $kdvCriticalErrorsResult ?? null;
        $kdvLoginAttemptsResult = $kdvLoginAttemptsResult ?? null;
        $kdvHostingInvoices = $kdvHostingInvoices ?? [];
        $kdvCrmContact = $kdvCrmContact ?? null;
        $kdvFieldGapsResult = $kdvFieldGapsResult ?? null;
        $kdvProofGapsResult = $kdvProofGapsResult ?? null;
        $kdvCommunication = $kdvCommunication ?? [
            'contact_id' => 0,
            'calls' => [],
            'mails' => [],
            'documents' => [],
        ];
        $kdvSupportView = $kdvSupportView ?? [
            'url' => KdvSupportViewService::DEFAULT_URL,
            'source' => 'default',
        ];
        $predecessor = $predecessor ?? null;
        $umfirmForm = $umfirmForm ?? [];
        $umfirmChecklist = $umfirmChecklist ?? [];
        $rumpfOrg = $rumpfOrg ?? null;
        $rumpfFirms = $rumpfFirms ?? [];
        $rumpfPairs = $rumpfPairs ?? [];
        $rumpfOrgId = $rumpfOrgId ?? 0;
        $result = $result ?? null;
        $provisionGateError = $provisionGateError ?? null;
        $acqInput = $acqInput ?? null;
        $acqResult = $acqResult ?? null;
        $acqCompany = $acqCompany ?? null;
        $acqAreas = $acqAreas ?? null;
        $acqPresets = $acqPresets ?? null;
        $writerDocumentId = $writerDocumentId ?? null;
        $writerForm = $writerForm ?? null;
        $writerVersions = $writerVersions ?? [];
        $writerExportFormats = $writerExportFormats ?? null;
        $writerLinkContext = $writerLinkContext ?? null;
        $writerCanLinkVoucher = $writerCanLinkVoucher ?? false;
        $writerDocumentList = $writerDocumentList ?? [
            'items' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 10,
            'total_pages' => 1,
            'per_page_key' => WriterDocumentRepository::DEFAULT_PER_PAGE,
        ];
        $writerStatusFilter = $writerStatusFilter ?? '';
        $writerContactFilter = $writerContactFilter ?? 0;
        $writerFilterContact = $writerFilterContact ?? null;
        $giftVoucherList = $giftVoucherList ?? [];
        $giftVoucherForm = $giftVoucherForm ?? null;
        $giftVoucherId = $giftVoucherId ?? null;
        $giftFormMode = $giftFormMode ?? 'new';
        $giftFlyerTemplates = $giftFlyerTemplates ?? [];
        $giftFlyerTemplate = $giftFlyerTemplate ?? null;
        $flyerTemplateList = $flyerTemplateList ?? [];
        $flyerTemplateForm = $flyerTemplateForm ?? null;
        $flyerTemplateId = $flyerTemplateId ?? null;
        $flyerTemplateMode = $flyerTemplateMode ?? 'list';
        $flyerGift = $flyerGift ?? null;
        $flyerPrint = $flyerPrint ?? null;
        $companyName = $companyName ?? '';
        $companyLogoUrl = $companyLogoUrl ?? '';
        $complaintList = $complaintList ?? [];
        $complaintForm = $complaintForm ?? null;
        $complaintId = $complaintId ?? null;
        $complaintEvents = $complaintEvents ?? [];
        $complaintAttachments = $complaintAttachments ?? [];
        $complaintContactLabel = $complaintContactLabel ?? '';
        $complaintVoucherLabel = $complaintVoucherLabel ?? '';

        View::render('layout/app', compact(
            'title',
            'user',
            'navMode',
            'departments',
            'contentTemplate',
            'area',
            'dept',
            'menuItems',
            'settingsItem',
            'dienstleistungenSection',
            'hrSection',
            'lohnSection',
            'warenwirtschaftSection',
            'buchhaltungSection',
            'registerkasseSection',
            'websiteSection',
            'kommunikationSection',
            'kdvSection',
            'belegeFocus',
            'belegeFormFocus',
            'currentPage',
            'cashLocations',
            'cashLocationStatus',
            'cashLocationForm',
            'cashLocationId',
            'cashRegisters',
            'cashLocationOptions',
            'cashRegisterLocationId',
            'cashRegisterForm',
            'cashRegisterId',
            'cashTseRows',
            'cashTseForm',
            'cashTseRegister',
            'cashTseRegisterId',
            'cashTseOutages',
            'cashTseOutageByRegister',
            'cashOpenSessionsByRegister',
            'cashReceipts',
            'cashReceipt',
            'cashReceiptLines',
            'cashReceiptPayments',
            'cashReceiptRegister',
            'cashReceiptEditLine',
            'cashReceiptRegisterId',
            'cashJournalReceipts',
            'cashJournalRegisterId',
            'cashJournalDate',
            'cashJournalDateFrom',
            'cashJournalDateTo',
            'cashRegisterOptions',
            'cashOpenRegisterOptions',
            'settingsNav',
            'settingsSelection',
            'flash',
            'dbConfig',
            'dbConnected',
            'backupInfo',
            'mailConfig',
            'mailReady',
            'mailRecent',
            'mailAddressConfig',
            'postboxes',
            'postboxMemberOptions',
            'kasConfigured',
            'postMailboxes',
            'postInbox',
            'postMailboxFilter',
            'postUnreadCount',
            'postMessage',
            'postCompose',
            'postComposeForm',
            'postListMode',
            'postMailboxCards',
            'postHasMore',
            'postPageNum',
            'postPageCount',
            'postPageLimit',
            'postPerPageKey',
            'postTotalCount',
            'postSendableMailboxes',
            'postFolder',
            'postFolders',
            'postFolderLabel',
            'postIsSentFolder',
            'postImapLive',
            'postImapAsync',
            'postSearchQuery',
            'postSearchContactId',
            'postSearchMode',
            'postLinkContext',
            'postUiConfig',
            'ctiConfig',
            'callLog',
            'callLogList',
            'telefonDial',
            'videoList',
            'videoAssets',
            'youtubeConnected',
            'linkedinConnected',
            'instagramConnected',
            'tiktokConnected',
            'videoAsset',
            'publishJobs',
            'latestYoutubePost',
            'latestLinkedinPost',
            'latestInstagramPost',
            'latestTiktokPost',
            'voucherLinkedMails',
            'smtpTestReport',
            'appearanceConfig',
            'crmThemeConfig',
            'departmentsData',
            'departmentEmployees',
            'departmentStaffContacts',
            'lagerStrukturTab',
            'stockPurchaseForm',
            'amazonBusinessForm',
            'stockLocations',
            'stockHalls',
            'stockShelves',
            'stockLocationOptions',
            'stockPlaces',
            'calendarTeamTab',
            'calendarAreas',
            'calendarEmployees',
            'calendarAbsences',
            'calendarLinkUsers',
            'calendarDepartmentOptions',
            'calendarLinkContacts',
            'calendarDepartmentSuggestions',
            'calendarWorkingHours',
            'calendarAppearanceConfig',
            'calendarEmbedConfig',
            'calendarArticles',
            'catalogFilter',
            'catalogSort',
            'catalogSortDir',
            'catalogView',
            'catalogSearchQuery',
            'catalogSearchNeedsQuery',
            'catalogSearchMatchCount',
            'catalogSearchLimit',
            'catalogFilterFields',
            'catalogFilterValues',
            'purchaseListOpen',
            'purchaseListOrdered',
            'purchaseListIgnored',
            'purchaseOrderArticleOptions',
            'openOrderUrl',
            'supplierContactOptions',
            'lagerView',
            'academyView',
            'academyAreas',
            'academyAssignments',
            'academyCatalog',
            'academyPendingHr',
            'academyCourse',
            'academyModule',
            'academyAssignment',
            'academySummary',
            'academyRulesAccepted',
            'academyTierPlan',
            'canManageAcademy',
            'canAcademyHr',
            'academyAdminCourse',
            'academyAllCourses',
            'academyUserOptions',
            'academyAdminTab',
            'academyDepartments',
            'academyCoursesByDepartment',
            'academyAdminDepartmentId',
            'academyDepartmentVideos',
            'academyAllVideos',
            'academyCourseModuleIds',
            'academyAdminVideo',
            'academyLibraryVideos',
            'academyCourseDepartmentIds',
            'academyModuleDepartmentIds',
            'stockItems',
            'stockList',
            'stockMovements',
            'stockMovementList',
            'stockInventories',
            'stockOutboundVouchers',
            'activeInventory',
            'activeInventoryLines',
            'companyConfig',
            'companyExtended',
            'taxAdvisorConfig',
            'taxAdvisorCompanyOptions',
            'elsterConfig',
            'tseConfig',
            'cashRegisterFiBuConfig',
            'legalProductsConfig',
            'ldapConfig',
            'accountingPaymentSettings',
            'documentPresentationSettings',
            'letterheadSettings',
            'letterheadCompany',
            'letterheadMissingMandatory',
            'letterheadCompliance',
            'timeTrackingSettings',
            'orderFulfillmentSettings',
            'orderJobList',
            'orderJobStatusFilter',
            'orderJobOwnOnly',
            'orderJobOwnLocked',
            'orderJobBoardColumns',
            'orderJobFile',
            'orderJobCanOpenVoucher',
            'orderJobCanOpenContact',
            'orderJobCustomerTokenOnce',
            'orderJobOverview',
            'orderJobCanExportCsv',
            'orderPipelineList',
            'orderPipelineFilter',
            'orderPipelineCanOpenVoucher',
            'payrollEmployerForm',
            'chartOfAccountsConfig',
            'chartAccountCount',
            'chartCatalogCount',
            'chartHintCount',
            'voucherList',
            'voucherBoard',
            'voucherPeriod',
            'voucherSearch',
            'voucherPage',
            'voucherYear',
            'voucherTypeFilter',
            'voucherDocumentKindFilter',
            'voucherDocumentStatusFilter',
            'voucherDraftCount',
            'voucherImportPending',
            'voucherImportReview',
            'voucherTableImportStaging',
            'voucherTableImportNeedsTreatAll',
            'importFreigabeItems',
            'voucherYears',
            'voucherFileCounts',
            'voucherId',
            'transfersPrepared',
            'transfersExecuted',
            'openTransferId',
            'ledgerYear',
            'ledgerYears',
            'ledgerSearch',
            'ledgerShowEmpty',
            'ledgerAccount',
            'ledgerYearStatus',
            'ledgerOverview',
            'ledgerStatement',
            'ledgerPostings',
            'voucherChain',
            'followUpKinds',
            'canReanimateOffer',
            'canCreateCreditNote',
            'chainSummary',
            'voucherMailConfigured',
            'voucherMailCanSend',
            'voucherMailTo',
            'voucherMailSubject',
            'voucherMailIntro',
            'voucherDunningCanSend',
            'voucherDunningNextLevel',
            'voucherDunningNextLabel',
            'voucherDunningFee',
            'oposDirection',
            'oposSearch',
            'oposData',
            'datevExportYear',
            'datevExportSettings',
            'datevExportYears',
            'datevExtfPreview',
            'datevExtfHasPending',
            'cashYear',
            'cashYears',
            'cashEntries',
            'cashTotals',
            'manualYear',
            'manualYears',
            'manualBatches',
            'reportYear',
            'reportYears',
            'reportType',
            'balanceSheet',
            'profitLoss',
            'bankTransactionsOpen',
            'bankTransactionsGhosts',
            'bankTransactionsMatched',
            'jaYear',
            'jaPreview',
            'fiscalYears',
            'jaYearStatus',
            'acqInput',
            'acqResult',
            'acqCompany',
            'acqAreas',
            'acqPresets',
            'isAdmin',
            'numberRangeType',
            'numberRangeDoc',
            'numberRangeTypes',
            'numberRangeHistory',
            'calendarEmailTemplates',
            'notificationTemplateData',
            'emailLayout',
            'calendarNotificationDelivery',
            'canEdit',
            'sidebarItems',
            'crmUsers',
            'contactList',
            'hilfeSearch',
            'hilfeEntries',
            'hilfeCatalogEmpty',
            'hilfeEntryId',
            'hilfeEntry',
            'hilfeCareAllowed',
            'hilfeFromMask',
            'noticeEntries',
            'noticeSavesAck',
            'contactSearch',
            'contactRoleFilter',
            'contactPage',
            'contactSort',
            'contactSortDir',
            'bookingList',
            'bookingSearch',
            'bookingPeriodFilter',
            'bookingPage',
            'bookingSort',
            'bookingSortDir',
            'jobSort',
            'jobSortDir',
            'jobAppSort',
            'jobAppSortDir',
            'giftSort',
            'giftSortDir',
            'videoSort',
            'videoSortDir',
            'lagerSort',
            'lagerSortDir',
            'kdvSort',
            'kdvSortDir',
            'mediaSort',
            'mediaSortDir',
            'writerSort',
            'writerSortDir',
            'recipeSort',
            'recipeSortDir',
            'complaintSort',
            'complaintSortDir',
            'websiteSort',
            'websiteSortDir',
            'contactId',
            'contact',
            'form',
            'formError',
            'hrDepartments',
            'hrTeams',
            'canManageTeams',
            'teamId',
            'employeeContactOptions',
            'canEditTeam',
            'readOnly',
            'departmentOptions',
            'contactTeams',
            'bankAccounts',
            'employeeData',
            'employeeFiles',
            'showEmployeeFields',
            'payrollWageAssignments',
            'payrollWageTypeOptions',
            'contactSignatures',
            'canUploadContactSignature',
            'signatureOwnerMissing',
            'staffAccessStatus',
            'staffAccessHasMailbox',
            'contactAkte',
            'allowedContactRoles',
            'canDeleteContact',
            'companyEmployees',
            'employerForm',
            'employerLink',
            'companyContactOptions',
            'personContactOptions',
            'kontakteReturnTo',
            'kontakteSupplierNumberPreview',
            'isDraftVoucher',
            'websitePageList',
            'websiteMaintenance',
            'supportGrant',
            'supportTokenOnce',
            'kdvSupportSessions',
            'customer',
            'customers',
            'kdvOrgOptions',
            'kdvFirmOptions',
            'kdvCrmContact',
            'kdvFieldGapsResult',
            'kdvProofGapsResult',
            'kdvReachabilityResult',
            'kdvCriticalErrorsResult',
            'kdvLoginAttemptsResult',
            'kdvHostingInvoices',
            'kdvCommunication',
            'kdvSupportView',
            'predecessor',
            'umfirmForm',
            'umfirmChecklist',
            'rumpfOrg',
            'rumpfFirms',
            'rumpfPairs',
            'rumpfOrgId',
            'result',
            'provisionGateError',
            'websitePageId',
            'websiteFormList',
            'websiteFormId',
            'websiteForm',
            'websiteFormSubmissions',
            'websiteFormSubmission',
            'websiteFormOptions',
            'websiteMenuForm',
            'websiteMenuSuggestions',
            'websiteChromeForm',
            'websiteDesignForm',
            'websiteStatsSummary',
            'websiteStatsByDay',
            'websiteStatsTopPaths',
            'websiteStatsTopReferrers',
            'websiteAnalyticsLinks',
            'websiteStatsDays',
            'bookingId',
            'booking',
            'bookingArticleOptions',
            'bookingEmployeeOptions',
            'mediaList',
            'mediaItem',
            'mediaIsNew',
            'timeClockSummary',
            'timeClockStatus',
            'timeClockContactId',
            'timeClockEmployeeLabel',
            'timeClockCanTeam',
            'timeClockTeam',
            'timeClockHasKioskPin',
            'kioskPendingResets',
            'kioskStaffOptions',
            'overtimeReminders',
            'timeMonthReport',
            'timeMonthYearMonth',
            'timeMonthContactId',
            'timeMonthCanTeam',
            'timeMonthStaffOptions',
            'timeKontoContactId',
            'timeKontoContactLabel',
            'timeKontoBalanceMinutes',
            'timeKontoLots',
            'timeKontoCorrections',
            'timeKontoReductions',
            'timeKontoStaffOptions',
            'timeShiftTemplates',
            'timeShiftTemplateEdit',
            'timeShiftWeekMonday',
            'timeShiftWeekDates',
            'timeShiftStaff',
            'timeShiftActiveTemplates',
            'arbeitsplanWeekMonday',
            'arbeitsplanWeekDates',
            'arbeitsplanEmployeeId',
            'arbeitsplanEmployeeName',
            'arbeitsplanEmployeeOptions',
            'arbeitsplanCanPickEmployee',
            'arbeitsplanWindowsByDate',
            'arbeitsplanTableReady',
            'payrollWageTypes',
            'payrollWageTypeEdit',
            'payrollWageCanEdit',
            'payrollRateSets',
            'payrollRateSetView',
            'payrollRateParams',
            'payrollRateCanEdit',
            'payrollRunMonth',
            'payrollRuns',
            'payrollRun',
            'payrollRunEmployees',
            'payrollRunEvents',
            'payrollRunLinesByContact',
            'payrollStaffOptions',
            'payrollRunCanEdit',
            'payrollRunCanApprove',
            'payrollRunCanPostFibu',
            'payrollFibuLive',
            'payrollFibuMeta',
            'payrollFibuPreview',
            'payrollFibuPreviewError',
            'payrollFibuShow',
            'payrollFibuRoleLabels',
            'payrollFibuChecklist',
            'lohnkontoYear',
            'lohnkontoContactId',
            'lohnkontoContactLabel',
            'lohnkontoIncludeDrafts',
            'lohnkontoRows',
            'lohnkontoTotals',
            'lohnkontoStaffOptions',
            'payrollCrmDocuments',
            'timeShiftAssignmentMap',
            'timeVacContactId',
            'timeVacContactLabel',
            'timeVacYear',
            'timeVacBalance',
            'timeVacOwnList',
            'timeVacPending',
            'timeVacStaffOptions',
            'timeVacEntContactId',
            'timeVacEntBalance',
            'timeVacCanTeam',
            'timeVacCanApprove',
            'timeAbsContactId',
            'timeAbsContactLabel',
            'timeAbsOwnList',
            'timeAbsPending',
            'timeAbsStaffOptions',
            'timeAbsCanTeam',
            'timeAbsCanApprove',
            'timeAbsYearMonth',
            'timeAbsCalendar',
            'timeAbsAttachments',
            'timeProvisionYear',
            'timeProvisionPreview',
            'timeProvisionConfig',
            'timeProvisionDraft',
            'timeProvisionExistingBatchId',
            'timeProvisionCanBook',
            'timePayrollYearMonth',
            'timePayrollDataset',
            'timePayrollExports',
            'timePayrollDatevSettings',
            'timePayrollDatevConfigured',
            'timePayrollAutoDownload',
            'timeHoursImportErrors',
            'contactImportErrors',
            'contactImportSonstigesRemaps',
            'contactImportSonstigesConflicts',
            'contactImportSonstigesStaffSuspects',
            'contactImportSonstigesSkipped',
            'contactImportSonstigesReady',
            'contactImportSonstigesReadyCount',
            'contactImportSonstigesSummary',
            'contactImportSoftMatches',
            'contactImportSoftDecided',
            'contactImportSonstigesIdentities',
            'recipeList',
            'recipeForm',
            'recipeId',
            'recipeArticleOptions',
            'recipeWorkCenterOptions',
            'recipeCalc',
            'recipeSnapshots',
            'recipeActuals',
            'recipeAuxiliaryMaterials',
            'workCenterList',
            'machineCapacityProfiles',
            'machineMaintenancePlans',
            'machineMaintenanceLogs',
            'machineBookingWindows',
            'machineRecipeOptions',
            'machineBookingFilterWorkCenterId',
            'machineBookingFilterFrom',
            'machineBookingFilterTo',
            'machineBookingEdit',
            'machineBookingCalendar',
            'machineBookingCalMode',
            'machineBookingCalYm',
            'machineBookingCalWeek',
            'workCenterForm',
            'workCenterId',
            'recipeCostRates',
            'recipeCostRatesForm',
            'formError',
            'writerDocumentId',
            'writerForm',
            'writerVersions',
            'writerExportFormats',
            'writerLinkContext',
            'writerCanLinkVoucher',
            'writerDocumentList',
            'writerStatusFilter',
            'writerContactFilter',
            'writerFilterContact',
            'giftVoucherList',
            'giftVoucherPaged',
            'giftVoucherForm',
            'giftVoucherId',
            'giftFormMode',
            'giftFlyerTemplates',
            'giftFlyerTemplate',
            'flyerTemplateList',
            'flyerTemplateForm',
            'flyerTemplateId',
            'flyerTemplateMode',
            'flyerGift',
            'flyerPrint',
            'companyName',
            'companyLogoUrl',
            'complaintList',
            'complaintPaged',
            'complaintForm',
            'complaintId',
            'complaintEvents',
            'complaintAttachments',
            'complaintContactLabel',
            'complaintVoucherLabel',
            'recipePaged',
            'websitePagePaged',
            'websiteFormPaged',
            'websiteFormSubmissionsPaged',
            'cashReceiptsPaged',
            'cashJournalReceiptsPaged',
            'oposPaged',
            'cashEntriesPaged',
            'bankTransactionsOpenPaged',
            'bankTransactionsMatchedPaged',
            'manualBatchesPaged',
            'auditEntriesPaged',
            'kichelLogPaged',
            'jobApplicationsPaged',
            'jobApplications',
            'auditEntries',
            'kichelLogRows',
            'customersPaged',
            'timeVacOwnPaged',
            'timeVacPendingPaged',
            'timeAbsOwnPaged',
            'timeAbsPendingPaged',
            'timeAbsHrPaged',
            'timeProvisionRowsPaged',
            'academyAllVideosPaged',
            'academyAllCoursesPaged',
        ));
        break;

    default:
        // Public website pages: try to match slug
        $slug = ltrim($path, '/');

        if (
            !Database::isConfigured()
            && !AuthService::check()
            && strcasecmp($slug, 'login') !== 0
            && !str_starts_with($slug, 'assets/')
        ) {
            WebsiteMaintenanceSettings::renderPlaceholderMaintenance();
        }

        if (
            Database::isConfigured()
            && WebsiteMaintenanceSettings::isActive()
            && !AuthService::check()
            && $slug !== ''
            && strcasecmp($slug, 'login') !== 0
            && !str_starts_with($slug, 'api/')
            && !str_starts_with($slug, 'assets/')
            && !str_starts_with($slug, 'app/media')
            && $slug !== 'support-zugang'
        ) {
            WebsiteMaintenanceSettings::renderAndExit();
        }

        $publicPage = ($slug !== '' && Database::isConfigured()) ? WebsitePageRepository::findBySlug($slug) : null;

        // Homepage: '/' for non-authenticated users → show startseite if published
        if ($publicPage === null && $path === '/' && !AuthService::check() && Database::isConfigured()) {
            $publicPage = WebsitePageRepository::findHomepage();
        }

        if ($publicPage !== null) {
            $chrome = WebsiteSettings::chrome();
            $menu = WebsiteSettings::publicMenu();
            $design = WebsiteSettings::design();
            View::render('website-public', [
                'page' => LegalPagePublicHelper::enrichPage($publicPage, false),
                'chrome' => $chrome,
                'menu' => $menu,
                'design' => $design,
            ]);
        } else {
            http_response_code(404);
            if (AuthService::check()) {
                header('Location: /app', true, 302);
            } else {
                View::render('offline');
            }
        }
        break;
}

