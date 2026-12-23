<?php
declare(strict_types=1);

/**
 * Session-basierte CRM-Authentifizierung (Login, Logout, aktueller Benutzer).
 */
final class AuthService
{
    private const SESSION_KEY = 'dg_user_id';
    private const NOTICE_TARGET_KEY = 'dg_notice_target';
    private const NOTICE_LEFT_KEY = 'dg_notice_left';

    /**
     * Versucht Anmeldung mit Benutzername/E-Mail und Passwort.
     *
     * @return bool|string true bei Erfolg, false bei falschen Zugangsdaten, string bei Sperre.
     */
    public static function attempt(string $username, string $password): bool|string
    {
        $ip = Firewall::clientIp();

        $throttleMsg = LoginThrottle::check($ip);
        if ($throttleMsg !== null) {
            return $throttleMsg;
        }

        $user = null;

        if (LdapSettings::isLdapEnabled()) {
            $ldapProfile = LdapAuthenticator::authenticate($username, $password);
            if ($ldapProfile !== null) {
                $user = UserRepository::syncFromLdap($ldapProfile);
            } elseif (LdapSettings::ldapOnly()) {
                LoginThrottle::recordFailure($ip, $username);
                AuditLog::record('login_failed', null, 'User: ' . $username . ' (LDAP)');

                return false;
            }
        }

        if ($user === null && !LdapSettings::ldapOnly()) {
            $localUser = UserRepository::findByEmailOrUsername($username);
            if (!$localUser || !UserRepository::verifyPassword($localUser, $password)) {
                LoginThrottle::recordFailure($ip, $username);
                AuditLog::record('login_failed', null, 'User: ' . $username);

                return false;
            }
            $user = $localUser;
        }

        if ($user === null) {
            LoginThrottle::recordFailure($ip, $username);
            AuditLog::record('login_failed', null, 'User: ' . $username);

            return false;
        }

        if (!RoleResolver::canAccessCrm($user)) {
            LoginThrottle::recordFailure($ip, $username);

            return false;
        }

        LoginThrottle::recordSuccess($ip, $username);
        AuditLog::record('login_success', $user->id);
        session_regenerate_id(true);

        return self::loginUser($user);
    }

    /**
     * Setzt die Session für einen bereits validierten Benutzer.
     */
    public static function loginUser(User $user): bool
    {
        if (!RoleResolver::canAccessCrm($user)) {
            return false;
        }

        if (class_exists('SupportSession')) {
            SupportSession::logout();
        }

        $_SESSION[self::SESSION_KEY] = $user->id;
        self::clearNoticeSession();

        return true;
    }

    /**
     * Merkt das Ziel, das nach der Vorankündigung kommen soll.
     */
    public static function rememberNoticeTarget(string $target): void
    {
        $target = trim($target);
        if ($target === '') {
            unset($_SESSION[self::NOTICE_TARGET_KEY]);

            return;
        }

        $_SESSION[self::NOTICE_TARGET_KEY] = $target;
    }

    public static function noticeTarget(): string
    {
        return trim((string) ($_SESSION[self::NOTICE_TARGET_KEY] ?? ''));
    }

    /**
     * Weiter ohne Lesestand: diese Sitzung darf das gemerkte Ziel öffnen.
     */
    public static function markNoticeLeft(): void
    {
        $_SESSION[self::NOTICE_LEFT_KEY] = 1;
    }

    public static function noticeLeft(): bool
    {
        return (int) ($_SESSION[self::NOTICE_LEFT_KEY] ?? 0) === 1;
    }

    public static function clearNoticeSession(): void
    {
        unset($_SESSION[self::NOTICE_TARGET_KEY], $_SESSION[self::NOTICE_LEFT_KEY]);
    }

    /**
     * Liefert den eingeloggten Benutzer oder null (mit CRM-Zugriffsprüfung).
     */
    public static function user(): ?User
    {
        if (class_exists('SupportSession')) {
            $supportUser = SupportSession::user();
            if ($supportUser !== null) {
                return $supportUser;
            }
        }

        $id = (int) ($_SESSION[self::SESSION_KEY] ?? 0);
        if ($id < 1) {
            return null;
        }

        $user = UserRepository::findById($id);

        if (!$user || !RoleResolver::canAccessCrm($user)) {
            self::logout();

            return null;
        }

        return $user;
    }

    /**
     * Prüft, ob ein gültiger CRM-Benutzer angemeldet ist.
     */
    public static function check(): bool
    {
        return self::user() !== null;
    }

    /**
     * Beendet die Session und protokolliert Logout.
     */
    public static function logout(): void
    {
        if (class_exists('SupportSession') && SupportSession::grantId() > 0) {
            SupportSession::logout();
        }

        $user = null;
        $id = (int) ($_SESSION[self::SESSION_KEY] ?? 0);
        if ($id > 0) {
            $user = UserRepository::findById($id);
        }
        if ($user !== null) {
            AuditLog::record('logout', $user->id);
        }
        unset($_SESSION[self::SESSION_KEY]);
        self::clearNoticeSession();
        if (class_exists('UiLocale')) {
            UiLocale::forgetSessionChoice();
        }
    }
}
