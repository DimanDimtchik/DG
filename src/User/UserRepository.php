<?php
declare(strict_types=1);

/**
 * Lädt und speichert CRM-Benutzer aus Datenbank oder Konfigurationsdatei.
 */
final class UserRepository
{
    /**
     * Liefert by username.
     * @param string $username
     * @return User|null
     */
    public static function findByUsername(string $username): ?User
    {
        if (self::useDatabase()) {
            $stmt = Database::pdo()->prepare(
                'SELECT id, username, display_name, email, role, employee_active
                 FROM dg_users WHERE username = :username LIMIT 1'
            );
            $stmt->execute(['username' => $username]);
            $record = $stmt->fetch();

            return $record ? self::mapDb($record) : null;
        }

        foreach (self::loadFile()['users'] as $record) {
            if (strcasecmp((string) $record['username'], $username) === 0) {
                return self::mapFile($record);
            }
        }

        return null;
    }

    /**
     * Liefert by email.
     * @param string $email
     * @return User|null
     */
    public static function findByEmail(string $email): ?User
    {
        $email = trim($email);
        if ($email === '') {
            return null;
        }

        if (self::useDatabase()) {
            $stmt = Database::pdo()->prepare(
                'SELECT id, username, display_name, email, role, employee_active
                 FROM dg_users WHERE LOWER(email) = LOWER(:email) LIMIT 1'
            );
            $stmt->execute(['email' => $email]);
            $record = $stmt->fetch();

            return $record ? self::mapDb($record) : null;
        }

        foreach (self::loadFile()['users'] as $record) {
            if (strcasecmp((string) $record['email'], $email) === 0) {
                return self::mapFile($record);
            }
        }

        return null;
    }

    /**
     * Liefert by email or username.
     * @param string $identifier
     * @return User|null
     */
    public static function findByEmailOrUsername(string $identifier): ?User
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        if (str_contains($identifier, '@')) {
            return self::findByEmail($identifier) ?? self::findByUsername($identifier);
        }

