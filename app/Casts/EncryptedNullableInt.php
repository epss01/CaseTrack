<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * @implements CastsAttributes<?int, int|string|null>
 */
class EncryptedNullableInt implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $plain = Crypt::decryptString((string) $value);

        return $plain === '' ? null : (int) $plain;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return Crypt::encryptString((string) $value);
        }

        if (is_string($value) && preg_match('/^-?\d+$/D', $value) === 1) {
            return Crypt::encryptString((string) (int) $value);
        }

        throw new InvalidArgumentException("Attribute [{$key}] must be an integer or null.");
    }
}
