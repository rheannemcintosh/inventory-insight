<script setup lang="ts">
import { ref } from 'vue';
import ItemFormDialog from '@/components/ItemFormDialog.vue';
import ItemQuantityFields from '@/components/ItemQuantityFields.vue';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/items/quantity';
import type { Item } from '@/types';

// A button that opens a form to change how many of an item there are.
defineProps<{
    item: Item;
}>();

const changing = ref(false);
</script>

<template>
    <Button
        variant="outline"
        size="sm"
        :aria-label="`Change quantity of ${item.name}`"
        data-test="change-quantity-button"
        @click="changing = true"
    >
        Change quantity
    </Button>

    <ItemFormDialog
        v-model:open="changing"
        :form="update.form(item.id)"
        :title="`Change quantity of ${item.name}`"
        description="Say how many there are and the date that was right."
        submit-label="Save quantity"
        v-slot="{ errors }"
    >
        <ItemQuantityFields
            :errors="errors"
            :initial-quantity="item.quantity"
        />
    </ItemFormDialog>
</template>
