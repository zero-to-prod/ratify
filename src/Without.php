<?php

namespace Zerotoprod\Ratify;

/** What a folder above asks, and this one does not. It goes by slot. */
final readonly class Without
{
    /** @var list<class-string<Expectation>> */
    public array $of;

    /**
     * @param  class-string<Expectation>|list<class-string<Expectation>>  $of
     * @param  bool  $optional  whether it may switch nothing off, as when it is there in case a folder above comes to ask it
     */
    public function __construct(string|array $of, public string $because, public bool $optional = false)
    {
        $this->of = is_array($of) ? $of : [$of];
    }
}
