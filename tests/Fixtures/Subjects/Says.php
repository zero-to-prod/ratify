<?php

namespace Tests\Fixtures\Subjects;

trait Says
{
    public function __toString(): string
    {
        return "{$this->word}";
    }
}
