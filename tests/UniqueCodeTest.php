<?php
declare(strict_types=1);

namespace NiceYu\Tests;

use InvalidArgumentException;
use NiceYu\UniqueCode\UniqueCode;
use PHPUnit\Framework\TestCase;

/**
 * @covers \NiceYu\UniqueCode\UniqueCode
 */
class UniqueCodeTest extends TestCase
{
    private const SEED = 123456789;

    private const DICTIONARIES = [
        '2', '3', '4', '5', '6', '7', '8', '9',
        'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H',
        'J', 'K', 'L', 'M', 'N', 'P', 'Q', 'R',
        'S', 'T', 'U', 'V', 'W', 'X',
    ];

    private const COMPLEMENT = ['Y', 'Z'];

    protected function setUp(): void
    {
        UniqueCode::reset();
        UniqueCode::configure([
            'seed_number' => self::SEED,
            'dictionaries' => self::DICTIONARIES,
            'complement' => self::COMPLEMENT,
            'max' => 6,
        ]);
    }

    protected function tearDown(): void
    {
        UniqueCode::reset();
    }

    public function testDefaults(): void
    {
        UniqueCode::reset();

        $this->assertSame(0, UniqueCode::getSeedNumber());
        $this->assertSame(self::DICTIONARIES, UniqueCode::getDictionaries());
        $this->assertSame(self::COMPLEMENT, UniqueCode::getComplement());
        $this->assertSame(6, UniqueCode::getMax());
        $this->assertSame([
            'seed_number' => 0,
            'dictionaries' => self::DICTIONARIES,
            'complement' => self::COMPLEMENT,
            'max' => 6,
        ], UniqueCode::getConfig());
    }

    public function testConfigureAndGetters(): void
    {
        $this->assertSame(self::SEED, UniqueCode::getSeedNumber());
        $this->assertSame(self::DICTIONARIES, UniqueCode::getDictionaries());
        $this->assertSame(self::COMPLEMENT, UniqueCode::getComplement());
        $this->assertSame(6, UniqueCode::getMax());
    }

    public function testSettersAreChainable(): void
    {
        $unique = UniqueCode::setSeedNumber(987654321)
            ->setDictionaries(['A', 'B', 'C'])
            ->setComplement(['#'])
            ->setMax(4);

        $this->assertInstanceOf(UniqueCode::class, $unique);
        $this->assertSame(987654321, UniqueCode::getSeedNumber());
        $this->assertSame(['A', 'B', 'C'], UniqueCode::getDictionaries());
        $this->assertSame(['#'], UniqueCode::getComplement());
        $this->assertSame(4, UniqueCode::getMax());
    }

    /**
     * Regression test: encoding several ids in a row used to re-shuffle the
     * dictionaries in place, so only the last generated code could be decoded.
     */
    public function testEncodeDecodeConsistencyAfterMultipleEncodes(): void
    {
        $ids = [0, 1, 2, 29, 30, 31, 12345, 999999, UniqueCode::capacity() - 1];

        $codes = [];
        foreach ($ids as $id) {
            $code = UniqueCode::encode($id);
            $this->assertNotNull($code);
            $codes[$id] = $code;
        }

        foreach ($codes as $id => $code) {
            $this->assertSame($id, UniqueCode::decode($code));
        }
    }

    public function testEncodeIsDeterministic(): void
    {
        $first = UniqueCode::encode(987654);
        UniqueCode::encode(1);
        UniqueCode::encode(2);
        UniqueCode::encode(3);
        $second = UniqueCode::encode(987654);

        $this->assertSame($first, $second);
        $this->assertSame(987654, UniqueCode::decode($first));
    }

    public function testCodeAlwaysHasConfiguredLength(): void
    {
        foreach ([0, 1, 7, 29, 30, 12345, 999999, UniqueCode::capacity() - 1] as $id) {
            $code = UniqueCode::encode($id);
            $this->assertNotNull($code);
            $this->assertSame(6, strlen($code), sprintf('Unexpected length for id %d', $id));
        }
    }

    public function testGeneratedCodesAreUnique(): void
    {
        $codes = [];
        for ($id = 0; $id < 5000; $id++) {
            $codes[] = UniqueCode::encode($id);
        }

        $this->assertCount(5000, array_unique($codes));
    }

    public function testZeroRoundTrip(): void
    {
        $code = UniqueCode::encode(0);

        $this->assertNotNull($code);
        $this->assertSame(0, UniqueCode::decode($code));
    }

    public function testCapacityBoundaries(): void
    {
        $this->assertSame(30 ** 6, UniqueCode::capacity());
        $this->assertNotNull(UniqueCode::encode(UniqueCode::capacity() - 1));
        $this->assertNull(UniqueCode::encode(UniqueCode::capacity()));
    }

