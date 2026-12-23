<?php
/**
 * @var array{contact_id: int, contact: Contact|null, employees: list<array<string, mixed>>} $taxAdvisorConfig
 * @var list<array{id: int, label: string}> $taxAdvisorCompanyOptions
 * @var bool $dbConnected
 */
$selectedContact = $taxAdvisorConfig['contact'] ?? null;
$employees = $taxAdvisorConfig['employees'] ?? [];
$selectedContactId = (int) ($taxAdvisorConfig['contact_id'] ?? 0);
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('steuerkanzlei')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <p class="dg-lead">
    <?= SettingsUiText::e('Wählen Sie Ihre') ?> <strong><?= SettingsUiText::e('Steuerkanzlei') ?></strong> <?= SettingsUiText::e('als Firmen-Kontakt — oder lassen Sie das Feld leer:
    Dann stehen Ihnen') ?> <strong><?= SettingsUiText::e('UStVA') ?></strong>, <strong><?= SettingsUiText::e('ELSTER-CSV') ?></strong> <?= SettingsUiText::e('und der') ?> <strong><?= SettingsUiText::e('Jahresabschluss-Assistent') ?></strong>
    <?= SettingsUiText::e('direkt in der Buchhaltung zur Verfügung (DIY ohne Steuerberater).') ?>
  </p>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <?php if ($taxAdvisorCompanyOptions === []) : ?>
    <div class="dg-panel dg-panel--notice">
      <p><?= SettingsUiText::e('Es gibt noch keine Firmen-Kontakte. Legen Sie unter') ?> <a href="/app?page=kontakte&amp;action=new"><?= SettingsUiText::e('Kontakte → Neu') ?></a> <?= SettingsUiText::e('zuerst eine Firma an (Anrede') ?> <strong><?= SettingsUiText::e('Firma') ?></strong>).</p>
    </div>
  <?php endif; ?>

  <div class="dg-form-grid">
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Steuerkanzlei (Firma aus Kontakten)') ?></span>
      <select name="tax_advisor_contact_id"<?= !$dbConnected ? ' disabled' : '' ?>>
        <option value="0"><?= SettingsUiText::e('— keine Steuerkanzlei hinterlegt —') ?></option>
        <?php foreach ($taxAdvisorCompanyOptions as $option) : ?>
          <option
            value="<?= (int) $option['id'] ?>"
            <?= $selectedContactId === (int) $option['id'] ? ' selected' : '' ?>
          ><?= View::escape((string) $option['label']) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="dg-field-hint"><?= SettingsUiText::e('Nur Kontakte mit Anrede „Firma“ stehen zur Auswahl.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'steuerkanzlei';
      $helpFieldName = 'tax_advisor_contact_id';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </div>

  <p class="dg-form-actions">
    <button type="submit" name="tax_advisor_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Steuerkanzlei speichern') ?></button>
  </p>
</form>

<?php if ($selectedContact !== null) : ?>
  <section class="dg-panel dg-mt-5">
    <header class="dg-panel__toolbar dg-panel__toolbar--lead">
      <div>
        <h3 class="dg-subsection-title"><?= SettingsUiText::e('Stammdaten der Steuerkanzlei') ?></h3>
        <p class="dg-field-hint"><?= SettingsUiText::e('Aus dem verknüpften Firmen-Kontakt') ?></p>
      </div>
      <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=edit&amp;id=<?= (int) $selectedContact->id ?>"><?= SettingsUiText::e('Kontakt bearbeiten') ?></a>
    </header>
    <dl class="dg-dl">
      <dt><?= SettingsUiText::e('Firma') ?></dt>
      <dd>
        <a href="/app?page=kontakte&amp;id=<?= (int) $selectedContact->id ?>"><?= View::escape($selectedContact->listLabel()) ?></a>
      </dd>
      <dt><?= SettingsUiText::e('E-Mail') ?></dt>
      <dd><?= ContactChannelLink::emailHtml($selectedContact->email) ?></dd>
      <dt><?= SettingsUiText::e('Telefon') ?></dt>
      <dd><?= ContactChannelLink::phoneHtml($selectedContact->phone1) ?></dd>
      <dt><?= SettingsUiText::e('Adresse') ?></dt>
      <dd><?= View::escape($selectedContact->addressLine1() !== '' ? $selectedContact->addressLine1() : '—') ?></dd>
      <dt><?= SettingsUiText::e('Steuernummer') ?></dt>
      <dd><?= View::escape($selectedContact->taxNumber !== '' ? $selectedContact->taxNumber : '—') ?></dd>
      <dt>USt-IdNr.</dt>
      <dd><?= View::escape($selectedContact->vatId !== '' ? $selectedContact->vatId : '—') ?></dd>
      <dt><?= SettingsUiText::e('Website') ?></dt>
      <dd>
        <?php if ($selectedContact->website !== '') : ?>
          <a href="<?= View::escape($selectedContact->website) ?>" target="_blank" rel="noopener"><?= View::escape($selectedContact->website) ?></a>
        <?php else : ?>
          —
        <?php endif; ?>
      </dd>
    </dl>
  </section>

  <section class="dg-panel dg-panel--wide dg-mt-5">
    <header class="dg-panel__toolbar dg-panel__toolbar--lead">
      <div>
        <h3 class="dg-subsection-title"><?= SettingsUiText::e('Mitarbeiter der Steuerkanzlei') ?></h3>
        <p class="dg-field-hint"><?= SettingsUiText::e('Verknüpfte Personen aus dem Firmen-Kontakt — Pflege unter „Mitarbeiter der Firma“ im Kontaktformular.') ?></p>
      </div>
      <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=edit&amp;id=<?= (int) $selectedContact->id ?>"><?= SettingsUiText::e('Mitarbeiter verwalten') ?></a>
    </header>

    <?php if ($employees === []) : ?>
      <p class="dg-field-hint"><?= SettingsUiText::e('Noch keine Mitarbeiter verknüpft. Bearbeiten Sie den Firmen-Kontakt und fügen Sie unter „Mitarbeiter der Firma“ Personen hinzu.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= SettingsUiText::e('Person') ?></th>
              <th><?= SettingsUiText::e('Zuständigkeit') ?></th>
              <th><?= SettingsUiText::e('E-Mail (dienstlich)') ?></th>
              <th><?= SettingsUiText::e('Telefon (dienstlich)') ?></th>
              <th><?= SettingsUiText::e('Erreichbarkeit') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($employees as $employee) : ?>
              <tr>
                <td>
                  <a href="/app?page=kontakte&amp;id=<?= (int) $employee['person_contact_id'] ?>">
                    <?= View::escape((string) $employee['person_label']) ?>
                  </a>
                </td>
                <td><?= View::escape((string) ($employee['responsibility'] !== '' ? $employee['responsibility'] : '—')) ?></td>
                <td><?= ContactChannelLink::emailHtml((string) ($employee['work_email'] ?? '')) ?></td>
                <td><?= ContactChannelLink::phoneHtml((string) ($employee['work_phone'] ?? '')) ?></td>
                <td><?= View::escape((string) ($employee['availability'] !== '' ? $employee['availability'] : '—')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
<?php endif; ?>
