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
import { Textarea } from '@/components/ui/textarea';
import type { LocationKindOption } from '@/types';

// The fields shared by every form that saves a location. The parent wraps
// them in its own form. The limits are checked by the server rather than with
// maxlength, which would cut off pasted text without saying so.
defineProps<{
    errors: Partial<Record<string, string>>;
    // The kinds to choose from. A room has none, since it is always a room.
    kinds?: LocationKindOption[];
    namePlaceholder?: string;
    descriptionPlaceholder?: string;
}>();
</script>

<template>
    <div v-if="kinds?.length" class="grid gap-2">
        <Label for="kind">Kind</Label>
        <Select name="kind">
            <SelectTrigger
                id="kind"
                class="w-full"
                :aria-invalid="errors.kind ? true : undefined"
                aria-describedby="kind-error"
            >
                <SelectValue placeholder="Choose a kind" />
            </SelectTrigger>
            <SelectContent>
                <SelectItem
                    v-for="kind in kinds"
                    :key="kind.value"
                    :value="kind.value"
                >
                    {{ kind.label }}
                </SelectItem>
            </SelectContent>
        </Select>
        <InputError id="kind-error" :message="errors.kind" />
    </div>

    <div class="grid gap-2">
        <Label for="name">Name</Label>
        <Input
            id="name"
            name="name"
            autocomplete="off"
            :placeholder="namePlaceholder"
            :aria-invalid="errors.name ? true : undefined"
            aria-describedby="name-error"
        />
        <InputError id="name-error" :message="errors.name" />
    </div>

    <div class="grid gap-2">
        <Label for="description">
            Description
            <span class="text-muted-foreground font-normal">(optional)</span>
        </Label>
        <Textarea
            id="description"
            name="description"
            rows="3"
            :placeholder="descriptionPlaceholder"
            :aria-invalid="errors.description ? true : undefined"
            aria-describedby="description-error"
        />
        <InputError id="description-error" :message="errors.description" />
    </div>
</template>
