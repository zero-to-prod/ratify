<?php

namespace Tests\Interop;

use Zerotoprod\Ratify\Contribution;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\HasAttributes;
use Zerotoprod\Ratify\Expectations\HasMethods;
use Zerotoprod\Ratify\Expectations\HasNoConstructor;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsInvokable;
use Zerotoprod\Ratify\Expectations\IsKind;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Expectations\LacksAttributes;
use Zerotoprod\Ratify\Expectations\LacksSuffix;
use Zerotoprod\Ratify\Expectations\MayNotBeKind;
use Zerotoprod\Ratify\Expectations\MayNotExtend;
use Zerotoprod\Ratify\Expectations\MayNotImplement;
use Zerotoprod\Ratify\Expectations\MayNotUse;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Expectations\MustExtend;
use Zerotoprod\Ratify\Expectations\MustImplement;
use Zerotoprod\Ratify\Expectations\NoPublicMethodsBesides;
use Zerotoprod\Ratify\Expectations\ParametersInjected;
use Zerotoprod\Ratify\Expectations\ParametersOrdered;
use Zerotoprod\Ratify\Expectations\Returns;
use Zerotoprod\Ratify\Expectations\UsedOnlyBy;
use Zerotoprod\Ratify\Expectations\UsesTraits;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Shape;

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
            'IsFinal' => [
                'expect' => new IsFinal,
                'broken' => ['Open' => 'class Open {}'],
                'kept' => ['Sealed' => 'final class Sealed {}', 'Free' => 'interface Free {}'],
            ],
            'IsReadonly' => [
                'expect' => new IsReadonly,
                'broken' => ['Loose' => 'final class Loose { public function __construct(public int $one) {} }'],
                'kept' => ['Fixed' => 'final readonly class Fixed { public function __construct(public int $one) {} }'],
            ],
            'IsInvokable' => [
                'expect' => new IsInvokable,
                'broken' => ['Mute' => 'class Mute {}', 'MuteTrait' => 'trait MuteTrait {}', 'MuteContract' => 'interface MuteContract {}', 'MuteEnum' => 'enum MuteEnum { case One; }'],
                'kept' => [
                    'Says' => 'class Says { public function __invoke(): int { return 1; } }',
                    'SaysAbove' => "class SaysAbove extends $support\\Able {}",
                    'SaysTrait' => 'trait SaysTrait { public function __invoke(): int { return 1; } }',
                    'SaysContract' => 'interface SaysContract { public function __invoke(): int; }',
                    'SaysEnum' => 'enum SaysEnum { case One; public function __invoke(): int { return 1; } }',
                ],
            ],
            'IsKind' => [
                'expect' => new IsKind(Kind::Interface_),
                'broken' => ['Plain' => 'class Plain {}', 'PlainTrait' => 'trait PlainTrait {}', 'PlainEnum' => 'enum PlainEnum {}'],
                'kept' => ['Contract' => 'interface Contract {}'],
            ],
            'IsKindBacked' => [
                'expect' => new IsKind(Kind::Enum, 'string'),
                'broken' => ['Pure' => 'enum Pure { case One; }', 'Number' => 'enum Number: int { case One = 1; }'],
                'kept' => ['Text' => 'enum Text: string { case One = "one"; }'],
            ],
            'MayNotBeKind' => [
                'expect' => new MayNotBeKind(Kind::Trait_),
                'broken' => ['Shared' => 'trait Shared {}'],
                'kept' => ['Plain' => 'class Plain {}', 'Contract' => 'interface Contract {}', 'Pure' => 'enum Pure {}'],
            ],
            'HasSuffix' => [
                'expect' => new HasSuffix('Part'),
                'broken' => ['One' => 'class One {}', 'OneTrait' => 'trait OneTrait {}', 'OneContract' => 'interface OneContract {}', 'OneEnum' => 'enum OneEnum {}'],
                'kept' => ['APart' => 'class APart {}', 'BPart' => 'trait BPart {}', 'CPart' => 'interface CPart {}', 'DPart' => 'enum DPart {}'],
            ],
            'LacksSuffix' => [
                'expect' => new LacksSuffix('Part'),
                'broken' => ['APart' => 'class APart {}', 'BPart' => 'trait BPart {}', 'CPart' => 'interface CPart {}', 'DPart' => 'enum DPart {}'],
                'kept' => ['One' => 'class One {}', 'OneTrait' => 'trait OneTrait {}', 'OneContract' => 'interface OneContract {}', 'OneEnum' => 'enum OneEnum {}'],
            ],
            'HasAttributes' => [
                'expect' => new HasAttributes(self::support.'\Marker'),
                'broken' => ['Bare' => 'class Bare {}', 'BareTrait' => 'trait BareTrait {}', 'BareContract' => 'interface BareContract {}', 'BareEnum' => 'enum BareEnum {}'],
                'kept' => [
                    'Marked' => "#[$support\\Marker] class Marked {}", 'MarkedTrait' => "#[$support\\Marker] trait MarkedTrait {}",
                    'MarkedContract' => "#[$support\\Marker] interface MarkedContract {}", 'MarkedEnum' => "#[$support\\Marker] enum MarkedEnum {}",
                ],
            ],
            'LacksAttributes' => [
                'expect' => new LacksAttributes(self::support.'\Marker'),
                'broken' => [
                    'Marked' => "#[$support\\Marker] class Marked {}", 'MarkedTrait' => "#[$support\\Marker] trait MarkedTrait {}",
                    'MarkedContract' => "#[$support\\Marker] interface MarkedContract {}", 'MarkedEnum' => "#[$support\\Marker] enum MarkedEnum {}",
                ],
                'kept' => ['Bare' => 'class Bare {}', 'BareTrait' => 'trait BareTrait {}', 'BareContract' => 'interface BareContract {}', 'BareEnum' => 'enum BareEnum {}'],
            ],
            'MustExtend' => [
                'expect' => new MustExtend(self::support.'\Base'),
                'broken' => ['Alone' => 'class Alone {}'],
                'kept' => ['Child' => "class Child extends $support\\Base {}", 'Grandchild' => "class Grandchild extends $support\\Middle {}"],
            ],
            'ExtendsNothing' => [
                'expect' => new MustExtend(null),
                'broken' => ['Child' => "class Child extends $support\\Base {}"],
                'kept' => ['Alone' => 'class Alone {}'],
            ],
            'MayNotExtend' => [
                'expect' => new MayNotExtend(self::support.'\Base'),
                'broken' => ['Child' => "class Child extends $support\\Base {}", 'Grandchild' => "class Grandchild extends $support\\Middle {}"],
                'kept' => ['Alone' => 'class Alone {}'],
            ],
            'MustImplement' => [
                'expect' => new MustImplement(self::support.'\Contract'),
                'broken' => ['Bare' => 'class Bare {}', 'BareEnum' => 'enum BareEnum {}', 'BareContract' => 'interface BareContract {}'],
                'kept' => [
                    'Bound' => "class Bound implements $support\\Contract {}", 'BoundAbove' => "class BoundAbove extends $support\\Bound {}",
                    'BoundEnum' => "enum BoundEnum implements $support\\Contract {}", 'BoundContract' => "interface BoundContract extends $support\\Contract {}",
                ],
            ],
            'MustImplementBoth' => [
                'expect' => new MustImplement(self::support.'\Contract', self::support.'\CanRun'),
                'broken' => ['One' => "class One implements $support\\Contract {}"],
                'kept' => ['Two' => "class Two implements $support\\CanRun, $support\\Contract { public function run(): void {} }"],
            ],
            'MayNotImplement' => [
                'expect' => new MayNotImplement(self::support.'\Contract'),
                'broken' => [
                    'Bound' => "class Bound implements $support\\Contract {}", 'BoundAbove' => "class BoundAbove extends $support\\Bound {}",
                    'BoundEnum' => "enum BoundEnum implements $support\\Contract {}", 'BoundContract' => "interface BoundContract extends $support\\Contract {}",
                ],
                'kept' => ['Bare' => 'class Bare {}', 'BareEnum' => 'enum BareEnum {}', 'BareContract' => 'interface BareContract {}'],
            ],
            'UsesTraits' => [
                'expect' => new UsesTraits(self::support.'\Helps'),
                'broken' => ['Bare' => 'class Bare {}', 'BareEnum' => 'enum BareEnum {}', 'BareTrait' => 'trait BareTrait {}'],
                'kept' => [
                    'Helped' => "class Helped { use $support\\Helps; }", 'HelpedEnum' => "enum HelpedEnum { use $support\\Helps; }",
                    'HelpedTrait' => "trait HelpedTrait { use $support\\Helps; }",
                ],
            ],
            'HasMethods' => [
                'expect' => new HasMethods('run'),
                'broken' => ['Bare' => 'class Bare {}', 'BareTrait' => 'trait BareTrait {}', 'BareContract' => 'interface BareContract {}', 'BareEnum' => 'enum BareEnum {}'],
                'kept' => [
                    'RunsAbove' => "class RunsAbove extends $support\\Able {}", 'RunsByTrait' => "class RunsByTrait { use $support\\Runs; }",
                    'RunsContractAbove' => "interface RunsContractAbove extends $support\\CanRun {}",
                    'Runs' => 'class Runs { public function run(): void {} }', 'RunsTrait' => 'trait RunsTrait { public function run(): void {} }',
                    'RunsContract' => 'interface RunsContract { public function run(): void; }', 'RunsEnum' => 'enum RunsEnum { public function run(): void {} }',
                ],
            ],
            'HasNoConstructor' => [
                'expect' => new HasNoConstructor,
                'broken' => [
                    'MadeAbove' => "class MadeAbove extends $support\\Able {}",
                    'Made' => 'class Made { public function __construct() {} }', 'MadeTrait' => 'trait MadeTrait { public function __construct() {} }',
                    'MadeContract' => 'interface MadeContract { public function __construct(); }',
                ],
                'kept' => ['Bare' => 'class Bare {}', 'BareTrait' => 'trait BareTrait {}', 'BareContract' => 'interface BareContract {}'],
            ],
            'NoPublicMethodsBesides' => [
                'expect' => new NoPublicMethodsBesides('run'),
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
            'ParametersInjected' => [
                'expect' => new ParametersInjected([self::support => self::support.'\Inject']),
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
            'ParametersOrdered' => [
                'expect' => new ParametersOrdered([self::support.'\First', self::support.'\Second']),
                'broken' => [
                    'Mixed' => "class Mixed { public function run(#[$support\\Second] int \$two, #[$support\\First] int \$one): void {} }",
                    'MixedTrait' => "trait MixedTrait { public function run(#[$support\\Second] int \$two, #[$support\\First] int \$one): void {} }",
                    'MixedEnum' => "enum MixedEnum { public function run(#[$support\\Second] int \$two, #[$support\\First] int \$one): void {} }",
                ],
                'kept' => ['Ordered' => "class Ordered { public function run(#[$support\\First] int \$one, #[$support\\Second] int \$two): void {} }"],
            ],
            'Returns' => [
                'expect' => new Returns('int', of: 'run'),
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
                'expect' => new Returns('?'.self::support.'\Base', of: 'run'),
                'broken' => ['Never' => "class Never { public function run(): $support\\Base { return new $support\\Base; } }"],
                // It is the same type, however it is written.
                'kept' => [
                    'Short' => "class Short { public function run(): ?$support\\Base { return null; } }",
                    'Long' => "class Long { public function run(): null|$support\\Base { return null; } }",
                ],
            ],
            'MayUse' => [
                'expect' => new MayUse(['Interop\MayUse', self::support.'\Base']),
                'broken' => [
                    'Reaches' => "class Reaches { public function run(): object { return new $support\\Bound; } }",
                    'ReachesTrait' => "trait ReachesTrait { public function run(): object { return new $support\\Bound; } }",
                    'ReachesContract' => "interface ReachesContract { public function run(): $support\\Bound; }",
                    'ReachesEnum' => "enum ReachesEnum { public function run(): object { return new $support\\Bound; } }",
                ],
                'kept' => ['Stays' => "class Stays extends $support\\Base { public function run(): object { return new \\ArrayObject([strlen('one'), self::class, new Stays]); } }"],
            ],
            'MayUseFunction' => [
                'expect' => new MayUse('Interop\MayUseFunction'),
                'broken' => ['Calls' => "class Calls { public function run(): int { return $support\\help(); } }"],
                'kept' => ['Counts' => "class Counts { public function run(): int { return strlen('one'); } }"],
            ],
            'MayNotUse' => [
                'expect' => new MayNotUse(self::support.'\*ound'),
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
                'expect' => new MayNotUse(self::support.'\Bound'),
                'select' => new Not(new In('Interop')),
                'broken' => ['makes' => "function makes(): object { return new $support\\Bound; }"],
                'kept' => ['counts' => "use Interop\Support\Bound; function counts(): int { return $support\\help(); }"],
            ],
            'UsedOnlyBy' => [
                'expect' => new UsedOnlyBy('Interop\UsedOnlyBy\Allowed'),
                // Asked of what is in Guarded, and broken by what is not.
                'on' => 'Interop\UsedOnlyBy\Guarded',
                'broken' => ['Other\Intruder' => 'class Intruder { public function run(): object { return new \Interop\UsedOnlyBy\Guarded\Secret; } }', 'Other\intrudes' => 'function intrudes(): object { return new \Interop\UsedOnlyBy\Guarded\Secret; }'],
                'kept' => ['Guarded\Secret' => 'class Secret {}', 'Allowed\Friend' => 'class Friend { public function run(): object { return new \Interop\UsedOnlyBy\Guarded\Secret; } }'],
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
    public static function undecided(Expectation $Expectation): Rule
    {
        return new Rule('undecided', new Implementing('Interop\Gone\Contract'), $Expectation, because: 'Undecided.', optional: true);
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
     * @param  list<Contribution|Exemption>  $more
     */
    public static function ratify(string $root, array $tools, array $supports, array $more = [], bool $fix = true): Ratify
    {
        $shapes = [];

        foreach (self::of($supports) as $case => $one) {
            $shapes[] = isset($one['select']) ? new Rule($case, $one['select'], $one['expect'], because: "$case.", fix: $fix) : new Shape($one['on'] ?? "Interop\\$case", $one['expect'], because: "$case.", fix: $fix);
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
