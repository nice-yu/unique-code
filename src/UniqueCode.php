<?php
declare(strict_types=1);

namespace NiceYu\UniqueCode;

use InvalidArgumentException;

/**
 * Reversible, configuration-driven unique code generator.
 *
 * The code produced for an id is deterministic for a given configuration:
 * encoding the same id twice yields the same code, and the code can always be
 * decoded back to the original id as long as the same configuration is used.
 */
class UniqueCode
{
    /**
     * Seed number used when shuffling the dictionaries.
     *
     * A value of 0 means "derive the seed automatically from the current
     * system", which is handy for a single machine but must be replaced by an
     * explicit value when codes are shared between servers.
     */
    private const DEFAULT_SEED_NUMBER = 0;

    /**
     * 26 letters + 10 digits - 4 confusing characters - 2 delimiter characters = 30 characters.
     *
     * Removed confusing characters (0 O 1 I) and kept Y Z as delimiters.
     *
     * @var array<int, string>
     */
    private const DEFAULT_DICTIONARIES = [
        '2', '3', '4', '5', '6', '7', '8', '9',
        'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H',
        'J', 'K', 'L', 'M', 'N', 'P', 'Q', 'R',
        'S', 'T', 'U', 'V', 'W', 'X',
    ];

    /**
     * Characters used to mark the end of the meaningful part of a code.
     *
     * @var array<int, string>
     */
    private const DEFAULT_COMPLEMENT = ['Y', 'Z'];

    /**
     * Length of the generated code.
     */
    private const DEFAULT_MAX = 6;

    /**
     * @var int
     */
    private static int $seedNumber = self::DEFAULT_SEED_NUMBER;

    /**
     * @var array<int, string>
     */
    private static array $dictionaries = self::DEFAULT_DICTIONARIES;

    /**
     * @var array<int, string>
     */
    private static array $complement = self::DEFAULT_COMPLEMENT;

    /**
     * @var int
     */
    private static int $max = self::DEFAULT_MAX;

    /**
     * Cache of shuffled dictionaries, keyed by seed and dictionary content.
     *
     * @var array<string, array<int, string>>
     */
    private static array $alphabetCache = [];

    /**
     * Cached system-derived seed.
     *
     * @var int|null
     */
    private static ?int $autoSeed = null;

    /**
     * Encode an id into a unique code.
     *
     * @param int                  $id     Non-negative id to encode.
     * @param array<string, mixed> $config Optional configuration overrides
     *                                     (seed_number, dictionaries, complement, max).
     * @return string|null The code, or null when the id exceeds the capacity.
     * @throws InvalidArgumentException When the id or configuration is invalid.
     */
    public static function encode(int $id, array $config = []): ?string
    {
        if ($id < 0) {
            throw new InvalidArgumentException('The id must be greater than or equal to 0.');
        }

        $config = self::resolveConfig($config);
        if ($id >= $config['capacity']) {
            return null;
        }

        $seed = self::effectiveSeed($config['seed_number']);
        $alphabet = self::alphabet($seed, $config['dictionaries']);
        $base = count($alphabet);

        /** Convert the id to the configured base, least significant digit first. */
        $payload = '';
        $value = $id;
        do {
            $payload .= $alphabet[$value % $base];
            $value = intdiv($value, $base);
        } while ($value > 0);

        /** A payload that already fills the code needs no delimiter or filler. */
        if (strlen($payload) >= $config['max']) {
            return $payload;
        }

        $code = $payload . self::delimiter($seed, $id, $config['complement']);
        $fillerLength = $config['max'] - strlen($code);

        for ($position = 0; $position < $fillerLength; $position++) {
            $index = self::randomInt($seed, 'filler|' . $id, $position, $base - 1);
            $code .= $alphabet[$index];
        }

        return $code;
    }

    /**
     * Decode a code back into its original id.
     *
     * @param string               $code   Code produced by {@see self::encode()}.
     * @param array<string, mixed> $config Optional configuration overrides.
     * @return int The original id.
     * @throws InvalidArgumentException When the code or configuration is invalid.
     */
    public static function decode(string $code, array $config = []): int
    {
        $config = self::resolveConfig($config);

        if ($code === '') {
            throw new InvalidArgumentException('The code must not be empty.');
        }

        if (strlen($code) !== $config['max']) {
            throw new InvalidArgumentException(sprintf(
                'The code must be exactly %d characters long, %d given.',
                $config['max'],
                strlen($code)
            ));
        }

        $seed = self::effectiveSeed($config['seed_number']);
        $alphabet = self::alphabet($seed, $config['dictionaries']);
        $indexes = array_flip($alphabet);
        $base = count($alphabet);

        /**
         * Everything before the first delimiter character is the meaningful
         * payload; the rest is filler and carries no information.
         */
        $payloadLength = strcspn($code, implode('', $config['complement']));

        $value = 0;
        $power = 1;
        for ($position = 0; $position < $payloadLength; $position++) {
            $symbol = $code[$position];
            if (!isset($indexes[$symbol])) {
                throw new InvalidArgumentException(sprintf(
                    'The code contains the invalid character "%s" at position %d.',
                    $symbol,
                    $position
                ));
            }

            $value += $indexes[$symbol] * $power;
            if ($position + 1 < $payloadLength) {
                $power *= $base;
            }
        }

        return $value;
    }

