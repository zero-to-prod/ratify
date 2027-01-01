<?php

namespace Zerotoprod\Ratify;

use Closure;
use InvalidArgumentException;
use Zerotoprod\Ratify\Selectors\Pattern;

/**
 * What a definition asks of a subject. Precedence is settled here, so that no tool has to.
 *
 * @internal
 */
final readonly class Asking
{
    /** @var array<string, list<Held>> by lowercased literal folder */
    private array $literal;

    /** @var array<string, list<Held>> by folder with < or * */
    private array $wildcard;

    /**
     * @param  list<Held>  $held
     * @param  list<EveryClass>  $rules
     * @param  list<array{slot: ?string, rule: ?string, Place: Place}>  $exempt  each of one thing in one place
     * @param  (Closure(): array<string, array<string, true>>)|null  $askedOfFolders  by the name of each eachFolder, the lowercased classes that its folders which are there name. Read when first needed.
     */
    public function __construct(array $held, private array $rules, private array $exempt, private ?Closure $askedOfFolders = null)
    {
        $literal = [];
        $wildcard = [];

        foreach ($held as $Held) {
            $folder = $Held->folder;

            if ($folder !== '' && Folder::isWrittenOut($folder) && ! str_ends_with($folder, '\\')) {
                $literal[strtolower($folder)][] = $Held;
            } else {
                $wildcard[$folder][] = $Held;
            }
        }

        $this->literal = $literal;
        $this->wildcard = $wildcard;
    }

    /**
     * @return list<Row>
     *
     * @throws IncompleteSubject
     */
    public function of(Subject $Subject): array
    {
        $Subject->class === null || $Subject->kind !== null || throw new IncompleteSubject($Subject, 'kind');

        return [...$this->byShapes($Subject), ...$this->byRules($Subject)];
    }

    /** @return list<Row> */
    private function byShapes(Subject $Subject): array
    {
        if ($Subject->class === null) {
            return [];
        }

        $slots = [];
        $segments = explode('\\', $Subject->class);
        $prefix = '';

        foreach ($segments as $index => $segment) {
            if ($index === count($segments) - 1) {
                break;
            }

            $prefix = $index === 0 ? $segment : $prefix.'\\'.$segment;

            foreach ($this->literal[strtolower($prefix)] ?? [] as $Held) {
                $slots[$Held->slot][substr_count($Held->folder, '\\')][1][] = [$Held, []];
            }
        }

        foreach ($this->wildcard as $folder => $all) {
            $captures = Pattern::match($folder, $Subject->class, isBelow: true);

            if ($captures === null) {
                continue;
            }

            foreach ($all as $Held) {
                $slots[$Held->slot][substr_count($folder, '\\')][Folder::isWrittenOut($folder) ? 1 : 0][] = [$Held, $captures];
            }
        }

        ksort($slots, SORT_STRING);
        $rows = [];

        foreach ($slots as $slot => $depths) {
            krsort($depths);

            foreach ($depths as $depth => $ranked) {
                // A folder that is written out comes before one with a <Name>, with its exceptions.
                $left = array_values(array_filter($ranked[1] ?? $ranked[0], fn (array $one): bool => ! $this->isExcepted($one[0], $one[1], $Subject->class)));

                if ($left !== []) {
                    $Row = $this->decided($Subject, $slot, $depth, $left);
                    $Row === null || $rows[] = $Row;

                    break;
                }
            }
        }

        return $rows;
    }

    /**
     * @param  non-empty-list<array{Held, array<string, string>}>  $left  as near as one another
     */
    private function decided(Subject $Subject, string $slot, int $depth, array $left): ?Row
    {
        $byAsked = [];
        $names = [];
        $unfilled = null;

        foreach ($left as [$Held, $captures]) {
            $Expectation = $Held->Expectation?->bind($captures);
            $unfilled ??= $Expectation === null ? null : self::unfilled($Expectation, $captures);
            $byAsked[json_encode($Expectation, JSON_THROW_ON_ERROR)] = $Expectation;
            $names[$Held->folder] = $Held;
        }

        ksort($names, SORT_STRING);
        $expect = array_values(array_filter($byAsked, fn (?Expectation $Expectation): bool => $Expectation !== null && self::isFor($Expectation, $Subject)));

        if ($expect === []) {
            return null;
        }

        $First = array_values($names)[0];
        $undecided = $unfilled;

        if (count($byAsked) > 1) {
            $folder = implode('\\', array_slice(explode('\\', (string) $Subject->class), 0, $depth + 1));
            $undecided = implode(' and ', array_keys($names))." are as near, and differ on $slot. Give $folder a ClassesIn of its own.";
        }

        return new Row(
            $Subject,
            $First->name(),
            $expect,
            array_find(array_map(fn (Held $Held): ?string => $Held->because, $names), fn (?string $because): bool => $because !== null),
            array_all($names, fn (Held $Held): bool => $Held->fix),
            $undecided,
            $this->exemptedBy($Subject, slot: $slot),
        );
    }

    /** @return list<Row> */
    private function byRules(Subject $Subject): array
    {
        $rows = [];
        $askedOf = $this->askedOfFolders === null ? [] : ($this->askedOfFolders)();

        foreach ($this->rules as $EveryClass) {
            $expect = array_values(array_filter($EveryClass->must, fn (Expectation $Expectation): bool => self::isFor($Expectation, $Subject)));

            // So that nothing has to be known of what it could not be asked of.
            if ($expect === []) {
                continue;
            }

            // An eachFolder asks only of the classes that its folders which are there name. A class with no folder is not asked.
            if (isset($askedOf[$EveryClass->name]) && ! isset($askedOf[$EveryClass->name][strtolower((string) $Subject->class)])) {
                continue;
            }

            $undecided = null;

            try {
                $captures = $EveryClass->Select->match($Subject);
            } catch (InvalidArgumentException $InvalidArgumentException) {
                $captures = [];
                $undecided = $InvalidArgumentException->getMessage();
            }

            if ($captures === null) {
                continue;
            }

            $exempt = $this->exemptedBy($Subject, rule: $EveryClass->name);

            foreach ($undecided === null ? array_map(fn (Expectation $Expectation): array => [$Expectation->bind($captures)], $expect) : [$expect] as $asked) {
                $rows[] = new Row($Subject, $EveryClass->name, $asked, $EveryClass->because, $EveryClass->mayAutoFix, $undecided ?? self::unfilled($asked[0], $captures), $exempt);
            }
        }

        return $rows;
    }

    /**
     * Why it cannot be said what is asked, when a name is left in what was to have it filled in, as in an object that it holds.
     *
     * @param  array<string, string>  $captures
     */
    private static function unfilled(Expectation $Expectation, array $captures): ?string
    {
        $left = array_intersect(array_keys($captures), $Expectation->mentions());

        return $left === [] ? null : '<'.implode('>, <', $left).'> is left in '.$Expectation::name().'. Its bind() has to fill it in.';
    }

    private static function isFor(Expectation $Expectation, Subject $Subject): bool
    {
        static $kinds = [];
        $class = $Expectation::class;

        if (! array_key_exists($class, $kinds)) {
            $kinds[$class] = $Expectation::appliesTo();
        }

        return $kinds[$class] === null || in_array($Subject->kind, $kinds[$class], true);
    }

    /** @param  array<string, string>  $captures */
    private function isExcepted(Held $Held, array $captures, string $class): bool
    {
        $replace = [];

        foreach ($captures as $name => $value) {
            $replace["<$name>"] = $value;
        }

        return array_any(array_keys($Held->except), fn (string $name): bool => Place::names(strtr($name, $replace), $class));
    }

    /** @return list<int> */
    private function exemptedBy(Subject $Subject, ?string $slot = null, ?string $rule = null): array
    {
        return array_keys(array_filter($this->exempt, fn (array $one): bool => $one['slot'] === $slot && $one['rule'] === $rule && $one['Place']->has($Subject)));
    }
}
