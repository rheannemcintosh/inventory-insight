<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import CreatedUpdated from '@/components/CreatedUpdated.vue';
import DeleteLocationDialog from '@/components/DeleteLocationDialog.vue';
import EditLocation from '@/components/EditLocation.vue';
import LocationFormDialog from '@/components/LocationFormDialog.vue';
import LocationItems from '@/components/LocationItems.vue';
import LocationTree from '@/components/LocationTree.vue';
import MoveLocation from '@/components/MoveLocation.vue';
import TextLink from '@/components/TextLink.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { history, index, show } from '@/routes/locations';
import { store } from '@/routes/locations/children';
import type {
    Item,
    ItemUseOption,
    Location,
    LocationKindOption,
    LocationPathStep,
    LocationTreeNode,
    Timestamps,
} from '@/types';

defineOptions({
    layout: ({ path }: { path: LocationPathStep[] }) => ({
        breadcrumbs: [
            {
                title: 'Locations',
                href: index(),
            },
            ...path.map((step) => ({
                title: step.name,
                href: show(step.id),
            })),
        ],
    }),
});

defineProps<{
    location: Location;
    timestamps: Timestamps;
    // From the place down to this location.
    path: LocationPathStep[];
    // What is directly inside this location, in name order.
    children: Location[];
    // Everything inside a place or a room, or null for any other location.
    tree: LocationTreeNode[] | null;
    // The kinds that can go inside this location, which is none for a box.
    kinds: LocationKindOption[];
    // This location's kind, and the kinds it can be changed to, which is none
    // for a place or a room.
    edit: { kind: string; kinds: LocationKindOption[] };
    // The items directly in this location, in name order.
    items: Item[];
    // The types of use an item can have.
    itemUses: ItemUseOption[];
    // How many locations are inside this one, counting every level.
    insideCount: number;
    // How many items are in this location or anywhere inside it.
    insideItemCount: number;
}>();

const adding = ref(false);
const deleting = ref(false);
</script>

<template>
    <Head :title="location.name" />

    <div class="mx-auto flex w-full max-w-3xl flex-col gap-8 p-4">
        <header class="flex items-start justify-between gap-4">
            <div class="min-w-0 space-y-1 wrap-anywhere">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-semibold tracking-tight">
                        {{ location.name }}
                    </h1>
                    <Badge variant="secondary">{{ location.kindLabel }}</Badge>
                </div>
                <p
                    v-if="location.description"
                    class="text-muted-foreground text-sm whitespace-pre-line"
                    data-test="location-description"
                >
                    {{ location.description }}
                </p>
                <CreatedUpdated :timestamps="timestamps" />
                <p class="text-sm">
                    <TextLink
                        :href="history(location.id)"
                        data-test="location-history-link"
                    >
                        View history
                    </TextLink>
                </p>
            </div>
            <div class="flex flex-wrap justify-end gap-2">
                <EditLocation
                    :location="location"
                    :kind="edit.kind"
                    :kinds="edit.kinds"
                />
                <MoveLocation
                    v-if="edit.kind !== 'place'"
                    :location="location"
                    :current-path="path.slice(0, -1).map((step) => step.name)"
                />
                <Button
                    v-if="kinds.length"
                    data-test="add-location-button"
                    @click="adding = true"
                >
                    <Plus />
                    Add inside
                </Button>
                <Button
                    variant="outline"
                    data-test="delete-location-button"
                    @click="deleting = true"
                >
                    <Trash2 />
                    Delete
                </Button>
            </div>
        </header>

        <section v-if="kinds.length" class="space-y-3">
            <h2 class="font-medium wrap-anywhere">
                Inside {{ location.name }}
            </h2>

            <p
                v-if="!children.length"
                class="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm"
                data-test="nothing-inside"
            >
                {{
                    items.length
                        ? 'There are no locations here yet.'
                        : 'Nothing has been added here yet.'
                }}
            </p>

            <LocationTree
                v-else-if="tree"
                :locations="tree"
                class="rounded-lg border p-2"
            />

            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="child in children"
                    :key="child.id"
                    class="flex items-start justify-between gap-4 px-4 py-3"
                    data-test="child-location"
                >
                    <div class="min-w-0 wrap-anywhere">
                        <Link
                            :href="show(child.id)"
                            class="font-medium underline-offset-4 hover:underline"
                            data-test="child-location-link"
                        >
                            {{ child.name }}
                        </Link>
                        <p
                            v-if="child.description"
                            class="text-muted-foreground text-sm whitespace-pre-line"
                            data-test="child-location-description"
                        >
                            {{ child.description }}
                        </p>
                    </div>
                    <Badge variant="secondary">{{ child.kindLabel }}</Badge>
                </li>
            </ul>
        </section>

        <LocationItems :location="location" :items="items" :uses="itemUses" />

        <LocationFormDialog
            v-if="kinds.length"
            v-model:open="adding"
            :form="store.form(location.id)"
            :title="`Add inside ${location.name}`"
            description="Choose what it is, give it a name and, if it helps, say what it is for."
            submit-label="Add"
            :kinds="kinds"
            :name-placeholder="
                edit.kind === 'place' ? 'Kitchen' : 'Top Cupboards'
            "
            :description-placeholder="
                edit.kind === 'place'
                    ? 'Food, crockery and cooking equipment'
                    : 'Baking tins and trays'
            "
        />

        <DeleteLocationDialog
            v-model:open="deleting"
            :location="location"
            :inside-count="insideCount"
            :inside-item-count="insideItemCount"
        />
    </div>
</template>
