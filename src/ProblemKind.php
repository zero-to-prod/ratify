<?php

namespace Zerotoprod\Ratify;

enum ProblemKind: string
{
    /** A rule that asks nothing of anything. */
    case DeadRule = 'deadRule';

    /** A file in no folder of a CodeLivesIn. */
    case StrayFile = 'strayFile';

    /** A place that the definition names, and that is not there. */
    case MissingFolder = 'missingFolder';

    /** A folder of a CodeLivesIn without files. */
    case EmptyFolder = 'emptyFolder';

    /** A class that a CodeLivesIn, an Except, a selector or an expectation names, and that has no file. */
    case MissingClass = 'missingClass';

    /** An exemption that changes nothing that any class is asked, or an allowance (mayMatchNothing, mayBeMissing or mayChangeNothing) that allows nothing the project needs. */
    case UnusedExemption = 'unusedExemption';

    /** What a ClassesIn excepts, and that changes nothing, or leaves nothing of the ClassesIn. */
    case UnusedExcept = 'unusedExcept';

    /** What a ClassesIn says that its classes need not, and that no class is asked less for. */
    case UnusedNeedNot = 'unusedNeedNot';

    /** It cannot be said what a class is asked. */
    case Undecided = 'undecided';

    /** Something is asked where no tool that checks it looks, or can be broken where none does. */
    case Unchecked = 'unchecked';

    /** A class is asked two things that cannot both hold. */
    case Contradiction = 'contradiction';
}
