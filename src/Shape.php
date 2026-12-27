<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use JsonSerializable;

/**
 * What the classes of a folder are held to, and of those below it. For each expectation the nearest folder wins, by slot. It holds
 * what it is given, and the definition that has it says what is wrong with it. To change that of a preset, put one in a Replace.
 */
final readonly class Shape implements Contribution, JsonSerializable
{
    /** Its namespace, in which `<Name>` is one segment. */
    public string $folder;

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

    /** @var list<Without> */
    public array $without;

    /** @var list<Except> */
    public array $except;

    /**
     * @param  Expectation|list<Expectation>  $expect  one for each slot
     * @param  string|null  $because  null: no reason was given
     * @param  Without|list<Without>  $without  in a preset, only of what it brings itself
     * @param  Except|list<Except>  $except  in a preset, only of what it brings itself
     * @param  bool  $fix  permission to fix. A tool says whether it can
     * @param  bool  $optional  whether the folder may be missing. That of a preset always may
     */
    public function __construct(
        BackedEnum|string $folder,
        Expectation|array|string $expect = [],
        public ?string $because = null,
        Without|array $without = [],
        Except|array $except = [],
        public bool $fix = true,
        public bool $optional = false,
    ) {
        $this->folder = Name::of($folder);
        [$this->expect, $this->refused] = Values::sorted(is_array($expect) ? $expect : [$expect], Expectation::class);
        $this->without = is_array($without) ? $without : [$without];
        $this->except = is_array($except) ? $except : [$except];
    }

    /** The same for all that stand for the same folders, whatever their `<Name>`s are. */
    public function key(): string
    {
        return Folder::pattern($this->folder);
    }

    /** @return array{expect: list<mixed>, because: ?string, without: list<mixed>, except: list<mixed>, fix: bool, optional: bool} */
    public function jsonSerialize(): array
    {
        $names = fn (array $classes): array => array_map(fn (string $class): string => $class::name(), $classes);

        return [
            'expect' => array_map(fn (Expectation $Expectation): mixed => $Expectation->jsonSerialize(), $this->expect),
            'because' => $this->because,
            'without' => array_map(fn (Without $Without): array => ['of' => $names($Without->of), 'because' => $Without->because, 'optional' => $Without->optional], $this->without),
            'except' => array_map(fn (Except $Except): array => ['in' => $Except->in, 'of' => $names($Except->of), 'because' => $Except->because], $this->except),
            'fix' => $this->fix,
            'optional' => $this->optional,
        ];
    }
}
