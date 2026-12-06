<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reads "now" from PostgreSQL so reservation expiry never depends on the clock of an app server.
 * Inside a transaction, PostgreSQL's now() is the transaction start time (stable for the whole workflow).
 */
final class DatabaseClock
{
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::parse(DB::selectOne('select now() as now')->now);
    }
}
