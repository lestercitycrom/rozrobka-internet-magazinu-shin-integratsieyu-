<?php

use App\Modules\Content\AboutPageEditorial;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_BODY_NB = <<<'MD'
EasyTire er den spesialiserte bil- og dekkavdelingen i **EasyTask AS**, org.nr. **934 860 187**.

Vi hjelper privatpersoner og bedrifter med dekkskift, dekkhotell, dekk og felger og praktiske biltjenester i Tromsø. Dekkskift kan utføres hjemme hos deg, på jobb eller på verkstedet når forholdene gjør det mulig.

Målet vårt er enkelt: kort vei fra spørsmål til et tydelig svar, ordentlig arbeid og en pris som er avklart før avtalen inngås.

## Lokalt team og ekte verksted

EasyTire drives av mennesker du kan ringe og møte. Vi bruker egne bilder fra arbeidshverdagen og viser bare tjenester som faktisk kan følges opp av teamet.

## For privatkunder og bedrifter

Vi tilbyr enkeltbestillinger for privatkunder og tilpassede opplegg for bedrifter med flere biler. EasyTire samarbeider blant annet med Avis og følger opp en bilpark på mer enn 300 biler.
MD;

    private const LEGACY_BODY_RU = <<<'MD'
EasyTire — специализированное направление автомобильного и шинного сервиса компании **EasyTask AS**, org.nr. **934 860 187**.

Мы помогаем частным клиентам и компаниям с сезонной заменой колёс, хранением, покупкой шин и дисков и практическими автомобильными услугами в Тромсё. Работы выполняются в мастерской или с выездом, когда условия и характер задачи это позволяют.

Наша цель проста: быстро ответить на вопрос, качественно выполнить работу и согласовать стоимость до подтверждения заказа.

## Локальная команда и настоящая мастерская

В EasyTire работают люди, которым можно позвонить и которых можно встретить лично. На сайте используются реальные фотографии нашей работы.

## Для частных клиентов и компаний

Мы принимаем разовые заказы и разрабатываем решения для корпоративных автопарков. Среди партнёров EasyTire — Avis, для которой команда обслуживает парк более чем из 300 автомобилей.
MD;

    public function up(): void
    {
        if (! Schema::hasColumn('storefront_settings', 'store_hero_media_asset_id')) {
            Schema::table('storefront_settings', function (Blueprint $table): void {
                $table->foreignUlid('store_hero_media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            });
        }

        DB::transaction(function (): void {
            $page = DB::table('content_pages')->where('slug', 'om-oss')->lockForUpdate()->first();
            if ($page === null) {
                return;
            }

            $values = [];
            $knownCopy = [
                'nb' => [
                    [self::LEGACY_BODY_NB, ...array_map(fn (string $text): string => str_replace(
                        'Dekkskift kan utføres hjemme hos deg, på jobb eller på verkstedet når forholdene gjør det mulig.',
                        $text,
                        self::LEGACY_BODY_NB,
                    ), [
                        'Arbeidet kan utføres hjemme hos deg, på jobb eller på verkstedet når forholdene gjør det mulig.',
                        'Arbeidet kan utføres ved verkstedet eller som mobil tjeneste når forholdene og oppdraget gjør det mulig.',
                    ])],
                    AboutPageEditorial::BODY_NB,
                    [
                        'Et lokalt bil- og dekkteam i Tromsø med dekkskift hjemme hos deg og eget verksted.',
                        'Et lokalt bil- og dekkteam i Tromsø med både mobil service og eget verksted.',
                    ],
                ],
                'ru' => [
                    [self::LEGACY_BODY_RU],
                    AboutPageEditorial::BODY_RU,
                    ['Локальная команда автомобильного и шинного сервиса в Тромсё: мобильное обслуживание и собственная мастерская.'],
                ],
            ];

            // Match the complete previous copy, not a phrase that an editor may have kept.
            foreach ($knownCopy as $locale => [$previousBodies, $newBody, $previousExcerpts]) {
                $body = str_replace("\r\n", "\n", (string) $page->{'body_'.$locale});
                if (in_array($body, $previousBodies, true)) {
                    $values['body_'.$locale] = $newBody;
                    if (in_array($page->{'excerpt_'.$locale}, $previousExcerpts, true)) {
                        $values['excerpt_'.$locale] = null;
                    }
                }
            }

            if ($values !== []) {
                DB::table('content_pages')->where('id', $page->id)->update([...$values, 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('storefront_settings', 'store_hero_media_asset_id')) {
            Schema::table('storefront_settings', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('store_hero_media_asset_id');
            });
        }

        // Never undo editorial content an administrator may now have changed.
    }
};
