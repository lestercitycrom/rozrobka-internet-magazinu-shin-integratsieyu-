<?php

use App\Models\User;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\ServicePage;
use App\Modules\Content\OilServiceDetails;
use Database\Seeders\SeoServicePageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(SeoServicePageSeeder::class);
});

test('oil retains the approved copy and booking links while sharing the SEO design', function (): void {
    $this->get('/oljeskift-tromso')->assertOk()
        ->assertSee('customer-oil-change.webp')
        ->assertSee('data-testid="oil-service-details"', false)
        ->assertSee('Bestill nå')
        ->assertSee('data-conversion="oil-call"', false)
        ->assertSee('Velg ønsket dato og bestill oljeskift til bilen din.')
        ->assertSee('Du ser den nøyaktige prisen i bestillingsskjemaet.')
        ->assertSee('class="et-oil-faq"', false)
        ->assertSee('et-oil-pair--reverse')
        ->assertSee('Hva er inkludert i oljeskiftet?')
        ->assertSee('Oljeskiftet inkluderer høykvalitets motorolje som oppfyller bilprodusentens spesifikasjoner, samt nytt oljefilter tilpasset bilen.')
        ->assertSee('Ved bestilling kan du også legge til skift av luftfilter og kupefilter mot et tillegg i prisen.')
        ->assertSee('Gir motoren renere luft og bidrar til stabil drift og lavere forbruk.')
        ->assertSee('Renser luften i bilen for støv og smuss og gir bedre luft i kupeen.')
        ->assertSee('Hva skjer med den gamle oljen?')
        ->assertDontSee('et-service-anchor')
        ->assertSee('id="service-request-final"', false)
        ->assertSee(route('storefront.requests.create', 'oljeskift'), false)
        ->assertSee('<link rel="canonical" href="'.url('/oljeskift-tromso').'">', false);

    $this->get('/bilbatteri-tromso')->assertOk()
        ->assertSee('et-service-anchor')
        ->assertSee('data-testid="seo-service-details"', false)
        ->assertDontSee('data-testid="oil-service-details"', false);
});

test('all SEO services use their own bilingual photo sections and canonical URLs', function (): void {
    config()->set('storefront.ru_preview_enabled', true);
    $pages = ServicePage::query()->whereNotNull('canonical_path')->get();
    expect($pages)->toHaveCount(10);
    foreach ($pages as $page) {
        foreach (['nb' => '/', 'ru' => '/ru/'] as $locale => $base) {
            $response = $this->get($base.$page->canonical_path)->assertOk()
                ->assertSee('et-seo-hero')->assertSee('et-seo-sections')
                ->assertSee($page->getAttribute("title_{$locale}"))
                ->assertSee('id="service-request-final"', false)
                ->assertDontSee('<!-- oil-block:', false);
            $blocks = OilServiceDetails::parse($page->getAttribute("body_{$locale}"))['blocks'];
            expect(substr_count($response->getContent(), 'data-oil-pair'))->toBe(count($blocks));
            if ($page->slug !== OilServiceDetails::SLUG) {
                $response->assertDontSee('customer-oil-change.webp')->assertDontSee('data-conversion="oil-call"', false);
            }
        }
    }
});

