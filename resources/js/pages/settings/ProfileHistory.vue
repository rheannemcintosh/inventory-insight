<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import HistoryEntries from '@/components/HistoryEntries.vue';
import TextLink from '@/components/TextLink.vue';
import { edit, history } from '@/routes/profile';
import type { HistoryEntry } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Profile settings',
                href: edit(),
            },
            {
                title: 'History',
                href: history(),
            },
        ],
    },
});

defineProps<{
    // Newest first, ending with when the account was created.
    entries: HistoryEntry[];
}>();
</script>

<template>
    <Head title="Account history" />

    <h1 class="sr-only">Account history</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Account history"
            description="Each change made to your name and email address, newest first"
        />

        <HistoryEntries :entries="entries" />

        <p class="text-sm">
            <TextLink :href="edit()" data-test="back-to-profile-link">
                Back to profile
            </TextLink>
        </p>
    </div>
</template>
