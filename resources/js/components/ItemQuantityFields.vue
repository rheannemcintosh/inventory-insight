<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { todayDate } from '@/lib/dateTime';

// The fields for how many of an item there are and the date that was right. The
// parent wraps them in its own form. The date always starts as today, since a
// saved one is about the quantity that is being replaced.
withDefaults(
    defineProps<{
        errors: Partial<Record<string, string>>;
        initialQuantity?: number;
    }>(),
    { initialQuantity: 1 },
);

const today = todayDate();
</script>

<template>
    <div class="grid gap-2">
        <Label for="quantity">Quantity</Label>
        <Input
            id="quantity"
            name="quantity"
            type="number"
            inputmode="numeric"
            min="0"
            step="1"
            :default-value="initialQuantity"
            autocomplete="off"
            :aria-invalid="errors.quantity ? true : undefined"
            aria-describedby="quantity-error"
        />
        <InputError id="quantity-error" :message="errors.quantity" />
    </div>

    <div class="grid gap-2">
        <Label for="accurate_on">Accurate as of</Label>
        <Input
            id="accurate_on"
            name="accurate_on"
            type="date"
            class="dark:scheme-dark"
            :max="today"
            :default-value="today"
            :aria-invalid="errors.accurate_on ? true : undefined"
            aria-describedby="accurate_on-error"
        />
        <InputError id="accurate_on-error" :message="errors.accurate_on" />
    </div>
</template>
