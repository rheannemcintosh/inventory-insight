<script setup lang="ts">
import { formatDateTime } from '@/lib/dateTime';

// A date and time from the server, shown in the user's own time zone.
defineProps<{
    value: string;
}>();
</script>

<template>
    <time :datetime="value" class="tabular-nums">{{
        formatDateTime(value)
    }}</time>
</template>
