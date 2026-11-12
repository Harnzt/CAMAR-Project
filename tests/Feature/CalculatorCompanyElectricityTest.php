<?php

use App\Models\EmissionCalculation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function calculatorCompanyBuyer(): User
{
    return User::create([
        'name' => 'Buyer Perusahaan Uji',
        'email' => fake()->unique()->safeEmail(),
        'password' => 'password',
        'role' => 'buyer',
        'account_category' => 'company',
        'status' => 'verified',
    ]);
}

test('listrik perusahaan dihitung dan disimpan dengan grid Jawa-Bali', function () {
    $buyer = calculatorCompanyBuyer();

    $this->actingAs($buyer)
        ->postJson('/calculator/store', [
            'mode' => 'company',
            'total_kg' => 960,
            'details' => [
                'elec' => 960,
            ],
            'scope_details' => [
                'scope2' => [[
                    'source' => 'Konsumsi listrik',
                    'activity' => 'Listrik PLN (Grid Jawa-Bali)',
                    'quantity' => 100,
                    'unit' => 'kWh / bulan',
                    'emission_factor' => 0.80,
                    'value_kg' => 960,
                ]],
            ],
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    $calculation = EmissionCalculation::where('user_id', $buyer->id)->latest()->firstOrFail();

    expect((float) $calculation->scope2_kg)->toBe(960.0)
        ->and((float) $calculation->electricity_kg)->toBe(960.0)
        ->and($calculation->scope_details['scope2'][0]['activity'])->toBe('Listrik PLN (Grid Jawa-Bali)')
        ->and((float) $calculation->scope_details['scope2'][0]['value_kg'])->toBe(960.0);
});

test('halaman kalkulator menyediakan input listrik perusahaan bulanan tanpa pemilih grid', function () {
    $this->actingAs(calculatorCompanyBuyer())
        ->get('/kalkulator')
        ->assertOk()
        ->assertSee('c_elec_kwh', false)
        ->assertSee('kWh/bln')
        ->assertDontSee('c_elec_src', false);
});
