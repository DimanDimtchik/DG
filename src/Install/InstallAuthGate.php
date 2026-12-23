<?php
declare(strict_types=1);

/**
 * Auth-Gate und Resume-Helfer für /install.php.
 *
 * @see docs/INSTALL-AUTH-REST-PLAN.md
 */
final class InstallAuthGate
{
    public const CONTINUE_PATH = '/install.php';
    public const NOTICE_PAGE = '/app?page=vorankuendigung';

    /**
     * Session-Name wie Login/App::boot.
     *
     * App::config liest shared config/app.php. Instanz-app.local.php wird dort
     * derzeit nicht gemerged — ein abweichender Name in der Local darf den
     * Installer deshalb nicht von der Login-Session trennen.
     */
    public static function resolveSessionName(): string
    {
        $default = 'dg_crm_session';
        if (!class_exists('App', false) && defined('DG_ROOT')) {
            $appFile = DG_ROOT . '/src/App.php';
            if (is_readable($appFile)) {
                require_once $appFile;
            }
        }
        if (class_exists('App', false)) {
            try {
                $name = trim((string) App::config('session_name', $default));
                if ($name !== '') {
                    return $name;
                }
            } catch (Throwable) {
                // Fallback: gleicher Standard wie App::boot.
            }
        }

        return $default;
    }

    /**
     * App-Config laden ohne LicenseGuard/Firewall (Installer darf vor Lizenz laufen).
     */
    public static function bootConfigOnly(): void
    {
        if (!defined('DG_ROOT')) {
            throw new RuntimeException('DG_ROOT fehlt.');
        }
        require_once DG_ROOT . '/src/App.php';
        App::reloadConfig();
        if (class_exists('Database')) {
            Database::reset();
        }
    }

    public static function currentAdmin(): ?User
    {
        if (!class_exists('AuthService') || !AuthService::check()) {
            return null;
        }
        $user = AuthService::user();
        if ($user === null || !RoleResolver::isAdmin($user)) {
            return null;
        }

        return $user;
    }

    /**
     * Nach Login/Aktivierung: Install fortsetzen?
     */
    public static function shouldContinueInstall(?User $user = null): bool
    {
        if (InstallOwnerBootstrap::isInstalled()) {
            return false;
        }
        $user ??= AuthService::user();
        if ($user === null || !RoleResolver::isAdmin($user)) {
            return false;
        }
        // Nur wenn Instanz wirklich noch im Install-Pfad ist (Local oder Marker/Owner)
        return InstallOwnerBootstrap::requiresAuthGate() || InstallOwnerBootstrap::hasOwnerUser();
    }

    public static function continueUrl(): string
    {
        return self::CONTINUE_PATH;
    }

    public static function loginUrlWithContinue(): string
    {
        return '/login?continue=' . rawurlencode(self::CONTINUE_PATH);
    }

    /**
     * Sichere continue-URL nur für Install-Pfad (Open-Redirect vermeiden).
     */
    public static function sanitizeContinue(?string $continue): ?string
    {
        $continue = trim((string) $continue);
        if ($continue === self::CONTINUE_PATH || $continue === '/install.php') {
            return self::CONTINUE_PATH;
        }

        return null;
    }

    /**
     * Ziel nach erfolgreicher Anmeldung / Konto-Aktivierung.
     */
    public static function postAuthRedirect(User $user, ?string $continue = null): string
    {
        $safeContinue = self::sanitizeContinue($continue);
        if ($safeContinue !== null && self::shouldContinueInstall($user)) {
            return $safeContinue;
        }
        if (self::shouldContinueInstall($user)) {
            return self::CONTINUE_PATH;
        }

        $home = RoleResolver::homePath($user);
        if (!self::shouldInterruptForNotice($user)) {
            return $home;
        }

        AuthService::rememberNoticeTarget($home);

        return self::NOTICE_PAGE;
    }

    /**
     * Mitarbeiter und Support sehen ungelesene Meldungen. Kundenkonten nicht.
     * Die offene Einrichtung bleibt vor der Vorankündigung.
     */
    public static function shouldInterruptForNotice(User $user): bool
    {
        if (self::shouldContinueInstall($user)) {
            return false;
        }

        return self::noticeEntries($user) !== [];
    }

    public static function noticeAudience(User $user): bool
    {
        if (RoleResolver::isCustomer($user)) {
            return false;
        }

        if (class_exists('SupportSession') && SupportSession::isActive()) {
            return true;
        }

        return RoleResolver::isStaff($user);
    }

