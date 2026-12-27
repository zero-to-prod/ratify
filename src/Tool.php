<?php

namespace Zerotoprod\Ratify;

/** Turns contributions into the configuration of a tool. What it can do beyond that is an interface of its own. */
interface Tool extends Contribution
{
    /** @return list<class-string<Contribution>> the types that it reads. One that no tool reads is refused. ClassesIn and EveryClass are read by Ratify */
    public function reads(): array;

    /** @return array<string, mixed> its own settings by name, to show what a change does. What it leaves out is an Exclusion. What it reads is printed without it */
    public function settings(Ratify $Ratify): array;
}
