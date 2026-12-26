<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use JsonSerializable;
use Zerotoprod\Ratify\Selectors\Pattern;

/** A folder that is accounted for, whether or not a rule selects it. */
final readonly class Coverage implements Contribution, JsonSerializable
{
    use MustAgree;

    public string $folder;   // a namespace, with its <Name>s

    /**
     * @param  bool  $below  whether the folders below are accounted for too
     * @param  bool  $optional  whether it may have no classes
     * @param  list<string>  $classes  short names that must be in each folder it stands for
     */
    public function __construct(
        BackedEnum|string $folder,
        public bool $below = true,
        public bool $optional = false,
        public array $classes = [],
    ) {
        $this->folder = trim($folder instanceof BackedEnum ? (string) $folder->value : $folder, '\\');
    }

    public function key(): string
    {
        return $this->folder;
    }

    public function plugins(): array
    {
        return [];
    }

    /** @return array{below: bool, optional: bool, classes: list<string>} */
    public function jsonSerialize(): array
    {
        return ['below' => $this->below, 'optional' => $this->optional, 'classes' => $this->classes];
    }

    /**
     * Where several stand for one folder, those that write it out say how, and not those with a `<Name>` or `*`. A folder with
     * no file is not known here, so that one beside others that a pattern finds is not reported.
     *
     * @param  list<self>  $coverage  nothing is asked when it is empty
     * @param  list<string>  $classes  what each file of `path` is named for, as Shapes::$classes
     * @return list<string> a file in no folder, a folder without files, a named class that has no file
     */
    public static function faults(array $coverage, array $classes): array
    {
        if ($coverage === []) {
            return [];
        }

        $folders = [];

        foreach ($classes as $class) {
            for ($end = strrpos($class, '\\'); $end !== false; $end = strrpos($folder, '\\')) {
                $folder = substr($class, 0, $end);
                $folders[$folder] = true;
            }
        }

        $found = [];
        $matching = [];

        foreach (array_keys($folders) as $folder) {
            foreach ($coverage as $index => $Coverage) {
                $captures = Pattern::match($Coverage->folder, (string) $folder);

                if ($captures !== null) {
                    $found[$index] = true;
                    $matching[$folder][self::isWrittenOut($Coverage->folder) ? 1 : 0][] = [$Coverage, $captures];
                }
            }
        }

        $faults = [];
        $decisive = array_map(fn (array $ranked): array => $ranked[1] ?? $ranked[0], $matching);

        foreach ($classes as $class) {
            $folder = substr($class, 0, (int) strrpos($class, '\\'));

            if (! isset($decisive[$folder]) && ! array_any($decisive, fn (array $matched, string $above): bool => str_starts_with($folder, "$above\\")
                && array_all($matched, fn (array $match): bool => $match[0]->below))) {
                $faults[] = "$class is in no folder that is accounted for.";
            }
        }

        foreach ($coverage as $index => $Coverage) {
            if (! $Coverage->optional && ! isset($found[$index])) {
                $faults[] = self::isWrittenOut($Coverage->folder) ? "$Coverage->folder has no files." : "$Coverage->folder finds no folder.";
            }
        }

        $files = array_flip($classes);

        foreach ($decisive as $folder => $matched) {
            foreach ($matched as [$Coverage, $captures]) {
                foreach ($Coverage->classes as $name) {
                    foreach ($captures as $capture => $value) {
                        $name = str_replace("<$capture>", $value, $name);
                    }

                    if (! isset($files["$folder\\$name"])) {
                        $faults[] = "$folder\\$name is not there.";
                    }
                }
            }
        }

        $faults = array_values(array_unique($faults));
        sort($faults, SORT_STRING);

        return $faults;
    }

    private static function isWrittenOut(string $folder): bool
    {
        return ! str_contains($folder, '<') && ! str_contains($folder, '*');
    }
}
