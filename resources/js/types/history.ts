// When something was created and last changed, in UTC. Updated is null when it
// has not been changed since it was created.
export type Timestamps = {
    created: string | null;
    updated: string | null;
};

// A detail that changed, by the name the app uses for it. Old or new is null
// when it had no value.
export type HistoryChange = {
    field: string;
    label: string;
    old: string | null;
    new: string | null;
};

// A change made to something, or it being created, which lists no changes. When
// it happened is in UTC.
export type HistoryEntry = {
    key: string;
    event: 'created' | 'updated';
    at: string;
    changes: HistoryChange[];
};
