<?php

use App\Modules\OilCatalog\OilSnapshot;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    (require database_path('migrations/2026_12_11_194500_create_oil_catalog_vehicles.php'))->up();
    (require database_path('migrations/2026_12_14_140000_add_estimated_fill_to_oil_catalog.php'))->up();
    $this->oilArchives = [];
});

afterEach(function () {
    foreach ($this->oilArchives as $path) {
        unlink($path);
    }
    (require database_path('migrations/2026_12_11_194500_create_oil_catalog_vehicles.php'))->down();
});

function oilCapacity(string $condition = 'Service fill', string $value = '4,25', string $unit = 'liter', string $item = 'Capacity'): array
{
    return compact('condition', 'value', 'item') + ['text' => $unit];
}

/** Synthetic data only. Do not copy source response material into the repository. */
function oilArchive($test, array $vehicles, array $cards, string $scope = OilSnapshot::SCOPE, bool $badHash = false, bool $brokenSqlite = false, bool $badJson = false): string
{
    $file = tempnam(sys_get_temp_dir(), 'oil-test-db-');
    $db = new PDO('sqlite:'.$file);
    $db->exec('PRAGMA user_version=2;
        CREATE TABLE scopes(id TEXT, dataset TEXT, language TEXT, category_id INTEGER);
        CREATE TABLE vehicles(scope TEXT, type_id INTEGER PRIMARY KEY, make_id INT, model_id INT, make_name TEXT, model_name TEXT, type_name TEXT, selector_json TEXT CHECK(json_valid(selector_json)), updated_at TEXT);
        CREATE TABLE responses(id INTEGER PRIMARY KEY, scope TEXT, type_id INT, captured_at TEXT, status TEXT, response_json TEXT, checks_json TEXT, components_count INT);');
    $db->prepare("INSERT INTO scopes VALUES (?, 'default', 'en', 1)")->execute([$scope]);
    foreach ($vehicles as $v) {
        $selector = ['type' => ['id' => $v['id'], 'yearStart' => 2020, 'yearEnd' => null, 'powerKW' => 105], 'make' => ['id' => 1], 'model' => ['id' => 2] + ($v['model'] ?? [])];
        $db->prepare("INSERT INTO vehicles VALUES (?, ?, 1, 2, 'Car Co', 'Model', ?, ?, ?)")
            ->execute([$scope, $v['id'], $v['name'] ?? 'Touring', json_encode($selector), $v['time'] ?? '2026-01-01T00:00:00.000000+00:00']);
    }
    foreach ($cards as $c) {
        $components = $c['components'] ?? [['componentName' => 'Engine', 'componentCategoryId' => 1, 'componentCode' => 'EX', 'capacities' => $c['capacities'] ?? [oilCapacity()]]];
        $type = ['id' => $c['type'] ?? 10, 'model' => ['id' => 2, 'make' => ['id' => 1]], 'fuel' => 'Petrol', 'components' => $components];
        $db->prepare('INSERT INTO responses VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            $c['id'] ?? 1, $scope, $c['type'] ?? 10, $c['time'] ?? '2026-01-01T00:00:00.000000+00:00',
            $c['status'] ?? 'ok', json_encode(['data' => ['type' => $type]]), '{"ok":true,"issues":[]}', count($components),
        ]);
    }
    if ($badJson) {
        $db->exec("PRAGMA ignore_check_constraints=ON; UPDATE vehicles SET selector_json='not JSON'");
    }
    unset($db);
    if ($brokenSqlite) {
        file_put_contents($file, 'not a SQLite database');
    }
    $zipPath = tempnam(sys_get_temp_dir(), 'oil-test-zip-');
    $test->oilArchives[] = $zipPath;
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::OVERWRITE);
    $prefix = 'eni-review-20260101T000000Z/';
    $manifest = json_encode(['format_version' => 1, 'schema_version' => 2, 'counts' => ['tables' => ['vehicles' => count($vehicles), 'responses' => count($cards)]]]);
    $zip->addFile($file, $prefix.'eni.sqlite3');
    $zip->addFromString($prefix.'manifest.json', $manifest);
    $zip->addFromString($prefix.'SHA256SUMS.txt', ($badHash ? str_repeat('a', 64) : hash_file('sha256', $file)).'  eni.sqlite3'."\n".hash('sha256', $manifest).'  manifest.json'."\n");
    $zip->close();
    unlink($file);

    return $zipPath;
}

