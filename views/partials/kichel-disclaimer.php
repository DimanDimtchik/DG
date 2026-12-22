<?php
/** KH0 — sichtbarer Hinweis (Widget / Super-Kichel). */
$kichelDisclaimerText = KichelUiText::shown(KichelDisclaimer::text());
?>
<p class="dg-muted dg-kichel-disclaimer"><?= View::escape($kichelDisclaimerText) ?></p>
