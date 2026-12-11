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

use Derafu\Repository\Exception\ManagerException;
use Derafu\Repository\Factory\DataProviderRepositoryFactory;
use Derafu\Repository\Repository;
use Derafu\Repository\Service\ArrayRepositorySourceProvider;
use Derafu\Repository\Service\CriteriaEvaluator;
use Derafu\Repository\Service\DataProvider;
use Derafu\Repository\Service\DataSource\DataSourceResolverRegistry;
use Derafu\Repository\Service\DataSource\EnumDataSourceResolver;
use Derafu\Repository\Service\DataSource\FileDataSource;
use Derafu\Repository\Service\DataSource\FileDataSourceResolver;
use Derafu\Repository\Service\DataSource\FileFormat\FileFormatReaderRegistry;
use Derafu\Repository\Service\DataSource\FileFormat\JsonFileFormatReader;
use Derafu\Repository\Service\DataSource\FileFormat\PhpFileFormatReader;
use Derafu\Repository\Service\DataSource\FileFormat\YamlFileFormatReader;
use Derafu\Repository\Service\RepositoryManager;
use Derafu\Repository\Translation\RepositoryTranslationResourceProvider;
use Derafu\TestsRepository\Fixture\Factory\SqliteRepository;
use Derafu\TestsRepository\Fixture\Services\SqliteFileRepositoryFactory;
use Derafu\TestsRepository\Fixture\Services\SqliteRepositoryFactory;
use Derafu\Translation\TranslatorFactory;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[UsesClass(ArrayRepositorySourceProvider::class)]
#[UsesClass(CriteriaEvaluator::class)]
#[UsesClass(JsonFileFormatReader::class)]
#[UsesClass(YamlFileFormatReader::class)]
#[CoversClass(RepositoryManager::class)]
#[UsesClass(DataProviderRepositoryFactory::class)]
#[UsesClass(Repository::class)]
#[UsesClass(DataProvider::class)]
#[UsesClass(DataSourceResolverRegistry::class)]
#[UsesClass(EnumDataSourceResolver::class)]
#[UsesClass(FileDataSource::class)]
#[UsesClass(FileDataSourceResolver::class)]
#[UsesClass(FileFormatReaderRegistry::class)]
#[UsesClass(PhpFileFormatReader::class)]
#[UsesClass(RepositoryTranslationResourceProvider::class)]
final class RepositoryFactoriesTest extends TestCase
{
    public function testRegisteredFactoryCreatesALiveDatabaseRepositoryWithoutADataProvider(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite is required for the live database adapter test.');
        }
        $connection = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $connection->exec('CREATE TABLE catalog (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $connection->exec("INSERT INTO catalog VALUES (1, 'Alpha'), (2, 'Beta')");
        $factory = new SqliteRepositoryFactory($connection);
        // An explicit factory must not require this interface or entity to exist.
        $id = 'App\Contract\DatabaseCatalogInterface';
        $manager = new RepositoryManager(factories: [$id => $factory]);
        $this->assertSame([$id], $manager->getAvailableRepositories());
        $repository = $manager->getRepository($id);
        $this->assertInstanceOf(SqliteRepository::class, $repository);
        $this->assertSame(stdClass::class, $repository->getClassName());
        $this->assertSame(['id' => 1, 'name' => 'Alpha'], $this->row($repository->find(1)));
        $this->assertNull($repository->find(9));
        $this->assertCount(2, $repository->findAll());
        $this->assertSame(2, $repository->count());
        $this->assertSame(1, $repository->count(['name' => 'Beta']));
        $this->assertSame([['id' => 2, 'name' => 'Beta']], array_map(get_object_vars(...), $repository->findBy([], ['id' => 'DESC'], 1)));
        $this->assertSame([['id' => 2, 'name' => 'Beta']], array_map(get_object_vars(...), $repository->findBy([], ['id' => 'ASC'], 1, 1)));
        $this->assertSame(['id' => 2, 'name' => 'Beta'], $this->row($repository->findOneBy(['name' => 'Beta'])));
        $connection->exec("INSERT INTO catalog VALUES (3, 'Gamma')");
        $this->assertSame($repository, $manager->getRepository($id));
        $this->assertSame(3, $repository->count());
        $this->assertSame(['id' => 3, 'name' => 'Gamma'], $this->row($repository->find(3)));
    }

