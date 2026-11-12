<?php

use App\Models\User;
use App\Services\AirportService;
use App\Services\CarbonCalculationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

test('personal calculation covers household account scopes', function () {
    $user = new User(['account_category' => 'personal']);

    $result = (new CarbonCalculationService(new AirportService))->calculate($user, [
        'energy_fuel' => 'lpg',
        'energy_qty' => 10,
        'vehicle_type' => 'car_petrol',
        'vehicle_fuel' => 'ron92',
        'vehicle_km' => 500,
        'electricity_kwh' => 100,
        'transit_mode' => 'train',
        'transit_km' => 100,
        'food_type' => 'beef',
        'food_kg' => 2,
        'water_m3' => 10,
        'waste_kg' => 5,
    ]);

    expect($result['mode'])->toBe('personal')
        ->and(round($result['scope1_kg'], 2))->toBe(1638.0)
        ->and(round($result['scope2_kg'], 2))->toBe(960.0)
        ->and(round($result['scope3_kg'], 2))->toBe(5083.18)
        ->and(round($result['total_kg'], 2))->toBe(7681.18)
        ->and($result['scope_details']['scope3'][0]['transport_mode'])->toBe('train')
        ->and($result['scope_details']['scope3'][0]['distance_km'])->toBe(100.0);
});

test('personal monthly inputs are annualised while train travel stays per trip', function () {
    $user = new User(['account_category' => 'personal']);

    $result = (new CarbonCalculationService(new AirportService))->calculate($user, [
        'energy_fuel' => 'lpg',
        'energy_qty' => 1,
        'vehicle_type' => 'motorcycle',
        'vehicle_fuel' => 'ron92',
        'vehicle_km' => 100,
        'electricity_kwh' => 10,
        'transit_mode' => 'train',
        'transit_km' => 100,
        'food_type' => 'rice',
        'food_kg' => 1,
        'water_m3' => 1,
        'waste_kg' => 1,
    ]);

    expect(round($result['details']['energy_rt'], 2))->toBe(37.8)
        ->and(round($result['details']['vehicle'], 2))->toBe(135.6)
        ->and(round($result['details']['electricity'], 2))->toBe(96.0)
        ->and(round($result['details']['transit'], 2))->toBe(3.7)
        ->and(round($result['details']['food'], 2))->toBe(105.6)
        ->and(round($result['details']['water'], 2))->toBe(1.79)
        ->and(round($result['details']['waste'], 2))->toBe(4.8);
});

test('personal plane travel uses the flight base factor and cabin multiplier', function () {
    $user = new User(['account_category' => 'personal']);

    $result = (new CarbonCalculationService(new AirportService))->calculate($user, [
        'transit_mode' => 'plane',
        'transit_class' => 'business',
        'transit_km' => 100,
        'transit_pax' => 2,
    ]);

    expect(round($result['details']['transit'], 2))->toBe(39.9)
        ->and(round($result['scope_details']['scope3'][0]['emission_factor'], 4))->toBe(0.1995)
        ->and($result['scope_details']['scope3'][0]['transport_class'])->toBe('business');
});

test('company calculation covers scope one two and three', function () {
    $user = new User(['account_category' => 'company']);

    $result = (new CarbonCalculationService(new AirportService))->calculate($user, [
        'stationary_fuel' => 'diesel',
        'stationary_qty' => 1000,
        'mobile_fuel' => 'ron92',
        'mobile_fuel_qty' => 100,
        'mobile_distance_fuel' => 'diesel',
        'mobile_km' => 1000,
        'electricity_grid' => 'jawa_bali',
        'electricity_kwh' => 1000,
        'flight_class' => 'economy',
        'flight_pax' => 2,
        'flight_km' => 1000,
        'hotel_nights' => 2,
        'hotel_rooms' => 3,
        'train_class' => 'ekonomi',
        'train_km' => 1000,
    ]);

    expect($result['mode'])->toBe('company')
        ->and(round($result['scope1_kg'], 2))->toBe(39354.0)
        ->and(round($result['scope2_kg'], 2))->toBe(9600.0)
        ->and(round($result['scope3_kg'], 2))->toBe(574.41)
        ->and(round($result['total_kg'], 2))->toBe(49528.41);
});

test('company monthly inputs are annualised while trip inputs are not', function () {
    $user = new User(['account_category' => 'company']);

    $result = (new CarbonCalculationService(new AirportService))->calculate($user, [
        'stationary_fuel' => 'diesel',
        'stationary_qty' => 10,
        'mobile_fuel' => 'none',
        'mobile_distance_fuel' => 'none',
        'electricity_kwh' => 100,
        'flight_class' => 'economy',
        'flight_pax' => 1,
        'flight_km' => 100,
        'hotel_nights' => 1,
        'hotel_rooms' => 1,
        'train_class' => 'ekonomi',
        'train_km' => 100,
    ]);

    expect(round($result['details']['stat'], 2))->toBe(333.48)
        ->and(round($result['details']['elec'], 2))->toBe(960.0)
        ->and(round($result['details']['flight'], 2))->toBe(13.3)
        ->and(round($result['details']['hotel'], 2))->toBe(49.37)
        ->and(round($result['details']['train'], 2))->toBe(1.22);
});

test('company flight distance and emission match calculator route formula', function () {
    Schema::shouldReceive('hasTable')
        ->once()
        ->with('airports_data')
        ->andReturnTrue();

    $query = Mockery::mock();
    DB::shouldReceive('table')->once()->with('airports_data')->andReturn($query);
    $query->shouldReceive('select')
        ->once()
        ->with('iata_code', 'name', 'latitude_deg', 'longitude_deg')
        ->andReturnSelf();
    $query->shouldReceive('whereIn')
        ->once()
        ->with('iata_code', ['CGK', 'DPS'])
        ->andReturnSelf();
    $query->shouldReceive('get')->once()->andReturn(collect([
        (object) [
            'name' => 'Soekarno-Hatta International Airport',
            'latitude_deg' => -6.125570,
            'longitude_deg' => 106.655998,
            'iata_code' => 'CGK',
        ],
        (object) [
            'name' => 'I Gusti Ngurah Rai International Airport',
            'latitude_deg' => -8.748409,
            'longitude_deg' => 115.167123,
            'iata_code' => 'DPS',
        ],
    ]));

    $user = new User(['account_category' => 'company']);
    $result = (new CarbonCalculationService(new AirportService))->calculate($user, [
        'stationary_fuel' => 'none',
        'mobile_fuel' => 'none',
        'mobile_distance_fuel' => 'none',
        'electricity_grid' => 'none',
        'flight_class' => 'economy',
        'flight_pax' => 2,
        'flight_origin' => 'Jakarta',
        'flight_destination' => 'Bandara Ngurah Rai',
        'hotel_nights' => 0,
        'hotel_rooms' => 0,
        'train_class' => 'none',
    ]);

    expect($result['details']['flight_km'])->toBe(982.61)
        ->and(round($result['details']['flight'], 2))->toBe(261.37)
        ->and(round($result['scope3_kg'], 2))->toBe(261.37)
        ->and($result['scope_details']['scope3'][0]['origin'])->toBe('CGK')
        ->and($result['scope_details']['scope3'][0]['destination'])->toBe('DPS');
});
