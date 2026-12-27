<?php

namespace Tests\Interop;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Fixer;
use Zerotoprod\Ratify\Paths;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Subject;

/** A tool that only fixes, as it is in a definition. */
final readonly class Fixes implements Fixer
{
    private Paths $Paths;

    /**
     * @param  list<class-string<Expectation>>  $fixes
     * @param  list<string>  $paths
     */
    public function __construct(private string $name, private array $fixes, array $paths = ['src'])
    {
        $this->Paths = new Paths($paths);
    }

    public function key(): string
    {
        return $this->name;
    }

    public function reads(): array
    {
        return [];
    }

    public function canFix(Expectation $Expectation, Ratify $Ratify): bool
    {
        return in_array($Expectation::class, $this->fixes, true);
    }

    public function looksAt(string $path): bool
    {
        return $this->Paths->contains($path);
    }

    public function settings(Ratify $Ratify): array
    {
        return $this->Paths->settings();
    }

    /** Whether something extends it, and so breaks once it is final. That takes a look at the project. */
    public static function isExtended(Ratify $Ratify, string $class): bool
    {
        return array_any($Ratify->Subjects->all(), fn (Subject $Subject): bool => in_array($class, $Subject->parents(), true));
    }
}
