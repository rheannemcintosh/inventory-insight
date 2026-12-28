import {
    DoorOpen,
    Inbox,
    LayoutGrid,
    MapPin,
    Package,
    Shapes,
    ShelvingUnit,
    Wardrobe,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import type { LocationKind } from '@/types';

// The icon for each kind of location. Show it with the kind's name, so that
// screen readers can say what it is.
export const locationKindIcons: Record<LocationKind, LucideIcon> = {
    place: MapPin,
    room: DoorOpen,
    furniture_group: LayoutGrid,
    furniture: Wardrobe,
    shelf: ShelvingUnit,
    drawer: Inbox,
    other: Shapes,
    box: Package,
};
