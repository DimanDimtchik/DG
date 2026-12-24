<?php

declare(strict_types=1);

/**
 * Holt eine IMAP-Nachricht ohne Archiv und legt die Rohkopie ab.
 * Danach lesen Download, Kundenanlage und Anhangskopie denselben Stand.
 */
final class MailInboundArchive
{
    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed>
     */
    public static function ensure(array $message): array
    {
        $path = trim((string) ($message['storage_path'] ?? ''));
        if ($path !== '') {
            return $message;
        }

        $id = (int) ($message['id'] ?? 0);
        $mailboxId = (int) ($message['mailbox_id'] ?? 0);
        $messageId = trim((string) ($message['message_id'] ?? ''));
        if ($id < 1 || $messageId === '' || !str_starts_with($messageId, 'imap:')) {
            return $message;
        }

        $folder = trim((string) ($message['imap_folder'] ?? ''));
        $uid = 0;
        if (preg_match('/^imap:(\d+):(.+):(\d+)$/', $messageId, $match) === 1) {
            if ($mailboxId < 1) {
                $mailboxId = (int) $match[1];
            }
            if ($folder === '') {
                $folder = (string) $match[2];
            }
            $uid = (int) $match[3];
        }
        if ($mailboxId < 1 || $uid < 1 || $folder === '') {
            return $message;
        }

        $mailbox = MailboxRepository::findById($mailboxId);
        if ($mailbox === null || !ImapMailboxClient::hasCredentials($mailbox)) {
            return $message;
        }

        $imapPath = MailFolderCatalog::imapPathForView($folder, $mailbox);
        $raw = ImapMailboxClient::fetchRawMessage($mailbox, $imapPath, $uid);
        if ($raw === null || $raw === '') {
            return $message;
        }
        if (strlen($raw) > MailAttachmentGuard::MAX_BYTES * 2) {
            return $message;
        }

        try {
            $saved = MailArchiveStorage::saveInbound($id, $raw);
            MailLogRepository::markArchived($id, (string) $saved['path'], (int) $saved['size'], $messageId);
        } catch (Throwable) {
            return $message;
        }

        $fresh = MailLogRepository::findById($id);

        return is_array($fresh) ? $fresh : $message;
    }
}
