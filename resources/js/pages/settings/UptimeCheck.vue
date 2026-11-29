<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

import HeadingSmall from '@/components/HeadingSmall.vue';
import Icon from '@/components/Icon.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import Input from '@/components/ui/input/Input.vue';
import Label from '@/components/ui/label/Label.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem } from '@/types';

interface UptimeSettings {
    minimum_check_interval: number;
    default_check_interval: number;
}

interface EnvSettings {
    env_minimum_check_interval: number;
}

interface Props {
    settings: UptimeSettings;
    envSettings: EnvSettings;
}

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Uptime Check Settings', href: '/settings/uptime-check' }];

const form = useForm({
    minimum_check_interval: props.settings.minimum_check_interval,
    default_check_interval: props.settings.default_check_interval,
});

const saveSuccess = ref(false);

const submit = () => {
    form.put('/settings/uptime-check', {
        preserveScroll: true,
        onSuccess: () => {
            saveSuccess.value = true;
            setTimeout(() => {
                saveSuccess.value = false;
            }, 3000);
        },
    });
};

const intervalPresets = [1, 2, 3, 5, 10, 15, 30, 60];
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Uptime Check Settings" />

        <SettingsLayout>
            <div class="space-y-6">
                <HeadingSmall
                    title="Uptime Check Settings"
                    description="Configure global monitoring interval limits and defaults without redeploying."
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Interval Policies</CardTitle>
                        <CardDescription>
                            Define the minimum execution interval and default rate for new monitors.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form @submit.prevent="submit" class="space-y-6">
                            <!-- Minimum Check Interval -->
                            <div class="space-y-2">
                                <Label for="minimum_check_interval">Minimum Allowed Check Interval (Minutes)</Label>
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                    <Input
                                        id="minimum_check_interval"
                                        type="number"
                                        min="0"
                                        max="60"
                                        v-model.number="form.minimum_check_interval"
                                        class="h-10 w-full sm:w-36"
                                    />
                                    <span class="text-xs text-muted-foreground">
                                        (Set to 0 to disable minimum restriction; 1-60 minutes otherwise)
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-1.5 pt-1">
                                    <button
                                        v-for="preset in [0, 1, 2, 3, 5, 10]"
                                        :key="preset"
                                        type="button"
                                        @click="form.minimum_check_interval = preset"
                                        class="cursor-pointer rounded-lg border border-border px-2.5 py-1 text-xs font-semibold transition-colors hover:bg-muted"
                                        :class="form.minimum_check_interval === preset ? 'border-primary bg-primary/10 text-primary' : 'text-muted-foreground'"
                                    >
                                        {{ preset === 0 ? '0 (Off)' : `${preset}m` }}
                                    </button>
                                </div>
                                <p v-if="form.errors.minimum_check_interval" class="text-xs text-destructive">
                                    {{ form.errors.minimum_check_interval }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Monitors attempting to check faster than this interval will be capped at this minimum.
                                    <span v-if="props.envSettings.env_minimum_check_interval > 0" class="font-medium text-foreground">
                                        Env fallback: {{ props.envSettings.env_minimum_check_interval }}m
                                    </span>
                                </p>
                            </div>

                            <!-- Default Check Interval -->
                            <div class="space-y-2">
                                <Label for="default_check_interval">Default Check Interval (Minutes)</Label>
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                    <Input
                                        id="default_check_interval"
                                        type="number"
                                        min="1"
                                        max="60"
                                        v-model.number="form.default_check_interval"
                                        class="h-10 w-full sm:w-36"
                                    />
                                    <span class="text-xs text-muted-foreground">
                                        Default suggested interval for newly created monitors
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-1.5 pt-1">
                                    <button
                                        v-for="preset in intervalPresets"
                                        :key="preset"
                                        type="button"
                                        @click="form.default_check_interval = preset"
                                        class="cursor-pointer rounded-lg border border-border px-2.5 py-1 text-xs font-semibold transition-colors hover:bg-muted"
                                        :class="form.default_check_interval === preset ? 'border-primary bg-primary/10 text-primary' : 'text-muted-foreground'"
                                    >
                                        {{ preset }}m
                                    </button>
                                </div>
                                <p v-if="form.errors.default_check_interval" class="text-xs text-destructive">
                                    {{ form.errors.default_check_interval }}
                                </p>
                            </div>

                            <!-- Submit button -->
                            <div class="flex items-center gap-3 pt-2">
                                <Button type="submit" :disabled="form.processing">
                                    <Icon v-if="form.processing" name="loader" class="mr-2 h-4 w-4 animate-spin" />
                                    <span>Save Settings</span>
                                </Button>
                                <span v-if="saveSuccess" class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-600 dark:text-emerald-400">
                                    <Icon name="check" class="h-4 w-4" />
                                    <span>Settings saved successfully!</span>
                                </span>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <!-- Information Card -->
                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm">Scheduler & Timing Overview</CardTitle>
                    </CardHeader>
                    <CardContent class="text-xs text-muted-foreground space-y-2">
                        <p>
                            • The background scheduler evaluates monitors each minute (<code class="rounded bg-muted px-1.5 py-0.5">everyMinute</code>).
                        </p>
                        <p>
                            • A monitor configured with an interval (e.g. 5 minutes) will only dispatch an HTTP check when at least 5 minutes have elapsed since its last run.
                        </p>
                        <p>
                            • Any minimum interval configured here acts as a floor across the whole application, safeguarding system load.
                        </p>
                    </CardContent>
                </Card>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
