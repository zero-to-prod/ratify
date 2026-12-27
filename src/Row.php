<?php

namespace Zerotoprod\Ratify;

/**
 * What one rule asks of one subject, whichever tool checks it, and whether or not it is exempt.
 *
 * @internal
 */
final readonly class Row
{
    /**
     * @param  non-empty-list<Expectation>  $expect  one, bound, or what may be asked when it is undecided
     * @param  string|null  $undecided  why it cannot be said
     * @param  list<int>  $exempt  the exemptions it is off by
     */
    public function __construct(
        public Subject $Subject,
        public string $rule,
        public array $expect,
        public ?string $because,
        public bool $fix,
        public ?string $undecided,
        public array $exempt,
    ) {}

    /** What is asked, so that two rules compare. */
    public function asks(): string
    {
        return json_encode($this->expect, JSON_THROW_ON_ERROR);
    }
}
