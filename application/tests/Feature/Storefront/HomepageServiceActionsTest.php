<?php

use App\Modules\Content\Models\HomepageServiceCard;
use Database\Seeders\ContentPageSeeder;
use Database\Seeders\CustomerHomepageCollectionsSeeder;
use Database\Seeders\SeoServicePageSeeder;
use Database\Seeders\ServicePageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('public');
    $this->seed([ContentPageSeeder::class, ServicePageSeeder::class, SeoServicePageSeeder::class, CustomerHomepageCollectionsSeeder::class]);
    config()->set('storefront.ru_preview_enabled', true);
});

function homepageServiceActionXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);

    return new DOMXPath($document);
}

test('the at home service menu opens its description in desktop and mobile navigation', function (string $prefix, string $label): void {
    $page = homepageServiceActionXPath($this->get($prefix.'/')->assertOk()->getContent());
    foreach (['desktop-navigation', 'mobile-navigation'] as $navigation) {
        $selector = "//*[@data-testid='{$navigation}']//a[normalize-space(.)='{$label}']";
        expect($page->evaluate("count({$selector})"))->toBe(1.0)
            ->and($page->evaluate("string({$selector}/@href)"))->toBe(url($prefix.'/dekkskift-tromso'));
    }
    $this->get($prefix.'/dekkskift-tromso')->assertOk();
})->with([
    'NB' => ['', 'Dekkskift hjemme hos deg'],
    'RU' => ['/ru', 'Замена колёс у вас'],
]);

test('each card has its own information and booking path or a genuine contact fallback', function (string $prefix, string $bookNow): void {
    $page = homepageServiceActionXPath($this->get($prefix.'/')->assertOk()->getContent());
    $tireChangeForm = '/tjenester/mobilt-dekkskift/foresporsel';
    $phone = 'tel:'.config('storefront.phone_href');
    $cards = [
        'wheels-mobile-change' => ['/dekkskift-tromso', $tireChangeForm.'?fulfilment=mobile'],
        'wheels-workshop-change' => ['/tjenester/dekkverksted', $tireChangeForm.'?fulfilment=workshop'],
        'wheels-hotel' => ['/dekkhotell-tromso', '/tjenester/dekkhotell/foresporsel'],
        'wheels-tesla-ev' => ['/dekkskift-tesla-elbil-tromso', '/tjenester/tesla-og-elbil/foresporsel'],
        'wheels-motorhome-van' => ['/tjenester/bobil-og-varebil', '/tjenester/bobil-og-varebil/foresporsel'],
        'wheels-products' => ['/dekk-og-felger', null],
        'additional-oil-change' => ['/oljeskift-tromso', '/tjenester/oljeskift/foresporsel'],
        'additional-interior-cleaning' => ['/easybps#interior', '/easybps?book=interior'],
        'additional-polishing-paint' => ['/easybps#polishing', '/easybps?book=polishing'],
        'additional-lockout' => ['/tjenester#service-lockout', $phone],
        'additional-lights-wipers' => ['/bytte-lyspaerer-viskerblad-tromso', '/tjenester/lyspaerer-viskerblad/foresporsel'],
        'additional-battery' => ['/bilbatteri-tromso', '/tjenester/bilbatteri/foresporsel'],
    ];

    foreach ($cards as $key => [$information, $booking]) {
        $selector = "//*[@data-card-key='issue-46-{$key}']";
        $informationAnchor = $selector."//a[@data-testid='homepage-service-information']";
        expect($page->evaluate("string({$informationAnchor}/@href)"), $key)->toBeIn([$prefix.$information, url($prefix.$information)]);

        $bookingAnchor = $selector."//a[@data-testid='homepage-service-booking']";
        if ($booking === null) {
            expect($page->evaluate("count({$bookingAnchor})"), $key)->toBe(0.0);

            continue;
        }

        expect($page->evaluate("string({$bookingAnchor}/@href)"), $key)->toBe($booking === $phone ? $phone : url($prefix.$booking));
        if ($booking !== $phone) {
            expect($page->evaluate("normalize-space({$bookingAnchor})"), $key)->toBe($bookNow);
            $form = $this->get($prefix.$booking)->assertOk();
            if (str_contains($booking, 'fulfilment=')) {
                $fulfilment = str_ends_with($booking, 'mobile') ? 'mobile' : 'workshop';
                $form->assertSee('value="'.$fulfilment.'" required checked', false);
            }
        }
    }
})->with([
    'NB' => ['', 'Bestill nå'],
    'RU' => ['/ru', 'Записаться сейчас'],
]);

test('operator-edited card details links and labels are preserved independently of booking', function (): void {
    HomepageServiceCard::query()->where('content_key', 'issue-46-wheels-workshop-change')->firstOrFail()->update([
        'cta_url' => 'https://example.test/workshop-details',
        'cta_label_nb' => 'Mer om verkstedet',
    ]);
    $page = homepageServiceActionXPath($this->get('/')->assertOk()->getContent());
    $card = "//*[@data-card-key='issue-46-wheels-workshop-change']";
    $information = $card."//a[@data-testid='homepage-service-information']";
    $booking = $card."//a[@data-testid='homepage-service-booking']";

    expect($page->evaluate("normalize-space({$information})"))->toBe('Mer om verkstedet')
        ->and($page->evaluate("string({$information}/@href)"))->toBe('https://example.test/workshop-details')
        ->and($page->evaluate("string({$information}/@rel)"))->toBe('noopener')
        ->and($page->evaluate("string({$booking}/@href)"))->toBe(url('/tjenester/mobilt-dekkskift/foresporsel?fulfilment=workshop'));
});
