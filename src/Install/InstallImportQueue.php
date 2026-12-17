<?php
declare(strict_types=1);

/** Verwaltet die Import-Warteschlange während der Installation. */
final class InstallImportQueue
{
    public const TYPE_CONTACTS = 'contacts';
    public const TYPE_EMPLOYEES = 'employees';
    public const TYPE_BOOKINGS = 'bookings';
    public const TYPE_ARTICLES = 'articles';
    public const TYPE_VOUCHERS = 'vouchers';

    public const TYPE_WEBSITE = 'website';

    /** Job-Typ für CSV/xlsx → BM*-Staging (kein eigener Checkbox-Eintrag in TYPES). */
    public const TYPE_VOUCHERS_TABLE = 'vouchers_table';

    /** @var array<string, array{label: string, description: string}> */
    public const TYPES = [
        self::TYPE_CONTACTS => [
            'label' => 'Kontakte',
            'description' => 'Kunden, Lieferanten — Excel oder Export aus Ihrem Programm',
        ],
        self::TYPE_EMPLOYEES => [
            'label' => 'Mitarbeiter',
            'description' => 'Personal — z. B. aus ShiftBase, Excel oder DATEV',
        ],
        self::TYPE_BOOKINGS => [
            'label' => 'Termine',
            'description' => 'Termine/Schichten — Excel oder Export aus Kalender/ShiftBase',
        ],
        self::TYPE_ARTICLES => [
            'label' => 'Artikel & Leistungen',
            'description' => 'Excel, CSV, XML, JSON oder PDF',
        ],
        self::TYPE_VOUCHERS => [
            'label' => 'Belege & Rechnungen',
            'description' => 'Tabelle (CSV/Excel) als Vorschläge und/oder PDF, Bilder, XML — ohne automatische Buchung',
        ],
        self::TYPE_WEBSITE => [
            'label' => 'Website',
            'description' => 'Alte Firmenwebsite als ZIP (HTML) und/oder Start-URL — nur Vorschläge, keine Veröffentlichung',
        ],
    ];

    public static function storageDir(): string
    {
        return DG_STORAGE . '/install-import';
    }

    public static function manifestPath(): string
    {
        return self::storageDir() . '/manifest.json';
    }

    public static function statePath(): string
    {
        return self::storageDir() . '/state.json';
    }

