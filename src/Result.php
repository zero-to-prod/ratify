<?php

namespace Zerotoprod\Ratify;

use JsonSerializable;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * What the command found, as text or as JSON.
 *
 * @internal
 */
final readonly class Result implements JsonSerializable
{
    /** @var list<Problem> */
    private array $problems;

    /** @var list<string> the tools that check code */
    private array $checkedBy;

    /**
     * @param  list<string>|null  $files  written, or not up to date when it is a test. null: they were not looked at
     * @param  array<string, list<array{class: string|null, line: int|null, asked: list<array{expect: string, rule: string, tools: list<string>}>, undecided: list<array{rule: string, message: string, tools: list<string>}>}>>|null  $asked  by file
     * @param  Difference|null  $Difference  when it is of that alone
     */
    public function __construct(Ratify $Ratify, private ?array $files = null, private ?array $asked = null, private ?Difference $Difference = null, private bool $isTest = false, private bool $isRepair = false)
    {
        $this->problems = $Difference === null ? $Ratify->problems() : [];
        $this->checkedBy = array_map(fn (Adapter $Adapter): string => $Adapter->key(), $Ratify->read(Adapter::class));
    }

    public function isFailure(): bool
    {
        return $this->Difference?->mayBeWeaker() ?? ($this->problems !== [] || (($this->isTest || $this->isRepair) && ($this->files ?? []) !== []));
    }

    public function text(): string
    {
        if ($this->Difference instanceof Difference) {
            return OutputFormatter::escape((string) $this->Difference);
        }

        $lines = [];

        foreach ($this->asked ?? [] as $path => $classes) {
            array_push($lines, ...self::listed($path, $classes));
            $lines[] = '';
        }

        foreach ($this->files ?? [] as $path) {
            $lines[] = $this->isTest ? "  not up to date $path" : "  wrote $path";
        }

        foreach ($this->problems as $Problem) {
            $lines[] = "  {$Problem->kind->value}: $Problem->message";
        }

        $lines = array_map(OutputFormatter::escape(...), $lines);
        $lines === [] || end($lines) === '' || $lines[] = '';
        $lines[] = $this->verdict();

        return implode("\n", $lines)."\n";
    }

    /** That no code was checked has to be plain, so it says what still has to run. */
    private function verdict(): string
    {
        $counts = [];
        $count = fn (int $of, string $one, string $rest): string => "$of $one".($of === 1 ? '' : 's').$rest;
        $this->problems === [] || $counts[] = $count(count($this->problems), 'problem', '');
        ($this->files ?? []) === [] || $counts[] = $count(count($this->files ?? []), 'file', $this->isTest ? ' not up to date' : ' written');

        if ($this->isFailure()) {
            return '  <error>FAIL</error>  '.implode(', ', $counts);
        }

        $checked = $this->checkedBy === [] ? 'Nothing checks the code.' : 'Code is checked by: '.OutputFormatter::escape(implode(', ', $this->checkedBy));

        return "  <info>PASS</info>  The definition has no problems. $checked";
    }

    /**
     * @param  list<array{class: string|null, line: int|null, asked: list<array{expect: string, rule: string, tools: list<string>}>, undecided: list<array{rule: string, message: string, tools: list<string>}>}>  $classes
     * @return list<string>
     */
    private static function listed(string $path, array $classes): array
    {
        $lines = [];

        foreach ($classes === [] ? [['class' => null, 'line' => null, 'asked' => [], 'undecided' => []]] : $classes as $one) {
            $name = $one['class'] ?? ($one['line'] === null ? '' : "@$one[line]");
            $lines[] = rtrim("$path  $name");
            $rows = [
                ...array_map(fn (array $row): array => [$row['expect'], $row['rule'], implode(', ', $row['tools'])], $one['asked']),
                ...array_map(fn (array $row): array => ['undecided', $row['rule'], $row['message']], $one['undecided']),
            ];
            $rows === [] && $lines[] = '  asked nothing';
            [$first, $second] = [self::width(array_column($rows, 0)), self::width(array_column($rows, 1))];

            foreach ($rows as [$expect, $rule, $tools]) {
                $lines[] = rtrim('  '.str_pad($expect, $first).str_pad($rule, $second).$tools);
            }
        }

        return $lines;
    }

    /** @param  list<string>  $values */
    private static function width(array $values): int
    {
        return max([0, ...array_map(strlen(...), $values)]) + 2;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $result = ['result' => $this->isFailure() ? 'fail' : 'pass'];

        if ($this->Difference instanceof Difference) {
            return [...$result, 'changes' => $this->Difference->changes];
        }

        return [
            ...$result,
            ...$this->files === null ? [] : [$this->isTest ? 'notUpToDate' : 'written' => $this->files],
            ...$this->asked === null ? [] : ['files' => (object) $this->asked],
            'problems' => $this->problems,
            'checkedBy' => $this->checkedBy,
        ];
    }
}
