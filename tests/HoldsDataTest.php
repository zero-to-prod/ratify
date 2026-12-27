<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\HasDocblock;
use Tests\Fixtures\Layer;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\HoldsValue;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Expectations\MustImplement;
use Zerotoprod\Ratify\Expectations\ParametersInjected;
use Zerotoprod\Ratify\Expectations\Returns;
use Zerotoprod\Ratify\HoldsData;
use Zerotoprod\Ratify\InvalidDefinition;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Subject;

final readonly class CountsMethods implements Expectation
{
    use HoldsValue;

    public function __construct(public ?int $min = null, public ?int $max = null) {}

    public static function name(): string
    {
        return 'acme.methods';
    }

    public static function kinds(): null
    {
        return null;
    }
}

readonly class AsBase implements Expectation
{
    use HoldsValue;

    /** @param  string  $text  named otherwise than its property */
    public function __construct(string $text, private string $hidden = 'h')
    {
        $this->tag = $text;
    }

    public string $tag;

    public static function name(): string
    {
        return 'acme.base';
    }

    public static function kinds(): null
    {
        return null;
    }

    public function hidden(): string
    {
        return $this->hidden;
    }
}

final readonly class AsChild extends AsBase
{
    public static function name(): string
    {
        return 'acme.child';
    }
}

final readonly class Nested implements Expectation
{
    use HoldsValue;

    public function __construct(public HasDocblock $Inner) {}

    public static function name(): string
    {
        return 'acme.nested';
    }

    public static function kinds(): null
    {
        return null;
    }
}

/** A selector of one's own, which writes three methods. */
final readonly class AtDepth implements Selector
{
    use HoldsData;

    public function __construct(private int $depth, private string $name) {}

    public static function name(): string
    {
        return 'acme.atDepth';
    }

    public function captures(): array
    {
        return [];
    }

    public function match(Subject $Subject): ?array
    {
        return substr_count((string) $Subject->class, '\\') === $this->depth && str_contains((string) $Subject->class, $this->name) ? [] : null;
    }
}

enum Unbacked
{
    case one;
}

it('tells one value from another by which it is', function (Expectation $Expectation, string $printed) {
    expect(json_encode($Expectation))->toBe($printed);
})->with([
    [new CountsMethods, '{"acme.methods":true}'],
    [new CountsMethods(min: 3), '{"acme.methods":3}'],
    [new CountsMethods(max: 3), '{"acme.methods":{"max":3}}'],
    [new CountsMethods(3, 4), '{"acme.methods":{"min":3,"max":4}}'],
]);

it('is of the class that it is made as, with what is private above it', function () {
    $Child = new AsChild('<A>Tag', '<A>Hidden');
    $Bound = $Child->bind(['A' => 'Mail']);

    expect(json_encode($Child))->toBe('{"acme.child":{"hidden":"<A>Hidden","tag":"<A>Tag"}}')
        ->and(AsChild::slot())->toBe('acme.child')
        ->and($Bound::class)->toBe(AsChild::class)
        ->and([$Bound->tag, $Bound->hidden()])->toBe(['MailTag', 'MailHidden'])
        ->and($Child->bind(['B' => 'Mail']))->toBe($Child);
});

it('takes a <word> for a name only when something captures it', function () {
    $Ratify = anything([new Shape('Acme\<Folder>', new HasDocblock('return list<string> of <Folder>'))]);

    expect(askedOf($Ratify, OpenRule::class))->toBe(['Acme\<Folder>.checker.docblock' => ['checker.docblock' => 'return list<string> of Rules']]);
});

it('does not ask what still has a name in it', function () {
    $Nested = new Nested(new HasDocblock('<A>'));
    $Ratify = anything([new Shape('Acme\<A>', $Nested), new Rule('nested', 'Acme\<A>', $Nested, 'So.')]);
    $Asked = asked($Ratify);

    expect($Asked->bounds)->toBeEmpty()
        ->and(array_unique(array_map(fn ($Undecided): string => "$Undecided->rule: $Undecided->message", $Asked->undecided)))->toContain(
            'Acme\<A>.acme.nested: <A> is left in acme.nested. Its bind() has to fill it in.',
            'nested: <A> is left in acme.nested. Its bind() has to fill it in.',
        );
});

it('prints all that a selector of ones own holds', function () {
    expect(json_encode(new AtDepth(1, 'A')))->toBe('{"acme.atDepth":{"depth":1,"name":"A"}}')
        ->and(new AtDepth(1, '<A>')->bind(['A' => 'Mail']))->toEqual(new AtDepth(1, 'Mail'))
        ->and(new AtDepth(1, '<A>')->mentions())->toBe(['A'])
        ->and(askedOf(anything([new Rule('deep', new AtDepth(2, 'Open'), new CountsMethods(min: 1), 'So.')]), OpenRule::class))->toBe(['deep' => ['acme.methods' => 1]]);
});

it('takes names one by one, as a list, or as both', function () {
    expect(new MayUse('A', '\B'))->toEqual(new MayUse(['A', 'B']))->toEqual(new MayUse('A', ['B']))
        ->and(new MayUse(...[Layer::rules, 'B'])->values)->toBe(['Acme\Rules', 'B'])
        // A list that came to be empty is the same as none, which these mean something by.
        ->and(new MayUse)->toEqual(new MayUse([]))
        ->and(new MustImplement('A', 'B')->values)->toBe(['A', 'B'])
        ->and(new ParametersInjected(['A' => 'X'], ['B' => 'Y'])->values)->toBe(['A' => 'X', 'B' => 'Y'])
        ->and(fn () => new ParametersInjected(['A' => 'X'], ['A' => 'Y']))->toThrow(InvalidDefinition::class, 'has both X and Y for A');
});

it('takes a type for what it means', function (string $one, string $other, bool $isSame) {
    expect(new Returns($one, of: 'run')->is($other))->toBe($isSame)
        ->and(new Returns($one, of: 'run')->contradicts(new Returns($other, of: 'run')))->toBe(! $isSame);
})->with([
    ['?int', 'null | INT', true], ['?int', 'int', false], ['A|B', '\B|\A', true], ['(A&B)|null', 'null|(B&A)', true], ['A&B', 'A|B', false],
]);

it('refuses a case without a value where a name is', function () {
    // @phpstan-ignore argument.type (which is what is refused)
    expect(fn () => new MayUse(Unbacked::one))->toThrow(InvalidDefinition::class, 'Unbacked::one is where a name is, and has no value.');
});

it('refuses an expectation that cannot be printed', function () {
    $Expectation = new readonly class(Unbacked::one) implements Expectation
    {
        use HoldsValue;

        public function __construct(public Unbacked $value) {}

        public static function name(): string
        {
            return 'acme.unbacked';
        }

        public static function kinds(): null
        {
            return null;
        }
    };

    $mistakes = mistakesOf(fn () => anything([new Shape('Acme', $Expectation), new Rule('a', 'Acme', $Expectation, 'So.')]));

    expect($mistakes)->toHaveCount(2)
        ->and($mistakes[0])->toStartWith('Acme.acme.unbacked expects '.Expectation::class.'@anonymous, which cannot be printed: ')->not->toContain("\0")
        ->and(new Anything)->key()->toBe('anything');
});

it('holds what is no expectation apart, for the definition to refuse', function () {
    // @phpstan-ignore argument.type (which is what is refused)
    expect(new Shape('Acme', [new HasDocblock('a'), HasDocblock::class, 5]))->expect->toHaveCount(1)->refused->toBe([HasDocblock::class, 'int']);
});
