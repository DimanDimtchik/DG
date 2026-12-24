<?php

declare(strict_types=1);

/**
 * Kopie eines Mail-Anhangs am Kunden.
 * Das Original bleibt im Mail-Archiv. Download nur mit Kontaktrecht.
 */
final class ContactMailFileStorage
{
    public static function baseDir(): string
    {
        return DG_STORAGE . '/contact-mail-files';
    }

    public static function tableReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_contact_mail_files LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function downloadUrl(int $contactId, int $fileId): string
    {
        return '/app?page=kontakte&action=download&id=' . $contactId . '&mail_file=' . $fileId;
    }

    /**
     * Kopiert die Anhänge der Mail an den Kunden.
     * Ein zweiter Aufruf legt dieselbe Datei nicht noch einmal an.
     */
    public static function copyFromMail(User $actor, int $contactId, int $mailId): int
    {
        if ($contactId < 1 || $mailId < 1) {
            throw new InvalidArgumentException('Kunde oder Nachricht fehlt.');
        }
        if (ContactRepository::findById($contactId) === null) {
            throw new InvalidArgumentException('Kontakt nicht gefunden.');
        }

        $message = MailLogRepository::findById($mailId);
        if ($message === null) {
            throw new InvalidArgumentException('Nachricht nicht gefunden.');
        }
        PostMailLinkService::assertAccessible($actor, $message);
        $message = MailInboundArchive::ensure($message);

        MigrationRunner::runPending();
        if (!self::tableReady()) {
            throw new RuntimeException('Die Ablage der Kundenkopie ist noch nicht angelegt.');
        }

        $path = trim((string) ($message['storage_path'] ?? ''));
        if ($path === '' || !class_exists('MailArchiveStorage') || !class_exists('MailMimeReader')) {
            return 0;
        }

        try {
            $absolute = MailArchiveStorage::absolutePath($path);
        } catch (Throwable) {
            return 0;
        }
        $attachments = MailMimeReader::parseFile($absolute)['attachments'] ?? [];
        if (!is_array($attachments) || $attachments === []) {
            return 0;
        }

        $copied = 0;
        foreach ($attachments as $index => $attachment) {
            if (!is_array($attachment)) {
                continue;
            }
            if (self::copyOne($actor, $contactId, $mailId, 0, (int) $index, $attachment)) {
                $copied++;
            }
        }

        return $copied;
    }

