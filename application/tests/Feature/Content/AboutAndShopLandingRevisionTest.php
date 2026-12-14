<?php

use App\Models\User;
use App\Modules\Content\AboutPageEditorial;
use App\Modules\Content\Enums\ContentPageStatus;
use App\Modules\Content\Models\ContentPage;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\StorefrontSettings;
use Database\Seeders\ContentPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('seeded about story renders the new three topics in both locales and removes the two lower service blocks', function (): void {
    $this->seed(ContentPageSeeder::class);
    config()->set('storefront.ru_preview_enabled', true);

    $this->get('/om-oss')->assertOk()
        ->assertSee('class="et-service-hero"', false)
        ->assertSeeInOrder(['Om EasyTire', 'med én servicebil', 'over 1 000 kunder', 'Alt du trenger til dekk og hjul', 'For bedrifter med bilpark', 'over 20 bedriftskunder', 'over 300 biler'])
        ->assertDontSee('Varm lokal service. Teknisk presisjon.')
        ->assertDontSee('class="et-media-card"', false);

    $this->get('/ru/om-oss')->assertOk()
        ->assertSeeInOrder(['О компании EasyTire', 'более чем 1 000 клиентам', 'Всё необходимое для шин и колёс', 'Для компаний с автопарком', 'более 300 автомобилей'])
        ->assertSee('href="'.route('storefront.preview.home').'"', false)
        ->assertSee('noindex,nofollow');
});

test('homepage and about render the same live contact data and keep the map inside its consent template', function (): void {
    $this->seed(ContentPageSeeder::class);
    config()->set('storefront.ru_preview_enabled', true);
    $map = 'https://www.google.com/maps?q=Updated%20Pin&output=embed';
    $route = 'https://maps.app.goo.gl/example';
    StorefrontSettings::query()->create([
        'id' => 1,
        'phone_display' => '+47 912 34 567',
        'phone_href' => '+4791234567',
        'email' => 'updated@example.test',
        'business_address' => 'Testvegen 3, 9018 Tromsø',
        'map_pin_address' => 'Testvegen 5, 9018 Tromsø',
        'map_url' => $route,
        'map_embed_url' => $map,
        'contact_title_nb' => 'Kontakt fra samme kilde',
        'contact_title_ru' => 'Единый источник контактов',
    ]);

    foreach (['/' => 'home-contact', '/om-oss' => 'about-contact', '/ru' => 'home-contact', '/ru/om-oss' => 'about-contact'] as $path => $section) {
        $response = $this->get($path)->assertOk()
            ->assertSee('id="'.$section.'"', false)
            ->assertSee('href="tel:+4791234567"', false)
            ->assertSee('updated@example.test')
            ->assertSee('Testvegen 3, 9018 Tromsø')
            ->assertSee('Testvegen 5, 9018 Tromsø')
            ->assertSee($route)
            ->assertSee(str_starts_with($path, '/ru') ? 'Единый источник контактов' : 'Kontakt fra samme kilde');

        expect($response->getContent())->toMatch('/<template data-map-consent>\s*<iframe[^>]+src="'.preg_quote(e($map), '/').'"/');
    }
});

test('about hero and story are separate admin image assignments and reject invalid replacements', function (): void {
    $this->seed(ContentPageSeeder::class);
    config()->set('storefront.ru_preview_enabled', true);
    $page = ContentPage::query()->where('slug', 'om-oss')->firstOrFail();
    $admin = User::factory()->owner()->create();
    $hero = revisionImage($admin, 'about-hero');
    $story = revisionImage($admin, 'about-story');
    $inactive = revisionImage($admin, 'inactive');
    $inactive->update(['is_active' => false]);
    $path = '/admin/content-pages/'.$page->id;
    $payload = $page->only(['slug', 'sort_order', 'title_nb', 'title_ru', 'body_nb', 'body_ru']);
    $payload['publication_status'] = ContentPageStatus::Published->value;

    $this->actingAs($admin)->get($path.'/edit')->assertOk()
        ->assertSee('name="hero_media_asset_id"', false)
        ->assertSee('name="about_story_media_asset_id"', false);
    $this->put($path, [...$payload, 'hero_media_asset_id' => $hero->id, 'about_story_media_asset_id' => $story->id])->assertRedirect($path.'/edit');

    $this->get('/om-oss')->assertOk()->assertSee('alt="NB about-hero"', false)->assertSee('alt="NB about-story"', false);
    $this->get('/ru/om-oss')->assertOk()->assertSee('alt="RU about-hero"', false)->assertSee('alt="RU about-story"', false);
    $this->put($path, [...$payload, 'about_story_media_asset_id' => $inactive->id])->assertSessionHasErrors('about_story_media_asset_id');
    $this->put($path, [...$payload, 'about_story_media_asset_id' => null])->assertRedirect($path.'/edit');

    $this->get('/om-oss')->assertOk()
        ->assertSee('alt="NB about-hero"', false)
        ->assertSee('/brand/mobile-service.webp', false)
        ->assertDontSee($story->path, false);
});

