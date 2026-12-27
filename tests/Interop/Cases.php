<?php

namespace Tests\Interop;

use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\Contribution;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeInvokable;
use Zerotoprod\Ratify\Expectations\BeOfKind;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\BeUsedOnlyBy;
use Zerotoprod\Ratify\Expectations\Extend;
use Zerotoprod\Ratify\Expectations\ExtendNothing;
use Zerotoprod\Ratify\Expectations\HaveAttributes;
use Zerotoprod\Ratify\Expectations\HaveFolderPrefix;
use Zerotoprod\Ratify\Expectations\HaveMethods;
use Zerotoprod\Ratify\Expectations\HaveNoConstructor;
use Zerotoprod\Ratify\Expectations\HaveNoPublicMethodsBesides;
use Zerotoprod\Ratify\Expectations\HaveParameterAttributes;
use Zerotoprod\Ratify\Expectations\HavePrefix;
use Zerotoprod\Ratify\Expectations\HaveReturnType;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\Implement;
use Zerotoprod\Ratify\Expectations\NotBeOfKind;
use Zerotoprod\Ratify\Expectations\NotExtend;
use Zerotoprod\Ratify\Expectations\NotHaveAttributes;
use Zerotoprod\Ratify\Expectations\NotHaveSuffix;
use Zerotoprod\Ratify\Expectations\NotImplement;
use Zerotoprod\Ratify\Expectations\NotUse;
use Zerotoprod\Ratify\Expectations\OrderParametersBy;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\Expectations\UseTraits;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;

/**
 * What holds a tool to what it says that it checks. For each expectation there is a folder, with a file for each kind that it is asked
 * of that breaks it, and one that keeps it. A tool that supports it has to report the first and nothing else.
 */
final class Cases
{
    private const string support = 'Interop\Support';

