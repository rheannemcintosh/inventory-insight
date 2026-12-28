<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import LocationFormFields from '@/components/LocationFormFields.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { LocationKindOption } from '@/types';
import type { RouteFormDefinition } from '@/wayfinder';

// A dialog with a form that saves a location. It closes once the location is
// saved, and stays open with the errors when it is not.
defineProps<{
    form: RouteFormDefinition<'post'>;
    title: string;
    description: string;
    submitLabel: string;
    kinds?: LocationKindOption[];
    namePlaceholder?: string;
    descriptionPlaceholder?: string;
}>();

const open = defineModel<boolean>('open', { default: false });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <Form
                v-bind="form"
                :options="{ preserveScroll: true }"
                class="min-w-0 space-y-6"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogHeader>
                    <DialogTitle class="pr-6 wrap-anywhere">
                        {{ title }}
                    </DialogTitle>
                    <DialogDescription>{{ description }}</DialogDescription>
                </DialogHeader>

                <LocationFormFields
                    :errors="errors"
                    :kinds="kinds"
                    :name-placeholder="namePlaceholder"
                    :description-placeholder="descriptionPlaceholder"
                />

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        :disabled="processing"
                        data-test="save-location-button"
                    >
                        {{ submitLabel }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
