<script setup lang="ts">
import ItemDetailsFields from '@/components/ItemDetailsFields.vue';
import ItemFormDialog from '@/components/ItemFormDialog.vue';
import { update } from '@/routes/items';
import type { Item, ItemUseOption } from '@/types';

// A form to correct what an item is and how it gets used.
defineProps<{
    item: Item;
    uses: ItemUseOption[];
}>();

const emit = defineEmits<{ closeAutoFocus: [event: Event] }>();

const open = defineModel<boolean>('open', { default: false });
</script>

<template>
    <ItemFormDialog
        v-model:open="open"
        :form="update.form(item.id)"
        :title="`Edit ${item.name}`"
        description="Correct what it is or how it gets used. Its quantity and date stay the same."
        submit-label="Save changes"
        @close-auto-focus="emit('closeAutoFocus', $event)"
        v-slot="{ errors }"
    >
        <ItemDetailsFields
            :errors="errors"
            :uses="uses"
            :initial-values="item"
        />
    </ItemFormDialog>
</template>
