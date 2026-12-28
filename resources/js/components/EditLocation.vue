<script setup lang="ts">
import { Pencil } from '@lucide/vue';
import { ref } from 'vue';
import LocationFormDialog from '@/components/LocationFormDialog.vue';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/locations';
import type { Location, LocationKindOption } from '@/types';

// A button that opens a form to change a location's details.
defineProps<{
    location: Location;
    kind: string;
    // The kinds it can be changed to, which is none for a place or a room.
    kinds: LocationKindOption[];
}>();

const editing = ref(false);
</script>

<template>
    <Button
        variant="outline"
        data-test="edit-location-button"
        @click="editing = true"
    >
        <Pencil />
        Edit
    </Button>

    <LocationFormDialog
        v-model:open="editing"
        :form="update.form(location.id)"
        :title="`Edit ${location.name}`"
        description="Change its details. Everything inside it stays where it is."
        submit-label="Save changes"
        :kinds="kinds"
        :fixed-kind="kinds.length ? undefined : location.kindLabel"
        :initial-values="{
            kind,
            name: location.name,
            description: location.description,
        }"
    />
</template>
