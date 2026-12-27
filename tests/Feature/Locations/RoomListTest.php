<?php

namespace Tests\Feature\Locations;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class RoomListTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('locations.index'))->assertRedirect(route('login'));
    }

    public function test_rooms_are_listed_by_name_with_numbers_in_counting_order()
    {
        $user = User::factory()->create();

        foreach (['Bedroom 10', 'kitchen', 'Bedroom 2', 'Loft', 'bedroom 1', 'Attic'] as $name) {
            Location::factory()->for($user)->create(['name' => $name]);
        }

        $this->actingAs($user)
            ->get(route('locations.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Index')
                ->where('rooms', fn ($rooms) => $rooms->pluck('name')->all() === [
                    'Attic', 'bedroom 1', 'Bedroom 2', 'Bedroom 10', 'kitchen', 'Loft',
                ]));
    }

    public function test_rooms_are_listed_with_their_descriptions()
    {
        $user = User::factory()->create();
        $kitchen = Location::factory()->for($user)->create(['name' => 'Kitchen', 'description' => 'Food, crockery and cooking equipment']);
        $loft = Location::factory()->for($user)->create(['name' => 'Loft']);

        $this->actingAs($user)
            ->get(route('locations.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rooms', [
                ['id' => $kitchen->id, 'name' => 'Kitchen', 'description' => 'Food, crockery and cooking equipment'],
                ['id' => $loft->id, 'name' => 'Loft', 'description' => null],
            ]));
    }

    public function test_the_list_is_empty_when_the_user_has_no_rooms()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('locations.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('rooms', 0));
    }

    public function test_only_rooms_are_listed_and_not_what_is_inside_them()
    {
        $room = Location::factory()->create();
        Location::factory()->box()->inside($room)->create();

        $this->actingAs($room->user)
            ->get(route('locations.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('rooms', 1)
                ->where('rooms.0.id', $room->id));
    }

    public function test_users_only_see_their_own_rooms()
    {
        $user = User::factory()->create();
        $own = Location::factory()->for($user)->create();
        Location::factory()->count(2)->create();

        $this->actingAs($user)
            ->get(route('locations.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('rooms', 1)
                ->where('rooms.0.id', $own->id));
    }
}
