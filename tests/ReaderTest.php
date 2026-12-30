<?php

use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\ShellExec;
use Zerotoprod\Ratify\Declaration;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\ParserReader;
use Zerotoprod\Ratify\UnreadableFile;

/** @return list<Declaration> */
function declarationsOf(string $code): array
{
    $file = (string) tempnam(sys_get_temp_dir(), 'read');
    file_put_contents($file, $code);

    try {
        return new ParserReader()->read($file);
    } finally {
        unlink($file);
    }
}

it('resolves the names that are written', function () {
    [$Declaration] = declarationsOf(<<<'PHP'
        <?php

        namespace Acme;

        use Other\Base;
        use Other\{Contract as Signed, Deep\Helper};

        #[Signed, namespace\Local]
        final class One extends Base implements Signed, \Countable, Deep\Named
        {
            use Helper, Also { Also::run insteadof Helper; }
        }
        PHP);

    expect($Declaration)->toEqual(new Declaration(
        class: 'Acme\One',
        kind: Kind::Class_,
        line: 9,
        extends: ['Other\Base'],
        implements: ['Other\Contract', 'Countable', 'Acme\Deep\Named'],
        traits: ['Other\Deep\Helper', 'Acme\Also'],
        attributes: ['Other\Contract', 'Acme\Local'],
        final: true,
    ));
});

it('finds every declaration, wherever it is', function () {
    $declarations = declarationsOf(<<<'PHP'
        <?php

        namespace Acme;

        if (true) {
            interface Two extends Three, Four {}
        }

        enum Five: string {}

        trait Six
        {
            public function __tostring(): string
            {
                return Seven::class."{$this->class}";
            }
        }

        function make(): object
        {
            return new #[Marker] class(new class {}) {};
        }
        PHP);

    expect(array_map(fn (Declaration $Declaration): array => [$Declaration->class, $Declaration->kind, $Declaration->backing], $declarations))
        ->toBe([['Acme\Two', Kind::Interface_, null], ['Acme\Five', Kind::Enum, 'string'], ['Acme\Six', Kind::Trait_, null], [null, Kind::Class_, null], [null, Kind::Class_, null]])
        ->and($declarations[0]->extends)->toBe(['Acme\Three', 'Acme\Four'])
        ->and($declarations[2]->isStringable)->toBeTrue()
        ->and($declarations[3]->attributes)->toBe(['Acme\Marker']);
});

it('reads syntax newer than the PHP that runs it', function () {
    expect(declarationsOf('<?php final class One { public private(set) string $name { get => $this->name |> trim(...); } }'))->toHaveCount(1);
});

it('finds nothing in a file that declares nothing', function (string $code) {
    expect(declarationsOf($code))->toBeEmpty();
})->with(['empty' => [''], 'a template' => ['<div>{{ $class }}</div>'], 'a script' => ['<?php return One::class;']]);

it('refuses a file that does not parse', function (string $code) {
    expect(fn () => declarationsOf($code))->toThrow(UnreadableFile::class, 'cannot be read');
})->with(['a syntax error' => ['<?php class {'], 'one name for two imports' => ['<?php use A\One; use B\One;']]);

it('refuses a file that is not there', function () {
    expect(fn () => new ParserReader()->read('/nowhere.php'))->toThrow(UnreadableFile::class, '/nowhere.php cannot be read.');
});

it('reads the shape of a declaration, its methods and its return types', function () {
    $parsed = new ParserReader()->parseCode(<<<'PHP'
        <?php

        namespace Acme;

        use Other\Base;
        use Other\Contract;
        use Other\Extra;

        trait Helper
        {
            protected function helperRun(): string { return ''; }
            protected function helperHidden(): int { return 1; }
        }

        trait Also
        {
            public function alsoRun(): bool { return true; }
        }

        final readonly class One extends Base implements Contract
        {
            use Helper, Also {
                Helper::helperRun as quick;
                Helper::helperRun as private secretRun;
                Helper::helperRun as protected protectedRun;
                Helper::helperRun as public publicRun;
                helperHidden as aliasVisibility;
                Unknown::unknown as unknownAlias;
                missing as missingAlias;
            }

            public function imported(): ?Contract { return null; }
            public function union(): Contract|Extra|null { return null; }
            public function intersection(): Contract&Extra { throw new \RuntimeException; }
            public function dnf(): (Contract&Extra)|null { return null; }
            public function builtins(): int|string { return 1; }
            public function selfType(): self { return $this; }
            public function parentType(): parent { return $this; }
            public function staticType(): static { return $this; }
            public function none() {}
            protected function hidden(): void {}
            private function secret(): array { return []; }
        }
        PHP, 'Shape.php');
    $declaration = array_values(array_filter($parsed->declarations, fn ($One): bool => $One->class === 'Acme\One'))[0];
    $methods = [];

    foreach ($declaration->methods as $Method) {
        $methods[$Method->name] = [$Method->visibility, $Method->return];
    }

    expect($declaration->final)->toBeTrue()
        ->and($declaration->readonly)->toBeTrue()
        ->and($methods)->toMatchArray([
            'imported' => ['public', '?Other\Contract'],
            'union' => ['public', 'Other\Contract|Other\Extra|null'],
            'intersection' => ['public', 'Other\Contract&Other\Extra'],
            'dnf' => ['public', '(Other\Contract&Other\Extra)|null'],
            'builtins' => ['public', 'int|string'],
            'selfType' => ['public', 'Acme\One'],
            'parentType' => ['public', 'Other\Base'],
            'staticType' => ['public', 'static'],
            'none' => ['public', null],
            'hidden' => ['protected', 'void'],
            'secret' => ['private', 'array'],
            'quick' => ['protected', null],
            'secretRun' => ['private', null],
            'protectedRun' => ['protected', null],
            'publicRun' => ['public', null],
            'aliasVisibility' => ['protected', null],
            'unknownAlias' => ['public', null],
            'missingAlias' => ['public', null],
        ]);
});

