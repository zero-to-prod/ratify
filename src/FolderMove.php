<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use InvalidArgumentException;
use ReflectionEnum;
use RuntimeException;
use Symfony\Component\Finder\Finder;

/** Moves the folder of a layer to another namespace. What names its classes is for a tool that renames, which takes `renamedClasses` and filesToUpdate(). */
final readonly class FolderMove
{
    /** What may be between the segments of a name: `\`, escaped or not, `/` in a path and `.` in TypeScript. */
    private const string separator = '(?:\\\\{1,4}|\/|\.)';

    private Ratify $Ratify;

    private string $from;

    private string $to;

    /** @var array<string, string> where each folder goes, both from the root */
    public array $movedFolders;

    /** @var array<string, string> the new name of each class in them, by its old one */
    public array $renamedClasses;

    /** The namespace of `namespaces` that the folder is in. */
    private string $namespace;

    /**
     * @param  BackedEnum  $folder  the case that names it, in the enum that move() edits
     * @param  string  $to  its new namespace
     *
     * @throws InvalidArgumentException when it cannot be moved there
     */
    public function __construct(private BackedEnum $folder, string $to, Ratify $in)
    {
        $this->Ratify = $Ratify = $in;
        $from = $folder->value;
        is_string($from) || throw new InvalidArgumentException($folder::class."::$folder->name is $from, which is not a namespace.");
        $Source = $Ratify->Source;
        $root = $Source->rootOf($from) ?? throw new InvalidArgumentException("$from is in none of `namespaces`.");
        $this->namespace = $root;
        $this->from = $from;
        $this->to = trim($to, '\\');

        $from !== $root || throw new InvalidArgumentException("$folder->name is all of $root.");
        str_starts_with($this->to, "$root\\") || throw new InvalidArgumentException("$this->to is not in $root.");
        preg_match('/^\w+(?:\\\\(?:[A-Z]\w*|<\w+>))+$/', $this->to) === 1 || throw new InvalidArgumentException("$this->to is not a namespace. Begin each segment with a capital, or write <Name>.");
        self::names($from) === self::names($this->to) || throw new InvalidArgumentException("$this->to does not have the same <Name>s as $from.");
        ! str_starts_with("$this->to\\", "$from\\") || throw new InvalidArgumentException("$this->to is $from, or in it.");

        $folders = [];

        foreach (new Place($from, $Source)->found() as $path => $class) {
            // A class may have the name of the folder.
            if ($class !== null) {
                continue;
            }

            $new = (string) $Source->pathOf((string) $this->renamed((string) $Source->classOf($path)));
            ! file_exists("$Ratify->root/$new") || throw new InvalidArgumentException("$new is there already.");
            $folders[$path] = $new;
        }

        $this->movedFolders = $folders;
        $classes = [];

        foreach ($Source->files() as $file) {
            $class = (string) $Source->classOf($file);
            $folder = substr($class, 0, (int) strrpos($class, '\\'));

            // A file that begins in lower case declares no class.
            if ($this->renamed($folder) !== null && preg_match('/\\\\[A-Z]\w*$/', $class) === 1) {
                $classes[$class] = (string) $this->renamed($class);
            }
        }

        $this->renamedClasses = $classes;
    }

    /**
     * Moves the folders, and edits what follows from that alone: the namespaces in them, the cases, and the files that composer.json loads.
     *
     * @throws RuntimeException when a file cannot be moved or written
     */
    public function move(): void
    {
        $root = $this->Ratify->root;

        foreach ($this->movedFolders as $old => $new) {
            is_dir(dirname("$root/$new")) || mkdir(dirname("$root/$new"), recursive: true);
            rename("$root/$old", "$root/$new") || throw new RuntimeException("$old cannot be moved.");

            // Git keeps no empty folder, and it would be in the way of moving back.
            for ($above = dirname("$root/$old"); scandir($above) === ['.', '..']; $above = dirname($above)) {
                rmdir($above);
            }

            foreach (Finder::create()->files()->name('*.php')->in("$root/$new") as $file) {
                $this->edit($file->getPathname(), '/^(namespace\s+)([\w\\\\]+)(?=\s*[;{])/m');
            }

            if (is_file("$root/composer.json")) {
                self::write("$root/composer.json", str_replace("\"$old/", "\"$new/", (string) file_get_contents("$root/composer.json")));
            }
        }

        $this->edit((string) new ReflectionEnum($this->folder)->getFileName(), '/^(\s*case\s+\w+\s*=\s*[\'"])([^\'"]+)/m');
    }

    /**
     * The PHP files that name the namespace, for the tool that renames. It may tidy the imports of what it is given, so give it no others.
     *
     * @param  list<string>  $files  from the root
     * @return list<string>
     */
    public function filesToUpdate(array $files): array
    {
        $name = '/(?<!\w)'.implode('\\\\{1,2}', [...explode('\\', $this->namespace), ...$this->segments()]).'(?!\w)/';

        return array_values(array_filter($files, fn (string $file): bool => str_ends_with($file, '.php')
            && is_file("{$this->Ratify->root}/$file") && preg_match($name, (string) file_get_contents("{$this->Ratify->root}/$file")) === 1));
    }

    /**
     * The places that still have the old name, for a person to edit. Some may mean something else.
     *
     * @param  list<string>  $files  from the root
     * @return list<string>
     */
    public function linesLeft(array $files): array
    {
        $root = $this->namespace;
        $path = basename((string) $this->Ratify->Source->pathOf($root));
        $segments = $this->segments();
        $within = implode('\/', $segments);
        $last = substr((string) strrchr("/$within", '/'), 1);
        $name = '/(?<!\w)(?:'.implode(self::separator, explode('\\', $root))."|$path)".self::separator.implode(self::separator, $segments).'(?!\w)'
            // Documents and lists have it from the folder of the project, and `Write/` where it is beside another.
            ."|['\"`]\/?{$within}(?:\/|['\"`])|`$last\/`/";
        $left = [];

        foreach ($files as $file) {
            // Such as the folder of its tests.
            if (preg_match("/^(.*?(?<!\w){$within})\//", $file, $folder) === 1 && ! str_starts_with($file, "$path/")) {
                $left["$folder[1]/"] = "$folder[1]/ is named for it";
            }

            foreach (is_file("{$this->Ratify->root}/$file") ? file("{$this->Ratify->root}/$file", FILE_IGNORE_NEW_LINES) ?: [] : [] as $index => $line) {
                if (preg_match($name, $line) === 1) {
                    $left[] = "$file:".($index + 1).': '.mb_strimwidth(trim($line), 0, 160, '...');
                }
            }
        }

        return array_values($left);
    }

    /** @return list<string> the old name below that of the project, as regular expressions in which a `<Name>` is anything that may stand for it */
    private function segments(): array
    {
        return array_map(
            fn (string $segment): string => str_starts_with($segment, '<') ? '(?:<\w+>|\*|\$\d|\w+)' : $segment,
            explode('\\', substr($this->from, strlen("{$this->namespace}\\"))),
        );
    }

    /** The new name of a namespace or class that is the folder or in it. A `<Name>` may be written out, or as it is. */
    private function renamed(string $name): ?string
    {
        $pattern = (string) preg_replace('/<(\w+)>/', '(?<$1>[^\\\\\\\\]+)', str_replace('\\', '\\\\', $this->from));

        if (preg_match("/^$pattern(?=\\\\|$)/D", $name, $matches) !== 1) {
            return null;
        }

        $names = array_filter($matches, is_string(...), ARRAY_FILTER_USE_KEY);

        return strtr($this->to, array_combine(array_map(fn (string $name): string => "<$name>", array_keys($names)), $names)).substr($name, strlen($matches[0]));
    }

    /** Renames what the second group of the pattern finds. */
    private function edit(string $file, string $pattern): void
    {
        self::write($file, (string) preg_replace_callback(
            $pattern,
            fn (array $match): string => $match[1].($this->renamed($match[2]) ?? $match[2]),
            (string) file_get_contents($file),
        ));
    }

    private static function write(string $file, string $contents): void
    {
        file_put_contents($file, $contents) !== false || throw new RuntimeException("$file cannot be written.");
    }

    /** @return list<string> */
    private static function names(string $namespace): array
    {
        preg_match_all('/<\w+>/', $namespace, $matches);
        sort($matches[0]);

        return $matches[0];
    }
}
