<?php

namespace Zerotoprod\Ratify\Selectors;

use WeakMap;
use Zerotoprod\Ratify\Selector;

/**
 * A selector made of others. One without any is held, and refused by the definition that has it.
 *
 * @internal
 */
trait TakesSelectors
{
    /** @var list<Selector> */
    private readonly array $Selectors;

    public function __construct(Selector ...$selectors)
    {
        $this->Selectors = array_values($selectors);
    }

    /** @return list<Selector> */
    public function selectors(): array
    {
        return $this->Selectors;
    }

    public function mentions(): array
    {
        static $mentions = null;
        $mentions ??= new WeakMap;

        return $mentions[$this] ??= self::union(...array_map(fn (Selector $Selector): array => $Selector->mentions(), $this->Selectors));
    }

    public function bind(array $captures): static
    {
        return new self(...array_map(fn (Selector $Selector): Selector => $Selector->bind($captures), $this->Selectors));
    }

    /** @return array<string, list<mixed>> the same for any order */
    public function jsonSerialize(): array
    {
        $children = [];

        foreach ($this->Selectors as $Selector) {
            $child = $Selector->jsonSerialize();
            $children[json_encode($child, JSON_THROW_ON_ERROR)] = $child;
        }

        ksort($children, SORT_STRING);

        return [self::name() => array_values($children)];
    }

    /**
     * @param  list<string>  ...$lists
     * @return list<string>
     */
    private static function union(array ...$lists): array
    {
        $union = array_values(array_unique(array_merge([], ...array_values($lists))));
        sort($union, SORT_STRING);

        return $union;
    }
}
