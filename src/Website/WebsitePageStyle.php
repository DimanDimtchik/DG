<?php
declare(strict_types=1);

/**
 * Pro-Seite Hintergründe für body (page) und .ws-main (content).
 * Sanitize über WebsiteBlockAdvanced::normalizeBackgroundForm — kein freies CSS.
 */
final class WebsitePageStyle
{
    /**
     * @param mixed $pageStyle
     * @return array{page?: array<string, string>, content?: array<string, string>}
     */
    public static function normalize(mixed $pageStyle): array
    {
        if (!is_array($pageStyle)) {
            return [];
        }

        $out = [];
        foreach (['page', 'content'] as $target) {
            $form = WebsiteBlockAdvanced::normalizeBackgroundForm($pageStyle[$target] ?? null);
            if ($form !== []) {
                $out[$target] = $form;
            }
        }

        return $out;
    }

    /**
     * @param array{page?: array<string, string>, content?: array<string, string>} $pageStyle already normalized
     */
    public static function toBodyCss(array $pageStyle): string
    {
        $page = is_array($pageStyle['page'] ?? null) ? $pageStyle['page'] : [];

        return WebsiteBlockAdvanced::backgroundFormToCss($page);
    }

    /**
     * @param array{page?: array<string, string>, content?: array<string, string>} $pageStyle already normalized
     */
    public static function toMainCss(array $pageStyle): string
    {
        $content = is_array($pageStyle['content'] ?? null) ? $pageStyle['content'] : [];

        return WebsiteBlockAdvanced::backgroundFormToCss($content);
    }

    public static function isEmpty(array $pageStyle): bool
    {
        return $pageStyle === [];
    }
}
