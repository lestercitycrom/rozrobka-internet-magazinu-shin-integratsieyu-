<?php

use App\Models\User;
use App\Modules\Content\Enums\ContentPageStatus;
use App\Modules\Content\Models\HomepagePromotion;
use App\Modules\Content\Models\HomepageReview;
use App\Modules\Content\Models\MediaAsset;
use Database\Seeders\CustomerHomepageCollectionsSeeder;
use Database\Seeders\HomepageContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('homepage seeders publish the current offers and source-backed customer reviews', function (): void {
    Storage::fake('public');
    $this->seed(HomepageContentSeeder::class);
    $this->seed(CustomerHomepageCollectionsSeeder::class);

    expect(HomepagePromotion::query()->published()->count())->toBe(4)
        ->and(HomepageReview::query()->published()->count())->toBe(3);

    $this->get('/')
        ->assertOk()
        ->assertSee('Dekkskift på verksted – kun fra 550 kr')
        ->assertSee('Solveig Lundin')
        ->assertSee('data-testid="business-contact-card"', false);
});

test('homepage keeps the stable offer anchor in the approved conversion order without duplicate story or trust blocks', function (): void {
    $response = $this->get('/')->assertOk();

    $response
        ->assertSeeInOrder([
            'data-testid="home-hero"',
            'data-testid="home-dekkhotell"',
            'data-testid="home-prices"',
            'data-testid="homepage-promotions"',
            'data-testid="home-process"',
        ], false)
        ->assertDontSee('class="et-v3-trust', false)
        ->assertDontSee('class="et-v3-story', false);

    expect(substr_count($response->getContent(), 'et-v3-hero__primary-action'))->toBe(1);
});

test('homepage keeps draft promotions out of public cards while retaining the useful empty offer state', function (): void {
    HomepagePromotion::create(homepagePromotionPayload(['publication_status' => ContentPageStatus::Draft, 'title_nb' => 'Ikke publisert tilbud']));

    $this->get('/')
        ->assertOk()
        ->assertSee('data-testid="business-contact-card"', false)
        ->assertSee('data-testid="homepage-promotions"', false)
        ->assertSee('data-testid="homepage-promotions-empty"', false)
        ->assertDontSee('data-testid="homepage-promotion"', false)
        ->assertDontSee('data-testid="homepage-reviews"', false)
        ->assertDontSee('Ikke publisert tilbud');
});

test('homepage renders only published localized promotions and source-backed reviews', function (): void {
    HomepagePromotion::create(homepagePromotionPayload());
    HomepageReview::create(homepageReviewPayload());

    $this->get('/')
        ->assertOk()
        ->assertSee('data-testid="homepage-promotions"', false)
        ->assertSee('Dekkhotell ved sesongskift')
        ->assertSee('href="/tjenester"', false)
        ->assertSee('data-testid="homepage-reviews"', false)
        ->assertSee('God oppfølging')
        ->assertSee('href="https://reviews.example.test/easytire"', false);

    config()->set('storefront.ru_preview_enabled', true);
    $this->get('/ru')
        ->assertOk()
        ->assertSee('Хранение при сезонной замене')
        ->assertSee('Хорошая обратная связь')
        ->assertSee('noindex,nofollow', false);
});

test('administrator can manage promotions and cannot publish a review without an approved source URL', function (): void {
    $admin = User::factory()->owner()->create();
    $promotionPayload = homepagePromotionPayload(['publication_status' => ContentPageStatus::Published->value]);

    $this->actingAs($admin)->get('/admin/homepage-promotions/create')->assertOk();
    $this->actingAs($admin)->post('/admin/homepage-promotions', $promotionPayload)->assertRedirect();
    $promotion = HomepagePromotion::query()->firstOrFail();
    $this->actingAs($admin)->put('/admin/homepage-promotions/'.$promotion->id, [...$promotionPayload, 'cta_url' => 'javascript:alert(1)'])->assertSessionHasErrors('cta_url');

    $this->actingAs($admin)->get('/admin/homepage-reviews/create')->assertOk();
    $this->actingAs($admin)->post('/admin/homepage-reviews', [...homepageReviewPayload(), 'source_url' => ''])->assertSessionHasErrors('source_url');
    $this->actingAs($admin)->post('/admin/homepage-reviews', homepageReviewPayload())->assertRedirect();
    $review = HomepageReview::query()->firstOrFail();
    $this->actingAs($admin)->delete('/admin/homepage-reviews/'.$review->id)->assertRedirect();
});

