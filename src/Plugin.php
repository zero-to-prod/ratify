<?php

namespace Zerotoprod\Ratify;

/**
 * Anything that a definition registers: a tool, a contribution that a tool reads, or a preset, which only brings others.
 * It is a value, and does nothing when it is read.
 */
interface Plugin
{
    /** @return list<Plugin> what it brings with it. Most bring nothing */
    public function plugins(): array;
}
