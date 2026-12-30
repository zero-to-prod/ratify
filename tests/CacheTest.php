<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Zerotoprod\Ratify\Place;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Selectors\Pattern;
use Zerotoprod\Ratify\Source;
use Zerotoprod\Ratify\Subject;

it('keeps what a place found for one source, and a new source sees what changed', function () {
    $root = folderWith(['src/Rules/One.php' => '<?php namespace Acme\Rules; class One {}']);
    $Source = new Source($root, ['Acme' => 'src']);
    $Place = new Place('src/R*', $Source);
    $found = $Place->found();

    mkdir("$root/src/Read");

    expect($found)->toBe(['src/Rules' => null])
        ->and($Place->found())->toBe($found)
        ->and(new Place('src/R*', new Source($root, ['Acme' => 'src']))->found())->toBe(['src/Read' => null, 'src/Rules' => null])
        ->and(new Place('Gone\Deep', new Source($root, ['Gone' => 'gone']))->found())->toBeEmpty();
});

it('matches a compiled pattern the same on repeated calls', function () {
    $match = fn (string $pattern, string $name, bool $isBelow = false): ?array => Pattern::match($pattern, $name, $isBelow);

    expect($match('Acme\<System>\<System>Client', 'Acme\Google\GoogleClient'))->toBe(['System' => 'Google'])
        ->and($match('Acme\<System>\<System>Client', 'acme\google\googleclient'))->toBe(['System' => 'google'])
        ->and($match('Acme\<System>\<System>Client', 'Acme\Google\MailClient'))->toBeNull()
        ->and($match('Acme\*', 'Acme\Google'))->toBe([])
        ->and($match('Acme\*', 'Acme\Google\Deep'))->toBeNull()
        ->and($match('Acme\<Name>', OpenRule::class, isBelow: true))->toBe(['Name' => 'Rules'])
        ->and($match('Acme\<Name>', 'Acme\Rules', isBelow: true))->toBeNull();
});

it('keeps a definition snapshot for both its files and its subjects', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $Ratify = new Ratify($root, [new Anything], ['Acme' => 'src']);
    $Ratify->Source->files();
    file_put_contents("$root/src/Two.php", '<?php namespace Acme; class Two {}');

    expect(array_map(fn (Subject $Subject): ?string => $Subject->class, $Ratify->Subjects->all()))->toBe(['Acme\One'])
        ->and(new Ratify($root, [new Anything], ['Acme' => 'src'])->Source->files())->toContain('src/Two.php');
});

it('gives the contributions of one type the same list on every ask', function () {
    $Ratify = new Ratify(folderWith(['src/One.php' => '<?php']), [new Anything], ['Acme' => 'src']);
    $tools = $Ratify->all(Anything::class);
    $tools[] = new Anything;

    expect($Ratify->all(Anything::class))->toHaveCount(1)
        ->and($Ratify->own(Anything::class))->toHaveCount(1);
});