    public static function ensureStorageDir(): void
    {
        $dir = self::storageDir();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Import-Verzeichnis konnte nicht angelegt werden.');
        }
    }

    /**
     * @param array<string, mixed> $selection
     * @param array<string, array{name?: string, tmp_name?: string, error?: int}> $uploads
     * @param array<string, string> $sources
     * @param array{website_url?: string} $extras
     * @return list<array<string, mixed>>
     */
    public static function buildJobsFromUploads(array $selection, array $uploads, array $sources = [], array $extras = []): array
    {
        self::ensureStorageDir();
        $jobs = [];

        foreach (self::TYPES as $type => $meta) {
            if (empty($selection[$type])) {
                continue;
            }

            $fileKey = $type === self::TYPE_VOUCHERS ? 'file_vouchers' : 'file_' . $type;
            if ($type === self::TYPE_VOUCHERS) {
                $source = InstallImportSourcePresets::normalize($sources[$type] ?? 'other');
                $tableJob = self::buildVoucherTableJob($uploads['file_vouchers_table'] ?? null, $source);
                $fileJob = self::buildVoucherFileJob($uploads[$fileKey] ?? null);
                if ($tableJob === null && $fileJob === null) {
                    throw new InvalidArgumentException(
                        'Bitte laden Sie eine Belegtabelle (CSV/Excel) und/oder Belegdateien (PDF, Bilder, XML) hoch.'
                    );
                }
                if ($tableJob !== null) {
                    $jobs[] = $tableJob;
                }
                if ($fileJob !== null) {
                    $jobs[] = $fileJob;
                }
                continue;
            }

            if ($type === self::TYPE_WEBSITE) {
                $websiteJob = self::buildWebsiteJob(
                    $uploads['file_website'] ?? null,
                    trim((string) ($extras['website_url'] ?? ''))
                );
                if ($websiteJob === null) {
                    throw new InvalidArgumentException(
                        'Bitte laden Sie ein Website-ZIP (HTML) hoch und/oder geben Sie eine Start-URL an.'
                    );
                }
                $jobs[] = $websiteJob;
                continue;
            }

            $upload = $uploads[$fileKey] ?? null;
            if (!is_array($upload)) {
                throw new InvalidArgumentException('Bitte laden Sie eine Datei für „' . $meta['label'] . '“ hoch.');
            }

            $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Upload für „' . $meta['label'] . '“ fehlgeschlagen.');
            }

            $originalName = (string) ($upload['name'] ?? 'import.dat');
            $safeName = self::safeFilename($type, $originalName);
            $dest = self::storageDir() . '/' . $safeName;

            if (!move_uploaded_file((string) $upload['tmp_name'], $dest)) {
                throw new RuntimeException('Datei für „' . $meta['label'] . '“ konnte nicht gespeichert werden.');
            }

            $jobs[] = [
                'type' => $type,
                'label' => $meta['label'],
                'file' => $safeName,
                'original_name' => $originalName,
                'source' => InstallImportSourcePresets::normalize($sources[$type] ?? 'other'),
                'status' => 'pending',
                'progress' => 0,
                'imported' => 0,
                'skipped' => 0,
                'offset' => -1,
                'message' => '',
                'errors' => [],
            ];
        }

        return $jobs;
    }

    /**
     * @param list<array<string, mixed>> $jobs
     */
    public static function saveManifest(array $jobs): void
    {
        self::ensureStorageDir();
        file_put_contents(self::manifestPath(), json_encode([
            'created_at' => date('c'),
            'jobs' => $jobs,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @return array{jobs: list<array<string, mixed>>, current_index: int, phase: string}|null
     */
    public static function loadState(): ?array
    {
        if (!is_readable(self::statePath())) {
            if (!is_readable(self::manifestPath())) {
                return null;
            }
            $manifest = json_decode((string) file_get_contents(self::manifestPath()), true);
            if (!is_array($manifest) || empty($manifest['jobs'])) {
                return null;
            }

            return [
                'jobs' => $manifest['jobs'],
                'current_index' => 0,
                'phase' => 'pending',
            ];
        }

        $state = json_decode((string) file_get_contents(self::statePath()), true);

        return is_array($state) ? $state : null;
    }

    /**
     * @param array{jobs: list<array<string, mixed>>, current_index: int, phase: string} $state
     */
    public static function saveState(array $state): void
    {
        self::ensureStorageDir();
        file_put_contents(self::statePath(), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public static function hasPendingJobs(): bool
    {
        $state = self::loadState();
        if ($state === null) {
            return false;
        }

        foreach ($state['jobs'] as $job) {
            if (($job['status'] ?? '') !== 'done') {
                return true;
            }
        }

        return false;
    }

    public static function overallProgress(array $state): int
    {
        $jobs = $state['jobs'] ?? [];
        if ($jobs === []) {
            return 100;
        }

        $sum = 0;
        foreach ($jobs as $job) {
            $sum += (int) ($job['progress'] ?? 0);
        }

        return (int) round($sum / count($jobs));
    }

    private static function safeFilename(string $type, string $originalName): string
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === '') {
            $ext = 'dat';
        }

        return $type . '-' . date('Ymd-His') . '.' . preg_replace('/[^a-z0-9]/', '', $ext);
    }

    /**
     * CSV/xlsx → später BM*-Staging (kein Entwurf beim Install-Lauf).
     *
     * @param array<string, mixed>|null $upload
     * @return array<string, mixed>|null null = kein Tabellen-Upload
     */
    private static function buildVoucherTableJob(?array $upload, string $source): ?array
    {
        if ($upload === null) {
            return null;
        }

        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Upload der Belegtabelle fehlgeschlagen.');
        }

        $originalName = (string) ($upload['name'] ?? 'belege.csv');
        if (!VoucherTableImportService::isAllowedFilename($originalName)) {
            throw new InvalidArgumentException('Belegtabelle: nur CSV oder Excel (.xlsx) erlaubt.');
        }

        $tmp = (string) ($upload['tmp_name'] ?? '');
        $fromUpload = $tmp !== '' && is_uploaded_file($tmp);
        $fromLocal = $tmp !== '' && is_readable($tmp) && is_file($tmp);
        if (!$fromUpload && !$fromLocal) {
            return null;
        }

        $safeName = self::safeFilename(self::TYPE_VOUCHERS_TABLE, $originalName);
        $dest = self::storageDir() . '/' . $safeName;
        if ($fromUpload) {
            if (!move_uploaded_file($tmp, $dest)) {
                throw new RuntimeException('Belegtabelle konnte nicht gespeichert werden.');
            }
        } elseif (!@copy($tmp, $dest)) {
            // Selftest / CLI: lokale Fixture kopieren
            throw new RuntimeException('Belegtabelle konnte nicht gespeichert werden.');
        }

        return [
            'type' => self::TYPE_VOUCHERS_TABLE,
            'label' => 'Belege aus Tabelle',
            'file' => $safeName,
            'original_name' => $originalName,
            'source' => $source,
            'status' => 'pending',
            'progress' => 0,
            'imported' => 0,
            'skipped' => 0,
            'offset' => -1,
            'message' => '',
            'errors' => [],
        ];
    }

    /**
     * Website ZIP und/oder Start-URL → Staging (kein Publish).
     *
     * @param array<string, mixed>|null $upload
     * @return array<string, mixed>|null null = weder ZIP noch URL
     */
    private static function buildWebsiteJob(?array $upload, string $startUrl): ?array
    {
        $startUrl = trim($startUrl);
        $hasUrl = $startUrl !== '';
        if ($hasUrl && !preg_match('#^https?://#i', $startUrl)) {
            throw new InvalidArgumentException('Website-Start-URL muss mit http:// oder https:// beginnen.');
        }

        $safeName = '';
        $originalName = '';
        $hasZip = false;

        if ($upload !== null) {
            $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error !== UPLOAD_ERR_NO_FILE) {
                if ($error !== UPLOAD_ERR_OK) {
                    throw new InvalidArgumentException('Upload der Website-ZIP fehlgeschlagen.');
                }
                $originalName = (string) ($upload['name'] ?? 'website.zip');
                $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                if ($ext !== 'zip') {
                    throw new InvalidArgumentException('Website-Import: bitte eine ZIP-Datei hochladen.');
                }
                $tmp = (string) ($upload['tmp_name'] ?? '');
                $fromUpload = $tmp !== '' && is_uploaded_file($tmp);
                $fromLocal = $tmp !== '' && is_readable($tmp) && is_file($tmp);
                if (!$fromUpload && !$fromLocal) {
                    throw new InvalidArgumentException('Website-ZIP konnte nicht gelesen werden.');
                }
                $safeName = self::safeFilename(self::TYPE_WEBSITE, $originalName);
                $dest = self::storageDir() . '/' . $safeName;
                if ($fromUpload) {
                    if (!move_uploaded_file($tmp, $dest)) {
                        throw new RuntimeException('Website-ZIP konnte nicht gespeichert werden.');
                    }
                } elseif (!@copy($tmp, $dest)) {
                    throw new RuntimeException('Website-ZIP konnte nicht gespeichert werden.');
                }
                $hasZip = true;
            }
        }

        if (!$hasZip && !$hasUrl) {
            return null;
        }

        return [
            'type' => self::TYPE_WEBSITE,
            'label' => 'Website',
            'file' => $safeName,
            'original_name' => $originalName !== '' ? $originalName : ($hasUrl ? $startUrl : 'website'),
            'start_url' => $hasUrl ? $startUrl : '',
            'source' => 'other',
            'status' => 'pending',
            'progress' => 0,
            'imported' => 0,
            'skipped' => 0,
            'offset' => -1,
            'message' => '',
            'errors' => [],
        ];
    }

    /**
     * PDF/Bilder/XML → Entwürfe über {@see InstallVoucherImporter}.
     *
     * @param array<string, mixed>|null $upload
     * @return array<string, mixed>|null null = keine Dateien
     */
    private static function buildVoucherFileJob(?array $upload): ?array
    {
        if ($upload === null) {
            return null;
        }

        $names = $upload['name'] ?? [];
        $tmpNames = $upload['tmp_name'] ?? [];
        $errors = $upload['error'] ?? [];
        if (!is_array($names)) {
            $names = [$names];
            $tmpNames = [$tmpNames];
            $errors = [$errors];
        }

        $hasAttempt = false;
        foreach ($errors as $err) {
            if ((int) $err !== UPLOAD_ERR_NO_FILE) {
                $hasAttempt = true;
                break;
            }
        }
        if (!$hasAttempt) {
            return null;
        }

        $targetDir = self::storageDir() . '/vouchers';
        if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Beleg-Verzeichnis konnte nicht angelegt werden.');
        }

        $saved = 0;
        foreach ($names as $i => $originalName) {
            $error = (int) ($errors[$i] ?? UPLOAD_ERR_NO_FILE);
            if ($error !== UPLOAD_ERR_OK) {
                continue;
            }
            $tmp = (string) ($tmpNames[$i] ?? '');
            if ($tmp === '') {
                continue;
            }
            $safeName = self::safeFilename('voucher', (string) $originalName);
            $dest = $targetDir . '/' . $safeName;
            if (is_uploaded_file($tmp)) {
                if (move_uploaded_file($tmp, $dest)) {
                    $saved++;
                }
            } elseif (is_readable($tmp) && is_file($tmp) && @copy($tmp, $dest)) {
                // Selftest / CLI
                $saved++;
            }
        }

        if ($saved === 0) {
            throw new InvalidArgumentException('Keine gültigen Belegdateien hochgeladen.');
        }

        return [
            'type' => self::TYPE_VOUCHERS,
            'label' => self::TYPES[self::TYPE_VOUCHERS]['label'],
            'file' => 'vouchers',
            'original_name' => $saved . ' Datei(en)',
            'source' => 'other',
            'status' => 'pending',
            'progress' => 0,
            'imported' => 0,
            'skipped' => 0,
            'offset' => -1,
            'message' => '',
            'errors' => [],
        ];
    }

    public static function templateDownload(string $type): ?string
    {
        $class = match ($type) {
            self::TYPE_CONTACTS => InstallContactImporter::class,
            self::TYPE_EMPLOYEES => InstallEmployeeImporter::class,
            self::TYPE_BOOKINGS => InstallBookingImporter::class,
            self::TYPE_ARTICLES => CalendarArticleImporter::class,
            default => null,
        };
        if ($class === null || !method_exists($class, 'templateCsv')) {
            return null;
        }

        return $class::templateCsv();
    }
}
