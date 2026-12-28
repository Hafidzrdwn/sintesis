<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * RefreshDatabase mengosongkan seluruh tabel, sehingga pengujian hanya boleh
     * berjalan pada basis data khusus uji.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $database = (string) config('database.connections.'.config('database.default').'.database');

        if ($database !== ':memory:' && ! str_contains($database, 'phpunit')) {
            throw new RuntimeException("Pengujian dihentikan: \"{$database}\" bukan basis data uji.");
        }
    }
}
