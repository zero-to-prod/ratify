<?php

namespace Zerotoprod\Ratify;

use JsonException;
use Zerotoprod\Ratify\Expectations\BeOfKind;
use Zerotoprod\Ratify\Selectors\HoldsSelectors;
use Zerotoprod\Ratify\Selectors\Pattern;

/**
 * The mistakes that a definition shows by itself. It collects them, so that one does not hide the next, and never looks at a file.
 *
 * @internal
 */
final class Validation
{
    /** Those that mean something with an empty list. */
    private const array mayBeEmpty = [Expectations\UseOnly::class, Expectations\BeUsedOnlyBy::class, Expectations\HaveNoPublicMethodsBesides::class];

    /** @var list<string> */
    public private(set) array $mistakes = [];

    /** @var list<Held> what each folder says of each slot */
    public private(set) array $held = [];

    /** @param  list<Given>  $given */
    public function __construct(private readonly Ratify $Ratify, private readonly array $given) {}

    /** @param  array<mixed>  $skipping */
    public function source(array $skipping): void
    {
        $roots = $this->Ratify->Source->roots;
        $roots !== [] || $this->mistakes[] = '`namespaces` is empty. Say where the classes are, as in [\'Acme\' => \'src\'].';

        foreach ($roots as $namespace => $path) {
            preg_match('/^\w+(?:\\\\\w+)*$/', (string) $namespace) === 1 || $this->mistakes[] = "`namespaces` has \"$namespace\", which is not a namespace.";
            str_contains("/$path/", '/../') && $this->mistakes[] = "`namespaces` has $path, which is not in the root.";
        }

        in_array('', $skipping, true) && $this->mistakes[] = '`skipping` has an empty path.';
    }

    /** What the tools read, and that no two have one name. */
    public function tools(): void
    {
        $tools = [];

        foreach ($this->Ratify->all(Tool::class) as $Tool) {
            isset($tools[$Tool->key()]) && $Tool::class !== $tools[$Tool->key()]::class
                && $this->mistakes[] = $tools[$Tool->key()]::class.' and '.$Tool::class." are both named {$Tool->key()}.";
            $tools[$Tool->key()] = $Tool;
            $Tool instanceof ExternalTool && array_push($this->mistakes, ...$Tool->mistakes());
        }

        $read = array_merge([], ...array_map(fn (Tool $Tool): array => $Tool->reads(), array_values($tools)));

        foreach ($this->given as $Given) {
            $Contribution = $Given->Contribution;

            if ($Contribution instanceof Tool || $Contribution instanceof ClassesIn || $Contribution instanceof EveryClass) {
                continue;
            }

            array_any($read, fn (string $type): bool => $Contribution instanceof $type)
                || $this->mistakes[] = Given::classOf($Contribution)." {$Contribution->key()}, given by ".Given::namesOf($Given->paths).', is read by none of the tools: '.$this->toolNames().'.';
        }
    }

    public function shapes(): void
    {
        /** @var array<string, list<string>> $written the folders of the ClassesIn of the definition itself, by what they stand for */
        $written = [];
        /** @var array<string, non-empty-list<Held>> $bySlot */
        $bySlot = [];

        foreach ($this->given as $Given) {
            $ClassesIn = $Given->Contribution;

            if (! $ClassesIn instanceof ClassesIn) {
                continue;
            }

            if ($ClassesIn->folders === []) {
                $this->mistakes[] = 'A ClassesIn names no folder.';

                continue;
            }

            if (in_array([], $Given->paths, true) && ! $Given->isReplacement) {
                $written[$ClassesIn->key()][] = $ClassesIn->folder;
            }

            if (! $this->isFolder($ClassesIn->folder, 'A ClassesIn')) {
                continue;
            }

            foreach ($this->heldBy($ClassesIn, $Given) as $Held) {
                $bySlot[$ClassesIn->key().' '.$Held->slot][] = $Held;
            }
        }

        foreach ($written as $folders) {
            count($folders) === 1 || $this->mistakes[] = 'Two ClassesIn stand for the same folders: '.implode(' and ', $folders).'. Write them as one.';
        }

        foreach ($bySlot as $all) {
            $this->held[] = $this->one($all);
        }

        $this->conflicts();
    }

