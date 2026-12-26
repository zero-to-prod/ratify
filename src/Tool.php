<?php

namespace Zerotoprod\Ratify;

/** Turns contributions into the configuration of a tool. What it can do beyond that is an interface of its own. */
interface Tool extends Contribution
{
    /** @return list<class-string<Contribution>> the types that it reads. One that no tool reads is refused */
    public function reads(): array;

    /** @return array<string, mixed> its settings with what it reads, by name, to show what a change does */
    public function settings(Architecture $Architecture): array;

    /** @return list<string> the settings that say what it leaves out, so that more of them is weaker */
    public function exclusions(): array;
}
