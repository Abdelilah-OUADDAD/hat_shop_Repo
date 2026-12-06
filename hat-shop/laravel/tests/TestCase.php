<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** The only database the automated tests may ever touch. */
    public const TEST_DATABASE = 'hats_testing';

    /**
     * SAFETY: the tests wipe and rebuild tables. Docker (or a .env file) may point the app at the
     * development database, so we do not trust the environment: we force the test database on the
     * connection Laravel will actually use, then verify it BEFORE anything touches the database.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $app['config']->set("database.connections.{$connection}.database", self::TEST_DATABASE);

        $database = (string) $app['config']->get("database.connections.{$connection}.database");
        if (! str_ends_with($database, '_testing')) {
            throw new RuntimeException("REFUSING TO RUN: tests would use database '{$database}', not a *_testing database.");
        }

        return $app;
    }
}