    /**
     * What a file has is its name and its declaration. Those of `broken` have to be reported, and those of `kept` may not be.
     *
     * @return array<string, array{expect: Expectation, broken: array<string, string>, kept: array<string, string>, on?: string, select?: Selector}> by folder
     */
    public static function all(): array
    {
        $support = '\\'.self::support;

        return [
            'BeFinal' => [
                'expect' => new BeFinal,
                'broken' => ['Open' => 'class Open {}'],
                'kept' => ['Sealed' => 'final class Sealed {}', 'Free' => 'interface Free {}'],
            ],
            'BeReadonly' => [
                'expect' => new BeReadonly,
                'broken' => ['Loose' => 'final class Loose { public function __construct(public int $one) {} }'],
                'kept' => ['Fixed' => 'final readonly class Fixed { public function __construct(public int $one) {} }'],
            ],
            'BeInvokable' => [
                'expect' => new BeInvokable,
                'broken' => ['Mute' => 'class Mute {}', 'MuteTrait' => 'trait MuteTrait {}', 'MuteContract' => 'interface MuteContract {}', 'MuteEnum' => 'enum MuteEnum { case One; }'],
                'kept' => [
                    'Says' => 'class Says { public function __invoke(): int { return 1; } }',
                    'SaysAbove' => "class SaysAbove extends $support\\Able {}",
                    'SaysTrait' => 'trait SaysTrait { public function __invoke(): int { return 1; } }',
                    'SaysContract' => 'interface SaysContract { public function __invoke(): int; }',
                    'SaysEnum' => 'enum SaysEnum { case One; public function __invoke(): int { return 1; } }',
                ],
            ],
            'BeOfKind' => [
                'expect' => new BeOfKind(Kind::Interface_),
                'broken' => ['Plain' => 'class Plain {}', 'PlainTrait' => 'trait PlainTrait {}', 'PlainEnum' => 'enum PlainEnum {}'],
                'kept' => ['Contract' => 'interface Contract {}'],
            ],
            'IsKindBacked' => [
                'expect' => new BeOfKind(Kind::Enum, 'string'),
                'broken' => ['Pure' => 'enum Pure { case One; }', 'Number' => 'enum Number: int { case One = 1; }'],
                'kept' => ['Text' => 'enum Text: string { case One = "one"; }'],
            ],
            'NotBeOfKind' => [
                'expect' => new NotBeOfKind(Kind::Trait_),
                'broken' => ['Shared' => 'trait Shared {}'],
                'kept' => ['Plain' => 'class Plain {}', 'Contract' => 'interface Contract {}', 'Pure' => 'enum Pure {}'],
            ],
            'HavePrefix' => [
                'expect' => new HavePrefix('Part'),
                'broken' => ['One' => 'class One {}', 'OneTrait' => 'trait OneTrait {}', 'OneContract' => 'interface OneContract {}', 'OneEnum' => 'enum OneEnum {}'],
                'kept' => ['PartA' => 'class PartA {}', 'PartB' => 'trait PartB {}', 'PartC' => 'interface PartC {}', 'PartD' => 'enum PartD {}'],
            ],
            'HaveFolderPrefix' => [
                'expect' => new HaveFolderPrefix('Part', below: 'Interop\HaveFolderPrefix'),
                'broken' => ['Other\Lost' => 'class Lost {}', 'PartOne\Other\Deep' => 'class Deep {}'],
                'kept' => ['Top' => 'class Top {}', 'PartOne\Inside' => 'class Inside {}', 'PartOne\PartTwo\Deeper' => 'class Deeper {}'],
            ],
            'HaveSuffix' => [
                'expect' => new HaveSuffix('Part'),
                'broken' => ['One' => 'class One {}', 'OneTrait' => 'trait OneTrait {}', 'OneContract' => 'interface OneContract {}', 'OneEnum' => 'enum OneEnum {}'],
                'kept' => ['APart' => 'class APart {}', 'BPart' => 'trait BPart {}', 'CPart' => 'interface CPart {}', 'DPart' => 'enum DPart {}'],
            ],
            'NotHaveSuffix' => [
                'expect' => new NotHaveSuffix('Part'),
                'broken' => ['APart' => 'class APart {}', 'BPart' => 'trait BPart {}', 'CPart' => 'interface CPart {}', 'DPart' => 'enum DPart {}'],
                'kept' => ['One' => 'class One {}', 'OneTrait' => 'trait OneTrait {}', 'OneContract' => 'interface OneContract {}', 'OneEnum' => 'enum OneEnum {}'],
            ],
            'HaveAttributes' => [
                'expect' => new HaveAttributes(self::support.'\Marker'),
                'broken' => ['Bare' => 'class Bare {}', 'BareTrait' => 'trait BareTrait {}', 'BareContract' => 'interface BareContract {}', 'BareEnum' => 'enum BareEnum {}'],
                'kept' => [
                    'Marked' => "#[$support\\Marker] class Marked {}", 'MarkedTrait' => "#[$support\\Marker] trait MarkedTrait {}",
                    'MarkedContract' => "#[$support\\Marker] interface MarkedContract {}", 'MarkedEnum' => "#[$support\\Marker] enum MarkedEnum {}",
                ],
            ],
            'NotHaveAttributes' => [
                'expect' => new NotHaveAttributes(self::support.'\Marker'),
                'broken' => [
                    'Marked' => "#[$support\\Marker] class Marked {}", 'MarkedTrait' => "#[$support\\Marker] trait MarkedTrait {}",
                    'MarkedContract' => "#[$support\\Marker] interface MarkedContract {}", 'MarkedEnum' => "#[$support\\Marker] enum MarkedEnum {}",
                ],
                'kept' => ['Bare' => 'class Bare {}', 'BareTrait' => 'trait BareTrait {}', 'BareContract' => 'interface BareContract {}', 'BareEnum' => 'enum BareEnum {}'],
            ],
            'Extend' => [
                'expect' => new Extend(self::support.'\Base'),
                'broken' => ['Alone' => 'class Alone {}'],
                'kept' => ['Child' => "class Child extends $support\\Base {}", 'Grandchild' => "class Grandchild extends $support\\Middle {}"],
            ],
            'ExtendNothing' => [
                'expect' => new ExtendNothing,
                'broken' => ['Child' => "class Child extends $support\\Base {}"],
                'kept' => ['Alone' => 'class Alone {}'],
            ],
            'NotExtend' => [
                'expect' => new NotExtend(self::support.'\Base'),
                'broken' => ['Child' => "class Child extends $support\\Base {}", 'Grandchild' => "class Grandchild extends $support\\Middle {}"],
                'kept' => ['Alone' => 'class Alone {}'],
            ],
            'Implement' => [
                'expect' => new Implement(self::support.'\Contract'),
                'broken' => ['Bare' => 'class Bare {}', 'BareEnum' => 'enum BareEnum {}', 'BareContract' => 'interface BareContract {}'],
                'kept' => [
                    'Bound' => "class Bound implements $support\\Contract {}", 'BoundAbove' => "class BoundAbove extends $support\\Bound {}",
                    'BoundEnum' => "enum BoundEnum implements $support\\Contract {}", 'BoundContract' => "interface BoundContract extends $support\\Contract {}",
                ],
            ],
            'MustImplementBoth' => [
                'expect' => new Implement(self::support.'\Contract', self::support.'\CanRun'),
                'broken' => ['One' => "class One implements $support\\Contract {}"],
                'kept' => ['Two' => "class Two implements $support\\CanRun, $support\\Contract { public function run(): void {} }"],
            ],
            'NotImplement' => [
                'expect' => new NotImplement(self::support.'\Contract'),
                'broken' => [
                    'Bound' => "class Bound implements $support\\Contract {}", 'BoundAbove' => "class BoundAbove extends $support\\Bound {}",
                    'BoundEnum' => "enum BoundEnum implements $support\\Contract {}", 'BoundContract' => "interface BoundContract extends $support\\Contract {}",
                ],
                'kept' => ['Bare' => 'class Bare {}', 'BareEnum' => 'enum BareEnum {}', 'BareContract' => 'interface BareContract {}'],
            ],
            'UseTraits' => [
                'expect' => new UseTraits(self::support.'\Helps'),
                'broken' => ['Bare' => 'class Bare {}', 'BareEnum' => 'enum BareEnum {}', 'BareTrait' => 'trait BareTrait {}'],
                'kept' => [
                    'Helped' => "class Helped { use $support\\Helps; }", 'HelpedEnum' => "enum HelpedEnum { use $support\\Helps; }",
                    'HelpedTrait' => "trait HelpedTrait { use $support\\Helps; }",
                ],
            ],
            'HaveMethods' => [
                'expect' => new HaveMethods('run'),
                'broken' => ['Bare' => 'class Bare {}', 'BareTrait' => 'trait BareTrait {}', 'BareContract' => 'interface BareContract {}', 'BareEnum' => 'enum BareEnum {}'],
                'kept' => [
                    'RunsAbove' => "class RunsAbove extends $support\\Able {}", 'RunsByTrait' => "class RunsByTrait { use $support\\Runs; }",
                    'RunsContractAbove' => "interface RunsContractAbove extends $support\\CanRun {}",
                    'Runs' => 'class Runs { public function run(): void {} }', 'RunsTrait' => 'trait RunsTrait { public function run(): void {} }',
                    'RunsContract' => 'interface RunsContract { public function run(): void; }', 'RunsEnum' => 'enum RunsEnum { public function run(): void {} }',
                ],
            ],
            'HaveNoConstructor' => [
                'expect' => new HaveNoConstructor,
                'broken' => [
                    'MadeAbove' => "class MadeAbove extends $support\\Able {}",
                    'Made' => 'class Made { public function __construct() {} }', 'MadeTrait' => 'trait MadeTrait { public function __construct() {} }',
                    'MadeContract' => 'interface MadeContract { public function __construct(); }',
                ],
                'kept' => ['Bare' => 'class Bare {}', 'BareTrait' => 'trait BareTrait {}', 'BareContract' => 'interface BareContract {}'],
            ],
            'HaveNoPublicMethodsBesides' => [
                'expect' => new HaveNoPublicMethodsBesides('run'),
                'broken' => [
                    'MoreAbove' => "class MoreAbove extends $support\\Able {}", 'MoreByTrait' => "class MoreByTrait { use $support\\Stops; }",
                    'More' => 'class More { public function run(): void {} public function stop(): void {} }', 'MoreTrait' => 'trait MoreTrait { public function stop(): void {} }',
                    'MoreContract' => 'interface MoreContract { public function stop(): void; }', 'MoreEnum' => 'enum MoreEnum { public function stop(): void {} }',
                ],
                'kept' => [
                    'Runs' => 'class Runs { public function run(): void {} protected function stop(): void {} }', 'RunsTrait' => 'trait RunsTrait { public function run(): void {} }',
                    'RunsContract' => 'interface RunsContract { public function run(): void; }', 'RunsByTrait' => "class RunsByTrait { use $support\\Runs; }",
                    // PHP gives it cases(), from() and tryFrom().
                    'RunsEnum' => 'enum RunsEnum: string { case One = "one"; public function run(): void {} }',
                ],
            ],
            'HaveParameterAttributes' => [
                'expect' => new HaveParameterAttributes([self::support => self::support.'\Inject']),
                'broken' => [
                    'Asks' => "class Asks { public function __construct($support\\Base \$Base) {} }",
                    'AsksLater' => "class AsksLater { public function run($support\\Base \$Base): void {} }",
                    'AsksTrait' => "trait AsksTrait { public function run($support\\Base \$Base): void {} }",
                    'AsksEnum' => "enum AsksEnum { public function run($support\\Base \$Base): void {} }",
                ],
                'kept' => [
                    'Given' => "class Given { public function __construct(#[$support\\Inject] $support\\Base \$Base, int \$one) {} }",
                    // No container calls it.
                    'Keeps' => "class Keeps { private function run($support\\Base \$Base): void {} }",
                    'GivenTrait' => "trait GivenTrait { public function run(#[$support\\Inject] $support\\Base \$Base): void {} }",
                ],
            ],
            'OrderParametersBy' => [
                'expect' => new OrderParametersBy([self::support.'\First', self::support.'\Second']),
                'broken' => [
                    'Mixed' => "class Mixed { public function run(#[$support\\Second] int \$two, #[$support\\First] int \$one): void {} }",
                    'MixedTrait' => "trait MixedTrait { public function run(#[$support\\Second] int \$two, #[$support\\First] int \$one): void {} }",
                    'MixedEnum' => "enum MixedEnum { public function run(#[$support\\Second] int \$two, #[$support\\First] int \$one): void {} }",
                ],
                'kept' => ['Ordered' => "class Ordered { public function run(#[$support\\First] int \$one, #[$support\\Second] int \$two): void {} }"],
            ],
            'HaveReturnType' => [
                'expect' => new HaveReturnType('int', on: 'run'),
                'broken' => [
                    'Text' => 'class Text { public function run(): string { return ""; } }', 'TextTrait' => 'trait TextTrait { public function run(): string { return ""; } }',
                    'TextContract' => 'interface TextContract { public function run(): string; }', 'TextEnum' => 'enum TextEnum { public function run(): string { return ""; } }',
                    'Untyped' => 'class Untyped { public function run() { return 1; } }',
                    // What is not there returns nothing.
                    'Missing' => 'class Missing {}',
                    // It is asked of what is written.
                    'Inherits' => "class Inherits extends $support\\Gives {}",
                ],
                'kept' => ['Number' => 'class Number { public function __construct() {} public function Run(): int { return 1; } public function name(): string { return ""; } }'],
            ],
            'ReturnsNullable' => [
                'expect' => new HaveReturnType('?'.self::support.'\Base', on: 'run'),
                'broken' => ['Never' => "class Never { public function run(): $support\\Base { return new $support\\Base; } }"],
                // It is the same type, however it is written.
                'kept' => [
                    'Short' => "class Short { public function run(): ?$support\\Base { return null; } }",
                    'Long' => "class Long { public function run(): null|$support\\Base { return null; } }",
                ],
            ],
            'UseOnly' => [
                'expect' => new UseOnly(['Interop\UseOnly', self::support.'\Base']),
                'broken' => [
                    'Reaches' => "class Reaches { public function run(): object { return new $support\\Bound; } }",
                    'ReachesTrait' => "trait ReachesTrait { public function run(): object { return new $support\\Bound; } }",
                    'ReachesContract' => "interface ReachesContract { public function run(): $support\\Bound; }",
                    'ReachesEnum' => "enum ReachesEnum { public function run(): object { return new $support\\Bound; } }",
                ],
                'kept' => ['Stays' => "class Stays extends $support\\Base { public function run(): object { return new \\ArrayObject([strlen('one'), self::class, new Stays]); } }"],
            ],
            'MayUseFunction' => [
                'expect' => new UseOnly('Interop\MayUseFunction'),
                'broken' => ['Calls' => "class Calls { public function run(): int { return $support\\help(); } }"],
                'kept' => ['Counts' => "class Counts { public function run(): int { return strlen('one'); } }"],
            ],
            'NotUse' => [
                'expect' => new NotUse(self::support.'\*ound'),
                'broken' => [
                    'Reaches' => "class Reaches { public function run(): object { return new $support\\Bound; } }",
                    'ReachesTrait' => "trait ReachesTrait { public function run(): object { return new $support\\Bound; } }",
                ],
                'kept' => [
                    'Stays' => "class Stays extends $support\\Base {}",
                    // What is used is what code names.
                    'Documents' => "class Documents { /** @var $support\\Bound */ public mixed \$one = null; /** @param $support\\Bound \$two */ public function run(mixed \$two): void {} }",
                    'Imports' => 'use Interop\Support\Bound; class Imports {}',
                    'Counts' => "class Counts { public function run(): int { return $support\\around; } }",
                ],
            ],
            // Of a file without a class, which only a selector finds.
            'Files' => [
                'expect' => new NotUse(self::support.'\Bound'),
                'select' => new Not(new In('Interop')),
                'broken' => ['makes' => "function makes(): object { return new $support\\Bound; }"],
                'kept' => ['counts' => "use Interop\Support\Bound; function counts(): int { return $support\\help(); }"],
            ],
            'BeUsedOnlyBy' => [
                'expect' => new BeUsedOnlyBy('Interop\BeUsedOnlyBy\Allowed'),
                // Asked of what is in Guarded, and broken by what is not.
                'on' => 'Interop\BeUsedOnlyBy\Guarded',
                'broken' => ['Other\Intruder' => 'class Intruder { public function run(): object { return new \Interop\BeUsedOnlyBy\Guarded\Secret; } }', 'Other\intrudes' => 'function intrudes(): object { return new \Interop\BeUsedOnlyBy\Guarded\Secret; }'],
                'kept' => ['Guarded\Secret' => 'class Secret {}', 'Allowed\Friend' => 'class Friend { public function run(): object { return new \Interop\BeUsedOnlyBy\Guarded\Secret; } }'],
            ],
        ];
    }