    /**
     * Decode a code, returning null instead of throwing on invalid input.
     *
     * @param string               $code
     * @param array<string, mixed> $config Optional configuration overrides.
     * @return int|null
     */
    public static function tryDecode(string $code, array $config = []): ?int
    {
        try {
            return self::decode($code, $config);
        } catch (InvalidArgumentException $exception) {
            return null;
        }
    }

    /**
     * Maximum number of ids (capacity) for the given configuration.
     *
     * Valid ids are 0 through capacity() - 1.
     *
     * @param array<string, mixed> $config Optional configuration overrides.
     * @throws InvalidArgumentException When the configuration is invalid.
     */
    public static function capacity(array $config = []): int
    {
        $config = self::resolveConfig($config);

        return $config['capacity'];
    }

    /**
     * The effective (shuffled) dictionary used to build codes.
     *
     * @param array<string, mixed> $config Optional configuration overrides.
     * @return array<int, string>
     * @throws InvalidArgumentException When the configuration is invalid.
     */
    public static function getAlphabet(array $config = []): array
    {
        $config = self::resolveConfig($config);

        return self::alphabet(self::effectiveSeed($config['seed_number']), $config['dictionaries']);
    }

    /**
     * The seed actually used for shuffling; derived from the system when the
     * configured seed number is 0.
     *
     * @param array<string, mixed> $config Optional configuration overrides.
     * @throws InvalidArgumentException When the configuration is invalid.
     */
    public static function getEffectiveSeedNumber(array $config = []): int
    {
        $config = self::resolveConfig($config);

        return self::effectiveSeed($config['seed_number']);
    }

    /**
     * Current global configuration.
     *
     * @return array{seed_number: int, dictionaries: array<int, string>, complement: array<int, string>, max: int}
     */
    public static function getConfig(): array
    {
        return [
            'seed_number' => self::$seedNumber,
            'dictionaries' => self::$dictionaries,
            'complement' => self::$complement,
            'max' => self::$max,
        ];
    }

    /**
     * Apply several configuration options at once.
     *
     * Options not present in the given array keep their current value, so this
     * is also the safest way to swap dictionaries and complement together.
     *
     * @param array<string, mixed> $config
     * @throws InvalidArgumentException When the configuration is invalid.
     */
    public static function configure(array $config): self
    {
        $resolved = self::resolveConfig($config);

        self::$seedNumber = $resolved['seed_number'];
        self::$dictionaries = $resolved['dictionaries'];
        self::$complement = $resolved['complement'];
        self::$max = $resolved['max'];

        return new static();
    }

    /**
     * Restore the default configuration.
     */
    public static function reset(): void
    {
        self::$seedNumber = self::DEFAULT_SEED_NUMBER;
        self::$dictionaries = self::DEFAULT_DICTIONARIES;
        self::$complement = self::DEFAULT_COMPLEMENT;
        self::$max = self::DEFAULT_MAX;
    }

    public static function getSeedNumber(): int
    {
        return self::$seedNumber;
    }

    /**
     * @return array<int, string>
     */
    public static function getDictionaries(): array
    {
        return self::$dictionaries;
    }

    /**
     * @return array<int, string>
     */
    public static function getComplement(): array
    {
        return self::$complement;
    }

    public static function getMax(): int
    {
        return self::$max;
    }

    /**
     * @throws InvalidArgumentException When the seed number is negative.
     */
    public static function setSeedNumber(int $seedNumber): self
    {
        self::$seedNumber = self::normalizeSeedNumber($seedNumber);

        return new static();
    }

    /**
     * @param array<int, mixed> $dictionaries
     * @throws InvalidArgumentException When the dictionaries are invalid.
     */
    public static function setDictionaries(array $dictionaries): self
    {
        $dictionaries = self::normalizeSymbols($dictionaries, 'dictionaries');
        self::assertMinSize($dictionaries, 2, 'dictionaries');
        self::assertDisjoint($dictionaries, self::$complement);
        self::capacityOf($dictionaries, self::$max);

        self::$dictionaries = $dictionaries;

        return new static();
    }

