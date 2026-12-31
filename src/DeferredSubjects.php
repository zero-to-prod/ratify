<?php

namespace Zerotoprod\Ratify;

use Closure;
use InvalidArgumentException;

/**
 * The subjects of a project, which no file is read for until one is asked for.
 *
 * @internal
 */
final class DeferredSubjects implements Subjects
{
    private ?ScannedSubjects $ScannedSubjects = null;

    /** @var array<string, ScannedSubjects> */
    private array $scoped = [];

    private ?Locator $Locator = null;

    private readonly ParsedFileCache $Parsed;

    private readonly ?ResolvedSubjectsStore $Resolved;

    /** @var list<string>|null */
    private ?array $withoutPaths = null;

    /** @param  Closure(): list<string>  $without  from the root */
    public function __construct(
        private readonly Source $Source,
        private readonly Closure $without,
        ?ParsedFileCache $parsed = null,
        ?ResolvedSubjectsStore $resolved = null,
    ) {
        $this->Parsed = $parsed ?? new ParsedFileCache;
        $this->Resolved = $resolved ?? ResolvedSubjectsStore::for($this->Source->root);
    }

    public function all(): array
    {
        return $this->scanned()->all();
    }

    public function of(string $class): ?Subject
    {
        return $this->scanned()->of($class);
    }

    /** @return list<Subject> */
    public function in(string $path, string $code): array
    {
        return $this->scanned()->in($path, $code);
    }

    /**
     * The subjects of some paths alone, or of all of them when the paths are null, with what is around them still found.
     *
     * @param  list<string>|null  $paths  files or folders, from the root
     */
    public function scoped(?array $paths): ScannedSubjects
    {
        if ($paths === null) {
            return $this->scanned();
        }

        $paths = array_values(array_unique(array_map(self::normalized(...), $paths)));
        sort($paths, SORT_STRING);
        $key = implode("\0", $paths);

        return $this->scoped[$key] ??= new ScannedSubjects(
            $this->Source->root,
            $paths,
            new ChainedLocator($this->locator(), new SourceLocator($this->Source, $this->withoutPaths())),
            without: $this->withoutPaths(),
            cache: $this->Source->cache(),
            parsed: $this->Parsed,
            resolved: $this->Resolved,
        );
    }

    private function scanned(): ScannedSubjects
    {
        if ($this->ScannedSubjects !== null) {
            return $this->ScannedSubjects;
        }

        return $this->ScannedSubjects = new ScannedSubjects(
            $this->Source->root,
            // One that is not there is a problem, and not a reason to say nothing of the others.
            array_values(array_filter($this->Source->roots, fn (string $path): bool => is_dir("{$this->Source->root}/$path"))),
            $this->locator(),
            without: $this->withoutPaths(),
            cache: $this->Source->cache(),
            parsed: $this->Parsed,
            resolved: $this->Resolved,
        );
    }

    private function locator(): Locator
    {
        if ($this->Locator !== null) {
            return $this->Locator;
        }

        try {
            $Locator = new ComposerLocator("{$this->Source->root}/vendor");
        } catch (InvalidArgumentException) {
            $Locator = new EmptyLocator;
        }

        return $this->Locator = $Locator;
    }

    /** @return list<string> */
    private function withoutPaths(): array
    {
        return $this->withoutPaths ??= ($this->without)();
    }

    private static function normalized(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');

        return $path === '.' ? '' : (str_starts_with($path, './') ? substr($path, 2) : $path);
    }
}
