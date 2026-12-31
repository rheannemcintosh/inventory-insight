<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight, Tag } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { locationKindIcons } from '@/lib/locationKindIcons';
import { show } from '@/routes/locations';
import type { LocationTreeItem, LocationTreeNode } from '@/types';

// Locations with everything inside them, each level indented under the one it
// is inside. It shows itself again for every location that has items or others
// inside.
defineProps<{
    // In name order.
    locations: LocationTreeNode[];
    // The items in the location these are inside, in name order. They come
    // first, so that they stay next to the name of the location they are in.
    items?: LocationTreeItem[];
}>();

// The locations the user has closed. Everything else is open, including
// anything added later.
const closed = ref(new Set<number>());

function toggle(id: number) {
    if (!closed.value.delete(id)) {
        closed.value.add(id);
    }
}
</script>

<template>
    <ul>
        <!-- The icon and the lighter text tell these apart from locations. -->
        <li
            v-for="item in items"
            :key="item.id"
            class="flex items-start gap-2 py-1"
            data-test="tree-item"
        >
            <span class="size-8 shrink-0" />

            <span
                role="img"
                aria-label="Item"
                title="Item"
                class="text-muted-foreground flex h-8 shrink-0 items-center"
            >
                <Tag class="size-4" />
            </span>

            <p class="min-w-0 py-1 wrap-anywhere">
                {{ item.name }}
                <span
                    class="text-muted-foreground whitespace-nowrap tabular-nums"
                    data-test="tree-item-quantity"
                    >× {{ item.quantity }}</span
                >
            </p>
        </li>

        <li
            v-for="location in locations"
            :key="location.id"
            data-test="tree-location"
        >
            <div class="flex items-start gap-2 py-1">
                <Button
                    v-if="location.items.length || location.children.length"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="`Inside ${location.name}`"
                    :aria-expanded="!closed.has(location.id)"
                    :aria-controls="`inside-location-${location.id}`"
                    data-test="tree-toggle"
                    @click="toggle(location.id)"
                >
                    <ChevronRight
                        class="transition-transform"
                        :class="{ 'rotate-90': !closed.has(location.id) }"
                    />
                </Button>
                <span v-else class="size-8 shrink-0" />

                <span
                    role="img"
                    :aria-label="location.kindLabel"
                    :title="location.kindLabel"
                    class="text-muted-foreground flex h-8 shrink-0 items-center"
                    data-test="tree-kind"
                >
                    <component
                        :is="locationKindIcons[location.kind]"
                        class="size-4"
                    />
                </span>

                <div class="min-w-0 py-1 wrap-anywhere">
                    <Link
                        :href="show(location.id)"
                        class="font-medium underline-offset-4 hover:underline"
                        data-test="tree-link"
                    >
                        {{ location.name }}
                    </Link>
                    <p
                        v-if="location.description"
                        class="text-muted-foreground text-sm whitespace-pre-line"
                        data-test="tree-description"
                    >
                        {{ location.description }}
                    </p>
                </div>
            </div>

            <!-- Hidden rather than removed when closed, so that what is open
            and closed further down is remembered. -->
            <LocationTree
                v-if="location.items.length || location.children.length"
                v-show="!closed.has(location.id)"
                :id="`inside-location-${location.id}`"
                :locations="location.children"
                :items="location.items"
                class="ml-4 border-l pl-1"
            />
        </li>
    </ul>
</template>