    /**
     * @param array<int, mixed> $complement
     * @throws InvalidArgumentException When the complement characters are invalid.
     */
    public static function setComplement(array $complement): self
    {
        $complement = self::normalizeSymbols($complement, 'complement');
        self::assertMinSize($complement, 1, 'complement');
        self::assertDisjoint(self::$dictionaries, $complement);

        self::$complement = $complement;

        return new static();
    }

    /**
     * @throws InvalidArgumentException When the max is invalid or too large.
     */
    public static function setMax(int $max): self
    {
        $max = self::normalizeMax($max);
        self::capacityOf(self::$dictionaries, $max);

        self::$max = $max;

        return new static();
    }

    /**
     * Merge the eligible keys of the given overrides onto the global config.
     *
     * @param array<string, mixed> $overrides
     * @return array{seed_number: int, dictionaries: array<int, string>, complement: array<int, string>, max: int, capacity: int}
     * @throws InvalidArgumentException When the resulting configuration is invalid.
     */
    private static function resolveConfig(array $overrides): array
    {
        $seedNumber = self::$seedNumber;
        $dictionaries = self::$dictionaries;
        $complement = self::$complement;
        $max = self::$max;

        foreach ($overrides as $option => $value) {
            switch ($option) {
                case 'seed':
                case 'seed_number':
                case 'seedNumber':
                    $seedNumber = self::normalizeSeedNumber($value);
                    break;
                case 'dictionaries':
                    $dictionaries = self::normalizeSymbols($value, 'dictionaries');
                    break;
                case 'complement':
                    $complement = self::normalizeSymbols($value, 'complement');
                    break;
                case 'max':
                    $max = self::normalizeMax($value);
                    break;
                default:
                    throw new InvalidArgumentException(sprintf(
                        'Unknown configuration option "%s"; supported options are seed_number, dictionaries, complement and max.',
                        $option
                    ));
            }
        }

        self::assertMinSize($dictionaries, 2, 'dictionaries');
        self::assertMinSize($complement, 1, 'complement');
        self::assertDisjoint($dictionaries, $complement);

        return [
            'seed_number' => $seedNumber,
            'dictionaries' => $dictionaries,
            'complement' => $complement,
            'max' => $max,
            'capacity' => self::capacityOf($dictionaries, $max),
        ];
    }

    /**
     * @param mixed $seedNumber
     * @throws InvalidArgumentException
     */
    private static function normalizeSeedNumber($seedNumber): int
    {
        if (!is_int($seedNumber)) {
            throw new InvalidArgumentException('The seed number must be an integer.');
        }

        if ($seedNumber < 0) {
            throw new InvalidArgumentException('The seed number must be greater than or equal to 0.');
        }

        return $seedNumber;
    }

    /**
     * @param mixed $max
     * @throws InvalidArgumentException
     */
    private static function normalizeMax($max): int
    {
        if (!is_int($max)) {
            throw new InvalidArgumentException('The max must be an integer.');
        }

        if ($max < 1) {
            throw new InvalidArgumentException('The max must be greater than or equal to 1.');
        }

        return $max;
    }

    /**
     * Normalize a dictionary/complement list into a list of unique printable
     * single-byte characters.
     *
     * @param mixed  $symbols
     * @param string $name
     * @return array<int, string>
     * @throws InvalidArgumentException
     */
    private static function normalizeSymbols($symbols, string $name): array
    {
        if (!is_array($symbols)) {
            throw new InvalidArgumentException(sprintf('The %s must be an array of characters.', $name));
        }

        $normalized = [];
        $seen = [];
        foreach ($symbols as $symbol) {
            if (is_int($symbol)) {
                $symbol = (string) $symbol;
            }

            if (!is_string($symbol) || strlen($symbol) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'Each %s entry must be a single-byte string, %s given.',
                    $name,
                    is_string($symbol) ? sprintf('"%s"', $symbol) : gettype($symbol)
                ));
            }

            $codePoint = ord($symbol);
            if ($codePoint < 33 || $codePoint > 126) {
                throw new InvalidArgumentException(sprintf(
                    'Each %s entry must be a printable ASCII character without spaces, "%s" given.',
                    $name,
                    $symbol
                ));
            }

            if (isset($seen[$symbol])) {
                throw new InvalidArgumentException(sprintf('The %s contains the duplicated character "%s".', $name, $symbol));
            }