it('validates without writes, merges partial runs by independent watermarks and invalidates stale capacity', function () {
    $archive = oilArchive($this, [['id' => 10], ['id' => 11]], [[]]);
    $table = DB::table('oil_catalog_vehicles');
    $this->artisan('easytire:import-oil-catalog', ['archive' => $archive, '--dry-run' => true])->assertSuccessful();
    expect($table->count())->toBe(0);
    $this->artisan('easytire:import-oil-catalog', ['archive' => $archive])->expectsOutputToContain('2 rows changed')->assertSuccessful();
    $this->artisan('easytire:import-oil-catalog', ['archive' => $archive])->expectsOutputToContain('0 rows changed')->assertSuccessful();
    $selected = DB::table('oil_catalog_vehicles')->where('id', OilSnapshot::SCOPE.':10');
    expect($selected->value('service_fill_ml'))->toBe(4250);
    $pending = oilArchive($this, [['id' => 10, 'name' => 'New name', 'time' => '2026-03-01T00:00:00.000000+00:00']], []);
    $this->artisan('easytire:import-oil-catalog', ['archive' => $pending])->assertSuccessful();
    expect($selected->value('service_fill_ml'))->toBe(4250);

    $ambiguous = oilArchive($this, [['id' => 10]], [
        ['id' => 2, 'time' => '2026-02-01T00:00:00.000000+00:00', 'capacities' => [oilCapacity(), oilCapacity('Service fill', '5.0')]],
        ['id' => 3, 'time' => '2026-01-15T00:00:00.000000+00:00'],
    ]);
    $this->artisan('easytire:import-oil-catalog', ['archive' => $ambiguous])->assertSuccessful();
    $this->artisan('easytire:import-oil-catalog', ['archive' => $archive])->assertSuccessful();
    expect($selected->value('service_fill_ml'))->toBeNull()
        ->and($selected->value('type_name'))->toBe('New name')
        ->and($table->count())->toBe(2);
});

it('only accepts an unambiguous routine engine fill in litres', function () {
    $examples = [
        [[oilCapacity(), oilCapacity('Dry fill', '5'), oilCapacity('', '0,4', 'liter', 'Filter capacity')], 4250],
        [[oilCapacity('')], null, 4250], [[oilCapacity('Dry fill')], null], [[oilCapacity('Initial fill')], null],
        [[oilCapacity('', '5,4'), oilCapacity('', '0,3', 'liter', 'Filter capacity'), oilCapacity('Dry fill', '5,9')], null, 5400],
        [[oilCapacity(''), oilCapacity()], null], [[oilCapacity(''), oilCapacity('')], null],
        [[oilCapacity('', '4-5')], null], [[oilCapacity('', '0')], null], [[oilCapacity('', '5', 'qt')], null],
        [[array_diff_key(oilCapacity(), ['condition' => true])], null], [[['condition' => false] + oilCapacity()], null],
        [[oilCapacity('Service fill', '4-5')], null], [[oilCapacity('Service fill', '4', 'quart')], null],
        [[oilCapacity(), oilCapacity('Service fill, with oil cooler', '5')], null],
        [[oilCapacity(), oilCapacity()], null], [[oilCapacity(' SeRVICE FILL ', ' 4.25000 ', ' LiTre ', ' CAPACITY ')], 4250],
        [[oilCapacity('service fill', '5', 'L')], 5000], [[oilCapacity('Service fill', '5.0001')], null],
    ];
    $vehicles = $cards = [];
    foreach ($examples as $i => [$capacities]) {
        $vehicles[] = ['id' => $i + 1];
        $cards[] = ['id' => $i + 1, 'type' => $i + 1, 'capacities' => $capacities];
    }
    foreach (['Transmission', 'Engine/transaxle, manual'] as $name) {
        $id = count($vehicles) + 1;
        $vehicles[] = ['id' => $id];
        $cards[] = ['id' => $id, 'type' => $id, 'components' => [['componentName' => $name, 'componentCategoryId' => 1, 'capacities' => [oilCapacity('')]]]];
        $examples[] = [[], null];
    }
    $this->artisan('easytire:import-oil-catalog', ['archive' => oilArchive($this, $vehicles, $cards)])->assertSuccessful();
    foreach ($examples as $i => [, $expected]) {
        $card = DB::table('oil_catalog_vehicles')->where('id', OilSnapshot::SCOPE.':'.($i + 1))->first();
        expect($card->service_fill_ml)->toBe($expected)->and($card->estimated_fill_ml)->toBe($examples[$i][2] ?? null);
    }
});