it('collects every name and expression use of a file with its context', function () {
    $code = <<<'PHP'
        <?php

        namespace One {
            use Other\Base;
            use Other\{Contract as Signed, Deep\Helper};

            #[Signed, namespace\Local]
            class OneClass extends Base implements Signed, \Countable, Deep\Named
            {
                use Helper, Also { Also::run insteadof Helper; }
                private ?Signed $property = null;

                public function go(self $one): static
                {
                    $new = new Helper();
                    Base::call();
                    help();
                    $constant = \PHP_EOL;
                    $types = [self::class, static::class, parent::class];
                    $values = [clone $one, empty($one), eval('1'), isset($one), print 'one'];
                    exit(1);
                }

                public function other(): void
                {
                    die();
                    $a = include 'a';
                    $b = include_once 'b';
                    $c = require 'c';
                    $d = require_once 'd';
                    $e = `ls`;
                }
            }
        }

        namespace Two {
            function make(): object { return new \DateTime(); }
        }

        namespace {
            function globalOne(): void { clone $value; }
        }
        PHP;
    $parsed = new ParserReader()->parseCode($code, 'src/Multi.php');
    $sites = $parsed->uses;
    $find = fn (string $name, ?string $node = null): array => array_values(array_filter(
        $sites,
        fn ($Use): bool => $Use->name === $name && $Use->node === $node,
    ));

    expect(array_unique(array_column($sites, 'path')))->toBe(['src/Multi.php'])
        ->and(array_column($parsed->declarations, 'class'))->toBe(['One\OneClass'])
        ->and($parsed->functions)->toBe(['Two\make', 'globalOne'])
        ->and(array_column($find('One'), 'namespace'))->toContain('One')
        ->and(array_column($find('Other\Base'), 'owner'))->toContain('One\OneClass')
        ->and(array_column($find('Other\Deep\Helper'), 'owner'))->toContain('One\OneClass')
        ->and($find('Other\Contract'))->not->toBeEmpty()
        ->and($find('One\Local'))->not->toBeEmpty()
        ->and(array_column($find('Countable'), 'owner'))->toContain('One\OneClass')
        ->and(array_column($find('One\Deep\Named'), 'owner'))->toContain('One\OneClass')
        ->and(array_column($find('self'), 'owner'))->toContain('One\OneClass')
        ->and(array_column($find('static'), 'owner'))->toContain('One\OneClass')
        ->and(array_column($find('parent'), 'owner'))->toContain('One\OneClass')
        ->and(array_column($find('PHP_EOL'), 'owner'))->toContain('One\OneClass')
        ->and(array_column($find('DateTime'), 'owner'))->toContain('Two\make')
        ->and(array_column($find('DateTime'), 'namespace'))->toContain('Two')
        ->and($find('Two\make'))->toBeEmpty();

    $clone = $find('clone', Clone_::class)[0] ?? null;
    $die = $find('die', Exit_::class)[0] ?? null;
    $exit = $find('exit', Exit_::class)[0] ?? null;

    expect($clone)->not->toBeNull()
        ->and($clone?->owner)->toBe('One\OneClass')
        ->and($clone?->namespace)->toBe('One')
        ->and($clone?->line)->toBeGreaterThan(0)
        ->and($clone?->endLine)->toBeGreaterThanOrEqual(1)
        ->and($die?->owner)->toBe('One\OneClass')
        ->and($exit?->owner)->toBe('One\OneClass')
        ->and($find('empty', Empty_::class))->not->toBeEmpty()
        ->and($find('eval', Eval_::class))->not->toBeEmpty()
        ->and($find('isset', Isset_::class))->not->toBeEmpty()
        ->and($find('print', Print_::class))->not->toBeEmpty()
        ->and($find('include', Include_::class))->not->toBeEmpty()
        ->and($find('include_once', Include_::class))->not->toBeEmpty()
        ->and($find('require', Include_::class))->not->toBeEmpty()
        ->and($find('require_once', Include_::class))->not->toBeEmpty()
        ->and($find('shell_exec', ShellExec::class)[0]->owner)->toBe('One\OneClass')
        ->and(array_column($find('clone', Clone_::class), 'owner'))->toContain('globalOne')
        ->and(array_column($find('clone', Clone_::class), 'namespace'))->toContain(null)
        ->and(array_filter($sites, fn ($Use): bool => $Use->node === null && $Use->owner === null))->not->toBeEmpty();
});

it('reads a file with no class, and returns the parsed file from readFile', function () {
    $file = (string) tempnam(sys_get_temp_dir(), 'parsed');
    file_put_contents($file, '<?php namespace Acme; function one(): int { return strlen("one"); }');

    try {
        $parsed = new ParserReader()->readFile($file);
    } finally {
        unlink($file);
    }

    expect($parsed->declarations)->toBeEmpty()
        ->and($parsed->functions)->toBe(['Acme\one'])
        ->and(array_column($parsed->uses, 'owner'))->toContain('Acme\one')
        ->and(array_column($parsed->uses, 'path'))->toContain($file);
});

it('parses code with the older reader methods as well', function () {
    expect(new ParserReader()->parse('<?php final class One { public function run(): int { return 1; } }', 'One.php'))
        ->toHaveCount(1)
        ->and((new ParserReader)->parse('<?php final class One {}', 'One.php')[0]->final)
        ->toBeTrue()
        ->and((new ParserReader)->parseAll('<?php class One extends Base {}', 'One.php')->uses)
        ->not->toBeEmpty();
});
