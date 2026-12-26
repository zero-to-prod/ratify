<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;
use JsonSerializable;

/** What the subjects that are selected are held to, and why. */
final readonly class Rule implements Contribution, JsonSerializable
{
    use MustAgree;

    /**
     * @param  string  $name  stable. An exemption may name it, or `name:ShortExpectation`
     * @param  non-empty-list<Expectation>  $expect
     * @param  bool  $fix  permission to fix. A tool says whether it can
     * @param  bool  $optional  whether it may select nothing
     *
     * @throws InvalidArgumentException when the name is empty or has a `:`, `because` is empty, `expect` is empty, or an
     *                                  expectation has a <Name> that `select` does not capture
     */
    public function __construct(
        public string $name,
        public Selector $select,
        public array $expect,
        public string $because,
        public bool $fix = true,
        public bool $optional = false,
        public ?string $tip = null,
    ) {
        $name !== '' && ! str_contains($name, ':') || throw new InvalidArgumentException("\"$name\" is not the name of a rule. It may not be empty or have a `:`.");
        $because !== '' || throw new InvalidArgumentException("$name does not say why.");
        /** @phpstan-ignore notIdentical.alwaysTrue (the type cannot hold a caller to it) */
        $expect !== [] || throw new InvalidArgumentException("$name expects nothing.");

        foreach ($expect as $Expectation) {
            $unknown = array_diff($Expectation->mentions(), $select->captures());
            $unknown === [] || throw new InvalidArgumentException("$name expects <".implode('>, <', $unknown).'>, which what it selects does not capture.');
        }
    }

    public function key(): string
    {
        return $this->name;
    }

    public function plugins(): array
    {
        return [];
    }

    /** @return array{select: mixed, expect: list<mixed>, because: string, fix: bool, optional: bool, tip: ?string} */
    public function jsonSerialize(): array
    {
        return [
            'select' => $this->select->jsonSerialize(),
            'expect' => array_map(fn (Expectation $Expectation): mixed => $Expectation->jsonSerialize(), $this->expect),
            'because' => $this->because,
            'fix' => $this->fix,
            'optional' => $this->optional,
            'tip' => $this->tip,
        ];
    }
}
