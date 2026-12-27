<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use JsonSerializable;

/** Who is let off what, for every tool, and why. */
final readonly class Exempt implements JsonSerializable
{
    /** @var list<string> */
    public array $subjects;

    /** @var list<string> */
    public array $from;

    /**
     * @param  BackedEnum|string|list<BackedEnum|string>  $subjects  folders, classes, or paths from the root
     * @param  string|list<string>  $from  classes of expectations, for what a ClassesIn asks, or names of an EveryClass or of a tool's rules
     * @param  bool  $mayChangeNothing  whether it may let nothing off. Who it is of has to be there all the same
     */
    public function __construct(BackedEnum|string|array $subjects, string|array $from, public string $because, public bool $mayChangeNothing = false)
    {
        $this->subjects = Name::all($subjects);
        $this->from = Name::all($from);
    }

    /** @return array{subjects: list<string>, from: list<string>, because: string, mayChangeNothing: bool} an expectation is there by its name() */
    public function jsonSerialize(): array
    {
        return [
            'subjects' => $this->subjects,
            'from' => array_map(fn (string $from): string => is_subclass_of($from, Expectation::class) ? $from::name() : $from, $this->from),
            'because' => $this->because,
            'mayChangeNothing' => $this->mayChangeNothing,
        ];
    }
}