    /** @return list<Held> */
    private function heldBy(ClassesIn $ClassesIn, Given $Given): array
    {
        $about = "The ClassesIn of $ClassesIn->folder";
        $names = Pattern::mentions($ClassesIn->folder);

        $this->refused($ClassesIn->refused, $about);
        $ClassesIn->must !== [] || $ClassesIn->needNot !== [] || $ClassesIn->refused !== [] || $ClassesIn->misplaced !== [] || $this->mistakes[] = "$about asks nothing and switches nothing off.";
        $ClassesIn->because !== '' || $this->mistakes[] = "$about has an empty reason. Leave it out when there is none.";
        $asked = [];

        foreach ($ClassesIn->must as $Expectation) {
            isset($asked[$Expectation::slot()]) && $this->mistakes[] = "$about has two of {$Expectation::slot()}.";

            if ($this->expectation($Expectation, "$ClassesIn->folder.{$Expectation::name()}")) {
                $asked[$Expectation::slot()] = $Expectation;
                $unknown = self::unknown($Expectation, $names);
                $unknown === [] || $this->mistakes[] = "$about expects <".implode('>, <', $unknown).'>, which its folder does not have.';
            }
        }

        $off = [];
        $mayBeUnused = [];
        $isOfDefinition = in_array([], $Given->paths, true);

        array_push($this->mistakes, ...$ClassesIn->misplaced);

        foreach ($ClassesIn->needNot as $class => $because) {
            // An empty one of the ClassesIn itself is reported as that.
            if ($because === null || ($because === '' && $ClassesIn->because !== '')) {
                $this->mistakes[] = "The `needNot` of $ClassesIn->folder does not say why.";
            }

            foreach ($this->slots([$class], "The `needNot` of $ClassesIn->folder") as $slot) {
                isset($asked[$slot]) && $this->mistakes[] = "$about has $slot in both `must` and `needNot`.";
                $off[$slot] = $because;
                // A preset cannot know what is asked above it, so it may have one as a guard.
                $mayBeUnused[$slot] = ! $isOfDefinition || in_array($slot, $Given->took, true);
            }
        }

        $except = array_fill_keys(array_keys($asked + $off), []);

        foreach ($ClassesIn->except as $Except) {
            $Except->because !== '' || $this->mistakes[] = "The `except` of $ClassesIn->folder does not say why.";
            $Except->subjects !== [] && ! in_array('', $Except->subjects, true) || $this->mistakes[] = "The `except` of $ClassesIn->folder names no class.";
            $unknown = array_diff(Pattern::mentions(...$Except->subjects), $names);
            $unknown === [] || $this->mistakes[] = "The `except` of $ClassesIn->folder names <".implode('>, <', $unknown).'>, which its folder does not have.';

            foreach ($Except->from === [] ? array_keys($except) : $this->slots($Except->from, "The `except` of $ClassesIn->folder") as $slot) {
                if (isset($except[$slot])) {
                    $except[$slot] += array_fill_keys($Except->subjects, $Except->because);
                } else {
                    $this->mistakes[] = "The `except` of $ClassesIn->folder is from $slot, which the ClassesIn does not have.";
                }
            }
        }

        $held = [];

        foreach ($except as $slot => $classes) {
            $held[] = new Held($ClassesIn->folder, $slot, $asked[$slot] ?? null, $off[$slot] ?? $ClassesIn->because, $ClassesIn->mayAutoFix, $classes, $Given->paths, $Given->paths,
                // Whoever wrote a preset cannot know which folders there are.
                mayBeMissing: ! $isOfDefinition || $Given->isReplacement || $ClassesIn->mayBeMissing, mayBeUnused: $mayBeUnused[$slot] ?? false);
        }

        return $held;
    }

    /**
     * @param  array<string>  $classes
     * @return list<string>
     */
    private function slots(array $classes, string $about): array
    {
        $slots = [];

        foreach ($classes as $class) {
            if (is_subclass_of($class, Expectation::class)) {
                $slots[] = $class::slot();
            } else {
                $this->mistakes[] = "$about names $class, which is not an expectation.";
            }
        }

        return $slots;
    }

