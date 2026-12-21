<?php
/**
 * @var array{documents: list<array<string, mixed>>, current_id: int} $voucherChain
 * @var list<string> $followUpKinds
 * @var array<string, mixed>|null $chainSummary
 * @var int $voucherId
 * @var bool $canEdit
 * @var bool $voucherMailCanSend
 * @var bool $canReanimateOffer
 * @var bool $canCreateCreditNote
 */
$documents = $voucherChain['documents'] ?? [];
$followUps = $followUpKinds ?? [];
$mailCanSend = (bool) ($voucherMailCanSend ?? false);
$canReanimate = (bool) ($canReanimateOffer ?? false);
$canCreditNote = (bool) ($canCreateCreditNote ?? false);
$depositGate = ((int) ($voucherId ?? 0) > 0)
    ? VoucherDocumentChain::followUpDepositGate((int) $voucherId, $followUps)
    : ['blocked' => [], 'reason' => ''];
$blockedFollowUps = $depositGate['blocked'];
$depositProgress = ((int) ($voucherId ?? 0) > 0)
    ? VoucherDocumentChain::depositProgress((int) $voucherId)
    : null;
$unabsorbedPayments = ((int) ($voucherId ?? 0) > 0)
    ? VoucherDocumentChain::unabsorbedAdvancePayments((int) $voucherId)
    : [];
