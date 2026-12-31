<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionEnum;
use ReflectionMethod;
use ReflectionNamedType;
use UnitEnum;

/**
 * Reads the PHP files of some paths, and whatever is above what they declare. It loads none of them, and reads nothing until
 * it is asked.
 *
 * @internal
 */
final class ScannedSubjects implements Subjects
{
    /** @var array<string, string>|null the absolute path of each scanned file, by its path from the root */
    private ?array $files = null;

    /** @var array<string, array{Declaration, string}>|null each scanned class and its path, by its name in lower case */
    private ?array $scanned = null;

    /** @var array<string, array{Declaration, string}|Subject|null> by the name in lower case */
    private array $found = [];

    /** @var list<Subject>|null */
    private ?array $all = null;

    /** @var array<string, list<array{name: string, method: string, trait: string|null, visibility: 'public'|'protected'|'private'|null}>> */
    private array $adaptations = [];

    /** @var array<string, array{size: int, mtime: int, hash: string}> the files read while resolving, by absolute path */
    private array $readFiles = [];

    private readonly ParsedFileCache $Parsed;

    private readonly ?ResolvedSubjectsStore $Resolved;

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
        private readonly ?SourceCache $cache = null,
        ?ParsedFileCache $parsed = null,
        ?ResolvedSubjectsStore $resolved = null,
    ) {
        $this->Parsed = $parsed ?? new ParsedFileCache($Reader);
        $this->Resolved = $resolved;

        foreach ($paths as $path) {
            file_exists("$root/$path") || throw new InvalidArgumentException("$path is not in $root.");
        }
    }

    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        if ($this->Resolved !== null && $this->load()) {
            return $this->all ?? [];
        }

        $all = [];
        $this->readFiles = [];

        foreach ($this->files() as $path => $file) {
            array_push($all, ...$this->declared($this->read($file), $path));
        }

        $this->all = $all;
        $this->save();

        return $all;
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
        $parsed = $this->Parsed->parseCode($code, $path);
        $found = $this->found;
        $adaptations = $this->adaptations;
        $this->remember($parsed);

        foreach ($parsed->declarations as $Declaration) {
            // What it declares now, and not what the file had, is above the rest of it.
            if ($Declaration->class !== null && self::internal($Declaration->class) === null) {
                $this->found[strtolower($Declaration->class)] = [$Declaration, $path];
            }
        }

        try {
            return $this->declared($parsed->declarations, $path);
        } finally {
            $this->found = $found;
            $this->adaptations = $adaptations;
        }
    }

    /**
     * @param  list<Declaration>  $declarations
     * @return list<Subject> one for the file itself, when it declares nothing
     */
    private function declared(array $declarations, string $path): array
    {
        return $declarations === []
            ? [new Subject(
                $path,
                parents: [],
                interfaces: [],
                traits: [],
                attributes: [],
                unresolved: [],
                final: false,
                readonly: false,
                methods: [],
                publicMethods: [],
                returnTypes: [],
            )]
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
        $cache = $this->cache ?? new SourceCache($this->root);

        foreach ($this->paths as $path) {
            $path = self::normalized($path);
            $full = $path === '' ? $this->root : "$this->root/$path";

            if (is_file($full)) {
                $files[$path] = $full;

                continue;
            }

            foreach ($cache->phpFilesIn($path, includeHidden: true) as $relative) {
                $files[$relative] = "$this->root/$relative";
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
        $parsed = $this->Parsed->read($file);
        $this->remember($parsed);
        $this->record($file);

        return $parsed->declarations;
    }

    private function remember(ParsedFile $parsed): void
    {
        foreach ($parsed->traitAdaptations as $class => $adaptations) {
            $this->adaptations[$class] = $adaptations;
        }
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

        $Declaration = $this->declaration($file, $class);

        if ($Declaration !== null) {
            // A file from outside the root keeps its absolute path.
            $real = str_replace('\\', '/', (string) realpath($file));
            $root = str_replace('\\', '/', (string) realpath($this->root)).'/';

            return [$Declaration, str_starts_with($real, $root) ? substr($real, strlen($root)) : $real];
        }

        return null;
    }

    /** Of a dependency, only what is declared is parsed, as nothing asks what it uses. */
    private function declaration(string $file, string $class): ?Declaration
    {
        $isNamed = fn (Declaration $Declaration): bool => strcasecmp((string) $Declaration->class, $class) === 0;

        if (str_contains(str_replace('\\', '/', $file), '/vendor/')) {
            $Parsed = $this->Parsed->declarations($file);
            $this->remember($Parsed);
            $this->record($file);
            $Declaration = array_find($Parsed->declarations, $isNamed);

            if ($Declaration !== null) {
                return $Declaration;
            }
        }

        // One that a method declares is only in the whole of it.
        return array_find($this->read($file), $isNamed);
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
        $kind = match (true) {
            $Class->isEnum() => Kind::Enum,
            $Class->isInterface() => Kind::Interface_,
            $Class->isTrait() => Kind::Trait_,
            default => Kind::Class_,
        };
        $methods = [];

        foreach ($Class->getMethods() as $Method) {
            self::addReflectionMethod($methods, $Method, $kind);
        }

        for ($Parent = $Class->getParentClass(); $Parent !== false; $Parent = $Parent->getParentClass()) {
            foreach ($Parent->getMethods(ReflectionMethod::IS_PRIVATE) as $Method) {
                if ($Method->getDeclaringClass()->getName() === $Parent->getName()) {
                    self::addReflectionMethod($methods, $Method, $kind);
                }
            }
        }

        $returnTypes = [];

        foreach ($Class->getMethods() as $Method) {
            $lower = strtolower($Method->getName());

            if ($Method->getDeclaringClass()->getName() !== $Class->getName() || ($kind === Kind::Enum && in_array($lower, ['cases', 'from', 'tryfrom'], true))) {
                continue;
            }

            $type = $Method->getReturnType();

            if ($type !== null) {
                $returnTypes[$lower] = (string) $type;
            }
        }

        return new Subject(
            path: '',
            class: $Class->getName(),
            kind: $kind,
            backing: $backing instanceof ReflectionNamedType ? $backing->getName() : null,
            parents: array_values(class_parents($Class->getName(), false) ?: []),
            interfaces: $Class->getInterfaceNames(),
            traits: [],
            attributes: array_map(fn (ReflectionAttribute $Attribute): string => $Attribute->getName(), $Class->getAttributes()),
            unresolved: [],
            final: $Class->isFinal(),
            readonly: $Class->isReadOnly(),
            methods: array_column($methods, 'name'),
            publicMethods: array_values(array_map(fn (array $Method): string => $Method['name'], array_filter($methods, fn (array $Method): bool => $Method['public']))),
            returnTypes: $returnTypes,
        );
    }

    /**
     * @param  array<string, array{name: string, public: bool}>  $methods
     */
    private static function addReflectionMethod(array &$methods, ReflectionMethod $Method, Kind $kind): void
    {
        $name = $Method->getName();
        $lower = strtolower($name);

        if ($kind === Kind::Enum && in_array($lower, ['cases', 'from', 'tryfrom'], true)) {
            return;
        }

        self::addMethod($methods, $name, $Method->isPublic());
    }

    /**
     * @param  array<string, array{name: string, public: bool}>  $methods
     */
    private static function addMethod(array &$methods, string $name, bool $public): void
    {
        $lower = strtolower($name);

        $methods[$lower] ??= ['name' => $name, 'public' => $public];
    }

    /**
     * @param  array<string, array{name: string, public: bool}>  $methods
     */
    private function addDeclarationMethods(Declaration $Declaration, array &$methods): void
    {
        $corrected = $this->correctedVisibilities($Declaration);

        foreach ($Declaration->methods as $Method) {
            $visibility = $corrected[strtolower($Method->name)] ?? $Method->visibility;
            self::addMethod($methods, $Method->name, $visibility === 'public');
        }
    }

    /**
     * @return array<string, 'public'|'protected'|'private'>
     */
    private function correctedVisibilities(Declaration $Declaration): array
    {
        $key = strtolower((string) $Declaration->class);

        if (! isset($this->adaptations[$key])) {
            return [];
        }

        $corrected = [];

        foreach ($this->adaptations[$key] as $Adaptation) {
            $corrected[strtolower($Adaptation['name'])] = $Adaptation['visibility'] ?? $this->adaptedVisibility($Declaration, $Adaptation);
        }

        return $corrected;
    }

    /**
     * @param  array{name: string, method: string, trait: string|null, visibility: 'public'|'protected'|'private'|null}  $Adaptation
     * @return 'public'|'protected'|'private'
     */
    private function adaptedVisibility(Declaration $Declaration, array $Adaptation): string
    {
        $traits = $Adaptation['trait'] === null ? $Declaration->traits : [$Adaptation['trait']];

        foreach ($traits as $trait) {
            $found = $this->find($trait);

            if ($found instanceof Subject) {
                $visibility = self::subjectVisibility($found, $Adaptation['method']);
            } elseif (is_array($found)) {
                $seen = [];
                $visibility = $this->methodVisibility($found[0], $Adaptation['method'], $seen);
            } else {
                continue;
            }

            if ($visibility !== null) {
                return $visibility;
            }
        }

        return 'public';
    }

    /**
     * @param  array<string, true>  $seen
     * @return 'public'|'protected'|'private'|null
     */
    private function methodVisibility(Declaration $Declaration, string $method, array &$seen): ?string
    {
        foreach ($Declaration->methods as $Method) {
            if (strtolower($Method->name) === $method) {
                return $Method->visibility;
            }
        }

        foreach ($Declaration->traits as $trait) {
            $key = strtolower($trait);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $found = $this->find($trait);

            if ($found instanceof Subject) {
                $visibility = self::subjectVisibility($found, $method);
            } elseif (is_array($found)) {
                $visibility = $this->methodVisibility($found[0], $method, $seen);
            } else {
                continue;
            }

            if ($visibility !== null) {
                return $visibility;
            }
        }

        return null;
    }

    /**
     * @param  array<string, array{name: string, public: bool}>  $methods
     * @param  array<string, true>  $seen
     */
    private function addTraitMethods(Declaration $Declaration, array &$methods, array &$seen): void
    {
        foreach ($Declaration->traits as $name) {
            $key = strtolower($name);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $found = $this->find($name);

            if ($found instanceof Subject) {
                self::addSubjectMethods($found, $methods);

                continue;
            }

            if (! is_array($found)) {
                continue;
            }

            $this->addDeclarationMethods($found[0], $methods);
            $this->addTraitMethods($found[0], $methods, $seen);
        }
    }

    /**
     * @param  array<string, array{name: string, public: bool}>  $methods
     */
    private static function addSubjectMethods(Subject $Subject, array &$methods): void
    {
        $public = array_map(strtolower(...), $Subject->publicMethods());

        foreach ($Subject->methods() as $method) {
            self::addMethod($methods, $method, in_array(strtolower($method), $public, true));
        }
    }

    private function subject(Declaration $Declaration, string $path): Subject
    {
        $parents = [];
        $interfaces = [];
        $traits = [];
        $unresolved = [];
        $internalParents = [];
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
                $internalParents[] = $found;
                $parents = [...$parents, (string) $found->class, ...$found->parents()];
                $interfaces = [...$interfaces, ...$found->interfaces()];
                $traits = [...$traits, ...$found->traits()];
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
            } elseif ($found instanceof Subject && ! in_array((string) $found->class, $traits, true)) {
                $traits[] = (string) $found->class;
                $isStringable = $isStringable || self::isStringableSubject($found);
                $traits = [...$traits, ...$found->traits()];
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

        $interfaces = self::unique($interfaces);
        $methods = [];
        $seenTraits = [];

        foreach ($chain as $Class) {
            $this->addDeclarationMethods($Class, $methods);
            $this->addTraitMethods($Class, $methods, $seenTraits);
        }

        foreach ($internalParents as $Parent) {
            self::addSubjectMethods($Parent, $methods);
        }

        foreach ($interfaces as $name) {
            if ($Declaration->kind === Kind::Enum && in_array($name, ['UnitEnum', 'BackedEnum'], true)) {
                continue;
            }

            $found = $this->find($name);

            if ($found === null) {
                continue;
            }

            if ($found instanceof Subject) {
                self::addSubjectMethods($found, $methods);
            } else {
                $this->addDeclarationMethods($found[0], $methods);
            }
        }

        $returnTypes = [];

        foreach ($Declaration->methods as $Method) {
            if ($Method->return !== null) {
                $returnTypes[strtolower($Method->name)] = $Method->return;
            }
        }

        return new Subject(
            path: $path,
            class: $Declaration->class,
            kind: $Declaration->kind,
            line: $Declaration->line,
            backing: $Declaration->backing,
            parents: self::unique($parents),
            interfaces: $interfaces,
            traits: self::unique($traits),
            attributes: $Declaration->attributes,
            unresolved: self::unique($unresolved),
            final: $Declaration->final,
            readonly: $Declaration->readonly,
            methods: array_column($methods, 'name'),
            publicMethods: array_values(array_map(fn (array $Method): string => $Method['name'], array_filter($methods, fn (array $Method): bool => $Method['public']))),
            returnTypes: $returnTypes,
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

    private static function isStringableSubject(Subject $Subject): bool
    {
        return in_array('Stringable', $Subject->interfaces(), true)
            || in_array('__tostring', array_map(strtolower(...), $Subject->methods()), true);
    }

    /** @return 'public'|'protected'|'private'|null */
    private static function subjectVisibility(Subject $Subject, string $method): ?string
    {
        $lower = strtolower($method);

        foreach ($Subject->methods() as $name) {
            if (strtolower($name) !== $lower) {
                continue;
            }

            return in_array($lower, array_map(strtolower(...), $Subject->publicMethods()), true) ? 'public' : 'protected';
        }

        return null;
    }

    private function scopeKey(): string
    {
        $paths = array_values(array_unique(array_map(self::normalized(...), $this->paths)));
        sort($paths, SORT_STRING);
        $without = array_values(array_unique(array_map(self::normalized(...), $this->without)));
        sort($without, SORT_STRING);

        return hash('xxh128', json_encode([$this->root, $paths, $without], JSON_THROW_ON_ERROR));
    }

    private function composerFingerprint(): string
    {
        $parts = [];

        foreach ([
            'vendor/composer/autoload_classmap.php',
            'vendor/composer/autoload_psr4.php',
            'vendor/composer/autoload_namespaces.php',
            'composer.lock',
        ] as $relative) {
            $file = "$this->root/$relative";

            if (! is_file($file)) {
                $parts[] = "$relative:missing";

                continue;
            }

            $stat = @stat($file);
            $hash = @hash_file('xxh128', $file);
            $parts[] = "$relative:".(is_array($stat) ? $stat['size'].':'.$stat['mtime'] : '').':'.($hash === false ? '' : $hash);
        }

        return hash('xxh128', implode("\0", $parts));
    }

    private function record(string $file): void
    {
        if ($this->Resolved === null) {
            return;
        }

        $path = FilePath::absolute($file);

        if (isset($this->readFiles[$path])) {
            return;
        }

        $stat = @stat($path);
        $hash = is_array($stat) ? @hash_file('xxh128', $path) : false;

        if (! is_array($stat) || $hash === false) {
            return;
        }

        $this->readFiles[$path] = ['size' => (int) $stat['size'], 'mtime' => (int) $stat['mtime'], 'hash' => $hash];
    }

    private function save(): void
    {
        if ($this->Resolved === null) {
            return;
        }

        $files = $this->readFiles;
        ksort($files, SORT_STRING);
        $composer = $this->composerFingerprint();
        $scanned = array_map(fn (string $file): string => FilePath::absolute($file), array_values($this->files ?? []));
        sort($scanned, SORT_STRING);
        $scope = $this->scopeKey();

        $this->Resolved->keep($scope, [
            'scope' => $scope,
            'signature' => ResolvedSubjectsStore::signature($files, $composer),
            'files' => $files,
            'scanned' => $scanned,
            'composer' => $composer,
            'subjects' => $this->all ?? [],
            'traitAdaptations' => $this->adaptations,
        ]);
        $this->Resolved->save();
    }

    private function load(): bool
    {
        $scope = $this->scopeKey();
        $entry = $this->Resolved?->find($scope);

        if ($entry === null
            || ($entry['scope'] ?? null) !== $scope
            || ! is_array($entry['files'] ?? null)
            || ! is_array($entry['scanned'] ?? null)
            || ! is_array($entry['subjects'] ?? null)
            || ! is_string($entry['composer'] ?? null)
            || ($entry['signature'] ?? null) !== ResolvedSubjectsStore::signature($entry['files'], $entry['composer'])
            || $entry['composer'] !== $this->composerFingerprint()
        ) {
            return false;
        }

        $scanned = array_map(fn (string $file): string => FilePath::absolute($file), array_values($this->files()));
        sort($scanned, SORT_STRING);

        if ($entry['scanned'] !== $scanned) {
            return false;
        }

        foreach ($entry['files'] as $path => $meta) {
            if (! is_string($path)
                || ! is_array($meta)
                || ! is_int($meta['size'] ?? null)
                || ! is_int($meta['mtime'] ?? null)
                || ! is_string($meta['hash'] ?? null)
            ) {
                return false;
            }

            $stat = @stat($path);

            if (! is_array($stat) || (int) $stat['size'] !== $meta['size'] || (int) $stat['mtime'] !== $meta['mtime']) {
                return false;
            }

            if (time() - $meta['mtime'] < ParsedFileStore::recentSeconds) {
                $hash = @hash_file('xxh128', $path);

                if ($hash === false || $hash !== $meta['hash']) {
                    return false;
                }
            }
        }

        $subjects = [];

        foreach ($entry['subjects'] as $Subject) {
            if (! $Subject instanceof Subject) {
                return false;
            }

            $subjects[] = $Subject;
        }

        $adaptations = $this->loadedAdaptations($entry['traitAdaptations']);

        if ($adaptations === null) {
            return false;
        }

        $this->all = $subjects;
        $this->adaptations = $adaptations;
        $this->found = [];

        foreach ($this->all as $Subject) {
            if ($Subject->class !== null) {
                $this->found[strtolower($Subject->class)] ??= $Subject;
            }
        }

        return true;
    }

    /**
     * @return array<string, list<array{name: string, method: string, trait: string|null, visibility: 'public'|'protected'|'private'|null}>>|null
     */
    private function loadedAdaptations(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $adaptations = [];

        foreach ($raw as $class => $list) {
            if (! is_string($class) || ! is_array($list)) {
                return null;
            }

            $items = [];

            foreach ($list as $item) {
                if (! is_array($item)) {
                    return null;
                }

                $name = $item['name'] ?? null;
                $method = $item['method'] ?? null;
                $trait = $item['trait'] ?? null;
                $visibility = $item['visibility'] ?? null;

                if (! is_string($name)
                    || ! is_string($method)
                    || ! ($trait === null || is_string($trait))
                    || ! in_array($visibility, [null, 'public', 'protected', 'private'], true)
                ) {
                    return null;
                }

                $items[] = [
                    'name' => $name,
                    'method' => $method,
                    'trait' => $trait,
                    'visibility' => $visibility,
                ];
            }

            $adaptations[$class] = $items;
        }

        return $adaptations;
    }
}
