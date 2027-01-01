<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Item, ItemUseOption } from '@/types';

// The fields for what an item is and how it gets used. The parent wraps them in
// its own form. As in LocationFormFields, the server checks the name's length.
defineProps<{
    errors: Partial<Record<string, string>>;
    // The types of use to choose from.
    uses: ItemUseOption[];
    // The saved details, when changing an item rather than adding one.
    initialValues?: Pick<Item, 'name' | 'use'>;
}>();
</script>

<template>
    <div class="grid gap-2">
        <Label for="name">Name</Label>
        <Input
            id="name"
            name="name"
            :default-value="initialValues?.name"
            autocomplete="off"
            placeholder="Passata"
            :aria-invalid="errors.name ? true : undefined"
            aria-describedby="name-error"
        />
        <InputError id="name-error" :message="errors.name" />
    </div>

    <div class="grid min-w-0 gap-2">
        <Label for="use">Type of use</Label>
        <Select name="use" :default-value="initialValues?.use">
            <SelectTrigger
                id="use"
                class="w-full"
                :aria-invalid="errors.use ? true : undefined"
                aria-describedby="use-error"
            >
                <SelectValue placeholder="Choose a type of use" />
            </SelectTrigger>
            <SelectContent>
                <SelectItem
                    v-for="use in uses"
                    :key="use.value"
                    :value="use.value"
                >
                    {{ use.label }}, such as {{ use.example }}
                </SelectItem>
            </SelectContent>
        </Select>
        <InputError id="use-error" :message="errors.use" />
    </div>
</template>
