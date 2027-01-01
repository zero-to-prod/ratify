<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;
use Stringable;

/**
 * What differs between two definitions, each as the JSON of a Ratify. It cannot tell whether another value is weaker, so
 * that is Unknown, as is every change of a key that it does not know, such as one that a later version prints.
 *
 * What is written and what each class is asked are both compared, as nothing says which of two selectors selects more. A class is
 * compared by what it is asked, whichever rule asks it. The problems of a definition are not compared, and neither is where the rules
 * of a tool are off, as the exemptions say that.
 */
final class Difference implements Stringable
{
    /** @var list<Change> */
    public private(set) array $changes = [];

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     * @param  array<string, string>  $renames  new path by old path, both from the root, as `git diff -M` has them
     *
     * @throws InvalidArgumentException when they do not have the same version
     */
    public function __construct(array $before, array $after, array $renames = [])
    {
        // An object, as an empty map is printed, compares as an array.
        [$before, $after] = [self::map(json_decode(json_encode($before, JSON_THROW_ON_ERROR), true)), self::map(json_decode(json_encode($after, JSON_THROW_ON_ERROR), true))];
        ($before['version'] ?? null) === ($after['version'] ?? null) || throw new InvalidArgumentException('The two were printed by versions that cannot be compared.');

        foreach (array_keys($before + $after) as $key) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;

            match ($key) {
                'version', 'problems', 'undecided', 'disabledRules' => null,
                'namespaces' => $this->entries('namespaces', self::map($old), self::map($new)),
                'classesIn' => $this->classesIn(self::map($old), self::map($new)),
                'everyClass' => $this->keyed('everyClass', self::map($old), self::map($new)),
                'codeLivesIn' => $this->codeLivesIn(self::map($old), self::map($new)),
                'exempt' => $this->keyed('exempt', self::exemptionsOf($old), self::exemptionsOf($new), isLoosening: true),
                'replaced' => $this->replaced(self::changesOf($old), self::changesOf($new)),
                'omitted' => $this->keyed('omitted', self::changesOf($old), self::changesOf($new), isLoosening: true),
                'notUsing' => $this->items('notUsing', self::map($old), self::map($new), isLoosening: true),
                'skipping' => $this->items('skipping', self::map($old), self::map($new), isLoosening: true),
                'tools' => $this->tools(self::map($old), self::map($new)),
                'contributions' => $this->contributions(self::contributionsOf($old), self::contributionsOf($new)),
                'checks' => $this->checks($old, $new, self::map($before['undecided'] ?? null), self::map($after['undecided'] ?? null), $renames),
                default => $this->changed((string) $key, $old, $new),
            };
        }
    }

    /** Whether something is weaker, or may be. */
    public function mayBeWeaker(): bool
    {
        return array_any($this->changes, fn (Change $Change): bool => $Change->severity === Severity::Weaker || $Change->severity === Severity::Unknown);
    }

    /** What is weaker, or may be, and then the rest. '' when nothing differs. */
    public function __toString(): string
    {
        $sections = [];

        foreach ([['Weaker:', Severity::Weaker], ['May be weaker:', Severity::Unknown], ['Stronger:', Severity::Stronger], ['Neutral:', Severity::Neutral]] as [$title, $severity]) {
            $lines = array_map(strval(...), array_filter($this->changes, fn (Change $Change): bool => $Change->severity === $severity));
            $lines === [] || $sections[] = implode("\n- ", [$title, ...$lines])."\n";
        }

        return implode("\n", $sections);
    }

    private function add(Severity $severity, string $subject, mixed $before, mixed $after, ?string $path = null): void
    {
        $this->changes[] = new Change($severity, $subject, $path, $before === null ? null : self::written($before), $after === null ? null : self::written($after));
    }

    /** What is new, gone or another value, of something that asks for more, or for less, the more there is of it. */
    private function changed(string $subject, mixed $before, mixed $after, Severity $new = Severity::Unknown, Severity $gone = Severity::Unknown): void
    {
        if (Values::agree($before, $after)) {
            return;
        }

        $this->add($before === null ? $new : ($after === null ? $gone : Severity::Unknown), $subject, $before, $after);
    }

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function entries(string $name, array $before, array $after): void
    {
        foreach (array_keys($before + $after) as $key) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;
            $oldItems = self::exclusionOf($old);
            $newItems = self::exclusionOf($new);

            // An exclusion is a set of items, and more of them is weaker, whether the key is new, gone or changed.
            if (($oldItems !== null || $old === null) && ($newItems !== null || $new === null) && ($oldItems !== null || $newItems !== null)) {
                $this->items("$name > $key", $oldItems ?? [], $newItems ?? [], isLoosening: true);
            } else {
                $this->changed("$name > $key", $old, $new, Severity::Stronger, Severity::Weaker);
            }
        }
    }

    /** @return array<array-key, mixed>|null the items of an exclusion, or null when the value is not one */
    private static function exclusionOf(mixed $value): ?array
    {
        return is_array($value) && array_keys($value) === ['exclusion'] ? self::map($value['exclusion']) : null;
    }

    /**
     * Rules, or what loosens, each with its keys.
     *
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function keyed(string $name, array $before, array $after, bool $isLoosening = false): void
    {
        foreach (array_keys($before + $after) as $one) {
            $old = $before[$one] ?? null;
            $new = $after[$one] ?? null;

            if ($old === null || $new === null) {
                $isWeaker = ($new === null) !== $isLoosening;
                $this->add($isWeaker ? Severity::Weaker : Severity::Stronger, "$name > $one", $old, $new);

                continue;
            }

            [$old, $new] = [self::map($old), self::map($new)];

            foreach (array_keys($old + $new) as $key) {
                $this->key("$name > $one > $key", (string) $key, $old[$key] ?? null, $new[$key] ?? null);
            }
        }
    }

    /**
     * What each folder says of each slot. A folder may have another word for a `<Name>`, and is the same folder.
     *
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function classesIn(array $before, array $after): void
    {
        [$old, $new] = [self::slotsOf($before), self::slotsOf($after)];

        foreach (array_keys($old + $new) as $one) {
            $subject = 'classesIn > '.($new[$one] ?? $old[$one])['name'];

            if (! isset($old[$one], $new[$one])) {
                $isGone = ! isset($new[$one]);
                // One that is switched off asks less by being there.
                $isAsked = ($new[$one] ?? $old[$one])['says']['must'] !== null;
                $this->add($isGone === $isAsked ? Severity::Weaker : Severity::Stronger, $subject, $old[$one]['says'] ?? null, $new[$one]['says'] ?? null);

                continue;
            }

            [$was, $is] = [$old[$one]['says'], $new[$one]['says']];

            if (($was['must'] === null) !== ($is['must'] === null)) {
                $this->add($is['must'] === null ? Severity::Weaker : Severity::Stronger, "$subject > must", $was['must'] ?? 'nothing', $is['must'] ?? 'nothing');
            } elseif (! Values::agree($was['must'], $is['must'])) {
                $this->expectations("$subject > must", [$was['must']], [$is['must']]);
            }

            foreach (array_keys(array_diff_key($was + $is, ['must' => true])) as $key) {
                $this->key("$subject > $key", (string) $key, $was[$key] ?? null, $is[$key] ?? null);
            }
        }
    }

    /**
     * Each slot of each folder, by a key in which a `<Name>` is its place in the folder, as it is in what is said.
     *
     * @param  array<array-key, mixed>  $shapes
     * @return array<string, array{name: string, says: array{must: mixed, ...}}>
     */
    private static function slotsOf(array $shapes): array
    {
        $by = [];

        foreach ($shapes as $folder => $slots) {
            $places = Folder::places((string) $folder);

            foreach (self::map($slots) as $slot => $says) {
                $placed = self::map(json_decode(strtr(json_encode($says, JSON_THROW_ON_ERROR), $places), true, flags: JSON_THROW_ON_ERROR));
                $by[strtr((string) $folder, $places)." $slot"] = ['name' => "$folder > $slot", 'says' => ['must' => $placed['must'] ?? null] + $placed];
            }
        }

        return $by;
    }

    /**
     * @param  array<array-key, mixed>  $before  why, by what is excepted
     * @param  array<array-key, mixed>  $after
     */
    private function excepted(string $subject, array $before, array $after): void
    {
        foreach (array_keys($before + $after) as $name) {
            match (true) {
                ! isset($before[$name]) => $this->add(Severity::Weaker, "$subject > $name", null, $after[$name]),
                ! isset($after[$name]) => $this->add(Severity::Stronger, "$subject > $name", $before[$name], null),
                default => $this->key("$subject > $name", 'because', $before[$name], $after[$name]),
            };
        }
    }

    private function key(string $subject, string $key, mixed $before, mixed $after): void
    {
        if (Values::agree($before, $after)) {
            return;
        }

        if ($key === 'must') {
            $this->expectations($subject, self::map($before), self::map($after));
        } elseif ($key === 'except') {
            $this->excepted($subject, self::map($before), self::map($after));
        } elseif ($key === 'eachContaining') {
            $this->items($subject, self::map($before), self::map($after));
        } elseif (in_array($key, ['because', 'from'], true)) {
            $this->add(Severity::Neutral, $subject, $before, $after);
        } elseif (is_bool($before) && is_bool($after) && in_array($key, ['mayAutoFix', 'mayBeMissing', 'mayMatchNothing', 'mayChangeNothing', 'includingSubfolders'], true)) {
            // To fix is the only one of them that does more when it is on.
            $this->add($after === ($key === 'mayAutoFix') ? Severity::Stronger : Severity::Weaker, $subject, $before, $after);
        } else {
            $this->add(Severity::Unknown, $subject, $before, $after);
        }
    }

    /**
     * Those of one name are the same thing with another value.
     *
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function expectations(string $subject, array $before, array $after, ?string $path = null): void
    {
        [$old, $new] = [self::byName($before), self::byName($after)];

        foreach (array_keys($old + $new) as $name) {
            $gone = array_values(array_diff($old[$name] ?? [], $new[$name] ?? []));
            $added = array_values(array_diff($new[$name] ?? [], $old[$name] ?? []));

            if (count($gone) === 1 && count($added) === 1) {
                $this->add(Severity::Unknown, "$subject > $name", $gone[0], $added[0], $path);

                continue;
            }

            foreach ($gone as $value) {
                $this->add(Severity::Weaker, "$subject > $name", $value, null, $path);
            }

            foreach ($added as $value) {
                $this->add(Severity::Stronger, "$subject > $name", null, $value, $path);
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $expectations  each `{name: value}`
     * @return array<string, list<string>>
     */
    private static function byName(array $expectations): array
    {
        $byName = [];

        foreach ($expectations as $expectation) {
            foreach (self::map($expectation) as $name => $value) {
                $byName[(string) $name][] = self::written($value);
            }
        }

        return array_map(fn (array $values): array => array_values(array_unique($values)), $byName);
    }

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function items(string $subject, array $before, array $after, bool $isLoosening = false): void
    {
        [$old, $new] = [array_map(self::written(...), $before), array_map(self::written(...), $after)];

        foreach (array_diff($old, $new) as $item) {
            $this->add($isLoosening ? Severity::Stronger : Severity::Weaker, $subject, $item, null);
        }

        foreach (array_diff($new, $old) as $item) {
            $this->add($isLoosening ? Severity::Weaker : Severity::Stronger, $subject, null, $item);
        }
    }

    /**
     * One more accounts for more files, and also asks that it is there. The first makes it that any file is asked about at all.
     *
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function codeLivesIn(array $before, array $after): void
    {
        foreach (array_keys($before + $after) as $folder) {
            if (isset($before[$folder], $after[$folder])) {
                [$old, $new] = [self::map($before[$folder]), self::map($after[$folder])];

                foreach (array_keys($old + $new) as $key) {
                    $this->key("codeLivesIn > $folder > $key", (string) $key, $old[$key] ?? null, $new[$key] ?? null);
                }

                continue;
            }

            $severity = match (true) {
                $before === [] => Severity::Stronger,
                $after === [] => Severity::Weaker,
                default => Severity::Unknown,
            };
            $this->add($severity, "codeLivesIn > $folder", $before[$folder] ?? null, $after[$folder] ?? null);
        }
    }

    /**
     * Whether what is there instead is weaker than what a preset brings cannot be said, also when it is the preset that changed.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function replaced(array $before, array $after): void
    {
        foreach (array_keys($before + $after) as $one) {
            if (! isset($before[$one], $after[$one])) {
                $this->add(Severity::Unknown, "replaced > $one", $before[$one] ?? null, $after[$one] ?? null);

                continue;
            }

            [$old, $new] = [self::map($before[$one]), self::map($after[$one])];

            foreach (array_keys($old + $new) as $key) {
                $this->key("replaced > $one > $key", (string) $key, $old[$key] ?? null, $new[$key] ?? null);
            }
        }
    }

    /**
     * What the tools read, whether or not their settings say it.
     *
     * @param  array<string, array<array-key, mixed>>  $before
     * @param  array<string, array<array-key, mixed>>  $after
     */
    private function contributions(array $before, array $after): void
    {
        foreach (array_keys($before + $after) as $one) {
            if (isset($before[$one], $after[$one])) {
                $this->setting("contributions > $one", $before[$one]['value'] ?? null, $after[$one]['value'] ?? null);
                $this->key("contributions > $one > from", 'from', $before[$one]['from'] ?? null, $after[$one]['from'] ?? null);
            } else {
                $value = ($after[$one] ?? $before[$one])['value'] ?? null;
                $isLoosening = is_array($value) && array_keys($value) === ['exclusion'];
                $this->add(isset($after[$one]) === $isLoosening ? Severity::Weaker : Severity::Stronger, "contributions > $one", $before[$one] ?? null, $after[$one] ?? null);
            }
        }
    }

    /** @return array<string, array<array-key, mixed>> each by its class and key */
    private static function contributionsOf(mixed $contributions): array
    {
        $by = [];

        foreach (self::map($contributions) as $class => $all) {
            foreach (self::map($all) as $key => $one) {
                $by["$class $key"] = self::map($one);
            }
        }

        return $by;
    }

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function tools(array $before, array $after): void
    {
        foreach (array_keys($before + $after) as $tool) {
            if (! isset($before[$tool]) || ! isset($after[$tool])) {
                $this->add(isset($after[$tool]) ? Severity::Stronger : Severity::Weaker, "tools > $tool", $before[$tool] ?? null, $after[$tool] ?? null);

                continue;
            }

            [$old, $new] = [self::map($before[$tool]), self::map($after[$tool])];

            foreach (array_keys($old + $new) as $setting) {
                $this->setting("tools > $tool > $setting", $old[$setting] ?? null, $new[$setting] ?? null);
            }
        }
    }

    private function setting(string $subject, mixed $before, mixed $after): void
    {
        $exclusion = fn (mixed $value): ?array => is_array($value) && array_keys($value) === ['exclusion'] ? self::map($value['exclusion']) : null;
        [$old, $new] = [$exclusion($before), $exclusion($after)];

        // One that came to be an exclusion, or is none any more, is another setting.
        if (($old !== null && ($new !== null || $after === null)) || ($new !== null && $before === null)) {
            $this->items($subject, $old ?? [], $new ?? [], isLoosening: true);
        } elseif (is_array($before ?? []) && is_array($after ?? []) && $old === $new) {
            [$old, $new] = [self::map($before), self::map($after)];
            array_is_list($old) && array_is_list($new) ? $this->items($subject, $old, $new) : $this->entries($subject, $old, $new);
        } else {
            $this->changed($subject, $before, $after);
        }
    }

    /**
     * A file that is gone and not renamed is deleted, and says nothing, and neither does a new one.
     *
     * @param  array<array-key, mixed>  $undecidedBefore
     * @param  array<array-key, mixed>  $undecidedAfter
     * @param  array<string, string>  $renames
     */
    private function checks(mixed $before, mixed $after, array $undecidedBefore, array $undecidedAfter, array $renames): void
    {
        if ($before === null || $after === null) {
            // What is written is still compared, and this says that no more was.
            $before === $after || $this->add(Severity::Neutral, 'checks, which are not compared,', $before === null ? 'not printed' : 'printed', $after === null ? 'not printed' : 'printed');

            return;
        }

        $after = self::map($after);

        foreach (self::map($before) as $path => $classes) {
            $now = (string) ($renames[$path] ?? $path);

            if (! array_key_exists($now, $after)) {
                continue;
            }

            [$old, $new] = [self::map($classes), self::map($after[$now])];
            // One on each side is the same, whatever it is named.
            $pairs = count($old) === 1 && count($new) === 1
                ? [[array_key_first($old), array_key_first($new)]]
                : array_map(fn (int|string $class): array => [$class, $class], array_keys(array_intersect_key($old, $new)));

            foreach ($pairs as [$was, $is]) {
                $subject = $is === '' ? 'the file' : (string) $is;
                [$rows, $its] = [self::map($old[$was]), self::map($new[$is])];
                $must = fn (mixed $row): mixed => self::map($row)['must'] ?? null;
                $this->expectations($subject, array_map($must, $rows), array_map($must, $its), $now);
                $this->checked($subject, $now, $rows, $its);

                $rules = fn (array $undecided, int|string $file, int|string $class): array => array_column(self::map(self::map($undecided[$file] ?? null)[$class] ?? null), 'rule');

                foreach (array_diff($rules($undecidedAfter, $now, $is), $rules($undecidedBefore, $path, $was)) as $rule) {
                    $this->add(Severity::Unknown, "$subject > ".self::written($rule), 'decided', 'undecided', $now);
                }
            }
        }
    }

    /**
     * What is asked still, and by which tools it is checked.
     *
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function checked(string $subject, string $path, array $before, array $after): void
    {
        [$old, $new] = [self::toolsOf($before), self::toolsOf($after)];

        foreach (array_intersect_key($old, $new) as $expectation => $tools) {
            foreach (array_diff($tools, $new[$expectation]) as $tool) {
                $this->add(Severity::Weaker, "$subject > $expectation, as checked", $tool, null, $path);
            }

            foreach (array_diff($new[$expectation], $tools) as $tool) {
                $this->add(Severity::Stronger, "$subject > $expectation, as checked", null, $tool, $path);
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $rows
     * @return array<string, list<string>> by what is asked
     */
    private static function toolsOf(array $rows): array
    {
        $tools = [];

        foreach ($rows as $row) {
            $row = self::map($row);
            $asked = self::written($row['must'] ?? null);
            $tools[$asked] = [...$tools[$asked] ?? [], ...array_map(self::written(...), array_values(self::map($row['tools'] ?? null)))];
        }

        return array_map(fn (array $names): array => array_values(array_unique($names)), $tools);
    }

    /** @return array<string, mixed> the reason of each, by one thing in one place */
    private static function exemptionsOf(mixed $exemptions): array
    {
        $by = [];

        foreach (self::map($exemptions) as $exemption) {
            $exemption = self::map($exemption);

            foreach (self::map($exemption['from'] ?? null) as $of) {
                foreach (self::map($exemption['subjects'] ?? null) as $in) {
                    $by[self::written($of).' in '.self::written($in)] = array_diff_key($exemption, ['from' => true, 'subjects' => true]);
                }
            }
        }

        return $by;
    }

    /** @return array<string, mixed> each Replace or Omit, by what it is of */
    private static function changesOf(mixed $changes): array
    {
        $by = [];

        foreach (self::map($changes) as $change) {
            $change = self::map($change);
            $by[self::written($change['type'] ?? null).' '.self::written($change['key'] ?? null).' by '.self::written($change['from'] ?? null)] = array_diff_key($change, ['type' => true, 'key' => true, 'from' => true]);
        }

        return $by;
    }

    private static function written(mixed $value): string
    {
        return is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @return array<array-key, mixed> */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
