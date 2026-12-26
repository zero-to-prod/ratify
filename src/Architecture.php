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

    /** @var list<Rule> given and brought by plugins, sorted by name */
    public array $rules;

    /** @var list<Coverage> given and brought by plugins, sorted by folder */
    public array $coverage;

    /** The subjects of `path`, without what is planted. No file is read until one is asked for. */
    public Subjects $Subjects;

    /**
     * @param  class-string<BackedEnum>  $layers  the folders, by namespace, in which `<Name>` is one segment
     * @param  string  $namespace  what holds the folders, such as `Acme`
     * @param  string  $path  where that namespace is, from the root
     * @param  array<array-key, mixed>  $shapes  as Shapes takes them. Each becomes a Shape, and joins those that the plugins bring
     * @param  list<string>  $planted  paths from the root, of files that break rules on purpose
     * @param  list<Exemption>  $exemptions
     * @param  list<Plugin>  $plugins  the tools and what they read, in any order
     * @param  list<Rule>  $rules  what shapes cannot say
     * @param  list<Coverage>  $coverage
     *
     * @throws InvalidArgumentException when it names a folder, class, path or rule that is not there, when the plugins do not fit
     *                                  together, or when no tool checks what a rule expects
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
        array $rules = [],
        array $coverage = [],
    ) {
        $given = [];

        foreach ($shapes as $folder => $options) {
            is_array($options) || throw new InvalidArgumentException("The shape of $folder is not an array.");
            $given[] = new Shape((string) $folder, $options, isOfDefinition: true);
        }

        $this->PluginSet = new PluginSet([...$plugins, ...$given, ...$rules, ...$coverage]);
        $rules = $this->PluginSet->read(Rule::class);
        usort($rules, fn (Rule $one, Rule $other): int => strcmp($one->name, $other->name));
        $this->rules = $rules;
        $coverage = $this->PluginSet->read(Coverage::class);
        usort($coverage, fn (Coverage $one, Coverage $other): int => strcmp($one->folder, $other->folder));
        $this->coverage = $coverage;
        $this->Shapes = new Shapes($root, $namespace, $path, array_column($this->PluginSet->read(Shape::class), 'options', 'folder'));

        foreach ($layers::cases() as $Layer) {
            $this->paths($Layer) !== [] || throw new InvalidArgumentException("$layers::$Layer->name names $Layer->value, and there is no such folder.");
        }

        foreach ($planted as $place) {
            $this->paths($place) !== [] || throw new InvalidArgumentException("planted names $place, which does not exist.");
        }

        $this->Subjects = new DeferredSubjects($root, $path, array_merge([], ...array_map(
            fn (string $place): array => array_map(fn (string $found): string => substr($found, strlen("$root/")), $this->paths($place)),
            $planted,
        )));
        $this->refuseUnchecked();

        foreach ($exemptions as $Exemption) {
            foreach ($Exemption->rules as $rule) {
                if (str_starts_with($rule, 'rule:')) {
                    $this->refuseUnknown($rule);

                    continue;
                }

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

    /** @return list<Rule> what `shapes` asks and what was given, by name. What an adapter checks */
    public function allRules(): array
    {
        $rules = [...$this->Shapes->rules(), ...$this->rules];
        usort($rules, fn (Rule $one, Rule $other): int => strcmp($one->name, $other->name));

        return $rules;
    }

    /**
     * The `rule:` exemptions. A tool that reads resolution() has them honored, and one that does not has to refuse them.
     *
     * @return array<string, list<string>> paths from the root, by `name` or `name:ShortExpectation`
     */
    public function exemptedRules(): array
    {
        $exempt = [];

        foreach ($this->exemptions as $Exemption) {
            foreach ($Exemption->rules as $rule) {
                if (! str_starts_with($rule, 'rule:')) {
                    continue;
                }

                $rule = substr($rule, strlen('rule:'));

                foreach ($Exemption->in as $place) {
                    foreach ($this->paths($place) as $path) {
                        $exempt[$rule][] = substr($path, strlen("$this->root/"));
                    }
                }
            }
        }

        return array_map(fn (array $paths): array => array_values(array_unique($paths)), $exempt);
    }

    /** What all the rules ask of the subjects, without what is exempt. */
    public function resolution(): Resolution
    {
        return new Resolution($this->allRules(), $this->Subjects->all(), $this->exemptedRules());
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
     * The definition with every reference resolved, and paths from the root, so that two checkouts compare. With rules or
     * coverage it says what each file is asked, and so reads them.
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

        $given = [];

        // Only what is there, so that a definition without them is printed as before.
        if ($this->rules !== []) {
            $given['rules'] = array_column(array_map(fn (Rule $Rule): array => [$Rule->name, $Rule], $this->rules), 1, 0);
        }

        if ($this->coverage !== []) {
            $given['coverage'] = array_column(array_map(fn (Coverage $Coverage): array => [$Coverage->folder, $Coverage], $this->coverage), 1, 0);
        }

        $definition = (array) json_decode(json_encode([
            'version' => self::version, 'layers' => $layers, 'shapes' => $this->Shapes->written,
            'planted' => $this->planted, 'exemptions' => $this->exemptions, 'plugins' => $plugins, 'exclusions' => $exclusions,
            ...$given, ...$given === [] ? [] : ['asked' => $this->resolution()->asked()],
        ], JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        array_walk_recursive($definition, function (mixed &$value): void {
            $value = is_string($value) && str_starts_with($value, "$this->root/") ? substr($value, strlen("$this->root/")) : $value;
        });

        return $definition;
    }

    /** @throws InvalidArgumentException when a rule that was given has the name of one of shapes, or no tool checks it */
    private function refuseUnchecked(): void
    {
        if ($this->rules === []) {
            return;
        }

        $ofShapes = array_flip(array_map(fn (Rule $Rule): string => $Rule->name, $this->Shapes->rules()));
        $adapters = array_filter($this->tools(), fn (Tool $Tool): bool => $Tool instanceof Adapter);

        foreach ($this->rules as $Rule) {
            isset($ofShapes[$Rule->name]) && throw new InvalidArgumentException("$Rule->name is the name of a rule of `shapes`.");

            foreach ($Rule->expect as $Expectation) {
                array_any($adapters, fn (Adapter $Adapter): bool => $Adapter->supports($Rule, $Expectation))
                    || throw new InvalidArgumentException("No tool checks that $Rule->name expects ".$Expectation::class.'.');
            }
        }
    }

    /**
     * @param  string  $id  `rule:<name>`, or `rule:<name>:<ShortExpectation>`
     *
     * @throws InvalidArgumentException when there is no such rule, or it does not expect that
     */
    private function refuseUnknown(string $id): void
    {
        $known = [];

        foreach ($this->allRules() as $Rule) {
            $known["rule:$Rule->name"] = true;

            foreach ($Rule->expect as $Expectation) {
                $known["rule:$Rule->name:".substr((string) strrchr('\\'.$Expectation::class, '\\'), 1)] = true;
            }
        }

        isset($known[$id]) || throw new InvalidArgumentException("exemptions names $id, which is not a rule of the definition, or not one of its expectations.");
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
