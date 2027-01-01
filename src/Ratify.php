<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use InvalidArgumentException;
use JsonSerializable;
use LogicException;

/**
 * What ratify.php returns: one definition for every tool. It names no tool, and nothing of this project. Making one reads
 * none of the project's files. What depends on them is in problems().
 */
final readonly class Ratify implements JsonSerializable
{
    public Source $Source;

    /** @var list<string> paths from the root, or namespaces, of files that break rules on purpose */
    public array $skipping;

    /** What `namespaces` declares, without what is skipped. No file is read until one is asked for. */
    public Subjects $Subjects;

    private Contributions $Contributions;

    private Types $types;

    /** @var list<Exempt> */
    private array $exemptions;

    /** @var list<CodeLivesIn> */
    private array $covers;

    private Rows $Rows;

    private DeferredSubjects $Deferred;

    private ParsedFileCache $Parsed;

    private UseIndexes $UseIndexes;

    /** @var list<Contribution|Preset|Replace|Omit|CodeLivesIn|Exempt> what it was given, which load() merges when given several files */
    private array $define;

    /**
     * @param  list<Contribution|Preset|Replace|Omit|CodeLivesIn|Exempt>  $define  in any order
     * @param  array<string, string>|null  $namespaces  folder from the root, by namespace. null: `autoload.psr-4` of composer.json
     * @param  list<BackedEnum|string>  $skipping  paths from the root, or namespaces, of files that break rules on purpose
     *
     * @throws InvalidDefinition with all the mistakes that it shows by itself
     */
    public function __construct(public string $root, array $define, ?array $namespaces = null, array $skipping = [])
    {
        $this->Source = new Source($root, $namespaces ?? self::autoloaded($root));
        $this->skipping = Name::all($skipping);
        $this->define = $define;
        $exemptions = [];
        $covers = [];
        $others = [];

        foreach ($define as $One) {
            if ($One instanceof Exempt) {
                $exemptions[] = $One;
            } elseif ($One instanceof CodeLivesIn) {
                $covers[] = $One;
            } else {
                $others[] = $One;
            }
        }

        $this->exemptions = $exemptions;
        $this->covers = $covers;
        $this->Contributions = new Contributions($others);
        $contributions = array_map(fn (Given $Given): Contribution => $Given->Contribution, $this->Contributions->given);
        usort($contributions, fn (Contribution $one, Contribution $other): int => [$one::class, $one->key()] <=> [$other::class, $other->key()]);
        $this->types = new Types($contributions, $this->Contributions->given);

        $Validation = new Validation($this, $this->Contributions->given);
        $Validation->source($this->skipping);
        $Validation->tools();
        $Validation->shapes();
        $Validation->rules();
        $Validation->selectors();
        $Validation->wildcards($this->skipping, $exemptions);
        $Validation->names();
        $Validation->covers($covers);
        $Validation->exemptions($exemptions);
        $mistakes = array_values(array_unique([...$this->Contributions->mistakes, ...$Validation->mistakes]));
        $mistakes === [] || throw new InvalidDefinition($mistakes);

        $places = array_map(fn (string $name): Place => new Place($name, $this->Source), $this->skipping);
        $this->Parsed = new ParsedFileCache(Store: ParsedFileStore::for($this->root));
        $this->UseIndexes = new UseIndexes($this->root, $this->Source, $this->Parsed);
        $this->Subjects = $this->Deferred = new DeferredSubjects($this->Source, fn (): array => array_merge([], ...array_map(
            fn (Place $Place): array => array_map(strval(...), array_keys($Place->found())),
            $places,
        )), $this->Parsed);
        $this->Rows = new Rows($this, $Validation->held, $covers, $exemptions, $places);
    }

    /**
     * The definition that a file returns. Given several, each must be a whole definition of its own, and they are merged into one:
     * what they say the same is one, and what they say differently is refused.
     *
     * @param  string|list<string>  $file
     *
     * @throws InvalidArgumentException when a file does not return one, no file is given, or the files are not for one root
     * @throws InvalidDefinition when what the files say together is wrong
     */
    public static function load(string|array $file): self
    {
        $Ratifies = [];

        foreach (is_array($file) ? $file : [$file] as $path) {
            $Ratifies[] = self::returnedBy($path);
        }

        return match (count($Ratifies)) {
            0 => throw new InvalidArgumentException('No file is given to load.'),
            1 => $Ratifies[0],
            default => self::merged($Ratifies),
        };
    }

    /** @throws InvalidArgumentException when the file does not return one */
    private static function returnedBy(string $file): self
    {
        $Ratify = require $file;

        return $Ratify instanceof self ? $Ratify : throw new InvalidArgumentException("$file does not return a Ratify.");
    }

    /**
     * One definition from the definitions of several files for the same root. Their namespaces and skipping are all kept, and what
     * they give the same is given once.
     *
     * @param  non-empty-list<self>  $Ratifies
     *
     * @throws InvalidArgumentException when they are not for one root, or a namespace is in two folders
     * @throws InvalidDefinition when what they say together is wrong
     */
    private static function merged(array $Ratifies): self
    {
        $root = $Ratifies[0]->root;
        $where = realpath($root) ?: $root;
        $namespaces = [];
        $skipping = [];
        $define = [];

        foreach ($Ratifies as $Ratify) {
            (realpath($Ratify->root) ?: $Ratify->root) === $where
                || throw new InvalidArgumentException("The files are for two roots: $root and $Ratify->root.");

            foreach ($Ratify->Source->roots as $namespace => $path) {
                isset($namespaces[$namespace]) && $namespaces[$namespace] !== $path
                    && throw new InvalidArgumentException("The files put $namespace in {$namespaces[$namespace]} and in $path.");

                $namespaces[$namespace] = $path;
            }

            array_push($skipping, ...$Ratify->skipping);

            foreach ($Ratify->define as $One) {
                array_any($define, fn (mixed $Other): bool => Values::agree($Other, $One)) || $define[] = $One;
            }
        }

        return new self($root, $define, $namespaces, array_values(array_unique($skipping)));
    }

    /**
     * Whether a value of UseOnly, NotUse or BeUsedOnlyBy means a class or function: it is named, or is below what is named. The
     * name may have a `<Name>` or a `*`. So that every tool takes the same value for the same thing.
     */
    public static function nameMatches(string $name, string $symbol): bool
    {
        return Place::names(ltrim($name, '\\'), ltrim($symbol, '\\'));
    }

    /**
     * Where a namespace, class or path is. A class that shares a file with others, and is not the one that the file is named
     * for, has none.
     *
     * @return list<string> the files and folders, from the root, as they are spelled. None when it is not there
     */
    public function pathsOf(BackedEnum|string $name): array
    {
        return array_map(strval(...), array_keys(new Place(Name::of($name), $this->Source)->found()));
    }

    /**
     * Every name and language expression that the files of a scope use, from one parse of each. Files already parsed for
     * the subjects are not parsed again.
     *
     * @param  list<string>|null  $paths  more files or folders, from the root or absolute. null: the configured `namespaces` alone
     *
     * @throws UnreadableFile when one of the paths is not there
     */
    public function useIndex(?array $paths = null): UseIndex
    {
        return $this->UseIndexes->get($paths);
    }

    /** @return list<string> the files and folders of `skipping`, for a tool that has to be told what to leave out */
    public function skippedPaths(): array
    {
        return array_merge([], ...array_map($this->pathsOf(...), $this->skipping));
    }

    /**
     * The one tool of a class, for the file that configures it.
     *
     * @template T of Tool
     *
     * @param  class-string<T>  $class
     * @param  string|null  $named  its key(), for when there are several
     * @return T
     *
     * @throws InvalidArgumentException when there is none, or there are several
     */
    public function tool(string $class, ?string $named = null): Tool
    {
        $tools = array_values(array_filter($this->all($class), fn (Tool $Tool): bool => $named === null || $Tool->key() === $named));

        return match (count($tools)) {
            1 => $tools[0],
            0 => throw new InvalidArgumentException(($named === null ? $class : "$class $named").' is not one of the tools.'),
            default => throw new InvalidArgumentException("There are several of $class: ".implode(', ', array_map(fn (Tool $Tool): string => $Tool->key(), $tools)).'. Say which is meant with `named`.'),
        };
    }

    /**
     * What was given of a type, which may be an interface.
     *
     * @template T of object
     *
     * @param  class-string<T>  $type
     * @return list<T>
     */
    public function all(string $type): array
    {
        return $this->types->all($type);
    }

    /**
     * What the definition itself gives of a type, and not a preset.
     *
     * @internal
     *
     * @template T of Contribution
     *
     * @param  class-string<T>  $type
     * @return list<T>
     */
    public function own(string $type): array
    {
        return $this->types->own($type);
    }

    /**
     * What the tool has to check in the whole project, without what is exempt.
     *
     * @throws InvalidArgumentException when the tool is not in the definition
     */
    public function allChecksFor(Checker $Checker): Checks
    {
        $Rows = $this->rows($Checker);

        return $Rows->askedBy($Checker, $Rows->all());
    }

    /**
     * The rule names the definition gives that this tool can check. No project file is read. The classes of a ClassesIn come
     * first, as they are held, and then EveryClass rules by name.
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException when the tool is not in the definition
     */
    public function rulesFor(Checker $Checker): array
    {
        return $this->rows($Checker)->rulesFor($Checker);
    }

    /**
     * What the tool has to check of one rule, without reading the rest of the project when the rule can be limited to a folder.
     * A ClassesIn rule reads only the namespace prefix of its folder. An EveryClass rule reads all configured roots.
     *
     * @throws InvalidArgumentException when the tool is not in the definition, or the rule is not one that it can check
     */
    public function checksForRule(Checker $Checker, string $rule): Checks
    {
        return $this->rows($Checker)->checksForRule($Checker, $rule);
    }

    /**
     * The subjects of some files or folders, for a rule that need not read the whole project. No file is read until one is
     * asked for. null: the configured `namespaces` alone.
     *
     * @internal
     *
     * @param  list<string>|null  $paths  files or folders, from the root
     */
    public function subjectsInPaths(?array $paths): Subjects
    {
        return $this->Deferred->scoped($paths);
    }

    /**
     * What a file declares, for checksFor() and fixesFor(), with all that is above it, as allChecksFor() has it. A file that declares nothing is one
     * too. For what is above, it reads the project.
     *
     * @param  string  $path  from the root, or absolute
     * @param  string|null  $code  as an editor has it. null: that of the file
     * @return list<Subject> none when the path is in none of `namespaces`, or is skipped, as nothing is asked there
     *
     * @throws UnreadableFile
     */
    public function subjectsIn(string $path, ?string $code = null): array
    {
        $from = $this->fromRoot($path);

        if (! $this->rows()->isAskable($from)) {
            return [];
        }

        $file = Place::isAbsolute($path) ? $path : "$this->root/$path";
        $code ??= is_file($file) ? (string) file_get_contents($file) : throw new UnreadableFile($file);

        return $this->Deferred->in($from, $code);
    }

    /**
     * The same for one subject, which the tool has made of what it has parsed. It reads no file.
     *
     * @throws IncompleteSubject when it does not say what a rule depends on
     * @throws InvalidArgumentException when the tool is not in the definition, or the class is in `namespaces` and its path is not in the root
     */
    public function checksFor(Checker $Checker, Subject $on): Checks
    {
        $Rows = $this->rows($Checker);

        return $Rows->askedBy($Checker, $Rows->of($this->placed($on)));
    }

    /**
     * What is asked of what each file declares, for the command to list.
     *
     * @internal
     *
     * @return array<string, list<array{class: string|null, line: int|null, checks: list<array{must: string, rule: string, tools: list<string>}>, undecided: list<array{rule: string, message: string, tools: list<string>}>}>>
     */
    public function askedByFile(): array
    {
        return $this->rows()->byFile();
    }

    /**
     * What a tool may change one subject to: what is decided, not exempt, and has `mayAutoFix`. It reads no file. That the tool leaves
     * something is not a pass, as only a Checker says that.
     *
     * @return list<Requirement>
     *
     * @throws IncompleteSubject when it does not say what a rule depends on
     */
    public function fixesFor(Fixer $Fixer, Subject $on): array
    {
        $Rows = $this->rows($Fixer);

        return $Rows->fixedBy($Fixer, $Rows->of($this->placed($on)));
    }

    /**
     * Another one whenever the definition is, also when what changed is an enum or a preset that it uses. A tool that keeps
     * its results has to make them depend on this, or it reports what an earlier definition asked. It reads no file.
     */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this->printed(withChecks: false), JSON_THROW_ON_ERROR));
    }

    /** @return list<DisabledRule> the rules of the tool itself that are off, one for each rule and place */
    public function disabledRulesFor(OwnsRules $Tool): array
    {
        $off = [];

        foreach ($this->exemptions as $Exempt) {
            foreach ($Exempt->from as $from) {
                if (! $Tool->owns($from, $this)) {
                    continue;
                }

                foreach ($Exempt->subjects as $subject) {
                    foreach (new Place($subject, $this->Source)->found() as $path => $class) {
                        $off["$from $path"] ??= new DisabledRule($from, $path, $class, $Exempt->because, $Exempt->mayChangeNothing);
                    }
                }
            }
        }

        return array_values($off);
    }

    /** @return list<Problem> what is wrong with the definition, and takes a look at the project to find. Report them in one place, and not in each tool */
    public function problems(): array
    {
        return $this->rows()->problems();
    }

    /**
     * What the tools want written, by path from the root.
     *
     * @return array<string, string>
     *
     * @throws InvalidDefinition when two want to write one file, and differ, or one is not in the root
     */
    public function files(): array
    {
        $files = [];
        $by = [];
        $mistakes = [];

        foreach ($this->all(Tool::class) as $Tool) {
            foreach ($Tool instanceof WritesFiles ? $Tool->files($this) : [] as $path => $contents) {
                if ($path === '' || Place::isAbsolute($path) || str_contains('/'.str_replace('\\', '/', $path).'/', '/../')) {
                    $mistakes[] = "{$Tool->key()} writes \"$path\", which is not in the root.";
                }

                if (isset($files[$path]) && $files[$path] !== $contents) {
                    $mistakes[] = "$by[$path] and {$Tool->key()} both write $path, and differ.";
                }

                $files[$path] = $contents;
                $by[$path] = $Tool->key();
            }
        }

        return $mistakes === [] ? $files : throw new InvalidDefinition($mistakes);
    }

    /**
     * The definition, what it asks of each class, and what is wrong with it.
     *
     * @internal
     *
     * @param  bool  $withChecks  false: null for all that has to read the project
     * @return array<string, mixed>
     */
    public function printed(bool $withChecks = true): array
    {
        return new Printed($this, $this->Contributions, $this->rows(), $this->exemptions, $this->covers, $this->skipping)->all($withChecks);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->printed();
    }

    /**
     * @param  Tool|null  $Tool  the one that asks
     *
     * @throws InvalidArgumentException when it is not in the definition, as nothing would then say that it checks nothing
     */
    private function rows(?Tool $Tool = null): Rows
    {
        // @phpstan-ignore isset.initializedProperty (a tool may be asking while this is being made)
        isset($this->Rows) || throw new LogicException(Rows::early);
        $Tool === null || array_any($this->all(Tool::class), fn (Tool $One): bool => $One === $Tool || Values::agree($One, $Tool))
            || throw new InvalidArgumentException(Given::classOf($Tool)." {$Tool->key()} is not one of the tools. Give it to the definition, and find it with tool().");

        return $this->Rows;
    }

    private function placed(Subject $Subject): Subject
    {
        $path = $this->fromRoot($Subject->path);
        // It would be asked nothing, which is no answer for a class that the definition is about.
        (Place::isAbsolute($path) || str_starts_with($path, '../')) && $Subject->class !== null && $this->Source->rootOf($Subject->class) !== null
            && throw new InvalidArgumentException("$Subject->class is in $Subject->path, which is not in $this->root.");

        return $path === $Subject->path ? $Subject : $Subject->at($path);
    }

    /** A path that is in the root, from there. Another stays as it is. */
    private function fromRoot(string $path): string
    {
        return FilePath::fromRoot($path, $this->root);
    }

    /** @return array<string, string> */
    private static function autoloaded(string $root): array
    {
        $file = "$root/composer.json";
        $composer = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $autoload = is_array($composer) ? $composer['autoload'] ?? null : null;
        $maps = is_array($autoload) ? $autoload['psr-4'] ?? null : null;
        $source = [];

        foreach (is_array($maps) ? $maps : [] as $namespace => $path) {
            // One namespace in several folders is for the definition to choose from.
            if (is_string($path) && $namespace !== '') {
                $source[(string) $namespace] = $path;
            }
        }

        return $source;
    }
}
