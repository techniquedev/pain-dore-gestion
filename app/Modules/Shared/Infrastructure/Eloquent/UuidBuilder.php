<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure\Eloquent;

use App\Modules\Shared\Domain\Id;
use App\Modules\Shared\Infrastructure\Casts\BinaryUuid;
use Closure;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Convertit automatiquement les UUID texte en binaire dans les clauses where
 * sur les colonnes castées en BinaryUuid. Couvre find(), whereKey(), les
 * relations et le chargement anticipé (eager loading).
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends Builder<TModel>
 */
class UuidBuilder extends Builder
{
    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        if (is_string($column) && $this->isUuidColumn($column)) {
            if (func_num_args() === 2) {
                [$value, $operator] = [$operator, '='];
            }

            return parent::where($column, $operator, $this->convert($value), $boolean);
        }

        return parent::where(...func_get_args());
    }

    /** @param  mixed  $values */
    public function whereIn($column, $values, $boolean = 'and', $not = false)
    {
        if (is_string($column) && $this->isUuidColumn($column)) {
            $values = $this->convertMany($values);
        }
        $this->query->whereIn($column, $values, $boolean, $not);

        return $this;
    }

    /** @param  mixed  $values */
    public function whereNotIn($column, $values, $boolean = 'and')
    {
        return $this->whereIn($column, $values, $boolean, true);
    }

    public function whereKey($id)
    {
        if (is_array($id) || $id instanceof Arrayable) {
            return $this->whereIn($this->model->getQualifiedKeyName(), $id);
        }

        return parent::whereKey($id);
    }

    public function whereKeyNot($id)
    {
        if (is_array($id) || $id instanceof Arrayable) {
            return $this->whereNotIn($this->model->getQualifiedKeyName(), $id);
        }

        return parent::whereKeyNot($id);
    }

    private function isUuidColumn(string $column): bool
    {
        $name = str_contains($column, '.') ? substr($column, strrpos($column, '.') + 1) : $column;

        return ($this->model->getCasts()[$name] ?? null) === BinaryUuid::class;
    }

    private function convert(mixed $value): mixed
    {
        if ($value instanceof Closure || $value === null) {
            return $value;
        }

        return Id::isUuid($value) ? Id::toBytes($value) : $value;
    }

    /** @return array<int, mixed>|mixed */
    private function convertMany(mixed $values): mixed
    {
        if ($values instanceof Arrayable) {
            $values = $values->toArray();
        }
        if (! is_array($values)) {
            return $values;
        }

        return array_map(fn ($v) => $this->convert($v), array_values($values));
    }
}
