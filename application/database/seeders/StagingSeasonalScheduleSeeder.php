<?php

namespace Database\Seeders;

use App\Modules\ServiceBooking\Models\BookingScheduleInterval;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

final class StagingSeasonalScheduleSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['staging', 'testing'])) {
            throw new LogicException('Example seasonal hours are for staging and isolated tests only.');
        }
        DB::transaction(function (): void {
            // Never fill gaps in an operator-managed schedule, even an inactive one.
            if (BookingScheduleInterval::query()->lockForUpdate()->first()) {
                return;
            }
            foreach (range(1, 5) as $weekday) {
                foreach ([
                    ['workshop', '08:00', '12:00', 20],
                    ['workshop', '13:00', '17:00', 20],
                    ['mobile', '08:00', '12:00', 240],
                    ['mobile', '12:00', '17:00', 300],
                    ['mobile', '17:00', '20:00', 180],
                ] as [$location,$start,$end,$minutes]) {
                    BookingScheduleInterval::create([
                        'weekday' => $weekday, 'location' => $location, 'start_time' => $start, 'end_time' => $end,
                        'slot_minutes' => $minutes, 'capacity' => 1, 'is_active' => true,
                    ]);
                }
            }
        });
    }
}
