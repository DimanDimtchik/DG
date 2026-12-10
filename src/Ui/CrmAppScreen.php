<?php
declare(strict_types=1);

/**
 * Beschreibung einer CRM-/app?page=*-Liste (WordPress-Listen-ähnlich).
 */
final class CrmAppScreen
{
    private string $page;

    private string $title;

    private string $lead;

    /** @var list<array{label?:string, href?:string, primary?:bool, title?:string, html?:string}> */
    private array $toolbar;

    /** @var list<CrmAppSection> */
    private array $sections;

    private string $wrapClass;

    /** @var array{type:string, message:string}|null */
    private ?array $flash;

    private bool $renderFlash;

    /** @var callable|null */
    private $preamble;

    /**
     * @param list<CrmAppSection> $sections
     * @param list<array{label?:string, href?:string, primary?:bool, title?:string, html?:string}> $toolbar
     * @param array{type:string, message:string}|null $flash
     * @param callable|null $preamble Inhalt nach Header, vor Abschnitten (Suche, Hinweise)
     */
    public function __construct(
        string $page,
        string $title,
        string $lead = '',
        array $sections = [],
        array $toolbar = [],
        ?array $flash = null,
        string $wrapClass = 'dg-wrap',
        bool $renderFlash = true,
        $preamble = null
    ) {
        $this->page = trim($page);
        $this->title = trim($title);
        $this->lead = trim($lead);
        $this->sections = array_values($sections);
        $this->toolbar = array_values($toolbar);
        $this->flash = $flash;
        $this->wrapClass = trim($wrapClass) !== '' ? trim($wrapClass) : 'dg-wrap';
        $this->renderFlash = $renderFlash;
        $this->preamble = is_callable($preamble) ? $preamble : null;
    }

    /**
     * @param list<CrmAppSection> $sections
     * @param list<array{label?:string, href?:string, primary?:bool, title?:string, html?:string}> $toolbar
     * @param array{type:string, message:string}|null $flash
     * @param callable|null $preamble
     */
    public static function make(
        string $page,
        string $title,
        string $lead = '',
        array $sections = [],
        array $toolbar = [],
        ?array $flash = null,
        string $wrapClass = 'dg-wrap',
        $preamble = null
    ): self {
        return new self($page, $title, $lead, $sections, $toolbar, $flash, $wrapClass, true, $preamble);
    }

    public function page(): string
    {
        return $this->page;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function lead(): string
    {
        return $this->lead;
    }

    /** @return list<array{label?:string, href?:string, primary?:bool, title?:string, html?:string}> */
    public function toolbar(): array
    {
        return $this->toolbar;
    }

    /** @return list<CrmAppSection> */
    public function sections(): array
    {
        return $this->sections;
    }

    public function sectionCount(): int
    {
        return count($this->sections);
    }

    /** Akkordeon ab 2 erweiterbaren Abschnitten. */
    public function useAccordion(): bool
    {
        return CrmAppPageLayout::shouldUseAccordion($this->sectionCount());
    }

    public function wrapClass(): string
    {
        return $this->wrapClass;
    }

    /** @return array{type:string, message:string}|null */
    public function flash(): ?array
    {
        return $this->flash;
    }

    public function shouldRenderFlash(): bool
    {
        return $this->renderFlash;
    }

    public function renderPreamble(): void
    {
        if ($this->preamble !== null) {
            ($this->preamble)();
        }
    }

    /**
     * @param callable $preamble
     */
    public function withPreamble(callable $preamble): self
    {
        $clone = clone $this;
        $clone->preamble = $preamble;

        return $clone;
    }

    public function withSection(CrmAppSection $section): self
    {
        $clone = clone $this;
        $clone->sections[] = $section;

        return $clone;
    }

    /**
     * @param list<CrmAppSection> $sections
     */
    public function withSections(array $sections): self
    {
        $clone = clone $this;
        $clone->sections = array_values($sections);

        return $clone;
    }

    public function render(): void
    {
        CrmAppPageLayout::render($this);
    }
}
