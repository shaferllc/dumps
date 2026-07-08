# shaferllc/dumps

Dump PHP values to the **Dply Local** desktop app — a native, zero-config
debugger for your `.test` sites (a LaraDumps-style tool built into DplyLocal).

```php
dumps($user);                                  // dump anything
dumps($request->all())->label('input');        // labelled
dumps($order)->color('red')->screen('checkout');
dumpsd($debug);                                // dump and die

ds($x);  dsd($x);                              // LaraDumps-compatible aliases
```

## Zero config

When a site is served by the `dpld` daemon, it injects `DUMPS_ENABLED`,
`DUMPS_HOST`, and `DUMPS_PORT` into the environment automatically — so
`dumps()` just works, with no config file. Anywhere those aren't set
(production, CI, a remote server) `dumps()` is a **complete no-op**, so it's
safe to leave calls in your code.

## Install

Once published to Packagist:

```bash
composer require --dev shaferllc/dumps
```

**Before it's published** (or to use your local checkout), add a path repository
to your project's `composer.json`:

```json
"repositories": [
    { "type": "path", "path": "../dumps" }
],
"require-dev": {
    "shaferllc/dumps": "*"
}
```

Then `composer require --dev shaferllc/dumps`. Laravel auto-discovers the
service provider; plain PHP works via the global helpers with no setup.

## API

```php
dumps($x)->label('cart')->color('red')->screen('api'); // fluent
dumpsd($x);                       // dump & die
dumps($before, $after)->diff();   // show the delta
dumps_pause($state);              // breakpoint — blocks until you Continue
dumpsql();                        // capture SQL queries + N+1 for this request
dumps_time('load'); /* … */ dumps_time('load');  // stopwatch
```

Auto-captured (Laravel, when enabled): SQL queries + N+1, logs, mail, jobs,
HTTP-client calls, events, gate/policy checks, and Livewire component state.

## How it works

`dumps($x)` clones the value into a safe, typed tree (bounded depth/breadth),
tags it with the originating site (`HTTP_HOST`) and the `file:line` it was
called from, and POSTs it to the daemon's dumps receiver. The DplyLocal app
streams it live into its **Dumps** panel, where you get a collapsible,
type-colored view and can jump to the source line in your editor.

## License

MIT.
