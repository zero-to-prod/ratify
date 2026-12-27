<?php

namespace Zerotoprod\Ratify;

/**
 * Brings others. It may change what it brings itself, and nothing else: not what the definition says, or another preset. What is exempt and
 * what is accounted for is for the definition to say. What differs by project is an argument of its constructor.
 */
interface Preset
{
    /** @return list<Contribution|Preset|WhenUsing|Replace|Omit> a Replace or Omit reaches only what is brought here */
    public function define(): array;
}
