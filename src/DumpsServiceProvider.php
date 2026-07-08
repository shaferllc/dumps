<?php

declare(strict_types=1);

namespace Dumps;

/**
 * Laravel service provider (auto-discovered). In Slice 1 it does nothing but
 * exist — the manual `dumps()` helper needs no framework wiring. Later slices
 * register the automatic captures here: DB::listen for SQL + N+1, mail/queue/
 * log listeners, HTTP client middleware, Livewire hooks, etc.
 *
 * Guarded so the class is harmless even if illuminate/support isn't installed.
 */
if (class_exists(\Illuminate\Support\ServiceProvider::class)) {
    class DumpsServiceProvider extends \Illuminate\Support\ServiceProvider
    {
        public function register(): void
        {
            // Slice 1: nothing to register.
        }

        public function boot(): void
        {
            if (! Dumps::enabled()) {
                return;
            }

            // Slice 2: stream SQL queries + detect N+1. The listener is cheap
            // and Sql::record() no-ops until watching is on (via `dumpsql()`
            // in a request, or DUMPS_SQL=1 globally).
            if (class_exists(\Illuminate\Support\Facades\DB::class)) {
                \Illuminate\Support\Facades\DB::listen(function ($query): void {
                    Sql::record(
                        $query->sql,
                        $query->bindings,
                        (float) $query->time,
                        $query->connectionName ?? 'default',
                    );
                });
            }

            // Flush N+1 warnings at the very end of the request too (register_
            // shutdown_function is also armed by Sql::watch()).
            if (method_exists($this->app, 'terminating')) {
                $this->app->terminating(fn () => Sql::finalize());
            }

            $this->captureLogs();
            $this->captureMail();
            $this->captureJobs();
            $this->captureHttp();
            $this->captureEvents();
            $this->captureGates();
            $this->captureLivewire();
        }

        /** Dispatched application events (framework events filtered out). */
        private function captureEvents(): void
        {
            try {
                \Illuminate\Support\Facades\Event::listen('*', function (string $name, array $payload): void {
                    if (! self::isAppEvent($name)) {
                        return;
                    }
                    Capture::event($name, $payload[0] ?? ($payload === [] ? null : $payload));
                });
            } catch (\Throwable) {
            }
        }

        /** Only class-based, non-framework events (skip the noise). */
        private static function isAppEvent(string $name): bool
        {
            if (! str_contains($name, '\\')) {
                return false; // string events like "eloquent.*" / "bootstrapped"
            }
            foreach (['Illuminate\\', 'Symfony\\', 'Laravel\\', 'Livewire\\', 'Dumps\\'] as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    return false;
                }
            }

            return true;
        }

        /** Gate / policy checks. */
        private function captureGates(): void
        {
            $this->listen(\Illuminate\Auth\Access\Events\GateEvaluated::class, function ($e): void {
                $user = $e->user ?? null;
                $userId = is_object($user) && method_exists($user, 'getAuthIdentifier')
                    ? (string) $user->getAuthIdentifier() : null;
                Capture::gate((string) $e->ability, (bool) $e->result, $userId, is_array($e->arguments) ? $e->arguments : []);
            });
        }

        /** Livewire component state on dehydrate (v3). Best-effort. */
        private function captureLivewire(): void
        {
            if (! class_exists(\Livewire\Livewire::class)) {
                return;
            }
            try {
                \Livewire\Livewire::listen('component.dehydrate', function ($component): void {
                    if (! is_object($component)) {
                        return;
                    }
                    $name = method_exists($component, 'getName') ? $component->getName() : $component::class;
                    $props = method_exists($component, 'all') ? $component->all()
                        : (method_exists($component, 'getPublicPropertiesDefinedBySubClass')
                            ? $component->getPublicPropertiesDefinedBySubClass() : []);
                    Capture::livewire((string) $name, is_array($props) ? $props : []);
                });
            } catch (\Throwable) {
            }
        }

        /** Log::info/error/… writes. */
        private function captureLogs(): void
        {
            $this->listen(\Illuminate\Log\Events\MessageLogged::class, function ($e): void {
                Capture::log((string) $e->level, (string) $e->message, is_array($e->context) ? $e->context : []);
            });
        }

        /** Sent emails (Symfony Mime). */
        private function captureMail(): void
        {
            $this->listen(\Illuminate\Mail\Events\MessageSent::class, function ($e): void {
                $email = (isset($e->sent) && is_object($e->sent) && method_exists($e->sent, 'getOriginalMessage'))
                    ? $e->sent->getOriginalMessage()
                    : ($e->message ?? null);
                if (! $email instanceof \Symfony\Component\Mime\Email) {
                    return;
                }
                $addrs = static fn (array $list): array => array_map(static fn ($a) => $a->toString(), $list);
                $html = $email->getHtmlBody();
                $text = $email->getTextBody();
                Capture::mail(
                    (string) $email->getSubject(),
                    $addrs($email->getFrom()),
                    $addrs($email->getTo()),
                    $addrs($email->getCc()),
                    $addrs($email->getBcc()),
                    is_string($html) ? $html : null,
                    is_string($text) ? $text : null,
                );
            });
        }

        /** Queued / processed / failed jobs. */
        private function captureJobs(): void
        {
            $this->listen(\Illuminate\Queue\Events\JobQueued::class, function ($e): void {
                $job = $e->job ?? null;
                $name = is_string($job) ? $job : (is_object($job) ? $job::class : 'job');
                Capture::job($name, $e->connectionName ?? null, null, 'queued');
            });
            $this->listen(\Illuminate\Queue\Events\JobProcessed::class, function ($e): void {
                Capture::job($e->job->resolveName(), $e->connectionName ?? null, $e->job->getQueue(), 'processed');
            });
            $this->listen(\Illuminate\Queue\Events\JobFailed::class, function ($e): void {
                Capture::job($e->job->resolveName(), $e->connectionName ?? null, $e->job->getQueue(), 'failed');
            });
        }

        /** Outgoing HTTP-client responses. */
        private function captureHttp(): void
        {
            $this->listen(\Illuminate\Http\Client\Events\ResponseReceived::class, function ($e): void {
                Capture::http($e->request->method(), $e->request->url(), $e->response->status());
            });
        }

        /** Register a listener only if the event class exists; never throw. */
        private function listen(string $event, callable $handler): void
        {
            if (! class_exists($event)) {
                return;
            }
            \Illuminate\Support\Facades\Event::listen($event, function (...$args) use ($handler): void {
                try {
                    $handler(...$args);
                } catch (\Throwable) {
                    // Debug capture must never break the app.
                }
            });
        }
    }
} else {
    class DumpsServiceProvider
    {
    }
}
