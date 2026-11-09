<?php

declare(strict_types=1);

/**
 * Derafu: Repository - Lightweight Data Source Management for PHP.
 *
 * Copyright (c) 2025 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

namespace Derafu\Repository\Service\DataSource;

use BackedEnum;
use Derafu\Repository\Contract\DataSourceInterface;
use Derafu\Repository\Exception\DataProviderException;
use Derafu\Value\Exception\ValueException;
use Derafu\Value\ValueType;

/**
 * Data source that reads data from the cases of a backed enum.
 *
 * The enum does not need to know about this package in any way: it only
 * needs to be a backed enum. Each case is exposed as `value => name`, the
 * same shape a plain list of values already has, so DataProvider normalizes
 * it exactly like any other source (respecting the configured `idAttribute`
 * and `nameAttribute`).
 */
final class EnumDataSource implements DataSourceInterface
{
    /**
     * Data source constructor.
     *
     * @param string $enumClass Backed enum class to read cases from. It is
     * validated (and rejected with a clear exception) when read, so it is not
     * typed as `class-string`.
     */
    public function __construct(
        private readonly string $enumClass,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * @throws DataProviderException
     */
    public function read(): array
    {
        try {
            $enumClass = ValueType::classString(BackedEnum::class)->parse($this->enumClass);
        } catch (ValueException $exception) {
            throw new DataProviderException([
                '{enum} must be a backed enum to be used as an enum data source.',
                'enum' => $this->enumClass,
            ], previous: $exception);
        }

        $data = [];
        foreach ($enumClass::cases() as $case) {
            $data[$case->value] = $case->name;
        }

        return $data;
    }
}