    /**
     * @return list<array{id: string, datum: string, titel: string, text: string, ziel_text: string, ziel_href: string}>
     */
    public static function noticeEntries(User $user): array
    {
        if (!self::noticeAudience($user)) {
            return [];
        }

        try {
            if (class_exists('SupportSession') && SupportSession::isActive()) {
                return class_exists('NoticeCatalog') ? NoticeCatalog::all() : [];
            }
            if (!class_exists('NoticeAckStore') || $user->id < 1) {
                return [];
            }

            return NoticeAckStore::unreadForUser($user->id);
        } catch (Throwable) {
            return [];
        }
    }

    public static function noticeHrefAllowed(string $href, User $user): bool
    {
        $href = trim($href);
        if ($href === '' || !str_starts_with($href, '/') || str_starts_with($href, '//') || str_contains($href, '\\')) {
            return false;
        }
        if ($href === '/app') {
            return RoleResolver::isStaff($user);
        }
        if (!class_exists('HelpCatalog')) {
            return false;
        }

        return HelpCatalog::careHrefAllowed($href, $user);
    }

    public static function safeNoticeReturn(?string $target, User $user): string
    {
        $fallback = RoleResolver::homePath($user);
        $target = trim((string) $target);
        if ($target === '' || !str_starts_with($target, '/') || str_starts_with($target, '//')) {
            return $fallback;
        }
        if (str_contains($target, '\\') || str_contains($target, "\n") || str_contains($target, "\r")) {
            return $fallback;
        }

        $path = parse_url($target, PHP_URL_PATH);
        if ($path !== '/app' && $path !== self::CONTINUE_PATH) {
            return $fallback;
        }
        if (str_contains($target, 'page=vorankuendigung')) {
            return $fallback;
        }

        return $target;
    }

    public static function currentAppTarget(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/app');
        $path = parse_url($uri, PHP_URL_PATH);
        $query = parse_url($uri, PHP_URL_QUERY);
        if (!is_string($path) || $path === '') {
            return '/app';
        }
        if ($path !== '/app' && $path !== self::CONTINUE_PATH) {
            return '/app';
        }

        return is_string($query) && $query !== '' ? $path . '?' . $query : $path;
    }

    /**
     * HTML-Gate für unauthentifizierte Aufrufe (kein Wizard).
     */
    public static function renderGateHtml(string $reason = ''): string
    {
        if (class_exists('UiLocale')) {
            UiLocale::boot();
        }
        $loginUrl = htmlspecialchars(self::loginUrlWithContinue(), ENT_QUOTES, 'UTF-8');
        $defaultReason = 'Bitte melden Sie sich an. Den Zugang erhalten Sie über die Einladungs-E-Mail '
            . '(Passwort festlegen). Danach setzen Sie die Einrichtung fort.';
        $reasonText = $reason !== ''
            ? (class_exists('PublicUiText') ? PublicUiText::message($reason) : $reason)
            : (class_exists('PublicUiText') ? PublicUiText::shown($defaultReason) : $defaultReason);
        $reasonHtml = '<p>' . htmlspecialchars($reasonText, ENT_QUOTES, 'UTF-8') . '</p>';
        $lang = class_exists('UiLocale') ? htmlspecialchars(UiLocale::htmlLang(), ENT_QUOTES, 'UTF-8') : 'de';
        $t = static function (string $german): string {
            return class_exists('PublicUiText') ? PublicUiText::shown($german) : $german;
        };

        return '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . htmlspecialchars($t('Einrichtung — Anmeldung nötig'), ENT_QUOTES, 'UTF-8') . '</title>'
            . '<style>
body{font-family:system-ui,sans-serif;background:#f1f5f9;margin:0;padding:2rem;color:#0f172a}
.card{max-width:480px;margin:3rem auto;background:#fff;border-radius:10px;padding:2rem;box-shadow:0 1px 3px rgba(0,0,0,.08)}
h1{font-size:1.35rem;margin:0 0 1rem}
p{line-height:1.5;color:#334155}
.btn{display:inline-block;margin-top:1rem;padding:.75rem 1.25rem;background:#2563eb;color:#fff;text-decoration:none;border-radius:6px;font-weight:600}
.hint{font-size:.85rem;color:#64748b;margin-top:1.25rem}
</style></head><body><div class="card">'
            . '<h1>' . htmlspecialchars($t('Anmeldung für die Einrichtung'), ENT_QUOTES, 'UTF-8') . '</h1>'
            . $reasonHtml
            . '<p><a class="btn" href="' . $loginUrl . '">' . htmlspecialchars($t('Zur Anmeldung'), ENT_QUOTES, 'UTF-8') . '</a></p>'
            . '<p class="hint">' . htmlspecialchars($t(
                'Sie können die Einrichtung jederzeit unterbrechen und später nach der Anmeldung fortsetzen. Ein Abbruch hinterlässt keine kaputte Installation.'
            ), ENT_QUOTES, 'UTF-8') . '</p>'
            . '</div></body></html>';
    }
}
