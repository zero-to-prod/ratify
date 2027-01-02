<?php

namespace Zerotoprod\Ratify;

use Closure;

/**
 * All that a definition is given, with what its presets bring, after each Replace and Omit. The order they are given in decides
 * nothing.
 *
 * @internal
 */
final class Contributions
{
    /** @var list<Given> one for each value, with all that gave it */
    public private(set) array $given = [];

    /** @var list<string> */
    public private(set) array $mistakes = [];

    /** @var list<array{type: string, key: string, because: string, from: string, with: Contribution, was: list<Given>}> */
    public private(set) array $replaced = [];

    /** @var list<array{type: string, key: string, because: string, from: string, was: list<Given>}> */
    public private(set) array $omitted = [];

    /** @var list<array{from: string, tools: list<string>}> */
    public private(set) array $skipped = [];

    /** @var list<Tool>|null null until it is settled which there are */
    private ?array $tools = null;

    /** @param  list<Contribution|Preset|Replace|Omit>  $define */
    public function __construct(array $define)
    {
        // Which tools there are is settled first, as what a WhenUsing brings depends on it.
        $tools = array_values(array_filter(array_map(fn (Given $Given): Contribution => $Given->Contribution, $this->level($define, [])), fn (Contribution $Contribution): bool => $Contribution instanceof Tool));
        $this->tools = $tools;
        $this->mistakes = $this->replaced = $this->omitted = [];
        $this->given = $this->joined($this->level($define, []));
    }

    /**
     * What one level gives, and what its presets bring after its own changes to that.
     *
     * @param  list<Contribution|Preset|WhenUsing|Replace|Omit>  $define
     * @param  list<Preset>  $path
     * @return list<Given>
     */
    private function level(array $define, array $path): array
    {
        $own = [];
        $brought = [];
        $changes = [];

        foreach ($this->expanded($define, $path) as $One) {
            if ($One instanceof Replace || $One instanceof Omit) {
                $changes[] = $One;

                continue;
            }

            if ($One instanceof Contribution) {
                $own[] = new Given($One, [$path]);
            }

            if ($One instanceof Preset) {
                array_push($brought, ...$this->broughtBy($One, $path));
            }
        }

        return [...$own, ...$this->changed($brought, $own, $changes, $path)];
    }

    /**
     * @param  list<Preset>  $path
     * @return list<Given>
     */
    private function broughtBy(Preset $Preset, array $path): array
    {
        // By value, as a preset may bring another of its class.
        if (array_any($path, fn (Preset $Above): bool => Values::agree($Above, $Preset))) {
            $this->mistakes[] = $Preset::class.' brings itself, by '.Given::nameOf($path).'.';

            return [];
        }

        return $this->level($Preset->define(), [...$path, $Preset]);
    }

    /**
     * With what each WhenUsing brings in its place.
     *
     * @param  array<mixed>  $define
     * @param  list<Preset>  $path
     * @return list<Contribution|Preset|Replace|Omit>
     */
    private function expanded(array $define, array $path): array
    {
        $expanded = [];

        foreach ($define as $One) {
            if ($One instanceof WhenUsing && $path !== []) {
                $names = is_array($One->tools) ? $One->tools : [$One->tools];

                if (array_any($this->tools ?? [], fn (Tool $Tool): bool => array_any($names, fn (string $name): bool => $Tool instanceof $name))) {
                    $its = $this->expanded($this->listed(($One->define)(), $path), $path);

                    if (array_any($its, fn (object $Its): bool => $Its instanceof Tool || ($Its instanceof Preset && $this->hasTool($Its, $path)))) {
                        $this->mistakes[] = Given::nameOf($path).' brings a tool by a WhenUsing, which may not, as which tools there are is settled first.';
                    }

                    array_push($expanded, ...$its);
                } elseif ($this->tools !== null) {
                    $this->skipped[] = ['from' => Given::labelOf($path), 'tools' => $names];
                }
            } elseif ($One instanceof Contribution || $One instanceof Preset || $One instanceof Replace || $One instanceof Omit) {
                // Once for all of its folders, as the classes outside every one of them are held to it.
                $ClassesIn = $One instanceof ClassesIn ? $One : ($One instanceof Replace && $One->with instanceof ClassesIn ? $One->with : null);
                $OnlyHere = $ClassesIn?->onlyHereRule();

                if ($OnlyHere !== null) {
                    $expanded[] = $OnlyHere;
                }

                if ($One instanceof ClassesIn && count($One->folders) > 1 && $One->refused === [] && $One->misplaced === []) {
                    foreach ($One->folders as $folder) {
                        $expanded[] = $One->withFolder($folder);
                    }
                } elseif ($One instanceof Replace && $One->with instanceof ClassesIn && count($One->with->folders) > 1 && $One->with->refused === [] && $One->with->misplaced === []) {
                    foreach ($One->with->folders as $folder) {
                        $expanded[] = new Replace($One->with->withFolder($folder), $One->because);
                    }
                } else {
                    $expanded[] = $One;
                }
            } else {
                $this->mistakes[] = Given::nameOf($path).' may not bring '.get_debug_type($One).'.'.($One instanceof Except ? ' It goes in the `except` of a ClassesIn. For who is let off everywhere there is Exempt.' : '');
            }
        }

        return $expanded;
    }

