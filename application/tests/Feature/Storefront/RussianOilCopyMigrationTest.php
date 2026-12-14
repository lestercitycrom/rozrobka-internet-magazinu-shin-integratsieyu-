<?php

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\ServicePage;
use App\Modules\Content\OilServiceDetails;
use Database\Seeders\SeoServicePageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(SeoServicePageSeeder::class);
    $this->copy = require database_path('data/2026_12_12_russian_oil_copy.php');
    $this->migration = require database_path('migrations/2026_12_12_060000_complete_russian_oil_pilot_faq.php');
    $this->page = ServicePage::query()->where('slug', 'oljeskift')->firstOrFail();
});

test('fresh oil copy has ordinary interval text and four initially closed Russian FAQ answers', function (): void {
    expect($this->page->body_ru)->toBe($this->copy['completed']);
    config()->set('storefront.ru_preview_enabled', true);
    $this->get('/ru/oljeskift-tromso')->assertOk()
        ->assertSee('10 000–12 000 км')->assertSee('не реже раза в год')
        ->assertSee('рекомендаций производителя')->assertSee('собственный подходящий гараж')
        ->assertSee('Что вы делаете с отработанным маслом?');
});

test('only the byte-exact original on the oil page is extended; image roles survive reapplication and rollback', function (): void {
    $original = $this->copy['original'];
    // Independent fingerprint of the default from the previous release, including its newlines.
    expect(hash('sha256', $original))->toBe('3ca613af743083c8330e7da14ab39fb10f5c43a8f248d81d4d78acc8a0a90fd1');
    $oil = DB::table('service_pages')->where('id', $this->page->id);
    $oil->update(['body_ru' => $original]);
    $other = DB::table('service_pages')->where('slug', 'bilbatteri');
    $other->update(['body_ru' => $original]);
    $oldKeys = array_keys(OilServiceDetails::parse($original)['blocks']);
    $asset = MediaAsset::query()->create([
        'disk' => 'public', 'path' => 'media/oil-ru-fixture.png', 'original_name' => 'oil-ru-fixture.png',
        'mime' => 'image/png', 'width' => 1, 'height' => 1, 'byte_size' => 68, 'is_active' => true,
        'sha256' => hash('sha256', 'oil-ru-fixture'),
    ]);
    foreach ($oldKeys as $key) {
        $this->page->mediaAssignments()->create(['role' => OilServiceDetails::blockRole('ru', $key), 'media_asset_id' => $asset->id]);
    }
    $this->migration->up();
    $this->migration->up();
    $this->migration->down();
    $updated = $oil->value('body_ru');
    expect($updated)->toBe($this->copy['completed'])
        ->and($updated)->toStartWith($original."\n\n## ")
        ->and(array_slice(array_keys(OilServiceDetails::parse($updated)['blocks']), 0, 2))->toBe($oldKeys)
        ->and($oil->value('body_nb'))->toBe($this->page->body_nb)
        ->and($other->value('body_ru'))->toBe($original);
    foreach ($oldKeys as $key) {
        expect($this->page->mediaAssignments()->where('role', OilServiceDetails::blockRole('ru', $key))->value('media_asset_id'))->toBe($asset->id);
    }
});

test('case, whitespace and editor-marker differences all leave the Russian body untouched', function (Closure $change): void {
    $custom = $change($this->copy['original']);
    DB::table('service_pages')->where('id', $this->page->id)->update(['body_ru' => $custom]);
    $this->migration->up();
    $this->seed(SeoServicePageSeeder::class);
    expect($this->page->fresh()->body_ru)->toBe($custom);
})->with([
    'one-byte trailing space' => [fn (string $s): string => $s.' '],
    'case change' => [fn (string $s): string => str_replace('Что входит', 'Что Входит', $s)],
    'existing oil editor keys' => [fn (string $s): string => OilServiceDetails::compose('', OilServiceDetails::parse($s)['blocks'])],
    'custom answer' => [fn (string $s): string => $s."\n\nПримечание редактора."],
]);