    /** @return array<string, string> the files of the project, by path */
    public static function files(): array
    {
        $files = [
            'Interop\Support\Marker' => '#[\Attribute] final class Marker {}',
            'Interop\Support\Inject' => '#[\Attribute] final class Inject {}',
            'Interop\Support\First' => '#[\Attribute] final class First {}',
            'Interop\Support\Second' => '#[\Attribute] final class Second {}',
            'Interop\Support\Contract' => 'interface Contract {}',
            'Interop\Support\Base' => 'class Base {}',
            'Interop\Support\Middle' => 'class Middle extends Base {}',
            'Interop\Support\Bound' => 'class Bound implements Contract {}',
            'Interop\Support\Able' => 'class Able { public function __construct() {} public function __invoke(): int { return 1; } public function run(): void {} public function stop(): void {} }',
            'Interop\Support\Gives' => 'class Gives { public function run(): int { return 1; } }',
            'Interop\Support\Runs' => 'trait Runs { public function run(): void {} }',
            'Interop\Support\Stops' => 'trait Stops { public function stop(): void {} }',
            'Interop\Support\CanRun' => 'interface CanRun { public function run(): void; }',
            'Interop\Support\Helps' => 'trait Helps {}',
            'Interop\Support\help' => 'function help(): int { return 1; }',
            'Interop\Support\limits' => 'const around = 1;',
        ];

        foreach (self::all() as $case => ['broken' => $broken, 'kept' => $kept]) {
            foreach ([...$broken, ...$kept] as $name => $code) {
                $files["Interop\\$case\\$name"] = $code;
            }
        }

        $written = [];

        foreach ($files as $class => $code) {
            $written[self::pathOf($class)] = self::php(substr($class, 0, (int) strrpos($class, '\\')), $code);
        }

        return $written;
    }