test('promotions accept only active image assets and safely lose their media when it is deactivated', function (): void {
    $admin = User::factory()->owner()->create();
    $image = homepagePromotionMedia($admin, 'promotion-image.webp', 'image/webp', true);
    $document = homepagePromotionMedia($admin, 'promotion-document.pdf', 'application/pdf', true);
    $payload = homepagePromotionPayload([
        'media_asset_id' => $image->id,
        'publication_status' => ContentPageStatus::Published->value,
    ]);

    $this->actingAs($admin)
        ->get('/admin/homepage-promotions/create')
        ->assertOk()
        ->assertSee('promotion-media', false)
        ->assertSee('promotion-image.webp');

    $this->actingAs($admin)
        ->post('/admin/homepage-promotions', $payload)
        ->assertRedirect();

    $promotion = HomepagePromotion::query()->firstOrFail();
    expect($promotion->media_asset_id)->toBe($image->id);

    $this->actingAs($admin)
        ->put('/admin/homepage-promotions/'.$promotion->id, [...$payload, 'media_asset_id' => $document->id])
        ->assertSessionHasErrors('media_asset_id');

    $image->update(['is_active' => false]);
    expect($promotion->fresh()->load('mediaAsset')->mediaAsset)->toBeNull();
});

test('homepage offers render zero through five records with controls only above the desktop maximum', function (): void {
    foreach (range(0, 5) as $count) {
        HomepagePromotion::query()->forceDelete();
        foreach (range(1, $count) as $position) {
            if ($count === 0) {
                break;
            }

            HomepagePromotion::query()->create(homepagePromotionPayload([
                'sort_order' => $position,
                'title_nb' => 'Tilbud '.$position,
                'title_ru' => 'Предложение '.$position,
            ]));
        }

        $response = $this->get('/')->assertOk();
        expect(substr_count($response->getContent(), 'data-testid="homepage-promotion"'))->toBe($count);
        if ($count === 0) {
            $response->assertSee('data-testid="homepage-promotions-empty"', false);
        }
        if ($count <= 1) {
            $response->assertDontSee('data-promotion-previous', false);
        } else {
            $response->assertSee('data-promotion-previous', false)->assertSee('data-promotion-next', false);
        }
    }
});

test('published one-day promotions follow the Oslo calendar and disappear from both homepages and search', function (): void {
    config()->set('storefront.ru_preview_enabled', true);
    HomepagePromotion::create(homepagePromotionPayload([
        'title_nb' => 'Oslogrensekampanje',
        'title_ru' => 'Кампания в Осло',
        'starts_on' => '2026-09-20',
        'ends_on' => '2026-09-20',
    ]));
    $targets = ['/' => 'Oslogrensekampanje', '/ru' => 'Кампания в Осло'];

    foreach (['2026-09-19 21:59:59' => false, '2026-09-19 22:00:00' => true, '2026-09-20 21:59:59' => true, '2026-09-20 22:00:00' => false] as $utc => $visible) {
        $this->travelTo(Carbon::parse($utc, 'UTC'));

        foreach ($targets as $home => $title) {
            $routePrefix = $home === '/ru' ? 'storefront.preview.' : 'storefront.';
            $response = $this->get($home)->assertOk();
            $search = $this->get(rtrim($home, '/').'/sok?q='.urlencode($title))->assertOk();
            if ($visible) {
                $response->assertSee($title)->assertDontSee('data-testid="homepage-promotions-empty"', false);
                $search->assertViewHas('results', fn ($results) => $results->contains(
                    fn (array $result): bool => $result['title'] === $title
                        && $result['url'] === route($routePrefix.'home').'#aktuelle-tilbud',
                ));
            } else {
                $response->assertDontSee($title)
                    ->assertSee('id="aktuelle-tilbud"', false)
                    ->assertSee('data-testid="homepage-promotions-empty"', false)
                    ->assertSee('href="'.route($routePrefix.'services.index').'"', false);
                $search->assertSee('data-testid="site-search-empty"', false);
            }
        }
    }
});

test('unbounded, open-ended and active promotions keep editorial order while future and draft promotions stay hidden', function (): void {
    $this->travelTo(Carbon::parse('2026-12-10 12:00:00', 'Europe/Oslo'));
    foreach ([
        ['title_nb' => 'Ubegrenset tilbud', 'sort_order' => 20],
        ['title_nb' => 'Tilbud frem til i dag', 'sort_order' => 30, 'ends_on' => '2026-12-10'],
        ['title_nb' => 'Tilbud fra i dag', 'sort_order' => 10, 'starts_on' => '2026-12-10'],
        ['title_nb' => 'Tilbud fra i morgen', 'starts_on' => '2026-12-11'],
        ['title_nb' => 'Tilbud til i går', 'ends_on' => '2026-12-09'],
        ['title_nb' => 'Kladd med dato', 'publication_status' => ContentPageStatus::Draft, 'starts_on' => '2026-12-10'],
    ] as $fields) {
        HomepagePromotion::create(homepagePromotionPayload($fields));
    }

    $this->get('/')->assertOk()
        ->assertSeeInOrder(['Tilbud fra i dag', 'Ubegrenset tilbud', 'Tilbud frem til i dag'])
        ->assertSee('data-total="3"', false)
        ->assertDontSee('Tilbud fra i morgen')
        ->assertDontSee('Tilbud til i går')
        ->assertDontSee('Kladd med dato');
});

