<?php

declare(strict_types=1);

namespace Dumps;

/**
 * Turns any PHP value into a safe, renderable JSON tree the desktop app draws
 * as a collapsible, type-colored structure.
 *
 * Each node is `['type' => ...]` plus type-specific fields:
 *   null/bool/int/float               → value
 *   string                            → value, length, (truncated)
 *   array                             → count, children[{key, ...node}]
 *   object                            → class, id, children[{key, ...node}]
 *   closure/resource                  → value (label)
 *   recursion/max_depth/max_items     → note
 *
 * Depth, breadth, and string length are bounded so a huge/circular structure
 * can never blow up memory or the payload.
 */
final class Cloner
{
    private const MAX_DEPTH = 8;

    private const MAX_ITEMS = 200;

    private const MAX_STRING = 20000;

    /** @param int[] $seen object ids already on the current path (recursion guard) */
    public static function clone(mixed $value, int $depth = 0, array $seen = []): array
    {
        return match (true) {
            is_null($value) => ['type' => 'null'],
            is_bool($value) => ['type' => 'bool', 'value' => $value],
            is_int($value) => ['type' => 'int', 'value' => $value],
            is_float($value) => ['type' => 'float', 'value' => self::floatValue($value)],
            is_string($value) => self::string($value),
            is_array($value) => self::array($value, $depth, $seen),
            $value instanceof \Closure => ['type' => 'closure', 'value' => 'Closure'],
            is_object($value) => self::object($value, $depth, $seen),
            is_resource($value) => ['type' => 'resource', 'value' => 'resource ('.get_resource_type($value).')'],
            default => ['type' => 'unknown', 'value' => gettype($value)],
        };
    }

    private static function string(string $value): array
    {
        $length = strlen($value);
        $truncated = $length > self::MAX_STRING;

        return array_filter([
            'type' => 'string',
            'value' => $truncated ? substr($value, 0, self::MAX_STRING) : $value,
            'length' => $length,
            'truncated' => $truncated ?: null,
        ], static fn ($v) => $v !== null);
    }

    private static function array(array $value, int $depth, array $seen): array
    {
        $node = ['type' => 'array', 'count' => count($value)];
        if ($depth >= self::MAX_DEPTH) {
            $node['note'] = 'max depth';

            return $node;
        }
        $children = [];
        $i = 0;
        foreach ($value as $key => $item) {
            if ($i++ >= self::MAX_ITEMS) {
                $children[] = ['key' => '…', 'type' => 'note', 'value' => (count($value) - self::MAX_ITEMS).' more'];
                break;
            }
            $child = self::clone($item, $depth + 1, $seen);
            $child['key'] = $key;
            $children[] = $child;
        }
        $node['children'] = $children;

        return $node;
    }

    private static function object(object $value, int $depth, array $seen): array
    {
        $id = spl_object_id($value);
        $class = $value::class;
        $node = ['type' => 'object', 'class' => $class, 'id' => $id];

        if (in_array($id, $seen, true)) {
            $node['note'] = 'recursion';

            return $node;
        }
        if ($depth >= self::MAX_DEPTH) {
            $node['note'] = 'max depth';

            return $node;
        }
        // Enums render as their case/value.
        if ($value instanceof \UnitEnum) {
            $node['note'] = $value->name;
            if ($value instanceof \BackedEnum) {
                $node['children'] = [['key' => 'value', ...self::clone($value->value, $depth + 1, $seen)]];
            }

            return $node;
        }

        $seen[] = $id;
        $children = [];
        try {
            $ref = new \ReflectionObject($value);
            $i = 0;
            foreach ($ref->getProperties() as $prop) {
                if ($i++ >= self::MAX_ITEMS) {
                    break;
                }
                // Reflection reads non-public props without setAccessible() since
                // PHP 8.1 (where it became a deprecated no-op).
                $key = $prop->getName();
                if ($prop->isStatic()) {
                    continue;
                }
                $item = $prop->isInitialized($value)
                    ? self::clone($prop->getValue($value), $depth + 1, $seen)
                    : ['type' => 'note', 'value' => 'uninitialized'];
                $item['key'] = $key;
                $item['visibility'] = self::visibility($prop);
                $children[] = $item;
            }
        } catch (\Throwable) {
            // Fall back to whatever a cast exposes.
            foreach ((array) $value as $key => $item) {
                $child = self::clone($item, $depth + 1, $seen);
                $child['key'] = is_string($key) ? trim($key, "\0") : $key;
                $children[] = $child;
            }
        }
        $node['children'] = $children;

        return $node;
    }

    private static function visibility(\ReflectionProperty $prop): string
    {
        return match (true) {
            $prop->isPrivate() => 'private',
            $prop->isProtected() => 'protected',
            default => 'public',
        };
    }

    /** JSON can't hold NaN/INF; send them as strings so nothing breaks. */
    private static function floatValue(float $value): float|string
    {
        return is_finite($value) ? $value : (string) $value;
    }
}
