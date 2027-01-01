<script setup lang="ts">
import { Plus } from '@lucide/vue';
import { nextTick, ref, useTemplateRef, watch } from 'vue';
import ItemDetailsFields from '@/components/ItemDetailsFields.vue';
import ItemFormDialog from '@/components/ItemFormDialog.vue';
import ItemQuantityFields from '@/components/ItemQuantityFields.vue';
import ItemRow from '@/components/ItemRow.vue';
import { Button } from '@/components/ui/button';
import { store } from '@/routes/locations/items';
import type { Item, ItemUseOption, Location } from '@/types';

// The items directly in a location, and a form to add another.
const props = defineProps<{
    location: Location;
    // In name order.
    items: Item[];
    uses: ItemUseOption[];
}>();

const adding = ref(false);

const addButton = useTemplateRef<InstanceType<typeof Button>>('addButton');

// The button that adds the first item goes once there is one, so the focus moves
// to the one that adds another instead of being lost.
const focusAddButton = (event: Event) => {
    if (addButton.value) {
        event.preventDefault();
        addButton.value.$el.focus();
    }
};

const heading = useTemplateRef<HTMLHeadingElement>('heading');

// An item's row goes when it leaves, along with the menu that had the focus. So
// the focus moves to the top of the list, unless it is already somewhere else.
watch(
    () => props.items.map((item) => item.id),
    async (now, before) => {
        if (before.every((id) => now.includes(id))) {
            return;
        }

        await nextTick();
        // The dialog gives the focus back after it has closed.
        setTimeout(() => {
            if (document.activeElement === document.body) {
                heading.value?.focus();
            }
        });
    },
);
</script>

<template>
    <section class="space-y-3" data-test="items">
        <div class="flex items-center justify-between gap-4">
            <h2
                ref="heading"
                tabindex="-1"
                class="min-w-0 font-medium wrap-anywhere outline-none"
            >
                Items in {{ location.name }}
            </h2>
            <Button
                v-if="items.length"
                ref="addButton"
                variant="outline"
                size="sm"
                data-test="add-item-button"
                @click="adding = true"
            >
                <Plus />
                Add item
            </Button>
        </div>

        <div
            v-if="!items.length"
            class="flex flex-col items-center gap-4 rounded-lg border border-dashed p-6 text-center"
            data-test="no-items"
        >
            <p class="text-muted-foreground text-sm">
                There are no items here yet.
            </p>
            <Button
                variant="outline"
                size="sm"
                data-test="add-first-item-button"
                @click="adding = true"
            >
                <Plus />
                Add the first item
            </Button>
        </div>

        <ul v-else class="divide-y rounded-lg border">
            <ItemRow
                v-for="item in items"
                :key="item.id"
                :item="item"
                :location="location"
                :uses="uses"
            />
        </ul>

        <ItemFormDialog
            v-model:open="adding"
            :form="store.form(location.id)"
            :title="`Add an item to ${location.name}`"
            description="Say what it is, how it gets used and how many there are."
            submit-label="Add item"
            @close-auto-focus="focusAddButton"
            v-slot="{ errors }"
        >
            <ItemDetailsFields :errors="errors" :uses="uses" />
            <ItemQuantityFields :errors="errors" />
        </ItemFormDialog>
    </section>
</template>
