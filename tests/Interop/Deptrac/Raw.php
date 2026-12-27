<?php

namespace Tests\Interop\Deptrac;

use Deptrac\Deptrac\Contract\Config\CollectorConfig;
use Deptrac\Deptrac\Contract\Config\CollectorType;

/** A collector whose value is taken as it is. Those of Deptrac escape it as for YAML, after which a `\` in a regex matches nothing. */
final class Raw extends CollectorConfig
{
    public function __construct(CollectorType $collectorType, private readonly string $value)
    {
        $this->collectorType = $collectorType;
    }

    /** @return array{value: string, type: string, private: bool} */
    public function toArray(): array
    {
        return ['value' => $this->value, 'type' => $this->collectorType->value, 'private' => $this->private];
    }
}
