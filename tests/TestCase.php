<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Тесты гоняются на sqlite, а продакшен — PostgreSQL. SQLite не знает
        // ILIKE, поэтому регистрируем одноимённую функцию: подстрочный поиск
        // без учёта регистра. Шаблон всегда вида %термин% (SearchesLists),
        // \% и \_ внутри — литералы.
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction(
                'ilike',
                static function (?string $value, string $pattern): bool {
                    if (str_starts_with($pattern, '%')) {
                        $pattern = substr($pattern, 1);
                    }

                    if (str_ends_with($pattern, '%')) {
                        $pattern = substr($pattern, 0, -1);
                    }

                    $term = str_replace(['\\%', '\\_'], ['%', '_'], $pattern);

                    return $term !== '' && mb_stripos((string) $value, $term) !== false;
                },
                2,
            );
        }
    }
}
