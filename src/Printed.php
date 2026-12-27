<?php

namespace Zerotoprod\Ratify;

use stdClass;

/**
 * A definition as version 4 of the JSON.
 *
 * @internal
 */
final readonly class Printed
{
    /** Raise it when a field or a name is removed, renamed or changes its meaning. A new one does not raise it. */
    public const int version = 4;

    /**
     * @param  list<Exempt>  $exemptions
     * @param  list<CodeLivesIn>  $codeLivesIn
     * @param  list<string>  $skipping
     */
    public function __construct(
        private Ratify $Ratify,
        private Contributions $Contributions,
        private Rows $Rows,
        private array $exemptions,
        private array $codeLivesIn,
        private array $skipping,
    ) {}

    /** @return array<string, mixed> */
    public function all(bool $withChecks): array
    {
        $tools = [];
        $classesIn = [];
        $everyClass = [];
        $codeLivesIn = [];
        $contributions = [];

        foreach ($this->Ratify->all(Tool::class) as $Tool) {
            $tools[$Tool->key()] = self::map($Tool->settings($this->Ratify));
        }

        foreach ($this->Contributions->given as $Given) {
            $from = self::from($Given->paths);

            if ($Given->Contribution instanceof EveryClass) {
                $rule = $Given->Contribution->jsonSerialize();
                $everyClass[$Given->Contribution->name] = [...$rule, 'must' => self::sorted($rule['must']), 'from' => $from];
            } elseif (! $Given->Contribution instanceof ClassesIn && ! $Given->Contribution instanceof Tool) {
                $contributions[Given::classOf($Given->Contribution)][$Given->Contribution->key()] = ['value' => $Given->Contribution, 'from' => $from];
            }
        }

        // As they are taken together, so that what a preset adds to a folder that another has a ClassesIn for is that and nothing else.
        foreach ($this->Rows->held as $Held) {
            $except = $Held->except;
            ksort($except, SORT_STRING);
            $classesIn[$Held->folder][$Held->slot] = [
                'must' => $Held->Expectation, 'because' => $Held->because, 'mayAutoFix' => $Held->fix, 'except' => (object) $except, 'mayBeMissing' => $Held->mayBeMissing, 'from' => self::from($Held->paths),
            ];
        }

        foreach ($this->codeLivesIn as $CodeLivesIn) {
            foreach ($CodeLivesIn->folders as $folder) {
                $codeLivesIn[$folder] = $CodeLivesIn;
            }
        }

        foreach ([&$tools, &$classesIn, &$everyClass, &$codeLivesIn, &$contributions] as &$sorted) {
            ksort($sorted, SORT_STRING);
        }

        unset($sorted);

        [$checks, $undecided] = $withChecks ? $this->checks() : [null, null];

        $definition = [
            'version' => self::version,
            'namespaces' => self::map($this->Ratify->Source->roots),
            'classesIn' => self::map(array_map(self::sortedMap(...), $classesIn)),
            'everyClass' => self::map($everyClass),
            'codeLivesIn' => self::map($codeLivesIn),
            'exempt' => self::sorted($this->exemptions),
            'replaced' => self::sorted(array_map(self::change(...), $this->Contributions->replaced)),
            'omitted' => self::sorted(array_map(self::change(...), $this->Contributions->omitted)),
            'notUsing' => self::sorted($this->Contributions->skipped),
            'skipping' => $this->skipping,
            'tools' => self::map($tools),
            'contributions' => self::map(array_map(self::sortedMap(...), $contributions)),
            'checks' => $checks,
            'undecided' => $undecided,
            'disabledRules' => $withChecks ? $this->disabledRules() : null,
            'problems' => $withChecks ? $this->Ratify->problems() : null,
        ];

        /** @var array<string, mixed> */
        return get_object_vars((object) $this->fromRoot(json_decode(json_encode($definition, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR)));
    }

    /**
     * Every subject is in the first, also one that is asked nothing, so that a file that is gone is told from one that is let off.
     *
     * @return array{object, object}
     */
    private function checks(): array
    {
        $checks = [];
        $undecided = [];
        $names = [];

        foreach ($this->Ratify->Subjects->all() as $Subject) {
            $name = $Subject->class ?? ($Subject->kind === null ? '' : "@$Subject->line");
            // A class may be declared twice, one for each branch of a condition.
            $name = isset($checks[$Subject->path][$name]) ? "$name@$Subject->line" : $name;
            $checks[$Subject->path][$name] = [];
            $names[spl_object_id($Subject)] = $name;
        }

        foreach ($this->Rows->all() as $Row) {
            if ($Row->exempt !== []) {
                continue;
            }

            $name = $names[spl_object_id($Row->Subject)];
            $tools = $this->Rows->toolsOf($Row);
            $fixers = $this->Rows->fixersOf($Row);

            if ($Row->undecided === null) {
                $checks[$Row->Subject->path][$name][] = [
                    'rule' => $Row->rule, 'must' => $Row->expect[0], 'because' => $Row->because,
                    'message' => new Requirement($Row->Subject, $Row->expect[0], $Row->rule, $Row->because, $Row->fix)->message,
                    'line' => $Row->Subject->line, 'mayAutoFix' => $Row->fix, 'tools' => $tools, ...$fixers === [] ? [] : ['fixers' => $fixers],
                ];
            } else {
                $undecided[$Row->Subject->path][$name][] = ['rule' => $Row->rule, 'message' => $Row->undecided, 'line' => $Row->Subject->line, 'tools' => $tools];
            }
        }

        // PHP takes a name such as '' or 1 for the index of a list.
        return [self::map(array_map(self::map(...), $checks)), self::map(array_map(self::map(...), $undecided))];
    }

    /** Where the rules of the tools themselves are off, by tool. */
    private function disabledRules(): object
    {
        $disabled = [];

        foreach ($this->Ratify->all(OwnsRules::class) as $Tool) {
            $disabled[$Tool->key()] = $this->Ratify->disabledRulesFor($Tool);
        }

        return self::map(array_filter($disabled, fn (array $its): bool => $its !== []));
    }

    /**
     * @param  list<list<Preset>>  $paths
     * @return list<string>
     */
    private static function from(array $paths): array
    {
        $from = array_values(array_unique(array_map(Given::labelOf(...), $paths)));
        sort($from, SORT_STRING);

        return $from;
    }

    /**
     * A Replace or an Omit, with what it took away, as that may come to be more.
     *
     * @param  array{type: string, key: string, because: string, from: string, with?: Contribution, was: list<Given>}  $change
     * @return array<string, mixed>
     */
    private static function change(array $change): array
    {
        $was = self::sorted(array_map(fn (Given $Given): array => ['value' => $Given->Contribution, 'from' => self::from($Given->paths)], $change['was']));

        return [...$change, 'type' => explode("\0", $change['type'])[0], 'was' => $was];
    }

    /**
     * In an order that does not depend on the one that they were written in, which says nothing.
     *
     * @template T
     *
     * @param  list<T>  $values
     * @return list<T>
     */
    private static function sorted(array $values): array
    {
        usort($values, fn (mixed $one, mixed $other): int => strcmp(json_encode($one, JSON_THROW_ON_ERROR), json_encode($other, JSON_THROW_ON_ERROR)));

        return $values;
    }

    /** @param  array<array-key, mixed>  $values */
    private static function sortedMap(array $values): object
    {
        ksort($values, SORT_STRING);

        return self::map($values);
    }

    /** @param  array<array-key, mixed>  $values */
    private static function map(array $values): object
    {
        return (object) $values;
    }

    /** With paths from the root, so that two checkouts compare. */
    private function fromRoot(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $new = new stdClass;

            foreach (get_object_vars($value) as $key => $its) {
                $new->{$key} = $this->fromRoot($its);
            }

            return $new;
        }

        return match (true) {
            is_array($value) => array_map($this->fromRoot(...), $value),
            is_string($value) => $this->trimmed($value),
            default => $value,
        };
    }

    private function trimmed(string $value): string
    {
        foreach (array_unique([$this->Ratify->root, (string) realpath($this->Ratify->root)]) as $root) {
            if ($root !== '' && ($value === $root || str_starts_with($value, "$root/"))) {
                return $value === $root ? '.' : substr($value, strlen("$root/"));
            }
        }

        return $value;
    }
}
