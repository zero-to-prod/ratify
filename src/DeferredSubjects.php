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

    /** @param  Closure(): list<string>  $without  from the root */
    public function __construct(private readonly Source $Source, private readonly Closure $without) {}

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

    private function scanned(): ScannedSubjects
    {
        if ($this->ScannedSubjects !== null) {
            return $this->ScannedSubjects;
        }

        try {
            $Locator = new ComposerLocator("{$this->Source->root}/vendor");
        } catch (InvalidArgumentException) {
            $Locator = new EmptyLocator;
        }

        return $this->ScannedSubjects = new ScannedSubjects(
            $this->Source->root,
            // One that is not there is a problem, and not a reason to say nothing of the others.
            array_values(array_filter($this->Source->roots, fn (string $path): bool => is_dir("{$this->Source->root}/$path"))),
            $Locator,
            without: ($this->without)(),
        );
    }
}
