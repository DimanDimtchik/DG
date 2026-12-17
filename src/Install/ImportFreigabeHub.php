<?php
declare(strict_types=1);

/**
 * Nach-Login-Übersicht offener Install-/Import-Staging-Listen.
 * Keine Plan-Codes in Endnutzer-Texten. Website-Eintrag bei offenem Website-Import-Staging.
 */
final class ImportFreigabeHub
{
    public const PAGE_SLUG = 'import-freigabe';

    public const ATTENTION_LABEL = 'Offene Import-Prüfungen';

    /** Session/Settings-Zeiger wiederherstellen (Install → erster Login). */
    public static function ensureVisible(): void
    {
        if (class_exists('InstallVoucherTableImporter')) {
            InstallVoucherTableImporter::ensureSessionFromPending();
        }
        if (class_exists('InstallWebsiteImporter')) {
            InstallWebsiteImporter::ensureSessionFromPending();
        }
    }

    public static function hasOpenItems(): bool
    {
        self::ensureVisible();

        return self::items() !== [];
    }

    /**
     * Offene Freigabe-Einstiege (nur Module mit echtem Staging).
     *
     * @return list<array{
     *   id: string,
     *   title: string,
     *   detail: string,
     *   href: string,
     *   action_label: string
     * }>
     */
    public static function items(): array
    {
        self::ensureVisible();
        $out = [];

        $contacts = self::contactsItem();
        if ($contacts !== null) {
            $out[] = $contacts;
        }

        $soft = self::contactsSoftMatchItem();
        if ($soft !== null) {
            $out[] = $soft;
        }

        $table = self::voucherTableItem();
        if ($table !== null) {
            $out[] = $table;
        }

        $drafts = self::voucherDraftsItem();
        if ($drafts !== null) {
            $out[] = $drafts;
        }

        $website = self::websiteItem();
        if ($website !== null) {
            $out[] = $website;
        }

        return $out;
    }

    public static function pageHref(): string
    {
        return '/app?page=' . self::PAGE_SLUG;
    }

    public static function canAccess(User $user): bool
    {
        if (RoleResolver::isCustomer($user) || !RoleResolver::canEdit($user)) {
            return false;
        }

        return DepartmentAccess::canAccessModule($user, 'kontakte')
            || MenuRegistry::canAccessBuchhaltung($user)
            || DepartmentAccess::canAccessModule($user, 'website');
    }

    /**
     * @return array{id: string, title: string, detail: string, href: string, action_label: string}|null
     */
    private static function contactsItem(): ?array
    {
        if (!class_exists('ContactImportSonstigesNumbers')) {
            return null;
        }
        if (!ContactImportSonstigesNumbers::hasOpenImportAttention()) {
            return null;
        }

        return [
            'id' => 'contacts',
            'title' => 'Kontakte',
            'detail' => 'Kontaktvorschläge warten auf Prüfung und Speichern.',
            'href' => '/app?page=kontakte',
            'action_label' => 'Zur Prüfung',
        ];
    }

    /**
     * @return array{id: string, title: string, detail: string, href: string, action_label: string}|null
     */
    private static function contactsSoftMatchItem(): ?array
    {
        if (!class_exists('ContactImportSoftMatch')) {
            return null;
        }
        $rows = ContactImportSoftMatch::reviewRows();
        if ($rows === []) {
            return null;
        }
        $n = count($rows);

        return [
            'id' => 'contacts_soft',
            'title' => 'Kontakte — mögliche Dubletten',
            'detail' => $n === 1
                ? '1 möglicher Treffer wartet auf Entscheidung.'
                : $n . ' mögliche Treffer warten auf Entscheidung.',
            'href' => '/app?page=kontakte',
            'action_label' => 'Zur Prüfung',
        ];
    }

