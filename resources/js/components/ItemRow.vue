<script setup lang="ts">
import ChangeQuantity from '@/components/ChangeQuantity.vue';
import ConfirmQuantity from '@/components/ConfirmQuantity.vue';
import ItemMenu from '@/components/ItemMenu.vue';
import { Badge } from '@/components/ui/badge';
import { formatDate } from '@/lib/dateTime';
import type { Item, ItemUseOption, Location } from '@/types';

// An item in the list of what a location has in it.
defineProps<{
    item: Item;
    location: Location;
    // The types of use to choose from when editing it.
    uses: ItemUseOption[];
}>();
</script>

<template>
    <li class="space-y-1 px-4 py-3" data-test="item">
        <div class="flex items-start justify-between gap-4">
            <p class="min-w-0 wrap-anywhere">
                <span class="font-medium" data-test="item-name">{{
                    item.name
                }}</span>
                {{ ' ' }}
                <span
                    class="text-muted-foreground whitespace-nowrap tabular-nums"
                    data-test="item-quantity"
                    >× {{ item.quantity }}</span
                >
            </p>
            <Badge variant="secondary" data-test="item-use">
                {{ item.useLabel }}
            </Badge>
        </div>
        <p class="text-muted-foreground text-sm" data-test="item-accurate-on">
            Accurate as of
            <time :datetime="item.accurateOn" class="tabular-nums">{{
                formatDate(item.accurateOn)
            }}</time>
        </p>
        <div class="flex items-start justify-between gap-2 pt-1">
            <div class="flex min-w-0 flex-wrap gap-2">
                <ConfirmQuantity :item="item" />
                <ChangeQuantity :item="item" />
            </div>
            <ItemMenu :item="item" :location="location" :uses="uses" />
        </div>
    </li>
</template>