    /** @param  non-empty-list<Held>  $all  what is said of one slot for the same folders */
    private function one(array $all): Held
    {
        // What the definition says is shown, or else the first by the alphabet, as the order of them says nothing.
        usort($all, fn (Held $one, Held $other): int => [! $one->isOfDefinition(), $one->folder, (string) $one->because] <=> [! $other->isOfDefinition(), $other->folder, (string) $other->because]);
        $paths = array_merge(...array_map(fn (Held $Held): array => $Held->paths, $all));
        // What is excepted is not added up: whoever is above all that differ says it, also when that is nothing.
        $Decides = array_find($all, fn (Held $Held): bool => array_all($all, fn (Held $Other): bool => $Held->exceptsAs($Other) || self::isAbove($Held->paths, $Other->paths)));
        $First = $Decides ?? $all[0];
        $given = "{$First->name()} is given by ".Given::namesOf($paths);

        if (array_any($all, fn (Held $Held): bool => ! $Held->agrees($First) || $Held->fix !== $First->fix)) {
            $this->mistakes[] = "$given. They differ, and must agree, or the definition has to have a Replace of it.";
        } elseif ($Decides === null) {
            $this->mistakes[] = "$given. They differ in what they except, and must agree, or the definition has to have a Replace of it.";
        }

        return new Held(
            $First->folder,
            $First->slot,
            $First->Expectation,
            $First->because ?? array_find(array_map(fn (Held $Held): ?string => $Held->because, $all), fn (?string $because): bool => $because !== null),
            $First->fix,
            $First->except,
            $paths,
            $First->paths,
            array_all($all, fn (Held $Held): bool => $Held->mayBeMissing),
            array_all($all, fn (Held $Held): bool => $Held->mayBeUnused),
        );
    }

    /** A preset may change only what it brings, and not what the definition, or another preset, says. It is decided by the folders as they are written. */
    private function conflicts(): void
    {
        foreach ($this->held as $Held) {
            foreach ($this->held as $Other) {
                if ($Held->slot !== $Other->slot || $Held === $Other || Folder::rank($Held->folder) < Folder::rank($Other->folder)) {
                    continue;
                }

                $both = Folder::both($Held->folder, $Other->folder);
                $agrees = $Held->agrees($Other);

                if ($both === null || self::isAbove($agrees ? $Held->exceptBy : $Held->paths, $Other->paths) || ($agrees ? ! self::isPassedOver($Held, $Other) : $this->isSettled($both, $Held, $Other))) {
                    continue;
                }

                $by = Given::namesOf($agrees ? $Held->exceptBy : $Held->paths);
                $folder = $both === Folder::pattern($Held->folder) ? '' : " Or give $both a ClassesIn of its own.";
                $this->mistakes[] = "{$Held->name()}, given by $by, ".($agrees ? 'excepts what is asked by' : 'would replace')." {$Other->name()}, given by ".Given::namesOf($Other->paths)
                    .".\nA preset may change only what it brings. Settle it with a Replace or an Omit of the ClassesIn of $Held->folder.$folder";
            }
        }
    }

    /**
     * Whether what the first excepts is not asked by the second either, although it is as deep: a folder that is written out comes before one
     * with a `<Name>`, with its exceptions, and what it gives back goes to the folders above both.
     */
    private static function isPassedOver(Held $Held, Held $Other): bool
    {
        return Folder::isWrittenOut($Held->folder) && Folder::rank($Held->folder)[0] === Folder::rank($Other->folder)[0]
            && array_any(array_keys($Held->except), fn (string $name): bool => Folder::both($name, $Other->folder) !== null);
    }

    /** Whether one that is nearer than both speaks for all that they share, and may. */
    private function isSettled(string $both, Held $Held, Held $Other): bool
    {
        return array_any($this->held, fn (Held $Third): bool => $Third->slot === $Held->slot && Folder::rank($Third->folder) > Folder::rank($Held->folder)
            && Folder::stands($Third->folder, $both) && self::isAbove($Third->paths, $Held->paths) && self::isAbove($Third->paths, $Other->paths));
    }

    /**
     * Whether each of the others comes by a path that one of these is above. One that does not is enough for a no, as what it gives is its own.
     *
     * @param  non-empty-list<list<Preset>>  $paths
     * @param  non-empty-list<list<Preset>>  $others
     */
    private static function isAbove(array $paths, array $others): bool
    {
        return array_all($others, fn (array $its): bool => array_any($paths, fn (array $path): bool => Given::isAbove($path, $its)));
    }

