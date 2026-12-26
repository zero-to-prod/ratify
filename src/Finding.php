<?php

namespace Zerotoprod\Ratify;

use JsonSerializable;

/** What a tool found to break a rule. */
final readonly class Finding implements JsonSerializable
{
    public function __construct(
        public string $rule,             // the rule's name
        public string $expectation,      // the short name of its class
        public string $path,             // from the root
        public ?string $symbol = null,   // what in the file, such as a class or a method
        public ?string $message = null,
        public ?int $line = null,
    ) {}

    /** What it is, so that two tools agree. Neither the message nor the line is part of it, as they change. */
    public function identity(): string
    {
        return json_encode([$this->rule, $this->expectation, $this->path, $this->symbol], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{rule: string, expectation: string, path: string, symbol: ?string, message: ?string, line: ?int} */
    public function jsonSerialize(): array
    {
        return [
            'rule' => $this->rule,
            'expectation' => $this->expectation,
            'path' => $this->path,
            'symbol' => $this->symbol,
            'message' => $this->message,
            'line' => $this->line,
        ];
    }
}