test('the hotel editor can replace an individual photo without changing prices or the other locale', function (): void {
    $admin = User::factory()->editor()->create();
    $hotel = ServicePage::whereSlug('dekkhotell')->firstOrFail();
    $first = array_key_first(OilServiceDetails::parse($hotel->body_nb)['blocks']);
    $photo = oilTestImage($admin, 'custom-hotel-photo.webp');
    $this->actingAs($admin)->get(route('admin.services.edit', $hotel))->assertOk()
        ->assertSee('oil_blocks[nb]['.$first.'][question]', false);
    $this->put(route('admin.services.update', $hotel), [
        ...oilTestPageFields($hotel),
        'oil_images' => [OilServiceDetails::blockRole('nb', $first) => $photo->id],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->get('/dekkhotell-tromso')->assertOk()->assertSee('custom-hotel-photo.webp');
    config()->set('storefront.ru_preview_enabled', true);
    $this->get('/ru/dekkhotell-tromso')->assertOk()->assertDontSee('custom-hotel-photo.webp');
    expect($hotel->fresh()->body_nb)->toBe($hotel->body_nb);
});

test('the service editor saves oil images and text independently without replacing custom SEO', function (): void {
    $admin = User::factory()->editor()->create();
    $page = ServicePage::query()->where('slug', 'oljeskift')->firstOrFail();
    $page->update(['seo_description_nb' => 'Behold denne beskrivelsen.']);
    $nb = OilServiceDetails::parse($page->body_nb);
    $ru = OilServiceDetails::parse($page->body_ru);
    [$first, $second] = array_keys($nb['blocks']);
    [$russian] = array_keys($ru['blocks']);
    $nbImage = oilTestImage($admin, 'nb-first.webp');
    $nbSecond = oilTestImage($admin, 'nb-second.webp');
    $ruImage = oilTestImage($admin, 'ru-first.webp');
    $ruHero = oilTestImage($admin, 'ru-hero.webp');

    $this->actingAs($admin)->get(route('admin.services.edit', $page))->assertOk()
        ->assertSee('oil_blocks[nb]['.$first.'][question]', false)
        ->assertSee('oil_blocks[ru]['.$russian.'][answer]', false)
        ->assertSee('nb-first.webp');

    $this->put(route('admin.services.update', $page), [
        ...oilTestPageFields($page),
        'oil_blocks' => ['nb' => [$first => ['question' => 'Nytt spørsmål', 'answer' => "Vårt innhold.\n\n<script>alert(7)</script>"]]],
        'oil_images' => [
            OilServiceDetails::blockRole('nb', $first) => $nbImage->id,
            OilServiceDetails::blockRole('nb', $second) => $nbSecond->id,
            OilServiceDetails::blockRole('ru', $russian) => $ruImage->id,
            OilServiceDetails::heroRole('ru') => $ruHero->id,
        ],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $page->refresh();
    $updated = OilServiceDetails::parse($page->body_nb);
    expect($page->seo_description_nb)->toBe('Behold denne beskrivelsen.')
        ->and($updated['blocks'][$first]['question'])->toBe('Nytt spørsmål')
        ->and($updated['blocks'][$second])->toBe($nb['blocks'][$second])
        ->and(OilServiceDetails::parse($page->body_ru))->toBe($ru);

    $page->update(['body_nb' => OilServiceDetails::compose($updated['intro'], array_reverse($updated['blocks'], true))]);
    $this->get('/oljeskift-tromso')->assertOk()
        ->assertSee('Behold denne beskrivelsen.')
        ->assertSeeInOrder([$nb['blocks'][$second]['question'], 'nb-second.webp', 'Nytt spørsmål', 'Vårt innhold.', 'nb-first.webp'])
        ->assertDontSee('<script>alert(7)</script>', false)
        ->assertDontSee('ru-first.webp')
        ->assertDontSee('ru-hero.webp');

    config()->set('storefront.ru_preview_enabled', true);
    $this->get('/ru/oljeskift-tromso')->assertOk()
        ->assertSee('ru-hero.webp')
        ->assertSee('ru-first.webp')
        ->assertDontSee('nb-first.webp')
        ->assertDontSee('Nytt spørsmål');
});

test('photo descriptions are ordinary content and only individual FAQ answers are disclosures', function (): void {
    config()->set('storefront.ru_preview_enabled', true);
    foreach (['/oljeskift-tromso', '/ru/oljeskift-tromso'] as $path) {
        $document = new DOMDocument;
        $document->loadHTML($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $pair = '//*[@data-oil-pair]';
        expect($xpath->query($pair.'/div/h3')->length)->toBe($xpath->query($pair)->length)
            ->and($xpath->query($pair.'/div/div[contains(@class,"et-oil-pair__answer")]')->length)->toBeGreaterThan(0)
            ->and($xpath->query($pair.'//details[not(@class="et-oil-faq") or @open]')->length)->toBe(0);
        expect($xpath->query($pair.'//details/summary')->length)->toBe(4);
    }
});

test('oil image assignments reject videos and private or disabled media', function (): void {
    $admin = User::factory()->editor()->create();
    $page = ServicePage::query()->where('slug', 'oljeskift')->firstOrFail();
    $role = OilServiceDetails::heroRole('nb');

    $this->actingAs($admin);
    foreach (['private.webp' => ['disk' => 'local'], 'inactive.webp' => ['is_active' => false], 'video.mp4' => ['mime' => 'video/mp4']] as $name => $attributes) {
        $image = oilTestImage($admin, $name, $attributes);

        $this->get(route('admin.services.edit', $page))->assertOk()->assertDontSee($name);
        $this->put(route('admin.services.update', $page), [
            ...oilTestPageFields($page),
            'oil_images' => [$role => $image->id],
        ])->assertSessionHasErrors("oil_images.{$role}");
    }

    expect($page->mediaAssignments()->exists())->toBeFalse();
});

function oilTestImage(User $admin, string $name, array $attributes = []): MediaAsset
{
    return MediaAsset::query()->create([
        'disk' => 'public', 'path' => 'media/'.$name, 'original_name' => $name, 'mime' => 'image/webp',
        'width' => 800, 'height' => 450, 'byte_size' => 10, 'is_active' => true,
        'sha256' => hash('sha256', $name), 'uploader_id' => $admin->id, ...$attributes,
    ]);
}

function oilTestPageFields(ServicePage $page): array
{
    return [
        'slug' => $page->slug, 'canonical_path' => $page->canonical_path, 'sort_order' => $page->sort_order,
        'publication_status' => $page->publication_status->value, 'request_flow' => $page->request_flow->value,
        'title_nb' => $page->title_nb, 'title_ru' => $page->title_ru,
    ];
}