?>
<?php if ($documents !== []) : ?>
  <section class="dg-panel dg-voucher-chain dg-mb-5" id="dg-voucher-chain">
    <header class="dg-panel__toolbar dg-panel__toolbar--lead">
      <div>
        <h2 class="dg-subsection-title"><?= AccountingUiText::e('Belegkette') ?></h2>
        <p class="dg-field-hint"><?= AccountingUiText::e('Alle verknüpften Dokumente — inkl. stornierter und abgelaufener Angebote.') ?></p>
      </div>
      <?php if ($voucherId > 0) : ?>
        <a class="dg-button dg-button--small" href="/app?page=buchhaltung-beleg-form&amp;action=edit&amp;id=<?= (int) $voucherId ?>&amp;download=print" target="_blank" rel="noopener"><?= AccountingUiText::e('Drucken / PDF') ?></a>
        <?php if ($mailCanSend) : ?>
          <a class="dg-button dg-button--small" href="#dg-voucher-email-section"><?= AccountingUiText::e('Per E-Mail') ?></a>
        <?php endif; ?>
      <?php endif; ?>
    </header>
    <div class="dg-table-wrap">
      <table class="dg-table dg-voucher-chain__table">
        <thead>
          <tr>
            <th><?= AccountingUiText::e('Dokument') ?></th>
            <th><?= AccountingUiText::e('Status') ?></th>
            <th><?= AccountingUiText::e('Nummer') ?></th>
            <th><?= AccountingUiText::e('Datum') ?></th>
            <th class="dg-table__num"><?= AccountingUiText::e('Betrag') ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($documents as $doc) : ?>
            <tr<?= !empty($doc['is_current']) ? ' class="dg-voucher-chain__current"' : '' ?>>
              <td>
                <?= View::escape((string) ($doc['document_label'] ?? '')) ?>
                <?php if (!empty($doc['is_current'])) : ?>
                  <span class="dg-badge dg-badge--ok">aktuell</span>
                <?php endif; ?>
                <?php if (empty($doc['books'])) : ?>
                  <span class="dg-badge dg-badge--muted"><?= AccountingUiText::e('ohne Buchung') ?></span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ((string) ($doc['document_status_label'] ?? '') !== '') : ?>
                  <span class="dg-badge <?= View::escape((string) ($doc['document_status_badge_class'] ?? 'dg-badge--muted')) ?>">
                    <?= View::escape((string) $doc['document_status_label']) ?>
                  </span>
                <?php else : ?>
                  —
                <?php endif; ?>
              </td>
              <td><?= View::escape((string) ($doc['invoice_number'] ?? '—')) ?></td>
              <td><?= View::escape(View::formatDateDeLabel((string) ($doc['voucher_date'] ?? ''))) ?></td>
              <td class="dg-table__num"><?= View::escape((string) ($doc['gross_display'] ?? '0,00')) ?> €</td>
              <td>
                <?php if (empty($doc['is_current'])) : ?>
                  <a class="dg-button dg-button--small" href="<?= View::escape((string) ($doc['url'] ?? '#')) ?>"><?= AccountingUiText::e('Öffnen') ?></a>
                <?php else : ?>
                  —
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if (is_array($depositProgress)) : ?>
      <h3 class="dg-subsection-title dg-mt-4"><?= AccountingUiText::e('Anzahlungen') ?></h3>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr>
              <th><?= AccountingUiText::e('Erwartete Anzahlung') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Erhalten') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Rest') ?></th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>
                <?php if ((float) ($depositProgress['expected'] ?? 0) > 0.01) : ?>
                  <?= View::escape((string) ($depositProgress['expected_display'] ?? '0,00')) ?> €
                  <?php if (($depositProgress['mode'] ?? '') === DocumentPresentationSettings::DEPOSIT_MATERIAL) : ?>
                    <span class="dg-field-hint" style="display:inline;margin-left:.35rem">(Material / EK)</span>
                  <?php endif; ?>
                <?php else : ?>
                  0,00 €
                  <span class="dg-field-hint" style="display:inline;margin-left:.35rem">
                    (keine Anzahlung konfiguriert — Rest = Gesamtbetrag <?= View::escape((string) ($depositProgress['order_total_display'] ?? '0,00')) ?> €)
                  </span>
                <?php endif; ?>
              </td>
              <td class="dg-table__num"><?= View::escape((string) ($depositProgress['received_display'] ?? '0,00')) ?> €</td>
              <td class="dg-table__num"><strong><?= View::escape((string) ($depositProgress['remaining_display'] ?? '0,00')) ?> €</strong></td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="dg-field-hint">
        Pro erhaltener Zahlung eine Abschlagsrechnung erzeugen, dann per E-Mail versenden.
      </p>
      <?php if ($canEdit && $unabsorbedPayments !== []) : ?>
        <div class="dg-table-wrap dg-mt-3">
          <table class="dg-table dg-table--compact">
            <thead>
              <tr>
                <th><?= AccountingUiText::e('Datum') ?></th>
                <th><?= AccountingUiText::e('Art') ?></th>
                <th class="dg-table__num"><?= AccountingUiText::e('Betrag') ?></th>
                <th><?= AccountingUiText::e('Beleg') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($unabsorbedPayments as $cp) : ?>
                <tr>
                  <td><?= View::escape(View::formatDateDeLabel((string) ($cp['payment_date'] ?? ''))) ?></td>
                  <td><?= View::escape((string) ($cp['payment_method_label'] ?? $cp['payment_method'] ?? '')) ?></td>
                  <td class="dg-table__num"><?= View::escape(VoucherRepository::formatMoney(VoucherRepository::parseMoney($cp['amount'] ?? 0))) ?> €</td>
                  <td><?= View::escape((string) ($cp['chain_document_label'] ?? '')) ?></td>
                  <td>
                    <a
                      class="dg-button dg-button--small"
                      href="/app?page=buchhaltung-beleg-form&amp;action=new&amp;follow_from=<?= (int) $voucherId ?>&amp;document_kind=<?= View::escape(VoucherDocumentKind::PARTIAL_INVOICE) ?>&amp;payment_id=<?= (int) ($cp['id'] ?? 0) ?>"
                    ><?= AccountingUiText::e('Abschlagsrechnung') ?></a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if (is_array($chainSummary) && ($chainSummary['partials'] ?? []) !== []) : ?>
  <section class="dg-panel dg-voucher-chain-summary dg-mb-5">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('Schlussrechnung — Abschlagsabzug') ?></h2>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr><th><?= AccountingUiText::e('Abschlagsrechnung') ?></th><th><?= AccountingUiText::e('Datum') ?></th><th class="dg-table__num"><?= AccountingUiText::e('Betrag') ?></th></tr>
        </thead>
        <tbody>
          <?php foreach ($chainSummary['partials'] as $partial) : ?>
            <tr>
              <td>
                <a href="<?= View::escape((string) ($partial['url'] ?? '#')) ?>">
                  <?= View::escape((string) ($partial['invoice_number'] !== '' ? $partial['invoice_number'] : ('#' . (int) ($partial['id'] ?? 0)))) ?>
                </a>
              </td>
              <td><?= View::escape(View::formatDateDeLabel((string) ($partial['voucher_date'] ?? ''))) ?></td>
              <td class="dg-table__num">− <?= View::escape((string) ($partial['gross_display'] ?? '')) ?> €</td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <td colspan="2"><strong><?= AccountingUiText::e('Auftragssumme') ?></strong></td>
            <td class="dg-table__num"><?= View::escape((string) ($chainSummary['order_total_display'] ?? '')) ?> €</td>
          </tr>
          <tr>
            <td colspan="2"><strong><?= AccountingUiText::e('Bereits abgerechnet') ?></strong></td>
            <td class="dg-table__num">− <?= View::escape((string) ($chainSummary['partial_total_display'] ?? '')) ?> €</td>
          </tr>
          <tr class="dg-table__total">
            <td colspan="2"><strong><?= AccountingUiText::e('Rest (Schlussrechnung)') ?></strong></td>
            <td class="dg-table__num"><strong><?= View::escape((string) ($chainSummary['remaining_display'] ?? '')) ?> €</strong></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </section>
