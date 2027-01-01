<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { todayDate } from '@/lib/dateTime';
import { update } from '@/routes/items/confirmation';
import type { Item } from '@/types';

// A button that says an item's quantity is still right today, in one step. It
// never sends the quantity, which may have changed in another tab.
defineProps<{
    item: Item;
}>();

// Worked out when the button is pressed, as the page may have been open since
// yesterday.
const confirmedToday = () => ({ accurate_on: todayDate() });
</script>

<template>
    <!-- Laid out as part of the row's actions, with any error under them. -->
    <Form
        v-bind="update.form(item.id)"
        :transform="confirmedToday"
        :options="{ preserveScroll: true }"
        class="contents"
        v-slot="{ errors, processing }"
    >
        <Button
            type="submit"
            variant="outline"
            size="sm"
            :disabled="processing"
            :aria-label="`Still right: ${item.name}`"
            data-test="confirm-quantity-button"
        >
            <Check />
            Still right
        </Button>
        <InputError
            class="order-last basis-full"
            role="alert"
            :message="errors.accurate_on"
        />
    </Form>
</template>