        return self::findByUsername($identifier) ?? self::findByEmail($identifier);
    }

    /**
     * Führt aus: update password.
     * @param int $userId
     * @param string $password
     * @return void
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function updatePassword(int $userId, string $password): void
    {
        if ($userId < 1 || $password === '') {
            throw new InvalidArgumentException('Ungültige Passwortänderung.');
        }
        PasswordPolicy::assertValid($password);

        if (!self::useDatabase()) {
            throw new RuntimeException('Passwortänderung nur mit Datenbankverbindung möglich.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = Database::pdo()->prepare(
            'UPDATE dg_users SET password_hash = :password_hash WHERE id = :id'
        );
        $stmt->execute([
            'password_hash' => $hash,
            'id' => $userId,
        ]);

        if ($stmt->rowCount() < 1) {
            throw new RuntimeException('Passwort konnte nicht gespeichert werden.');
        }
    }

    /**
     * Findet einen Datensatz anhand der ID.
     * @param int $id
     * @return User|null
     */
    public static function findById(int $id): ?User
    {
        if (self::useDatabase()) {
            $stmt = Database::pdo()->prepare(
                'SELECT id, username, display_name, email, role, employee_active
                 FROM dg_users WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $id]);
            $record = $stmt->fetch();

            return $record ? self::mapDb($record) : null;
        }

        $record = self::loadFile()['users'][$id] ?? null;

        return $record ? self::mapFile($record) : null;
    }

    /**
     * Methode verify password.
     * @param User $user
     * @param string $password
     * @return bool
     */
    public static function verifyPassword(User $user, string $password): bool
    {
        if (self::useDatabase()) {
            $stmt = Database::pdo()->prepare(
                'SELECT password_hash FROM dg_users WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $user->id]);
            $hash = $stmt->fetchColumn();

            return is_string($hash) && password_verify($password, $hash);
        }

        $record = self::loadFile()['users'][$user->id] ?? null;
        if (!$record) {
            return false;
        }

        return password_verify($password, (string) $record['password_hash']);
    }

    /**
     * Methode departments for user.
     * @param int $userId
     * @return array<string, mixed>
     */
    public static function departmentsForUser(int $userId): array
    {
        if (self::useDatabase()) {
            DepartmentRepository::ensureExecutiveChefLeaders();
            $user = self::findById($userId);
            if ($user === null) {
                return [];
            }
            $contactId = DepartmentRepository::resolveContactIdForUser($user);
            if ($contactId < 1) {
                return [];
            }

            $stmt = Database::pdo()->prepare(
                'SELECT d.id, d.name, m.member_role
                 FROM dg_department_members m
                 INNER JOIN dg_departments d ON d.id = m.department_id
                 WHERE m.contact_id = :contact_id
                 ORDER BY d.sort_order, d.name'
            );
            $stmt->execute(['contact_id' => $contactId]);

            $result = [];
            while ($row = $stmt->fetch()) {
                $result[] = [
                    'id' => (string) $row['id'],
                    'name' => (string) $row['name'],
                    'member_role' => (string) $row['member_role'],
                ];
            }

            return $result;
        }

        $result = [];

        foreach (DefaultDepartments::withModulesAndMembers(DefaultDepartments::membersFromConfigFile()) as $department) {
            foreach ($department['members'] as $member) {
                if ((int) ($member['user_id'] ?? 0) === $userId) {
                    $result[] = [
                        'id' => (string) $department['id'],
                        'name' => (string) $department['name'],
                        'member_role' => (string) ($member['role'] ?? 'member'),
                    ];
                }
            }
        }

        return $result;
    }

    /**
     * Methode all.
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        if (!self::useDatabase()) {
            $users = [];
            foreach (self::loadFile()['users'] as $record) {
                $users[] = self::mapFile($record);
            }

            return $users;
        }

        $stmt = Database::pdo()->query(
            'SELECT id, username, display_name, email, role, employee_active
             FROM dg_users ORDER BY display_name ASC, username ASC'
        );
        $users = [];
        while ($row = $stmt->fetch()) {
            $users[] = self::mapDb($row);
        }

        return $users;
    }

    /**
     * Methode username exists.
     * @param string $username
     * @return bool
     */
    public static function usernameExists(string $username): bool
    {
        return self::findByUsername($username) !== null;
    }

    /**
     * Liefert einen Benutzer anhand externer Verzeichnis-ID (LDAP).
     */
    public static function findByAuthExternalId(string $source, string $externalId): ?User
    {
        $source = trim($source);
        $externalId = trim($externalId);
        if ($source === '' || $externalId === '' || !self::useDatabase()) {
            return null;
        }

        if (!self::hasAuthSourceColumns()) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, username, display_name, email, role, employee_active
             FROM dg_users
             WHERE auth_source = :auth_source AND auth_external_id = :auth_external_id
             LIMIT 1'
        );
        $stmt->execute([
            'auth_source' => $source,
            'auth_external_id' => $externalId,
        ]);
        $record = $stmt->fetch();

        return $record ? self::mapDb($record) : null;
    }

    /**
     * Legt LDAP-Benutzer an oder aktualisiert Profil/Rolle (JIT optional).
     *
     * @param array{
     *   username: string,
     *   email: string,
     *   display_name: string,
     *   external_id: string,
     *   role: string,
     *   employee_active: bool
     * } $profile
     */
    public static function syncFromLdap(array $profile): ?User
    {
        if (!self::useDatabase() || !self::hasAuthSourceColumns()) {
            return null;
        }

        $username = trim($profile['username'] ?? '');
        $email = trim($profile['email'] ?? '');
        $displayName = trim($profile['display_name'] ?? '');
        $externalId = trim($profile['external_id'] ?? '');
        $role = CrmRole::normalize((string) ($profile['role'] ?? ''));
        if (!CrmRole::isValid($role)) {
            $role = CrmRole::normalize((string) LdapSettings::mergedConfig()['default_role']);
        }
        $employeeActive = !empty($profile['employee_active']);

        if ($username === '' && $email === '') {
            return null;
        }
        if ($displayName === '') {
            $displayName = $username !== '' ? $username : $email;
        }

        $existing = null;
        if ($externalId !== '') {
            $existing = self::findByAuthExternalId('ldap', $externalId);
        }
        if ($existing === null && $username !== '') {
            $existing = self::findByUsername($username);
        }
        if ($existing === null && $email !== '') {
            $existing = self::findByEmail($email);
        }

        $pdo = Database::pdo();

        if ($existing !== null) {
            $stmt = $pdo->prepare(
                'UPDATE dg_users
                 SET username = :username,
                     email = :email,
                     display_name = :display_name,
                     role = :role,
                     employee_active = :employee_active,
                     auth_source = :auth_source,
                     auth_external_id = :auth_external_id
                 WHERE id = :id'
            );
            $stmt->execute([
                'username' => $username !== '' ? $username : $existing->username,
                'email' => $email !== '' ? $email : $existing->email,
                'display_name' => $displayName,
                'role' => $role,
                'employee_active' => $employeeActive ? 1 : 0,
                'auth_source' => 'ldap',
                'auth_external_id' => $externalId !== '' ? $externalId : null,
                'id' => $existing->id,
            ]);

            return self::findById($existing->id);
        }

        if (empty(LdapSettings::mergedConfig()['jit_provision'])) {
            return null;
        }

        if ($username === '') {
            $username = strstr($email, '@', true) ?: ('ldap-' . substr(hash('sha256', $externalId), 0, 12));
        }
        if (self::usernameExists($username)) {
            return self::findByUsername($username);
        }

        $hash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $stmt = $pdo->prepare(
            'INSERT INTO dg_users (
                username, password_hash, email, display_name, role, employee_active,
                auth_source, auth_external_id
             ) VALUES (
                :username, :password_hash, :email, :display_name, :role, :employee_active,
                :auth_source, :auth_external_id
             )'
        );
        $stmt->execute([
            'username' => $username,
            'password_hash' => $hash,
            'email' => $email !== '' ? $email : ($username . '@ldap.local'),
            'display_name' => $displayName,
            'role' => $role,
            'employee_active' => $employeeActive ? 1 : 0,
            'auth_source' => 'ldap',
            'auth_external_id' => $externalId !== '' ? $externalId : null,
        ]);

        return self::findById((int) $pdo->lastInsertId());
    }

    /**
     * Methode register.
     * @param string $username
     * @param string $email
     * @param string $displayName
     * @param string $password
     * @return User
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function register(string $username, string $email, string $displayName, string $password): User
    {
        $username = trim($username);
        $email = trim($email);
        $displayName = trim($displayName);

        if ($username === '' || $email === '' || $displayName === '' || $password === '') {
            throw new InvalidArgumentException('Alle Felder sind Pflichtfelder.');
        }
        PasswordPolicy::assertValid($password);
        EmailExistenceChecker::assertDeliverable($email);
        if (self::usernameExists($username)) {
            throw new InvalidArgumentException('Benutzername ist bereits vergeben.');
        }

        $role = (string) App::config('roles.customer', 'dg_kunde');
        $hash = password_hash($password, PASSWORD_DEFAULT);

        if (self::useDatabase()) {
            $pdo = Database::pdo();
            $stmt = $pdo->prepare(
                'INSERT INTO dg_users (username, password_hash, email, display_name, role, employee_active)
                 VALUES (:username, :password_hash, :email, :display_name, :role, 0)'
            );
            $stmt->execute([
                'username' => $username,
                'password_hash' => $hash,
                'email' => $email,
                'display_name' => $displayName,
                'role' => $role,
            ]);
            $user = self::findById((int) $pdo->lastInsertId());
            if (!$user) {
                throw new RuntimeException('Registrierung fehlgeschlagen.');
            }

            return $user;
        }

        throw new RuntimeException('Registrierung nur mit Datenbankverbindung möglich.');
    }

    /**
     * Legt CRM-Benutzer für Mitarbeiter-Einladung an (Zufallspasswort bis Aktivierung).
     */
    public static function createStaffInviteUser(Contact $contact, string $email): User
    {
        if (!self::useDatabase()) {
            throw new RuntimeException('Benutzeranlage nur mit Datenbank möglich.');
        }
        $email = strtolower(trim($email));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Gültige E-Mail für CRM-Benutzer erforderlich.');
        }
        if (self::findByEmail($email) !== null) {
            $existing = self::findByEmail($email);
            if ($existing !== null) {
                return $existing;
            }
        }

        $username = trim($contact->login);
        if ($username === '') {
            $username = strstr($email, '@', true) ?: ('ma' . $contact->id);
        }
        $username = preg_replace('/[^a-zA-Z0-9._-]/', '', $username) ?? $username;
        if ($username === '') {
            $username = 'ma' . max(1, $contact->id);
        }
        $base = $username;
        $n = 0;
        while (self::usernameExists($username)) {
            ++$n;
            $username = $base . $n;
            if ($n > 50) {
                $username = 'ma' . $contact->id . '-' . bin2hex(random_bytes(2));
                break;
            }
        }

        $displayName = trim($contact->displayName);
        if ($displayName === '') {
            $displayName = trim($contact->firstName . ' ' . $contact->lastName);
        }
        if ($displayName === '') {
            $displayName = $username;
        }

        $role = (string) App::config('roles.employee', 'dg_eigenmitarbeiter');
        $hash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO dg_users (username, password_hash, email, display_name, role, employee_active)
             VALUES (:username, :password_hash, :email, :display_name, :role, 1)'
        );
        $stmt->execute([
            'username' => $username,
            'password_hash' => $hash,
            'email' => $email,
            'display_name' => $displayName,
            'role' => $role,
        ]);
        $user = self::findById((int) $pdo->lastInsertId());
        if ($user === null) {
            throw new RuntimeException('CRM-Benutzer konnte nicht angelegt werden.');
        }

        return $user;
    }

    /**
     * Methode map file.
     * @param array $record
     * @return User
     */
    private static function mapFile(array $record): User
    {
        return new User(
            (int) $record['id'],
            (string) $record['username'],
            (string) $record['display_name'],
            (string) $record['email'],
            array_values(array_map('strval', $record['roles'] ?? [])),
            (bool) ($record['employee_active'] ?? false),
        );
    }

    /**
     * Methode map db.
     * @param array $record
     * @return User
     */
    private static function mapDb(array $record): User
    {
        return new User(
            (int) $record['id'],
            (string) $record['username'],
            (string) $record['display_name'],
            (string) $record['email'],
            [(string) $record['role']],
            (bool) ($record['employee_active'] ?? false),
        );
    }

    /**
     * Prüft, ob die Datenbanktabelle verfügbar ist.
     * @return bool
     */
    private static function useDatabase(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }

        try {
            Database::pdo()->query('SELECT 1 FROM dg_users LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private static ?bool $authSourceColumns = null;

    private static function hasAuthSourceColumns(): bool
    {
        if (self::$authSourceColumns !== null) {
            return self::$authSourceColumns;
        }

        if (!self::useDatabase()) {
            self::$authSourceColumns = false;

            return false;
        }

        try {
            $stmt = Database::pdo()->query(
                "SHOW COLUMNS FROM dg_users LIKE 'auth_source'"
            );
            self::$authSourceColumns = $stmt !== false && $stmt->fetch() !== false;
        } catch (Throwable) {
            self::$authSourceColumns = false;
        }

        return self::$authSourceColumns;
    }

  /** @var array{users: array<int, array<string, mixed>>, departments: list<array<string, mixed>>}|null */
    private static ?array $fileData = null;

    /**
     * Führt aus: load file.
     * @return array<string, mixed>
     */
    private static function loadFile(): array
    {
        if (self::$fileData === null) {
            $path = dg_instance_path('config/users.php');
            if (!is_file($path)) {
                // Platzhalter-Instanz ohne DB/users.php (z. B. ganz-om.de vor CRM-Install)
                self::$fileData = ['users' => [], 'departments' => []];
            } else {
                $data = require $path;
                self::$fileData = is_array($data) ? $data : ['users' => [], 'departments' => []];
            }
        }

        return self::$fileData;
    }
}
