<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('legacy cart and transaction tables are removed from the schema', function () {
    expect(Schema::hasTable('cart_items'))->toBeFalse()
        ->and(Schema::hasTable('transactions'))->toBeFalse();
});

test('projects use owner_id instead of seller_id', function () {
    expect(Schema::hasColumn('projects', 'owner_id'))->toBeTrue()
        ->and(Schema::hasColumn('projects', 'seller_id'))->toBeFalse();
});

test('legacy cart model and unused cart counter are removed', function () {
    expect(file_exists(app_path('Models/CartItem.php')))->toBeFalse()
        ->and(method_exists(User::class, 'getCartCount'))->toBeFalse();
});
