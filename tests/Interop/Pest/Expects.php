<?php

namespace Tests\Interop\Pest;

use Pest\Arch\Contracts\ArchExpectation;
use Pest\Arch\Repositories\ObjectsRepository;
use Zerotoprod\Ratify\Bound;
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
use Zerotoprod\Ratify\Expectations\MustExtend;
use Zerotoprod\Ratify\Expectations\MustImplement;
use Zerotoprod\Ratify\Expectations\UsesTraits;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Subject;

/** Says a row in the words that Pest has. What it has none for is written, as for PHPUnit. */
final class Expects
{
    /** What Pest has an expectation of its own for, and that means the same. Its `toHavePublicMethodsBesides` does not see what is inherited. */
    public const array checks = [
        HasAttributes::class, HasMethods::class, HasNoConstructor::class, HasSuffix::class, IsFinal::class, IsInvokable::class,
        IsKind::class, IsReadonly::class, LacksAttributes::class, LacksSuffix::class, MayNotBeKind::class, MayNotExtend::class, MayNotImplement::class,
        MustExtend::class, MustImplement::class, UsesTraits::class,
    ];

    public static function that(Ratify $Ratify, Bound $Bound): void
    {
        $class = (string) $Bound->Subject->class;
        $Expectation = $Bound->Expectation;
        // Of nothing, everything is true.
        ObjectsRepository::getInstance()->allByNamespace($class) !== [] || throw new \LogicException("$class is not found by Pest, which would pass it.");
        // Pest takes a name for a folder too, so that a class would be held to what is below it.
        $others = array_values(array_filter(
            array_map(fn (Subject $Subject): string => (string) $Subject->class, $Ratify->Subjects->all()),
            fn (string $other): bool => $other !== $class && str_starts_with($other, $class),
        ));
        // It is checked when it is let go of, which is at the end of this.
        $ask = function (ArchExpectation $Arch) use ($others): void {
            $others === [] || $Arch->ignoring($others);
        };

        match (true) {
            $Expectation instanceof IsFinal => $ask(expect($class)->toBeFinal()),
            $Expectation instanceof IsReadonly => $ask(expect($class)->toBeReadonly()),
            $Expectation instanceof IsInvokable => $ask(expect($class)->toBeInvokable()),
            $Expectation instanceof IsKind => $ask(match (true) {
                $Expectation->backing === 'string' => expect($class)->toBeStringBackedEnum(),
                $Expectation->backing === 'int' => expect($class)->toBeIntBackedEnum(),
                $Expectation->value === Kind::Class_ => expect($class)->toBeClass(),
                $Expectation->value === Kind::Interface_ => expect($class)->toBeInterface(),
                $Expectation->value === Kind::Enum => expect($class)->toBeEnum(),
                default => expect($class)->toBeTrait(),
            }),
            $Expectation instanceof MayNotBeKind => array_map(fn (Kind $Kind) => $ask(match ($Kind) {
                Kind::Class_ => expect($class)->not->toBeClass(),
                Kind::Interface_ => expect($class)->not->toBeInterface(),
                Kind::Enum => expect($class)->not->toBeEnum(),
                Kind::Trait_ => expect($class)->not->toBeTrait(),
            }), $Expectation->values),
            $Expectation instanceof HasSuffix => $ask(expect($class)->toHaveSuffix($Expectation->value)),
            $Expectation instanceof LacksSuffix => array_map(fn (string $suffix) => $ask(expect($class)->not->toHaveSuffix($suffix)), $Expectation->values),
            $Expectation instanceof HasAttributes => array_map(fn (string $name) => $ask(expect($class)->toHaveAttribute($name)), $Expectation->values),
            $Expectation instanceof LacksAttributes => array_map(fn (string $name) => $ask(expect($class)->not->toHaveAttribute($name)), $Expectation->values),
            $Expectation instanceof MustExtend => $ask($Expectation->value === null ? expect($class)->toExtendNothing() : expect($class)->toExtend($Expectation->value)),
            $Expectation instanceof MayNotExtend => array_map(fn (string $name) => $ask(expect($class)->not->toExtend($name)), $Expectation->values),
            $Expectation instanceof MustImplement => $ask(expect($class)->toImplement($Expectation->values)),
            $Expectation instanceof MayNotImplement => array_map(fn (string $name) => $ask(expect($class)->not->toImplement($name)), $Expectation->values),
            $Expectation instanceof UsesTraits => $ask(expect($class)->toUseTraits($Expectation->values)),
            $Expectation instanceof HasMethods => $ask(expect($class)->toHaveMethods($Expectation->values)),
            $Expectation instanceof HasNoConstructor => $ask(expect($class)->not->toHaveConstructor()),
            default => throw new \LogicException($Expectation::class.' is not checked.'),
        };
    }
}
