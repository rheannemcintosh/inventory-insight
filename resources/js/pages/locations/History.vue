<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import HistoryEntries from '@/components/HistoryEntries.vue';
import TextLink from '@/components/TextLink.vue';
import { history, index, show } from '@/routes/locations';
import type { HistoryEntry, LocationPathStep } from '@/types';

defineOptions({
    layout: ({
        location,
        path,
    }: {
        location: LocationPathStep;
        path: LocationPathStep[];
    }) => ({
        breadcrumbs: [
            {
                title: 'Locations',
                href: index(),
            },
            ...path.map((step) => ({
                title: step.name,
                href: show(step.id),
            })),
            {
                title: 'History',
                href: history(location.id),
            },
        ],
    }),
});

defineProps<{
    location: LocationPathStep;
    // From the place down to this location.
    path: LocationPathStep[];
    // Newest first, ending with when the location was created.
    entries: HistoryEntry[];
}>();
</script>

<template>
    <Head :title="`${location.name} history`" />

    <div class="mx-auto w-full max-w-3xl p-4">
        <h1 class="sr-only">{{ location.name }} history</h1>

        <Heading
            class="wrap-anywhere"
            title="Location history"
            :description="`Each change made to ${location.name}, and what was added, moved or deleted directly inside it, newest first`"
        />

        <HistoryEntries :entries="entries" />

        <p class="mt-6 text-sm wrap-anywhere">
            <TextLink
                :href="show(location.id)"
                data-test="back-to-location-link"
            >
                Back to {{ location.name }}
            </TextLink>
        </p>
    </div>
</template>
