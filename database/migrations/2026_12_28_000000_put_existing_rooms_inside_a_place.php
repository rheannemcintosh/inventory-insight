<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Rooms used to be the highest level. Give everyone who has some a place
     * called "My Home" and put them inside it, with everything they hold.
     */
    public function up(): void
    {
        $rooms = DB::table('locations')->where('kind', 'room')->whereNull('parent_id');

        foreach ($rooms->clone()->distinct()->pluck('user_id') as $userId) {
            // Named last, because one of the rooms could be called "My Home" and
            // would still be beside the place until it is moved.
            $placeId = DB::table('locations')->insertGetId([
                'user_id' => $userId,
                'kind' => 'place',
                'name' => (string) Str::uuid(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $rooms->clone()->where('user_id', $userId)->update(['parent_id' => $placeId]);

            DB::table('locations')->where('id', $placeId)->update(['name' => 'My Home']);
        }
    }

    /**
     * Left as they are, because rooms in different places can share a name, so
     * they cannot always be put back side by side. Running it again is safe.
     */
    public function down(): void
    {
        //
    }
};
