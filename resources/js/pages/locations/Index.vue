<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { House, Plus } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import LocationFormDialog from '@/components/LocationFormDialog.vue';
import { Button } from '@/components/ui/button';
import { index, show, store } from '@/routes/locations';
import type { Room } from '@/types';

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
    // The user's rooms, in name order.
    rooms: Room[];
}>();

const creating = ref(false);
</script>

<template>
    <Head title="Locations" />

    <div class="mx-auto flex w-full max-w-3xl flex-col p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading title="Locations" description="The rooms in your home" />
            <Button
                v-if="rooms.length"
                data-test="create-room-button"
                @click="creating = true"
            >
                <Plus />
                Create room
            </Button>
        </div>

        <div
            v-if="!rooms.length"
            class="flex flex-col items-center gap-4 rounded-xl border border-dashed p-10 text-center"
            data-test="no-rooms"
        >
            <House class="text-muted-foreground size-10" />
            <div class="space-y-1">
                <p class="font-medium">You have no rooms yet</p>
                <p class="text-muted-foreground text-sm">
                    Create your first room to start mapping out your home.
                </p>
            </div>
            <Button
                data-test="create-first-room-button"
                @click="creating = true"
            >
                <Plus />
                Create your first room
            </Button>
        </div>

        <ul v-else class="divide-y rounded-lg border">
            <li
                v-for="room in rooms"
                :key="room.id"
                class="px-4 py-3 wrap-anywhere"
                data-test="room"
            >
                <Link
                    :href="show(room.id)"
                    class="font-medium underline-offset-4 hover:underline"
                    data-test="room-link"
                >
                    {{ room.name }}
                </Link>
                <p
                    v-if="room.description"
                    class="text-muted-foreground text-sm whitespace-pre-line"
                    data-test="room-description"
                >
                    {{ room.description }}
                </p>
            </li>
        </ul>

        <LocationFormDialog
            v-model:open="creating"
            :form="store.form()"
            title="Create a room"
            description="Give the room a name and, if it helps, say what it is for."
            submit-label="Create room"
            name-placeholder="Kitchen"
            description-placeholder="Food, crockery and cooking equipment"
        />
    </div>
</template>
