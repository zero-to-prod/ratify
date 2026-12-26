<?php

namespace Zerotoprod\Ratify\Selectors;

use InvalidArgumentException;
use Zerotoprod\Ratify\Kind as SubjectKind;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Subject;

/** A declaration of one of the kinds. */
final readonly class Kind implements Selector
{
    /** @var list<SubjectKind> */
    private array $Kinds;

    /** @throws InvalidArgumentException when given nothing */
    public function __construct(SubjectKind ...$Kinds)
    {
        $Kinds !== [] || throw new InvalidArgumentException(self::class.' needs a kind.');
        $this->Kinds = array_values($Kinds);
    }

    public function mentions(): array
    {
        return [];
    }

    public function captures(): array
    {
        return [];
    }

    public function bind(array $captures): static
    {
        return $this;
    }

    public function match(Subject $Subject): ?array
    {
        return in_array($Subject->kind, $this->Kinds, true) ? [] : null;
    }

    /** @return array{kind: list<string>} */
    public function jsonSerialize(): array
    {
        $kinds = array_unique(array_map(fn (SubjectKind $Kind): string => $Kind->value, $this->Kinds));
        sort($kinds, SORT_STRING);

        return ['kind' => $kinds];
    }
}