    public function testNegativeIdIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::encode(-1);
    }

    public function testMaxOneStillRoundTrips(): void
    {
        UniqueCode::configure(['max' => 1]);

        for ($id = 0; $id < UniqueCode::capacity(); $id++) {
            $code = UniqueCode::encode($id);
            $this->assertNotNull($code);
            $this->assertSame(1, strlen($code));
            $this->assertSame($id, UniqueCode::decode($code));
        }
    }

    public function testCustomDictionaryRoundTrip(): void
    {
        UniqueCode::configure([
            'seed_number' => 7,
            'dictionaries' => ['A', 'B', 'C'],
            'complement' => ['#'],
            'max' => 4,
        ]);

        $this->assertSame(81, UniqueCode::capacity());
        for ($id = 0; $id < UniqueCode::capacity(); $id++) {
            $code = UniqueCode::encode($id);
            $this->assertNotNull($code);
            $this->assertSame(4, strlen($code));
            $this->assertSame($id, UniqueCode::decode($code));
        }
    }

    public function testIntegerDictionaryEntriesAreNormalized(): void
    {
        UniqueCode::configure([
            'dictionaries' => [2, 3, 4, 5],
            'complement' => ['Y'],
            'max' => 3,
        ]);

        $this->assertSame(['2', '3', '4', '5'], UniqueCode::getDictionaries());
        $code = UniqueCode::encode(17);
        $this->assertNotNull($code);
        $this->assertSame(17, UniqueCode::decode($code));
    }

    public function testAlphabetDependsOnSeed(): void
    {
        $this->assertNotSame(
            UniqueCode::getAlphabet(['seed_number' => 1]),
            UniqueCode::getAlphabet(['seed_number' => 2])
        );
    }

    public function testEffectiveSeedNumber(): void
    {
        $this->assertSame(self::SEED, UniqueCode::getEffectiveSeedNumber());

        UniqueCode::setSeedNumber(0);

        $this->assertNotSame(0, UniqueCode::getEffectiveSeedNumber());
    }

    public function testSeedNumberAliasIsAccepted(): void
    {
        UniqueCode::configure(['seedNumber' => 42]);

        $this->assertSame(42, UniqueCode::getSeedNumber());
        $this->assertSame(42, UniqueCode::decode(UniqueCode::encode(42)));
    }

    public function testPerCallConfigDoesNotChangeGlobalConfig(): void
    {
        $config = [
            'seed_number' => 42,
            'dictionaries' => ['A', 'B', 'C'],
            'complement' => ['#'],
            'max' => 4,
        ];
        $before = UniqueCode::getConfig();

        $code = UniqueCode::encode(77, $config);

        $this->assertNotNull($code);
        $this->assertSame(4, strlen($code));
        $this->assertSame(77, UniqueCode::decode($code, $config));
        $this->assertSame($before, UniqueCode::getConfig());
    }

    public function testConfigureCanSwapDictionariesAndComplementTogether(): void
    {
        UniqueCode::configure([
            'dictionaries' => ['Y', 'A', 'B'],
            'complement' => ['#'],
        ]);

        $this->assertSame(['Y', 'A', 'B'], UniqueCode::getDictionaries());
        $this->assertSame(['#'], UniqueCode::getComplement());

        $code = UniqueCode::encode(5);
        $this->assertNotNull($code);
        $this->assertSame(5, UniqueCode::decode($code));
    }

    public function testResetRestoresDefaults(): void
    {
        UniqueCode::configure(['seed_number' => 99, 'max' => 9]);
        UniqueCode::reset();

        $this->assertSame(0, UniqueCode::getSeedNumber());
        $this->assertSame(self::DICTIONARIES, UniqueCode::getDictionaries());
        $this->assertSame(self::COMPLEMENT, UniqueCode::getComplement());
        $this->assertSame(6, UniqueCode::getMax());
    }

    public function testRejectsEmptyDictionaries(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setDictionaries([]);
    }

    public function testRejectsSingleCharacterDictionaries(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setDictionaries(['A']);
    }

    public function testRejectsDuplicateDictionaryCharacters(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setDictionaries(['A', 'B', 'A']);
    }

    public function testRejectsMultiByteDictionaryCharacters(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setDictionaries(['A', '中', 'B']);
    }

    public function testRejectsWhitespaceDictionaryCharacters(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setDictionaries(['A', ' ', 'B']);
    }

    public function testRejectsDictionaryOverlappingComplement(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setDictionaries(['A', 'Y', 'B']);
    }

    public function testRejectsEmptyComplement(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setComplement([]);
    }

    public function testRejectsDuplicateComplementCharacters(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setComplement(['Y', 'Y']);
    }

    public function testRejectsComplementOverlappingDictionary(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setComplement(['X']);
    }

    public function testRejectsZeroMax(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setMax(0);
    }

    public function testRejectsNegativeSeedNumber(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setSeedNumber(-1);
    }

    public function testRejectsMaxThatOverflowsIntegerCapacity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::setMax(100);
    }

    public function testRejectsUnknownConfigurationOption(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::configure(['dictionary' => ['A', 'B']]);
    }

    public function testDecodeRejectsEmptyCode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::decode('');
    }

    public function testDecodeRejectsCodeWithWrongLength(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UniqueCode::decode('ABC');
    }

    public function testDecodeRejectsCodeWithUnknownCharacter(): void
    {
        UniqueCode::configure(['max' => 3]);

        $this->expectException(InvalidArgumentException::class);
        UniqueCode::decode('A!A');
    }

    public function testTryDecodeReturnsNullForInvalidCode(): void
    {
        $this->assertNull(UniqueCode::tryDecode(''));
        $this->assertNull(UniqueCode::tryDecode('ABC'));
        $this->assertNull(UniqueCode::tryDecode('!!!!!!'));
        $this->assertSame(0, UniqueCode::tryDecode('ZZZZZZ'));
    }
}
