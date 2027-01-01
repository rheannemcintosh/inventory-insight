<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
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
import { destroy } from '@/routes/locations';
import type { Location } from '@/types';

// Asks before deleting a location. Cancel comes first so that it, and not the
// delete button, has the focus when the dialog opens.
const props = defineProps<{
    location: Location;
    // How many locations are inside this one, counting every level.
    insideCount: number;
    // How many items are in this location or anywhere inside it.
    insideItemCount: number;
}>();

// Such as "3 locations and 12 items", leaving out whichever there are none of.
const alsoDeleted = computed(() =>
    [
        { count: props.insideCount, noun: 'location' },
        { count: props.insideItemCount, noun: 'item' },
    ]
        .filter(({ count }) => count > 0)
        .map(({ count, noun }) => `${count} ${noun}${count === 1 ? '' : 's'}`)
        .join(' and '),
);

const open = defineModel<boolean>('open', { default: false });

// Something may have been added in another tab since the page was loaded, so
// count again before the user can agree to it.
const counting = ref(false);

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    counting.value = true;
    router.reload({
        only: ['insideCount', 'insideItemCount'],
        // It has already been deleted. Trying to delete it says so.
        onHttpException: () => false,
        onFinish: () => (counting.value = false),
    });
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <!-- The page after this one can be another location, so its state
                 is not preserved, which would leave this dialog open on it. -->
            <Form
                v-bind="destroy.form(location.id)"
                :options="{ preserveState: false }"
                class="min-w-0 space-y-6"
                v-slot="{ processing }"
            >
                <DialogHeader>
                    <DialogTitle class="pr-6 wrap-anywhere">
                        Delete {{ location.name }}?
                    </DialogTitle>
                    <DialogDescription>
                        <template v-if="alsoDeleted">
                            This also deletes {{ alsoDeleted }} inside it.
                        </template>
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
                        :disabled="processing || counting"
                        data-test="confirm-delete-location-button"
                    >
                        Delete
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
