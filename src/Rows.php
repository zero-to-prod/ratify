<?php

namespace Zerotoprod\Ratify;

use Closure;
use InvalidArgumentException;
use LogicException;
use SplObjectStorage;
use WeakMap;
use Zerotoprod\Ratify\Expectations\BeUsedOnlyBy;
use Zerotoprod\Ratify\Selectors\HoldsSelectors;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Selectors\OfKind;
use Zerotoprod\Ratify\Selectors\Pattern;

/**
 * What a definition asks of the project, and what is wrong with it. It reads the project when it is first asked, and once.
 *
 * @internal
 */
final class Rows
{
    /** What to say to a tool that asks for more than there is yet. */
    public const string early = 'What a tool can check is asked before it is settled what is asked of it. In canCheck(), canFix() and owns(), use all() and nothing else.';

    /** @var list<Row>|null */
    private ?array $all = null;

    /** @var array<string, list<Row>>|null */
    private ?array $rowsByRule = null;

    /** @var WeakMap<Checker, array{list: list<string>, set: array<string, true>}>|null */
    private ?WeakMap $rulesForCache = null;

    /** @var WeakMap<Checker, array<string, bool>>|null */
    private ?WeakMap $canCheckCache = null;

    /** @var array<string, true> */
    private readonly array $ruleNames;

    /** @var list<Problem>|null */
    private ?array $problems = null;

    /** @var list<string>|null */
    private ?array $visibleFiles = null;

    /** @var array<int, list<Checker>> */
    private array $checkersOf = [];

    /** @var array<int, string|null> */
    private array $missedBy = [];

    /** @var SplObjectStorage<Subject, list<Row>>|null */
    private ?SplObjectStorage $bySubject = null;

    private readonly Asking $Asking;

    /** Whether a tool is being asked what it can check or fix, which may not depend on what is asked of it. */
    private bool $isAsking = false;

    /** @var list<EveryClass> by name */
    private readonly array $rules;

    /** @var array<string, array<string, true>>|null by the name of each eachFolder: the lowercased classes that its folders which are there name and that are not excepted */
    private ?array $askedOfFolders = null;

    /** @var list<array{slot: ?string, rule: ?string, Place: Place, of: string, optional: bool}> each exemption of what Ratify asks, one thing in one place */
    private readonly array $exempt;

    /**
     * @param  list<Held>  $held
     * @param  list<CodeLivesIn>  $covers
     * @param  list<Exempt>  $exemptions
     * @param  list<Place>  $skipping
     */
    public function __construct(
        private readonly Ratify $Ratify,
        public readonly array $held,
        private readonly array $covers,
        private readonly array $exemptions,
        private readonly array $skipping,
    ) {
        $rules = $Ratify->all(EveryClass::class);
        usort($rules, fn (EveryClass $one, EveryClass $other): int => strcmp($one->name, $other->name));
        $names = array_flip(array_map(fn (EveryClass $EveryClass): string => $EveryClass->name, $rules));
        $exempt = [];

        foreach ($exemptions as $Exempt) {
            foreach ($Exempt->from as $of) {
                $slot = is_subclass_of($of, Expectation::class) ? $of::slot() : null;

                foreach ($slot !== null || isset($names[$of]) ? $Exempt->subjects : [] as $in) {
                    $exempt[] = ['slot' => $slot, 'rule' => $slot === null ? $of : null, 'Place' => new Place($in, $Ratify->Source), 'of' => $of, 'optional' => $Exempt->mayChangeNothing];
                }
            }
        }

        $ruleNames = [];

        foreach ($held as $Held) {
            $ruleNames[$Held->name()] = true;
        }

        foreach ($rules as $EveryClass) {
            $ruleNames[$EveryClass->name] = true;
        }

        $this->rules = $rules;
        $this->exempt = $exempt;
        $this->ruleNames = $ruleNames;
        $this->Asking = new Asking($held, $rules, $exempt, fn (): array => $this->askedOfFolders());
    }

    /** @return list<Row> */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $all = $this->ofSubjects($this->Ratify->Subjects->all());
        $byRule = [];

        foreach ($all as $Row) {
            $byRule[$Row->rule][] = $Row;
        }

        $this->rowsByRule = $byRule;

