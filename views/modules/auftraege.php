<?php
/**
 * Zugangseite der Auftragsbearbeitung. Die Vorgangsliste folgt später.
 *
 * @var array{type: string, message: string}|null $flash
 */
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header">
    <div>
      <h1 class="dg-page-title">Aufträge</h1>
      <p class="dg-lead">Die Liste folgt.</p>
    </div>
  </header>
</div>
