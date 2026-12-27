<?php

namespace Zerotoprod\Ratify\Selectors;

use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;

/** A declaration of one of the kinds. */
final readonly class OfKind implements Selector
{
    /** @var list<Kind> */
    private array $Kinds;

    public function __construct(Kind ...$Kinds)
    {
        $this->Kinds = array_values($Kinds);
    }

    public static function name(): string
    {
        return 'kind';
    }

    public function mentions(): array
    {
        return [];
    }

    public function captures(): array
    {
        return [];
    }

    public function bind(array $captures): static
    {
        return $this;
    }

    public function match(Subject $Subject): ?array
    {
        return in_array($Subject->kind, $this->Kinds, true) ? [] : null;
    }

    /** @return array<string, list<string>> */
    public function jsonSerialize(): array
    {
        $kinds = array_unique(array_map(fn (Kind $Kind): string => $Kind->value, $this->Kinds));
        sort($kinds, SORT_STRING);

        return [self::name() => $kinds];
    }
}
