<?php

namespace Zerotoprod\Ratify;

/** What a declaration is. */
enum Kind: string
{
    case Class_ = 'class';
    case Enum = 'enum';
    case Interface_ = 'interface';
    case Trait_ = 'trait';
}
