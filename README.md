# Unique Code Library

[简体中文](README.zh-CN.md) | [English](README.md)

A small, dependency-free PHP library that turns numeric IDs into short,
reversible and human-friendly codes — useful for invitation codes, order
numbers, short links and similar identifiers.

```php
use NiceYu\UniqueCode\UniqueCode;

$code = UniqueCode::encode(12345); // e.g. "8Z9Q42"
$id   = UniqueCode::decode($code); // 12345
```

## Features

- **Reversible** — `decode(encode($id)) === $id`, as long as the configuration matches.
- **Deterministic** — the same ID and configuration always produce the same code.
  Encoding never mutates the configured dictionaries, so earlier codes keep
  decoding after later ones are generated.
- **Configurable** — seed number, dictionaries, delimiter characters and code length.
- **Two APIs** — a static class and global helper functions.
- **Validated** — invalid IDs, configurations and codes throw `InvalidArgumentException`.

## How it works

1. The ID is converted to a number system whose digits are the configured
   `dictionaries`, shuffled deterministically from `seed_number`.
2. When the result is shorter than `max`, a delimiter from `complement` is
   appended, followed by deterministic filler characters.
3. Everything before the first delimiter is the meaningful payload; the
   delimiter and the filler only pad the code to `max` characters.
4. Decoding reads the payload, converts it back and returns the original ID.

The number of representable IDs is `count(dictionaries) ^ max`. For the default
30 characters and 6 positions this is 729,000,000 IDs (`0` – `728,999,999`).

## Requirements

- PHP >= 7.4

## Installation

```sh
composer require nice-yu/unique-code
```

## Configuration

| Option         | Default      | Description |
|----------------|--------------|-------------|
| `seed_number`  | `0`          | Seed used to shuffle the dictionaries. `0` derives a seed from the operating system, kernel, CPU architecture and PHP version. |
| `dictionaries` | `2-9`, `A-X` | Characters used as digits. At least 2 unique, printable, single-byte ASCII characters without spaces. |
| `complement`   | `Y`, `Z`     | Delimiter characters. At least 1, unique and **not present in `dictionaries`**. |
| `max`          | `6`          | Exact code length. The configuration must fit into a PHP integer (`count(dictionaries) ^ max`). |

Notes:

- The order of `dictionaries` and `complement` is part of the configuration.
  Encoding and decoding must use exactly the same values.
- `seed` and `seedNumber` are accepted as aliases of `seed_number`.
- Set an explicit `seed_number` when codes are generated on one server and
  decoded on another (or by a different PHP build / host).
- `configure()` applies several options atomically, which is the safest way to
  swap `dictionaries` and `complement` at the same time.

### Using the class

```php
use NiceYu\UniqueCode\UniqueCode;

UniqueCode::configure([
    'seed_number' => 123456789,
    'dictionaries' => [
        '2', '3', '4', '5', '6', '7', '8', '9',
        'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H',
        'J', 'K', 'L', 'M', 'N', 'P', 'Q', 'R',
        'S', 'T', 'U', 'V', 'W', 'X',
    ],
    'complement' => ['Y', 'Z'],
    'max' => 6,
]);

// Fluent setters are also supported:
UniqueCode::setSeedNumber(123456789)
    ->setDictionaries(['A', 'B', 'C', 'D', 'E', 'F'])
    ->setComplement(['Y', 'Z'])
    ->setMax(6);

// Read the current configuration:
$config = UniqueCode::getConfig();
UniqueCode::getSeedNumber();
UniqueCode::getDictionaries();
UniqueCode::getComplement();
UniqueCode::getMax();

// The effective shuffled alphabet and the number of representable IDs:
UniqueCode::getAlphabet();
UniqueCode::capacity();
```

### Per-call overrides

Every encode/decode method accepts an optional configuration array. It is merged
over the current global configuration for that call only and does not change it.

```php
$config = [
    'seed_number' => 123456789,
    'dictionaries' => ['A', 'B', 'C'],
    'complement' => ['#'],
    'max' => 4,
];

$code = UniqueCode::encode(42, $config);
$id   = UniqueCode::decode($code, $config);
```

## Generate and decode

```php
use NiceYu\UniqueCode\UniqueCode;

$id = 123456789;

$code = UniqueCode::encode($id);
if ($code === null) {
    // The ID is outside the configured capacity.
}

$decodedId = UniqueCode::decode($code);
```

`encode()` returns `null` when `$id >= UniqueCode::capacity()`; valid IDs are
`0` through `capacity() - 1`. Negative IDs are rejected with an exception.

`decode()` returns `null`-safe failures through `tryDecode()`:

```php
$id = UniqueCode::tryDecode($code); // int|null, never throws on bad input
```

## Using the functions

```php
// Configure globally (only the given keys are changed):
unique_config([
    'seed_number' => 123456789,
    'dictionaries' => ['A', 'B', 'C'],
    'complement' => ['#'],
    'max' => 4,
]);

// Read the current configuration:
$config = unique_config();

// Encode / decode with the global configuration:
$code = unique_encode(42);
$id   = unique_decode($code);

// Or pass a per-call configuration:
$code = unique_encode(42, ['seed_number' => 123456789, 'max' => 8]);
$id   = unique_decode($code, ['seed_number' => 123456789, 'max' => 8]);

// Non-throwing decode:
$id = unique_try_decode($code); // int|null

// Capacity and reset:
$capacity = unique_capacity();
unique_reset();
```

Available functions:

| Function | Description |
|----------|-------------|
| `unique_encode(int $id, ?array $config = null): ?string` | Encode an ID. |
| `unique_decode(string $code, ?array $config = null): int` | Decode a code (throws on invalid input). |
| `unique_try_decode(string $code, ?array $config = null): ?int` | Decode a code, returning `null` on invalid input. |
| `unique_config(?array $config = null): array` | Read or update the global configuration. |
| `unique_capacity(?array $config = null): int` | Number of representable IDs. |
| `unique_reset(): void` | Restore the defaults. |

## Error handling

- `encode()` returns `null` when the ID exceeds the configured capacity.
- Negative IDs throw `InvalidArgumentException`.
- Invalid configuration (duplicate characters, overlapping dictionaries and
  complement, `max` too large, ...) throws `InvalidArgumentException`.
- `decode()` throws `InvalidArgumentException` for empty codes, wrong lengths,
  unknown characters or an invalid configuration. Use `tryDecode()` /
  `unique_try_decode()` for untrusted input.

## Upgrading from 1.0

Version 1.0 shuffled the configured dictionaries in place on every `encode()`
call. As a result, only the most recently generated code decoded correctly and
codes could not be reversed reliably across requests. This version fixes that,
but it also means codes generated by 1.0 should be considered invalid:

- Regenerate stored codes after upgrading, or keep using 1.0 for old codes.
- The automatic seed (`seed_number = 0`) no longer depends on the PHP SAPI or
  binary path, so the CLI and web server of the same machine agree.
- Negative IDs and malformed codes now throw `InvalidArgumentException` instead
  of producing a wrong result; use `tryDecode()` for untrusted input.

## Security

This library is an ID obfuscation / formatting tool, not encryption. The code is
deterministic and the alphabet is recoverable; do not use it to protect secrets.

## Development

```sh
composer install
composer test
```

```text
PHPUnit 9.6.39 by Sebastian Bergmann and contributors.

Runtime:       PHP 7.4.33
Configuration: /app/phpunit.xml

.............................................                     45 / 45 (100%)

OK (45 tests, 458 assertions)
```

## License

This project is licensed under the [MIT License](LICENSE).
