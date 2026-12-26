<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;
use Stringable;

/**
 * What differs between two definitions, each as the JSON of an Architecture. It cannot tell whether another value is weaker,
 * so it lists every change of one with what is. A key that it does not know, such as one that a later version prints, may
 * hold anything, so it lists every change of that one too.
 *
 * Of rules it compares what is written, as nothing says which of two selectors selects more. What each file is asked is compared
 * by the file, whichever rule asks it.
 */
final class Difference implements Stringable
{
    /** The keys of a definition that are read here. */
    private const array keys = ['version', 'layers', 'shapes', 'planted', 'exemptions', 'plugins', 'exclusions', 'rules', 'coverage', 'asked'];

    /** @var list<string> */
    public private(set) array $weaker = [];

    /** @var list<string> what is stronger, or neutral */
    public private(set) array $other = [];

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     * @param  array<string, string>  $renames  new path by old path, both from the root, as `git diff -M` has them
     *
     * @throws InvalidArgumentException when they do not have the same version
     */
    public function __construct(array $before, array $after, array $renames = [])
    {
        ($before['version'] ?? null) === ($after['version'] ?? null) || throw new InvalidArgumentException('The two were printed by versions that cannot be compared.');

        $this->entries('layers', self::map($before['layers'] ?? []), self::map($after['layers'] ?? []));
        $this->shapes(self::map($before['shapes'] ?? []), self::map($after['shapes'] ?? []));
        $this->exemptions(self::exemptionsOf($before), self::exemptionsOf($after));
        $this->setting('planted', $before['planted'] ?? [], $after['planted'] ?? [], isExclusion: true);
        $this->plugins(self::map($before['plugins'] ?? []), self::map($after['plugins'] ?? []), self::map($before['exclusions'] ?? []), self::map($after['exclusions'] ?? []));
        $this->rules(self::map($before['rules'] ?? []), self::map($after['rules'] ?? []));
        $this->coverage(self::map($before['coverage'] ?? []), self::map($after['coverage'] ?? []));

        if (array_key_exists('asked', $before) && array_key_exists('asked', $after)) {
            $this->asked(self::map($before['asked']), self::map($after['asked']), $renames);
        } elseif (array_key_exists('asked', $before) || array_key_exists('asked', $after)) {
            $this->other[] = 'files were not compared, as only one of the two says what each is asked';
        }

        $this->unknown(array_diff_key($before, array_flip(self::keys)), array_diff_key($after, array_flip(self::keys)));
    }

