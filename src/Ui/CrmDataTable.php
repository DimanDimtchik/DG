<?php
declare(strict_types=1);

/**
 * Einheitliche CRM-Datentabelle mit optionaler Spalten-Sortierung.
 */
final class CrmDataTable
{
    /** @var list<array{key:string, label:string, sortable?:bool, num?:bool, cell?:callable|null}> */
    private array $columns;

    /** @var list<array<string, mixed>> */
    private array $rows;

    private ?TableSort $sort;

    private string $emptyMessage;

    private bool $compact;

    /** @var callable|null fn(array $row): string HTML (bereits escaped wo nötig) */
    private $actionsHtml;

    private string $tableClass;

    /**
     * @param list<array{key:string, label:string, sortable?:bool, num?:bool, cell?:callable|null}> $columns
     * @param list<array<string, mixed>> $rows
     * @param callable|null $actionsHtml
     */
    public function __construct(
        array $columns,
        array $rows = [],
        ?TableSort $sort = null,
        string $emptyMessage = 'Keine Einträge.',
        bool $compact = false,
        $actionsHtml = null,
        string $tableClass = 'dg-table'
    ) {
        $this->columns = array_values($columns);
        $this->rows = array_values($rows);
        $this->sort = $sort;
        $this->emptyMessage = $emptyMessage;
        $this->compact = $compact;
        $this->actionsHtml = $actionsHtml;
        $this->tableClass = trim($tableClass) !== '' ? trim($tableClass) : 'dg-table';
    }

    /**
     * @param list<array{key:string, label:string, sortable?:bool, num?:bool, cell?:callable|null}> $columns
     * @param list<array<string, mixed>> $rows
     * @param callable|null $actionsHtml
     */
    public static function make(
        array $columns,
        array $rows = [],
        ?TableSort $sort = null,
        string $emptyMessage = 'Keine Einträge.',
        bool $compact = false,
        $actionsHtml = null
    ): self {
        return new self($columns, $rows, $sort, $emptyMessage, $compact, $actionsHtml);
    }

    public function render(): void
    {
        $colCount = count($this->columns) + ($this->actionsHtml !== null ? 1 : 0);
        $classes = $this->tableClass;
        if ($this->compact && !str_contains($classes, 'dg-table--compact')) {
            $classes .= ' dg-table--compact';
        }
        ?>
<div class="dg-table-wrap">
  <table class="<?= View::escape(trim($classes)) ?>">
    <thead>
      <tr>
        <?php foreach ($this->columns as $col) : ?>
          <?php
            $key = (string) ($col['key'] ?? '');
            $label = (string) ($col['label'] ?? $key);
            $sortable = !empty($col['sortable']) && $key !== '' && $this->sort !== null;
            $num = !empty($col['num']);
            $thClass = $num ? ' class="dg-table__num"' : '';
          ?>
          <?php if ($sortable) : ?>
            <?php
              $aria = $this->sort->ariaSort($key);
              $active = $aria !== null;
            ?>
            <th<?= $thClass ?><?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
              <a
                class="dg-table__sort<?= $active ? ' is-active' : '' ?>"
                href="<?= View::escape($this->sort->columnUrl($key, ['paged' => null])) ?>"
                title="Sortierung umschalten"
              ><?= View::escape($label) ?></a>
            </th>
          <?php else : ?>
            <th<?= $thClass ?>><?= View::escape($label) ?></th>
          <?php endif; ?>
        <?php endforeach; ?>
        <?php if ($this->actionsHtml !== null) : ?>
          <th></th>
        <?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php if ($this->rows === []) : ?>
        <tr>
          <td colspan="<?= max(1, $colCount) ?>" class="dg-table__empty"><?= View::escape($this->emptyMessage) ?></td>
        </tr>
      <?php else : ?>
        <?php foreach ($this->rows as $row) : ?>
          <tr>
            <?php foreach ($this->columns as $col) : ?>
              <?php
                $key = (string) ($col['key'] ?? '');
                $num = !empty($col['num']);
                $tdClass = $num ? ' class="dg-table__num"' : '';
                $cellCb = $col['cell'] ?? null;
                if (is_callable($cellCb)) {
                    $html = (string) $cellCb($row);
                } else {
                    $html = View::escape((string) ($row[$key] ?? ''));
                }
              ?>
              <td<?= $tdClass ?>><?= $html ?></td>
            <?php endforeach; ?>
            <?php if ($this->actionsHtml !== null) : ?>
              <td class="dg-table__actions">
                <div class="dg-table__actions-group">
                  <?= ($this->actionsHtml)($row) ?>
                </div>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>
        <?php
    }

    /**
     * Hilfs-Button für Aktionszelle (bereits in __actions-group).
     */
    public static function actionButton(string $label, string $href, bool $primary = false, string $extraClass = ''): string
    {
        $cls = 'dg-button dg-button--small';
        if ($primary) {
            $cls .= ' dg-button--primary';
        }
        if ($extraClass !== '') {
            $cls .= ' ' . trim($extraClass);
        }

        return '<a class="' . View::escape($cls) . '" href="' . View::escape($href) . '">'
            . View::escape($label) . '</a>';
    }
}