it('backfills only the same source response on a populated upgrade and never resurrects a stale estimate', function () {
    $migration = require database_path('migrations/2026_12_14_140000_add_estimated_fill_to_oil_catalog.php');
    $migration->down();
    $table = DB::table('oil_catalog_vehicles');
    $table->insert(['id' => OilSnapshot::SCOPE.':10', 'make_id' => 1, 'model_id' => 2, 'make_name' => 'Car Co',
        'model_name' => 'Saved', 'type_name' => 'Touring', 'engine_code' => 'EX', 'fuel' => 'Petrol',
        'selector_updated_at' => '2026-01-01T00:00:00.000000Z', 'captured_at' => '2026-01-01T00:00:00.000000Z', 'source_response_id' => 2]);
    $migration->up();
    $import = fn ($archive) => $this->artisan('easytire:import-oil-catalog', ['archive' => $archive]);
    $file = fn ($id, $caps) => oilArchive($this, [['id' => 10]], [['id' => $id, 'capacities' => $caps]]);
    $import($file(1, [oilCapacity('')]))->expectsOutputToContain('0 rows changed')->assertSuccessful();
    $same = $file(2, [oilCapacity('')]);
    $import($same)->expectsOutputToContain('1 estimates, 0 unknown; 1 rows changed')->assertSuccessful();
    expect($table->value('estimated_fill_ml'))->toBe(4250)->and($table->value('model_name'))->toBe('Saved');
    $import($same)->expectsOutputToContain('0 rows changed')->assertSuccessful();
    $import($file(3, [oilCapacity()]))->assertSuccessful();
    expect($table->value('estimated_fill_ml'))->toBeNull()->and($table->value('service_fill_ml'))->toBe(4250);
    $import($file(4, [oilCapacity('', '4-5')]))->assertSuccessful();
    $import($same)->expectsOutputToContain('0 rows changed')->assertSuccessful();
    expect($table->value('estimated_fill_ml'))->toBeNull()->and($table->value('service_fill_ml'))->toBeNull();
});

it('uses the response id to break exact capture-time ties including a newer review/error', function () {
    $known = oilArchive($this, [['id' => 10]], [['id' => 2]]);
    $this->artisan('easytire:import-oil-catalog', ['archive' => $known])->assertSuccessful();
    $review = oilArchive($this, [['id' => 10]], [['id' => 3, 'status' => 'review'], ['id' => 2]]);
    $this->artisan('easytire:import-oil-catalog', ['archive' => $review])->assertSuccessful();
    $this->artisan('easytire:import-oil-catalog', ['archive' => $known])->expectsOutputToContain('0 rows changed')->assertSuccessful();
    $vehicle = DB::table('oil_catalog_vehicles')->first();
    expect($vehicle->service_fill_ml)->toBeNull()->and($vehicle->source_response_id)->toBe(3);
});

it('disambiguates model generations using their own code and years, not the variant years', function () {
    foreach ([
        [['code' => 'G2', 'yearStart' => 2015, 'yearEnd' => null], 'Model · G2 (2015–…)'],
        [['code' => '', 'yearStart' => 2006, 'yearEnd' => 2015], 'Model (2006–2015)'],
        [[], 'Model'],
    ] as [$model, $name]) {
        $archive = oilArchive($this, [['id' => 10, 'model' => $model]], []);
        $this->artisan('easytire:import-oil-catalog', ['archive' => $archive])->assertSuccessful();
        expect(DB::table('oil_catalog_vehicles')->value('model_name'))->toBe($name);
        DB::table('oil_catalog_vehicles')->delete();
    }
});

it('rejects damaged, wrong-scope and late-malformed archives without publishing any rows', function () {
    $pattern = sys_get_temp_dir().DIRECTORY_SEPARATOR.'oil-catalog-'.getmypid().'-*';
    $before = glob($pattern);
    $badRows = array_map(fn ($id) => ['id' => $id], range(1, 50));
    $badRows[] = ['id' => 51, 'name' => 'https://invalid.example'];
    foreach ([
        oilArchive($this, [['id' => 10]], [], badHash: true),
        oilArchive($this, [['id' => 10]], [], brokenSqlite: true),
        oilArchive($this, [['id' => 10]], [], badJson: true),
        oilArchive($this, [['id' => 10]], [], scope: 'different'),
        oilArchive($this, $badRows, []),
    ] as $bad) {
        $this->artisan('easytire:import-oil-catalog', ['archive' => $bad])->assertFailed();
        expect(DB::table('oil_catalog_vehicles')->count())->toBe(0);
        expect(glob($pattern))->toBe($before);
    }
});
