<?php

namespace Zerotoprod\Ratify;

use Closure;

/** What a preset brings only when the project has one of the tools. The classes it names need not be installed, as nothing asks for them otherwise. */
final readonly class WhenUsing
{
    /**
     * @param  class-string<Tool>|list<class-string<Tool>>  $tools
     * @param  Closure(): list<Contribution|Preset|WhenUsing|Replace|Omit>  $define  it may not bring a tool
     */
    public function __construct(public string|array $tools, public Closure $define) {}
}