            $seen[$symbol] = true;
            $normalized[] = $symbol;
        }

        return $normalized;
    }

    /**
     * @param array<int, string> $symbols
     * @throws InvalidArgumentException
     */
    private static function assertMinSize(array $symbols, int $minimum, string $name): void
    {
        if (count($symbols) < $minimum) {
            throw new InvalidArgumentException(sprintf('The %s must contain at least %d characters.', $name, $minimum));
        }
    }

    /**
     * @param array<int, string> $dictionaries
     * @param array<int, string> $complement
     * @throws InvalidArgumentException
     */
    private static function assertDisjoint(array $dictionaries, array $complement): void
    {
        $dictionaryLookup = array_fill_keys($dictionaries, true);

        foreach ($complement as $symbol) {
            if (isset($dictionaryLookup[$symbol])) {
                throw new InvalidArgumentException(sprintf(
                    'The character "%s" cannot be used in both dictionaries and complement.',
                    $symbol
                ));
            }
        }
    }

    /**
     * Number of ids the configuration can represent.
     *
     * @param array<int, string> $dictionaries
     * @throws InvalidArgumentException When the capacity does not fit into an integer.
     */
    private static function capacityOf(array $dictionaries, int $max): int
    {
        $base = count($dictionaries);
        $capacity = 1;

        for ($i = 0; $i < $max; $i++) {
            if ($capacity > intdiv(PHP_INT_MAX, $base)) {
                throw new InvalidArgumentException(
                    'The combination of dictionaries and max would produce more codes than PHP can represent.'
                );
            }

            $capacity *= $base;
        }

        return $capacity;
    }

    /**
     * Resolve the configured seed, deriving one from the system when it is 0.
     */
    private static function effectiveSeed(int $seedNumber): int
    {
        return $seedNumber === 0 ? self::autoSeed() : $seedNumber;
    }

    /**
     * Build the system-derived seed used when no explicit seed is configured.
     *
     * Only stable machine facts are used, so codes generated by the CLI and by
     * the web SAPI of the same PHP installation share the same seed.
     */
    private static function autoSeed(): int
    {
        if (self::$autoSeed === null) {
            /**
             * The host name is deliberately left out: containers and PHP
             * SAPIs of the same machine then derive the same seed.
             */
            $system = function_exists('php_uname')
                ? php_uname('s') . php_uname('r') . php_uname('m')
                : PHP_OS;
            $seed = (int) hexdec(substr(md5($system . PHP_VERSION), 0, 8));
            self::$autoSeed = $seed === 0 ? 1 : $seed;
        }

        return self::$autoSeed;
    }

    /**
     * Shuffle the dictionaries deterministically for the given seed.
     *
     * The shuffle never touches the configured dictionaries and does not use
     * the global random number generator, so the result is stable across calls,
     * processes and requests.
     *
     * @param array<int, string> $dictionaries
     * @return array<int, string>
     */
    private static function alphabet(int $seed, array $dictionaries): array
    {
        $cacheKey = $seed . ':' . implode('', $dictionaries);
        if (isset(self::$alphabetCache[$cacheKey])) {
            return self::$alphabetCache[$cacheKey];
        }

        $alphabet = $dictionaries;
        for ($i = count($alphabet) - 1; $i > 0; $i--) {
            $j = self::randomInt($seed, 'shuffle', $i, $i);
            $swap = $alphabet[$i];
            $alphabet[$i] = $alphabet[$j];
            $alphabet[$j] = $swap;
        }

        /** Keep the cache bounded for long-running processes with many seeds. */
        if (count(self::$alphabetCache) >= 64) {
            self::$alphabetCache = [];
        }

        self::$alphabetCache[$cacheKey] = $alphabet;

        return $alphabet;
    }

    /**
     * Pick the delimiter character for the given id.
     *
     * @param array<int, string> $complement
     */
    private static function delimiter(int $seed, int $id, array $complement): string
    {
        $index = self::randomInt($seed, 'delimiter|' . $id, 0, count($complement) - 1);

        return $complement[$index];
    }

    /**
     * Deterministic pseudo-random integer in the inclusive range 0..$max.
     *
     * Based on SHA-256 so the output is identical on every PHP version and
     * platform, unlike mt_rand() whose sequence is an implementation detail.
     */
    private static function randomInt(int $seed, string $context, int $position, int $max): int
    {
        $hash = hash('sha256', $seed . ':' . $context . ':' . $position, true);
        $unpacked = unpack('n', substr($hash, 0, 2));

        return (int) ($unpacked[1] ?? 0) % ($max + 1);
    }
}
