<?php

use App\Models\AppSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('stores and retrieves settings with caching', function () {
    expect(AppSetting::get('uptime_minimum_interval', 0))->toBe(0);

    AppSetting::set('uptime_minimum_interval', 3);

    expect(AppSetting::get('uptime_minimum_interval'))->toBe('3');

    AppSetting::remove('uptime_minimum_interval');

    expect(AppSetting::get('uptime_minimum_interval', 'default'))->toBe('default');
});
