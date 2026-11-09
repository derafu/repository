<?php

declare(strict_types=1);

/**
 * Derafu: Repository - Lightweight Data Source Management for PHP.
 *
 * Copyright (c) 2025 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsRepository;

use Derafu\Repository\Contract\DataProviderInterface;
use Derafu\Repository\Contract\RepositoryInterface;
use Derafu\Repository\Entity;
use Derafu\Repository\Exception\ManagerException;
use Derafu\Repository\Factory\DataProviderRepositoryFactory;
use Derafu\Repository\Repository;
use Derafu\Repository\Service\ArrayRepositorySourceProvider;
use Derafu\Repository\Service\CriteriaEvaluator;
use Derafu\Repository\Service\DataSource\DataSourceResolverRegistry;
use Derafu\Repository\Service\DataSource\EnumDataSourceResolver;
use Derafu\Repository\Service\DataSource\FileDataSource;
use Derafu\Repository\Service\DataSource\FileDataSourceResolver;
use Derafu\Repository\Service\DataSource\FileFormat\FileFormatReaderRegistry;
use Derafu\Repository\Service\DataSource\FileFormat\JsonFileFormatReader;
use Derafu\Repository\Service\DataSource\FileFormat\PhpFileFormatReader;
use Derafu\Repository\Service\DataSource\FileFormat\YamlFileFormatReader;
use Derafu\Repository\Service\RepositoryManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Throwable;

#[UsesClass(ArrayRepositorySourceProvider::class)]
#[UsesClass(CriteriaEvaluator::class)]
#[UsesClass(JsonFileFormatReader::class)]
#[UsesClass(YamlFileFormatReader::class)]
#[CoversClass(RepositoryManager::class)]
#[CoversClass(DataProviderRepositoryFactory::class)]
#[CoversClass(Repository::class)]
#[CoversClass(Entity::class)]
#[CoversClass(\Derafu\Repository\Service\DataProvider::class)]
#[CoversClass(FileDataSource::class)]
#[CoversClass(FileFormatReaderRegistry::class)]
#[CoversClass(PhpFileFormatReader::class)]
#[CoversClass(DataSourceResolverRegistry::class)]
#[CoversClass(EnumDataSourceResolver::class)]
#[CoversClass(FileDataSourceResolver::class)]
class RepositoryManagerTest extends TestCase
{
    /** @return array<string, array{array<string, string>, array{repositoryId?: string, repositoryIds?: list<string>, expectedCounts?: list<int>, expectedEntityClass?: string, expectedRepositoryClass?: string, expectedCount?: int, shouldBeCached?: bool, expectedException?: class-string<Throwable>}}> */
    public static function provideTestCases(): array
    {
        /** @var array<string, array{sources?: array<string, string>, cases: array<string, array{repositoryId?: string, repositoryIds?: list<string>, expectedCounts?: list<int>, expectedEntityClass?: string, expectedRepositoryClass?: string, expectedCount?: int, shouldBeCached?: bool, expectedException?: class-string<Throwable>}>}> $tests */
        $tests = require dirname(__DIR__) . '/fixtures/repository-manager.php';

        $testCases = [];

        foreach ($tests as $name => $test) {
            foreach ($test['cases'] as $caseName => $case) {
                $testCases[$name . ':' . $caseName] = [
                    $test['sources'] ?? [],
                    $case,
                ];
            }
        }

        return $testCases;
    }

    /**
     * @param array<string, string> $sources
     * @param array{repositoryId?: string, repositoryIds?: list<string>, expectedCounts?: list<int>, expectedEntityClass?: string, expectedRepositoryClass?: string, expectedCount?: int, shouldBeCached?: bool, expectedException?: class-string<Throwable>} $case
     */
    #[DataProvider('provideTestCases')]
    public function testRepositoryManagerCase(array $sources, array $case): void
    {
        $dataProvider = $this->createDataProvider($sources);
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($dataProvider, new CriteriaEvaluator()), $dataProvider);

        $expectedException = $case['expectedException'] ?? null;

        if ($expectedException !== null) {
            $this->expectException($expectedException);
        }

        if (isset($case['repositoryId'])) {
            $this->testSingleRepository($manager, $case);
        } elseif (isset($case['repositoryIds'])) {
            $this->testMultipleRepositories($manager, $case);
        }
    }

    /** @param array{repositoryId?: string, repositoryIds?: list<string>, expectedCounts?: list<int>, expectedEntityClass?: string, expectedRepositoryClass?: string, expectedCount?: int, shouldBeCached?: bool, expectedException?: class-string<Throwable>} $case */
    private function testSingleRepository(RepositoryManager $manager, array $case): void
    {
        $repositoryId = $case['repositoryId'] ?? null;
        $this->assertIsString($repositoryId);
        $repository = $manager->getRepository($repositoryId);

        // Test that we get a valid repository
        $this->assertInstanceOf(RepositoryInterface::class, $repository);
        $this->assertInstanceOf(Repository::class, $repository);

        // Test entity class resolution
        if (isset($case['expectedEntityClass'])) {
            $this->assertSame($case['expectedEntityClass'], $repository->getClassName());
        }

        // Test repository functionality
        if (isset($case['expectedCount'])) {
            $this->assertSame($case['expectedCount'], $repository->count());
        }

        // Test caching behavior
        if (isset($case['shouldBeCached']) && $case['shouldBeCached']) {
            $repository2 = $manager->getRepository($repositoryId);
            $this->assertSame($repository, $repository2, 'Repository should be cached');
        }
    }

    /** @param array{repositoryId?: string, repositoryIds?: list<string>, expectedCounts?: list<int>, expectedEntityClass?: string, expectedRepositoryClass?: string, expectedCount?: int, shouldBeCached?: bool, expectedException?: class-string<Throwable>} $case */
    private function testMultipleRepositories(RepositoryManager $manager, array $case): void
    {
        $repositoryIds = $case['repositoryIds'] ?? null;
        $expectedCounts = $case['expectedCounts'] ?? null;
        $this->assertIsArray($repositoryIds);
        $this->assertIsArray($expectedCounts);

        $repositories = [];
        foreach ($repositoryIds as $index => $repositoryId) {
            $repositories[] = $manager->getRepository($repositoryId);
            $this->assertInstanceOf(RepositoryInterface::class, $repositories[$index]);
            $this->assertSame($expectedCounts[$index], $repositories[$index]->count());
        }
    }

    /** @param array<string, string> $sources */
    private function createDataProvider(array $sources): DataProviderInterface
    {
        // Convert array sources to file paths
        $fileSources = [];
        foreach ($sources as $sourceId => $data) {
            $filePath = dirname(__DIR__) . '/fixtures/' . $sourceId . '.php';
            $fileSources[$sourceId] = $filePath;
        }

        $dataProvider = new \Derafu\Repository\Service\DataProvider([new ArrayRepositorySourceProvider($fileSources)], new DataSourceResolverRegistry([new EnumDataSourceResolver(), new FileDataSourceResolver(new FileFormatReaderRegistry([new PhpFileFormatReader(), new JsonFileFormatReader(), new YamlFileFormatReader()]))]));

        // Set default configuration to avoid normalization issues
        $dataProvider->setConfiguration([
            'normalization' => [
                'idAttribute' => 'id',
                'nameAttribute' => 'name',
            ],
        ]);

        return $dataProvider;
    }

    /**
     * Test basic repository manager functionality.
     */
    public function testBasicRepositoryManager(): void
    {
        $sources = [
            'products' => 'products',
        ];

        $dataProvider = $this->createDataProvider($sources);
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($dataProvider, new CriteriaEvaluator()), $dataProvider);

        $repository = $manager->getRepository('products');

        $this->assertInstanceOf(Repository::class, $repository);
        $this->assertSame(4, $repository->count());
        $this->assertSame(Entity::class, $repository->getClassName());
    }

    /**
     * Test repository manager with entity class resolution.
     */
    public function testEntityClassResolution(): void
    {
        $sources = [
            'custom_entity' => 'custom_entity',
        ];

        $dataProvider = $this->createDataProvider($sources);
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($dataProvider, new CriteriaEvaluator()), $dataProvider);

        // Test with string identifier (should use default entity class)
        $repository = $manager->getRepository('custom_entity');
        $this->assertSame(Entity::class, $repository->getClassName());
    }

    /**
     * Test repository manager error handling.
     */
    public function testErrorHandling(): void
    {
        $dataProvider = $this->createDataProvider([]);
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($dataProvider, new CriteriaEvaluator()), $dataProvider);

        // Test non-existent source
        $this->expectException(ManagerException::class);
        $manager->getRepository('non_existent');
    }

    /**
     * Test repository manager with non-existent entity class.
     */
    public function testNonExistentEntityClass(): void
    {
        $sources = [
            'products' => 'products',
        ];

        $dataProvider = $this->createDataProvider($sources);
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($dataProvider, new CriteriaEvaluator()), $dataProvider);

        $this->expectException(ManagerException::class);
        $manager->getRepository('NonExistent\Entity\Class');
    }

    /**
     * Test repository manager caching behavior.
     */
    public function testRepositoryCaching(): void
    {
        $sources = [
            'products' => 'products',
        ];

        $dataProvider = $this->createDataProvider($sources);
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($dataProvider, new CriteriaEvaluator()), $dataProvider);

        $repository1 = $manager->getRepository('products');
        $repository2 = $manager->getRepository('products');

        $this->assertSame($repository1, $repository2, 'Repository should be cached');
        $this->assertSame(4, $repository1->count());
    }

    /**
     * Test repository manager with multiple repositories.
     */
    public function testMultipleRepositoriesIntegration(): void
    {
        $sources = [
            'products' => 'products',
            'users' => 'users',
        ];

        $dataProvider = $this->createDataProvider($sources);
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($dataProvider, new CriteriaEvaluator()), $dataProvider);

        $productsRepo = $manager->getRepository('products');
        $usersRepo = $manager->getRepository('users');

        $this->assertSame(4, $productsRepo->count());
        $this->assertSame(3, $usersRepo->count());
        $this->assertNotSame($productsRepo, $usersRepo);
    }

    /**
     * Test that the data provider lists the identifiers of its configured
     * sources without loading any of them.
     */
    public function testDataProviderGetSources(): void
    {
        $sources = [
            'products' => 'products',
            'users' => 'users',
        ];

        $dataProvider = $this->createDataProvider($sources);

        $this->assertSame(['products', 'users'], $dataProvider->getSources());
    }

    /**
     * Test that a data provider with no configured sources lists none.
     */
    public function testDataProviderGetSourcesWhenEmpty(): void
    {
        $dataProvider = $this->createDataProvider([]);

        $this->assertSame([], $dataProvider->getSources());
    }

    /**
     * Test that the repository manager lists the identifiers of every
     * repository available through its data provider.
     */
    public function testGetAvailableRepositories(): void
    {
        $sources = [
            'products' => 'products',
            'users' => 'users',
        ];

        $dataProvider = $this->createDataProvider($sources);
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($dataProvider, new CriteriaEvaluator()), $dataProvider);

        $this->assertSame(
            ['products', 'users'],
            $manager->getAvailableRepositories()
        );
    }

    /**
     * Test that listing available repositories does not require any of them
     * to have been loaded first.
     */
    public function testGetAvailableRepositoriesDoesNotLoadRepositories(): void
    {
        $sources = [
            'products' => 'products',
        ];

        $dataProvider = $this->createDataProvider($sources);
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($dataProvider, new CriteriaEvaluator()), $dataProvider);

        // No se llamó getRepository() antes, y aun así debe listar el
        // identificador configurado.
        $this->assertSame(['products'], $manager->getAvailableRepositories());
    }

    /**
     * Test repository manager with repository operations.
     */
    public function testRepositoryOperations(): void
    {
        $sources = [
            'products' => 'products',
        ];

        $dataProvider = $this->createDataProvider($sources);
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($dataProvider, new CriteriaEvaluator()), $dataProvider);

        $repository = $manager->getRepository('products');

        // Test find
        $item = $repository->find('prod-001');
        $this->assertInstanceOf(Entity::class, $item);
        $this->assertTrue(isset($item->name));
        $this->assertSame('Laptop XPS', $item->name);

        // Test findAll
        $allItems = $repository->findAll();
        $this->assertCount(4, $allItems);

        // Test findBy
        $activeItems = $repository->findBy(['active' => true]);
        $this->assertCount(3, $activeItems);

        // Test findOneBy
        $computerItem = $repository->findOneBy(['category' => 'computers']);
        $this->assertInstanceOf(Entity::class, $computerItem);
        $this->assertTrue(isset($computerItem->category));
        $this->assertSame('computers', $computerItem->category);

        // Test count
        $this->assertSame(4, $repository->count());
        $this->assertSame(3, $repository->count(['active' => true]));
    }
}
