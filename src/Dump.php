<?php

declare(strict_types=1);

namespace Dumps;

/**
 * A fluent dump handle. Values are cloned into a renderable tree up front;
 * modifiers (label/color/screen) are applied, and the payload is sent once —
 * on `__destruct`, i.e. at the end of the statement — so a chain like
 * `dumps($x)->label('y')` produces a single payload with the label attached.
 */
final class Dump
{
    private array $values;

    private array $meta = [];

    private bool $sent = false;

    public function __construct(array $values, private string $file, private int $line)
    {
        $this->values = array_map(static fn ($v) => Cloner::clone($v), $values);
    }

    public function label(string $label): self
    {
        $this->meta['label'] = $label;

        return $this;
    }

    public function color(string $color): self
    {
        $this->meta['color'] = $color;

        return $this;
    }

    public function screen(string $screen): self
    {
        $this->meta['screen'] = $screen;

        return $this;
    }

    /** Alias for screen(). */
    public function s(string $screen): self
    {
        return $this->screen($screen);
    }

    /** Mark this dump as a diff of its two values (the app renders the delta). */
    public function diff(): self
    {
        $this->meta['diff'] = true;

        return $this;
    }

    /**
     * Breakpoint: send now and BLOCK the request until you click Continue in
     * the app (or it times out). Returns after resume; if you click Stop, the
     * request is terminated. A no-op when dumps are disabled.
     */
    public function pause(): void
    {
        if ($this->sent) {
            return;
        }
        $token = bin2hex(random_bytes(8));
        $this->meta['pause'] = true;
        $this->meta['token'] = $token;
        $this->send(true); // deliver before blocking

        $action = Dumps::awaitResume($token);
        if ($action === 'stop') {
            exit(1);
        }
    }

    /** Send now (blocking) and terminate — dump-and-die. */
    public function die(): void
    {
        $this->send(true);
        exit(1);
    }

    /** Force the send (normally happens on destruct). */
    public function send(bool $blocking = false): void
    {
        if ($this->sent) {
            return;
        }
        $this->sent = true;
        Dumps::transmit($this->payload(), $blocking);
    }

    public function __destruct()
    {
        $this->send(false);
    }

    private function payload(): array
    {
        return array_merge($this->meta, [
            'type' => 'dump',
            'site' => $this->site(),
            'context' => PHP_SAPI === 'cli' ? 'cli' : 'web',
            'file' => $this->file,
            'line' => $this->line,
            'values' => $this->values,
        ]);
    }

    /** Originating site (host) so the app can group dumps by app. */
    private function site(): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? null;
        if (is_string($host) && $host !== '') {
            return strtok($host, ':'); // strip any :port
        }

        return PHP_SAPI === 'cli' ? 'cli' : 'unknown';
    }
}
