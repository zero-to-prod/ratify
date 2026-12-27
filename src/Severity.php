<?php

namespace Zerotoprod\Ratify;

enum Severity: string
{
    case Weaker = 'weaker';

    /** It is another value, and nothing says whether that is weaker. */
    case Unknown = 'unknown';

    case Stronger = 'stronger';

    /** It asks the same, such as for another reason. */
    case Neutral = 'neutral';
}
