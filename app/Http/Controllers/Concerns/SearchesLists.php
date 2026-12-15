<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The partial-match search of the lists (feedback item 9): the `q` parameter
 * filters by a part of the text. The comparison is case-insensitive; the
 * wildcards of the user input are escaped, so «50%» finds the literal percent.
 */
trait SearchesLists
{
    /**
     * The trimmed search term or null when the parameter is empty.
     */
    protected function searchTerm(Request $request): ?string
    {
        $term = trim((string) $request->string('q'));

        return $term === '' ? null : $term;
    }

    /**
     * The term as a pattern for the search with the escaped wildcards.
     */
    protected function likePattern(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
    }

    /**
     * The search condition on a column ($column is a code-controlled name,
     * not user input): the `ilike` operator on PostgreSQL; on the other
     * drivers (the tests run on SQLite) — the same-named function registered
     * in tests/TestCase.
     */
    protected function applySearch(Builder $builder, string $column, string $pattern): Builder
    {
        if ($builder->getConnection()->getDriverName() === 'pgsql') {
            return $builder->where($column, 'ilike', $pattern);
        }

        return $builder->whereRaw("ilike({$column}, ?)", [$pattern]);
    }

    /**
     * The same condition joined with `or` (the global search combines the
     * name and the phone).
     */
    protected function orApplySearch(Builder $builder, string $column, string $pattern): Builder
    {
        if ($builder->getConnection()->getDriverName() === 'pgsql') {
            return $builder->orWhere($column, 'ilike', $pattern);
        }

        return $builder->orWhereRaw("ilike({$column}, ?)", [$pattern]);
    }
}
