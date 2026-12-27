<?php

namespace Tests\Interop\PhpStan;

use PHPStan\Analyser\ResultCache\ResultCacheValueExtension;
use Zerotoprod\Ratify\Ratify;

/** Has PHPStan look again at each class when the definition is another. */
final class Fingerprint implements ResultCacheValueExtension
{
    public function getValue(string $key): string
    {
        return Ratify::load($key)->fingerprint();
    }

    public function keyToResultCache(string $key): string
    {
        return $key;
    }

    public function keyFromResultCache(string $storedKey): string
    {
        return $storedKey;
    }
}
