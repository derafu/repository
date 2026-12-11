<?php

declare(strict_types=1);

/**
 * Derafu: Repository - Lightweight Data Source Management for PHP.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsRepository;

use Derafu\Cache\Enum\LocalCacheBackend;
use Derafu\Cache\LocalCacheFactory;
use Derafu\Config\Configuration;
use Derafu\Repository\Exception\DataProviderException;
use Derafu\Repository\Service\ArrayRepositorySourceProvider;
use Derafu\Repository\Service\DataProvider;
use Derafu\Repository\Service\DataSource\DataSourceResolverRegistry;
use Derafu\Repository\Service\DataSource\FileDataSource;
use Derafu\Repository\Service\DataSource\FileFormat\FileFormatReaderRegistry;
use Derafu\Repository\Service\DataSource\FileFormat\PhpFileFormatReader;
use Derafu\Repository\Translation\RepositoryTranslationResourceProvider;
use Derafu\Translation\TranslatorFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider as TestDataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;
use stdClass;

#[UsesClass(ArrayRepositorySourceProvider::class)]
#[CoversClass(DataProvider::class)]
#[UsesClass(DataSourceResolverRegistry::class)]
#[UsesClass(DataProviderException::class)]
#[UsesClass(RepositoryTranslationResourceProvider::class)]
#[UsesClass(FileDataSource::class)]
#[UsesClass(FileFormatReaderRegistry::class)]
#[UsesClass(PhpFileFormatReader::class)]
final class DataProviderValidationTest extends TestCase
{
    private const string CACHE_KEY = 'derafu.repository.data_provider.items';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/' . uniqid('derafu_repository_provider_', true);
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    /** @return array<string, array{mixed}> */
    public static function invalidCacheEntries(): array
    {
        return [
            'miss or expired entry' => [null],
            'false' => [false],
            'true' => [true],
            'zero' => [0],
            'integer' => [7],
            'string' => ['invalid cache entry'],
            'object' => [new stdClass()],
        ];
    }

    #[TestDataProvider('invalidCacheEntries')]
    public function testInvalidOrExpiredCacheEntriesReloadAndReplaceTheRawData(mixed $cached): void
    {
        $raw = ['first' => 'Alpha', 7 => ['name' => 'Beta']];
        $cache = self::cache();
        $cache->set(self::CACHE_KEY, $cached);
        $provider = $this->createProvider($this->source($raw), $cache);

        $data = $provider->fetch('items');
        $this->assertSame([
            'first' => ['id' => 'first', 'name' => 'Alpha'],
            7 => ['id' => 7, 'name' => 'Beta'],
        ], $data->getArrayCopy());
        $this->assertSame($data, $provider->fetch('items'));
        $this->assertSame($raw, $cache->get(self::CACHE_KEY));
    }

    /** @return array<string, array{array<array-key, mixed>, array<array-key, mixed>}> */
    public static function validCacheEntries(): array
    {
        return [
            'empty array is a hit' => [[], []],
            'cached scalar values are normalized' => [['a' => 'Cached'], ['a' => ['id' => 'a', 'name' => 'Cached']]],
            'cached rows keep their own ID' => [[7 => ['id' => 'own', 'name' => 'Cached']], [7 => ['id' => 'own', 'name' => 'Cached']]],
            'every cached row is used' => [
                ['a' => 'First', 'b' => 'Second'],
                ['a' => ['id' => 'a', 'name' => 'First'], 'b' => ['id' => 'b', 'name' => 'Second']],
            ],
        ];
    }

    /**
     * @param array<array-key, mixed> $cached
     * @param array<array-key, mixed> $expected
     */
    #[TestDataProvider('validCacheEntries')]
    public function testValidCacheEntriesDoNotReadOrOverwriteTheSource(array $cached, array $expected): void
    {
        $cache = self::cache();
        $cache->set(self::CACHE_KEY, $cached);
        $provider = $this->createProvider($this->source(['should' => 'not be read']), $cache);

        $data = $provider->fetch('items');
        $this->assertSame($expected, $data->getArrayCopy());
        $this->assertSame($data, $provider->fetch('items'));
        $this->assertSame($cached, $cache->get(self::CACHE_KEY));
    }

    public function testASourceNamedAfterAClassIsCached(): void
    {
        $cache = self::cache();
        $source = 'App\\Entity\\Product';
        $provider = new DataProvider(
            [new ArrayRepositorySourceProvider([$source => $this->source(['p1' => 'Laptop'])])],
            new DataSourceResolverRegistry([]),
            $cache
        );

        $this->assertSame(['p1' => ['id' => 'p1', 'name' => 'Laptop']], $provider->fetch($source)->getArrayCopy());
        $this->assertSame(['p1' => 'Laptop'], $cache->get('derafu.repository.data_provider.App.Entity.Product'));
    }

    public function testASourceThatIsNotConfiguredIsATranslatableError(): void
    {
        try {
            $this->createProvider($this->source([]))->fetch('missing');
            $this->fail('A source that is not configured must be rejected.');
        } catch (DataProviderException $exception) {
            $this->assertSame('No data source configured for missing.', $exception->getMessage());
        }
    }

    public function testFailedReloadDoesNotOverwriteAnInvalidCacheEntry(): void
    {
        $file = $this->directory . '/broken.php';
        file_put_contents($file, '<?php return "not rows";');
        $cache = self::cache();
        $cache->set(self::CACHE_KEY, 'invalid');
        $provider = $this->createProvider(new FileDataSource($file, self::readers()), $cache);
        try {
            $provider->fetch('items');
            $this->fail('An unavailable source cannot repair a cache entry.');
        } catch (DataProviderException $exception) {
            $this->assertSame('The PHP file ' . $file . ' must return an array.', $exception->getMessage());
            $this->assertSame('invalid', $cache->get(self::CACHE_KEY));
        }
    }

    /** @return array<string, array{string, mixed}> */
    public static function invalidNormalizationAttributes(): array
    {
        $cases = [];
        foreach (['nameAttribute', 'idAttribute'] as $attribute) {
            foreach ([null, false, 7, new stdClass()] as $value) {
                $cases[$attribute . ': ' . get_debug_type($value)] = [$attribute, $value];
            }
        }

        return $cases;
    }

    #[TestDataProvider('invalidNormalizationAttributes')]
    public function testSuppliedConfigurationObjectsMustProvideStringAttributes(string $attribute, mixed $value): void
    {
        $provider = $this->createProvider($this->source(['a' => 'Alpha']));
        $settings = ['nameAttribute' => 'name', 'idAttribute' => 'id'];
        $settings[$attribute] = $value;
        $provider->setConfiguration(new Configuration(['normalization' => $settings]));
        try {
            $provider->fetch('items');
            $this->fail('Normalization attributes must be strings.');
        } catch (DataProviderException $exception) {
            $type = get_debug_type($value);
            $this->assertSame('Normalization setting ' . $attribute . ' must be a string; ' . $type . ' given.', $exception->getMessage());
            $translator = TranslatorFactory::create('es', resourceProviders: [new RepositoryTranslationResourceProvider()]);
            $this->assertSame('La opción de normalización ' . $attribute . ' debe ser string; se recibió ' . $type . '.', $exception->trans($translator));
        }
    }

    /** @return array<string, array{string, string}> */
    public static function normalizationNames(): array
    {
        return [
            'custom names' => ['title', 'code'],
            'empty name attribute remains valid' => ['', 'code'],
            'empty ID attribute remains valid' => ['title', ''],
        ];
    }

    #[TestDataProvider('normalizationNames')]
    public function testCustomAttributeNamesPreserveKeysAndValues(string $name, string $id): void
    {
        $provider = $this->createProvider($this->source(['a' => 'Alpha', 7 => null]));
        $provider->setConfiguration(['normalization' => ['nameAttribute' => $name, 'idAttribute' => $id]]);
        $this->assertSame([
            'a' => [$id => 'a', $name => 'Alpha'],
            7 => [$id => 7, $name => null],
        ], $provider->fetch('items')->getArrayCopy());
    }

    private function createProvider(FileDataSource $source, ?CacheInterface $cache = null): DataProvider
    {
        return new DataProvider([new ArrayRepositorySourceProvider(['items' => $source])], new DataSourceResolverRegistry([]), $cache);
    }

    /** @param array<array-key, mixed> $data */
    private function source(array $data): FileDataSource
    {
        $file = $this->directory . '/' . uniqid('source_', true) . '.php';
        file_put_contents($file, '<?php return ' . var_export($data, true) . ';');

        return new FileDataSource($file, self::readers());
    }

    private static function readers(): FileFormatReaderRegistry
    {
        return new FileFormatReaderRegistry([new PhpFileFormatReader()]);
    }

    private static function cache(): CacheInterface
    {
        return LocalCacheFactory::simple(LocalCacheBackend::Memory, 'test');
    }
}
