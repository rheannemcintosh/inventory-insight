<?php

use App\Http\Controllers\ChildLocationController;
use App\Http\Controllers\ItemConfirmationController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\ItemLocationController;
use App\Http\Controllers\ItemQuantityController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\LocationParentController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    // The id is limited to digits that fit in the database, so that any other
    // address is a page that cannot be found rather than a database error.
    Route::pattern('location', '[0-9]{1,18}');
    Route::pattern('item', '[0-9]{1,18}');

    // The same answer as for another user's location, even when it is asked for
    // as JSON, so that nobody can tell which ids are in use.
    $notFound = fn () => abort(404, 'Not Found');

    Route::resource('locations', LocationController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy'])
        ->middlewareFor('show', 'can:view,location')
        ->middlewareFor('update', 'can:update,location')
        ->missing($notFound);

    Route::get('locations/{location}/history', [LocationController::class, 'history'])
        ->middleware('can:view,location')
        ->missing($notFound)
        ->name('locations.history');

    Route::post('locations/{location}/locations', [ChildLocationController::class, 'store'])
        ->middleware('can:update,location')
        ->missing($notFound)
        ->name('locations.children.store');

    Route::patch('locations/{location}/parent', [LocationParentController::class, 'update'])
        ->middleware('can:update,location')
        ->missing($notFound)
        ->name('locations.parent.update');

    Route::post('locations/{location}/items', [ItemController::class, 'store'])
        ->middleware('can:update,location')
        ->missing($notFound)
        ->name('locations.items.store');

    Route::patch('items/{item}', [ItemController::class, 'update'])
        ->middleware('can:update,item')
        ->missing($notFound)
        ->name('items.update');

    Route::get('items/{item}/history', [ItemController::class, 'history'])
        ->middleware('can:view,item')
        ->missing($notFound)
        ->name('items.history');

    Route::patch('items/{item}/quantity', [ItemQuantityController::class, 'update'])
        ->middleware('can:update,item')
        ->missing($notFound)
        ->name('items.quantity.update');

    Route::patch('items/{item}/confirmation', [ItemConfirmationController::class, 'update'])
        ->middleware('can:update,item')
        ->missing($notFound)
        ->name('items.confirmation.update');

    Route::delete('locations/{location}/items/{item}', [ItemController::class, 'destroy'])
        ->name('locations.items.destroy');

    Route::patch('items/{item}/location', [ItemLocationController::class, 'update'])
        ->middleware('can:update,item')
        ->missing($notFound)
        ->name('items.location.update');
});

require __DIR__.'/settings.php';