    /**
     * Kopiert die Dateien der Einsendung an den Kunden.
     * Das Original bleibt an der Einsendung. Ein zweiter Aufruf legt dieselbe Datei nicht noch einmal an.
     */
    public static function copyFromSubmission(User $actor, int $contactId, int $submissionId): int
    {
        if ($contactId < 1 || $submissionId < 1) {
            throw new InvalidArgumentException('Kunde oder Einsendung fehlt.');
        }
        if (!ContactAccessResolver::canEditContact($actor)) {
            throw new RuntimeException('Keine Berechtigung zum Anlegen von Kontakten.');
        }
        if (ContactRepository::findById($contactId) === null) {
            throw new InvalidArgumentException('Kontakt nicht gefunden.');
        }

        $submission = WebsiteFormSubmissionRepository::find($submissionId);
        if ($submission === null) {
            throw new InvalidArgumentException('Einsendung nicht gefunden.');
        }

        MigrationRunner::runPending();
        if (!self::tableReady()) {
            throw new RuntimeException('Die Ablage der Kundenkopie ist noch nicht angelegt.');
        }

        $files = (array) ($submission['files'] ?? []);
        if ($files === []) {
            return 0;
        }

        $copied = 0;
        foreach ($files as $index => $file) {
            if (!is_array($file)) {
                continue;
            }
            $relative = (string) ($file['path'] ?? '');
            $absolute = $relative !== '' ? WebsiteFormFileStorage::absolutePath($relative) : null;
            if ($absolute === null) {
                throw new RuntimeException('Datei der Einsendung konnte nicht gelesen werden.');
            }
            $content = file_get_contents($absolute);
            if (!is_string($content)) {
                throw new RuntimeException('Datei der Einsendung konnte nicht gelesen werden.');
            }
            $attachment = [
                'filename' => (string) ($file['original_name'] ?? 'anhang.bin'),
                'mime' => (string) ($file['mime'] ?? 'application/octet-stream'),
                'content' => $content,
            ];
            if (self::copyOne($actor, $contactId, 0, $submissionId, (int) $index, $attachment)) {
                $copied++;
            }
        }

        return $copied;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listForContact(int $contactId): array
    {
        if ($contactId < 1 || !self::tableReady()) {
            return [];
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id, contact_id, mail_log_id, part_index, original_name, stored_name, mime, size_bytes, sha256, created_by, created_at
             FROM dg_contact_mail_files
             WHERE contact_id = :contact_id
             ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute(['contact_id' => $contactId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $fileId): ?array
    {
        if ($fileId < 1 || !self::tableReady()) {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id, contact_id, mail_log_id, part_index, original_name, stored_name, mime, size_bytes, sha256, created_by, created_at
             FROM dg_contact_mail_files
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $fileId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public static function canDownload(User $viewer, int $contactId, int $fileId): bool
    {
        if ($contactId < 1 || $fileId < 1) {
            return false;
        }
        $contact = ContactRepository::findById($contactId);
        if ($contact === null || !ContactAccessResolver::canViewContact($viewer, $contact)) {
            return false;
        }
        $row = self::find($fileId);
        if ($row === null || (int) ($row['contact_id'] ?? 0) !== $contactId) {
            return false;
        }

        return self::absolutePath($row) !== null;
    }

    public static function sendDownload(User $viewer, int $contactId, int $fileId): void
    {
        if (!self::canDownload($viewer, $contactId, $fileId)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Datei nicht gefunden.';
            exit;
        }
        $row = self::find($fileId);
        $absolute = is_array($row) ? self::absolutePath($row) : null;
        if ($row === null || $absolute === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Datei nicht gefunden.';
            exit;
        }
        MailAttachmentGuard::sendFile(
            $absolute,
            (string) ($row['original_name'] ?? 'anhang.bin'),
            (string) ($row['mime'] ?? 'application/octet-stream')
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function absolutePath(array $row): ?string
    {
        $contactId = (int) ($row['contact_id'] ?? 0);
        $stored = (string) ($row['stored_name'] ?? '');
        if ($contactId < 1 || $stored === '' || str_contains($stored, '/') || str_contains($stored, '\\') || str_contains($stored, '..')) {
            return null;
        }
        $absolute = self::contactDir($contactId) . DIRECTORY_SEPARATOR . $stored;
        $base = realpath(self::baseDir());
        $real = realpath($absolute);
        if ($base === false || $real === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR) || !is_readable($real)) {
            return null;
        }

        return $real;
    }

    /**
     * @param array<string, mixed> $attachment
     */
    private static function copyOne(User $actor, int $contactId, int $mailId, int $submissionId, int $partIndex, array $attachment): bool
    {
        if (self::findPart($contactId, $mailId, $submissionId, $partIndex) !== null) {
            return false;
        }

        $filename = MailAttachmentGuard::safeFilename((string) ($attachment['filename'] ?? 'anhang.bin'));
        $mime = (string) ($attachment['mime'] ?? 'application/octet-stream');
        $content = (string) ($attachment['content'] ?? '');
        $size = strlen($content);
        if ($size < 1 || $size > MailAttachmentGuard::MAX_BYTES) {
            return false;
        }
        if (!self::typeAllowed($filename, $mime)) {
            return false;
        }

        $dir = self::contactDir($contactId);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Ablage der Kundenkopie konnte nicht angelegt werden.');
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $stored = bin2hex(random_bytes(16)) . ($ext !== '' && preg_match('/^[a-z0-9]{1,8}$/', $ext) === 1 ? '.' . $ext : '');
        $dest = $dir . DIRECTORY_SEPARATOR . $stored;
        if (file_put_contents($dest, $content) === false) {
            throw new RuntimeException('Kundenkopie konnte nicht gespeichert werden.');
        }
        @chmod($dest, 0640);

        try {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO dg_contact_mail_files
                    (contact_id, mail_log_id, submission_id, part_index, original_name, stored_name, mime, size_bytes, sha256, created_by)
                 VALUES
                    (:contact_id, :mail_log_id, :submission_id, :part_index, :original_name, :stored_name, :mime, :size_bytes, :sha256, :created_by)'
            );
            $stmt->execute([
                'contact_id' => $contactId,
                'mail_log_id' => $mailId,
                'submission_id' => $submissionId,
                'part_index' => $partIndex,
                'original_name' => $filename,
                'stored_name' => $stored,
                'mime' => MailAttachmentGuard::safeMime($mime, $filename),
                'size_bytes' => $size,
                'sha256' => hash('sha256', $content),
                'created_by' => $actor->id > 0 ? $actor->id : null,
            ]);
        } catch (PDOException $e) {
            @unlink($dest);
            if (self::findPart($contactId, $mailId, $submissionId, $partIndex) !== null) {
                return false;
            }
            throw $e;
        }

        return true;
    }

    private static function typeAllowed(string $filename, string $mime): bool
    {
        $safe = MailAttachmentGuard::safeMime($mime, $filename);

        return $safe !== 'application/octet-stream';
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findPart(int $contactId, int $mailId, int $submissionId, int $partIndex): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id FROM dg_contact_mail_files
             WHERE contact_id = :contact_id
               AND mail_log_id = :mail_log_id
               AND submission_id = :submission_id
               AND part_index = :part_index
             LIMIT 1'
        );
        $stmt->execute([
            'contact_id' => $contactId,
            'mail_log_id' => $mailId,
            'submission_id' => $submissionId,
            'part_index' => $partIndex,
        ]);
        $id = (int) ($stmt->fetchColumn() ?: 0);

        return $id > 0 ? self::find($id) : null;
    }

    private static function contactDir(int $contactId): string
    {
        return self::baseDir() . DIRECTORY_SEPARATOR . $contactId;
    }
}
