<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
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
import type { RouteFormDefinition } from '@/wayfinder';

// A dialog with a form that saves an item, with the fields given in its slot.
// It closes once the item is saved, and stays open with the errors when it is
// not.
defineProps<{
    form: RouteFormDefinition<'post'>;
    title: string;
    description: string;
    submitLabel: string;
}>();

defineSlots<{
    default(props: { errors: Partial<Record<string, string>> }): unknown;
}>();

// For an opener that has gone by the time this closes, which would otherwise
// lose the focus.
const emit = defineEmits<{ closeAutoFocus: [event: Event] }>();

const open = defineModel<boolean>('open', { default: false });

// A new form each time, as in LocationFormDialog.
const timesOpened = ref(0);

watch(open, (isOpen) => {
    if (isOpen) {
        timesOpened.value++;
    }
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent @close-auto-focus="emit('closeAutoFocus', $event)">
            <Form
                :key="timesOpened"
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

                <slot :errors="errors" />

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        :disabled="processing"
                        data-test="save-item-button"
                    >
                        {{ submitLabel }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
