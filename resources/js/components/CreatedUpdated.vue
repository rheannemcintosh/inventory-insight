<script setup lang="ts">
import DateTime from '@/components/DateTime.vue';
import type { Timestamps } from '@/types';

// When something was created and, if it has been changed since, last updated.
defineProps<{
    timestamps: Timestamps;
}>();
</script>

<template>
    <p class="text-muted-foreground text-sm" data-test="timestamps">
        <span v-if="timestamps.created" data-test="created-at">
            Created <DateTime :value="timestamps.created" />
        </span>
        <template v-if="timestamps.created && timestamps.updated"> · </template>
        <span v-if="timestamps.updated" data-test="updated-at">
            Last updated <DateTime :value="timestamps.updated" />
        </span>
    </p>
</template>
