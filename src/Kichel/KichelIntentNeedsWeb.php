<?php
declare(strict_types=1);

/**
 * KW8 — Optionaler Intent-LLM-Flag `needs_web` (KI1-Schnitt, Kill-Switch).
 *
 * Qwen liefert nur JSON `{ "needs_web": true|false }` — kein Fließtext-Recht.
 * PHP-{@see KichelIntent} bleibt maßgeblich für navigate/calculate/Money.
 * Soft-Fail → null (bestehende Keyword-Trigger unverändert).
 * Default aus (`intent_needs_web_enabled`); kein Call wenn Ollama aus.
 */
final class KichelIntentNeedsWeb
{
    /** @var array<string, mixed>|null nur Selftests */
    private static ?array $testConfigOverride = null;

    /** @var string|null injizierter Modell-Rohtext (Selftests, kein Netz) */
    private static ?string $testRawResponse = null;

    /** @var bool wenn true: generate() nicht aufrufen, nur Override/null */
    private static bool $testSkipGenerate = false;

    /**
     * @param array<string, mixed>|null $cfg
     */
    public static function setTestConfigOverride(?array $cfg): void
    {
        self::$testConfigOverride = $cfg;
    }

    public static function setTestRawResponse(?string $raw): void
    {
        self::$testRawResponse = $raw;
    }

    public static function setTestSkipGenerate(bool $skip): void
    {
        self::$testSkipGenerate = $skip;
    }

    public static function isEnabled(): bool
    {
        $cfg = self::config();

        return (bool) ($cfg['intent_needs_web_enabled'] ?? false);
    }

    /**
     * Flag aus LLM (oder Test-Inject). null = aus / Soft-Fail / ungültiges Schema.
     *
     * @return array{
     *   needs_web: bool|null,
     *   source: string,
     *   soft_fail: bool,
     *   soft_fail_reason: string,
     *   raw_used: bool
     * }
     */
    public static function evaluate(string $query): array
    {
        $base = [
            'needs_web' => null,
            'source' => 'none',
            'soft_fail' => false,
            'soft_fail_reason' => '',
            'raw_used' => false,
        ];

        $query = trim($query);
        if ($query === '') {
            return array_merge($base, [
                'soft_fail' => true,
                'soft_fail_reason' => 'empty',
            ]);
        }

        if (!self::isEnabled()) {
            return $base;
        }

        $raw = self::$testRawResponse;
        if ($raw === null && self::$testSkipGenerate) {
            return array_merge($base, [
                'soft_fail' => true,
                'soft_fail_reason' => 'no_response',
                'source' => 'soft_fail',
            ]);
        }

        if ($raw === null && !KichelOllamaClient::isEnabled()) {
            return array_merge($base, [
                'soft_fail' => true,
                'soft_fail_reason' => 'ollama_off',
                'source' => 'soft_fail',
            ]);
        }

        if ($raw === null) {
            $raw = KichelOllamaClient::generate(self::buildPrompt($query));
        }

        if ($raw === null || trim($raw) === '') {
            return array_merge($base, [
                'soft_fail' => true,
                'soft_fail_reason' => 'no_response',
                'source' => 'soft_fail',
            ]);
        }

        $parsed = self::parse($raw);
        if ($parsed === null) {
            return array_merge($base, [
                'soft_fail' => true,
                'soft_fail_reason' => 'invalid_schema',
                'source' => 'soft_fail',
                'raw_used' => true,
            ]);
        }

        return [
            'needs_web' => $parsed,
            'source' => 'llm',
            'soft_fail' => false,
            'soft_fail_reason' => '',
            'raw_used' => true,
        ];
    }

    /**
     * Schema-Gate (KI2-lite): nur bool needs_web. null bei Müll.
     */
    public static function parse(string $text): ?bool
    {
        $obj = self::parseJsonObject($text);
        if ($obj === null) {
            return null;
        }
        if (!array_key_exists('needs_web', $obj)) {
            return null;
        }
        $v = $obj['needs_web'];
        if (is_bool($v)) {
            return $v;
        }
        if ($v === 0 || $v === 1 || $v === '0' || $v === '1') {
            return (bool) (int) $v;
        }
        if (is_string($v)) {
            $lower = strtolower(trim($v));
            if ($lower === 'true' || $lower === 'yes' || $lower === 'ja') {
                return true;
            }
            if ($lower === 'false' || $lower === 'no' || $lower === 'nein') {
                return false;
            }
        }

        return null;
    }

    public static function buildPrompt(string $query): string
    {
        $safe = str_replace(["\r", "\n"], ' ', trim($query));

        return <<<PROMPT
Du bist ein JSON-Parser für Kichel (CRM-Hilfe DE). Antworte NUR mit einem JSON-Objekt, kein Markdown, kein Fließtext.

Schema genau:
{"needs_web":true|false}

needs_web = true nur wenn die Nutzerfrage Live-Web braucht (aktuelle Gesetze/Sätze/BMF/BMAS/Mindestlohn/Beiträge, oder Rechts-/Steuer-/Arbeitsfrage ohne sichere Offline-Hilfe).
needs_web = false bei Navigation im CRM, reinen Rechenaufgaben (Skonto/Beträge), oder klaren Offline-Hilfe-Themen ohne Aktualitätsbedarf.

STRENG VERBOTEN: Rechtsberatung, Gesetze erfinden, Beträge berechnen, andere Keys, Erklärtext.

Nutzerfrage: {$safe}
PROMPT;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function parseJsonObject(string $text): ?array
    {
        $trim = trim($text);
        if ($trim === '') {
            return null;
        }
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/i', $trim, $m) === 1) {
            $trim = trim($m[1]);
        }
        $start = strpos($trim, '{');
        $end = strrpos($trim, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $slice = substr($trim, $start, $end - $start + 1);
        $decoded = json_decode($slice, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function config(): array
    {
        if (self::$testConfigOverride !== null) {
            return self::$testConfigOverride;
        }

        $file = dg_instance_path('config/kichel.local.php');
        if (!is_readable($file)) {
            return [];
        }

        $cfg = require $file;

        return is_array($cfg) ? $cfg : [];
    }
}
