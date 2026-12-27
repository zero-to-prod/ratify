<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionEnum;
use ReflectionNamedType;
use Symfony\Component\Finder\Finder;
use UnitEnum;

/**
 * Reads the PHP files of some paths, and whatever is above what they declare. It loads none of them, and reads nothing until
 * it is asked.
 *
 * @internal
 */
final class ScannedSubjects implements Subjects
{
    /** @var array<string, list<Declaration>> by absolute path */
    private array $read = [];

    /** @var array<string, string>|null the absolute path of each scanned file, by its path from the root */
    private ?array $files = null;

    /** @var array<string, array{Declaration, string}>|null each scanned class and its path, by its name in lower case */
    private ?array $scanned = null;

    /** @var array<string, array{Declaration, string}|Subject|null> by the name in lower case */
    private array $found = [];

    /** @var list<Subject>|null */
    private ?array $all = null;

    /**
     * @param  list<string>  $paths  files or directories, from the root
     * @param  list<string>  $without  files or directories, from the root, that are not read
     *
     * @throws InvalidArgumentException when a path is not there
     */
    public function __construct(
        private readonly string $root,
        private readonly array $paths,
        private readonly Locator $Locator,
        private readonly Reader $Reader = new ParserReader,
        private readonly array $without = [],
    ) {
        foreach ($paths as $path) {
            file_exists("$root/$path") || throw new InvalidArgumentException("$path is not in $root.");
        }
    }

    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $all = [];

        foreach ($this->files() as $path => $file) {
            array_push($all, ...$this->declared($this->read($file), $path));
        }

