<?php

namespace Tests\Feature\Locations;

use App\Enums\LocationKind;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreateRoomTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_create_a_room()
    {
        $this->post(route('locations.store'), ['name' => 'Kitchen'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseEmpty('locations');
    }

    public function test_a_created_room_appears_in_the_list()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->followingRedirects()
            ->post(route('locations.store'), ['name' => 'Kitchen'])
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Index')
                ->has('rooms', 1)
                ->where('rooms.0.name', 'Kitchen')
                ->hasFlash('toast', ['type' => 'success', 'message' => 'Room created.']));

        $room = $user->rooms()->sole();
        $this->assertSame(LocationKind::Room, $room->kind);
        $this->assertNull($room->parent_id);
    }

    public function test_a_room_can_have_a_description()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->followingRedirects()
            ->post(route('locations.store'), ['name' => 'Kitchen', 'description' => 'Food, crockery and cooking equipment'])
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('rooms.0.description', 'Food, crockery and cooking equipment'));
    }

    public function test_the_description_can_be_left_empty()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('locations.store'), ['name' => 'Kitchen', 'description' => ''])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('locations.index'));

        $this->assertNull($user->rooms()->sole()->description);
    }

    public function test_the_longest_name_and_description_are_saved_in_full()
    {
        $user = User::factory()->create();
        $name = str_repeat('é', 100);
        $description = str_repeat('é', 255);

        $this->actingAs($user)
            ->post(route('locations.store'), ['name' => $name, 'description' => $description])
            ->assertSessionHasNoErrors();

        $room = $user->rooms()->sole();
        $this->assertSame($name, $room->name);
        $this->assertSame($description, $room->description);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('invalidRooms')]
    public function test_an_invalid_room_is_explained_and_not_saved(array $input, string $field, string $message)
    {
        $this->actingAs(User::factory()->create())
            ->from(route('locations.index'))
            ->post(route('locations.store'), $input)
            ->assertRedirect(route('locations.index'))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseEmpty('locations');
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidRooms(): array
    {
        $nameTooLong = 'The name cannot be longer than 100 characters.';
        $descriptionTooLong = 'The description cannot be longer than 255 characters.';

        return [
            'no name' => [[], 'name', 'Please enter a name.'],
            'an empty name' => [['name' => ''], 'name', 'Please enter a name.'],
            'a name of only spaces' => [['name' => '   '], 'name', 'Please enter a name.'],
            'a name of 101 characters' => [['name' => str_repeat('a', 101)], 'name', $nameTooLong],
            'a name of emoji too long for the database' => [['name' => str_repeat('📦', 51)], 'name', $nameTooLong],
            'a name that is not valid text' => [['name' => "Kit\xFFchen"], 'name', 'That contains characters that cannot be saved.'],
            'a description that is not valid text' => [['name' => 'Kitchen', 'description' => "Kit\xFFchen"], 'description', 'That contains characters that cannot be saved.'],
            'a description of 256 characters' => [['name' => 'Kitchen', 'description' => str_repeat('a', 256)], 'description', $descriptionTooLong],
        ];
    }

    public function test_a_room_can_have_the_same_name_as_another_apart_from_an_emoji()
    {
        $user = User::factory()->create();
        Location::factory()->for($user)->create(['name' => 'Box']);

        $this->actingAs($user)
            ->post(route('locations.store'), ['name' => 'Box 📦'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('locations', 2);
    }

    #[DataProvider('sameNames')]
    public function test_a_room_cannot_have_the_same_name_as_another_in_any_case(string $name)
    {
        $user = User::factory()->create();
        Location::factory()->for($user)->create(['name' => 'Kitchen']);

        $this->actingAs($user)
            ->post(route('locations.store'), ['name' => $name])
            ->assertSessionHasErrors(['name' => 'You already have a room with that name.']);

        $this->assertDatabaseCount('locations', 1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function sameNames(): array
    {
        return [
            'the same case' => ['Kitchen'],
            'lower case' => ['kitchen'],
            'upper case' => ['KITCHEN'],
            'spaces around it' => ['  Kitchen  '],
        ];
    }

    public function test_a_name_taken_after_it_was_checked_is_explained_in_the_same_way()
    {
        $user = User::factory()->create();

        // Another tab creates the same room between the check and the save.
        Location::creating(function (Location $location): void {
            Location::withoutEvents(fn () => Location::factory()->create([
                'user_id' => $location->user_id,
                'name' => $location->name,
            ]));
        });

        $this->actingAs($user)
            ->post(route('locations.store'), ['name' => 'Kitchen'])
            ->assertSessionHasErrors(['name' => 'You already have a room with that name.']);

        // The other tab is imitated inside the same transaction, so undoing the
        // failed save undoes its room as well.
        $this->assertDatabaseEmpty('locations');
    }

    public function test_a_room_can_have_the_same_name_as_another_users_room()
    {
        $user = User::factory()->create();
        Location::factory()->create(['name' => 'Kitchen']);

        $this->actingAs($user)
            ->post(route('locations.store'), ['name' => 'Kitchen'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Kitchen', $user->rooms()->sole()->name);
    }

    public function test_a_room_can_have_the_same_name_as_something_inside_another_room()
    {
        $user = User::factory()->create();
        Location::factory()->other()->inside(Location::factory()->for($user)->create())->create(['name' => 'Pantry']);

        $this->actingAs($user)
            ->post(route('locations.store'), ['name' => 'Pantry'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $user->rooms()->count());
    }

    public function test_a_room_is_always_created_as_the_users_own_room()
    {
        $user = User::factory()->create();
        $othersRoom = Location::factory()->create();

        $this->actingAs($user)
            ->post(route('locations.store'), [
                'name' => 'Kitchen',
                'kind' => 'box',
                'user_id' => $othersRoom->user_id,
                'parent_id' => $othersRoom->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(LocationKind::Room, $user->rooms()->sole()->kind);
        $this->assertSame(1, $othersRoom->user->locations()->count());
    }
}
