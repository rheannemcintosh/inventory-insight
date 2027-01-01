<script setup lang="ts">
import { FolderInput } from '@lucide/vue';
import { ref } from 'vue';
import MoveDialog from '@/components/MoveDialog.vue';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/locations/parent';
import type { Location } from '@/types';

// A button that opens a form to move a location into a different one.
defineProps<{
    location: Location;
    // The names on the way to the location it is in now, from its place down.
    currentPath: string[];
}>();

const open = ref(false);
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

    <MoveDialog
        v-model:open="open"
        :form="update.form(location.id)"
        :title="`Move ${location.name}`"
        description="Choose where to put it. Everything inside it moves with it."
        choices="destinations"
        field="parent_id"
    >
        <div class="grid gap-2 text-sm" data-test="current-location">
            <p class="leading-none font-medium">Currently in</p>
            <p class="text-muted-foreground wrap-anywhere">
                {{ currentPath.join(' › ') }}
            </p>
        </div>
    </MoveDialog>
</template>
