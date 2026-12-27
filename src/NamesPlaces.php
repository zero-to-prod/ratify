<?php

namespace Zerotoprod\Ratify;

/** A setting that is about places, so that one which is not there, or which no tool reads, is a problem and not silence. */
interface NamesPlaces extends Contribution
{
    /** @return list<string> those that have to be there: namespaces, classes, or paths from the root */
    public function places(): array;
}
