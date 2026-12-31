// How an item gets used, from App\Enums\ItemUse.
export type ItemUse = 'use_up' | 'use_until_empty' | 'keep';

// Something kept in a location, from App\Support\ItemDetails. Accurate on is
// the date the quantity was last known to be right, such as 2026-12-30.
export type Item = {
    id: number;
    name: string;
    quantity: number;
    use: ItemUse;
    useLabel: string;
    accurateOn: string;
};

// A type of use to choose from, with an example of something used that way.
export type ItemUseOption = {
    value: ItemUse;
    label: string;
    example: string;
};
