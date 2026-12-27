<?php

namespace Zerotoprod\Ratify;

use BackedEnum;

/** Classes that a shape gives back to the folder above. */
final readonly class Except
{
    /** @var list<string> classes, or folders for all that is in them */
    public array $in;

    /** @var list<class-string<Expectation>> empty: all that the shape asks */
    public array $of;

    /**
     * @param  BackedEnum|string|list<BackedEnum|string>  $in  classes, or folders, in the folder of the shape
     * @param  class-string<Expectation>|list<class-string<Expectation>>  $of  which of what the shape asks. None: all of it
     */
    public function __construct(BackedEnum|string|array $in, public string $because, string|array $of = [])
    {
        $this->in = Name::all($in);
        $this->of = is_array($of) ? $of : [$of];
    }
}
