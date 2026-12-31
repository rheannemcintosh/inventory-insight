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
export type HistoryChangeEntry = {
    key: string;
    event: 'created' | 'updated';
    at: string;
    changes: HistoryChange[];
};

// A location or item that was added to, moved in or out of, or deleted from a
// location, with the name and kind it had at the time. The kind of an item is
// Item. A move also has the name of the location it came from or went to.
export type HistoryInsideEntry = {
    key: string;
    event: 'added' | 'moved_in' | 'moved_out' | 'deleted';
    at: string;
    inside: {
        name: string | null;
        kindLabel: string | null;
        otherName: string | null;
    };
};

export type HistoryEntry = HistoryChangeEntry | HistoryInsideEntry;
