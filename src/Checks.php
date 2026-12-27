<?php

namespace Zerotoprod\Ratify;

/** What a tool has to check, and what it cannot be told. */
final readonly class Checks
{
    /**
     * @param  list<Requirement>  $requirements
     * @param  list<Undecided>  $undecided
     */
    public function __construct(public array $requirements, public array $undecided) {}
}
