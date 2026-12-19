<?php

use Illuminate\Support\Facades\DB;

it('boots and serves the health endpoint', function () {
    $this->get('/up')->assertOk();
});

it('runs against PostgreSQL', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql');
});
