<?php
/**
 * Anschaffungsrechner — Barkauf / Ratenkauf / Leasing / Miete.
 *
 * @var array<string, mixed> $acqInput
 * @var array<string, mixed>|null $acqResult
 * @var array<string, mixed> $acqCompany
 * @var array<string, string> $acqAreas
 * @var list<array<string, mixed>> $acqPresets
 * @var array{type: string, message: string}|null $flash
 */
$input = is_array($acqInput ?? null) ? $acqInput : [];
$result = is_array($acqResult ?? null) ? $acqResult : null;
$company = is_array($acqCompany ?? null) ? $acqCompany : [];
$areas = is_array($acqAreas ?? null) ? $acqAreas : AfaCatalog::areas();
$presets = is_array($acqPresets ?? null) ? $acqPresets : AfaCatalog::presets();
$fmt = static fn (float $v): string => number_format($v, 2, ',', '.') . ' €';
$fmtPct = static fn (float $v): string => number_format($v * 100, 2, ',', '.') . ' %';
$meta = is_array($result['meta'] ?? null) ? $result['meta'] : [];
$models = is_array($result['models'] ?? null) ? $result['models'] : [];
?>
<div class="dg-wrap dg-buchhaltung-anschaffungsrechner">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header">
    <div>
      <h1 class="dg-page-title"><?= AccountingUiText::e('Anschaffungsrechner') ?></h1>
      <p class="dg-lead"><?= AccountingUiText::e('Barkauf, Ratenkauf, Leasing und Miete vergleichen — inkl. vereinfachter USt-, GewSt- und KSt-/ESt-Wirkung aus den Firmendaten.') ?></p>
    </div>
  </header>

  <p class="dg-alert dg-alert--info">
    Orientierungshilfe, keine Steuerberatung. Anlagetypen und AfA-Jahre angelehnt an Lexoffice/Lexware Office.
    IT-Hardware: 1 Jahr / Sofortabschreibung (seit 2021) möglich. GWG bis <?= View::escape(number_format(AfaCatalog::GWG_NETTO_LIMIT, 0, ',', '.')) ?> € Netto Sofortabschreibung.
    Steuersätze unter Einstellungen → Firma (Hebesatz, KSt, SolZ, ESt-Grenzsatz).
  </p>

  <form class="dg-panel" method="get" action="/app" id="dg-acq-form">
    <input type="hidden" name="page" value="buchhaltung-anschaffungsrechner">
    <input type="hidden" name="calc" value="1">

    <div class="dg-form-grid">
      <label class="dg-field">
        <span><?= AccountingUiText::e('Gegenstandsbereich (Anlagetyp)') ?></span>
        <select name="area" id="dg-acq-area">
          <?php
            $areaHints = AfaCatalog::areaHints();
            foreach ($areas as $areaId => $areaLabel) :
                ?>
            <option
              value="<?= View::escape($areaId) ?>"
              data-hint="<?= View::escape((string) ($areaHints[$areaId] ?? '')) ?>"
              <?= ($input['area'] ?? 'it') === $areaId ? ' selected' : '' ?>
            ><?= View::escape($areaLabel) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="dg-field-hint" id="dg-acq-area-hint"><?= View::escape((string) ($areaHints[$input['area'] ?? 'it'] ?? $areaHints['it'] ?? '')) ?></small>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'area';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Gerät / Preset') ?></span>
        <select name="preset" id="dg-acq-preset">
          <?php foreach ($presets as $p) : ?>
            <option
              value="<?= View::escape((string) $p['id']) ?>"
              data-area="<?= View::escape((string) $p['area']) ?>"
              data-net="<?= View::escape((string) $p['default_net']) ?>"
              data-life="<?= View::escape((string) $p['useful_life_years']) ?>"
              data-hint="<?= View::escape((string) ($p['hint'] ?? '')) ?>"
              <?= ($input['preset'] ?? 'pc') === $p['id'] ? ' selected' : '' ?>
            ><?= View::escape((string) $p['label']) ?> (<?= (int) $p['useful_life_years'] ?> J.)</option>
          <?php endforeach; ?>
        </select>
        <small class="dg-field-hint" id="dg-acq-preset-hint"></small>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'preset';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Netto (€)') ?></span>
        <input type="number" name="net" id="dg-acq-net" min="0" step="0.01" value="<?= View::escape((string) ($input['net'] ?? '1200')) ?>">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'net';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('USt-Satz (%)') ?></span>
        <select name="vat_rate">
          <?php foreach ([19.0, 7.0, 0.0] as $vr) : ?>
            <option value="<?= $vr ?>"<?= (float) ($input['vat_rate'] ?? 19) === $vr ? ' selected' : '' ?>><?= number_format($vr, 0) ?> %</option>
          <?php endforeach; ?>
        </select>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'vat_rate';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Nutzungsdauer (Jahre)') ?></span>
        <input type="number" name="useful_life_years" id="dg-acq-life" min="1" max="50" value="<?= View::escape((string) ($input['useful_life_years'] ?? '1')) ?>">
        <small class="dg-field-hint"><?= AccountingUiText::e('Gebäude bis 50 Jahre; IT typisch 1 Jahr.') ?></small>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'useful_life_years';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Nicht abziehbarer Anteil (0–1)') ?></span>
        <input type="number" name="non_deductible_share" min="0" max="1" step="0.05" value="<?= View::escape((string) ($input['non_deductible_share'] ?? '0')) ?>">
        <small class="dg-field-hint"><?= AccountingUiText::e('z. B. Privatanteil Pkw — keine 1%-Regelung.') ?></small>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'non_deductible_share';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Anzahlung Ratenkauf (€)') ?></span>
        <input type="number" name="down_payment" min="0" step="0.01" value="<?= View::escape((string) ($input['down_payment'] ?? '0')) ?>">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'down_payment';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Laufzeit (Monate)') ?></span>
        <input type="number" name="term_months" min="1" max="120" value="<?= View::escape((string) ($input['term_months'] ?? '36')) ?>">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'term_months';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Zins Ratenkauf p.a. (%)') ?></span>
        <input type="number" name="interest_pa" min="0" max="30" step="0.1" value="<?= View::escape((string) ($input['interest_pa'] ?? '6')) ?>">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'interest_pa';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Leasingrate / Monat (€ brutto)') ?></span>
        <input type="number" name="lease_rate" min="0" step="0.01" value="<?= View::escape((string) ($input['lease_rate'] ?? '0')) ?>">
        <small class="dg-field-hint"><?= AccountingUiText::e('0 = Schätzwert aus Netto/Laufzeit.') ?></small>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'lease_rate';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Mietrate / Monat (€ brutto)') ?></span>
        <input type="number" name="rent_rate" min="0" step="0.01" value="<?= View::escape((string) ($input['rent_rate'] ?? '0')) ?>">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'rent_rate';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Leasing-Restwert (€)') ?></span>
        <input type="number" name="residual" min="0" step="0.01" value="<?= View::escape((string) ($input['residual'] ?? '0')) ?>">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anschaffungsrechner';
        $helpFieldTab = '';
        $helpFieldName = 'residual';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
    </div>

    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Vergleich berechnen') ?></button>
    </div>
  </form>

  <?php if ($result !== null) : ?>
    <section class="dg-panel" id="dg-acq-results">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Vergleichsergebnis') ?></h2>
      <p class="dg-field-hint">Netto <?= $fmt((float) ($meta['net'] ?? 0)) ?> · Brutto <?= $fmt((float) ($meta['gross'] ?? 0)) ?> · Horizont <?= (int) ($meta['horizon_years'] ?? 0) ?> Jahre</p>
    </section>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Firmendaten &amp; Steuersätze') ?></h2>
      <p>
        Rechtsform: <strong><?= View::escape((string) ($company['company_type_label'] ?? $meta['company_type'] ?: '—')) ?></strong>
        · Regime: <?= View::escape((string) ($meta['tax_regime_label'] ?? '')) ?>
        · Vorsteuer: <?= !empty($meta['vat_deductible']) ? 'ja' : 'nein (§19)' ?>
        <?php if (!empty($meta['is_gwg'])) : ?> · <strong>GWG</strong><?php endif; ?>
      </p>
      <p class="dg-field-hint">
        Effektiver Satz gesamt <?= $fmtPct((float) ($meta['effective']['total'] ?? 0)) ?>
        (GewSt <?= $fmtPct((float) ($meta['effective']['gewst'] ?? 0)) ?>,
        Ertrag <?= $fmtPct((float) ($meta['effective']['income_tax'] ?? 0)) ?>)
        · Horizont <?= (int) ($meta['horizon_years'] ?? 0) ?> Jahre
        · Brutto <?= $fmt((float) ($meta['gross'] ?? 0)) ?>
      </p>
    </section>

    <section class="dg-acq-cards">
      <?php
        $isKapG = !empty($meta['is_kapg']);
        $gewstPct = $fmtPct((float) ($meta['effective']['gewst'] ?? 0));
        $incomePct = $fmtPct((float) ($meta['effective']['income_tax'] ?? 0));
        $incomeLabel = $isKapG ? 'Körperschaftsteuer inkl. Solidaritätszuschlag' : 'Einkommensteuer (Grenzsatz)';
        $acqHelp = [
            'barkauf' => [
                'paras' => [
                    'Cash (Summe): einmaliger Abfluss des Brutto-Kaufpreises (Netto + Umsatzsteuer) im Anschaffungsjahr.',
                    'Vorsteuer / VSt-Effekt: die gezahlte Umsatzsteuer, die Sie als Vorsteuer zurückholen bzw. verrechnen können (wenn Sie kein Kleinunternehmer sind). Das mindert die Belastung.',
                    'Betriebsaufwand: die Abschreibung (AfA) über die Nutzungsdauer — bei GWG der volle Nettobetrag im ersten Jahr. Optional gekürzt um den „nicht abziehbaren Anteil“ (z. B. Privatnutzung).',
                    'Steuerentlastung GewSt: geschätzte Ersparnis bei der Gewerbesteuer selbst (= Betriebsaufwand × GewSt-Satz ' . $gewstPct . '). Die Bemessungsgrundlage sinkt um den Aufwand; die Steuer sinkt um diesen Betrag.',
                    'Steuerentlastung KSt/ESt: geschätzte Ersparnis bei der ' . $incomeLabel . ' (= Betriebsaufwand × ' . $incomePct . ').',
                    'Steuerentlastung gesamt: Summe aus GewSt- und Ertragsteuer-Entlastung (vereinfacht addiert).',
                    'Nettobelastung nach Steuer: Cash + Vorsteuer-Effekt + Steuerentlastung gesamt. Negativ = Netto-Belastung über den Horizont.',
                ],
            ],
            'ratenkauf' => [
                'paras' => [
                    'Cash (Summe): Anzahlung plus alle Monatsraten über die Laufzeit. Enthält Zinsen — deshalb oft höher als beim Barkauf.',
                    'Vorsteuer / VSt-Effekt: Vorsteuer auf den Kaufpreis (typisch im Anschaffungsjahr), sofern vorsteuerabzugsberechtigt.',
                    'Betriebsaufwand: AfA auf den Netto-Kaufpreis plus vereinfachter Zinsanteil der Finanzierung.',
                    'Steuerentlastung GewSt / KSt/ESt: wie beim Barkauf — Aufwand × Steuersätze aus den Firmendaten. Höherer Aufwand (Zinsen) → höhere geschätzte Entlastung.',
                    'Monatsrate: Annuität aus finanziertem Betrag, Zinssatz und Laufzeit (vereinfachte Formel).',
                    'Nettobelastung: Cash + Vorsteuer-Effekt + Steuerentlastung. Orientierung, keine Bankkalkulation.',
                ],
            ],
            'leasing' => [
                'paras' => [
                    'Cash (Summe): Summe aller Leasingraten (und ggf. Restwert am Ende). Kein Kaufpreis — Sie zahlen für die Nutzung.',
                    'Wenn die Monatsrate im Formular 0 war, schätzt das System eine Rate aus Netto und Laufzeit. Für den Vergleich echte Vertragswerte eintragen.',
                    'Vorsteuer / VSt-Effekt: Vorsteueranteil aus den Raten (wenn Raten brutto eingegeben und Vorsteuerabzug möglich).',
                    'Betriebsaufwand: abziehbarer Teil der Raten (vereinfacht Vollrate ohne Zins-/Tilgungssplit).',
                    'Steuerentlastung: geschätzte Steuerersparnis = Aufwand × GewSt- bzw. KSt/ESt-Satz. Bedeutet: die zu zahlende Steuer fällt um diesen Betrag niedriger aus als ohne diesen Aufwand.',
                    'Am Ende besitzen Sie das Fahrzeug in der Regel nicht (außer Kaufoption/Restwert) — deshalb kann Cash unter dem Barkauf liegen.',
                ],
            ],
            'miete' => [
                'paras' => [
                    'Cash (Summe): Summe aller Mietraten über die Laufzeit. Wie Leasing: laufende Zahlung, kein Eigentumserwerb.',
                    'Bei Rate 0 im Formular verwendet das System einen Schätzwert (etwas höher als die Leasing-Schätzung). Besser: echte Mietrate eintragen.',
                    'Vorsteuer / VSt-Effekt und Betriebsaufwand: analog Leasing — Raten als Betriebsausgabe, Vorsteuer aus Brutto-Raten.',
                    'Steuerentlastung GewSt und KSt/ESt: Aufwand × Firmensätze. Das ist die geschätzte Ersparnis bei der Steuerzahlung, nicht die Minderung der Bemessungsgrundlage (die sinkt um den Aufwand).',
                    'Nettobelastung nach Steuer: Cash + Vorsteuer-Effekt + Steuerentlastung — zum groben Vergleich mit Kauf und Leasing.',
                ],
            ],
        ];
        $metricDefs = [
            ['key' => 'cash', 'label' => 'Cash (Summe)', 'total' => false],
            ['key' => 'vat_cash', 'label' => 'Vorsteuer / VSt-Effekt', 'total' => false],
            ['key' => 'expense', 'label' => 'Betriebsaufwand', 'total' => false],
            ['key' => 'tax_gewst', 'label' => 'Steuerentlastung GewSt', 'total' => false],
            ['key' => 'tax_income', 'label' => 'Steuerentlastung KSt/ESt', 'total' => false],
            ['key' => 'tax_relief', 'label' => 'Steuerentlastung gesamt', 'total' => false],
            ['key' => 'net_burden', 'label' => 'Nettobelastung nach Steuer', 'total' => true],
        ];
        foreach (['barkauf', 'ratenkauf', 'leasing', 'miete'] as $key) :
          $m = is_array($models[$key] ?? null) ? $models[$key] : null;
          if ($m === null) {
              continue;
          }
          $t = is_array($m['totals'] ?? null) ? $m['totals'] : [];
          $help = $acqHelp[$key] ?? null;
          $note = trim((string) ($m['note'] ?? ''));
          $hasRate = isset($m['monthly_rate']);
          ?>
        <article class="dg-panel dg-acq-card">
          <h3 class="dg-subsection-title dg-acq-card__title"><?= View::escape((string) ($m['label'] ?? $key)) ?></h3>
          <p class="dg-acq-card__note<?= $note === '' ? ' dg-acq-card__note--empty' : '' ?>"><?= $note !== '' ? View::escape($note) : '&nbsp;' ?></p>
          <?php foreach ($metricDefs as $metric) : ?>
            <div class="dg-acq-metric<?= !empty($metric['total']) ? ' dg-acq-metric--total' : '' ?>">
              <span class="dg-acq-metric__label"><?= View::escape((string) $metric['label']) ?></span>
              <span class="dg-acq-metric__value"><?= $fmt((float) ($t[$metric['key']] ?? 0)) ?></span>
            </div>
          <?php endforeach; ?>
          <p class="dg-acq-card__rate<?= $hasRate ? '' : ' dg-acq-card__rate--empty' ?>">
            <?php if ($hasRate) : ?>
              Monatsrate ca. <?= $fmt((float) $m['monthly_rate']) ?>
            <?php else : ?>
              &nbsp;
            <?php endif; ?>
          </p>
          <?php if (is_array($help)) : ?>
            <details class="dg-acq-help">
              <summary><?= AccountingUiText::e('Was bedeuten die Zahlen?') ?></summary>
              <div class="dg-acq-help__body">
                <?php foreach ($help['paras'] as $para) : ?>
                  <p><?= View::escape((string) $para) ?></p>
                <?php endforeach; ?>
                <p class="dg-acq-help__note"><?= AccountingUiText::e('Nur Orientierung — keine Steuerberatung. Sätze und Wechselwirkungen sind vereinfacht.') ?></p>
              </div>
            </details>
          <?php else : ?>
            <div class="dg-acq-help dg-acq-help--empty" aria-hidden="true"></div>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </section>

    <?php
    $firstModel = $models['barkauf'] ?? reset($models);
    $yearRows = is_array($firstModel['years'] ?? null) ? $firstModel['years'] : [];
    ?>
    <?php if ($yearRows !== []) : ?>
      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= AccountingUiText::e('Jahresübersicht (Nettobelastung)') ?></h2>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= AccountingUiText::e('Jahr') ?></th>
                <?php foreach (['barkauf' => 'Barkauf', 'ratenkauf' => 'Ratenkauf', 'leasing' => 'Leasing', 'miete' => 'Miete'] as $k => $lab) : ?>
                  <th class="dg-table__num"><?= View::escape($lab) ?></th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($yearRows as $idx => $_) : ?>
                <tr>
                  <td><?= (int) ($idx + 1) ?></td>
                  <?php foreach (['barkauf', 'ratenkauf', 'leasing', 'miete'] as $k) :
                      $yr = is_array($models[$k]['years'][$idx] ?? null) ? $models[$k]['years'][$idx] : [];
                      ?>
                    <td class="dg-table__num"><?= $fmt((float) ($yr['net_burden'] ?? 0)) ?></td>
                  <?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
              <tr class="dg-table__total">
                <td><?= AccountingUiText::e('Summe') ?></td>
                <?php foreach (['barkauf', 'ratenkauf', 'leasing', 'miete'] as $k) : ?>
                  <td class="dg-table__num"><?= $fmt((float) ($models[$k]['totals']['net_burden'] ?? 0)) ?></td>
                <?php endforeach; ?>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="dg-field-hint"><?= View::escape((string) ($meta['disclaimer'] ?? '')) ?></p>
      </section>
    <?php endif; ?>
  <?php endif; ?>
