<?php
declare(strict_types=1);

namespace NiceYu\Tests;

use NiceYu\UniqueCode\UniqueCode;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/functions.php';

/**
 * @covers \unique_encode
 * @covers \unique_decode
 * @covers \unique_try_decode
 * @covers \unique_config
 * @covers \unique_capacity
 * @covers \unique_reset
 * @covers \NiceYu\UniqueCode\UniqueCode
 */
class FunctionsTest extends TestCase
{
    protected function setUp(): void
    {
        unique_reset();
    }

    protected function tearDown(): void
    {
        unique_reset();
    }

    public function testUniqueConfigReturnsCurrentConfiguration(): void
    {
        $config = unique_config();

        $this->assertSame(0, $config['seed_number']);
        $this->assertSame(6, $config['max']);
        $this->assertCount(30, $config['dictionaries']);
        $this->assertSame(['Y', 'Z'], $config['complement']);
    }

    public function testUniqueConfigUpdatesAndPersistsConfiguration(): void
    {
        $config = unique_config([
            'seed_number' => 123456789,
            'dictionaries' => ['A', 'B', 'C'],
            'complement' => ['#'],
            'max' => 4,
        ]);

        $this->assertSame(123456789, $config['seed_number']);
        $this->assertSame(['A', 'B', 'C'], $config['dictionaries']);
        $this->assertSame(['#'], $config['complement']);
        $this->assertSame(4, $config['max']);
        $this->assertSame($config, unique_config());
    }

    public function testUniqueConfigSupportsPartialUpdates(): void
    {
        unique_config(['seed_number' => 123456789]);
        $config = unique_config(['max' => 7]);

        $this->assertSame(123456789, $config['seed_number']);
        $this->assertSame(7, $config['max']);
        $this->assertCount(30, $config['dictionaries']);
    }

    public function testUniqueEncodeAndDecodeUseGlobalConfiguration(): void
    {
        unique_config([
            'seed_number' => 123456789,
            'dictionaries' => ['A', 'B', 'C'],
            'complement' => ['#'],
            'max' => 4,
        ]);

        $id = 42;
        $code = unique_encode($id);

        $this->assertIsString($code);
        $this->assertSame(4, strlen($code));
        $this->assertSame($id, unique_decode($code));
    }

    public function testUniqueEncodeAndDecodeAcceptPerCallConfiguration(): void
    {
        $config = [
            'seed_number' => 42,
            'dictionaries' => ['A', 'B', 'C'],
            'complement' => ['#'],
            'max' => 4,
        ];

        $code = unique_encode(77, $config);

        $this->assertIsString($code);
        $this->assertSame(4, strlen($code));
        $this->assertSame(77, unique_decode($code, $config));
        $this->assertSame(0, unique_config()['seed_number'], 'Per-call config must not leak into the global config');
    }

    public function testUniqueEncodeReturnsNullWhenIdExceedsCapacity(): void
    {
        $this->assertNull(unique_encode(unique_capacity()));
    }

    public function testUniqueTryDecode(): void
    {
        unique_config([
            'seed_number' => 123456789,
            'dictionaries' => ['A', 'B', 'C'],
            'complement' => ['#'],
            'max' => 4,
        ]);

        $this->assertSame(42, unique_try_decode(unique_encode(42)));
        $this->assertNull(unique_try_decode('ABC'));
        $this->assertNull(unique_try_decode('!!!!'));
    }

    public function testUniqueCapacityMatchesClassCapacity(): void
    {
        $this->assertSame(UniqueCode::capacity(), unique_capacity());
        $this->assertSame(81, unique_capacity([
            'dictionaries' => ['A', 'B', 'C'],
            'complement' => ['#'],
            'max' => 4,
        ]));
    }

    public function testUniqueResetRestoresDefaults(): void
    {
        unique_config(['seed_number' => 123456789, 'max' => 9]);

        unique_reset();

        $this->assertSame(0, unique_config()['seed_number']);
        $this->assertSame(6, unique_config()['max']);
    }
}
