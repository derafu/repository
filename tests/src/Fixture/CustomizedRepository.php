<?php

declare(strict_types=1);

/**
 * Derafu: Repository - Lightweight Data Source Management for PHP.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsRepository\Fixture;

use ArrayAccess;
use ArrayObject;
use Derafu\Repository\Repository;
use stdClass;

/**
 * Repository that gives its rows a default status, leaves the archived rows
 * out of the searches, puts the pinned rows first and marks its entities.
 *
 * @extends Repository<stdClass>
 */
final class CustomizedRepository extends Repository
{
    /**
     * @param string|array<array-key, mixed>|ArrayAccess<*, *>|ArrayObject<*, *> $source
     */
    protected function load(string|array|ArrayAccess|ArrayObject $source): void
    {
        if (is_array($source)) {
            foreach ($source as $key => $row) {
                if (is_array($row)) {
                    $source[$key] = $row + ['status' => 'active'];
                }
            }
        }

        parent::load($source);
    }

    /**
     * @param array<array-key, mixed> $item
     * @param array<array-key, mixed> $criteria
     */
    protected function matchCriteria(array $item, array $criteria): bool
    {
        return ($item['archived'] ?? false) !== true && parent::matchCriteria($item, $criteria);
    }

    /**
     * @param array<array-key, mixed> $results
     * @param array<array-key, 'ASC'|'DESC'> $orderBy
     * @return array<array-key, array<string, mixed>>
     */
    protected function applyOrderBy(array $results, array $orderBy): array
    {
        $ordered = parent::applyOrderBy($results, $orderBy);
        $pinned = array_filter($ordered, static fn (array $row): bool => ($row['pinned'] ?? false) === true);

        return $pinned + $ordered;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function createEntity(array $data): object
    {
        $entity = parent::createEntity($data);
        $entity->customized = true;

        return $entity;
    }
}
