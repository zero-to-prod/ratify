<?php

use Tests\Fixtures\Subjects\Base;
use Tests\Fixtures\Subjects\Marker;
use Tests\Fixtures\Subjects\Outer;
use Tests\Fixtures\Subjects\Root;
use Zerotoprod\Ratify\ComposerLocator;
use Zerotoprod\Ratify\IncompleteSubject;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\ScannedSubjects;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\AnyOf;
use Zerotoprod\Ratify\Selectors\Extending;
use Zerotoprod\Ratify\Selectors\HavingAttribute;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Named;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Selectors\OfKind;
use Zerotoprod\Ratify\Selectors\UsingTrait;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\UnresolvedSubject;

enum SelectedFolder: string
{
    case rules = '\Acme\Rules\\';
}

function selected(string $class, ?Kind $kind = Kind::Class_): Subject
{
    return new Subject('src/One.php', $class, $kind);
}

it('selects a class strictly below a namespace', function (string $class, ?array $captures) {
    expect(new In(SelectedFolder::rules)->match(selected($class)))->toBe($captures);
})->with([
    'in it' => ['Acme\Rules\One', []],
    'deeper, in another case' => ['acme\RULES\Deep\One', []],
    'the folder as a class' => ['Acme\Rules', null],
    'a longer name' => ['Acme\RulesOld\One', null],
]);

it('captures what stands for a name', function (Selector $Selector, string $class, ?array $captures) {
    expect($Selector->match(selected($class)))->toBe($captures);
})->with([
    'one segment' => [new In('Acme\<System>\Read'), 'Acme\Google\Read\ListCall', ['System' => 'Google']],
    'not two' => [new In('Acme\<System>\Read'), 'Acme\Google\Mail\Read\ListCall', null],
    'part of a segment' => [new Named('Acme\<Name>Client'), 'Acme\googleclient', ['Name' => 'google']],
    'not none of it' => [new Named('Acme\<Name>Client'), 'Acme\Client', null],
    'the same each time' => [new Named('Acme\<System>\<System>Client'), 'Acme\Google\GoogleClient', ['System' => 'Google']],
    'not another' => [new Named('Acme\<System>\<System>Client'), 'Acme\Google\MailClient', null],
    'anything within a segment' => [new Named('Acme\*\*Call'), 'Acme\Mail\Call', []],
    'no more than one' => [new Named('Acme\*'), 'Acme\Mail\Call', null],
    'two patterns that agree' => [new In('Acme\<A>\<B>', 'Acme\<A>'), 'Acme\One\Two\Three', ['A' => 'One']],
    'a name that only one has' => [new Named('Acme\<A>', 'Other'), 'Acme\One', []],
]);

it('refuses to choose between two values', function (Selector $Selector) {
    expect(fn () => $Selector->match(selected('Acme\Integrations\Google\Client')))->toThrow(InvalidArgumentException::class, '<X> is both');
})->with([
    'of patterns' => [new In('Acme\<X>', 'Acme\Integrations\<X>')],
    'of branches' => [new AnyOf(new In('Acme\<X>'), new In('Acme\Integrations\<X>'))],
]);

it('selects nothing when all must hold and two values differ', function () {
    expect(new AllOf(new In('Acme\<X>'), new In('Acme\Integrations\<X>'))->match(selected('Acme\Integrations\Google\Client')))->toBeNull();
});

it('takes no subject without a class by its name', function () {
    expect(new In('Acme')->match(new Subject('a.php')))->toBeNull()
        ->and(new Named('<Name>')->match(new Subject('a.php', kind: Kind::Class_)))->toBeNull();
});

it('selects by kind', function () {
    $Kind = new OfKind(Kind::Enum, Kind::Trait_);

    expect($Kind->match(selected('One', Kind::Enum)))->toBe([])
        ->and($Kind->match(selected('One')))->toBeNull()
        ->and($Kind->match(new Subject('a.php')))->toBeNull()
        ->and($Kind->bind(['A' => 'B']))->toBe($Kind)
        ->and([$Kind->mentions(), $Kind->captures()])->toBe([[], []]);
});

it('selects by what is above, and never by the class itself', function (Selector $Selector) {
    $Subject = new Subject('', 'Acme\Own', Kind::Class_, parents: ['Acme\Above'], interfaces: ['Acme\Signed'], traits: ['Acme\Helps'], attributes: ['Acme\Marked'], unresolved: []);
    $class = $Selector::class;

    expect($Selector->match($Subject))->toBe([])
        ->and(new $class('Acme\Own')->match($Subject))->toBeNull()
        ->and($Selector->captures())->toBeEmpty();
})->with([
    [new Extending('acme\above')], [new Implementing('Acme\Sig*')], [new UsingTrait('Acme\<Any>')], [new HavingAttribute('Acme\Marked')],
]);