</div>

<style>
.dg-acq-cards {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 16px;
  margin: 16px 0;
  align-items: stretch;
}
.dg-acq-card {
  display: flex;
  flex-direction: column;
  gap: 0;
  min-width: 0;
  height: 100%;
}
.dg-acq-card__title {
  margin: 0 0 8px;
  min-height: 1.4em;
  line-height: 1.3;
}
.dg-acq-card__note,
.dg-acq-card__rate {
  margin: 0 0 10px;
  min-height: calc(1.35em * 2);
  line-height: 1.35;
  font-size: 13px;
  color: #64748b;
}
.dg-acq-card__rate {
  margin: 10px 0 0;
  min-height: 1.35em;
}
.dg-acq-card__note--empty,
.dg-acq-card__rate--empty {
  visibility: hidden;
}
.dg-acq-metric {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 10px;
  align-items: baseline;
  font-size: 14px;
  line-height: 1.35;
  min-height: 1.7em;
  padding: 3px 0;
}
.dg-acq-metric__label {
  color: #64748b;
  min-width: 0;
}
.dg-acq-metric__value {
  font-weight: 600;
  color: #134e4a;
  text-align: right;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}
.dg-acq-metric--total {
  border-top: 1px solid #d1e4e0;
  margin-top: 4px;
  padding-top: 8px;
}
.dg-acq-metric--total .dg-acq-metric__value {
  font-size: 16px;
}
.dg-acq-help {
  margin-top: 10px;
  padding-top: 10px;
  border-top: 1px solid #e2e8f0;
}
.dg-acq-help--empty {
  min-height: 1.4em;
  border-top: 1px solid #e2e8f0;
  margin-top: 10px;
  padding-top: 10px;
}
.dg-acq-help summary {
  cursor: pointer;
  font-size: 13px;
  font-weight: 600;
  color: #0f766e;
  line-height: 1.35;
  list-style-position: outside;
}
.dg-acq-help summary:hover {
  text-decoration: underline;
}
.dg-acq-help__body {
  margin-top: 10px;
  font-size: 13px;
  line-height: 1.45;
  color: #334155;
}
.dg-acq-help__body p {
  margin: 0 0 8px;
}
.dg-acq-help__note {
  color: #64748b;
  font-style: italic;
}