    public function rules(): void
    {
        $ofShapes = array_flip(array_map(fn (Held $Held): string => $Held->name(), $this->held));

        foreach ($this->Ratify->all(EveryClass::class) as $EveryClass) {
            $name = $EveryClass->name === '' ? 'An EveryClass' : $EveryClass->name;
            $EveryClass->name !== '' || $this->mistakes[] = 'An EveryClass has no name.';
            isset($ofShapes[$EveryClass->name]) && $this->mistakes[] = "$name is the name of what a ClassesIn asks. Give the EveryClass another.";
            $EveryClass->because !== '' || $this->mistakes[] = "$name does not say why.";
            $this->refused($EveryClass->refused, $name);
            $EveryClass->must !== [] || $EveryClass->refused !== [] || $this->mistakes[] = "$name expects nothing.";
            $this->isWhole($EveryClass->Select) || $this->mistakes[] = "$name selects by something that is empty: ".json_encode($EveryClass->Select, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).'.';

            foreach ($EveryClass->must as $Expectation) {
                if ($this->expectation($Expectation, $name)) {
                    $unknown = self::unknown($Expectation, $EveryClass->Select->captures());
                    $unknown === [] || $this->mistakes[] = "$name expects <".implode('>, <', $unknown).'>, which what it selects does not capture.';
                }
            }

            foreach ($this->owners($EveryClass->name) as $owner) {
                $this->mistakes[] = "$name is the name of a rule of $owner too, so that an exemption could mean either.";
            }
        }
    }

    /** The selectors that settings hold. */
    public function selectors(): void
    {
        foreach ($this->Ratify->all(SelectsClasses::class) as $Setting) {
            foreach ($Setting->selectors() as $Selector) {
                $this->isWhole($Selector) || $this->mistakes[] = "{$Setting->key()} selects by something that is empty: ".json_encode($Selector, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).'.';
            }
        }
    }

    /**
     * `**` reads as any number of names, and would mean what `*` does, so that less is asked than it seems. In a selector or
     * expectation of a project's own it may mean something.
     *
     * @param  array<string>  $skipping
     * @param  list<Exempt>  $exemptions
     */
    public function wildcards(array $skipping, array $exemptions): void
    {
        $this->wildcard('`skipping`', $skipping);

        foreach ($exemptions as $Exempt) {
            $this->wildcard('The exemption of '.implode(', ', $Exempt->from), $Exempt->subjects);
        }

        foreach ($this->Ratify->all(ClassesIn::class) as $ClassesIn) {
            $this->wildcard("The ClassesIn of $ClassesIn->folder", array_map($this->written(...), $ClassesIn->must));

            foreach ($ClassesIn->except as $Except) {
                $this->wildcard("The `except` of $ClassesIn->folder", $Except->subjects);
            }
        }

        foreach ($this->Ratify->all(EveryClass::class) as $EveryClass) {
            $this->wildcard($EveryClass->name, [$this->written($EveryClass->Select), ...array_map($this->written(...), $EveryClass->must)]);
        }

        foreach ($this->Ratify->all(NamesPlaces::class) as $Setting) {
            $this->wildcard($Setting->key(), $Setting->places());
        }

        foreach ($this->Ratify->all(SelectsClasses::class) as $Setting) {
            $this->wildcard($Setting->key(), array_map($this->written(...), $Setting->selectors()));
        }
    }

    /** @param  array<mixed>  $values  names, and arrays of them, which may be their keys */
    private function wildcard(string $about, array $values): void
    {
        foreach ($values as $key => $value) {
            foreach ([$key, $value] as $name) {
                is_string($name) && str_contains($name, '**') && $this->mistakes[] = "$about has $name. ** means no more than *. Write a * for each part of the name.";
            }

            is_array($value) && $this->wildcard($about, $value);
        }
    }

    /** @return array<mixed> the names that one of the package has */
    private function written(Selector|Expectation $One): array
    {
        // Each of those that it holds says for itself whether it is of the package.
        if ($One instanceof HoldsSelectors) {
            return array_map($this->written(...), $One->selectors());
        }

        $isOfPackage = $One instanceof Selector ? str_starts_with($One::class, __NAMESPACE__.'\Selectors\\') : self::isOfPackage($One);

        return $isOfPackage ? (array) $One->jsonSerialize() : [];
    }

    /** @param  list<string>  $refused */
    private function refused(array $refused, string $about): void
    {
        foreach ($refused as $what) {
            $this->mistakes[] = "$about expects $what, which is not an expectation.".(is_subclass_of($what, Expectation::class) ? ' Write `new` before it.' : '');
        }
    }

    /**
     * The names that nothing fills in. In a value of a project's own, `<word>` may be a part of it, as in `list<string>`, and is not taken for one.
     *
     * @param  list<string>  $names
     * @return array<string>
     */
    private static function unknown(Expectation $Expectation, array $names): array
    {
        return self::isOfPackage($Expectation) ? array_diff($Expectation->mentions(), $names) : [];
    }

