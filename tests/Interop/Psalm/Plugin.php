<?php

namespace Tests\Interop\Psalm;

use Psalm\Plugin\PluginEntryPointInterface;
use Psalm\Plugin\RegistrationInterface;
use SimpleXMLElement;

final class Plugin implements PluginEntryPointInterface
{
    public function __invoke(RegistrationInterface $registration, ?SimpleXMLElement $config = null): void
    {
        Asked::$definition = (string) $config?->definition;
        $registration->registerHooksFromClass(Asked::class);
    }
}
