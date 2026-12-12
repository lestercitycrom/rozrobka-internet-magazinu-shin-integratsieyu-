<?php

use App\Modules\Content\Enums\ServicePageLocale;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\ServicePage;
use App\Modules\Content\ReadModel\PublishedServicePageReadService;
use App\Modules\Content\ReadModel\ServiceMediaCatalog;
use Database\Seeders\SeoServicePageSeeder;
use Database\Seeders\ServicePageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('all thirteen published service destinations have a deterministic approved media contract', function (): void {
    $expectedSlugs = [
        'mobilt-dekkskift',
        'dekkverksted',
        'tesla-og-elbil',
        'bobil-og-varebil',
        'dekkhotell',
        'dekk-felg-og-hjulpakker',
        'omlegging-balansering',
        'dekkreparasjon',
        'tpms-sensor',
        'oljeskift',
        'bilbatteri',
        'bildiagnose',
        'lyspaerer-viskerblad',
    ];

    expect(array_keys(config('service_media.services')))->toBe($expectedSlugs);

    foreach (config('service_media.assets') as $asset) {
        expect(public_path('brand/'.$asset['file']))->toBeFile();
        expect($asset['source'])->toStartWith('customer-local-');
    }

    $this->seed([ServicePageSeeder::class, SeoServicePageSeeder::class]);

    $services = app(PublishedServicePageReadService::class)->list(ServicePageLocale::NorwegianBokmal);
    $inventory = app(ServiceMediaCatalog::class)->inventory($services);

    expect($services)->toHaveCount(13)
        ->and(array_keys($inventory))->toBe($expectedSlugs)
        ->and(collect($inventory)->where('kind', 'repository'))->toHaveCount(10)
        ->and(collect($inventory)->where('kind', 'fallback'))->toHaveCount(3)
        ->and(collect($inventory)->pluck('source')->filter()->count())->toBe(13);
});

test('service index preserves all destinations and localized parity with the media contract', function (): void {
    $this->seed([ServicePageSeeder::class, SeoServicePageSeeder::class]);

    $services = app(PublishedServicePageReadService::class)->list(ServicePageLocale::NorwegianBokmal);
    $norwegian = $this->get('/tjenester')->assertOk();

    expect(substr_count($norwegian->getContent(), 'data-testid="service-card"'))->toBe(12);
    $norwegian->assertSee('Våre tjenester i Tromsø')->assertSee('Se EasyBPS')
        ->assertSee('aria-controls="group-wheels"', false)->assertSee('aria-controls="group-other"', false);

    foreach ($services as $service) {
        $destination = $service->canonicalPath
            ? route('storefront.seo-services.show', $service->canonicalPath)
            : route('storefront.services.show', $service->slug);

        $norwegian->assertSee('data-service-slug="'.$service->slug.'"', false)
            ->assertSee('href="'.$destination.'"', false)
            ->assertSee(array_key_exists($service->slug, __('directory.names')) ? __('directory.names.'.$service->slug) : $service->title);
    }

    config()->set('storefront.ru_preview_enabled', true);
    $russianServices = app(PublishedServicePageReadService::class)->list(ServicePageLocale::Russian);
    $russian = $this->get('/ru/tjenester')->assertOk();

    expect(substr_count($russian->getContent(), 'data-testid="service-card"'))->toBe(12);
    $russian->assertSee('/ru/easybps#interior', false);

    foreach ($russianServices as $service) {
        $names = trans('directory.names', [], 'ru');
        $russian->assertSee($names[$service->slug] ?? $service->title);
    }
});

test('directory drawings are decorative fallbacks and yield to assigned service photos', function (): void {
    $this->seed([ServicePageSeeder::class, SeoServicePageSeeder::class]);

    $cards = static function (string $html): DOMXPath {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    };

    $directory = $cards($this->get('/tjenester')->assertOk()->getContent());
    $fallbackSlugs = ['dekk-felg-og-hjulpakker', 'tpms-sensor', 'utelasing-bil', 'lyspaerer-viskerblad'];

    foreach ($fallbackSlugs as $slug) {
        $card = "//article[@data-service-slug='$slug'][@data-media-kind='fallback']";
        expect($directory->query("$card/a[@aria-hidden='true']/span[contains(@class, 'et-directory-art')]/svg")->length)->toBe(1)
            ->and($directory->query("$card/a/img")->length)->toBe(0);
    }

    $photo = MediaAsset::query()->create([
        'disk' => 'public', 'path' => 'service/assigned-tpms.jpg', 'original_name' => 'assigned-tpms.jpg',
        'mime' => 'image/jpeg', 'byte_size' => 1000, 'width' => 200, 'height' => 100,
        'sha256' => str_repeat('b', 64), 'is_active' => true,
    ]);
    ServicePage::query()->where('slug', 'tpms-sensor')->sole()->mediaAssignments()->create([
        'role' => 'hero', 'media_asset_id' => $photo->id,
    ]);

    $updated = $cards($this->get('/tjenester')->assertOk()->getContent());
    $tpms = "//article[@data-service-slug='tpms-sensor'][@data-media-kind='managed']";

    expect($updated->query("$tpms/a/img[contains(@src, 'assigned-tpms.jpg')]")->length)->toBe(1)
        ->and($updated->query("$tpms/a/span[contains(@class, 'et-directory-art')]")->length)->toBe(0);
});