    private static function isOfPackage(Expectation $Expectation): bool
    {
        return str_starts_with($Expectation::class, __NAMESPACE__.'\Expectations\\');
    }

    /** That it asks something that can be met, and that some tool checks it. False when it cannot be printed, as nothing can then be said of it. */
    private function expectation(Expectation $Expectation, string $rule): bool
    {
        try {
            json_encode($Expectation, JSON_THROW_ON_ERROR);
        } catch (JsonException $JsonException) {
            $this->mistakes[] = "$rule expects ".Given::classOf($Expectation).", which cannot be printed: {$JsonException->getMessage()}.";

            return false;
        }

        if ($Expectation instanceof BeOfKind && $Expectation->backedBy !== null && ($Expectation->value !== Kind::Enum || ! in_array($Expectation->backedBy, ['string', 'int'], true))) {
            $this->mistakes[] = "$rule expects {$Expectation->value->value} backed by $Expectation->backedBy, which nothing can be. Only an enum is backed, by string or int.";
        }

        // One of a project's own may mean something by an empty value.
        if (self::isOfPackage($Expectation)) {
            $value = array_values((array) $Expectation->jsonSerialize())[0] ?? null;

            if ($value === '' || (is_array($value) && (in_array('', $value, true) || in_array([], $value, true) || ($value === [] && ! in_array($Expectation::class, self::mayBeEmpty, true))))) {
                $this->mistakes[] = "$rule expects {$Expectation::name()} of nothing. Its value is empty.";
            }
        }

        array_any($this->Ratify->all(Checker::class), fn (Checker $Checker): bool => $Checker->canCheck($Expectation, $this->Ratify))
            || $this->mistakes[] = "No tool checks that $rule expects ".Given::classOf($Expectation).'.';

        return true;
    }

    /** Whether no selector of the package is without a name, which would select nothing, and under Not everything. */
    private function isWhole(Selector $Selector): bool
    {
        if ($Selector instanceof HoldsSelectors) {
            return $Selector->selectors() !== [] && array_all($Selector->selectors(), $this->isWhole(...));
        }

        $values = array_values((array) $Selector->jsonSerialize())[0] ?? null;

        return ! str_starts_with($Selector::class, __NAMESPACE__.'\Selectors\\') || (is_array($values) && $values !== [] && ! in_array('', $values, true));
    }

    /** That no two classes have one name in the JSON. */
    public function names(): void
    {
        $expectations = [];
        $selectors = [];

        foreach (['Expectations' => &$expectations, 'Selectors' => &$selectors] as $folder => &$names) {
            foreach (glob(__DIR__."/$folder/*.php") ?: [] as $file) {
                $class = __NAMESPACE__."\\$folder\\".basename($file, '.php');

                if (is_subclass_of($class, Expectation::class) || (is_subclass_of($class, Selector::class) && ! interface_exists($class))) {
                    $names[$class::name()][$class] = true;
                }
            }
        }

        unset($names);

        foreach ($this->Ratify->all(ClassesIn::class) as $ClassesIn) {
            foreach ($ClassesIn->must as $Expectation) {
                $expectations[$Expectation::name()][$Expectation::class] = true;
            }
        }

        foreach ($this->Ratify->all(EveryClass::class) as $EveryClass) {
            foreach ($EveryClass->must as $Expectation) {
                $expectations[$Expectation::name()][$Expectation::class] = true;
            }

        }

        $queue = array_merge(
            array_map(fn (EveryClass $EveryClass): Selector => $EveryClass->Select, $this->Ratify->all(EveryClass::class)),
            ...array_map(fn (SelectsClasses $Setting): array => $Setting->selectors(), $this->Ratify->all(SelectsClasses::class)),
        );

        while ($queue !== []) {
            $Selector = array_shift($queue);
            $selectors[$Selector::name()][$Selector::class] = true;
            $Selector instanceof HoldsSelectors && array_push($queue, ...$Selector->selectors());
        }

        foreach ([...array_values($expectations), ...array_values($selectors)] as $classes) {
            count($classes) === 1 || $this->mistakes[] = implode(' and ', array_keys($classes)).' have one name(). Begin the one from outside the package with its vendor or tool.';
        }
    }

