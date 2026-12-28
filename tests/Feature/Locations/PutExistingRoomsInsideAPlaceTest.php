<?php

namespace Tests\Feature\Locations;

use App\Enums\LocationKind;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PutExistingRoomsInsideAPlaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_rooms_and_everything_inside_them_are_moved_into_a_place_called_my_home()
    {
        $user = User::factory()->create();
        $kitchen = $this->roomFromBeforePlaces($user, 'Kitchen', 'Food and crockery');
        $bedroom = $this->roomFromBeforePlaces($user, 'Bedroom');
        $shelf = Location::factory()->shelf()->inside($kitchen)->create(['name' => 'Shelf 1']);
        $box = Location::factory()->box()->inside($shelf)->create(['name' => 'Box 1']);

        $this->migrate();

        $home = $user->places()->sole();
        $this->assertSame('My Home', $home->name);
        $this->assertSame(LocationKind::Place, $home->kind);
        $this->assertNull($home->description);
        $this->assertEqualsCanonicalizing([$kitchen->id, $bedroom->id], $home->children->modelKeys());
        $this->assertSame('Food and crockery', $kitchen->refresh()->description);
        $this->assertSame(['My Home', 'Kitchen', 'Shelf 1', 'Box 1'], $box->refresh()->path()->pluck('name')->all());
        $this->assertDatabaseCount('locations', 5);
    }

    public function test_each_user_gets_their_own_place_and_users_without_rooms_get_none()
    {
        [$one, $two, $withoutRooms] = User::factory()->count(3)->create();
        $first = $this->roomFromBeforePlaces($one, 'Kitchen');
        $second = $this->roomFromBeforePlaces($two, 'Kitchen');

        $this->migrate();

        $this->assertTrue($one->places()->sole()->children()->sole()->is($first));
        $this->assertTrue($two->places()->sole()->children()->sole()->is($second));
        $this->assertSame(0, $withoutRooms->locations()->count());
    }

    public function test_a_room_already_called_my_home_is_moved_like_any_other()
    {
        $user = User::factory()->create();
        $room = $this->roomFromBeforePlaces($user, 'My Home');

        $this->migrate();

        $this->assertSame('My Home', $user->places()->sole()->name);
        $this->assertSame($user->places()->sole()->id, $room->refresh()->parent_id);
        $this->assertSame('My Home', $room->name);
    }

    public function test_running_it_again_changes_nothing()
    {
        $user = User::factory()->create();
        $this->roomFromBeforePlaces($user, 'Kitchen');

        $this->migrate();
        $before = DB::table('locations')->orderBy('id')->get()->toArray();
        $this->migrate();

        $this->assertEquals($before, DB::table('locations')->orderBy('id')->get()->toArray());
    }

    /**
     * A room that is not inside anything, which can no longer be saved through
     * the model.
     */
    private function roomFromBeforePlaces(User $user, string $name, ?string $description = null): Location
    {
        return Location::withoutEvents(fn (): Location => Location::factory()->room()->for($user)->create([
            'name' => $name,
            'description' => $description,
        ]));
    }

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_28_000000_put_existing_rooms_inside_a_place.php'))->up();
    }
}
