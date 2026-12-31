<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { LocationDestination } from '@/types';
import type { RouteFormDefinition } from '@/wayfinder';

// A dialog with a form to move something into a different location. Its slot is
// for anything to show above the choices.
const props = defineProps<{
    form: RouteFormDefinition<'post'>;
    title: string;
    description: string;
    // The page prop that has the locations to choose from.
    choices: string;
    // What the form sends the chosen location's id as.
    field: string;
}>();

defineEmits<{ closeAutoFocus: [event: Event] }>();

const open = defineModel<boolean>('open', { default: false });
const loading = ref(false);

// Kept here rather than read from the page, which loses them when the form
// comes back with a mistake to correct. Null when they could not be loaded.
const destinations = ref<LocationDestination[] | null>(null);

// Asked for each time, because they may have changed in another tab.
watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    destinations.value = null;
    loading.value = true;
    router.reload({
        only: [props.choices],
        onSuccess: (page) => {
            destinations.value = page.props[
                props.choices
            ] as LocationDestination[];
        },
        onHttpException: () => false,
        onFinish: () => (loading.value = false),
    });
});

const pathText = (path: string[]): string => path.join(' › ');
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent @close-auto-focus="$emit('closeAutoFocus', $event)">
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

                <slot />

                <div v-if="destinations?.length" class="grid min-w-0 gap-2">
                    <Label :for="field">Move to</Label>
                    <Select :name="field">
                        <!-- Grows to fit, since the end of a long path is the
                             part that says which location it is. -->
                        <SelectTrigger
                            :id="field"
                            class="w-full text-left wrap-anywhere whitespace-normal data-[size=default]:h-auto data-[size=default]:min-h-9 *:data-[slot=select-value]:line-clamp-none"
                            :aria-invalid="errors[field] ? true : undefined"
                            :aria-describedby="`${field}-error`"
                        >
                            <SelectValue placeholder="Choose a location" />
                        </SelectTrigger>
                        <SelectContent
                            class="w-(--reka-select-trigger-width) wrap-anywhere"
                        >
                            <!-- Typing jumps to a location by its own name,
                                 since many paths start in the same way. -->
                            <SelectItem
                                v-for="destination in destinations"
                                :key="destination.id"
                                :value="String(destination.id)"
                                :text-value="destination.path.at(-1)"
                            >
                                {{ pathText(destination.path) }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError
                        :id="`${field}-error`"
                        :message="errors[field]"
                    />
                </div>
                <p
                    v-else
                    class="text-muted-foreground text-sm"
                    role="status"
                    data-test="no-destinations"
                >
                    <template v-if="loading">
                        Finding where it can go…
                    </template>
                    <template v-else-if="destinations">
                        There is nowhere else to move it to.
                    </template>
                    <template v-else>
                        The choices couldn't be loaded. Please refresh the page
                        and try again.
                    </template>
                </p>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        :disabled="processing || !destinations?.length"
                        data-test="save-move-button"
                    >
                        Move
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
