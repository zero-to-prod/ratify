<?php

namespace Zerotoprod\Ratify;

use LogicException;
use Zerotoprod\Ratify\Expectations\BeUsedOnlyBy;
use Zerotoprod\Ratify\Expectations\NotUse;
use Zerotoprod\Ratify\Expectations\UseOnly;

/** What one subject must meet: one expectation, and why. */
final readonly class Requirement
{
    /** What to report when it is broken: who must do what, why when that was said, and the rule. */
    public string $message;

    /**
     * @param  Expectation  $Expectation  with every <Name> filled in
     * @param  string  $rule  to show, and to tell rows apart
     * @param  string|null  $because  null: the ClassesIn gives no reason
     */
    public function __construct(
        public Subject $Subject,
        public Expectation $Expectation,
        public string $rule,
        public ?string $because,
        public bool $mayAutoFix,
    ) {
        // A file that declares nothing is known by its path.
        $who = $Subject->class ?? ($Subject->kind === null ? $Subject->path : "An anonymous class in $Subject->path");
        $this->message = "$who must {$Expectation->describe()}".($because === null ? '.' : ", because: $because")." [$rule]";
    }

    /**
     * Whether UseOnly or NotUse lets the subject use this class or function, or BeUsedOnlyBy lets this class use the subject. A class may always
     * use itself. What PHP itself declares is for the tool to know, and is always allowed. It looks at no code.
     *
     * @throws LogicException when what is asked is something else
     */
    public function allows(string $symbol): bool
    {
        $isNamed = fn (array $values): bool => array_any($values, fn (string $value): bool => Ratify::nameMatches($value, $symbol));

        return strcasecmp(ltrim($symbol, '\\'), (string) $this->Subject->class) === 0 || match (true) {
            $this->Expectation instanceof UseOnly, $this->Expectation instanceof BeUsedOnlyBy => $isNamed($this->Expectation->values),
            $this->Expectation instanceof NotUse => ! $isNamed($this->Expectation->values),
            default => throw new LogicException("$this->rule asks ".$this->Expectation::name().', which says nothing of what is used.'),
        };
    }
}