    /**
     * @return array{id: string, title: string, detail: string, href: string, action_label: string}|null
     */
    private static function voucherTableItem(): ?array
    {
        if (!class_exists('VoucherTableImportService')) {
            return null;
        }
        if (!VoucherTableImportService::hasOpenImportAttention()) {
            return null;
        }
        $attn = VoucherTableImportService::openImportAttentionSummary();
        $filename = is_array($attn) ? trim((string) ($attn['filename'] ?? '')) : '';
        $openTotal = is_array($attn) ? (int) ($attn['open_total'] ?? 0) : 0;
        $candidates = is_array($attn) ? (int) ($attn['candidates'] ?? 0) : 0;
        if ($openTotal > 0) {
            $detail = $openTotal === 1
                ? '1 offener Prüfpunkt in der Belegtabelle.'
                : $openTotal . ' offene Prüfpunkte in der Belegtabelle.';
        } elseif ($candidates > 0) {
            $detail = 'Belegtabelle bereit — bitte übernehmen oder verwerfen.';
        } else {
            $detail = 'Belegtabelle noch in Prüfung.';
        }
        if ($filename !== '') {
            $detail .= ' Datei: ' . $filename;
        }

        return [
            'id' => 'vouchers_table',
            'title' => 'Belege aus Tabelle',
            'detail' => $detail,
            'href' => '/app?page=buchhaltung-belege#dg-belege-table-import',
            'action_label' => 'Zur Übernahme',
        ];
    }

    /**
     * PDF/XML-Entwürfe aus Install oder CRM-Dateiimport (kein Auto-Journal).
     *
     * @return array{id: string, title: string, detail: string, href: string, action_label: string}|null
     */
    private static function voucherDraftsItem(): ?array
    {
        $count = self::pendingDraftVoucherCount();
        if ($count < 1) {
            return null;
        }

        return [
            'id' => 'vouchers_drafts',
            'title' => 'Beleg-Entwürfe aus Dateiimport',
            'detail' => $count === 1
                ? '1 Entwurf wartet auf Prüfung (Kontakt, Betrag, Konto).'
                : $count . ' Entwürfe warten auf Prüfung (Kontakt, Betrag, Konto).',
            'href' => '/app?page=buchhaltung-belege#dg-belege-import-review',
            'action_label' => 'Zu den Entwürfen',
        ];
    }

    /**
     * Website-Import-Staging — offene Seiten-Vorschläge → Freigabe-UI.
     *
     * @return array{id: string, title: string, detail: string, href: string, action_label: string}|null
     */
    private static function websiteItem(): ?array
    {
        if (!class_exists('WebsiteImportStagingService')) {
            return null;
        }
        if (!WebsiteImportStagingService::hasOpenImportAttention()) {
            return null;
        }
        $count = WebsiteImportStagingService::pendingPageCount();
        if ($count < 1) {
            return null;
        }

        return [
            'id' => 'website',
            'title' => 'Website-Import',
            'detail' => $count === 1
                ? '1 Seiten-Vorschlag wartet auf Prüfung (noch nicht veröffentlicht).'
                : $count . ' Seiten-Vorschläge warten auf Prüfung (noch nicht veröffentlicht).',
            'href' => WebsiteImportStagingService::pageHref(),
            'action_label' => 'Zur Prüfung',
        ];
    }

    private static function pendingDraftVoucherCount(): int
    {
        $ids = [];
        foreach ([
            VoucherDraftImportService::PENDING_KEY_INSTALL,
            VoucherDraftImportService::PENDING_KEY_CRM,
        ] as $key) {
            try {
                if (!class_exists('Database') || !Database::isConfigured() || !class_exists('SettingsStore')) {
                    continue;
                }
                $raw = SettingsStore::get($key, null);
            } catch (Throwable) {
                continue;
            }
            if (!is_array($raw)) {
                continue;
            }
            $status = trim((string) ($raw['status'] ?? ''));
            if ($status === 'cleared' || $status === '') {
                continue;
            }
            $list = is_array($raw['voucher_ids'] ?? null) ? $raw['voucher_ids'] : [];
            foreach ($list as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $ids[$id] = true;
                }
            }
        }

        return count($ids);
    }
}
