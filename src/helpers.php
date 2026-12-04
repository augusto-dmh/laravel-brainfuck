<?php

declare(strict_types=1);

use Laravel\Brainfuck\Cache\CacheManager;
use Laravel\Brainfuck\Broadcasting\BroadcastManager;
use Laravel\Brainfuck\Broadcasting\FileBroadcaster;
use Laravel\Brainfuck\Config\Repository;
use Laravel\Brainfuck\Database\DatabaseManager;
use Laravel\Brainfuck\Events\EventDispatcher;
use Laravel\Brainfuck\Foundation\Application;
use Laravel\Brainfuck\Http\Client\Client;
use Laravel\Brainfuck\Queue\Job;
use Laravel\Brainfuck\Queue\QueueManager;
use Laravel\Brainfuck\Support\Env;
use Laravel\Brainfuck\Workflow\WorkflowManager;

if (! function_exists('app')) {
    /**
     * Resolve the application or a binding from its container.
     */
    function app(?string $abstract = null): mixed
    {
        $application = Application::instance();

        if ($application === null) {
            throw new RuntimeException('The application has not been bootstrapped.');
        }

        return $abstract === null ? $application : $application->make($abstract);
    }
}

if (! function_exists('config')) {
    /**
     * Read configuration values with dot notation, or get the repository.
     */
    function config(?string $key = null, mixed $default = null): mixed
    {
        /** @var Repository $repository */
        $repository = app('config');

        return $key === null ? $repository : $repository->get($key, $default);
    }
}

if (! function_exists('env')) {
    /**
     * Read an environment value, falling back to a default.
     */
    function env(string $key, ?string $default = null): ?string
    {
        return Env::get($key, $default);
    }
}

if (! function_exists('db')) {
    /**
     * Resolve the database manager.
     */
    function db(): DatabaseManager
    {
        $manager = app(DatabaseManager::class);

        if (! $manager instanceof DatabaseManager) {
            throw new RuntimeException('The database manager could not be resolved.');
        }

        return $manager;
    }
}

if (! function_exists('cache')) {
    /**
     * Resolve the cache manager, or read a key from the default store.
     */
    function cache(?string $key = null, mixed $default = null): mixed
    {
        $manager = app(CacheManager::class);

        if (! $manager instanceof CacheManager) {
            throw new RuntimeException('The cache manager could not be resolved.');
        }

        return $key === null ? $manager : $manager->store()->get($key, $default);
    }
}

if (! function_exists('http')) {
    /**
     * Resolve the HTTP client.
     */
    function http(): Client
    {
        $client = app(Client::class);

        if (! $client instanceof Client) {
            throw new RuntimeException('The HTTP client could not be resolved.');
        }

        return $client;
    }
}

if (! function_exists('queue')) {
    /**
     * Resolve the queue manager.
     */
    function queue(): QueueManager
    {
        $manager = app(QueueManager::class);

        if (! $manager instanceof QueueManager) {
            throw new RuntimeException('The queue manager could not be resolved.');
        }

        return $manager;
    }
}

if (! function_exists('dispatch')) {
    /**
     * Push a job onto the default queue and return its id.
     */
    function dispatch(Job $job): string
    {
        return queue()->push($job);
    }
}

if (! function_exists('workflow')) {
    /**
     * Resolve the workflow manager.
     */
    function workflow(): WorkflowManager
    {
        $manager = app(WorkflowManager::class);

        if (! $manager instanceof WorkflowManager) {
            throw new RuntimeException('The workflow manager could not be resolved.');
        }

        return $manager;
    }
}

if (! function_exists('event')) {
    /**
     * Dispatch an event and return it.
     */
    function event(object|string $event, mixed $payload = null): mixed
    {
        $dispatcher = app(EventDispatcher::class);

        if (! $dispatcher instanceof EventDispatcher) {
            throw new RuntimeException('The event dispatcher could not be resolved.');
        }

        return $dispatcher->dispatch($event, $payload);
    }
}

if (! function_exists('broadcast')) {
    /**
     * Publish a message to a broadcast channel.
     */
    function broadcast(string $channel, string $event, mixed $data = null): void
    {
        $manager = app(BroadcastManager::class);

        if (! $manager instanceof BroadcastManager) {
            throw new RuntimeException('The broadcast manager could not be resolved.');
        }

        $manager->publish($channel, $event, $data);
    }
}

if (! function_exists('base_path')) {
    /**
     * Build a path relative to the application root.
     */
    function base_path(string $path = ''): string
    {
        /** @var Application $application */
        $application = app();

        return $application->basePath($path);
    }
}

if (! function_exists('database_path')) {
    /**
     * Build a path inside the database directory.
     */
    function database_path(string $path = ''): string
    {
        return base_path('database'.($path === '' ? '' : '/'.$path));
    }
}

if (! function_exists('storage_path')) {
    /**
     * Build a path inside the storage directory.
     */
    function storage_path(string $path = ''): string
    {
        return base_path('storage'.($path === '' ? '' : '/'.$path));
    }
}