<?php endif; ?>

<?php if ($canEdit && $voucherId > 0 && ($followUps !== [] || $canReanimate || $canCreditNote)) : ?>
  <section class="dg-panel dg-voucher-chain-actions dg-mb-5">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('Folgebeleg erstellen') ?></h2>
    <?php if ($canReanimate) : ?>
      <p class="dg-field-hint">
        Angebot ist abgelaufen oder storniert. „Neu anbieten“ erzeugt ein neues Angebot in derselben Kette
        mit aktuellen Preisen aus dem Artikelstamm.
      </p>
      <p class="dg-form-actions">
        <a class="dg-button dg-button--primary" href="<?= View::escape(VoucherDocumentChain::reanimateOfferUrl((int) $voucherId)) ?>">
          Neu anbieten (aktuelle Preise)
        </a>
      </p>
    <?php else : ?>
      <p class="dg-field-hint"><?= AccountingUiText::e('Positionen und Kunde werden vom aktuellen Beleg übernommen.') ?></p>
      <?php if (($depositGate['reason'] ?? '') !== '') : ?>
        <p class="dg-field-hint dg-field-hint--warning"><?= View::escape((string) $depositGate['reason']) ?></p>
      <?php endif; ?>
      <p class="dg-form-actions">
        <?php foreach ($followUps as $kind) : ?>
          <?php
            $isBlocked = in_array($kind, $blockedFollowUps, true);
            $label = VoucherDocumentKind::label($kind);
            // Abschlag mit offenen Zahlungen: lieber über Zahlungstabelle (eine RE pro Zahlung)
            if ($kind === VoucherDocumentKind::PARTIAL_INVOICE && $unabsorbedPayments !== []) {
                continue;
            }
          ?>
          <?php if ($isBlocked) : ?>
            <span
              class="dg-button dg-button--disabled"
              aria-disabled="true"
              title="<?= View::escape((string) ($depositGate['reason'] ?? 'Zuerst Anzahlung buchen')) ?>"
              style="opacity:.45;cursor:not-allowed;pointer-events:auto;"
            ><?= View::escape($label) ?></span>
          <?php else : ?>
            <a
              class="dg-button"
              href="/app?page=buchhaltung-beleg-form&amp;action=new&amp;follow_from=<?= (int) $voucherId ?>&amp;document_kind=<?= View::escape($kind) ?>"
            ><?= View::escape($label) ?></a>
          <?php endif; ?>
        <?php endforeach; ?>
        <?php if ($canCreditNote) : ?>
          <a
            class="dg-button"
            href="/app?page=buchhaltung-beleg-form&amp;action=new&amp;follow_from=<?= (int) $voucherId ?>&amp;voucher_type=credit"
          ><?= AccountingUiText::e('Kundengutschrift') ?></a>
        <?php endif; ?>
      </p>
    <?php endif; ?>
  </section>
<?php endif; ?>
