import type { Item } from '@/types/items';

// A place on the Locations page, with its description or null when it has none.
export type Place = {
    id: number;
    name: string;
    description: string | null;
};

// A location on its own page or in the list of what is inside another one.
export type Location = Place & {
    kindLabel: string;
};

// What a location is, from App\Enums\LocationKind.
export type LocationKind =
    | 'place'
    | 'room'
    | 'furniture_group'
    | 'furniture'
    | 'shelf'
    | 'drawer'
    | 'other'
    | 'box';

// An item in the tree, under the location it is in.
export type LocationTreeItem = Pick<Item, 'id' | 'name' | 'quantity'>;

// A location in the tree on a place's or a room's page, with the items in it
// and everything inside it.
export type LocationTreeNode = Location & {
    kind: LocationKind;
    items: LocationTreeItem[];
    children: LocationTreeNode[];
};

// What a form that changes a location starts with.
export type LocationFormValues = {
    kind: string;
    name: string;
    description: string | null;
};

// One step on the way from a place down to a location.
export type LocationPathStep = {
    id: number;
    name: string;
};

// Somewhere a location can be moved to, with the names on the way to it from
// its place down to the location itself.
export type LocationDestination = {
    id: number;
    path: string[];
};

// A kind of location to choose from, from App\Enums\LocationKind.
export type LocationKindOption = {
    value: string;
    label: string;
};
