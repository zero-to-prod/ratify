<?php

namespace Tests\Interop\Pest;

use Pest\Arch\Contracts\ArchExpectation;
use Pest\Arch\Repositories\ObjectsRepository;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeInvokable;
use Zerotoprod\Ratify\Expectations\BeOfKind;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\Extend;
use Zerotoprod\Ratify\Expectations\ExtendNothing;
use Zerotoprod\Ratify\Expectations\HaveAttributes;
use Zerotoprod\Ratify\Expectations\HaveMethods;
use Zerotoprod\Ratify\Expectations\HaveNoConstructor;
use Zerotoprod\Ratify\Expectations\HavePrefix;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\Implement;
use Zerotoprod\Ratify\Expectations\NotBeOfKind;
use Zerotoprod\Ratify\Expectations\NotExtend;
use Zerotoprod\Ratify\Expectations\NotHaveAttributes;
use Zerotoprod\Ratify\Expectations\NotHaveSuffix;
use Zerotoprod\Ratify\Expectations\NotImplement;
use Zerotoprod\Ratify\Expectations\UseTraits;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Requirement;
use Zerotoprod\Ratify\Subject;

/** Says a row in the words that Pest has. What it has none for is written, as for PHPUnit. */
final class Expects
{
    /** What Pest has an expectation of its own for, and that means the same. Its `toHavePublicMethodsBesides` does not see what is inherited. */
    public const array checks = [
        HaveAttributes::class, HaveMethods::class, HaveNoConstructor::class, HaveSuffix::class, HavePrefix::class, BeFinal::class, BeInvokable::class,
        BeOfKind::class, BeReadonly::class, NotHaveAttributes::class, NotHaveSuffix::class, NotBeOfKind::class, NotExtend::class, NotImplement::class,
        Extend::class, ExtendNothing::class, Implement::class, UseTraits::class,
    ];

    public static function that(Ratify $Ratify, Requirement $Requirement): void
    {
        $class = (string) $Requirement->Subject->class;
        $Expectation = $Requirement->Expectation;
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
            $Expectation instanceof BeFinal => $ask(expect($class)->toBeFinal()),
            $Expectation instanceof BeReadonly => $ask(expect($class)->toBeReadonly()),
            $Expectation instanceof BeInvokable => $ask(expect($class)->toBeInvokable()),
            $Expectation instanceof BeOfKind => $ask(match (true) {
                $Expectation->backedBy === 'string' => expect($class)->toBeStringBackedEnum(),
                $Expectation->backedBy === 'int' => expect($class)->toBeIntBackedEnum(),
                $Expectation->value === Kind::Class_ => expect($class)->toBeClass(),
                $Expectation->value === Kind::Interface_ => expect($class)->toBeInterface(),
                $Expectation->value === Kind::Enum => expect($class)->toBeEnum(),
                default => expect($class)->toBeTrait(),
            }),
            $Expectation instanceof NotBeOfKind => array_map(fn (Kind $Kind) => $ask(match ($Kind) {
                Kind::Class_ => expect($class)->not->toBeClass(),
                Kind::Interface_ => expect($class)->not->toBeInterface(),
                Kind::Enum => expect($class)->not->toBeEnum(),
                Kind::Trait_ => expect($class)->not->toBeTrait(),
            }), $Expectation->values),
            $Expectation instanceof HavePrefix => $ask(expect($class)->toHavePrefix($Expectation->value)),
            $Expectation instanceof HaveSuffix => $ask(expect($class)->toHaveSuffix($Expectation->value)),
            $Expectation instanceof NotHaveSuffix => array_map(fn (string $suffix) => $ask(expect($class)->not->toHaveSuffix($suffix)), $Expectation->values),
            $Expectation instanceof HaveAttributes => array_map(fn (string $name) => $ask(expect($class)->toHaveAttribute($name)), $Expectation->values),
            $Expectation instanceof NotHaveAttributes => array_map(fn (string $name) => $ask(expect($class)->not->toHaveAttribute($name)), $Expectation->values),
            $Expectation instanceof Extend => $ask(expect($class)->toExtend($Expectation->value)),
            $Expectation instanceof ExtendNothing => $ask(expect($class)->toExtendNothing()),
            $Expectation instanceof NotExtend => array_map(fn (string $name) => $ask(expect($class)->not->toExtend($name)), $Expectation->values),
            $Expectation instanceof Implement => $ask(expect($class)->toImplement($Expectation->values)),
            $Expectation instanceof NotImplement => array_map(fn (string $name) => $ask(expect($class)->not->toImplement($name)), $Expectation->values),
            $Expectation instanceof UseTraits => $ask(expect($class)->toUseTraits($Expectation->values)),
            $Expectation instanceof HaveMethods => $ask(expect($class)->toHaveMethods($Expectation->values)),
            $Expectation instanceof HaveNoConstructor => $ask(expect($class)->not->toHaveConstructor()),
            default => throw new \LogicException($Expectation::class.' is not checked.'),
        };
    }
}