    public static function php(string $namespace, string $code): string
    {
        return "<?php\n\nnamespace $namespace;\n\n$code\n";
    }

    /** A file of which it cannot be said what it is asked, as what is above its class is nowhere. A tool has to report it. */
    public const array lost = ['src/Undecided/Lost.php' => "<?php\n\nnamespace Interop\\Undecided;\n\nfinal class Lost extends \\Interop\\Gone\\Base {}\n"];

    /** The rule that depends on that. */
    public static function undecided(Expectation $Expectation): EveryClass
    {
        return new EveryClass(new Implementing('Interop\Gone\Contract'), must: $Expectation, because: 'Undecided.', name: 'undecided', mayMatchNothing: true);
    }

    /**
     * @param  list<string>  $files
     * @return list<string> with the one that is undecided
     */
    public static function withLost(array $files): array
    {
        $files = [...$files, ...array_keys(self::lost)];
        sort($files);

        return $files;
    }

    /**
     * @param  list<class-string<Expectation>>  $supports
     * @return list<string> the files that a tool which supports these has to report, and it may report no other
     */
    public static function broken(array $supports): array
    {
        $broken = [];

        foreach (self::of($supports) as $case => ['broken' => $names]) {
            foreach (array_keys($names) as $name) {
                $broken[] = self::pathOf("Interop\\$case\\$name");
            }
        }

        sort($broken);

        return $broken;
    }

