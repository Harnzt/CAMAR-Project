<?php

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Ubah SQL file (diformat untuk MySQL/phpMyAdmin) menjadi baris yang
 * dapat dieksekusi SQLite di test: lewati comment & SET NAMES, dan
 * terjemahkan INSERT IGNORE menjadi INSERT OR IGNORE.
 *
 * @return array<int, string>
 */
function datasetSqlStatements(): array
{
    $sql = file_get_contents(database_path('imports/projects_dataset.sql'));

    $statements = [];
    $buffer = '';

    foreach (explode("\n", $sql) as $line) {
        $trimmed = trim($line);

        if ($trimmed === '' || str_starts_with($trimmed, '--') || stripos($trimmed, 'SET NAMES') === 0) {
            continue;
        }

        $buffer .= str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $line)."\n";

        if (str_ends_with($trimmed, ';')) {
            $statements[] = rtrim($buffer, ";\n");
            $buffer = '';
        }
    }

    return $statements;
}

function runDatasetSql(): void
{
    foreach (datasetSqlStatements() as $statement) {
        DB::statement($statement);
    }
}

test('dataset SQL file imports 193 projects with unique project codes', function () {
    runDatasetSql();

    $imported = Project::query()->whereNotNull('project_code');

    expect($imported->count())->toBe(193)
        ->and(Project::query()->whereNotNull('project_code')->distinct()->count('project_code'))->toBe(193);
});

test('dataset SQL import is re-import safe (idempotent)', function () {
    runDatasetSql();
    runDatasetSql();

    expect(Project::query()->whereNotNull('project_code')->count())->toBe(193);
});

test('imported rows keep the data required by the recommendation pipeline', function () {
    runDatasetSql();

    // Query builder baru per asersi (builder Eloquent menumpuk where antar call)
    $imported = fn () => Project::query()->whereNotNull('project_code');

    expect($imported()->where(fn ($q) => $q->whereNull('eligible_supply')->orWhere('eligible_supply', '<=', 0))->count())->toBe(0)
        ->and($imported()->whereNull('price_per_ton_usd')->count())->toBe(0)
        ->and($imported()->where(fn ($q) => $q->whereNull('country')->orWhere('country', ''))->count())->toBe(0)
        ->and($imported()->where(fn ($q) => $q->whereNull('name')->orWhere('name', ''))->count())->toBe(0)
        ->and($imported()->where('verification_status', 'approved')->count())->toBe(193);
});

test('dataset SQL preserves UTF-8 text such as Türkiye', function () {
    runDatasetSql();

    $project = Project::query()->where('project_code', 'GS436')->first();

    expect($project)->not->toBeNull()
        ->and($project->country)->toBe('Türkiye')
        ->and($project->name)->toContain('Akbuk Wind Farm');
});

test('dataset import normalizes legacy demo projects for the same eligibility rules', function () {
    Project::create([
        'name' => 'Proyek Legacy Mangrove',
        'company_name' => 'PT Legacy',
        'category' => 'Blue Carbon',
        'location' => 'Riau, Indonesia',
        'price_per_ton' => 150000,
        'stock_available' => 300,
        'verification_status' => 'approved',
    ]);

    runDatasetSql();

    $legacy = Project::query()->where('name', 'Proyek Legacy Mangrove')->first();

    expect($legacy->category)->toBe('Forestry & Land Use')
        ->and((float) $legacy->eligible_supply)->toBe(300.0)
        ->and($legacy->country)->toBe('Indonesia');
});
