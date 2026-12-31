<script setup lang="ts">
import { ArrowRight } from '@lucide/vue';
import DateTime from '@/components/DateTime.vue';
import type { HistoryEntry, HistoryInsideEntry } from '@/types';

defineProps<{
    // Newest first, ending with when it was created.
    entries: HistoryEntry[];
}>();

const insideLabels: Record<HistoryInsideEntry['event'], string> = {
    added: 'Added',
    moved_in: 'Moved in',
    moved_out: 'Moved out',
    deleted: 'Deleted',
};

// For example, "Moved in Box 1 (Box) from Drawer 1".
function insideText({ event, inside }: HistoryInsideEntry): string {
    const other = inside.otherName
        ? ` ${event === 'moved_in' ? 'from' : 'to'} ${inside.otherName}`
        : '';

    return `${insideLabels[event]} ${inside.name} (${inside.kindLabel})${other}`;
}
</script>

<template>
    <ol class="ml-1.5 space-y-6 border-l pl-6" data-test="history">
        <li
            v-for="entry in entries"
            :key="entry.key"
            class="relative"
            :data-event="entry.event"
            data-test="history-entry"
        >
            <span
                class="bg-background ring-border absolute top-1 -left-[1.9rem] size-3 rounded-full ring-2"
                aria-hidden="true"
            />
            <p class="text-sm font-medium wrap-anywhere">
                <template v-if="'inside' in entry">{{
                    insideText(entry)
                }}</template>
                <template v-else>{{
                    entry.event === 'created' ? 'Created' : 'Changed'
                }}</template>
                <span class="text-muted-foreground font-normal">
                    · <DateTime :value="entry.at" />
                </span>
            </p>

            <dl
                v-if="'changes' in entry && entry.changes.length"
                class="mt-2 divide-y rounded-lg border text-sm"
            >
                <div
                    v-for="change in entry.changes"
                    :key="change.field"
                    class="flex flex-col gap-1 px-3 py-2 sm:flex-row sm:gap-4"
                    :data-field="change.field"
                    data-test="history-change"
                >
                    <dt class="text-muted-foreground shrink-0 sm:w-28">
                        {{ change.label }}
                    </dt>
                    <dd
                        class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1"
                    >
                        <span
                            class="text-muted-foreground min-w-0 wrap-anywhere whitespace-pre-line"
                            :class="{ italic: change.old === null }"
                            data-test="old-value"
                            ><span class="sr-only">From </span
                            >{{ change.old ?? 'None' }}</span
                        >
                        <ArrowRight
                            class="text-muted-foreground size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span
                            class="min-w-0 wrap-anywhere whitespace-pre-line"
                            :class="
                                change.new === null
                                    ? 'text-muted-foreground italic'
                                    : 'font-medium'
                            "
                            data-test="new-value"
                            ><span class="sr-only">to </span
                            >{{ change.new ?? 'None' }}</span
                        >
                    </dd>
                </div>
            </dl>
        </li>
    </ol>
</template>
