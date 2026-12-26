<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;
use Symfony\Component\Finder\Finder;

/**
 * What each folder is held to, and which shape holds for a class. It knows no tool, so that every tool can use it.
 *
 * A `<Name>` in the namespace of a shape and in its options is here `*` and `$1`, which Shape makes of them.
 *
 * @phpstan-import-type Options from Shape
 */
final readonly class Shapes
{
    /** The options that say how the others are held, and hold nothing themselves. */
    public const array modifiers = ['except', 'fix', 'optional', 'coversBelow', 'withoutClass'];

    /** @var array<string, Options> by namespace, in which `*` is one segment */
    public array $shapes;

    /** @var array<string, array<array-key, mixed>> as they were given, by namespace with its `<Name>`s, but with each case as its value */
    public array $written;

    /** @var array<string, Options> by namespace on disk, the least specific first, with `except` by option */
    public array $all;

    /** @var list<string> what each PHP file is named for, whether or not it declares a class */
    public array $classes;

    /**
     * @param  array<array-key, mixed>  $shapes  by namespace, in which `<Name>` is one segment
     *
     * @throws InvalidArgumentException when a namespace is outside this one, or an option is unknown or holds the wrong thing
     */
    public function __construct(public string $root, public string $namespace, public string $path, array $shapes, public bool $complete = true)
    {
        $numbered = [];
        $written = [];

        foreach ($shapes as $pattern => $shape) {
            $pattern = (string) $pattern;
            $pattern === $namespace || str_starts_with($pattern, "$namespace\\") || throw new InvalidArgumentException("$pattern is not in $namespace.");
            is_array($shape) || throw new InvalidArgumentException("The shape of $pattern is not an array.");
            $Shape = new Shape($pattern, $shape, isOfDefinition: true);
            isset($numbered[$Shape->pattern]) && throw new InvalidArgumentException("$pattern stands for the same folders as another shape.");
            $numbered[$Shape->pattern] = $Shape->numbered;
            $written[$pattern] = $Shape->options;
        }

        $this->shapes = $numbered;
        $this->written = $written;
        $classes = [];

        foreach (Finder::create()->files()->name('*.php')->in("$root/$path")->sortByName() as $file) {
            $classes[] = $this->namespaceOf("$root/$path/".$file->getRelativePathname());
        }

        $this->classes = $classes;
        $this->all = $this->resolve();
    }

    /** @throws InvalidArgumentException when the file does not return what the constructor takes */
    public static function load(string $file): self
    {
        $architecture = require $file;

        if ($architecture instanceof Architecture) {
            return $architecture->Shapes;
        }

        is_array($architecture) || throw new InvalidArgumentException("$file does not return an Architecture or an array.");
        $unknown = array_diff(array_keys($architecture), ['namespace', 'path', 'shapes', 'complete']);
        $unknown === [] || throw new InvalidArgumentException("$file has unknown keys: ".implode(', ', $unknown).'.');

        $namespace = $architecture['namespace'] ?? null;
        $path = $architecture['path'] ?? null;
        $shapes = $architecture['shapes'] ?? [];
        $complete = $architecture['complete'] ?? $shapes !== [];

        if (! is_string($namespace) || ! is_string($path) || ! is_array($shapes) || ! is_bool($complete)) {
            throw new InvalidArgumentException("$file needs a string as `namespace` and `path`, an array as `shapes`, and true or false as `complete`.");
        }

        return new self(dirname($file), $namespace, $path, $shapes, $complete);
    }

    /**
     * The namespaces on disk that a pattern stands for, with `$1` in its options as what the first `*` stood for.
     * A pattern without `*` stands for itself, whether or not it is there.
     *
     * @return array<string, Options>
     */
    public function matching(string $pattern): array
    {
        if (! str_contains($pattern, '*')) {
            return [$pattern => $this->shapes[$pattern]];
        }

        $regex = '#^'.str_replace('\*', '([^\\\\]*)', preg_quote($pattern, '#')).'$#';
        $matching = [];

        foreach (glob($this->directory($pattern), GLOB_ONLYDIR) ?: [] as $directory) {
            $namespace = $this->namespaceOf($directory);
            preg_match($regex, $namespace, $names);
            $replace = [];

            foreach (array_slice($names, 1) as $index => $name) {
                $replace['$'.($index + 1)] = $name;
            }

            $matching[$namespace] = Shape::checked($namespace, Shape::fill($this->shapes[$pattern], $replace));
        }

        return $matching;
    }

    /**
     * The classes that this namespace, rather than a deeper one, holds to the option.
     *
     * @return list<string>
     */
    public function held(string $namespace, string $option): array
    {
        return array_values(array_filter($this->below($namespace), function (string $class) use ($namespace, $option): bool {
            foreach (array_reverse($this->all) as $above => $shape) {
                if (str_starts_with($class, "$above\\") && array_key_exists($option, $shape) && ! $this->isExempt($shape, $option, $class)) {
                    return $above === $namespace;
                }
            }

            return false;
        }));
    }

    /** @return list<Rule> what `shapes` asks, as rules that only add */
    public function rules(): array
    {
        return new ShapeRules($this)->rules();
    }

    /** @return list<Coverage> one for each written shape, with its coversBelow, optional and classes; none when not `complete` */
    public function coverage(): array
    {
        if (! $this->complete) {
            return [];
        }

        return array_map(function (string $folder, string $pattern): Coverage {
            // What is written out takes from the patterns that stand for it what it does not say.
            /** @var Options $shape */
            $shape = str_contains($pattern, '*') ? $this->written[$folder] : $this->all[$pattern];

            return new Coverage($folder, $shape['coversBelow'] ?? true, $shape['optional'] ?? false, array_map(strval(...), array_keys($shape['classes'] ?? [])));
        }, array_keys($this->written), array_keys($this->shapes));
    }

    /** @return list<string> */
    public function below(string $namespace): array
    {
        return array_values(array_filter($this->classes, fn (string $class): bool => str_starts_with($class, "$namespace\\")));
    }

    /** @return Options what `classes` asks of one class */
    public function shapeOf(string $namespace, string $class): array
    {
        return Shape::checked("$namespace\\$class", $this->all[$namespace]['classes'][$class] ?? []);
    }

    /** The deepest namespace with a shape that covers the class. */
    public function nearest(string $class): ?string
    {
        return array_find(array_reverse(array_keys($this->all)), fn (string $above): bool => str_starts_with($class, "$above\\"));
    }

    public function directory(string $namespace): string
    {
        return "$this->root/$this->path".str_replace('\\', '/', substr($namespace, strlen($this->namespace)));
    }

    /** The namespace of a directory, or the class of a file. */
    public function namespaceOf(string $path): string
    {
        return $this->namespace.str_replace('/', '\\', (string) preg_replace('/\.php$/', '', substr($path, strlen("$this->root/$this->path"))));
    }

    /**
     * Several patterns may stand for one namespace. The most specific wins, option by option.
     *
     * @return array<string, Options>
     *
     * @throws InvalidArgumentException when only the order says which of two wins
     */
    private function resolve(): array
    {
        $rank = fn (string $pattern): array => [substr_count($pattern, '\\'), ! str_contains($pattern, '*')];
        $patterns = array_keys($this->shapes);
        usort($patterns, fn (string $first, string $second): int => $rank($first) <=> $rank($second));
        $all = [];
        $holders = [];
        $ties = [];

        foreach ($patterns as $pattern) {
            foreach ($this->matching($pattern) as $namespace => $shape) {
                $everywhere = array_filter($shape['except'] ?? [], is_int(...), ARRAY_FILTER_USE_KEY);
                $except = $all[$namespace]['except'] ?? [];

                foreach (array_diff_key($shape, ['except' => true]) as $option => $value) {
                    $except[$option] = [...$everywhere, ...(array) ($shape['except'][$option] ?? [])];
                    $holds = [$value, $except[$option]];
                    [$other, $held] = $holders[$namespace][$option] ?? [null, null];

                    if ($other === null || $rank($other) !== $rank($pattern)) {
                        // What is more specific settles a tie of those above it.
                        unset($ties["$namespace $option"]);
                    } elseif (! PluginSet::agree($held, $holds)) {
                        $ties["$namespace $option"] = "{$this->nameOf($other)} and {$this->nameOf($pattern)} are as specific, and differ for $namespace on $option or its `except`. Give $namespace a shape of its own with $option, or make them agree.";
                    }

                    $holders[$namespace][$option] = [$pattern, $holds];
                }

                $all[$namespace] = Shape::checked($namespace, [...$all[$namespace] ?? [], ...$shape, 'except' => array_filter($except)]);
            }
        }

        $ties === [] || throw new InvalidArgumentException(implode("\n", $ties));

        return $all;
    }

    /** A pattern as it was given, with its `<Name>`s. */
    private function nameOf(string $pattern): string
    {
        return array_combine(array_keys($this->shapes), array_keys($this->written))[$pattern];
    }

    /** @param  Options  $shape */
    private function isExempt(array $shape, string $option, string $class): bool
    {
        return array_any((array) ($shape['except'][$option] ?? []), fn (string $name): bool => $class === $name || str_starts_with($class, "$name\\"));
    }
}
