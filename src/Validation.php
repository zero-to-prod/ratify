<?php

namespace Zerotoprod\Ratify;

use JsonException;
use Zerotoprod\Ratify\Expectations\IsKind;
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
    private const array mayBeEmpty = [Expectations\MayUse::class, Expectations\UsedOnlyBy::class, Expectations\NoPublicMethodsBesides::class];

    /** @var list<string> */
    public private(set) array $mistakes = [];

    /** @var list<Held> what each folder says of each slot */
    public private(set) array $held = [];

    /** @param  list<Given>  $given */
    public function __construct(private readonly Ratify $Ratify, private readonly array $given) {}

    /** @param  array<mixed>  $planted */
    public function source(array $planted): void
    {
        $roots = $this->Ratify->Source->roots;
        $roots !== [] || $this->mistakes[] = 'source is empty. Say where the classes are, as in [\'Acme\' => \'src\'].';

        foreach ($roots as $namespace => $path) {
            preg_match('/^\w+(?:\\\\\w+)*$/', (string) $namespace) === 1 || $this->mistakes[] = "source has \"$namespace\", which is not a namespace.";
            str_contains("/$path/", '/../') && $this->mistakes[] = "source has $path, which is not in the root.";
        }

        in_array('', $planted, true) && $this->mistakes[] = 'planted has an empty path.';
    }

    /** What the tools read, and that no two have one name. */
    public function tools(): void
    {
        $tools = [];

        foreach ($this->Ratify->read(Tool::class) as $Tool) {
            isset($tools[$Tool->key()]) && $Tool::class !== $tools[$Tool->key()]::class
                && $this->mistakes[] = $tools[$Tool->key()]::class.' and '.$Tool::class." are both named {$Tool->key()}.";
            $tools[$Tool->key()] = $Tool;
            $Tool instanceof ExternalTool && array_push($this->mistakes, ...$Tool->mistakes());
        }

        $read = array_merge([], ...array_map(fn (Tool $Tool): array => $Tool->reads(), array_values($tools)));

        foreach ($this->given as $Given) {
            $Contribution = $Given->Contribution;

            if ($Contribution instanceof Tool || $Contribution instanceof Shape || $Contribution instanceof Rule) {
                continue;
            }

            array_any($read, fn (string $type): bool => $Contribution instanceof $type)
                || $this->mistakes[] = Given::classOf($Contribution)." {$Contribution->key()}, given by ".Given::namesOf($Given->paths).', is read by none of the tools: '.$this->toolNames().'.';
        }
    }

    public function shapes(): void
    {
        /** @var array<string, list<string>> $written the folders of the shapes of the definition itself, by what they stand for */
        $written = [];
        /** @var array<string, non-empty-list<Held>> $bySlot */
        $bySlot = [];

        foreach ($this->given as $Given) {
            $Shape = $Given->Contribution;

            if (! $Shape instanceof Shape) {
                continue;
            }

            if (in_array([], $Given->paths, true) && ! $Given->isReplacement) {
                $written[$Shape->key()][] = $Shape->folder;
            }

            if (! $this->isFolder($Shape->folder, 'A Shape')) {
                continue;
            }

            foreach ($this->heldBy($Shape, $Given) as $Held) {
                $bySlot[$Shape->key().' '.$Held->slot][] = $Held;
            }
        }

        foreach ($written as $folders) {
            count($folders) === 1 || $this->mistakes[] = 'Two shapes stand for the same folders: '.implode(' and ', $folders).'. Write them as one.';
        }

        foreach ($bySlot as $all) {
            $this->held[] = $this->one($all);
        }

        $this->conflicts();
    }

    /** @return list<Held> */
    private function heldBy(Shape $Shape, Given $Given): array
    {
        $about = "The shape of $Shape->folder";
        $names = Pattern::mentions($Shape->folder);

        $this->refused($Shape->refused, $about);
        $Shape->expect !== [] || $Shape->without !== [] || $Shape->refused !== [] || $this->mistakes[] = "$about asks nothing and switches nothing off.";
        $Shape->because !== '' || $this->mistakes[] = "$about has an empty reason. Leave it out when there is none.";
        $asked = [];

        foreach ($Shape->expect as $Expectation) {
            isset($asked[$Expectation::slot()]) && $this->mistakes[] = "$about has two of {$Expectation::slot()}.";

            if ($this->expectation($Expectation, "$Shape->folder.{$Expectation::name()}")) {
                $asked[$Expectation::slot()] = $Expectation;
                $unknown = self::unknown($Expectation, $names);
                $unknown === [] || $this->mistakes[] = "$about expects <".implode('>, <', $unknown).'>, which its folder does not have.';
            }
        }

        $off = [];
        $mayBeUnused = [];
        $isOfDefinition = in_array([], $Given->paths, true);

        foreach ($Shape->without as $Without) {
            $Without->because !== '' || $this->mistakes[] = "The `without` of $Shape->folder does not say why.";
            $Without->of !== [] || $this->mistakes[] = "The `without` of $Shape->folder names nothing.";

            foreach ($this->slots($Without->of, "The `without` of $Shape->folder") as $slot) {
                isset($asked[$slot]) && $this->mistakes[] = "$about both asks $slot and is without it.";
                $off[$slot] = $Without->because;
                // A preset cannot know what is asked above it, so it may have one as a guard.
                $mayBeUnused[$slot] = ! $isOfDefinition || $Without->optional || in_array($slot, $Given->took, true);
            }
        }

        $except = array_fill_keys(array_keys($asked + $off), []);

        foreach ($Shape->except as $Except) {
            $Except->because !== '' || $this->mistakes[] = "The `except` of $Shape->folder does not say why.";
            $Except->in !== [] && ! in_array('', $Except->in, true) || $this->mistakes[] = "The `except` of $Shape->folder names no class.";
            $unknown = array_diff(Pattern::mentions(...$Except->in), $names);
            $unknown === [] || $this->mistakes[] = "The `except` of $Shape->folder names <".implode('>, <', $unknown).'>, which its folder does not have.';

            foreach ($Except->of === [] ? array_keys($except) : $this->slots($Except->of, "The `except` of $Shape->folder") as $slot) {
                if (isset($except[$slot])) {
                    $except[$slot] += array_fill_keys($Except->in, $Except->because);
                } else {
                    $this->mistakes[] = "The `except` of $Shape->folder is of $slot, which the shape does not have.";
                }
            }
        }

        $held = [];

        foreach ($except as $slot => $classes) {
            $held[] = new Held($Shape->folder, $slot, $asked[$slot] ?? null, $off[$slot] ?? $Shape->because, $Shape->fix, $classes, $Given->paths, $Given->paths,
                // Whoever wrote a preset cannot know which folders there are.
                mayBeMissing: ! $isOfDefinition || $Given->isReplacement || $Shape->optional, mayBeUnused: $mayBeUnused[$slot] ?? false);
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
                $folder = $both === Folder::pattern($Held->folder) ? '' : " Or give $both a shape of its own.";
                $this->mistakes[] = "{$Held->name()}, given by $by, ".($agrees ? 'excepts what is asked by' : 'would replace')." {$Other->name()}, given by ".Given::namesOf($Other->paths)
                    .".\nA preset may change only what it brings. Settle it with a Replace or an Omit of the shape of $Held->folder.$folder";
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

        foreach ($this->Ratify->read(Rule::class) as $Rule) {
            $name = $Rule->name === '' ? 'A Rule' : $Rule->name;
            $Rule->name !== '' || $this->mistakes[] = 'A Rule has no name.';
            isset($ofShapes[$Rule->name]) && $this->mistakes[] = "$name is the name of what a shape asks. Give the Rule another.";
            $Rule->because !== '' || $this->mistakes[] = "$name does not say why.";
            $this->refused($Rule->refused, $name);
            $Rule->expect !== [] || $Rule->refused !== [] || $this->mistakes[] = "$name expects nothing.";
            $this->isWhole($Rule->Select) || $this->mistakes[] = "$name selects by something that is empty: ".json_encode($Rule->Select, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).'.';

            foreach ($Rule->expect as $Expectation) {
                if ($this->expectation($Expectation, $name)) {
                    $unknown = self::unknown($Expectation, $Rule->Select->captures());
                    $unknown === [] || $this->mistakes[] = "$name expects <".implode('>, <', $unknown).'>, which what it selects does not capture.';
                }
            }

            foreach ($this->owners($Rule->name) as $owner) {
                $this->mistakes[] = "$name is the name of a rule of $owner too, so that an exemption could mean either.";
            }
        }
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

        if ($Expectation instanceof IsKind && $Expectation->backing !== null && ($Expectation->value !== Kind::Enum || ! in_array($Expectation->backing, ['string', 'int'], true))) {
            $this->mistakes[] = "$rule expects {$Expectation->value->value} backed by $Expectation->backing, which nothing can be. Only an enum is backed, by string or int.";
        }

        // One of a project's own may mean something by an empty value.
        if (self::isOfPackage($Expectation)) {
            $value = array_values((array) $Expectation->jsonSerialize())[0] ?? null;

            if ($value === '' || (is_array($value) && (in_array('', $value, true) || in_array([], $value, true) || ($value === [] && ! in_array($Expectation::class, self::mayBeEmpty, true))))) {
                $this->mistakes[] = "$rule expects {$Expectation::name()} of nothing. Its value is empty.";
            }
        }

        array_any($this->Ratify->read(Adapter::class), fn (Adapter $Adapter): bool => $Adapter->supports($Expectation, $this->Ratify))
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

        foreach ($this->Ratify->read(Shape::class) as $Shape) {
            foreach ($Shape->expect as $Expectation) {
                $expectations[$Expectation::name()][$Expectation::class] = true;
            }
        }

        foreach ($this->Ratify->read(Rule::class) as $Rule) {
            foreach ($Rule->expect as $Expectation) {
                $expectations[$Expectation::name()][$Expectation::class] = true;
            }

            for ($queue = [$Rule->Select]; $queue !== [];) {
                $Selector = array_shift($queue);
                $selectors[$Selector::name()][$Selector::class] = true;
                $Selector instanceof HoldsSelectors && array_push($queue, ...$Selector->selectors());
            }
        }

        foreach ([...array_values($expectations), ...array_values($selectors)] as $classes) {
            count($classes) === 1 || $this->mistakes[] = implode(' and ', array_keys($classes)).' have one name(). Begin the one from outside the package with its vendor or tool.';
        }
    }

    /** @param  list<Covers>  $covers */
    public function covers(array $covers): void
    {
        $seen = [];

        foreach ($covers as $Covers) {
            $Covers->folders !== [] || $this->mistakes[] = 'A Covers names no folder.';

            foreach ($Covers->folders as $folder) {
                $this->isFolder($folder, 'A Covers');
                isset($seen[Folder::pattern($folder)]) && $this->mistakes[] = "$folder is covered twice.";
                $seen[Folder::pattern($folder)] = true;
                $unknown = array_diff(Pattern::mentions(...$Covers->classes), Pattern::mentions($folder));
                $unknown === [] || $this->mistakes[] = "The Covers of $folder names <".implode('>, <', $unknown).'>, which the folder does not have.';
            }
        }
    }

    /** @param  list<Exemption>  $exemptions */
    public function exemptions(array $exemptions): void
    {
        $slots = array_flip(array_map(fn (Held $Held): string => $Held->slot, $this->held));
        $ofShapes = [];
        $rules = [];

        foreach ($this->held as $Held) {
            $Held->Expectation === null || $ofShapes[$Held->name()] = $Held->Expectation::class;
        }

        $bySlot = [];

        foreach ($this->Ratify->read(Rule::class) as $Rule) {
            $rules[$Rule->name] = true;

            foreach ($Rule->expect as $Expectation) {
                $bySlot[$Expectation::slot()][$Rule->name] = $Rule->name;
            }
        }

        foreach ($exemptions as $Exemption) {
            $about = 'The exemption of '.($Exemption->of === [] ? 'nothing' : implode(', ', $Exemption->of));
            $Exemption->of !== [] || $this->mistakes[] = 'An Exemption names no rule.';
            $Exemption->in !== [] && ! in_array('', $Exemption->in, true) || $this->mistakes[] = "$about does not say where.";
            $Exemption->because !== '' || $this->mistakes[] = "$about does not say why.";

            foreach ($Exemption->of as $of) {
                if (is_subclass_of($of, Expectation::class)) {
                    isset($slots[$of::slot()]) || $this->mistakes[] = "exemptions names $of, which no shape asks. ".(isset($bySlot[$of::slot()]) ? 'What a Rule asks is exempt by its name: '.implode(', ', $bySlot[$of::slot()]).'.' : 'No Rule asks it either.');
                } elseif (isset($ofShapes[$of])) {
                    $this->mistakes[] = "exemptions names $of, which a shape asks. Name $ofShapes[$of], as another folder may come to ask it.";
                } elseif (! isset($rules[$of]) && $this->owners($of) === []) {
                    $this->mistakes[] = "exemptions names $of, which is not a Rule, and is a rule of none of the tools: ".$this->toolNames().'.';
                }
            }
        }
    }

    /** @return list<string> the tools that have a rule of this name */
    private function owners(string $rule): array
    {
        $owners = array_filter($this->Ratify->read(OwnsRules::class), fn (OwnsRules $OwnsRules): bool => $OwnsRules->owns($rule, $this->Ratify));

        return array_values(array_map(fn (OwnsRules $OwnsRules): string => $OwnsRules->key(), $owners));
    }

    private function toolNames(): string
    {
        return implode(', ', array_map(fn (Tool $Tool): string => $Tool->key(), $this->Ratify->read(Tool::class)));
    }

    private function isFolder(string $folder, string $about): bool
    {
        $before = count($this->mistakes);
        $roots = array_keys($this->Ratify->Source->roots);
        $names = Pattern::mentions($folder);
        preg_match('/[*$]/', $folder) !== 1 || $this->mistakes[] = "$about is for $folder, which has a * or \$. Write <Name> for one segment.";
        array_sum(array_map(fn (string $name): int => substr_count($folder, "<$name>"), $names)) === count($names) || $this->mistakes[] = "$about is for $folder, which has a <Name> twice.";
        $this->Ratify->Source->rootOf($folder) !== null || $this->mistakes[] = "$folder is in none of the namespaces of source: ".implode(', ', $roots).'.';

        return count($this->mistakes) === $before;
    }
}