    /** @param  list<CodeLivesIn>  $covers */
    public function covers(array $covers): void
    {
        $seen = [];

        foreach ($covers as $CodeLivesIn) {
            $CodeLivesIn->folders !== [] || $this->mistakes[] = 'A CodeLivesIn names no folder.';

            foreach ($CodeLivesIn->folders as $folder) {
                $this->isFolder($folder, 'A CodeLivesIn');
                isset($seen[Folder::pattern($folder)]) && $this->mistakes[] = "$folder is covered twice.";
                $seen[Folder::pattern($folder)] = true;
                $unknown = array_diff(Pattern::mentions(...$CodeLivesIn->eachContaining), Pattern::mentions($folder));
                $unknown === [] || $this->mistakes[] = "The CodeLivesIn of $folder names <".implode('>, <', $unknown).'>, which the folder does not have.';
            }
        }
    }

    /** @param  list<Exempt>  $exemptions */
    public function exemptions(array $exemptions): void
    {
        $slots = array_flip(array_map(fn (Held $Held): string => $Held->slot, $this->held));
        $ofShapes = [];
        $rules = [];

        foreach ($this->held as $Held) {
            $Held->Expectation === null || $ofShapes[$Held->name()] = $Held->Expectation::class;
        }

        $bySlot = [];

        foreach ($this->Ratify->all(EveryClass::class) as $EveryClass) {
            $rules[$EveryClass->name] = true;

            foreach ($EveryClass->must as $Expectation) {
                $bySlot[$Expectation::slot()][$EveryClass->name] = $EveryClass->name;
            }
        }

        foreach ($exemptions as $Exempt) {
            $about = 'The exemption of '.($Exempt->from === [] ? 'nothing' : implode(', ', $Exempt->from));
            $Exempt->from !== [] || $this->mistakes[] = 'An Exempt is from nothing.';
            $Exempt->subjects !== [] && ! in_array('', $Exempt->subjects, true) || $this->mistakes[] = "$about does not say who.";
            $Exempt->because !== '' || $this->mistakes[] = "$about does not say why.";

            foreach ($Exempt->from as $of) {
                if (is_subclass_of($of, Expectation::class)) {
                    isset($slots[$of::slot()]) || $this->mistakes[] = "An Exempt is from $of, which no ClassesIn asks. ".(isset($bySlot[$of::slot()]) ? 'What an EveryClass asks is exempt by its name: '.implode(', ', $bySlot[$of::slot()]).'.' : 'No EveryClass asks it either.');
                } elseif (isset($ofShapes[$of])) {
                    $this->mistakes[] = "An Exempt is from $of, which a ClassesIn asks. Name $ofShapes[$of], as another folder may come to ask it.";
                } elseif (! isset($rules[$of]) && $this->owners($of) === []) {
                    $this->mistakes[] = "An Exempt is from $of, which is not an EveryClass, and is a rule of none of the tools: ".$this->toolNames().'.'
                        // As in the order that Exemption had.
                        .(array_any($Exempt->subjects, fn (string $subject): bool => is_subclass_of($subject, Expectation::class)) ? ' Who is exempt comes first, and then from what.' : '');
                }
            }
        }
    }

    /** @return list<string> the tools that have a rule of this name */
    private function owners(string $rule): array
    {
        $owners = array_filter($this->Ratify->all(OwnsRules::class), fn (OwnsRules $OwnsRules): bool => $OwnsRules->owns($rule, $this->Ratify));

        return array_values(array_map(fn (OwnsRules $OwnsRules): string => $OwnsRules->key(), $owners));
    }

    private function toolNames(): string
    {
        return implode(', ', array_map(fn (Tool $Tool): string => $Tool->key(), $this->Ratify->all(Tool::class)));
    }

    private function isFolder(string $folder, string $about): bool
    {
        $before = count($this->mistakes);
        $roots = array_keys($this->Ratify->Source->roots);
        $names = Pattern::mentions($folder);
        preg_match('/[*$]/', $folder) !== 1 || $this->mistakes[] = "$about is for $folder, which has a * or \$. Write <Name> for one segment.";
        array_sum(array_map(fn (string $name): int => substr_count($folder, "<$name>"), $names)) === count($names) || $this->mistakes[] = "$about is for $folder, which has a <Name> twice.";
        $this->Ratify->Source->rootOf($folder) !== null || $this->mistakes[] = "$folder is in none of `namespaces`: ".implode(', ', $roots).'.';

        return count($this->mistakes) === $before;
    }
}
