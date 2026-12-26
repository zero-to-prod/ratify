<?php

namespace Tests\Fixtures\Subjects;

abstract class Base implements Branch
{
    use Outer;

    public function count(): int
    {
        return 0;
    }
}
