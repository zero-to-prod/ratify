<?php

namespace Zerotoprod\Ratify;

use JsonSerializable;
use Zerotoprod\Ratify\Selectors\AllOf;

/**
 * What every class that is selected is held to, wherever it is, and why. It only adds: no folder takes its place, and an Exempt has to name it.
 * Under Not, a selector may also mean a file that declares no class.
 */
final readonly class EveryClass implements Contribution, JsonSerializable
{
    public Selector $Select;

    /** @var list<Expectation> */
    public array $must;

    /**
     * What was given for an expectation and is none, which the definition refuses.
     *
     * @internal
     *
     * @var list<string>
     */
    public array $refused;

    /**
     * @param  Selector|list<Selector>  $selectors  of a list, all that all of them mean
     * @param  Expectation|list<Expectation>  $must
     * @param  string  $name  stable, as an exemption may name it
     * @param  bool  $mayAutoFix  whether a tool may fix it. It has to be met either way
     * @param  bool  $mayMatchNothing  whether there may be nothing that is selected
     */
    public function __construct(
        Selector|array $selectors,
        Expectation|array|string $must,
        public string $because,
        public string $name,
        public bool $mayAutoFix = true,
        public bool $mayMatchNothing = false,
    ) {
        $this->Select = $selectors instanceof Selector ? $selectors : new AllOf(...$selectors);
        [$this->must, $this->refused] = Values::sorted(is_array($must) ? $must : [$must], Expectation::class);
    }

    public function key(): string
    {
        return $this->name;
    }

    /** @return array{select: mixed, must: list<mixed>, because: string, mayAutoFix: bool, mayMatchNothing: bool} */
    public function jsonSerialize(): array
    {
        return [
            'select' => $this->Select->jsonSerialize(),
            'must' => array_map(fn (Expectation $Expectation): mixed => $Expectation->jsonSerialize(), $this->must),
            'because' => $this->because,
            'mayAutoFix' => $this->mayAutoFix,
            'mayMatchNothing' => $this->mayMatchNothing,
        ];
    }
}
