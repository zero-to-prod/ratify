<?php

namespace Zerotoprod\Ratify;

use BackedEnum;

/** Classes that a ClassesIn gives back to the folder above. */
final readonly class Except
{
    /** @var list<string> classes, or folders for all that is in them */
    public array $subjects;

    /** @var list<class-string<Expectation>> empty: all that the ClassesIn asks */
    public array $from;

    /**
     * @param  BackedEnum|string|list<BackedEnum|string>  $subjects  classes, or folders, in the folder of the ClassesIn
     * @param  class-string<Expectation>|list<class-string<Expectation>>  $from  which of what the ClassesIn asks. None: all of it
     */
    public function __construct(BackedEnum|string|array $subjects, public string $because, string|array $from = [])
    {
        $this->subjects = Name::all($subjects);
        $this->from = is_array($from) ? $from : [$from];
    }
}
