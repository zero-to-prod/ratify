<?php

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
