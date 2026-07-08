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

```bash
composer require --dev shaferllc/dumps
```

Laravel auto-discovers the service provider. Plain PHP works via the global
helpers with no setup.

## How it works

`dumps($x)` clones the value into a safe, typed tree (bounded depth/breadth),
tags it with the originating site (`HTTP_HOST`) and the `file:line` it was
called from, and POSTs it to the daemon's dumps receiver. The DplyLocal app
streams it live into its **Dumps** panel, where you get a collapsible,
type-colored view and can jump to the source line in your editor.

## License

MIT.
