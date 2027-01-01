<script setup lang="ts">
import { Ellipsis, Pencil } from '@lucide/vue';
import { ref, useTemplateRef } from 'vue';
import EditItemDialog from '@/components/EditItemDialog.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Item, ItemUseOption } from '@/types';

// A menu of the less common things to do with an item. Each one opens a dialog
// from outside the menu, which goes away once something is chosen from it.
defineProps<{
    item: Item;
    uses: ItemUseOption[];
}>();

const editing = ref(false);

const trigger = useTemplateRef<InstanceType<typeof Button>>('trigger');

// The menu entry that opened the dialog has gone by the time it closes, so the
// focus goes back to the menu's button instead of being lost.
const focusTrigger = (event: Event) => {
    event.preventDefault();
    trigger.value?.$el.focus();
};
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                ref="trigger"
                variant="ghost"
                size="icon-sm"
                :aria-label="`More actions for ${item.name}`"
                data-test="item-menu"
            >
                <Ellipsis />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
            <DropdownMenuItem
                :aria-label="`Edit ${item.name}`"
                data-test="edit-item"
                @select="editing = true"
            >
                <Pencil />
                Edit
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>

    <EditItemDialog
        v-model:open="editing"
        :item="item"
        :uses="uses"
        @close-auto-focus="focusTrigger"
    />
</template>
