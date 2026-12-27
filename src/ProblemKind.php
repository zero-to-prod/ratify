<?php

namespace Zerotoprod\Ratify;

enum ProblemKind: string
{
    /** A rule that asks nothing of anything. */
    case DeadRule = 'deadRule';

    /** A file in no folder of a Covers. */
    case Uncovered = 'uncovered';

    /** A place that the definition names, and that is not there. */
    case MissingFolder = 'missingFolder';

    /** A folder of a Covers without files. */
    case EmptyFolder = 'emptyFolder';

    /** A class that a Covers, an Except or a selector names, and that has no file. */
    case MissingClass = 'missingClass';

    /** An exemption that changes nothing that any class is asked. */
    case UnusedExemption = 'unusedExemption';

    /** What a shape excepts, and that changes nothing, or leaves nothing of the shape. */
    case UnusedExcept = 'unusedExcept';

    /** What a shape is without, and that no class is asked less for. */
    case UnusedWithout = 'unusedWithout';

    /** It cannot be said what a class is asked. */
    case Undecided = 'undecided';

    /** Something is asked where no tool that checks it looks, or can be broken where none does. */
    case Unreached = 'unreached';

    /** A class is asked two things that cannot both hold. */
    case Contradiction = 'contradiction';
}