    public function testExplicitFactoryOverridesDataProviderWithoutReadingOrResolvingEntities(): void
    {
        // The provider can not read any source: if the manager asked it for
        // the rows of items, the repository would fail.
        $provider = new DataProvider(
            [new ArrayRepositorySourceProvider(['items' => '/missing/items.php', 'files' => '/missing/files.php'])],
            new DataSourceResolverRegistry([])
        );
        $factory = new SqliteRepositoryFactory(new PDO('sqlite::memory:'));
        $manager = new RepositoryManager(dataProvider: $provider, factories: ['items' => $factory, 'database' => $factory]);
        $this->assertSame(['items', 'files', 'database'], $manager->getAvailableRepositories());
        $repository = $manager->getRepository('items');
        $this->assertInstanceOf(SqliteRepository::class, $repository);
        $this->assertSame($repository, $manager->getRepository('items'));
    }

    public function testExplicitAndFileRepositoriesCoexist(): void
    {
        $factory = new SqliteRepositoryFactory(new PDO('sqlite::memory:'));
        $provider = new DataProvider([new ArrayRepositorySourceProvider(['files' => dirname(__DIR__) . '/fixtures/products.php'])], new DataSourceResolverRegistry([new EnumDataSourceResolver(), new FileDataSourceResolver(new FileFormatReaderRegistry([new PhpFileFormatReader(), new JsonFileFormatReader(), new YamlFileFormatReader()]))]));
        $manager = new RepositoryManager(new DataProviderRepositoryFactory($provider, new CriteriaEvaluator()), $provider, ['database' => $factory]);
        $this->assertSame(['files', 'database'], $manager->getAvailableRepositories());
        $databaseRepository = $manager->getRepository('database');
        $this->assertInstanceOf(SqliteRepository::class, $databaseRepository);
        $this->assertSame($databaseRepository, $manager->getRepository('database'));
        $files = $manager->getRepository('files');
        $this->assertInstanceOf(Repository::class, $files);
        $this->assertSame(4, $files->count());
        $this->assertSame($files, $manager->getRepository('files'));
    }

    public function testMissingRegistrationWithoutDataProviderHasATranslatableError(): void
    {
        $manager = new RepositoryManager();
        $this->assertSame([], $manager->getAvailableRepositories());
        try {
            $manager->getRepository('unknown');
            $this->fail('A missing repository must be rejected.');
        } catch (ManagerException $exception) {
            $this->assertSame('No repository factory configured for unknown.', $exception->getMessage());
            $translator = TranslatorFactory::create('es', resourceProviders: [new RepositoryTranslationResourceProvider()]);
            $this->assertSame('No hay una fábrica de repositorios configurada para unknown.', $exception->trans($translator));
        }
    }

    public function testFailedFactoryIsNotCachedAndCanBeRetried(): void
    {
        $directory = sys_get_temp_dir() . '/' . uniqid('derafu_repository_sqlite_', true);
        $manager = new RepositoryManager(factories: ['database' => new SqliteFileRepositoryFactory($directory . '/catalog.sqlite')]);
        try {
            $manager->getRepository('database');
            $this->fail('The initial factory failure must be propagated.');
        } catch (ManagerException $exception) {
            $this->assertSame('SQLSTATE[HY000] [14] unable to open database file', $exception->getMessage());
            $this->assertInstanceOf(PDOException::class, $exception->getPrevious());
            $this->assertSame(0, $exception->getCode());
        }

        mkdir($directory);
        try {
            $repository = $manager->getRepository('database');
            $this->assertInstanceOf(SqliteRepository::class, $repository);
            $this->assertSame($repository, $manager->getRepository('database'));
        } finally {
            @unlink($directory . '/catalog.sqlite');
            rmdir($directory);
        }
    }

    /** @return array<string, mixed> */
    private function row(?object $row): array
    {
        $this->assertInstanceOf(stdClass::class, $row);

        $values = [];
        foreach (get_object_vars($row) as $key => $value) {
            $this->assertIsString($key);
            $values[$key] = $value;
        }

        return $values;
    }
}
