<?php

namespace Zerotoprod\Ratify;

use LogicException;
use Zerotoprod\Ratify\Expectations\MayNotUse;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Expectations\UsedOnlyBy;

/** One expectation that one subject is held to. */
final readonly class Bound
{
    /** What to report when it is broken: the rule, and why when that was said. */
    public string $message;

    /**
     * @param  Expectation  $Expectation  with every <Name> filled in
     * @param  string  $rule  to show, and to tell rows apart
     * @param  string|null  $because  null: the shape gives no reason
     */
    public function __construct(
        public Subject $Subject,
        public Expectation $Expectation,
        public string $rule,
        public ?string $because,
        public bool $fix,
    ) {
        $this->message = $because === null ? $rule : "$rule: $because";
    }

    /**
     * Whether MayUse or MayNotUse lets the subject use this class or function, or UsedOnlyBy lets this class use the subject. A class may always
     * use itself. What PHP itself declares is for the tool to know, and is always allowed. It looks at no code.
     *
     * @throws LogicException when what is asked is something else
     */
    public function allows(string $symbol): bool
    {
        $isNamed = fn (array $values): bool => array_any($values, fn (string $value): bool => Ratify::names($value, $symbol));

        return strcasecmp(ltrim($symbol, '\\'), (string) $this->Subject->class) === 0 || match (true) {
            $this->Expectation instanceof MayUse, $this->Expectation instanceof UsedOnlyBy => $isNamed($this->Expectation->values),
            $this->Expectation instanceof MayNotUse => ! $isNamed($this->Expectation->values),
            default => throw new LogicException("$this->rule asks ".$this->Expectation::name().', which says nothing of what is used.'),
        };
    }
}
