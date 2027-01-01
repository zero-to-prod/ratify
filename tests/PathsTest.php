<?php

use Zerotoprod\Ratify\Paths;

it('looks everywhere when it is given the root', function (string $root) {
    $Paths = new Paths([$root]);

    expect($Paths->contains('any/One.php'))->toBeTrue();
})->with(['', '.']);

it('looks at a file or a folder, and not at what shares its name', function () {
    expect(new Paths(['app/One.php'])->contains('app/One.php'))->toBeTrue()
        ->and(new Paths(['app/One.php'])->contains('app/One.php.bak'))->toBeFalse()
        ->and(new Paths(['app'])->contains('app/One.php'))->toBeTrue()
        ->and(new Paths(['app'])->contains('apps/One.php'))->toBeFalse();
});

it('normalizes the paths that it is given', function () {
    $Paths = new Paths(['./app/', 'run.php/']);

    expect($Paths->contains('app/One.php'))->toBeTrue()
        ->and($Paths->contains('run.php'))->toBeTrue()
        ->and($Paths->in)->toBe(['./app/', 'run.php/']);
});

it('skips before it looks', function () {
    $Paths = new Paths(['app'], ['./app/Helpers/']);

    expect($Paths->contains('app/One.php'))->toBeTrue()
        ->and($Paths->contains('app/Helpers/One.php'))->toBeFalse();
});
