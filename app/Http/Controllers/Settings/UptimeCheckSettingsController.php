<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateUptimeCheckSettingsRequest;
use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class UptimeCheckSettingsController extends Controller
{
    /**
     * Display the uptime check interval settings page.
     */
    public function index(): Response
    {
        if (! auth()->user()?->is_admin) {
            abort(HttpResponse::HTTP_FORBIDDEN, 'Only administrators can access uptime check settings.');
        }

        $minInterval = (int) AppSetting::get('uptime_minimum_check_interval', config('uptime-monitor.uptime_check.minimum_run_interval_in_minutes', 0));
        $defaultInterval = (int) AppSetting::get('uptime_default_check_interval', 5);

        return Inertia::render('settings/UptimeCheck', [
            'settings' => [
                'minimum_check_interval' => $minInterval,
                'default_check_interval' => $defaultInterval,
            ],
            'envSettings' => [
                'env_minimum_check_interval' => (int) config('uptime-monitor.uptime_check.minimum_run_interval_in_minutes', 0),
            ],
        ]);
    }

    /**
     * Update uptime check interval settings.
     */
    public function update(UpdateUptimeCheckSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        AppSetting::set('uptime_minimum_check_interval', $validated['minimum_check_interval']);
        AppSetting::set('uptime_default_check_interval', $validated['default_check_interval']);

        return back()->with('success', 'Uptime check settings updated successfully.');
    }
}