    /** Nothing when nothing differs. */
    public function __toString(): string
    {
        $sections = array_filter(['Weaker, or a change that may be:' => $this->weaker, 'Stronger, or neutral:' => $this->other]);

        return implode("\n", array_map(fn (string $title, array $lines): string => implode("\n- ", [$title, ...$lines])."\n", array_keys($sections), $sections));
    }

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function rules(array $before, array $after): void
    {
        foreach (self::keys($before, $after) as $rule) {
            $name = "rules > $rule";

            if (! array_key_exists($rule, $after)) {
                $this->weaker[] = "$name is gone";

                continue;
            }

            if (! array_key_exists($rule, $before)) {
                $this->other[] = "$name is new";

                continue;
            }

            $old = self::map($before[$rule]);
            $new = self::map($after[$rule]);

            foreach (self::keys($old, $new) as $key) {
                if (array_key_exists($key, $old) && array_key_exists($key, $new) && PluginSet::agree($old[$key], $new[$key])) {
                    continue;
                }

                if ($key === 'expect') {
                    $this->items("$name > $key", self::map($old[$key] ?? []), self::map($new[$key] ?? []));
                } elseif (in_array($key, ['because', 'tip'], true)) {
                    $this->other[] = "$name > $key".self::change($old[$key] ?? null, $new[$key] ?? null);
                } elseif (($key === 'fix' && ($new[$key] ?? null) === true) || ($key === 'optional' && ($new[$key] ?? null) === false)) {
                    $this->other[] = "$name > $key".self::change($old[$key] ?? null, $new[$key]);
                } else {
                    $this->weaker[] = "$name > $key".self::change($old[$key] ?? null, $new[$key] ?? null);
                }
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function coverage(array $before, array $after): void
    {
        foreach (self::keys($before, $after) as $folder) {
            $name = "coverage > $folder";

            if (! array_key_exists($folder, $after)) {
                $this->weaker[] = "$name is gone";

                continue;
            }

            if (! array_key_exists($folder, $before)) {
                $this->other[] = "$name is new";

                continue;
            }

            $old = self::map($before[$folder]);
            $new = self::map($after[$folder]);

            foreach (self::keys($old, $new) as $key) {
                if (array_key_exists($key, $old) && array_key_exists($key, $new) && PluginSet::agree($old[$key], $new[$key])) {
                    continue;
                }

                if ($key === 'classes') {
                    $this->items("$name > $key", self::map($old[$key] ?? []), self::map($new[$key] ?? []));
                } elseif (($key === 'below' && ($new[$key] ?? null) === true) || ($key === 'optional' && ($new[$key] ?? null) === false)) {
                    $this->other[] = "$name > $key".self::change($old[$key] ?? null, $new[$key]);
                } else {
                    $this->weaker[] = "$name > $key".self::change($old[$key] ?? null, $new[$key] ?? null);
                }
            }
        }
    }

    /**
     * A list of what is asked: one gone is weaker, and one new is not.
     *
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function items(string $name, array $before, array $after): void
    {
        foreach (self::missing($before, $after) as $item) {
            $this->weaker[] = "$name no longer has $item";
        }

        foreach (self::missing($after, $before) as $item) {
            $this->other[] = "$name now has $item";
        }
    }

    /**
     * A file that is gone and not renamed is deleted, and says nothing, and neither does a new one.
     *
     * @param  array<array-key, mixed>  $before  by path, then by what is in the file
     * @param  array<array-key, mixed>  $after
     * @param  array<string, string>  $renames
     */
    private function asked(array $before, array $after, array $renames): void
    {
        $gone = [];
        $new = [];

        foreach ($before as $path => $symbols) {
            $now = $renames[$path] ?? $path;

            if (! array_key_exists($now, $after)) {
                continue;
            }

            $old = self::map($symbols);
            $its = self::map($after[$now]);
            // One on each side is the same, whatever it is named.
            $pairs = count($old) === 1 && count($its) === 1
                ? [[reset($old), reset($its)]]
                : array_map(fn (int|string $symbol): array => [$old[$symbol], $its[$symbol]], array_keys(array_intersect_key($old, $its)));

            foreach ($pairs as [$was, $is]) {
                foreach (self::missing(self::map($was), self::map($is)) as $expectation) {
                    $gone[$expectation][$now] = $now;
                }

                foreach (self::missing(self::map($is), self::map($was)) as $expectation) {
                    $new[$expectation][$now] = $now;
                }
            }
        }

        array_push($this->weaker, ...self::askedOf('is no longer asked of', $gone));
        array_push($this->other, ...self::askedOf('is now asked of', $new));
    }

    /**
     * @param  array<string, array<array-key, int|string>>  $files  by what they are asked
     * @return list<string> one line for each expectation
     */
    private static function askedOf(string $says, array $files): array
    {
        ksort($files, SORT_STRING);

        return array_map(function (string $expectation, array $paths) use ($says): string {
            sort($paths, SORT_STRING);

            return "files > $expectation $says ".implode(', ', $paths);
        }, array_keys($files), array_values($files));
    }

    private static function change(mixed $before, mixed $after): string
    {
        return ' was '.self::written($before).', and is '.self::written($after);
    }

    /**
     * What is new may loosen as much as what is gone, as nothing says what it means.
     *
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function unknown(array $before, array $after): void
    {
        foreach (self::keys($before, $after) as $key) {
            if (! array_key_exists($key, $after)) {
                $this->weaker[] = "$key is gone, and was ".self::written($before[$key]);
            } elseif (! array_key_exists($key, $before)) {
                $this->weaker[] = "$key is new: ".self::written($after[$key]);
            } else {
                array_push($this->weaker, ...self::changes((string) $key, $before[$key], $after[$key]));
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function shapes(array $before, array $after): void
    {
        foreach (self::keys($before, $after) as $namespace) {
            $name = "shapes > $namespace";

            if (! isset($after[$namespace])) {
                $this->weaker[] = "$name is gone";

                continue;
            }

            if (! isset($before[$namespace])) {
                $this->other[] = "$name is new";
            }

            $old = self::map($before[$namespace] ?? []);
            $new = self::map($after[$namespace]);

            foreach (self::keys($old, $new) as $option) {
                if (! array_key_exists($option, $new)) {
                    $line = "$name > $option is gone, and was ".self::written($old[$option]);
                    self::loosens($option, $old[$option]) ? $this->other[] = $line : $this->weaker[] = $line;
                } elseif (array_key_exists($option, $old)) {
                    array_push($this->weaker, ...self::changes("$name > $option", $old[$option], $new[$option]));
                } elseif (self::loosens($option, $new[$option])) {
                    $this->weaker[] = "$name > $option is new: ".self::written($new[$option]);
                } elseif (isset($before[$namespace])) {
                    $this->other[] = "$name > $option is new: ".self::written($new[$option]);
                }
            }
        }
    }

    /** Whether an option takes something away: one that limits the others, or one that is off, which it may be on above. */
    private static function loosens(int|string $option, mixed $value): bool
    {
        return in_array($option, Shapes::modifiers, true) || $value === null || ($value === false && ! in_array($option, ['extends', 'constructor'], true));
    }

    /**
     * @param  array<string, array<array-key, mixed>>  $before
     * @param  array<string, array<array-key, mixed>>  $after
     */
    private function exemptions(array $before, array $after): void
    {
        foreach (self::keys($before, $after) as $what) {
            $old = $before[$what] ?? null;
            $new = $after[$what] ?? null;

            if ($new === null) {
                $this->other[] = "exemptions > $what is gone";
            } elseif ($old === null) {
                $this->weaker[] = "exemptions > $what is new: ".self::written($new['because'] ?? null);
            } else {
                array_push($this->weaker, ...self::changes("exemptions > $what", $old, $new));
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $architecture
     * @return array<string, array<array-key, mixed>> the reason of each, by one rule in one place
     */
    private static function exemptionsOf(array $architecture): array
    {
        $exemptions = [];

        foreach (self::map($architecture['exemptions'] ?? []) as $exemption) {
            $exemption = self::map($exemption);

            foreach (self::map($exemption['rules'] ?? []) as $rule) {
                foreach (self::map($exemption['in'] ?? []) as $place) {
                    $exemptions[self::written($rule).' in '.self::written($place)] = array_diff_key($exemption, ['rules' => true, 'in' => true]);
                }
            }
        }

        return $exemptions;
    }

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     * @param  array<array-key, mixed>  $exclusionsBefore  the settings of each plugin that leave something out, which an older file does not have
     * @param  array<array-key, mixed>  $exclusionsAfter
     */
    private function plugins(array $before, array $after, array $exclusionsBefore, array $exclusionsAfter): void
    {
        foreach (self::keys($before, $after) as $plugin) {
            if (! isset($after[$plugin])) {
                $this->weaker[] = "plugins > $plugin is gone";
            } elseif (! isset($before[$plugin])) {
                $this->other[] = "plugins > $plugin is new";
            } else {
                $old = self::map($before[$plugin]);
                $new = self::map($after[$plugin]);
                $exclusions = [...self::map($exclusionsBefore[$plugin] ?? []), ...self::map($exclusionsAfter[$plugin] ?? [])];

                foreach (self::keys($old, $new) as $setting) {
                    $this->setting("$plugin > $setting", $old[$setting] ?? null, $new[$setting] ?? null, in_array($setting, $exclusions, true));
                }
            }
        }
    }

    private function setting(string $name, mixed $before, mixed $after, bool $isExclusion): void
    {
        if (! is_array($before ?? []) || ! is_array($after ?? [])) {
            array_push($this->weaker, ...self::changes($name, $before, $after));

            return;
        }

        $before = self::map($before);
        $after = self::map($after);

        if (! array_is_list($before) || ! array_is_list($after)) {
            $this->entries($name, $before, $after);

            return;
        }

        $gone = array_map(fn (string $item): string => "$name > $item is gone", self::missing($before, $after));
        $new = array_map(fn (string $item): string => "$name > $item is new", self::missing($after, $before));
        array_push($this->weaker, ...$isExclusion ? $new : $gone);
        array_push($this->other, ...$isExclusion ? $gone : $new);
    }

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     */
    private function entries(string $name, array $before, array $after): void
    {
        foreach (self::keys($before, $after) as $key) {
            if (! array_key_exists($key, $after)) {
                $this->weaker[] = "$name > $key is gone";
            } elseif (! array_key_exists($key, $before)) {
                $this->other[] = "$name > $key is new";
            } else {
                array_push($this->weaker, ...self::changes("$name > $key", $before[$key], $after[$key]));
            }
        }
    }

    /** @return list<string> each value within that differs */
    private static function changes(string $name, mixed $before, mixed $after): array
    {
        if ($before === $after) {
            return [];
        }

        if (! is_array($before) || ! is_array($after)) {
            return ["$name was ".self::written($before).', and is '.self::written($after)];
        }

        if (array_is_list($before) && array_is_list($after)) {
            $gone = self::missing($before, $after);
            $new = self::missing($after, $before);
            $says = [...$gone === [] ? [] : ['no longer has '.implode(', ', $gone)], ...$new === [] ? [] : ['now has '.implode(', ', $new)]];

            return ["$name ".($says === [] ? 'has another order' : implode(', and ', $says))];
        }

        $changes = [];

        foreach (self::keys($before, $after) as $key) {
            if (! array_key_exists($key, $after)) {
                $changes[] = "$name > $key is gone, and was ".self::written($before[$key]);
            } elseif (! array_key_exists($key, $before)) {
                $changes[] = "$name > $key is new: ".self::written($after[$key]);
            } else {
                array_push($changes, ...self::changes("$name > $key", $before[$key], $after[$key]));
            }
        }

        // The order of the keys is all that differs, which says nothing.
        return $changes;
    }

    /**
     * @param  array<array-key, mixed>  $from
     * @param  array<array-key, mixed>  $in
     * @return list<string>
     */
    private static function missing(array $from, array $in): array
    {
        return array_values(array_diff(array_map(self::written(...), $from), array_map(self::written(...), $in)));
    }

    /**
     * @param  array<array-key, mixed>  $before
     * @param  array<array-key, mixed>  $after
     * @return list<array-key>
     */
    private static function keys(array $before, array $after): array
    {
        return array_keys($before + $after);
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
