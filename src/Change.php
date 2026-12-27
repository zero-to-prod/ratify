<?php

namespace Zerotoprod\Ratify;

use Stringable;

/** One thing that differs between two definitions. */
final readonly class Change implements Stringable
{
    /**
     * @param  string  $subject  what changed, such as a rule and its key, or a class and what it is asked
     * @param  string|null  $path  the file, when it is of one
     * @param  string|null  $before  null: it is new
     * @param  string|null  $after  null: it is gone
     */
    public function __construct(public Severity $severity, public string $subject, public ?string $path, public ?string $before, public ?string $after) {}

    public function __toString(): string
    {
        $subject = $this->path === null ? $this->subject : "$this->subject in $this->path";

        return match (true) {
            $this->before === null => "$subject is new: $this->after",
            $this->after === null => "$subject is gone, and was $this->before",
            default => "$subject was $this->before, and is $this->after",
        };
    }
}
