<?php

use App\Models\User;
use App\Models\UserProjectPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function prefTestBuyer(string $email = 'pref-buyer@example.test'): User
{
    return User::factory()->create([
        'email' => $email,
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

test('buyer can save binary preferences', function () {
    $buyer = prefTestBuyer();

    $this->actingAs($buyer)
        ->post(route('recommendation.preferences.update'), [
            'importance' => ['price' => 1, 'vintage' => 0],
        ])
        ->assertRedirect(route('projects.index'));

    $pref = UserProjectPreference::where('user_id', $buyer->id)->first();

    expect($pref)->not->toBeNull()
        ->and((int) $pref->importance['price'])->toBe(1)
        ->and((int) $pref->importance['vintage'])->toBe(0);
});

test('second save updates the same row instead of creating another', function () {
    $buyer = prefTestBuyer();

    $this->actingAs($buyer)->post(route('recommendation.preferences.update'), [
        'importance' => ['price' => 1, 'vintage' => 0],
    ]);
    $this->actingAs($buyer)->post(route('recommendation.preferences.update'), [
        'importance' => ['price' => 0, 'vintage' => 1],
    ]);

    $pref = UserProjectPreference::where('user_id', $buyer->id)->first();

    expect(UserProjectPreference::where('user_id', $buyer->id)->count())->toBe(1)
        ->and((int) $pref->importance['price'])->toBe(0)
        ->and((int) $pref->importance['vintage'])->toBe(1);
});

test('category filter is preserved when saving preferences', function () {
    $buyer = prefTestBuyer();

    $this->actingAs($buyer)
        ->post(route('recommendation.preferences.update'), [
            'importance' => ['price' => 1, 'vintage' => 1],
            'category' => 'IDTBS-RE',
        ])
        ->assertRedirect(route('projects.index', ['category' => 'IDTBS-RE']));
});

test('validation rejects out-of-scale and missing importance values', function () {
    $buyer = prefTestBuyer();

    $this->actingAs($buyer)
        ->from(route('projects.index'))
        ->post(route('recommendation.preferences.update'), [
            'importance' => ['price' => 5, 'vintage' => 0],
        ])
        ->assertSessionHasErrors('importance.price');

    $this->actingAs($buyer)
        ->from(route('projects.index'))
        ->post(route('recommendation.preferences.update'), [
            'importance' => ['price' => 1],
        ])
        ->assertSessionHasErrors('importance.vintage');
})->with([
    'out-of-scale price' => [['importance' => ['price' => 5, 'vintage' => 0]]],
    'missing vintage' => [['importance' => ['price' => 1]]],
]);

test('guest cannot save preferences', function () {
    $this->post(route('recommendation.preferences.update'), [
        'importance' => ['price' => 1, 'vintage' => 1],
    ])->assertRedirect(route('login'));
});

test('non-buyer cannot save preferences', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);

    $this->actingAs($admin)
        ->post(route('recommendation.preferences.update'), [
            'importance' => ['price' => 1, 'vintage' => 1],
        ])
        ->assertForbidden();
});
