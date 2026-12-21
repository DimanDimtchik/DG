<?php

declare(strict_types=1);

/**
 * CRM login / account password rules.
 *
 * Special characters: most printable ASCII punctuation allowed.
 * The shorter list is the disallowed set → shown in UI hints.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 30;

    /** Shorter list → hint text for users. */
    public const DISALLOWED_SPECIALS = " \"'\\<>`";

    /**
     * @throws InvalidArgumentException
     */
    public static function assertValid(string $password, string $confirm = ''): void
    {
        if ($confirm !== '' && $password !== $confirm) {
            throw new InvalidArgumentException(self::message('crm.password.mismatch', 'Passwörter stimmen nicht überein.'));
        }
        $errors = self::errors($password);
        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }
    }

    /** @return list<string> */
    public static function errors(string $password): array
    {
        $errors = [];
        if (strlen($password) < self::MIN_LENGTH) {
            $errors[] = self::message(
                'crm.password.min',
                'Passwort mindestens ' . self::MIN_LENGTH . ' Zeichen.',
                ['min' => (string) self::MIN_LENGTH]
            );
        }
        if (!preg_match('/[a-z]/u', $password)) {
            $errors[] = self::message('crm.password.lower', 'Mindestens ein Kleinbuchstabe erforderlich.');
        }
        if (!preg_match('/[A-Z]/u', $password)) {
            $errors[] = self::message('crm.password.upper', 'Mindestens ein Großbuchstabe erforderlich.');
        }
        if (!preg_match('/[0-9]/u', $password)) {
            $errors[] = self::message('crm.password.digit', 'Mindestens eine Ziffer erforderlich.');
        }
        if (!preg_match('/[^a-zA-Z0-9]/u', $password)) {
            $errors[] = self::message('crm.password.special', 'Mindestens ein Sonderzeichen erforderlich.');
        }
        $disallowed = self::DISALLOWED_SPECIALS;
        $len = strlen($password);
        for ($i = 0; $i < $len; $i++) {
            $ch = $password[$i];
            if (str_contains($disallowed, $ch)) {
                $errors[] = self::message('crm.password.disallowed', 'Unzulässiges Zeichen.') . ' ' . self::hintShort();
                break;
            }
            $ord = ord($ch);
            if ($ord < 33 || $ord > 126) {
                $errors[] = self::message(
                    'crm.password.ascii',
                    'Nur druckbare ASCII-Zeichen erlaubt (keine Umlaute/Leerzeichen/Emoji).'
                );
                break;
            }
        }

        return array_values(array_unique($errors));
    }

    public static function isValid(string $password): bool
    {
        return self::errors($password) === [];
    }

    /** Full hint for forms. */
    public static function hint(): string
    {
        $german = 'Mindestens ' . self::MIN_LENGTH
            . ' Zeichen, mit Groß- und Kleinbuchstaben, Ziffer und Sonderzeichen. '
            . self::hintShort()
            . ' Tipp: Passwort vom Browser vorschlagen lassen (Schlüssel-Symbol im Feld).';
        if (!class_exists('UiLocale')) {
            return $german;
        }

        return UiLocale::tf(
            'crm.password.hint',
            ['min' => (string) self::MIN_LENGTH, 'short' => self::hintShort()],
            $german
        );
    }

    public static function hintShort(): string
    {
        // Disallowed list is shorter than an allow-list of ~25 punctuation marks.
        $german = 'Nicht erlaubt: Leerzeichen sowie " \' \\ < > `';
        if (!class_exists('UiLocale')) {
            return $german;
        }

        return UiLocale::text('crm.password.hint_short', $german);
    }

    /**
     * @param array<string, scalar|null> $vars
     */
    private static function message(string $key, string $german, array $vars = []): string
    {
        if (!class_exists('UiLocale')) {
            return $german;
        }
        if ($vars === []) {
            return UiLocale::text($key, $german);
        }

        return UiLocale::tf($key, $vars, $german);
    }
}
