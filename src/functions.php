<?php
declare(strict_types=1);

use NiceYu\UniqueCode\UniqueCode;

if (!function_exists('unique_encode')) {
    /**
     * Encode an id into a unique code.
     *
     * @param int                       $id     Non-negative id to encode.
     * @param array<string, mixed>|null $config Optional configuration overrides
     *                                           (seed_number, dictionaries, complement, max).
     * @return string|null The code, or null when the id exceeds the capacity.
     */
    function unique_encode(int $id, ?array $config = null): ?string
    {
        return UniqueCode::encode($id, $config ?? []);
    }
}

if (!function_exists('unique_decode')) {
    /**
     * Decode a code back into its original id.
     *
     * @param string                    $code
     * @param array<string, mixed>|null $config Optional configuration overrides.
     * @return int
     */
    function unique_decode(string $code, ?array $config = null): int
    {
        return UniqueCode::decode($code, $config ?? []);
    }
}

if (!function_exists('unique_try_decode')) {
    /**
     * Decode a code, returning null instead of throwing on invalid input.
     *
     * @param string                    $code
     * @param array<string, mixed>|null $config Optional configuration overrides.
     * @return int|null
     */
    function unique_try_decode(string $code, ?array $config = null): ?int
    {
        return UniqueCode::tryDecode($code, $config ?? []);
    }
}

if (!function_exists('unique_config')) {
    /**
     * Read or update the global configuration.
     *
     * Calling it without arguments returns the current configuration. Calling
     * it with an array applies only the given keys and returns the merged
     * configuration.
     *
     * @param array<string, mixed>|null $config
     * @return array{seed_number: int, dictionaries: array<int, string>, complement: array<int, string>, max: int}
     */
    function unique_config(?array $config = null): array
    {
        if ($config !== null) {
            UniqueCode::configure($config);
        }

        return UniqueCode::getConfig();
    }
}

if (!function_exists('unique_capacity')) {
    /**
     * Maximum number of ids the given configuration can represent.
     *
     * Valid ids are 0 through unique_capacity() - 1.
     *
     * @param array<string, mixed>|null $config Optional configuration overrides.
     * @return int
     */
    function unique_capacity(?array $config = null): int
    {
        return UniqueCode::capacity($config ?? []);
    }
}

if (!function_exists('unique_reset')) {
    /**
     * Restore the default configuration.
     */
    function unique_reset(): void
    {
        UniqueCode::reset();
    }
}
