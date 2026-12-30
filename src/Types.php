<?php

namespace Zerotoprod\Ratify;

/**
 * What the contributions of a definition are, by the type asked of them, for as long as it is asked.
 *
 * @internal
 */
final class Types
{
    /** @var array<string, list<Contribution>> */
    private array $all = [];

    /** @var array<string, list<Contribution>> */
    private array $own = [];

    /**
     * @param  list<Contribution>  $contributions
     * @param  list<Given>  $given
     */
    public function __construct(private readonly array $contributions, private readonly array $given) {}

    /**
     * @template T of object
     *
     * @param  class-string<T>  $type
     * @return list<T>
     */
    public function all(string $type): array
    {
        $this->all[$type] ??= array_values(array_filter($this->contributions, fn (Contribution $Contribution): bool => $Contribution instanceof $type));

        /** @var list<T> */
        return $this->all[$type];
    }

    /**
     * @template T of Contribution
     *
     * @param  class-string<T>  $type
     * @return list<T>
     */
    public function own(string $type): array
    {
        $this->own[$type] ??= array_values(array_filter(
            array_map(fn (Given $Given): Contribution => $Given->Contribution, array_filter($this->given, fn (Given $Given): bool => in_array([], $Given->paths, true))),
            fn (Contribution $Contribution): bool => $Contribution instanceof $type,
        ));

        /** @var list<T> */
        return $this->own[$type];
    }
}
