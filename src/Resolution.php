<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;

/** What rules ask of subjects. */
final readonly class Resolution
{
    /** @var list<Rule> */
    private array $rules;

    /** @var list<Subject> */
    private array $subjects;

    /**
     * @param  list<Rule>  $rules
     * @param  list<Subject>  $subjects
     * @param  array<string, list<string>>  $exempt  files and folders from the root, by `name` or `name:ShortExpectation`
     */
    public function __construct(array $rules, array $subjects, private array $exempt = [])
    {
        usort($rules, fn (Rule $one, Rule $other): int => strcmp($one->name, $other->name));
        usort($subjects, fn (Subject $one, Subject $other): int => [$one->path, $one->line] <=> [$other->path, $other->line]);
        $this->rules = $rules;
        $this->subjects = $subjects;
    }

    /**
     * @return list<Bound> each expectation with its <Name>s filled in, without what is exempt
     *
     * @throws UnresolvedSubject
     * @throws InvalidArgumentException when a selector cannot choose between two values
     */
    public function bound(): array
    {
        $bound = [];

        foreach ($this->rules as $Rule) {
            foreach ($this->subjects as $Subject) {
                $captures = $Rule->select->match($Subject);

                if ($captures === null) {
                    continue;
                }

                foreach ($Rule->expect as $Expectation) {
                    if (! $this->isExempt($Rule, $Expectation, $Subject->path)) {
                        $bound[] = new Bound($Subject, $Rule, $Expectation->bind($captures), $captures);
                    }
                }
            }
        }

        return $bound;
    }

    /**
     * @return array<string, array<string, list<mixed>>> by path, then by short class name or '', the JSON of each expectation,
     *                                                   sorted and once. Every subject is listed, also with nothing
     */
    public function asked(): array
    {
        $asked = [];

        foreach ($this->subjects as $Subject) {
            $asked[$Subject->path][self::short((string) $Subject->class)] = [];
        }

        foreach ($this->bound() as $Bound) {
            $json = $Bound->Expectation->jsonSerialize();
            $asked[$Bound->Subject->path][self::short((string) $Bound->Subject->class)][json_encode($json, JSON_THROW_ON_ERROR)] = $json;
        }

        return array_map(fn (array $classes): array => array_map(function (array $expectations): array {
            ksort($expectations, SORT_STRING);

            return array_values($expectations);
        }, $classes), $asked);
    }

    /** @return list<string> rules that are not `optional` and select nothing */
    public function dead(): array
    {
        return array_values(array_map(
            fn (Rule $Rule): string => $Rule->name,
            array_filter($this->rules, fn (Rule $Rule): bool => ! $Rule->optional
                && ! array_any($this->subjects, fn (Subject $Subject): bool => $Rule->select->match($Subject) !== null)),
        ));
    }

    private function isExempt(Rule $Rule, Expectation $Expectation, string $path): bool
    {
        return array_any(
            [...$this->exempt[$Rule->name] ?? [], ...$this->exempt["$Rule->name:".self::short($Expectation::class)] ?? []],
            fn (string $exempt): bool => $path === $exempt || str_starts_with($path, "$exempt/"),
        );
    }

    private static function short(string $class): string
    {
        return substr((string) strrchr("\\$class", '\\'), 1);
    }
}
