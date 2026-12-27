<?php

namespace Tests\Interop;

/** The project of Cases in a folder of its own, and the tools run on it as a project runs them. */
final readonly class Project
{
    public string $root;

    /**
     * @param  string  $tools  the tools and what they support, as in ratify.php
     * @param  array<string, string>  $files  more of them, or others in their place
     */
    public function __construct(string $tools, string $supports, array $files = [], string $more = '')
    {
        $this->root = folderWith([
            ...Cases::files(),
            'ratify.php' => self::definition($tools, $supports, $more),
            ...$files,
        ]);
    }

    public static function definition(string $tools, string $supports, string $more = ''): string
    {
        return "<?php\n\nuse Tests\\Interop\\Cases;\nuse Tests\\Interop\\Fixes;\nuse Zerotoprod\\Ratify\\ExternalTool;\n\nreturn Cases::ratify(__DIR__, [$tools], $supports$more);\n";
    }

    /** The repository, whose vendor the tools are in. */
    public static function repository(): string
    {
        return dirname(__DIR__, 2);
    }

    public function write(string $path, string $contents): void
    {
        file_put_contents("$this->root/$path", $contents);
    }

    public function read(string $path): string
    {
        return (string) file_get_contents("$this->root/$path");
    }

    /**
     * @param  list<string>  $arguments
     * @param  array<string, string>  $environment
     * @param  string|null  $first  a file that is run before the tool
     * @return array{int, string, string} the exit code, and what it printed to each
     */
    public function run(string $binary, array $arguments, array $environment = [], ?string $first = null): array
    {
        $file = str_starts_with($binary, '/') ? $binary : self::repository()."/vendor/bin/$binary";
        $Process = proc_open([PHP_BINARY, ...$first === null ? [] : ['-d', "auto_prepend_file=$first"], $file, ...$arguments], [1 => ['file', "$this->root/out.txt", 'w'], 2 => ['file', "$this->root/err.txt", 'w']], $pipes, $this->root, [...getenv(), ...$environment]);
        assert(is_resource($Process));
        $code = proc_close($Process);

        return [$code, $this->read('out.txt'), $this->read('err.txt')];
    }

    /**
     * @param  iterable<string>  $found
     * @return list<string> each once, from the root
     */
    public function paths(iterable $found): array
    {
        $paths = [];

        foreach ($found as $path) {
            $paths[] = str_starts_with($path, "$this->root/") ? substr($path, strlen("$this->root/")) : $path;
        }

        $paths = array_values(array_unique($paths));
        sort($paths);

        return $paths;
    }
}
