<?php

namespace Zerotoprod\Ratify;

use stdClass;

/**
 * A definition as version 3 of the JSON.
 *
 * @internal
 */
final readonly class Printed
{
    /** Raise it when a field or a name is removed, renamed or changes its meaning. A new one does not raise it. */
    public const int version = 3;

    /**
     * @param  list<Exemption>  $exemptions
     * @param  list<Covers>  $covers
     * @param  list<string>  $planted
     */
    public function __construct(
        private Ratify $Ratify,
        private Contributions $Contributions,
        private Rows $Rows,
        private array $exemptions,
        private array $covers,
        private array $planted,
    ) {}

    /** @return array<string, mixed> */
    public function all(bool $withAsked): array
    {
        $tools = [];
        $shapes = [];
        $rules = [];
        $covers = [];
        $contributions = [];

        foreach ($this->Ratify->read(Tool::class) as $Tool) {
            $tools[$Tool->key()] = self::map($Tool->settings($this->Ratify));
        }

        foreach ($this->Contributions->given as $Given) {
            $from = self::from($Given->paths);

            if ($Given->Contribution instanceof Rule) {
                $rule = $Given->Contribution->jsonSerialize();
                $rules[$Given->Contribution->name] = [...$rule, 'expect' => self::sorted($rule['expect']), 'from' => $from];
            } elseif (! $Given->Contribution instanceof Shape && ! $Given->Contribution instanceof Tool) {
                $contributions[Given::classOf($Given->Contribution)][$Given->Contribution->key()] = ['value' => $Given->Contribution, 'from' => $from];
            }
        }

        // As they are taken together, so that what a preset adds to a folder that another has a shape for is that and nothing else.
        foreach ($this->Rows->held as $Held) {
            $except = $Held->except;
            ksort($except, SORT_STRING);
            $shapes[$Held->folder][$Held->slot] = [
                'expect' => $Held->Expectation, 'because' => $Held->because, 'fix' => $Held->fix, 'except' => (object) $except, 'optional' => $Held->mayBeMissing, 'from' => self::from($Held->paths),
            ];
        }

        foreach ($this->covers as $Covers) {
            foreach ($Covers->folders as $folder) {
                $covers[$folder] = $Covers;
            }
        }

        foreach ([&$tools, &$shapes, &$rules, &$covers, &$contributions] as &$sorted) {
            ksort($sorted, SORT_STRING);
        }

        unset($sorted);

        [$asked, $undecided] = $withAsked ? $this->asked() : [null, null];

        $definition = [
            'version' => self::version,
            'source' => self::map($this->Ratify->Source->roots),
            'shapes' => self::map(array_map(self::sortedMap(...), $shapes)),
            'rules' => self::map($rules),
            'covers' => self::map($covers),
            'exemptions' => self::sorted($this->exemptions),
            'replaced' => self::sorted(array_map(self::change(...), $this->Contributions->replaced)),
            'omitted' => self::sorted(array_map(self::change(...), $this->Contributions->omitted)),
            'skipped' => self::sorted($this->Contributions->skipped),
            'planted' => $this->planted,
            'tools' => self::map($tools),
            'contributions' => self::map(array_map(self::sortedMap(...), $contributions)),
            'asked' => $asked,
            'undecided' => $undecided,
            'off' => $withAsked ? $this->off() : null,
            'problems' => $withAsked ? $this->Ratify->problems() : null,
        ];

        /** @var array<string, mixed> */
        return get_object_vars((object) $this->fromRoot(json_decode(json_encode($definition, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR)));
    }

    /**
     * Every subject is in the first, also one that is asked nothing, so that a file that is gone is told from one that is let off.
     *
     * @return array{object, object}
     */
    private function asked(): array
    {
        $asked = [];
        $undecided = [];
        $names = [];

        foreach ($this->Ratify->Subjects->all() as $Subject) {
            $name = $Subject->class ?? ($Subject->kind === null ? '' : "@$Subject->line");
            // A class may be declared twice, one for each branch of a condition.
            $name = isset($asked[$Subject->path][$name]) ? "$name@$Subject->line" : $name;
            $asked[$Subject->path][$name] = [];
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
                $asked[$Row->Subject->path][$name][] = [
                    'rule' => $Row->rule, 'expect' => $Row->expect[0], 'because' => $Row->because,
                    'message' => new Bound($Row->Subject, $Row->expect[0], $Row->rule, $Row->because, $Row->fix)->message,
                    'line' => $Row->Subject->line, 'fix' => $Row->fix, 'tools' => $tools, ...$fixers === [] ? [] : ['fixers' => $fixers],
                ];
            } else {
                $undecided[$Row->Subject->path][$name][] = ['rule' => $Row->rule, 'message' => $Row->undecided, 'line' => $Row->Subject->line, 'tools' => $tools];
            }
        }

        // PHP takes a name such as '' or 1 for the index of a list.
        return [self::map(array_map(self::map(...), $asked)), self::map(array_map(self::map(...), $undecided))];
    }

    /** Where the rules of the tools themselves are off, by tool. */
    private function off(): object
    {
        $off = [];

        foreach ($this->Ratify->read(OwnsRules::class) as $Tool) {
            $off[$Tool->key()] = $this->Ratify->off($Tool);
        }

        return self::map(array_filter($off, fn (array $its): bool => $its !== []));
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