test('admins manage optional date bounds in both languages and cannot save malformed or reversed windows', function (string $locale, string $label, string $rangeError): void {
    $admin = User::factory()->owner()->create(['locale' => $locale]);
    $payload = homepagePromotionPayload([
        'publication_status' => ContentPageStatus::Published->value,
        'starts_on' => '2026-12-10',
        'ends_on' => '2026-12-10',
    ]);

    $this->actingAs($admin)->get('/admin/homepage-promotions/create')->assertOk()
        ->assertSee($label)
        ->assertSee('Europe/Oslo')
        ->assertSee('type="date"', false);

    $this->post('/admin/homepage-promotions', [...$payload, 'starts_on' => '2026-02-30'])
        ->assertSessionHasErrors('starts_on');
    $this->post('/admin/homepage-promotions', [...$payload, 'ends_on' => '2026-12-09'])
        ->assertSessionHasErrors(['ends_on' => $rangeError]);
    $this->post('/admin/homepage-promotions', $payload)->assertSessionHasNoErrors()->assertRedirect();

    $promotion = HomepagePromotion::query()->sole();
    $edit = '/admin/homepage-promotions/'.$promotion->id;
    $this->get('/admin/homepage-promotions')->assertOk()->assertSee('datetime="2026-12-10"', false);
    $this->get($edit.'/edit')->assertOk()
        ->assertSee('name="starts_on" value="2026-12-10"', false)
        ->assertSee('name="ends_on" value="2026-12-10"', false);

    $partial = $payload;
    unset($partial['ends_on']);
    $this->put($edit, [...$partial, 'starts_on' => '2026-12-11'])->assertSessionHasErrors('ends_on');

    $this->put($edit, [...$payload, 'starts_on' => '', 'ends_on' => ''])->assertSessionHasNoErrors()->assertRedirect();
    expect($promotion->refresh()->starts_on)->toBeNull()->and($promotion->ends_on)->toBeNull();
})->with([
    'Norwegian' => ['nb', 'Vis fra og med', 'Sluttdatoen kan ikke være før startdatoen.'],
    'Russian' => ['ru', 'Показывать с', 'Дата окончания не может быть раньше даты начала.'],
]);

function homepagePromotionMedia(User $admin, string $name, string $mime, bool $active): MediaAsset
{
    return MediaAsset::query()->create([
        'id' => (string) Str::ulid(),
        'disk' => 'public',
        'path' => 'content/'.$name,
        'original_name' => $name,
        'mime' => $mime,
        'byte_size' => 1,
        'width' => 1600,
        'height' => 900,
        'sha256' => hash('sha256', $name),
        'uploader_id' => $admin->id,
        'is_active' => $active,
    ]);
}

function homepagePromotionPayload(array $overrides = []): array
{
    return [...[
        'sort_order' => 1,
        'publication_status' => ContentPageStatus::Published,
        'title_nb' => 'Dekkhotell ved sesongskift',
        'short_body_nb' => 'Kort forklaring av tilbudet.',
        'body_nb' => 'Avklar innhold og vilkår med EasyTire.',
        'cta_label_nb' => 'Se tjenester',
        'title_ru' => 'Хранение при сезонной замене',
        'short_body_ru' => 'Краткое описание предложения.',
        'body_ru' => 'Условия согласует EasyTire.',
        'cta_label_ru' => 'Посмотреть услуги',
        'cta_url' => '/tjenester',
    ], ...$overrides];
}

function homepageReviewPayload(array $overrides = []): array
{
    return [...[
        'sort_order' => 1,
        'publication_status' => ContentPageStatus::Published->value,
        'quote_nb' => 'God oppfølging',
        'author_nb' => 'Kunde',
        'source_label_nb' => 'Les omtalen',
        'quote_ru' => 'Хорошая обратная связь',
        'author_ru' => 'Клиент',
        'source_label_ru' => 'Открыть отзыв',
        'source_url' => 'https://reviews.example.test/easytire',
    ], ...$overrides];
}
