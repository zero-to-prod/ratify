<?php

namespace Tests\Fixtures;

use Zerotoprod\Ratify\Adapter;
use Zerotoprod\Ratify\Architecture;
use Zerotoprod\Ratify\Coverage;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Expectations\ParametersInjected;
use Zerotoprod\Ratify\Expectations\ParametersOrdered;
use Zerotoprod\Ratify\MustAgree;
use Zerotoprod\Ratify\OwnsRules;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Tool;

/** A tool that holds classes to shapes, and has rules that can be off. */
final readonly class Checker implements Adapter, OwnsRules
{
    use MustAgree;

    /**
     * @param  list<string>  $paths
     * @param  list<string>  $skip
     * @param  list<string>  $roots
     */
    public function __construct(private array $paths, private array $skip = [], private array $roots = []) {}

    public function plugins(): array
    {
        return [];
    }

    public function key(): string
    {
        return 'checker';
    }

    public function settings(Architecture $Architecture): array
    {
        return ['paths' => $this->paths, 'skip' => $this->skip, 'roots' => $this->roots, 'rules' => self::rules($Architecture)];
    }

    public function reads(): array
    {
        return [CheckerRule::class, Shape::class, Rule::class, Coverage::class];
    }

    public function supports(Rule $Rule, Expectation $Expectation): bool
    {
        return $Expectation instanceof IsFinal || $Expectation instanceof HasSuffix || $Expectation instanceof MayUse
            || $Expectation instanceof ParametersInjected || $Expectation instanceof ParametersOrdered;
    }

    public function exclusions(): array
    {
        return ['skip'];
    }

    public function owns(string $rule, Architecture $Architecture): bool
    {
        return isset(self::rules($Architecture)[$rule]);
    }

    /** @return array<string, array<string, mixed>> */
    private static function rules(Architecture $Architecture): array
    {
        $rules = [];

        foreach ($Architecture->PluginSet->read(CheckerRule::class) as $CheckerRule) {
            $rules[$CheckerRule->key()] = $CheckerRule->options;
        }

        return $rules;
    }
}
