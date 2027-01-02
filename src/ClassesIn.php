<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use JsonSerializable;
use LogicException;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Selectors\Pattern;

/**
 * What the classes of a folder, or of each of several folders, are held to, and of those below it. For each expectation the nearest folder wins, by slot. It holds
 * what it is given, and the definition that has it says what is wrong with it. To change that of a preset, put one in a Replace.
 */
final readonly class ClassesIn implements Contribution, JsonSerializable
{
    /** @var list<string> Its namespaces, in which `<Name>` is one segment. */
    public array $folders;

    /** Its namespace, in which `<Name>` is one segment. The first when it has several; see $folders. */
    public string $folder;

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
     * What is wrong with what was given for `needNot` and `except`, which the definition refuses.
     *
     * @internal
     *
     * @var list<string>
     */
    public array $misplaced;

    /** @var array<class-string<Expectation>, string|null> why each expectation that a folder above asks is not asked here, by its class. null: no reason was given */
    public array $needNot;

    /** @var list<Except> */
    public array $except;

    /** @var list<class-string<Reversible>> the expectations of `must` that only this folder may meet, so the classes outside it must meet their opposite */
    public array $onlyHere;

    /**
     * @param  BackedEnum|string|list<BackedEnum|string>  $folder  its namespace, or the namespaces that have the same rule
     * @param  Expectation|list<Expectation>  $must  one for each slot
     * @param  string|null  $because  null: no reason was given
     * @param  class-string<Expectation>|list<class-string<Expectation>>|array<class-string<Expectation>, string|null>  $needNot  what a folder above asks, and this one does not, by slot. With a reason of its own as the value, or else it is $because. In a preset, only of what it brings itself
     * @param  Except|list<Except>  $except  in a preset, only of what it brings itself
     * @param  bool  $mayAutoFix  whether a tool may fix it. It has to be met either way
     * @param  bool  $mayBeMissing  whether the folder may be missing. That of a preset always may
     * @param  class-string<Reversible>|list<class-string<Reversible>>  $onlyHere  expectations of `must` that only this folder may meet. The classes outside it are held to their opposite, as a rule of its own
     */
    public function __construct(
        BackedEnum|string|array $folder,
        Expectation|array|string $must = [],
        public ?string $because = null,
        Expectation|string|array $needNot = [],
        Except|array $except = [],
        public bool $mayAutoFix = true,
        public bool $mayBeMissing = false,
        string|array $onlyHere = [],
    ) {
        $this->folders = Name::all($folder);
        $this->folder = $this->folders[0] ?? '';
        [$this->must, $this->refused] = Values::sorted(is_array($must) ? $must : [$must], Expectation::class);
        [$this->needNot, $misplaced] = $this->reasons(is_array($needNot) ? $needNot : [$needNot]);
        [$this->except, $others] = Values::sorted(is_array($except) ? $except : [$except], Except::class);
        [$this->onlyHere, $onlyHereMistakes] = $this->onlyHereGiven(is_array($onlyHere) ? $onlyHere : [$onlyHere]);
        $this->misplaced = [...$misplaced, ...array_map(fn (string $type): string => "The `except` of $this->folder has $type, and takes an Except.", $others), ...$onlyHereMistakes];
    }

    /**
     * The rule that holds the classes outside the folders to the opposite of each expectation that is `onlyHere`. Nothing when none is.
     * It is not for a folder with a <Name>, as there is no one class that it stands for.
     */
    public function onlyHereRule(): ?EveryClass
    {
        $only = array_values(array_filter($this->must, fn (Expectation $Expectation): bool => in_array($Expectation::class, $this->onlyHere, true)));

        if ($only === [] || $this->misplaced !== [] || $this->refused !== []) {
            return null;
        }

        $folders = implode(', ', $this->folders);

        return new EveryClass(
            new Not(new In(...$this->folders)),
            must: array_map(fn (Expectation $Expectation): Expectation => $Expectation instanceof Reversible ? $Expectation->reverse() : throw new LogicException($Expectation::class.' is not reversible.'), $only),
            because: implode('; ', array_map(fn (Expectation $Expectation): string => "Only $folders may ".$Expectation->describe(), $only)).'.',
            name: $this->key().'.onlyHere',
            mayAutoFix: false,
        );
    }

    /**
     * The expectations that `onlyHere` names, which `must` asks and which have an opposite, with what is wrong with the others.
     *
     * @param  array<mixed>  $given
     * @return array{list<class-string<Reversible>>, list<string>}
     */
    private function onlyHereGiven(array $given): array
    {
        $onlyHere = [];
        $mistakes = [];

        foreach ($given as $class) {
            if (! is_string($class) || ! is_subclass_of($class, Reversible::class)) {
                $mistakes[] = "The `onlyHere` of $this->folder names ".(is_string($class) ? $class : get_debug_type($class)).', which has no opposite.';
            } elseif (! array_any($this->must, fn (Expectation $Expectation): bool => $Expectation::class === $class)) {
                $mistakes[] = "The `onlyHere` of $this->folder names $class, which `must` does not ask.";
            } else {
                $onlyHere[] = $class;
            }
        }

        if ($onlyHere !== [] && Pattern::mentions(...$this->folders) !== []) {
            $mistakes[] = "The `onlyHere` of $this->folder is for a folder with <Name>, which is one of many. Name one folder.";
        }

        return [array_values(array_unique($onlyHere, SORT_REGULAR)), $mistakes];
    }

    /**
     * @param  array<mixed>  $needNot
     * @return array{array<class-string<Expectation>, string|null>, list<string>} the reason of each, and what is wrong with the others
     */
    private function reasons(array $needNot): array
    {
        $reasons = [];
        $misplaced = [];

        foreach ($needNot as $key => $value) {
            $class = is_string($key) ? $key : $value;

            if (! is_string($class)) {
                $type = get_debug_type($class);
                $misplaced[] = "The `needNot` of $this->folder has a value of $type. Name the class: $type::class.";
            } elseif (! is_subclass_of($class, Expectation::class)) {
                $misplaced[] = "The `needNot` of $this->folder names $class, which is not an expectation.";
            } else {
                $reasons[$class] = is_string($key) && is_string($value) ? $value : $this->because;
            }
        }

        return [$reasons, $misplaced];
    }

    /** The same rule for one of its folders.
     *
     * @internal
     */
    public function withFolder(string $folder): self
    {
        return new self(
            $folder,
            $this->must,
            $this->because,
            $this->needNot,
            $this->except,
            $this->mayAutoFix,
            $this->mayBeMissing,
            $this->onlyHere,
        );
    }

    /** The same for all that stand for the same folders, whatever their `<Name>`s are. */
    public function key(): string
    {
        $patterns = array_values(array_unique(array_map(Folder::pattern(...), $this->folders)));
        sort($patterns, SORT_STRING);

        return implode('|', $patterns);
    }

    /** @return array{must: list<mixed>, because: ?string, needNot: object, except: list<mixed>, mayAutoFix: bool, mayBeMissing: bool, onlyHere?: list<string>} */
    public function jsonSerialize(): array
    {
        $names = fn (array $classes): array => array_values(array_map(fn (string $class): string => $class::name(), $classes));

        return [
            'must' => array_map(fn (Expectation $Expectation): mixed => $Expectation->jsonSerialize(), $this->must),
            'because' => $this->because,
            'needNot' => (object) array_combine($names(array_keys($this->needNot)), $this->needNot),
            'except' => array_map(fn (Except $Except): array => ['subjects' => $Except->subjects, 'from' => $names($Except->from), 'because' => $Except->because], $this->except),
            'mayAutoFix' => $this->mayAutoFix,
            'mayBeMissing' => $this->mayBeMissing,
            // Only when it is used, so that a definition without it reads as it did.
            ...($this->onlyHere === [] ? [] : ['onlyHere' => $names($this->onlyHere)]),
        ];
    }
}