    /**
     * The definition of the project: what the tools support, of the cases.
     *
     * @param  list<Contribution>  $tools
     * @param  list<class-string<Expectation>>  $supports
     * @param  list<Contribution|Exempt>  $more
     */
    public static function ratify(string $root, array $tools, array $supports, array $more = [], bool $fix = true): Ratify
    {
        $shapes = [];

        foreach (self::of($supports) as $case => $one) {
            $shapes[] = isset($one['select']) ? new EveryClass($one['select'], must: $one['expect'], because: "$case.", name: $case, mayAutoFix: $fix) : new ClassesIn($one['on'] ?? "Interop\\$case", must: $one['expect'], because: "$case.", mayAutoFix: $fix);
        }

        return new Ratify($root, [...$tools, ...$shapes, ...$more], ['Interop' => 'src']);
    }

    /**
     * @param  list<class-string<Expectation>>  $supports
     * @return array<string, array{expect: Expectation, broken: array<string, string>, kept: array<string, string>, on?: string, select?: Selector}>
     */
    private static function of(array $supports): array
    {
        return array_filter(self::all(), fn (array $one): bool => in_array($one['expect']::class, $supports, true));
    }

    private static function pathOf(string $class): string
    {
        return 'src/'.str_replace('\\', '/', substr($class, strlen('Interop\\'))).'.php';
    }
}
