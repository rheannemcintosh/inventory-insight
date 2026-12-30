// When something was created and last changed, in UTC. Updated is null when it
// has not been changed since it was created.
export type Timestamps = {
    created: string | null;
    updated: string | null;
};
