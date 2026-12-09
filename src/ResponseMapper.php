<?php

declare(strict_types=1);

namespace IoTDB\RestConnector;

final class ResponseMapper
{
    public static function map(array $payload, ApiModel $model): QueryResult
    {
        $data = self::resultPayload($payload);
        $columns = self::firstList($data, $model === ApiModel::TREE
            ? ['column_names', 'columnNames', 'expressions', 'columns']
            : ['column_names', 'columnNames', 'columns', 'expressions']);
        $types = self::firstList($data, ['data_types', 'dataTypes', 'dataTypeList', 'column_types', 'columnTypes']);
        $timestamps = self::firstList($data, ['timestamps']);
        $rows = self::firstList($data, ['rows', 'data']);
        $values = self::firstList($data, ['values']);

        if ($rows !== []) {
            [$columns, $types, $rows] = self::mapRows($rows, $columns, $timestamps, $types);
        } elseif ($values !== []) {
            if ($model === ApiModel::TREE && self::isColumnar($values)) {
                [$columns, $types, $rows] = self::mapTreeColumns($columns, $types, $timestamps, $values);
            } else {
                [$columns, $types, $rows] = self::mapRows($values, $columns, $timestamps, $types);
            }
        }

        if ($columns === [] && $rows !== []) {
            $columns = self::generatedColumns(count($rows[0]));
        }
        $types = self::alignTypes($types, $columns);
        $rows = self::alignRows($rows, count($columns));

        return new QueryResult(
            array_map(static fn (mixed $column): string => (string) $column, $columns),
            $types,
            $rows,
            $payload,
        );
    }

    private static function resultPayload(array $payload): array
    {
        $data = $payload['data'] ?? null;
        return is_array($data) && !array_is_list($data) ? $data : $payload;
    }

    private static function mapTreeColumns(array $columns, array $types, array $timestamps, array $values): array
    {
        $rowCount = count($timestamps);
        foreach ($values as $columnValues) {
            $rowCount = max($rowCount, count($columnValues));
        }

        $timeColumn = self::hasTimeColumn($columns);
        $needsTimestamp = $timestamps !== [] && !$timeColumn;
        if ($timeColumn) {
            $needsTimestamp = count($columns) > count($values);
        }

        $columnValueCount = count($columns) - ($timeColumn && $needsTimestamp ? 1 : 0);
        while ($columnValueCount < count($values)) {
            $columns[] = 'column_' . ($columnValueCount + 1);
            $columnValueCount++;
        }

        if ($needsTimestamp && !$timeColumn) {
            array_unshift($columns, 'Time');
            if (count($types) <= count($columns) - 1) {
                array_unshift($types, 'TIMESTAMP');
            }
        } elseif ($needsTimestamp && $timeColumn && count($types) < count($columns)) {
            array_unshift($types, 'TIMESTAMP');
        }

        $rows = [];
        for ($rowIndex = 0; $rowIndex < $rowCount; $rowIndex++) {
            $row = [];
            if ($needsTimestamp) {
                $row[] = $timestamps[$rowIndex] ?? null;
            }
            foreach ($values as $columnValues) {
                $row[] = $columnValues[$rowIndex] ?? null;
            }
            $rows[] = $row;
        }

        return [$columns, $types, $rows];
    }

    private static function mapRows(array $sourceRows, array $columns, array $timestamps, array $types): array
    {
        $rows = [];
        foreach ($sourceRows as $sourceRow) {
            if (!is_array($sourceRow)) {
                $rows[] = [$sourceRow];
            } elseif (array_is_list($sourceRow)) {
                $rows[] = array_values($sourceRow);
            } elseif ($columns !== []) {
                $rows[] = array_map(static fn (mixed $column): mixed => $sourceRow[$column] ?? null, $columns);
            } else {
                $rows[] = array_values($sourceRow);
            }
        }

        if ($columns === [] && $rows !== []) {
            $columns = self::generatedColumns(count($rows[0]));
        }

        if ($timestamps !== [] && count($timestamps) === count($rows) && !self::hasTimeColumn($columns)) {
            array_unshift($columns, 'Time');
            if (count($types) <= count($columns) - 1) {
                array_unshift($types, 'TIMESTAMP');
            }
            foreach ($rows as $index => &$row) {
                array_unshift($row, $timestamps[$index]);
            }
            unset($row);
        }

        return [$columns, $types, $rows];
    }

    private static function firstList(array $payload, array $keys): array
    {
        $empty = null;
        foreach ($keys as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                $values = array_values($payload[$key]);
                if ($values !== []) {
                    return $values;
                }
                $empty = [];
            }
        }

        return $empty ?? [];
    }

    private static function isColumnar(array $values): bool
    {
        foreach ($values as $value) {
            if (!is_array($value)) {
                return false;
            }
        }

        return $values !== [];
    }

    private static function hasTimeColumn(array $columns): bool
    {
        return isset($columns[0]) && in_array(strtolower((string) $columns[0]), ['time', 'timestamp'], true);
    }

    private static function generatedColumns(int $count): array
    {
        $columns = [];
        for ($index = 0; $index < $count; $index++) {
            $columns[] = 'column_' . ($index + 1);
        }

        return $columns;
    }

    private static function alignTypes(array $types, array $columns): array
    {
        $types = array_map(static fn (mixed $type): string => (string) $type, $types);
        return array_slice(array_pad($types, count($columns), ''), 0, count($columns));
    }

    private static function alignRows(array $rows, int $columnCount): array
    {
        $aligned = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? array_values($row) : [$row];
            $aligned[] = array_slice(array_pad($row, $columnCount, null), 0, $columnCount);
        }

        return $aligned;
    }
}