        return $this->all = $all;
    }

    /**
     * What is asked of some subjects alone, without reading the rest of the project.
     *
     * @param  iterable<Subject>  $subjects
     * @return list<Row>
     */
    public function ofSubjects(iterable $subjects): array
    {
        $rows = [];

        foreach ($subjects as $Subject) {
            array_push($rows, ...$this->rowsOf($Subject));
        }

        return $rows;
    }

    /** @return list<Row> */
    private function rowsOf(Subject $Subject): array
    {
        $this->bySubject ??= new SplObjectStorage;

        if ($this->bySubject->offsetExists($Subject)) {
            /** @var list<Row> $rows */
            $rows = $this->bySubject[$Subject];

            return $rows;
        }

        $rows = $this->Asking->of($Subject);
        $this->bySubject[$Subject] = $rows;

        return $rows;
    }

    /**
     * The rule names that this tool can check, without looking at the project.
     *
     * @return list<string>
     */
    public function rulesFor(Checker $Checker): array
    {
        return $this->cachedRulesFor($Checker)['list'];
    }

    /** @return array{list: list<string>, set: array<string, true>} */
    private function cachedRulesFor(Checker $Checker): array
    {
        $this->rulesForCache ??= new WeakMap;

        if (isset($this->rulesForCache[$Checker])) {
            return $this->rulesForCache[$Checker];
        }

        $rules = [];

        foreach ($this->held as $Held) {
            if ($Held->Expectation !== null && $this->canCheck($Checker, $Held->Expectation)) {
                $rules[] = $Held->name();
            }
        }

        foreach ($this->rules as $EveryClass) {
            foreach ($EveryClass->must as $Expectation) {
                if ($this->canCheck($Checker, $Expectation)) {
                    $rules[] = $EveryClass->name;

                    continue 2;
                }
            }
        }

        $list = array_values(array_unique($rules));

        return $this->rulesForCache[$Checker] = ['list' => $list, 'set' => array_fill_keys($list, true)];
    }

    /** Whether a tool can check an expectation, asked once for each kind of expectation. */
    private function canCheck(Checker $Checker, Expectation $Expectation): bool
    {
        $this->isAsking && throw new LogicException(self::early);

        $this->canCheckCache ??= new WeakMap;
        $values = $this->canCheckCache[$Checker] ?? [];
        $key = $Expectation::class;

        if (array_key_exists($key, $values)) {
            return $values[$key];
        }

        $result = $this->can(fn (): bool => $Checker->canCheck($Expectation, $this->Ratify));
        $values[$key] = $result;
        $this->canCheckCache[$Checker] = $values;

        return $result;
    }

    /**
     * What the tool has to check of one rule, without reading the rest of the project when the rule can be limited to a folder.
     *
     * @throws InvalidArgumentException when the rule is not of the definition, or not one that the tool can check
     */
    public function checksForRule(Checker $Checker, string $rule): Checks
    {
        isset($this->ruleNames[$rule])
            || throw new InvalidArgumentException("$rule is not a rule of the definition.");

        isset($this->cachedRulesFor($Checker)['set'][$rule])
            || throw new InvalidArgumentException("$rule is not a rule that {$Checker->key()} can check.");

        return $this->askedBy($Checker, $this->ruleRows($rule));
    }

    /** @return list<Row> */
    private function ruleRows(string $rule): array
    {
        if ($this->all !== null) {
            return $this->rowsByRule[$rule] ?? [];
        }

        $Held = array_find($this->held, fn (Held $Held): bool => $Held->name() === $rule);
        $paths = $Held === null ? null : $this->Ratify->Source->pathsForFolder($Held->folder);
        $subjects = $this->Ratify->subjectsInPaths($paths)->all();

        return array_values(array_filter($this->ofSubjects($subjects), fn (Row $Row): bool => $Row->rule === $rule));
    }

    /** @return list<Row> the same as all() has for it, and reads no file */
    public function of(Subject $Subject): array
    {
        if ($this->bySubject !== null && $this->bySubject->offsetExists($Subject)) {
            /** @var list<Row> $rows */
            $rows = $this->bySubject[$Subject];

            return $rows;
        }

        return $this->isAskable($Subject->path) ? $this->Asking->of($Subject) : [];
    }

    /** Whether anything can be asked of a file: it is in a folder of `namespaces`, and not skipped. */
    public function isAskable(string $path): bool
    {
        return $this->Ratify->Source->classOf($path) !== null && ! $this->isSkipped($path);
    }

    /** @return array<string, list<array{class: string|null, line: int|null, checks: list<array{must: string, rule: string, tools: list<string>}>, undecided: list<array{rule: string, message: string, tools: list<string>}>}>> what is asked of what each file declares, for a person to read */
    public function byFile(): array
    {
        $rows = [];

        foreach ($this->all() as $Row) {
            $Row->exempt === [] && $rows[spl_object_id($Row->Subject)][] = $Row;
        }

        $files = [];

        foreach ($this->Ratify->Subjects->all() as $Subject) {
            $checks = [];
            $undecided = [];

            foreach ($rows[spl_object_id($Subject)] ?? [] as $Row) {
                if ($Row->undecided === null) {
                    $checks[] = ['must' => $Row->expect[0]::name(), 'rule' => $Row->rule, 'tools' => $this->toolsOf($Row)];
                } else {
                    $undecided[] = ['rule' => $Row->rule, 'message' => $Row->undecided, 'tools' => $this->toolsOf($Row)];
                }
            }

            $files[$Subject->path][] = ['class' => $Subject->class, 'line' => $Subject->line, 'checks' => $checks, 'undecided' => $undecided];
        }

        return $files;
    }

    /** @param  list<Row>  $rows */
    public function askedBy(Checker $Checker, array $rows): Checks
    {
        $requirements = [];
        $undecided = [];

        foreach ($rows as $Row) {
            if ($Row->exempt !== [] || ! $this->isCheckedBy($Checker, $Row)) {
                continue;
            }

            if ($Row->undecided === null) {
                $requirements[] = new Requirement($Row->Subject, $Row->expect[0], $Row->rule, $Row->because, $Row->fix);
            } else {
                $undecided[] = new Undecided($Row->Subject, $Row->rule, $Row->undecided);
            }
        }

        return new Checks($requirements, $undecided);
    }

    /**
     * @param  list<Row>  $rows
     * @return list<Requirement>
     */
    public function fixedBy(Fixer $Fixer, array $rows): array
    {
        $rows = array_values(array_filter($rows, fn (Row $Row): bool => $Row->exempt === [] && $this->isFixedBy($Fixer, $Row)));

        return array_map(fn (Row $Row): Requirement => new Requirement($Row->Subject, $Row->expect[0], $Row->rule, $Row->because, $Row->fix), $rows);
    }

    /** @return list<string> the tools that may fix it, which says nothing of whether it is checked */
    public function fixersOf(Row $Row): array
    {
        return array_values(array_map(fn (Fixer $Fixer): string => $Fixer->key(), array_filter(
            $this->Ratify->all(Fixer::class),
            fn (Fixer $Fixer): bool => $this->isFixedBy($Fixer, $Row),
        )));
    }

    private function isFixedBy(Fixer $Fixer, Row $Row): bool
    {
        return $Row->fix && $Row->undecided === null && $Fixer->looksAt($Row->Subject->path) && $this->can(fn (): bool => $Fixer->canFix($Row->expect[0], $this->Ratify));
    }

    /** @return list<string> the tools that both can check it and look there */
    public function toolsOf(Row $Row): array
    {
        return array_map(fn (Checker $Checker): string => $Checker->key(), $this->checkersOf($Row));
    }

    /** @return list<Checker> those that both can check it and look there */
    private function checkersOf(Row $Row): array
    {
        $id = spl_object_id($Row);

        if (isset($this->checkersOf[$id])) {
            return $this->checkersOf[$id];
        }

        $checkers = [];

        foreach ($this->Ratify->all(Checker::class) as $Checker) {
            if ($Checker->looksAt($Row->Subject->path) && array_any($Row->expect, fn (Expectation $Expectation): bool => $this->canCheck($Checker, $Expectation))) {
                $checkers[] = $Checker;
            }
        }

        return $this->checkersOf[$id] = $checkers;
    }

    private function isCheckedBy(Checker $Checker, Row $Row): bool
    {
        $id = spl_object_id($Row);

        if (isset($this->checkersOf[$id])) {
            return array_any($this->checkersOf[$id], fn (Checker $One): bool => $One === $Checker || Values::agree($One, $Checker));
        }

        return $Checker->looksAt($Row->Subject->path) && array_any($Row->expect, fn (Expectation $Expectation): bool => $this->canCheck($Checker, $Expectation));
    }

    /**
     * What a tool says that it can check or fix.
     *
     * @param  Closure(): bool  $ask
     *
     * @throws LogicException when it asks in turn what is asked of it
     */
    private function can(Closure $ask): bool
    {
        $this->isAsking && throw new LogicException(self::early);
        $this->isAsking = true;

        try {
            return $ask();
        } finally {
            $this->isAsking = false;
        }
    }

    private function isSkipped(string $path): bool
    {
        return array_any($this->skipping, fn (Place $Place): bool => $Place->hasPath($path));
    }

    /** @return list<string> every PHP file that is not skipped */
    private function visibleFiles(): array
    {
        return $this->visibleFiles ??= array_values(array_filter(
            $this->Ratify->Source->files(),
            fn (string $path): bool => ! $this->isSkipped($path),
        ));
    }

    /** @return list<Problem> */
    public function problems(): array
    {
        if ($this->problems !== null) {
            return $this->problems;
        }

        $classes = array_values(array_filter(array_map(
            $this->Ratify->Source->classOf(...),
            $this->visibleFiles(),
        ), fn (?string $class): bool => $class !== null));

        $problems = [
            ...$this->places(),
            ...$this->namedBySettings(),
            ...new Accounted($this->covers, $classes, $this->Ratify->Source)->problems(),
            ...$this->dead(),
            ...$this->misspelled(),
            ...$this->eachFolder(),
            ...$this->unused(),
            ...$this->allowances(),
            ...$this->exceptions(),
            ...$this->switchedOff(),
            ...$this->ofRows(),
        ];
        $unique = [];

        foreach ($problems as $Problem) {
            $unique["{$Problem->kind->value} $Problem->about $Problem->message"] = $Problem;
        }

        ksort($unique, SORT_STRING);

        return $this->problems = array_values($unique);
    }

    /** @return list<Problem> what is named and is not there */
    private function places(): array
    {
        $Source = $this->Ratify->Source;
        $problems = [];

        foreach ($Source->roots as $namespace => $path) {
            is_dir("$Source->root/$path") || $problems[] = new Problem(ProblemKind::MissingFolder, $namespace, "`namespaces` has $path for $namespace, and there is no such folder.");
        }

        foreach ($this->held as $Held) {
            $isOptional = array_any($this->covers, fn (CodeLivesIn $CodeLivesIn): bool => $CodeLivesIn->mayBeMissing && array_any($CodeLivesIn->folders, fn (string $folder): bool => Folder::pattern($folder) === Folder::pattern($Held->folder)));

            if (! $Held->mayBeMissing && ! $isOptional && ! in_array(null, new Place($Held->folder, $Source)->found(), true)) {
                $problems[] = new Problem(ProblemKind::MissingFolder, $Held->folder, "There is no folder $Held->folder, which has a ClassesIn.");
            }

            foreach ($Held->isExceptOfDefinition() ? array_keys($Held->except) : [] as $name) {
                new Place($name, $Source)->found() !== [] || $problems[] = new Problem(ProblemKind::MissingClass, $name, "There is no $name, which the ClassesIn of $Held->folder excepts.");
            }
        }

        foreach ($this->skipping as $Place) {
            $Place->found() !== [] || $problems[] = new Problem(ProblemKind::MissingFolder, $Place->name, "There is no $Place->name, which is in `skipping`.");
        }

        foreach ($this->exemptions as $Exempt) {
            foreach ($Exempt->subjects as $in) {
                new Place($in, $Source)->found() !== [] || $problems[] = new Problem(ProblemKind::MissingFolder, $in, "There is no $in, where ".implode(', ', $Exempt->from).' is off.');
            }
        }

        return $problems;
    }

    /** @return list<Problem> the places of a setting that are not there, or that no tool which reads it looks at */
    private function namedBySettings(): array
    {
        $problems = [];

        foreach ($this->Ratify->all(NamesPlaces::class) as $Setting) {
            $readers = array_values(array_filter($this->Ratify->all(Tool::class), fn (Tool $Tool): bool => array_any($Tool->reads(), fn (string $type): bool => $Setting instanceof $type)));
            // One that does not say where it looks is taken to look everywhere.
            $looking = array_values(array_filter($readers, fn (Tool $Tool): bool => $Tool instanceof LooksAt));
            $mayBeUnseen = $readers !== [] && count($looking) === count($readers);

            foreach ($Setting->places() as $name) {
                $paths = $this->pathsNamed($name);

                if ($paths === []) {
                    $hint = str_contains($name, '/') || $this->Ratify->Source->rootOf($name) !== null ? '' : ' It is in none of `namespaces`. Write its path, such as `tests/Unit`.';
                    $problems[] = new Problem(ProblemKind::MissingFolder, $name, "There is no $name, which {$Setting->key()} is about.$hint");

                    continue;
                }

                $files = $mayBeUnseen ? $this->phpFiles($paths) : [];

                if ($files !== [] && ! array_any($files, fn (string $file): bool => ! $this->isSkipped($file) && array_any($looking, fn (LooksAt $Tool): bool => $Tool->looksAt($file)))) {
                    $problems[] = new Problem(ProblemKind::Unchecked, $Setting->key(), "{$Setting->key()} is about $name, where no tool that reads it looks.");
                }
            }
        }

        return $problems;
    }

    /** @return list<string> its folders and files, or else those that declare a class of it */
    private function pathsNamed(string $name): array
    {
        $paths = $this->Ratify->pathsOf($name);

        if ($paths !== []) {
            return $paths;
        }

        // A class that shares a file has none of its own.
        $Place = new Place($name, $this->Ratify->Source);

        return array_values(array_map(fn (Subject $Subject): string => $Subject->path, array_filter($this->Ratify->Subjects->all(), $Place->has(...))));
    }

    /**
     * @param  list<string>  $paths
     * @return list<string> the PHP files that are these, or in them
     */
    private function phpFiles(array $paths): array
    {
        $files = [];
        $cache = $this->Ratify->Source->cache();

        foreach ($paths as $path) {
            if (is_dir("{$this->Ratify->root}/$path")) {
                array_push($files, ...$cache->phpFilesIn($path));
            } elseif (str_ends_with($path, '.php')) {
                $files[] = $path;
            }
        }

        return $files;
    }

    /** Whether a selector matches a class. One that cannot be decided counts. */
    private function selects(Selector $Selector): bool
    {
        return array_any($this->Ratify->Subjects->all(), function (Subject $Subject) use ($Selector): bool {
            try {
                return $Subject->class !== null && $Selector->match($Subject) !== null;
            } catch (UnresolvedSubject) {
                return true;
            }
        });
    }

    /** @return list<Problem> */
    private function dead(): array
    {
        $asking = array_flip(array_map(fn (Row $Row): string => $Row->rule, $this->all()));
        $problems = [];

        foreach ($this->Ratify->all(EveryClass::class) as $EveryClass) {
            $EveryClass->mayMatchNothing || isset($asking[$EveryClass->name]) || $problems[] = new Problem(ProblemKind::DeadRule, $EveryClass->name, "$EveryClass->name asks nothing of anything. It selects nothing, or only kinds that it cannot be asked of.");
        }

        foreach ($this->Ratify->all(SelectsClasses::class) as $Setting) {
            foreach ($Setting->selectors() as $Selector) {
                $this->selects($Selector) || $problems[] = new Problem(ProblemKind::DeadRule, $Setting->key(), "{$Setting->key()} selects no class by ".json_encode($Selector, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).'.');
            }
        }

        return $problems;
    }

    /**
     * An allowance that changes nothing: a mayMatchNothing that allows nothing the project needs (see allowsNothing), a mayBeMissing where
     * the folder is there, and a mayBeMissing of a CodeLivesIn where its folders have classes. Those of a preset are not read, as a preset
     * cannot know what the project has.
     *
     * @return list<Problem>
     */
    private function allowances(): array
    {
        $problems = [];
        $asking = array_flip(array_map(fn (Row $Row): string => $Row->rule, $this->all()));

        foreach ($this->Ratify->own(EveryClass::class) as $EveryClass) {
            if ($EveryClass->mayMatchNothing && $this->allowsNothing($EveryClass, $asking)) {
                $problems[] = new Problem(ProblemKind::UnusedExemption, $EveryClass->name, "mayMatchNothing of $EveryClass->name changes nothing: its selector selects classes.");
            }
        }

        foreach ($this->Ratify->own(ClassesIn::class) as $ClassesIn) {
            if ($ClassesIn->mayBeMissing && array_all($ClassesIn->folders, fn (string $folder): bool => $this->holdsFile($folder))) {
                $problems[] = new Problem(ProblemKind::UnusedExemption, $ClassesIn->folder, "mayBeMissing of $ClassesIn->folder changes nothing: its folder is there.");
            }
        }

        // Each CodeLivesIn of the definition: it is not a contribution, so own() does not give it.
        foreach ($this->covers as $CodeLivesIn) {
            if ($CodeLivesIn->mayBeMissing && array_all($CodeLivesIn->folders, fn (string $folder): bool => $this->holdsClass($folder))) {
                $problems[] = new Problem(ProblemKind::UnusedExemption, implode(', ', $CodeLivesIn->folders), 'mayBeMissing of the CodeLivesIn of '.implode(', ', $CodeLivesIn->folders).' changes nothing: they have classes.');
            }
        }

        return $problems;
    }

    /**
     * Whether a mayMatchNothing changes nothing. Without it, a rule that asks nothing of anything is a DeadRule, and a name of the selector
     * that is not there is a MissingClass, unless the name is under a Not. So the flag changes nothing when the rule is asked of a class
     * that the selector selects, and every name outside a Not is there.
     *
     * @param  array<string, int>  $asking  the rules that are asked of something, by name
     */
    private function allowsNothing(EveryClass $EveryClass, array $asking): bool
    {
        if (! isset($asking[$EveryClass->name]) || ! $this->definitelySelects($EveryClass->Select)) {
            return false;
        }

        foreach (self::named($EveryClass->Select, isNot: false) as [$name, $isNot]) {
            if (! $isNot && ! $this->isThere($name)) {
                return false;
            }
        }

        return true;
    }

    /** Whether a subject is decided to be selected. One that cannot be decided is reported as undecided by Asking, and is not counted here. */
    private function definitelySelects(Selector $Selector): bool
    {
        return array_any($this->Ratify->Subjects->all(), function (Subject $Subject) use ($Selector): bool {
            try {
                return $Subject->class !== null && $Selector->match($Subject) !== null;
            } catch (InvalidArgumentException) {
                // Asking reads each of these as undecided: an UnresolvedSubject, or a capture that two patterns or branches give two values.
                return false;
            }
        });
    }

    /** Whether a folder holds a PHP file, as git sees it: an empty one is not there in a clean checkout. */
    private function holdsFile(string $folder): bool
    {
        $Place = new Place($folder, $this->Ratify->Source);

        return array_any($this->Ratify->Source->files(), fn (string $file): bool => $Place->hasPath($file));
    }

    /** Whether a folder has a class of the project in it, or below it. */
    private function holdsClass(string $folder): bool
    {
        return array_any($this->Ratify->Subjects->all(), fn (Subject $Subject): bool => $Subject->class !== null && Pattern::match($folder, $Subject->class, isBelow: true) !== null);
    }

    /** @return list<Problem> exemptions without which every class is asked the same */
    private function unused(): array
    {
        $still = [];

        foreach ($this->all() as $Row) {
            if ($Row->exempt === []) {
                $still[self::identity($Row)][] = $Row->rule;
            }
        }

        $used = [];
        $by = [];

        foreach ($this->all() as $Row) {
            foreach ($Row->exempt as $index) {
                if (isset($still[self::identity($Row)])) {
                    foreach ($still[self::identity($Row)] as $rule) {
                        $by[$index][] = ($Row->Subject->class ?? $Row->Subject->path)." is still asked {$Row->expect[0]::name()}, by $rule";
                    }
                } elseif (count($Row->exempt) === 1) {
                    $used[$index] = true;
                }
            }
        }

        $problems = [];

        foreach ($this->exempt as $index => $one) {
            // A flag that allows an exemption to change nothing, where it changes something.
            if ($one['optional'] && isset($used[$index]) && $one['Place']->found() !== []) {
                $problems[] = new Problem(ProblemKind::UnusedExemption, $one['of'], "mayChangeNothing of the exemption of {$one['of']} in {$one['Place']->name} is not needed: it turns {$one['of']} off there.");

                continue;
            }

            // What is not there is reported as that.
            if ($one['optional'] || isset($used[$index]) || $one['Place']->found() === []) {
                continue;
            }

            $rules = $one['slot'] === null || isset($by[$index]) ? [] : $this->asking($one['slot'], fn (Subject $Subject): bool => $one['Place']->has($Subject));
            $why = match (true) {
                isset($by[$index]) => implode('. ', array_unique($by[$index])),
                $rules !== [] => 'No ClassesIn asks it there. An EveryClass does, which is exempt by its name: '.implode(', ', array_keys($rules)),
                default => 'It is not asked there, or another exemption covers it',
            };
            $problems[] = new Problem(ProblemKind::UnusedExemption, $one['of'], "The exemption of {$one['of']} in {$one['Place']->name} changes nothing. $why.");
        }

        return $problems;
    }

    /**
     * What a selector or an expectation names in one of `namespaces`, and is not there. Under a Not, it would quietly select
     * everything; an expectation that names what is not there asks nothing of it.
     *
     * @return list<Problem>
     */
    private function misspelled(): array
    {
        $asking = array_flip(array_map(fn (Row $Row): string => $Row->rule, $this->all()));
        $problems = [];

        // A preset may rightly name what a project does not have, and a rule that asks nothing is reported as that.
        foreach ($this->Ratify->own(EveryClass::class) as $EveryClass) {
            foreach (isset($asking[$EveryClass->name]) ? self::named($EveryClass->Select, isNot: false) : [] as [$name, $isNot]) {
                if (($isNot || ! $EveryClass->mayMatchNothing) && ! $this->isThere($name)) {
                    $problems[] = new Problem(ProblemKind::MissingClass, $name, "There is no $name, which $EveryClass->name selects by.");
                }
            }
        }

        foreach ($this->Ratify->own(ClassesIn::class) as $ClassesIn) {
            foreach ($ClassesIn->must as $Expectation) {
                $Expectation instanceof NamesSymbols && $this->referenced($Expectation, "the ClassesIn of $ClassesIn->folder", $problems);
            }
        }

        foreach ($this->Ratify->own(EveryClass::class) as $EveryClass) {
            foreach ($EveryClass->must as $Expectation) {
                $Expectation instanceof NamesSymbols && $this->referenced($Expectation, $EveryClass->name, $problems);
            }
        }

        // Those of a preset too, as a setting with selectors is often one.
        foreach ($this->Ratify->all(SelectsClasses::class) as $Setting) {
            // One that selects nothing is reported as that.
            foreach (array_filter($Setting->selectors(), $this->selects(...)) as $Selector) {
                foreach (self::named($Selector, isNot: false) as [$name]) {
                    $this->isThere($name) || $problems[] = new Problem(ProblemKind::MissingClass, $name, "There is no $name, which {$Setting->key()} selects by.");
                }
            }
        }

        return $problems;
    }

    /**
     * Each folder of an EveryClass's `eachFolder` that is not excepted has the class that the selector names for it.
     *
     * @return list<Problem>
     */
    private function eachFolder(): array
    {
        $problems = [];

        foreach ($this->Ratify->own(EveryClass::class) as $EveryClass) {
            if ($EveryClass->eachFolder === null) {
                continue;
            }

            $found = new Place($EveryClass->eachFolder, $this->Ratify->Source)->found();

            foreach (array_keys(array_filter($found, fn (?string $class): bool => $class === null)) as $path) {
                $folder = $this->Ratify->Source->classOf($path) ?? $path;

                if (array_any($EveryClass->exceptFolders, fn (string $except): bool => Pattern::match($except, $folder) !== null)) {
                    continue;
                }

                foreach ($EveryClass->classesFor(Pattern::match($EveryClass->eachFolder, $folder) ?? []) as $class) {
                    $this->isThere($class) || $problems[] = new Problem(ProblemKind::MissingClass, $class, "$class is not there, which $EveryClass->name asks of $folder.");
                }
            }
        }

        return $problems;
    }

    /**
     * By the name of each EveryClass with an eachFolder: the lowercased classes that its folders which are there name, and that are not excepted.
     * A Named matches a name without regard to case, so the names are lowercased as Asking compares them. The project is read when it is first asked, as Rows is.
     *
     * @return array<string, array<string, true>>
     */
    private function askedOfFolders(): array
    {
        $this->askedOfFolders ??= array_reduce($this->rules, function (array $askedOf, EveryClass $EveryClass): array {
            if ($EveryClass->eachFolder === null) {
                return $askedOf;
            }

            $classes = [];

            foreach (new Place($EveryClass->eachFolder, $this->Ratify->Source)->found() as $path => $class) {
                $folder = $class === null ? ($this->Ratify->Source->classOf($path) ?? $path) : null;

                if ($folder === null || array_any($EveryClass->exceptFolders, fn (string $except): bool => Pattern::match($except, $folder) !== null)) {
                    continue;
                }

                foreach ($EveryClass->classesFor(Pattern::match($EveryClass->eachFolder, $folder) ?? []) as $name) {
                    $classes[strtolower($name)] = true;
                }
            }

            $askedOf[$EveryClass->name] = $classes;

            return $askedOf;
        }, []);

        return $this->askedOfFolders;
    }

    /**
     * @param  list<Problem>  $problems
     */
    private function referenced(NamesSymbols $Expectation, string $rule, array &$problems): void
    {
        foreach ($Expectation->symbols() as $name) {
            // A pattern may match nothing yet, and is not a name that has to be there.
            if (str_contains($name, '*') || str_contains($name, '<')) {
                continue;
            }

            $this->isThere($name) || $problems[] = new Problem(ProblemKind::MissingClass, $name, "There is no $name, which $rule expects {$Expectation->name()}.");
        }
    }

    /** @return list<array{string, bool}> each name that the selectors of the package have, and whether it is under a Not */
    private static function named(Selector $Selector, bool $isNot): array
    {
        if ($Selector instanceof HoldsSelectors) {
            return array_merge([], ...array_map(fn (Selector $One): array => self::named($One, $isNot || $Selector instanceof Not), $Selector->selectors()));
        }

        $names = $Selector instanceof OfKind || ! str_starts_with($Selector::class, __NAMESPACE__.'\Selectors\\') ? [] : array_values((array) $Selector->jsonSerialize())[0];

        return array_map(fn (string $name): array => [$name, $isNot], array_values(array_filter(is_array($names) ? $names : [], is_string(...))));
    }

    /** Whether something has the name, or it is not for this project to have. */
    private function isThere(string $name): bool
    {
        return $this->Ratify->Source->rootOf($name) === null
            || new Place($name, $this->Ratify->Source)->found() !== []
            || array_any($this->Ratify->Subjects->all(), fn (Subject $Subject): bool => $Subject->class !== null && Place::names($name, $Subject->class));
    }

    /**
     * What a ClassesIn excepts, and that changes nothing.
     *
     * @return list<Problem>
     */
    private function exceptions(): array
    {
        /** @var array<string, array{string, string, bool}> $all the folder and the name of each, and whether it changes what any class is asked */
        $all = [];

        foreach ($this->held as $index => $Held) {
            foreach ($Held->isExceptOfDefinition() ? array_keys($Held->except) : [] as $name) {
                $key = "$Held->folder $name";
                $all[$key] ??= [$Held->folder, $name, false];
                // It is of several slots, and one that it changes is enough.
                $all[$key][2] = $all[$key][2] || $this->changes($index, $Held->including($name), $name);
            }
        }

        $problems = [];

        foreach ($all as [$folder, $name, $isUsed]) {
            $Place = new Place($name, $this->Ratify->Source);
            $depth = substr_count($name, '\\') + 1;
            $why = match (true) {
                Folder::both($folder, $name) === null => 'which is not in it.'.$this->meant($name),
                Folder::stands($name, implode('\\', array_slice(explode('\\', $folder), 0, $depth))) => 'which is all of it. A ClassesIn that is to ask nothing is left out.',
                // What is not there is reported as that.
                $isUsed || $Place->found() === [] || ! array_any($this->Ratify->Subjects->all(), $Place->has(...)) => null,
                default => 'which changes nothing: what is there is asked the same without it.',
            };
            $why === null || $problems[] = new Problem(ProblemKind::UnusedExcept, $folder, "The ClassesIn of $folder excepts $name, $why");
        }

        return $problems;
    }

    /** The class of a path that is written where a class is. */
    private function meant(string $path): string
    {
        $class = $this->Ratify->Source->classOf(Place::path($path));

        return $class === null ? '' : " A class is excepted by its name: $class.";
    }

    /**
     * What a ClassesIn says that its classes need not, although nothing asks it there, or something still does.
     *
     * @return list<Problem>
     */
    private function switchedOff(): array
    {
        $problems = [];

        foreach ($this->held as $index => $Held) {
            if ($Held->Expectation !== null || $Held->mayBeUnused) {
                continue;
            }

            $isAsked = array_any($this->held, fn (Held $Other): bool => $Other->slot === $Held->slot && $Other->Expectation !== null
                && Folder::rank($Other->folder) <= Folder::rank($Held->folder) && Folder::both($Other->folder, $Held->folder) !== null);
            $rules = $this->asking($Held->slot, fn (Subject $Subject): bool => $Subject->class !== null && Pattern::match($Held->folder, $Subject->class, isBelow: true) !== null);

            if ($isAsked && ($rules === [] || $this->changes($index, null, $Held->folder))) {
                continue;
            }

            $why = $rules === []
                ? 'which nothing asks there. Leave it out.'
                : 'and '.array_values($rules)[0].' is still asked it, by an EveryClass. That is exempt by its name: '.implode(', ', array_keys($rules)).'.';
            $problems[] = new Problem(ProblemKind::UnusedNeedNot, $Held->folder, "The `needNot` of $Held->folder names $Held->slot, $why");
        }

        return $problems;
    }

    /**
     * The rules that ask something of a slot somewhere.
     *
     * @param  Closure(Subject): bool  $isThere
     * @return array<string, string> what each asks it of first, by its name
     */
    private function asking(string $slot, Closure $isThere): array
    {
        $names = array_flip(array_map(fn (EveryClass $EveryClass): string => $EveryClass->name, $this->rules));
        $asking = [];

        foreach ($this->all() as $Row) {
            if (isset($names[$Row->rule]) && $Row->exempt === [] && $Row->undecided === null && $slot === $Row->expect[0]::slot() && $isThere($Row->Subject)) {
                $asking[$Row->rule] ??= $Row->Subject->class ?? $Row->Subject->path;
            }
        }

        return $asking;
    }

    /**
     * Whether a class of a folder is asked something else when a ClassesIn says something else of a slot.
     *
     * @param  Held|null  $Instead  null: it says nothing of it
     */
    private function changes(int $index, ?Held $Instead, string $folder): bool
    {
        $held = $this->held;
        unset($held[$index]);
        $Asking = new Asking([...array_values($held), ...$Instead === null ? [] : [$Instead]], $this->rules, $this->exempt, fn (): array => $this->askedOfFolders());
        $asked = function (Subject $Subject) use ($Asking): bool {
            $of = function (array $rows): array {
                $asks = array_unique(array_map(self::identity(...), array_filter($rows, fn (Row $Row): bool => $Row->exempt === [])));
                sort($asks, SORT_STRING);

                return $asks;
            };

            return $of($Asking->of($Subject)) !== $of($this->Asking->of($Subject));
        };
        $pattern = Folder::pattern($folder);

        return array_any($this->Ratify->Subjects->all(), fn (Subject $Subject): bool => $Subject->class !== null && Place::names($pattern, $Subject->class) && $asked($Subject));
    }

    /** Who is asked what. */
    private static function identity(Row $Row): string
    {
        return "{$Row->Subject->path} {$Row->Subject->class} {$Row->Subject->line} ".($Row->undecided === null ? '' : $Row->rule).$Row->asks();
    }

    /**
     * Of what is asked of one class and broken in another: a file that a tool which checks it misses. null when one of the
     * tools looks at every file.
     */
    private function unseenOf(Row $Row): ?string
    {
        $unseen = null;

        foreach ($this->checkersOf($Row) as $Checker) {
            $missed = $this->missedBy($Checker);

            if ($missed === null) {
                return null;
            }

            $unseen ??= $missed;
        }

        return $unseen;
    }

    private function missedBy(Checker $Checker): ?string
    {
        $id = spl_object_id($Checker);

        if (! array_key_exists($id, $this->missedBy)) {
            $this->missedBy[$id] = array_find($this->visibleFiles(), fn (string $path): bool => ! $Checker->looksAt($path));
        }

        return $this->missedBy[$id];
    }

    /** @return list<Problem> */
    private function ofRows(): array
    {
        $problems = [];
        /** @var array<int, list<Row>> $bySubject */
        $bySubject = [];

        foreach ($this->all() as $Row) {
            if ($Row->exempt !== []) {
                continue;
            }

            $about = $Row->Subject->class ?? $Row->Subject->path;

            if ($Row->undecided !== null) {
                $problems[] = new Problem(ProblemKind::Undecided, $about, "Whether $Row->rule is asked of $about cannot be said. $Row->undecided");
            } else {
                $bySubject[spl_object_id($Row->Subject)][] = $Row;
            }

            if ($this->toolsOf($Row) === []) {
                $problems[$Row->rule] ??= new Problem(ProblemKind::Unchecked, $Row->rule, "$Row->rule is asked where no tool that checks it looks, such as {$Row->Subject->path}.");
            } elseif ($Row->expect[0] instanceof BeUsedOnlyBy && ($unseen = $this->unseenOf($Row)) !== null) {
                $problems[$Row->rule] ??= new Problem(ProblemKind::Unchecked, $Row->rule, "$Row->rule can be broken in any file, and no tool that checks it looks at all of them. One that is missed is $unseen.");
            }
        }

        foreach ($bySubject as $rows) {
            foreach ($rows as $index => $Row) {
                foreach (array_slice($rows, $index + 1) as $Other) {
                    if ($Row->expect[0]->contradicts($Other->expect[0]) || $Other->expect[0]->contradicts($Row->expect[0])) {
                        $about = $Row->Subject->class ?? $Row->Subject->path;
                        $problems[] = new Problem(ProblemKind::Contradiction, $about, "$about cannot meet both $Row->rule and $Other->rule.");
                    }
                }
            }
        }

        return array_values($problems);
    }
}
