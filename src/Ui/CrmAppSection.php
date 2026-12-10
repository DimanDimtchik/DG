<?php
declare(strict_types=1);

/**
 * Ein erweiterbarer Abschnitt einer CRM-App-Seite (Liste, Import, Form-Panel, …).
 */
final class CrmAppSection
{
    private string $id;

    private string $title;

    private ?int $count;

    private bool $open;

    /** @var callable|string|null */
    private $body;

    /**
     * @param callable|string|null $body callable():void | Partial-Pfad unter views/ | null
     */
    public function __construct(
        string $id,
        string $title,
        $body = null,
        ?int $count = null,
        bool $open = false
    ) {
        $this->id = trim($id);
        $this->title = trim($title);
        $this->body = $body;
        $this->count = $count;
        $this->open = $open;
    }

    /**
     * @param callable|string|null $body
     */
    public static function make(
        string $id,
        string $title,
        $body = null,
        ?int $count = null,
        bool $open = false
    ): self {
        return new self($id, $title, $body, $count, $open);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function count(): ?int
    {
        return $this->count;
    }

    public function isOpen(): bool
    {
        return $this->open;
    }

    public function withOpen(bool $open): self
    {
        $clone = clone $this;
        $clone->open = $open;

        return $clone;
    }

    public function summaryLabel(): string
    {
        if ($this->count === null) {
            return $this->title;
        }

        return $this->title . ' (' . $this->count . ')';
    }

    public function renderBody(): void
    {
        if ($this->body === null) {
            return;
        }
        if (is_callable($this->body)) {
            ($this->body)();

            return;
        }
        $partial = trim((string) $this->body);
        if ($partial !== '') {
            View::partial($partial);
        }
    }
}
