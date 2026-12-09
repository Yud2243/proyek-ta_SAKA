<?php

namespace App\Support;

use DomainException;
use stdClass;

class CatalogJsonMapping
{
    public function records(mixed $document, array $mapping): array
    {
        $collection = empty($mapping['collection'])
            ? $document
            : $this->get($document, $mapping['collection']);

        if (! is_array($collection) || ! array_is_list($collection)) {
            throw new DomainException('Pemetaan tidak menunjuk ke daftar produk JSON.');
        }

        return $collection;
    }

    public function project(mixed $document, array $mapping, array $fields): array
    {
        $records = [];
        foreach ($this->records($document, $mapping) as $index => $record) {
            if (! $record instanceof stdClass) {
                continue;
            }

            $values = new stdClass;
            foreach ($fields as $name => $path) {
                $value = $this->get($record, $path);
                if (is_scalar($value) || $value === null) {
                    $values->{$name} = $value;
                }
            }
            $records[] = ['index' => $index, 'fields' => $values];
        }

        return $records;
    }

    public function set(stdClass $record, string $path, string|int|float|null $value): void
    {
        $segments = explode('.', $path);
        $field = array_pop($segments);
        foreach ($segments as $segment) {
            if (! property_exists($record, $segment)) {
                $record->{$segment} = new stdClass;
            }
            if (! $record->{$segment} instanceof stdClass) {
                throw new DomainException('Path pemetaan melewati nilai yang sudah ada.');
            }
            $record = $record->{$segment};
        }

        if (is_array($record->{$field} ?? null) || is_object($record->{$field} ?? null)) {
            throw new DomainException('Nilai pemetaan harus menunjuk ke satu field, bukan objek atau daftar.');
        }
        $record->{$field} = $value;
    }

    private function get(mixed $value, string $path): mixed
    {
        foreach (explode('.', $path) as $field) {
            if (! $value instanceof stdClass || ! property_exists($value, $field)) {
                return null;
            }
            $value = $value->{$field};
        }

        return $value;
    }
}
