<?php
declare(strict_types=1);

/**
 * Sanitize-Smoke für Seiten-/Content-Hintergrund (layout.page_style).
 * php bin/website-page-style-selftest.php
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once DG_ROOT . '/src/autoload.php';

$failures = 0;
function assertTrue(bool $ok, string $msg): void
{
    global $failures;
    if ($ok) {
        echo "OK  $msg\n";
        return;
    }
    $failures++;
    echo "FAIL $msg\n";
}

$shared = WebsiteBlockAdvanced::normalizeBackgroundForm([
    'background' => '#AbCDef',
    'backgroundImage' => '/media/demo.jpg',
    'backgroundSize' => 'cover',
    'backgroundPosition' => 'center top',
    'backgroundRepeat' => 'no-repeat',
    'color' => '#111111',
    'evil' => 'x',
]);
assertTrue(($shared['background'] ?? '') === '#abcdef', 'shared bg color lowercased');
assertTrue(($shared['backgroundImage'] ?? '') === '/media/demo.jpg', 'shared bg image kept');
assertTrue(($shared['backgroundSize'] ?? '') === 'cover', 'shared bg size');
assertTrue(!isset($shared['color']), 'shared form ignores text color');
assertTrue(!isset($shared['evil']), 'shared form drops unknown keys');

$badShared = WebsiteBlockAdvanced::normalizeBackgroundForm([
    'background' => 'red',
    'backgroundImage' => 'javascript:alert(1)',
    'backgroundSize' => 'explode',
    'backgroundRepeat' => 'round',
]);
assertTrue($badShared === [], 'shared form rejects bad values');

$css = WebsiteBlockAdvanced::backgroundFormToCss([
    'background' => '#ffffff',
    'backgroundImage' => '/media/x.png',
    'backgroundSize' => 'contain',
]);
assertTrue(str_contains($css, 'background-color:#ffffff'), 'css has color');
assertTrue(str_contains($css, 'background-image:url("/media/x.png")'), 'css has image url');
assertTrue(str_contains($css, 'background-size:contain'), 'css has size');
assertTrue(!str_ends_with($css, ';'), 'css has no trailing semicolon');

$pageStyle = WebsitePageStyle::normalize([
    'page' => [
        'background' => '#f5f5f5',
        'backgroundImage' => 'url("/media/page.jpg")',
        'backgroundRepeat' => 'repeat-x',
    ],
    'content' => [
        'background' => 'rgba(255,255,255,0.9)',
    ],
    'other' => ['background' => '#000'],
]);
assertTrue(isset($pageStyle['page'], $pageStyle['content']), 'page_style keeps page+content');
assertTrue(($pageStyle['page']['backgroundImage'] ?? '') === '/media/page.jpg', 'page unwraps url()');
assertTrue(($pageStyle['content']['background'] ?? '') === 'rgba(255,255,255,0.9)', 'content rgba kept');
assertTrue(!isset($pageStyle['other']), 'unknown targets dropped');

$bodyCss = WebsitePageStyle::toBodyCss($pageStyle);
$mainCss = WebsitePageStyle::toMainCss($pageStyle);
assertTrue(str_contains($bodyCss, 'background-color:#f5f5f5'), 'body css from page');
assertTrue(str_contains($bodyCss, 'background-repeat:repeat-x'), 'body css repeat');
assertTrue(str_contains($mainCss, 'background-color:rgba(255,255,255,0.9)'), 'main css from content');
assertTrue(WebsitePageStyle::toBodyCss([]) === '', 'empty body css');
assertTrue(WebsitePageStyle::isEmpty([]) === true, 'empty detection');

$layout = WebsiteContent::normalizeLayout([
    'rows' => [],
    'page_style' => [
        'page' => ['background' => 'not-a-color'],
        'content' => ['background' => '#112233'],
    ],
]);
assertTrue(!isset($layout['page_style']['page']), 'normalizeLayout drops empty page group');
assertTrue(($layout['page_style']['content']['background'] ?? '') === '#112233', 'normalizeLayout keeps content');

$layoutBad = WebsiteContent::normalizeLayout([
    'rows' => [],
    'page_style' => ['page' => ['background' => 'nope']],
]);
assertTrue(!isset($layoutBad['page_style']), 'normalizeLayout removes empty page_style');

$autoload = (string) file_get_contents(DG_ROOT . '/src/autoload.php');
assertTrue(str_contains($autoload, "'WebsitePageStyle'"), 'autoload maps WebsitePageStyle');

if ($failures > 0) {
    echo "\n$failures failure(s)\n";
    exit(1);
}
echo "\nAll page-style checks passed.\n";
exit(0);