test('about rollout migrates only known defaults and leaves editorial, media and publication choices intact', function (): void {
    $migration = require database_path('migrations/2026_12_10_000200_refresh_about_page_and_add_shop_hero_media.php');
    $legacyCopy = (new ReflectionClass($migration))->getConstant('LEGACY_BODY_NB');
    $page = ContentPage::query()->create([
        'slug' => 'om-oss',
        'title_nb' => 'Redaksjonell tittel', 'title_ru' => 'Редакторский заголовок',
        'body_nb' => str_replace('Dekkskift kan utføres', 'Arbeidet kan utføres', $legacyCopy),
        'body_ru' => 'Редакторский текст',
        'excerpt_nb' => 'Et lokalt bil- og dekkteam i Tromsø med dekkskift hjemme hos deg og eget verksted.',
        'meta_title_nb' => 'Redaksjonell metadata',
        'publication_status' => ContentPageStatus::Draft,
    ]);
    $asset = revisionImage(User::factory()->owner()->create(), 'staging-hero');
    $page->mediaAssignments()->create(['role' => 'hero', 'media_asset_id' => $asset->id]);

    $migration->up();

    expect($page->fresh()->body_nb)->toBe(AboutPageEditorial::BODY_NB)
        ->and($page->fresh()->excerpt_nb)->toBeNull()
        ->and($page->fresh()->body_ru)->toBe('Редакторский текст')
        ->and($page->fresh()->title_nb)->toBe('Redaksjonell tittel')
        ->and($page->fresh()->meta_title_nb)->toBe('Redaksjonell metadata')
        ->and($page->fresh()->publication_status)->toBe(ContentPageStatus::Draft)
        ->and($page->hero()?->id)->toBe($asset->id);

    $page->update(['body_nb' => $legacyCopy."\n\nRedaksjonelt tillegg."]);
    $migration->up();
    $this->seed(ContentPageSeeder::class);

    expect($page->fresh()->body_nb)->toEndWith('Redaksjonelt tillegg.');
});

test('shop intro has its own admin image and retains the finder and Norwegian or Russian catalogue links', function (): void {
    config()->set('storefront.ru_preview_enabled', true);
    $admin = User::factory()->owner()->create();
    $asset = revisionImage($admin, 'shop-entry');
    $this->actingAs($admin)->get('/admin/storefront-settings')->assertOk()->assertSee('name="store_hero_media_asset_id"', false);
    $this->put('/admin/storefront-settings', ['store_hero_media_asset_id' => $asset->id])->assertRedirect('/admin/storefront-settings');

    foreach (['storefront.' => '', 'storefront.preview.' => '/ru'] as $prefix => $path) {
        $this->get($path.'/dekk-og-felger')->assertOk()
            ->assertSee('class="et-service-hero"', false)
            ->assertSee('href="#shop-finder"', false)
            ->assertSee('id="shop-finder"', false)
            ->assertSee('data-testid="quick-finder"', false)
            ->assertSee('action="'.route($prefix.'store.lookup').'"', false)
            ->assertSee('action="'.route($prefix.'tires.index').'"', false)
            ->assertSee('href="'.route($prefix.'wheels.index').'"', false)
            ->assertSee('alt="'.($path === '' ? 'NB' : 'RU').' shop-entry"', false);
    }

    expect(StorefrontSettings::query()->findOrFail(1)->home_store_media_asset_id)->toBeNull();
    $this->get('/biloppslag')->assertOk()->assertDontSee('href="#shop-finder"', false)->assertDontSee($asset->path, false);
});

function revisionImage(User $admin, string $name): MediaAsset
{
    return MediaAsset::query()->create([
        'disk' => 'public', 'path' => 'test/'.$name.'.webp', 'original_name' => $name.'.webp',
        'mime' => 'image/webp', 'byte_size' => 100, 'width' => 1200, 'height' => 900,
        'sha256' => hash('sha256', $name), 'uploader_id' => $admin->id,
        'alt_nb' => 'NB '.$name, 'alt_ru' => 'RU '.$name,
    ]);
}
