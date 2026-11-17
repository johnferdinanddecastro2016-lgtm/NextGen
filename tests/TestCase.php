<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $application = parent::createApplication();
        $connection = $application['config']->get('database.default');
        $database = $application['config']->get('database.connections.'.$connection);

        if (! $application->environment('testing') || ($database['driver'] ?? null) !== 'sqlite' || ($database['database'] ?? null) !== ':memory:' || filled($database['url'] ?? null)) {
            throw new RuntimeException('Tests require the testing environment and an isolated in-memory SQLite database.');
        }

        return $application;
    }
}
