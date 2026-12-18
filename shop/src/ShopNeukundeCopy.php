<?php

declare(strict_types=1);

/**
 * Shop-Endnutzer-Texte nach Kauf (Success / DNS-Warte).
 * Inhaltlich abgestimmt mit CRM KdvNeukundeCopy (NP8) — Shop-Baum ohne CRM-Autoload.
 *
 * @see docs/NEUKUNDE-SOFORT-PROVISION-REST-PLAN.md NP8
 */
final class ShopNeukundeCopy
{
    /** @var list<string> */
    private const PLAN_CODE_NEEDLES = [
        'np0', 'np1', 'np2', 'np3', 'np4', 'np5', 'np6', 'np7', 'np8', 'np9', 'np10', 'np11',
        'ds0', 'ds5', 'kb0', 'shared-core', 'gex-hülle',
    ];

    public static function containsPlanCode(string $text): bool
    {
        $hay = mb_strtolower($text);
        foreach (self::PLAN_CODE_NEEDLES as $needle) {
            if ($needle !== '' && str_contains($hay, $needle)) {
                return true;
            }
        }

        return (bool) preg_match('/\b(?:np|ds|kb|si|im|ic)\d+[a-z]?\b/i', $text);
    }

    public static function labelInstallCta(): string
    {
        return 'Zur Installation';
    }

    public static function labelDnsCheck(): string
    {
        return 'DNS prüfen';
    }

    public static function labelDnsPendingTitle(): string
    {
        return 'Domain noch nicht verbunden';
    }

    public static function paidStarting(): string
    {
        return 'Zahlung bestätigt. Die Einrichtung Ihres CRM startet automatisch.';
    }

    public static function paidInstallReady(): string
    {
        return 'Zahlung bestätigt. Öffnen Sie die Installationsseite, um Ihr CRM einzurichten.';
    }

    public static function paidDnsPending(): string
    {
        return 'Zahlung bestätigt. Bitte setzen Sie den DNS-Eintrag Ihrer Domain — danach ist die Installationsseite erreichbar.';
    }

    public static function paidLoginOnly(): string
    {
        return 'Zahlung bestätigt. Ihr CRM ist unter der zugewiesenen Adresse erreichbar.';
    }

    public static function provisionDelayed(string $supportEmail): string
    {
        $supportEmail = trim($supportEmail);
        $base = self::paidStarting() . ' Die Installationsseite folgt in Kürze.';
        if ($supportEmail !== '') {
            $base .= ' Support: ' . $supportEmail . '.';
        }

        return $base;
    }

    public static function dnsWaitFallback(): string
    {
        return 'Bitte setzen Sie den A-Record Ihrer Domain auf unseren Server. '
            . 'Solange das noch nicht wirkt, ist die Installation nicht kaputt — nur noch nicht erreichbar.';
    }

    /**
     * @return list<string>
     */
    public static function allStaticTexts(): array
    {
        return [
            self::labelInstallCta(),
            self::labelDnsCheck(),
            self::labelDnsPendingTitle(),
            self::paidStarting(),
            self::paidInstallReady(),
            self::paidDnsPending(),
            self::paidLoginOnly(),
            self::provisionDelayed('support@example.test'),
            self::dnsWaitFallback(),
        ];
    }
}
