<?php

namespace Zerotoprod\Ratify;

/** What must be true of a subject. It is data, and means the same in a ClassesIn and in an EveryClass. HoldsValue answers most of it. */
interface Expectation extends Bindable
{
    /** Its key in the JSON, which also ends the name of the rule of a ClassesIn. No two share it, so one from elsewhere begins with its vendor or tool. */
    public static function name(): string;

    /** What it takes the place of in a ClassesIn: of two with one slot, the nearer folder wins. */
    public static function slot(): string;

    /** @return list<Kind>|null what it is asked of. null: everything, also a file that declares nothing */
    public static function appliesTo(): ?array;

    /** What it asks, as it follows "must" in a message: `be final`, or `not use Acme\Database`. */
    public function describe(): string;

    /** Whether nothing can meet both. Both of a pair are asked, and one yes is enough. */
    public function contradicts(Expectation $Other): bool;
}
