<?php

namespace Tests\Fixtures;

/** The folders of project/. */
enum Layer: string
{
    case rules = 'Acme\Rules';
    case calls = 'Acme\Integrations\<System>\Read';
}
