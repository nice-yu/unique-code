# Unique Code Library

[简体中文](README.zh-CN.md) | [English](README.md)

一个无第三方依赖的小型 PHP 库，用于把数字 ID 转换成简短、可逆、方便人工识别的编码，
适合邀请码、订单号、短链接等场景。

```php
use NiceYu\UniqueCode\UniqueCode;

$code = UniqueCode::encode(12345); // 例如 "8Z9Q42"
$id   = UniqueCode::decode($code); // 12345
```

## 特性

- **可逆** —— 只要配置一致，`decode(encode($id)) === $id`。
- **确定性** —— 相同 ID 和相同配置永远生成相同编码。编码过程不会再修改已配置的字典，
  因此先生成的编码不会被后续编码破坏，仍然可以正常还原。
- **可配置** —— 种子数、字典、分隔字符、编码长度均可配置。
- **两种调用方式** —— 静态类与全局函数。
- **严格校验** —— 非法 ID、非法配置、非法编码会抛出 `InvalidArgumentException`。

## 实现原理

1. 将 ID 转换为以 `dictionaries` 为数字字符的进制数；字典会依据 `seed_number`
   做确定性乱序。
2. 当有效部分不足 `max` 位时，追加一个 `complement` 中的分隔字符，
   再追加确定性的填充字符，使总长度恰好为 `max`。
3. 第一个分隔字符之前的内容就是有效数据，分隔字符和填充字符只用于补齐长度。
4. 解码时读取有效数据，按相同进制还原成原始 ID。

可表示的 ID 数量为 `count(dictionaries) ^ max`。默认 30 个字符、6 位长度时，
容量为 729,000,000 个 ID（`0` – `728,999,999`）。

## 环境要求

- PHP >= 7.4

## 安装

```sh
composer require nice-yu/unique-code
```

## 参数说明

| 参数           | 默认值          | 说明 |
|----------------|-----------------|------|
| `seed_number`  | `0`             | 字典乱序使用的种子。`0` 表示根据操作系统、内核、CPU 架构和 PHP 版本自动派生。 |
| `dictionaries` | `2-9`、`A-X`    | 作为“数字”使用的字符。至少 2 个，必须唯一，且为可打印、无空格的单字节 ASCII 字符。 |
| `complement`   | `Y`、`Z`        | 分隔字符。至少 1 个，必须唯一，且**不能与 `dictionaries` 重复**。 |
| `max`          | `6`             | 编码的精确长度。`count(dictionaries) ^ max` 必须能放进 PHP 整数范围。 |

注意：

- `dictionaries` 和 `complement` 的**顺序**也是配置的一部分，编码和解码必须完全一致。
- `seed` 和 `seedNumber` 是 `seed_number` 的别名，也可以直接使用。
- 如果编码和解码发生在不同服务器、不同 PHP 版本或不同主机上，请显式设置 `seed_number`。
- `configure()` 可以一次性原子地修改多个参数，是同时更换 `dictionaries` 和
  `complement` 最安全的方式。

### 使用类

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

// 也支持链式设置：
UniqueCode::setSeedNumber(123456789)
    ->setDictionaries(['A', 'B', 'C', 'D', 'E', 'F'])
    ->setComplement(['Y', 'Z'])
    ->setMax(6);

// 读取配置：
$config = UniqueCode::getConfig();
UniqueCode::getSeedNumber();
UniqueCode::getDictionaries();
UniqueCode::getComplement();
UniqueCode::getMax();

// 实际参与编码的乱序字典、可表示的 ID 数量：
UniqueCode::getAlphabet();
UniqueCode::capacity();
```

### 单次调用覆盖配置

所有编码/解码方法都接受一个可选的配置数组。该配置只在本次调用中覆盖全局配置，
不会修改全局状态。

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

## 生成与还原

```php
use NiceYu\UniqueCode\UniqueCode;

$id = 123456789;

$code = UniqueCode::encode($id);
if ($code === null) {
    // ID 超出当前配置的容量
}

$decodedId = UniqueCode::decode($code);
```

当 `$id >= UniqueCode::capacity()` 时，`encode()` 返回 `null`；有效 ID 范围为
`0` 到 `capacity() - 1`。负数 ID 会抛出异常。

对不可信的编码输入，可以使用不会抛异常的 `tryDecode()`：

```php
$id = UniqueCode::tryDecode($code); // int|null，输入非法时返回 null
```

## 使用函数

```php
// 全局配置（只修改传入的键）：
unique_config([
    'seed_number' => 123456789,
    'dictionaries' => ['A', 'B', 'C'],
    'complement' => ['#'],
    'max' => 4,
]);

// 读取当前配置：
$config = unique_config();

// 使用全局配置编码 / 解码：
$code = unique_encode(42);
$id   = unique_decode($code);

// 或者传入单次配置：
$code = unique_encode(42, ['seed_number' => 123456789, 'max' => 8]);
$id   = unique_decode($code, ['seed_number' => 123456789, 'max' => 8]);

// 不抛异常的解码：
$id = unique_try_decode($code); // int|null

// 容量与重置：
$capacity = unique_capacity();
unique_reset();
```

可用函数：

| 函数 | 说明 |
|------|------|
| `unique_encode(int $id, ?array $config = null): ?string` | 生成编码。 |
| `unique_decode(string $code, ?array $config = null): int` | 还原编码（输入非法时抛异常）。 |
| `unique_try_decode(string $code, ?array $config = null): ?int` | 还原编码，输入非法时返回 `null`。 |
| `unique_config(?array $config = null): array` | 读取或更新全局配置。 |
| `unique_capacity(?array $config = null): int` | 可表示的 ID 数量。 |
| `unique_reset(): void` | 恢复默认配置。 |

## 错误处理

- ID 超出容量时，`encode()` 返回 `null`。
- 负数 ID 抛出 `InvalidArgumentException`。
- 非法配置（字符重复、`dictionaries` 与 `complement` 重叠、`max` 过大等）
  抛出 `InvalidArgumentException`。
- `decode()` 遇到空编码、长度错误、未知字符或非法配置时抛出
  `InvalidArgumentException`；处理用户输入时建议使用 `tryDecode()` /
  `unique_try_decode()`。

## 从 1.0 升级

1.0 版本在每次调用 `encode()` 时都会就地把已配置的字典再次乱序。结果是只有最近一次
生成的编码能正确还原，跨请求时旧编码基本无法逆向。本版本修复了该问题，但这也意味着
1.0 生成的编码应当视为失效：

- 升级后请重新生成已存储的编码，或继续使用 1.0 处理旧编码。
- 自动种子（`seed_number = 0`）不再依赖 PHP SAPI 或 PHP 可执行文件路径，
  同一台机器的 CLI 和 Web 服务会得到相同的种子。
- 负数 ID 和非法编码现在会抛出 `InvalidArgumentException`，不再返回错误结果；
  处理用户输入时请使用 `tryDecode()`。

## 安全性说明

本库是 ID 混淆 / 格式化工具，不是加密算法。编码是确定性的，字典也可以被还原，
请勿用它保护敏感信息。

## 开发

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

## 许可证

此项目使用 [MIT 许可证](LICENSE)。
