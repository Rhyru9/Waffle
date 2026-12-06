<?php

namespace Waffle\Laravel;

/** Hasil Firewall::evaluate(). action: allow | flag | block | ban. */
final class Verdict
{
    public function __construct(
        public readonly string $action,
        public readonly string $reason = '',
        public readonly int $score = 0,
        public readonly ?string $class = null,
        public readonly array $findings = [],
        public readonly ?int $eventId = null,
        public readonly ?string $would = null,
        public readonly ?int $banId = null,
        public readonly ?int $status = null, // null = config waffle.response.status (403); 429 untuk rate limit
    ) {
    }

    public static function allow(): self
    {
        return new self('allow');
    }

    public static function banned(array $ban): self
    {
        return new self('block', 'ip di-ban: '.$ban['reason'], banId: $ban['id']);
    }

    public function blocks(): bool
    {
        return $this->action === 'block' || $this->action === 'ban';
    }
}
