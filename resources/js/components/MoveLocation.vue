<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { FolderInput } from '@lucide/vue';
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
import { update } from '@/routes/locations/parent';
import type { Location, LocationDestination } from '@/types';

// A button that opens a form to move a location into a different one.
defineProps<{
    location: Location;
    // The names on the way to the location it is in now, from its place down.
    currentPath: string[];
}>();

const open = ref(false);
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
        only: ['destinations'],
        onSuccess: (page) => {
            destinations.value = page.props
                .destinations as LocationDestination[];
        },
        onHttpException: () => false,
        onFinish: () => (loading.value = false),
    });
});

const pathText = (path: string[]): string => path.join(' › ');
</script>

<template>
    <Button
        variant="outline"
        data-test="move-location-button"
        @click="open = true"
    >
        <FolderInput />
        Move
    </Button>

    <Dialog v-model:open="open">
        <DialogContent>
            <Form
                v-bind="update.form(location.id)"
                :options="{ preserveScroll: true }"
                class="min-w-0 space-y-6"
                @success="open = false"
                v-slot="{ errors, processing }"
            >
                <DialogHeader>
                    <DialogTitle class="pr-6 wrap-anywhere">
                        Move {{ location.name }}
                    </DialogTitle>
                    <DialogDescription>
                        Choose where to put it. Everything inside it moves with
                        it.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2 text-sm" data-test="current-location">
                    <p class="leading-none font-medium">Currently in</p>
                    <p class="text-muted-foreground wrap-anywhere">
                        {{ pathText(currentPath) }}
                    </p>
                </div>

                <div v-if="destinations?.length" class="grid min-w-0 gap-2">
                    <Label for="parent_id">Move to</Label>
                    <Select name="parent_id">
                        <!-- Grows to fit, since the end of a long path is the
                             part that says which location it is. -->
                        <SelectTrigger
                            id="parent_id"
                            class="w-full text-left wrap-anywhere whitespace-normal data-[size=default]:h-auto data-[size=default]:min-h-9 *:data-[slot=select-value]:line-clamp-none"
                            :aria-invalid="errors.parent_id ? true : undefined"
                            aria-describedby="parent_id-error"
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
                        id="parent_id-error"
                        :message="errors.parent_id"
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
                        data-test="save-location-parent-button"
                    >
                        Move
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
