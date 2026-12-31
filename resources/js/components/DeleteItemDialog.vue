<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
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
import { destroy } from '@/routes/locations/items';
import type { Item, Location } from '@/types';

// Asks before deleting an item. Cancel comes first so that it, and not the
// delete button, has the focus when the dialog opens.
defineProps<{
    item: Item;
    location: Location;
}>();

defineEmits<{ closeAutoFocus: [event: Event] }>();

const open = defineModel<boolean>('open', { default: false });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent @close-auto-focus="$emit('closeAutoFocus', $event)">
            <Form
                v-bind="destroy.form([location.id, item.id])"
                :options="{ preserveScroll: true }"
                class="min-w-0 space-y-6"
                @success="open = false"
                v-slot="{ processing }"
            >
                <DialogHeader>
                    <DialogTitle class="pr-6 wrap-anywhere">
                        Delete {{ item.name }}?
                    </DialogTitle>
                    <DialogDescription>
                        This can't be undone.
                    </DialogDescription>
                </DialogHeader>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                        data-test="confirm-delete-item-button"
                    >
                        Delete
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
