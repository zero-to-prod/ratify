<?php

namespace Zerotoprod\Ratify;

/** The subjects of a project. */
interface Subjects
{
    /** @return list<Subject> every subject of the scanned paths, by path and then line */
    public function all(): array;

    /** Any class, such as one that a subject refers to. Null when nothing is found for it. */
    public function of(string $class): ?Subject;
}
