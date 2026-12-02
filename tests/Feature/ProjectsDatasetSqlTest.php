<?php

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Ubah SQL file (diformat untuk MySQL/phpMyAdmin) menjadi statement yang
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

test('dataset SQL file imports 10 projects with unique project codes', function () {
    runDatasetSql();

    $imported = Project::query()->whereNotNull('project_code');

    expect($imported->count())->toBe(10)
        ->and(Project::query()->whereNotNull('project_code')->distinct()->count('project_code'))->toBe(10);
});

test('dataset SQL import is re-import safe (idempotent)', function () {
    runDatasetSql();
    runDatasetSql();

    expect(Project::query()->whereNotNull('project_code')->count())->toBe(10);
});

test('imported rows keep the data required by the recommendation pipeline', function () {
    runDatasetSql();

    // Query builder baru per asersi (builder Eloquent menumpuk where antar call)
    $imported = fn () => Project::query()->whereNotNull('project_code');

    expect($imported()->whereNull('price_per_ton')->count())->toBe(0)
        ->and($imported()->whereNull('vintage_year')->count())->toBe(0)
        ->and($imported()->where(fn ($q) => $q->whereNull('category')->orWhere('category', ''))->count())->toBe(0)
        ->and($imported()->where(fn ($q) => $q->whereNull('name')->orWhere('name', ''))->count())->toBe(0)
        ->and($imported()->where('verification_status', 'approved')->count())->toBe(10);
});

test('dataset SQL imports the expected IDTBS projects with prices and vintage', function () {
    runDatasetSql();

    $lahendong = Project::query()->where('project_code', 'SPE-10-PR-VI-2023-14464')->first();

    expect($lahendong)->not->toBeNull()
        ->and($lahendong->name)->toBe('Lahendong U5&6')
        ->and($lahendong->category)->toBe('IDTBS-RE')
        ->and((float) $lahendong->price_per_ton)->toBe(120000.0)
        ->and($lahendong->vintage_year)->toBe(2016)
        ->and($lahendong->location)->toBe('Sulawesi Utara')
        ->and($lahendong->verification_status)->toBe('approved');
});
