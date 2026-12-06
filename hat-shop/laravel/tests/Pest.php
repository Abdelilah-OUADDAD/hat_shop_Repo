<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\TestCase;

/*
 | Feature tests use TRUNCATION (committed data), not RefreshDatabase's wrapping transaction:
 | concurrency tests need other connections/processes to see the data and take real row locks.
 */
uses(TestCase::class, DatabaseTruncation::class)->in('Feature');

require_once __DIR__.'/Support/helpers.php';