/* Zeilen über alle Kästen hinweg bündig (gleiche Höhe je Slot) */
@supports (grid-template-rows: subgrid) {
  .dg-acq-cards {
    grid-auto-rows: auto;
  }
  .dg-acq-card {
    display: grid;
    grid-row: span 11;
    grid-template-rows: subgrid;
    gap: 0 16px;
    height: auto;
  }
  .dg-acq-card__title,
  .dg-acq-card__note,
  .dg-acq-card__rate,
  .dg-acq-metric,
  .dg-acq-help,
  .dg-acq-help--empty {
    margin: 0;
  }
  .dg-acq-card__note {
    align-self: start;
  }
  .dg-acq-metric--total {
    margin-top: 0;
  }
  .dg-acq-help,
  .dg-acq-help--empty {
    margin-top: 0;
    align-self: start;
  }
}

@media (max-width: 1100px) {
  .dg-acq-cards {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 640px) {
  .dg-acq-cards {
    grid-template-columns: minmax(0, 1fr);
  }
  @supports (grid-template-rows: subgrid) {
    .dg-acq-card {
      display: flex;
      flex-direction: column;
      grid-row: auto;
      height: 100%;
    }
    .dg-acq-card__note {
      margin-bottom: 10px;
    }
    .dg-acq-card__rate {
      margin-top: 10px;
    }
    .dg-acq-help,
    .dg-acq-help--empty {
      margin-top: 10px;
    }
  }
}
</style>
<script>
(function () {
  var area = document.getElementById('dg-acq-area');
  var preset = document.getElementById('dg-acq-preset');
  var net = document.getElementById('dg-acq-net');
  var life = document.getElementById('dg-acq-life');
  var areaHint = document.getElementById('dg-acq-area-hint');
  var presetHint = document.getElementById('dg-acq-preset-hint');
  if (!area || !preset) return;

  function updateAreaHint() {
    if (!areaHint) return;
    var o = area.selectedOptions[0];
    areaHint.textContent = o ? (o.getAttribute('data-hint') || '') : '';
  }

  function filterPresets(fromUserChange) {
    var a = area.value;
    var opts = preset.querySelectorAll('option');
    var firstVisible = null;
    opts.forEach(function (o) {
      var show = o.getAttribute('data-area') === a;
      o.hidden = !show;
      // nicht disabled: sonst fehlt preset im GET-Submit
      if (show && !firstVisible) firstVisible = o;
    });
    updateAreaHint();
    if (preset.selectedOptions[0] && preset.selectedOptions[0].hidden && firstVisible) {
      firstVisible.selected = true;
      if (fromUserChange) {
        applyPreset();
      } else {
        applyPresetHintsOnly();
      }
    } else {
      applyPresetHintsOnly();
    }
  }

  function applyPresetHintsOnly() {
    var o = preset.selectedOptions[0];
    if (presetHint) {
      presetHint.textContent = o ? (o.getAttribute('data-hint') || '') : '';
    }
  }

  function applyPreset() {
    var o = preset.selectedOptions[0];
    if (!o) return;
    if (net) net.value = o.getAttribute('data-net') || net.value;
    if (life) life.value = o.getAttribute('data-life') || life.value;
    applyPresetHintsOnly();
  }

  area.addEventListener('change', function () { filterPresets(true); });
  preset.addEventListener('change', applyPreset);
  filterPresets(false);
  var results = document.getElementById('dg-acq-results');
  if (results) {
    results.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
})();
</script>
