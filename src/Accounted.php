<?php

namespace Zerotoprod\Ratify;

use Zerotoprod\Ratify\Selectors\Pattern;

/**
 * Whether each file is in a folder that is accounted for.
 *
 * @internal
 */
final readonly class Accounted
{
    /**
     * @param  list<CodeLivesIn>  $covers
     * @param  list<string>  $classes  what each file is named for
     */
    public function __construct(private array $covers, private array $classes, private Source $Source) {}

    /**
     * Where several stand for one folder, those that write it out say how, and not those with a `<Name>`.
     *
     * @return list<Problem> none without a CodeLivesIn, as nothing then says that it is asked
     */
    public function problems(): array
    {
        if ($this->covers === []) {
            return [];
        }

        $folders = [];

        foreach ($this->classes as $class) {
            for ($end = strrpos($class, '\\'); $end !== false; $end = strrpos($folder, '\\')) {
                $folder = substr($class, 0, $end);
                $folders[$folder] = true;
            }
        }

        $found = [];
        $matching = [];

        foreach (array_keys($folders) as $folder) {
            foreach ($this->covers as $CodeLivesIn) {
                foreach ($CodeLivesIn->folders as $its) {
                    $captures = Pattern::match($its, (string) $folder);

                    if ($captures !== null) {
                        $found[$its] = true;
                        $matching[$folder][Folder::isWrittenOut($its) ? 1 : 0][] = [$CodeLivesIn, $captures];
                    }
                }
            }
        }

        $decisive = array_map(fn (array $ranked): array => $ranked[1] ?? $ranked[0], $matching);

        return [...$this->stray($decisive), ...$this->withoutFiles($found), ...$this->missing($decisive)];
    }

    /**
     * @param  array<string, list<array{CodeLivesIn, array<string, string>}>>  $decisive
     * @return list<Problem>
     */
    private function stray(array $decisive): array
    {
        $problems = [];

        foreach ($this->classes as $class) {
            $folder = substr($class, 0, (int) strrpos($class, '\\'));

            if (! isset($decisive[$folder]) && ! array_any($decisive, fn (array $matched, string $above): bool => str_starts_with($folder, "$above\\")
                && array_all($matched, fn (array $match): bool => $match[0]->includingSubfolders))) {
                $problems[] = new Problem(ProblemKind::StrayFile, $class, "$class is in no folder of a CodeLivesIn.");
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, true>  $found
     * @return list<Problem>
     */
    private function withoutFiles(array $found): array
    {
        $problems = [];

        foreach ($this->covers as $CodeLivesIn) {
            foreach ($CodeLivesIn->folders as $folder) {
                if ($CodeLivesIn->mayBeMissing || isset($found[$folder])) {
                    continue;
                }

                $problems[] = in_array(null, new Place($folder, $this->Source)->found(), true)
                    ? new Problem(ProblemKind::EmptyFolder, $folder, "$folder has no files.")
                    : new Problem(ProblemKind::MissingFolder, $folder, "There is no folder $folder.");
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, list<array{CodeLivesIn, array<string, string>}>>  $decisive
     * @return list<Problem>
     */
    private function missing(array $decisive): array
    {
        $files = array_flip($this->classes);
        $problems = [];

        foreach ($decisive as $folder => $matched) {
            foreach ($matched as [$CodeLivesIn, $captures]) {
                foreach ($CodeLivesIn->eachContaining as $name) {
                    foreach ($captures as $capture => $value) {
                        $name = str_replace("<$capture>", $value, $name);
                    }

                    if (! isset($files["$folder\\$name"])) {
                        $problems[] = new Problem(ProblemKind::MissingClass, "$folder\\$name", "$folder\\$name is not there.");
                    }
                }
            }
        }

        return $problems;
    }
}
