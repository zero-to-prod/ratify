<?php

namespace Zerotoprod\Ratify;

/** What a tool has to check, and what it cannot be told. */
final readonly class Asked
{
    /**
     * @param  list<Bound>  $bounds
     * @param  list<Undecided>  $undecided
     */
    public function __construct(public array $bounds, public array $undecided) {}
}
