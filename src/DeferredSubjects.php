<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;

/**
 * The subjects of one path of a project, which no file is read for until one is asked for.
 *
 * @internal
 */
final class DeferredSubjects implements Subjects
{
    private ?ScannedSubjects $ScannedSubjects = null;

    /** @param  list<string>  $without  from the root */
    public function __construct(private readonly string $root, private readonly string $path, private readonly array $without) {}

    public function all(): array
    {
        return $this->scanned()->all();
    }

    public function of(string $class): ?Subject
    {
        return $this->scanned()->of($class);
    }

    private function scanned(): ScannedSubjects
    {
        if ($this->ScannedSubjects !== null) {
            return $this->ScannedSubjects;
        }

        try {
            $Locator = new ComposerLocator("$this->root/vendor");
        } catch (InvalidArgumentException) {
            $Locator = new EmptyLocator;
        }

        return $this->ScannedSubjects = new ScannedSubjects($this->root, [$this->path], $Locator, without: $this->without);
    }
}
