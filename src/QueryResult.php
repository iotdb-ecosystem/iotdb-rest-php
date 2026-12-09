<?php

declare(strict_types=1);

namespace IoTDB\RestConnector;

final class QueryResult
{
    public function __construct(
        public readonly array $columns,
        public readonly array $types,
        public readonly array $rows,
        public readonly array $raw,
    ) {
    }

    public function first(): ?array
    {
        return $this->rows[0] ?? null;
    }

    public function toAssociativeRows(): array
    {
        $mapped = [];
        foreach ($this->rows as $row) {
            $mapped[] = array_combine($this->columns, array_pad(array_slice($row, 0, count($this->columns)), count($this->columns), null)) ?: [];
        }

        return $mapped;
    }
}
