<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;

final class MultiValueFilter
{
    /**
     * @return list<string>
     */
    public static function strings(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $items = is_array($raw) ? $raw : [$raw];
        $clean = [];

        foreach ($items as $item) {
            if (! is_scalar($item)) {
                continue;
            }
            $value = trim((string) $item);
            if ($value !== '' && ! in_array($value, $clean, true)) {
                $clean[] = $value;
            }
        }

        return $clean;
    }

    /**
     * @return list<int>
     */
    public static function positiveInts(mixed $raw): array
    {
        $ints = [];

        foreach (self::strings($raw) as $item) {
            $parsed = filter_var($item, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($parsed !== false && ! in_array((int) $parsed, $ints, true)) {
                $ints[] = (int) $parsed;
            }
        }

        return $ints;
    }

    /**
     * Preserve a scalar for single-value URLs and an array for multi-select values.
     *
     * @template T
     *
     * @param  list<T>  $values
     * @return T|list<T>|null
     */
    public static function collapse(array $values): mixed
    {
        return match (count($values)) {
            0 => null,
            1 => $values[0],
            default => $values,
        };
    }

    private const MAX_FILTER_ITEMS = 50;

    /**
     * Validate a single value or list of values while keeping errors on the top-level attribute key.
     *
     * @param  list<mixed>  $itemRules
     * @return \Closure(string, mixed, \Closure(string): void): void
     */
    public static function eachItemRule(array $itemRules, string $attributeLabel): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($itemRules, $attributeLabel): void {
            if ($value === null || $value === '' || $value === []) {
                return;
            }

            $items = is_array($value) ? $value : [$value];
            $seen = [];

            foreach ($items as $item) {
                if ($item === null || $item === '') {
                    continue;
                }

                if (is_scalar($item)) {
                    $dedupeKey = (string) $item;
                    if (isset($seen[$dedupeKey])) {
                        continue;
                    }
                    $seen[$dedupeKey] = true;
                    if (count($seen) > self::MAX_FILTER_ITEMS) {
                        $fail(__('Too many :attribute values were supplied.', ['attribute' => $attributeLabel]));

                        return;
                    }
                }

                $check = Validator::make(
                    ['value' => $item],
                    ['value' => $itemRules],
                    [],
                    ['value' => $attributeLabel]
                );

                if ($check->fails()) {
                    $fail((string) $check->errors()->first('value'));

                    return;
                }
            }
        };
    }

    /**
     * Return query parameters with a single value removed from a scalar or array key.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public static function withoutValue(array $query, string $key, ?string $value = null): array
    {
        unset($query['page']);

        if (! array_key_exists($key, $query)) {
            return $query;
        }

        if ($value === null || ! is_array($query[$key])) {
            unset($query[$key]);

            return $query;
        }

        $remaining = array_values(array_filter(
            $query[$key],
            static fn ($item) => (string) $item !== $value
        ));

        if ($remaining === []) {
            unset($query[$key]);
        } elseif (count($remaining) === 1) {
            $query[$key] = $remaining[0];
        } else {
            $query[$key] = $remaining;
        }

        return $query;
    }
}
