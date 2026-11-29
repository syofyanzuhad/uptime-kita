<?php

use App\Models\AppSetting;
use App\Models\Monitor;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->regularUser = User::factory()->create(['is_admin' => false]);
});

describe('UptimeCheckSettings', function () {
    it('prevents non-admins from accessing uptime check settings', function () {
        $this->actingAs($this->regularUser)
            ->get('/settings/uptime-check')
            ->assertForbidden();
    });

    it('allows admins to view uptime check settings', function () {
        $this->withoutExceptionHandling();
        AppSetting::set('uptime_minimum_check_interval', 3);
        AppSetting::set('uptime_default_check_interval', 10);

        $this->actingAs($this->admin)
            ->get('/settings/uptime-check')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/UptimeCheck')
                ->where('settings.minimum_check_interval', 3)
                ->where('settings.default_check_interval', 10)
            );
    });

    it('allows admins to update interval settings', function () {
        $this->actingAs($this->admin)
            ->put('/settings/uptime-check', [
                'minimum_check_interval' => 5,
                'default_check_interval' => 15,
            ])
            ->assertRedirect();

        expect((int) AppSetting::get('uptime_minimum_check_interval'))->toBe(5);
        expect((int) AppSetting::get('uptime_default_check_interval'))->toBe(15);
    });

    it('enforces minimum check interval on Monitor models dynamically', function () {
        AppSetting::set('uptime_minimum_check_interval', 10);

        $monitor = Monitor::factory()->create([
            'uptime_check_interval_in_minutes' => 3,
        ]);

        // Accessor should enforce the floor of 10
        expect($monitor->uptime_check_interval_in_minutes)->toBe(10);

        // Lower the floor to 2
        AppSetting::set('uptime_minimum_check_interval', 2);
        $monitor->refresh();
        expect($monitor->uptime_check_interval_in_minutes)->toBe(3);
    });
});