it('cannot say without what was not found, unless it need not', function () {
    $Subject = new Subject('src/One.php', 'Acme\One', Kind::Class_, parents: ['Acme\Gone'], interfaces: [], traits: [], attributes: [], unresolved: ['Acme\Gone']);
    $Unsaid = new Implementing('Acme\Signed');

    expect(fn () => $Unsaid->match($Subject))->toThrow(UnresolvedSubject::class, 'Acme\One in src/One.php has ancestors that were not found: Acme\Gone.')
        ->and(fn () => new UsingTrait('Acme\Helps')->match($Subject))->toThrow(UnresolvedSubject::class)
        ->and(new Extending('Acme\Gone')->match($Subject))->toBe([])
        ->and(new HavingAttribute('Acme\Marked')->match($Subject))->toBeNull()
        ->and(fn () => new Not($Unsaid)->match($Subject))->toThrow(UnresolvedSubject::class);

    foreach ([[$Unsaid, new OfKind(Kind::Enum)], [new OfKind(Kind::Enum), $Unsaid], [$Unsaid, new Named('Other\<A>')], [new AllOf(new In('Acme'), $Unsaid, new Named('<N>\Two')), $Unsaid]] as $selectors) {
        expect(new AllOf(...$selectors)->match($Subject))->toBeNull();
    }

    foreach ([[$Unsaid, new OfKind(Kind::Class_)], [new OfKind(Kind::Class_), $Unsaid], [$Unsaid, new Named('Acme\<A>')], [new AllOf(new Named('Acme\<A>'), $Unsaid), new In('Acme')]] as $selectors) {
        expect(fn () => new AllOf(...$selectors)->match($Subject))->toThrow(UnresolvedSubject::class)
            ->and(new AnyOf(...$selectors)->match($Subject))->not->toBeNull();
    }

    expect(fn () => new AnyOf($Unsaid, new OfKind(Kind::Enum))->match($Subject))->toThrow(UnresolvedSubject::class)
        ->and(new UnresolvedSubject(new Subject('', unresolved: ['Gone']))->getMessage())->toBe('An anonymous class has ancestors that were not found: Gone.');
});

it('binds what is mentioned to what another captures, in any order', function (string $class, ?array $captures) {
    $In = new In('Acme\<S>');
    $Not = new Not(new Named('Acme\<S>\<S>Client'));
    $Either = new AnyOf(new Named('Acme\<S>\<N>Call'), new Named('Acme\<S>\<N>Query'));

    foreach ([[$In, $Not, $Either], [$Either, $Not, $In], [$Not, $Either, $In]] as $selectors) {
        expect(new AllOf(...$selectors)->match(selected($class)))->toBe($captures);
    }
})->with([
    'both' => ['Acme\Mail\SendCall', ['N' => 'Send', 'S' => 'Mail']],
    'the other branch' => ['Acme\Mail\SendQuery', ['N' => 'Send', 'S' => 'Mail']],
    'neither' => ['Acme\Mail\MailClient', null],
]);

it('binds in a selector that captures what it mentions and does not capture', function () {
    // It captures N alone, as S is not in each of its branches.
    $Either = new AnyOf(new Named('Acme\<S>\<N>'), new Named('Other\<N>'));
    $AllOf = new AllOf($Either, new In('<Root>\<S>'));

    expect($Either->captures())->toBe(['N'])
        ->and($AllOf->match(selected('Acme\Mail\Send')))->toBe(['N' => 'Send', 'Root' => 'Acme', 'S' => 'Mail'])
        ->and(new AllOf(new AnyOf(new Named('Acme\<S>x\<N>'), new Named('Other\<N>')), new In('<Root>\<S>'))->match(selected('Acme\Mail\Send')))->toBeNull();
});

it('does not say no for want of a name that could not be captured', function () {
    $Subject = new Subject('', 'Acme\Mail\One', Kind::Class_, interfaces: [], unresolved: ['Acme\Gone']);
    $AllOf = new AllOf(new AllOf(new In('Acme\<S>'), new Implementing('Acme\Signed')), new Not(new Named('Acme\<S>\Two')));

    expect(fn () => $AllOf->match($Subject))->toThrow(UnresolvedSubject::class);
});

it('selects what another does not', function () {
    $Not = new Not(new In('Acme\<S>'));

    expect($Not->match(selected('Other\One')))->toBe([])
        ->and($Not->match(selected('Acme\Mail\One')))->toBeNull()
        ->and($Not->captures())->toBeEmpty()
        ->and($Not->mentions())->toBe(['S']);
});

