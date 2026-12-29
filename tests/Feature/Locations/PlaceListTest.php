<?php

namespace Tests\Feature\Locations;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PlaceListTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('locations.index'))->assertRedirect(route('login'));
    }

    public function test_places_are_listed_by_name_with_numbers_in_counting_order()
    {
        $user = User::factory()->create();

        foreach (['Flat 10', 'office', 'Flat 2', "Mum's Home", 'flat 1', 'Allotment'] as $name) {
            Location::factory()->for($user)->create(['name' => $name]);
        }

        $this->actingAs($user)
            ->get(route('locations.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('locations/Index')
                ->where('places', fn ($places) => $places->pluck('name')->all() === [
                    'Allotment', 'flat 1', 'Flat 2', 'Flat 10', "Mum's Home", 'office',
                ]));
    }

    public function test_places_are_listed_with_their_descriptions()
    {
        $user = User::factory()->create();
        $flat = Location::factory()->for($user)->create(['name' => 'Current Flat', 'description' => 'Where I live until the move']);
        $office = Location::factory()->for($user)->create(['name' => 'Office']);

        $this->actingAs($user)
            ->get(route('locations.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('places', [
                ['id' => $flat->id, 'name' => 'Current Flat', 'description' => 'Where I live until the move'],
                ['id' => $office->id, 'name' => 'Office', 'description' => null],
            ]));
    }

    public function test_the_list_is_empty_when_the_user_has_no_places()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('locations.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('places', 0));
    }

    public function test_only_places_are_listed_and_not_what_is_inside_them()
    {
        $place = Location::factory()->create();
        Location::factory()->box()->inside($place)->create();

        $this->actingAs($place->user)
            ->get(route('locations.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('places', 1)
                ->where('places.0.id', $place->id));
    }

    public function test_users_only_see_their_own_places()
    {
        $user = User::factory()->create();
        $own = Location::factory()->for($user)->create();
        Location::factory()->count(2)->create();

        $this->actingAs($user)
            ->get(route('locations.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('places', 1)
                ->where('places.0.id', $own->id));
    }
}
