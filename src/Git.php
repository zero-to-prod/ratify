<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;

/**
 * Asks git which files of a folder have changed.
 *
 * @internal
 */
final readonly class Git
{
    public function __construct(private string $directory) {}

    /**
     * @return list<string> with uncommitted changes, also when git does not know them yet, from the folder
     *
     * @throws InvalidArgumentException when git cannot say
     */
    public function dirty(): array
    {
        return self::unique([
            ...$this->run('diff', '--name-only', '--relative', '--no-ext-diff', '-z'),
            ...$this->run('diff', '--name-only', '--relative', '--no-ext-diff', '-z', '--cached'),
            ...$this->run('ls-files', '--others', '--exclude-standard', '-z'),
        ]);
    }

    /**
     * @return list<string> those, and what was committed since branching off, from the folder
     *
     * @throws InvalidArgumentException when git cannot say
     */
    public function since(string $branch): array
    {
        // Git would take it for an option.
        $branch !== '' && ! str_starts_with($branch, '-') || throw new InvalidArgumentException("\"$branch\" is not a branch.");

        return self::unique([...$this->dirty(), ...$this->run('diff', '--name-only', '--relative', '--no-ext-diff', '-z', "$branch...HEAD")]);
    }

    /** @return list<string> */
    private function run(string ...$arguments): array
    {
        $Process = @proc_open(['git', ...array_values($arguments)], [1 => ['pipe', 'w'], 2 => $error = tmpfile()], $pipes, $this->directory);

        if (! is_resource($Process) || $error === false) {
            throw new InvalidArgumentException('Git cannot be run.');
        }

        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        if (proc_close($Process) !== 0) {
            rewind($error);

            throw new InvalidArgumentException('Git cannot say what has changed: '.trim((string) stream_get_contents($error)));
        }

        return array_values(array_filter(explode("\0", $out), fn (string $path): bool => $path !== ''));
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    private static function unique(array $paths): array
    {
        $paths = array_values(array_unique($paths));
        sort($paths, SORT_STRING);

        return $paths;
    }
}