    /**
     * What a WhenUsing returns, which nothing but its comment says the type of.
     *
     * @param  list<Preset>  $path
     * @return array<mixed>
     */
    private function listed(mixed $its, array $path): array
    {
        if (is_array($its)) {
            return $its;
        }

        $this->mistakes[] = Given::nameOf($path).' has a WhenUsing that returns '.get_debug_type($its).', and not a list.';

        return [];
    }

    /** Whether a class is a preset and nothing else, and so has no key to leave it out by. */
    private static function isOnlyPreset(string $class): bool
    {
        return is_subclass_of($class, Preset::class) && ! is_subclass_of($class, Contribution::class);
    }

    /** @param  list<Preset>  $path */
    private function hasTool(Preset $Preset, array $path): bool
    {
        [$mistakes, $replaced, $omitted, $skipped] = [$this->mistakes, $this->replaced, $this->omitted, $this->skipped];
        $given = $this->broughtBy($Preset, $path);
        [$this->mistakes, $this->replaced, $this->omitted, $this->skipped] = [$mistakes, $replaced, $omitted, $skipped];

        return array_any($given, fn (Given $Given): bool => $Given->Contribution instanceof Tool);
    }

    /**
     * @param  list<Given>  $brought
     * @param  list<Given>  $own
     * @param  list<Replace|Omit>  $changes
     * @param  list<Preset>  $path
     * @return list<Given>
     */
    private function changed(array $brought, array $own, array $changes, array $path): array
    {
        $done = [];

        foreach ($changes as $Change) {
            [$type, $key] = $Change instanceof Replace ? [$Change->with::class, $Change->with->key()] : [$Change->type, $Change->key];
            $name = ($Change instanceof Replace ? 'The Replace' : 'The Omit')." of $type $key, by ".Given::nameOf($path).',';
            $Change->because !== '' || $this->mistakes[] = "$name does not say why.";

            if (isset($done["$type $key"])) {
                Values::agree($done["$type $key"], $Change) || $this->mistakes[] = "$name is not the only change of it there. Write them as one.";

                continue;
            }

            $done["$type $key"] = $Change;
            $isMeant = fn (Given $Given): bool => $type === $Given->Contribution::class && $Given->Contribution->key() === $key;
            $meant = array_values(array_filter($brought, $isMeant));

            if ($meant === []) {
                $this->mistakes[] = $name.match (true) {
                    array_any($own, $isMeant) => ' is of what is given there itself. Change it where it is written.',
                    self::isOnlyPreset($type) => ' is of a preset, which cannot be left out as a whole. Name what it brings.',
                    default => ' is of nothing that a preset brings.',
                };

                continue;
            }

            // What a value brought with it goes with it.
            $gone = array_map(fn (Given $Given): Contribution => $Given->Contribution, $meant);
            $rest = array_values(array_filter($brought, fn (Given $Given): bool => ! $isMeant($Given)
                && ! array_any($gone, fn (Contribution $Contribution): bool => in_array($Contribution, array_merge(...$Given->paths), true))));
            $says = ['type' => $type, 'key' => $key, 'because' => $Change->because, 'from' => Given::labelOf($path)];

            if ($Change instanceof Omit) {
                $this->omitted[] = [...$says, 'was' => $meant];
                $brought = $rest;

                continue;
            }

            $took = [];
            $was = $meant;

            if ($Change->with instanceof ClassesIn) {
                [$left, $was, $took] = $this->withoutSlots($Change->with, $meant, $name);
                array_push($rest, ...$left);
            }

            $this->replaced[] = [...$says, 'with' => $Change->with, 'was' => $was];

            if ($Change->with instanceof Preset) {
                array_push($rest, ...$this->broughtBy($Change->with, $path));
            }

            $brought = [...$rest, new Given($Change->with, [$path], isReplacement: true, took: $took)];
        }

        return $brought;
    }

