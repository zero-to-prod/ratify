<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use InvalidArgumentException;
use JsonSerializable;

/** What architecture.php returns: one definition for every tool. It names no tool, and nothing of this project. */
final readonly class Architecture implements JsonSerializable
{
    /** Raise it when the JSON changes in a way that cannot be compared with what was printed before. */
    private const int version = 1;

    public Shapes $Shapes;

    public PluginSet $PluginSet;

    /**
     * @param  class-string<BackedEnum>  $layers  the folders, by namespace, in which `<Name>` is one segment
     * @param  string  $namespace  what holds the folders, such as `Acme`
     * @param  string  $path  where that namespace is, from the root
     * @param  array<array-key, mixed>  $shapes  as Shapes takes them. Each becomes a Shape, and joins those that the plugins bring
     * @param  list<string>  $planted  paths from the root, of files that break rules on purpose
     * @param  list<Exemption>  $exemptions
     * @param  list<Plugin>  $plugins  the tools and what they read, in any order
     *
     * @throws InvalidArgumentException when it names a folder, class, path or rule that is not there, or the plugins do not fit together
     */
    public function __construct(
        public string $root,
        public string $layers,
        string $namespace,
        string $path,
        array $shapes = [],
        public array $planted = [],
        public array $exemptions = [],
        array $plugins = [],
    ) {
        $given = [];

        foreach ($shapes as $folder => $options) {
            is_array($options) || throw new InvalidArgumentException("The shape of $folder is not an array.");
            $given[] = new Shape((string) $folder, $options, isOfDefinition: true);
        }

        $this->PluginSet = new PluginSet([...$plugins, ...$given]);
        $this->Shapes = new Shapes($root, $namespace, $path, array_column($this->PluginSet->read(Shape::class), 'options', 'folder'));

        foreach ($layers::cases() as $Layer) {
            $this->paths($Layer) !== [] || throw new InvalidArgumentException("$layers::$Layer->name names $Layer->value, and there is no such folder.");
        }

        foreach ($planted as $place) {
            $this->paths($place) !== [] || throw new InvalidArgumentException("planted names $place, which does not exist.");
        }

        foreach ($exemptions as $Exemption) {
            foreach ($Exemption->rules as $rule) {
                array_any($this->tools(), fn (Tool $Tool): bool => $Tool instanceof OwnsRules && $Tool->owns($rule, $this))
                    || throw new InvalidArgumentException("exemptions names $rule, which is a rule of none of the tools: ".implode(', ', array_map(fn (Tool $Tool): string => $Tool->key(), $this->tools())).'.');
            }

            foreach ($Exemption->in as $place) {
                $this->paths($place) !== [] || throw new InvalidArgumentException('exemptions names '.self::nameOf($place).', which does not exist.');
            }
        }
    }

    /** @throws InvalidArgumentException when the file does not return one */
    public static function load(string $file): self
    {
        $Architecture = require $file;

        return $Architecture instanceof self ? $Architecture : throw new InvalidArgumentException("$file does not return an Architecture.");
    }

    /**
     * One of the tools, for the file that configures it.
     *
     * @template T of Tool
     *
     * @param  class-string<T>  $class
     * @return T
     *
     * @throws InvalidArgumentException when it is not one of them
     */
    public function plugin(string $class): Tool
    {
        return $this->PluginSet->read($class)[0] ?? throw new InvalidArgumentException("$class is not one of the plugins.");
    }

    /**
     * Where a folder, class or path is on disk, with `*` for each `<Name>`. What is not there has none.
     *
     * @return list<string>
     */
    public function patterns(BackedEnum|string $place): array
    {
        $name = self::nameOf($place);

        if ($name !== $this->Shapes->namespace && ! str_starts_with($name, "{$this->Shapes->namespace}\\")) {
            return (glob("$this->root/$name") ?: []) === [] ? [] : ["$this->root/$name"];
        }

        $path = $this->Shapes->directory((string) preg_replace('/<\w+>/', '*', $name));

        // A class may have the name of a folder.
        return [...(glob($path, GLOB_ONLYDIR) ?: []) === [] ? [] : [$path], ...(glob("$path.php") ?: []) === [] ? [] : ["$path.php"]];
    }

    /** @return list<string> the folders and files that patterns() finds */
    public function paths(BackedEnum|string $place): array
    {
        return array_merge([], ...array_map(fn (string $pattern): array => glob($pattern) ?: [], $this->patterns($place)));
    }

    /**
     * The rules of the tool that are off, and the paths they are off in.
     *
     * @return array<string, list<string>>
     */
    public function exempt(OwnsRules $OwnsRules): array
    {
        $exempt = [];

        foreach ($this->exemptions as $Exemption) {
            foreach (array_filter($Exemption->rules, fn (string $rule): bool => $OwnsRules->owns($rule, $this)) as $rule) {
                $exempt[$rule] = array_values(array_unique([...$exempt[$rule] ?? [], ...array_merge([], ...array_map($this->paths(...), $Exemption->in))]));
            }
        }

        return $exempt;
    }

    /** @return array<string, string> what the tools write, by path from the root */
    public function files(): array
    {
        return array_merge([], ...array_map(fn (Tool $Tool): array => $Tool instanceof WritesFiles ? $Tool->files($this) : [], $this->tools()));
    }

    /** @return list<string> the options that shapes use and no tool checks, which do nothing */
    public function unchecked(): array
    {
        $used = [];

        foreach ($this->Shapes->shapes as $shape) {
            array_push($used, ...array_keys($shape), ...array_merge([], ...array_map(array_keys(...), array_values($shape['classes'] ?? []))));
        }

        $checked = array_map(fn (Tool $Tool): array => $Tool instanceof EnforcesShapes ? $Tool->checks() : [], $this->tools());

        return array_values(array_diff(array_unique($used), Shapes::modifiers, ...$checked));
    }

    /**
     * The definition with every reference resolved, and paths from the root, so that two checkouts compare.
     *
     * @return array<array-key, mixed>
     */
    public function jsonSerialize(): array
    {
        $layers = [];
        $plugins = [];
        $exclusions = [];

        foreach ($this->layers::cases() as $Layer) {
            $layers[$Layer->name] = ['namespace' => $Layer->value, 'path' => $this->Shapes->directory((string) $Layer->value)];
        }

        foreach ($this->tools() as $Tool) {
            $plugins[$Tool->key()] = $Tool->settings($this);
            $exclusions[$Tool->key()] = $Tool->exclusions();
        }

        $definition = json_decode(json_encode([
            'version' => self::version, 'layers' => $layers, 'shapes' => $this->Shapes->written,
            'planted' => $this->planted, 'exemptions' => $this->exemptions, 'plugins' => $plugins, 'exclusions' => $exclusions,
        ], JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        assert(is_array($definition));

        array_walk_recursive($definition, function (mixed &$value): void {
            $value = is_string($value) && str_starts_with($value, "$this->root/") ? substr($value, strlen("$this->root/")) : $value;
        });

        return $definition;
    }

    /** @return list<Tool> */
    private function tools(): array
    {
        return $this->PluginSet->read(Tool::class);
    }

    private static function nameOf(BackedEnum|string $place): string
    {
        return $place instanceof BackedEnum ? (string) $place->value : $place;
    }
}
