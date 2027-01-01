<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Ellipsis, FolderInput, History, Pencil, Trash2 } from '@lucide/vue';
import { ref, useTemplateRef } from 'vue';
import DeleteItemDialog from '@/components/DeleteItemDialog.vue';
import EditItemDialog from '@/components/EditItemDialog.vue';
import MoveDialog from '@/components/MoveDialog.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { history } from '@/routes/items';
import { update as move } from '@/routes/items/location';
import type { Item, ItemUseOption, Location } from '@/types';

// A menu of the less common things to do with an item. Its history is a page of
// its own. Each of the others opens a dialog from outside the menu, which goes
// away once something is chosen from it.
defineProps<{
    item: Item;
    // The location it is in.
    location: Location;
    uses: ItemUseOption[];
}>();

const editing = ref(false);
const moving = ref(false);
const deleting = ref(false);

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
                data-test="edit-item-button"
                @select="editing = true"
            >
                <Pencil />
                Edit
            </DropdownMenuItem>
            <DropdownMenuItem
                :aria-label="`Move ${item.name}`"
                data-test="move-item-button"
                @select="moving = true"
            >
                <FolderInput />
                Move
            </DropdownMenuItem>
            <DropdownMenuItem as-child>
                <Link
                    class="cursor-pointer"
                    :href="history(item.id)"
                    :aria-label="`View history of ${item.name}`"
                    data-test="item-history-link"
                >
                    <History />
                    View history
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem
                variant="destructive"
                :aria-label="`Delete ${item.name}`"
                data-test="delete-item-button"
                @select="deleting = true"
            >
                <Trash2 />
                Delete
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>

    <EditItemDialog
        v-model:open="editing"
        :item="item"
        :uses="uses"
        @close-auto-focus="focusTrigger"
    />

    <MoveDialog
        v-model:open="moving"
        :form="move.form(item.id)"
        :title="`Move ${item.name}`"
        description="Choose where to put it. Its details stay the same."
        choices="itemDestinations"
        field="location_id"
        @close-auto-focus="focusTrigger"
    />

    <DeleteItemDialog
        v-model:open="deleting"
        :item="item"
        :location="location"
        @close-auto-focus="focusTrigger"
    />
</template>