    /**
     * What is left of the ClassesIn of a folder when another takes over the slots that it names, what it takes, and the slots of that which they say something of.
     *
     * @param  list<Given>  $meant
     * @return array{list<Given>, list<Given>, list<string>}
     */
    private function withoutSlots(ClassesIn $With, array $meant, string $name): array
    {
        $asked = array_map(fn (Expectation $Expectation): string => $Expectation::slot(), $With->must);
        $slots = [...$asked, ...self::slotsOf(array_keys($With->needNot))];
        $left = [];
        $taken = [];
        $known = [];

        foreach ($meant as $Given) {
            /** @var ClassesIn $ClassesIn it has the type and the key of the Replace */
            $ClassesIn = $Given->Contribution;
            $its = array_map(fn (Expectation $Expectation): string => $Expectation::slot(), $ClassesIn->must);
            array_push($known, ...$its, ...self::slotsOf(array_keys($ClassesIn->needNot)));

            foreach ([false, true] as $isTaken) {
                $Part = self::part($ClassesIn, fn (string $slot): bool => in_array($slot, $slots, true) === $isTaken);

                if ($Part !== null) {
                    $isTaken ? $taken[] = new Given($Part, $Given->paths) : $left[] = new Given($Part, $Given->paths);
                }
            }
        }

        // What it says that its classes need not may be asked by a folder above, and is not for the preset to have asked there.
        $unmet = array_diff($asked, $known);
        $unmet === [] || $this->mistakes[] = "$name has ".implode(', ', $unmet).', which no preset asks there. Give the folder a ClassesIn for that.';

        return [$left, $taken, array_values(array_intersect($slots, $known))];
    }

    /**
     * The ClassesIn with some of its slots alone. null when it says nothing of them.
     *
     * @param  Closure(string): bool  $has
     */
    private static function part(ClassesIn $ClassesIn, Closure $has): ?ClassesIn
    {
        $only = fn (array $from): array => array_values(array_filter($from, fn (string $class): bool => array_all(self::slotsOf([$class]), $has)));
        $expect = array_values(array_filter($ClassesIn->must, fn (Expectation $Expectation): bool => $has($Expectation::slot())));
        $needNot = array_filter($ClassesIn->needNot, fn (string $class): bool => array_all(self::slotsOf([$class]), $has), ARRAY_FILTER_USE_KEY);
        $except = [];

        foreach ($ClassesIn->except as $Except) {
            $from = $only($Except->from);
            // One that names none is of all that is left.
            $Except->from !== [] && $from === [] || $except[] = new Except($Except->subjects, $Except->because, $from);
        }

        return $expect === [] && $needNot === [] ? null : new ClassesIn($ClassesIn->folder, $expect, $ClassesIn->because, $needNot, $except, $ClassesIn->mayAutoFix, $ClassesIn->mayBeMissing);
    }

    /**
     * Without what is no expectation, which is refused elsewhere.
     *
     * @param  array<string>  $classes
     * @return list<string>
     */
    private static function slotsOf(array $classes): array
    {
        $slots = [];

        foreach ($classes as $class) {
            is_subclass_of($class, Expectation::class) && $slots[] = $class::slot();
        }

        return $slots;
    }

    /**
     * @param  list<Given>  $all
     * @return list<Given> one for each value
     */
    private function joined(array $all): array
    {
        /** @var array<string, list<Given>> $byKey */
        $byKey = [];

        foreach ($all as $Given) {
            $name = $Given->Contribution::class.' '.$Given->Contribution->key();

            foreach ($byKey[$name] ?? [] as $index => $Other) {
                if (Values::agree($Other->Contribution, $Given->Contribution)) {
                    $byKey[$name][$index] = $Other->and($Given);

                    continue 2;
                }
            }

            $byKey[$name][] = $Given;
        }

        foreach ($byKey as $name => $values) {
            // Those of a ClassesIn are compared slot by slot.
            if (count($values) > 1 && ! $values[0]->Contribution instanceof ClassesIn) {
                $paths = array_merge(...array_map(fn (Given $Given): array => $Given->paths, $values));
                $this->mistakes[] = "$name is given by ".Given::namesOf($paths).'. They differ, and must agree.'
                    .(Given::isOfOneClass($paths) ? ' For each to have its own, the preset has to put what it is given, such as a namespace, in the name.' : '');
            }
        }

        return array_merge([], ...array_values($byKey));
    }
}
