<?php

use Laravel\Nightwatch\Core;
use Laravel\Nightwatch\Records\CacheEvent;

it('configures cache event sample rate', function () {
    expect(config('nightwatch.sampling.cache_events'))->not->toBeNull();
});

it('registers noisy cache key patterns in rejectCacheKeys', function () {
    $core = app(Core::class);
    $reflection = new ReflectionClass($core);
    $property = $reflection->getProperty('rejectCacheKeys');
    $keys = $property->getValue($core);

    expect($keys)->toContain(
        'monitor_status_changes',
        '/^app_setting:/',
        '/^is_pinned_/',
        '/^monitor_view_/',
        '/^manual_check_cooldown_/',
        '/^server_resource_test_/',
        '/^[a-zA-Z0-9]{40}$/',
    );
});

it('retains cache failures and applies sampling rate to normal cache events', function () {
    $core = app(Core::class);
    $reflection = new ReflectionClass($core);
    $property = $reflection->getProperty('rejectCacheEventCallbacks');
    $callbacks = $property->getValue($core);

    expect($callbacks)->not->toBeEmpty();

    $callback = end($callbacks);

    config()->set('nightwatch.sampling.cache_events', 0.0);

    $writeFailure = new CacheEvent(store: 'redis', key: 'some_key', type: 'write-failure', duration: 10, ttl: 0);
    $deleteFailure = new CacheEvent(store: 'redis', key: 'some_key', type: 'delete-failure', duration: 10, ttl: 0);
    $normalHit = new CacheEvent(store: 'redis', key: 'some_key', type: 'hit', duration: 5, ttl: 0);

    expect($callback($writeFailure))->toBeFalse();
    expect($callback($deleteFailure))->toBeFalse();
    expect($callback($normalHit))->toBeTrue();

    config()->set('nightwatch.sampling.cache_events', 1.0);

    expect($callback($normalHit))->toBeFalse();
});