        return $this->all = $all;
    }

    /**
     * What one file declares, which need not be what is on the disk, with all that is above it.
     *
     * @return list<Subject>
     *
     * @throws UnreadableFile
     */
    public function in(string $path, string $code): array
    {
        $declarations = $this->Reader->parse($code, $path);
        $found = $this->found;

        foreach ($declarations as $Declaration) {
            // What it declares now, and not what the file had, is above the rest of it.
            if ($Declaration->class !== null && self::internal($Declaration->class) === null) {
                $this->found[strtolower($Declaration->class)] = [$Declaration, $path];
            }
        }

        try {
            return $this->declared($declarations, $path);
        } finally {
            $this->found = $found;
        }
    }

    /**
     * @param  list<Declaration>  $declarations
     * @return list<Subject> one for the file itself, when it declares nothing
     */
    private function declared(array $declarations, string $path): array
    {
        return $declarations === []
            ? [new Subject($path, parents: [], interfaces: [], traits: [], attributes: [], unresolved: [])]
            : array_map(fn (Declaration $Declaration): Subject => $this->subject($Declaration, $path), $declarations);
    }

    public function of(string $class): ?Subject
    {
        $found = $this->find(ltrim($class, '\\'));

        return is_array($found) ? $this->subject(...$found) : $found;
    }

    /** @return array<string, string> */
    private function files(): array
    {
        if ($this->files !== null) {
            return $this->files;
        }

        $files = [];

        foreach ($this->paths as $path) {
            $path = self::normalized($path);
            $full = $path === '' ? $this->root : "$this->root/$path";

            if (is_file($full)) {
                $files[$path] = $full;

                continue;
            }

            foreach (Finder::create()->files()->name('/\.php$/')->ignoreDotFiles(false)->in($full) as $File) {
                $files[ltrim("$path/".str_replace('\\', '/', $File->getRelativePathname()), '/')] = $File->getPathname();
            }
        }

        foreach ($this->without as $without) {
            $without = self::normalized($without);
            $files = array_filter($files, fn (string $path): bool => $path !== $without && ! str_starts_with($path, "$without/"), ARRAY_FILTER_USE_KEY);
        }

        ksort($files, SORT_STRING);

        return $this->files = $files;
    }

    private static function normalized(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');

        return $path === '.' ? '' : (str_starts_with($path, './') ? substr($path, 2) : $path);
    }

    /** @return list<Declaration> */
    private function read(string $file): array
    {
        return $this->read[$file] ??= $this->Reader->read($file);
    }

    /**
     * A class of PHP itself, or else of the scanned files, or else where the locator says. A polyfill would otherwise answer
     * for one of PHP.
     *
     * @return array{Declaration, string}|Subject|null
     */
    private function find(string $class): array|Subject|null
    {
        $key = strtolower($class);

        if (! array_key_exists($key, $this->found)) {
            $this->found[$key] = self::internal($class) ?? $this->scanned()[$key] ?? $this->located($class);
        }

        return $this->found[$key];
    }

    /** @return array<string, array{Declaration, string}> */
    private function scanned(): array
    {
        if ($this->scanned !== null) {
            return $this->scanned;
        }

        $scanned = [];

        foreach ($this->files() as $path => $file) {
            foreach ($this->read($file) as $Declaration) {
                if ($Declaration->class !== null) {
                    // The first by path answers.
                    $scanned[strtolower($Declaration->class)] ??= [$Declaration, $path];
                }
            }
        }

        return $this->scanned = $scanned;
    }

    /** @return array{Declaration, string}|null */
    private function located(string $class): ?array
    {
        $file = $this->Locator->locate($class);

        if ($file === null) {
            return null;
        }

        foreach ($this->read($file) as $Declaration) {
            if (strcasecmp((string) $Declaration->class, $class) === 0) {
                // A file from outside the root keeps its absolute path.
                $real = str_replace('\\', '/', (string) realpath($file));
                $root = str_replace('\\', '/', (string) realpath($this->root)).'/';

                return [$Declaration, str_starts_with($real, $root) ? substr($real, strlen($root)) : $real];
            }
        }

        return null;
    }

    /** What PHP itself declares, by reflection, which loads nothing here. */
    private static function internal(string $class): ?Subject
    {
        if (! class_exists($class, false) && ! interface_exists($class, false) && ! trait_exists($class, false)) {
            return null;
        }

        /** @var class-string $class */
        $Class = new ReflectionClass($class);

        if (! $Class->isInternal()) {
            return null;
        }

        // BackedEnum is below UnitEnum too, and is an interface.
        $backing = $Class->isEnum() && is_subclass_of($class, UnitEnum::class) ? new ReflectionEnum($class)->getBackingType() : null;

        return new Subject(
            path: '',
            class: $Class->getName(),
            kind: match (true) {
                $Class->isEnum() => Kind::Enum,
                $Class->isInterface() => Kind::Interface_,
                $Class->isTrait() => Kind::Trait_,
                default => Kind::Class_,
            },
            backing: $backing instanceof ReflectionNamedType ? $backing->getName() : null,
            parents: array_values(class_parents($Class->getName(), false) ?: []),
            interfaces: $Class->getInterfaceNames(),
            traits: [],
            attributes: array_map(fn (ReflectionAttribute $Attribute): string => $Attribute->getName(), $Class->getAttributes()),
            unresolved: [],
        );
    }

    private function subject(Declaration $Declaration, string $path): Subject
    {
        $parents = [];
        $interfaces = [];
        $traits = [];
        $unresolved = [];
        // The declaration, and those of its parents.
        $chain = [$Declaration];
        $isStringable = $Declaration->isStringable;

        $next = $Declaration->kind === Kind::Class_ ? ($Declaration->extends[0] ?? null) : null;
        $seen = [strtolower((string) $Declaration->class) => true];

        while ($next !== null) {
            $name = $next;

            // A cycle ends here.
            if (isset($seen[strtolower($name)])) {
                break;
            }

            $seen[strtolower($name)] = true;
            $found = $this->find($name);
            $next = null;

            if ($found === null) {
                $parents[] = $unresolved[] = $name;
            } elseif ($found instanceof Subject) {
                $parents = [...$parents, (string) $found->class, ...$found->parents()];
                $interfaces = [...$interfaces, ...$found->interfaces()];
            } else {
                $parents[] = (string) $found[0]->class;
                $chain[] = $found[0];
                $isStringable = $isStringable || $found[0]->isStringable;
                $next = $found[0]->extends[0] ?? null;
            }
        }

        $queue = [];

        foreach ($chain as $Class) {
            $queue = [...$queue, ...($Class->kind === Kind::Interface_ ? $Class->extends : $Class->implements)];
        }

        for ($index = 0; $index < count($queue); $index++) {
            $name = $queue[$index];
            $found = $this->find($name);

            if ($found === null) {
                $interfaces[] = $unresolved[] = $name;
            } elseif ($found instanceof Subject) {
                $interfaces = [...$interfaces, (string) $found->class, ...$found->interfaces()];
            } elseif (! in_array((string) $found[0]->class, $interfaces, true)) {
                $interfaces[] = (string) $found[0]->class;
                $isStringable = $isStringable || $found[0]->isStringable;
                $queue = [...$queue, ...$found[0]->extends];
            }
        }

        $queue = [];

        foreach ($chain as $Class) {
            $queue = [...$queue, ...$Class->traits];
        }

        for ($index = 0; $index < count($queue); $index++) {
            $name = $queue[$index];
            $found = $this->find($name);

            if ($found === null) {
                $traits[] = $unresolved[] = $name;
            } elseif (is_array($found) && ! in_array((string) $found[0]->class, $traits, true)) {
                $traits[] = (string) $found[0]->class;
                $isStringable = $isStringable || $found[0]->isStringable;
                $queue = [...$queue, ...$found[0]->traits];
            }
        }

        if ($Declaration->kind === Kind::Enum) {
            array_push($interfaces, 'UnitEnum', ...($Declaration->backing === null ? [] : ['BackedEnum']));
        }

        // A trait is not one, though what uses it is.
        if ($isStringable && $Declaration->kind !== Kind::Trait_) {
            $interfaces[] = 'Stringable';
        }

        return new Subject(
            path: $path,
            class: $Declaration->class,
            kind: $Declaration->kind,
            line: $Declaration->line,
            backing: $Declaration->backing,
            parents: self::unique($parents),
            interfaces: self::unique($interfaces),
            traits: self::unique($traits),
            attributes: $Declaration->attributes,
            unresolved: self::unique($unresolved),
        );
    }

    /**
     * @param  array<string>  $names
     * @return list<string> without those that differ only in case
     */
    private static function unique(array $names): array
    {
        return array_values(array_intersect_key($names, array_unique(array_map(strtolower(...), $names))));
    }
}