it('gives the same mentions and captures on repeated asks', function () {
    $In = new In('Acme\<S>\<N>');
    $Named = new Named('Acme\<S>\<N>');
    $AllOf = new AllOf($In, $Named);
    $AnyOf = new AnyOf(new Named('Acme\<S>\<N>'), new Named('Other\<N>'));
    $Not = new Not($In);

    foreach ([$In, $Named, $AllOf] as $Selector) {
        expect($Selector->mentions())->toBe($Selector->mentions())
            ->and($Selector->captures())->toBe($Selector->captures())
            ->and($Selector->captures())->toBe(['N', 'S']);
    }

    expect($AnyOf->mentions())->toBe(['N', 'S'])
        ->and($AnyOf->mentions())->toBe(['N', 'S'])
        ->and($AnyOf->captures())->toBe(['N'])
        ->and($AnyOf->captures())->toBe(['N'])
        ->and($AnyOf->match(selected('Acme\Mail\Send')))->toBe(['N' => 'Send'])
        ->and($Not->mentions())->toBe($Not->mentions())
        ->and($Not->mentions())->toBe(['N', 'S'])
        ->and($Not->captures())->toBeEmpty();
});

it('binds only the names that it is given', function () {
    $AllOf = new AllOf(new In('Acme\<S>\<T>'), new Not(new Extending('<S>Base')));
    $bound = $AllOf->bind(['S' => 'Mail']);

    expect($AllOf->mentions())->toBe(['S', 'T'])
        ->and($AllOf->captures())->toBe(['S', 'T'])
        ->and($bound->mentions())->toBe(['T'])
        ->and(json_encode($bound))->toBe(json_encode(new AllOf(new In('Acme\Mail\<T>'), new Not(new Extending('MailBase')))));
});

it('prints the same for any order, as what it was given', function () {
    $one = new AnyOf(new In('B', SelectedFolder::rules, 'B'), new OfKind(Kind::Trait_, Kind::Enum, Kind::Enum), new Not(new Named('C')));
    $other = new AnyOf(new Not(new Named('C')), new OfKind(Kind::Enum, Kind::Trait_), new In('Acme\Rules', 'B'), new Not(new Named('C')));

    expect(json_encode($one))->toBe(json_encode($other))
        ->toBe('{"anyOf":[{"in":["Acme\\\\Rules","B"]},{"kind":["enum","trait"]},{"not":{"named":["C"]}}]}')
        ->and(json_encode(new AllOf(new Extending('A'), new Implementing('B'), new UsingTrait('C'), new HavingAttribute('D'))))
        ->toBe('{"allOf":[{"extending":["A"]},{"havingAttribute":["D"]},{"implementing":["B"]},{"usingTrait":["C"]}]}');
});

it('does not take what was not said for a no', function (Selector $Selector, string $what) {
    $Subject = new Subject('src/One.php', 'Acme\One', Kind::Class_);

    expect(fn () => $Selector->match($Subject))->toThrow(IncompleteSubject::class, "Acme\One is a Subject without its $what")
        ->and(fn () => new Not($Selector)->match($Subject))->toThrow(IncompleteSubject::class)
        // Another says no already, so it need not be known.
        ->and(new AllOf($Selector, new In('Other'))->match($Subject))->toBeNull()
        ->and(new AnyOf($Selector, new In('Acme'))->match($Subject))->toBe([]);
})->with([
    [new Extending('A'), 'parents'], [new Implementing('A'), 'interfaces'], [new UsingTrait('A'), 'traits'], [new HavingAttribute('A'), 'attributes'],
]);

it('selects from the files of a project', function (Selector $Selector, array $classes) {
    $root = dirname(__DIR__);
    $subjects = new ScannedSubjects($root, ['tests/Fixtures/Subjects'], new ComposerLocator("$root/vendor"))->all();
    $selected = array_filter($subjects, fn (Subject $Subject): bool => $Selector->match($Subject) !== null);

    expect(array_values(array_map(fn (Subject $Subject): string => basename($Subject->path, '.php'), $selected)))->toBe($classes);
})->with([
    'by interface' => [new AllOf(new Implementing(Root::class), new OfKind(Kind::Class_, Kind::Enum)), ['Base', 'Leaf', 'Plain']],
    'by parent' => [new Extending(Base::class), ['Leaf']],
    'by trait' => [new UsingTrait(Outer::class), ['Base', 'Leaf']],
    'by attribute' => [new HavingAttribute(Marker::class), ['Leaf']],
]);

it('does not take a list that may be short for a whole one', function () {
    $Subject = new Subject('src/One.php', 'Acme\One', Kind::Class_, interfaces: ['Acme\Signed'], attributes: []);

    expect(fn () => new Implementing('Acme\Other')->match($Subject))->toThrow(IncompleteSubject::class, 'without its unresolved')
        ->and(new Implementing('Acme\Signed')->match($Subject))->toBe([])
        ->and(new HavingAttribute('A')->match($Subject))->toBeNull();
});
