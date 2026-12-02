<?php

use App\Models\EmissionCalculation;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function demoSeederBuyer(): User
{
    return User::query()->where('email', 'demo.company@camar.id')->firstOrFail();
}

test('database seeder creates a complete demo dataset', function () {
    $this->seed();

    $companyBuyer = demoSeederBuyer();

    expect(User::query()->where('email', config('camar.super_admin.email'))->exists())->toBeTrue()
        ->and($companyBuyer->role)->toBe('buyer')
        ->and($companyBuyer->account_category)->toBe('company')
        ->and($companyBuyer->status)->toBe('verified')
        ->and(Hash::check('Demo123!', $companyBuyer->password))->toBeTrue()
        ->and(Project::query()->where('verification_status', 'approved')->count())->toBe(10)
        ->and(EmissionCalculation::query()->count())->toBe(2)
        ->and(Order::query()->count())->toBe(4);

    $completedOrder = Order::query()
        ->with(['project', 'emissionCalculation'])
        ->where('order_number', 'DEMO-ORD-2026-001')
        ->firstOrFail();

    expect($completedOrder->status)->toBe('completed')
        ->and($completedOrder->certificate_number)->toBe('CAMAR-DEMO-2026-001')
        ->and($completedOrder->certificate_issued_at)->not->toBeNull()
        ->and($completedOrder->project->project_code)->toBe('SPE-10-PR-VI-2023-14464')
        ->and($completedOrder->project->verification_status)->toBe('approved')
        ->and($completedOrder->emissionCalculation->user_id)->toBe($companyBuyer->id);
});

test('database seeder can be run repeatedly without duplicating demo data', function () {
    $this->seed();
    $this->seed();

    expect(User::query()->whereIn('email', [
        'demo.auditor@camar.id',
        'demo.admin@camar.id',
        'demo.company@camar.id',
        'demo.personal@camar.id',
    ])->count())->toBe(4)
        ->and(Project::query()->count())->toBe(10)
        ->and(EmissionCalculation::query()->count())->toBe(2)
        ->and(Order::query()->count())->toBe(4);
});
