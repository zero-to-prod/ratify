<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use JsonSerializable;
use Zerotoprod\Ratify\Selectors\In;

/** What the subjects that are selected are held to, and why. It only adds, and an Exemption has to name it. */
final readonly class Rule implements Contribution, JsonSerializable
{
    public Selector $Select;

    /** @var list<Expectation> */
    public array $expect;

    /**
     * What was given for an expectation and is none, which the definition refuses.
     *
     * @internal
     *
     * @var list<string>
     */
    public array $refused;

    /**
     * @param  string  $name  stable, as an exemption may name it
     * @param  Selector|BackedEnum|string  $select  a folder means In
     * @param  Expectation|list<Expectation>  $expect
     * @param  bool  $fix  permission to fix. A tool says whether it can
     * @param  bool  $optional  whether it may select nothing
     */
    public function __construct(
        public string $name,
        Selector|BackedEnum|string $select,
        Expectation|array|string $expect,
        public string $because,
        public bool $fix = true,
        public bool $optional = false,
    ) {
        $this->Select = $select instanceof Selector ? $select : new In($select);
        [$this->expect, $this->refused] = Values::sorted(is_array($expect) ? $expect : [$expect], Expectation::class);
    }

    public function key(): string
    {
        return $this->name;
    }

    /** @return array{select: mixed, expect: list<mixed>, because: string, fix: bool, optional: bool} */
    public function jsonSerialize(): array
    {
        return [
            'select' => $this->Select->jsonSerialize(),
            'expect' => array_map(fn (Expectation $Expectation): mixed => $Expectation->jsonSerialize(), $this->expect),
            'because' => $this->because,
            'fix' => $this->fix,
            'optional' => $this->optional,
        ];
    }
}
