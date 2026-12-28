<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { MapPin, Plus } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import LocationFormDialog from '@/components/LocationFormDialog.vue';
import { Button } from '@/components/ui/button';
import { index, show, store } from '@/routes/locations';
import type { Place } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Locations',
                href: index(),
            },
        ],
    },
});

defineProps<{
    // The user's places, in name order.
    places: Place[];
}>();

const creating = ref(false);
</script>

<template>
    <Head title="Locations" />

    <div class="mx-auto flex w-full max-w-3xl flex-col p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                title="Locations"
                description="The places you keep things"
            />
            <Button
                v-if="places.length"
                data-test="create-place-button"
                @click="creating = true"
            >
                <Plus />
                Create place
            </Button>
        </div>

        <div
            v-if="!places.length"
            class="flex flex-col items-center gap-4 rounded-xl border border-dashed p-10 text-center"
            data-test="no-places"
        >
            <MapPin class="text-muted-foreground size-10" />
            <div class="space-y-1">
                <p class="font-medium">You have no places yet</p>
                <p class="text-muted-foreground text-sm">
                    Create your first place, such as your home or your office,
                    to start mapping out what is there.
                </p>
            </div>
            <Button
                data-test="create-first-place-button"
                @click="creating = true"
            >
                <Plus />
                Create your first place
            </Button>
        </div>

        <ul v-else class="divide-y rounded-lg border">
            <li
                v-for="place in places"
                :key="place.id"
                class="px-4 py-3 wrap-anywhere"
                data-test="place"
            >
                <Link
                    :href="show(place.id)"
                    class="font-medium underline-offset-4 hover:underline"
                    data-test="place-link"
                >
                    {{ place.name }}
                </Link>
                <p
                    v-if="place.description"
                    class="text-muted-foreground text-sm whitespace-pre-line"
                    data-test="place-description"
                >
                    {{ place.description }}
                </p>
            </li>
        </ul>

        <LocationFormDialog
            v-model:open="creating"
            :form="store.form()"
            title="Create a place"
            description="Give the place a name and, if it helps, say what it is for."
            submit-label="Create place"
            name-placeholder="Current Flat"
            description-placeholder="Where I live until the move"
        />
    </div>
</template>
