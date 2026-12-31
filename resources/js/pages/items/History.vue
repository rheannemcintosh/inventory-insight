<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import CreatedUpdated from '@/components/CreatedUpdated.vue';
import Heading from '@/components/Heading.vue';
import HistoryEntries from '@/components/HistoryEntries.vue';
import TextLink from '@/components/TextLink.vue';
import { formatDate } from '@/lib/dateTime';
import { history } from '@/routes/items';
import { index, show } from '@/routes/locations';
import type {
    HistoryChange,
    HistoryEntry,
    Item,
    LocationPathStep,
    Timestamps,
} from '@/types';

type ItemName = Pick<Item, 'id' | 'name'>;

defineOptions({
    layout: ({ item, path }: { item: ItemName; path: LocationPathStep[] }) => ({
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
                title: `${item.name} history`,
                href: history(item.id),
            },
        ],
    }),
});

const props = defineProps<{
    item: ItemName;
    // The location it is in now.
    location: LocationPathStep;
    // From the place down to that location.
    path: LocationPathStep[];
    timestamps: Timestamps;
    // Newest first, ending with when the item was created.
    entries: HistoryEntry[];
}>();

// The "accurate as of" date is a day with no time, so it is shown as one here
// rather than by the list, which only knows about text.
const withDateShown = (change: HistoryChange): HistoryChange =>
    change.field === 'accurate_on'
        ? {
              ...change,
              old: change.old && formatDate(change.old),
              new: change.new && formatDate(change.new),
          }
        : change;

const shownEntries = computed(() =>
    props.entries.map((entry) =>
        'changes' in entry
            ? { ...entry, changes: entry.changes.map(withDateShown) }
            : entry,
    ),
);
</script>

<template>
    <Head :title="`${item.name} history`" />

    <div class="mx-auto w-full max-w-3xl p-4">
        <h1 class="sr-only">{{ item.name }} history</h1>

        <Heading
            class="wrap-anywhere"
            title="Item history"
            :description="`Each change made to ${item.name}, newest first`"
        />

        <CreatedUpdated class="mb-6" :timestamps="timestamps" />

        <HistoryEntries :entries="shownEntries" />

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
