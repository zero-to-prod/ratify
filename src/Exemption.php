<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use JsonSerializable;

/** What is off somewhere, for every tool, and why. */
final readonly class Exemption implements JsonSerializable
{
    /** @var list<string> */
    public array $of;

    /** @var list<string> */
    public array $in;

    /**
     * @param  string|list<string>  $of  classes of expectations, for what shapes ask, or names of a Rule or of a tool's rules
     * @param  BackedEnum|string|list<BackedEnum|string>  $in  folders, classes, or paths from the root
     * @param  bool  $optional  whether it may switch nothing off. What it is in has to be there all the same
     */
    public function __construct(string|array $of, BackedEnum|string|array $in, public string $because, public bool $optional = false)
    {
        $this->of = Name::all($of);
        $this->in = Name::all($in);
    }

    /** @return array{of: list<string>, in: list<string>, because: string, optional: bool} an expectation is there by its name() */
    public function jsonSerialize(): array
    {
        return [
            'of' => array_map(fn (string $of): string => is_subclass_of($of, Expectation::class) ? $of::name() : $of, $this->of),
            'in' => $this->in,
            'because' => $this->because,
            'optional' => $this->optional,
        ];
    }
}
