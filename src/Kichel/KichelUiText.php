<?php
declare(strict_types=1);

/**
 * Sichtbare Texte von Kichel: Widget-Rest, Protokoll, Super-Kichel.
 * Die Fachklassen bleiben deutsch. Die Oberfläche übersetzt bekannten Wortlaut
 * und fällt sonst auf Deutsch zurück. Frage, Antworttext, Name und Datum bleiben.
 * Wissensantworten bleiben im gespeicherten Wortlaut.
 */
final class KichelUiText
{
    /** @var array<string, string>|null */
    private static ?array $reverse = null;

    /** @var list<string> */
    private const FIXED_ANSWERS = [
        'Stell mir eine Frage — zum Beispiel „Wo trage ich die USt-ID ein?“ oder „Pflichtseiten“.',
        'Dazu liegen keine gesicherten Fakten vor. Bitte die Frage mit einem klaren Stichwort erneut stellen.',
    ];

    public static function shown(string $german): string
    {
        $german = trim($german);
        if ($german === '') {
            return '';
        }

        $exact = self::lookup($german);
        if ($exact !== null) {
            return $exact;
        }

        if (str_contains($german, ' · ')) {
            $parts = explode(' · ', $german);
            $shown = [];
            $changed = false;
            foreach ($parts as $part) {
                $part = trim($part);
                $translated = self::lookup($part);
                if ($translated !== null) {
                    $changed = true;
                    $shown[] = $translated;
                } else {
                    $shown[] = $part;
                }
            }
            if ($changed) {
                return implode(' · ', $shown);
            }
        }

        return $german;
    }

    public static function e(string $german): string
    {
        return View::escape(self::shown($german));
    }

    public static function message(string $german): string
    {
        $german = trim($german);
        if ($german === '') {
            return '';
        }

        $exact = self::lookup($german);
        if ($exact !== null) {
            return $exact;
        }

        $pattern = self::pattern($german);
        if ($pattern !== null) {
            return $pattern;
        }

        $bits = preg_split('/(?<=\.)\s+/u', $german) ?: [$german];
        if (count($bits) < 2) {
            return $german;
        }
        $out = [];
        $changed = false;
        foreach ($bits as $bit) {
            $shown = self::message($bit);
            if ($shown !== $bit) {
                $changed = true;
            }
            $out[] = $shown;
        }

        return $changed ? implode(' ', $out) : $german;
    }

    /**
     * Feste Hilfe-Chrome für Widget und Super-Kichel.
     *
     * @return array<string, string>
     */
    public static function jsStrings(): array
    {
        return [
            'sources' => self::shown('Quellen'),
            'source' => self::shown('Quelle'),
            'view' => self::shown('Ansehen'),
            'edit' => self::shown('Bearbeiten'),
            'feedbackYes' => self::shown('Ja, passt'),
            'feedbackNo' => self::shown('Nein, nochmal'),
            'thanksYes' => self::shown('Freut mich! Bei weiteren Fragen einfach melden.'),
            'thanksNoWidget' => self::shown('Alles klar — formuliere die Frage gerne noch einmal.'),
            'thanksNoSuper' => self::shown('Alles klar — formulieren Sie die Frage gerne noch einmal.'),
            'loadingWidget' => self::shown('Einen Moment …'),
            'loadingSuper' => self::shown('Antwort wird vorbereitet …'),
            'requestFailed' => self::shown('Fehler bei der Anfrage.'),
            'retry' => self::shown('Soll ich es noch einmal versuchen?'),
            'noAnswer' => self::shown('Keine Antwort.'),
            'connectionWidget' => self::shown('Verbindungsfehler — bitte erneut versuchen.'),
            'connectionSuper' => self::shown('Keine Verbindung zum Server. Bitte prüfen Sie das Netz und versuchen Sie es erneut.'),
            'unreadable' => self::shown('Die Antwort war unverständlich. Bitte versuchen Sie es erneut.'),
            'unanswered' => self::shown('Die Anfrage konnte nicht beantwortet werden.'),
        ];
    }

    /**
     * Nur die Client-Ausgabe übersetzen. Das Protokoll bleibt beim deutschen Fachwortlaut.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function presentClientPayload(array $data): array
    {
        if (isset($data['answer']) && is_string($data['answer'])) {
            $data['answer'] = self::presentAnswer($data['answer']);
        }
        if (isset($data['follow_up']) && is_string($data['follow_up']) && trim($data['follow_up']) !== '') {
            $data['follow_up'] = self::shown($data['follow_up']);
        }
        if (isset($data['action_links']) && is_array($data['action_links'])) {
            foreach ($data['action_links'] as $i => $link) {
                if (!is_array($link) || !isset($link['label']) || !is_string($link['label'])) {
                    continue;
                }
                $data['action_links'][$i]['label'] = self::shown($link['label']);
            }
        }
        if (isset($data['page_links']) && is_array($data['page_links'])) {
            foreach ($data['page_links'] as $i => $page) {
                if (!is_array($page)) {
                    continue;
                }
                foreach (['view_label', 'edit_label'] as $field) {
                    if (isset($page[$field]) && is_string($page[$field])) {
                        $data['page_links'][$i][$field] = self::shown($page[$field]);
                    }
                }
            }
        }
        if (isset($data['sources']) && is_array($data['sources'])) {
            foreach ($data['sources'] as $i => $source) {
                if (!is_array($source) || !isset($source['label']) || !is_string($source['label'])) {
                    continue;
                }
                $data['sources'][$i]['label'] = self::shown($source['label']);
            }
        }

        return $data;
    }

    public static function presentAnswer(string $answer): string
    {
        $answer = trim($answer);
        if ($answer === '') {
            return '';
        }
        if (in_array($answer, self::FIXED_ANSWERS, true)) {
            return self::shown($answer);
        }

        return $answer;
    }

    private static function lookup(string $german): ?string
    {
        $key = self::reverse()[$german] ?? '';
        if ($key === '') {
            return null;
        }

        return UiLocale::text($key, $german);
    }

    /**
     * @return array<string, string>
     */
    private static function reverse(): array
    {
        if (self::$reverse !== null) {
            return self::$reverse;
        }

        $map = [];
        $dir = UiLocale::catalogRoot() . '/de';
        $files = is_dir($dir) ? (glob($dir . '/*.json') ?: []) : [];
        sort($files, SORT_STRING);
        $ordered = [];
        foreach ($files as $file) {
            if (basename($file) === 'kichel.json') {
                array_unshift($ordered, $file);
            } else {
                $ordered[] = $file;
            }
        }
        foreach ($ordered as $file) {
            $raw = is_readable($file) ? file_get_contents($file) : false;
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($data)) {
                continue;
            }
            foreach ($data as $key => $text) {
                if (!is_string($key) || !is_string($text)) {
                    continue;
                }
                $text = trim($text);
                if ($text === '' || isset($map[$text])) {
                    continue;
                }
                $map[$text] = $key;
            }
        }
        self::$reverse = $map;

        return $map;
    }

    private static function pattern(string $german): ?string
    {
        if (preg_match('/^Knowledge-Entwurf #(\d+)$/u', $german, $m) === 1) {
            return UiLocale::tf('crm.kichel.knowledge_draft', ['id' => $m[1]], $german);
        }

        return null;
    }
}
