<?php

declare(strict_types=1);

namespace Dumps;

/**
 * Returned by dumps() when dumping is disabled (production, CI, anywhere the
 * dpld daemon hasn't enabled it). Every method is a no-op so chained calls and
 * `->die()` are harmless — crucially, it never terminates the process.
 */
final class NullDump
{
    public function label(string $label): self
    {
        return $this;
    }

    public function color(string $color): self
    {
        return $this;
    }

    public function screen(string $screen): self
    {
        return $this;
    }

    public function s(string $screen): self
    {
        return $this;
    }

    /** No-op — never kills production when dumping is off. */
    public function die(): void
    {
    }

    public function send(bool $blocking = false): void
    {
    }
}
