<?php

declare(strict_types=1);

/**
 * Derafu: Repository - Lightweight Data Source Management for PHP.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\TestsRepository\Fixture\Services;

use Derafu\Repository\Contract\CriteriaEvaluatorInterface;
use Doctrine\Common\Collections\Criteria;

/**
 * Evaluator that leaves out the archived rows and evaluates the criteria over
 * the rest with another evaluator.
 */
final class ArchivedRowsCriteriaEvaluator implements CriteriaEvaluatorInterface
{
    public function __construct(private readonly CriteriaEvaluatorInterface $evaluator)
    {
    }

    public function fields(Criteria $criteria): array
    {
        return $this->evaluator->fields($criteria);
    }

    public function filter(array $rows, Criteria $criteria): array
    {
        return $this->evaluator->filter(
            array_filter($rows, static fn (array $row): bool => ($row['archived'] ?? false) !== true),
            $criteria
        );
    }
}
