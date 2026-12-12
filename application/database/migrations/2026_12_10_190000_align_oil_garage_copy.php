<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const COPY = [
        'Oljeskift hjemme – når forholdene er egnet' => 'Oljeskift hjemme i egen garasje',
        'Vi kan utføre oljeskift hjemme hos deg dersom bilen står på et fast, plant og rent underlag med god tilgang rundt bilen. Området må være fritt for snø, is, søle og større mengder vann.' => 'For oljeskift hjemme hos deg må du ha en egen, egnet garasje. Bilen må stå på et fast, plant og rent underlag med god plass rundt.',
        'Ved regn, snø eller sterk vind anbefaler vi at arbeidet utføres i en garasje eller under et egnet tak. Dersom forholdene ikke er forsvarlige, avtaler vi en ny tid eller utfører oljeskiftet på vårt verksted.' => 'Har du ikke en egnet garasje, kan du bestille oljeskift på verkstedet i Tromsø.',
        'Ja, dersom bilen står på et egnet, plant og rent underlag og forholdene gjør det mulig å utføre arbeidet trygt.' => 'Ja, hvis du har en egen, egnet garasje. Ellers hjelper vi deg på verkstedet.',
        'Автомобиль должен стоять на твёрдой, ровной и чистой поверхности. При небезопасных погодных условиях мы предложим мастерскую или другое время.' => 'Для замены масла на выезде нужен собственный подходящий гараж с ровным чистым полом и доступом к автомобилю. Если гаража нет, выберите мастерскую в Тромсё.',
        'Bilen må stå på fast, plant og rent underlag med god tilgang. Ved regn, snø eller sterk vind anbefaler vi garasje, egnet tak eller verkstedet. Dersom forholdene ikke er forsvarlige, avtaler vi en annen løsning.' => 'Du må ha en egen, egnet garasje. Uten garasje kan du bestille oljeskift på verkstedet.',
    ];

    public function up(): void
    {
        $this->replace(self::COPY);
    }

    public function down(): void
    {
        $this->replace(array_flip(self::COPY));
    }

    private function replace(array $copy): void
    {
        DB::transaction(function () use ($copy) {
            $query = DB::table('service_pages')->where('slug', 'oljeskift');
            $page = $query->lockForUpdate()->first();
            if (! $page) {
                return;
            }
            $changes = [];
            foreach (['body_nb', 'body_ru'] as $field) {
                if (is_string($page->$field) && ($updated = strtr($page->$field, $copy)) !== $page->$field) {
                    $changes[$field] = $updated;
                }
            }
            if ($changes) {
                $query->update($changes + ['updated_at' => now()]);
            }
        });
    }
};
