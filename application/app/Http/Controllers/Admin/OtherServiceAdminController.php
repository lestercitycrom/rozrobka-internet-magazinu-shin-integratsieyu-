<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Content\Models\ServicePage;
use App\Modules\ServiceBooking\OtherRates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OtherServiceAdminController
{
    private function places(string $type): array
    {
        return match ($type) {
            'unlock' => ['mobile'],
            'oil' => ['both', 'workshop'],
            default => ['both', 'workshop', 'mobile'],
        };
    }

    public function edit(ServicePage $page)
    {
        abort_unless($page->supportsOtherForm(), 404);
        $fee = (int) DB::table('service_travel_fees')->where('id', 1)->firstOrFail()->amount;
        $form = $page->other_form ?? [
            'type' => 'custom', 'place' => 'both', 'price' => null, 'includes_trip' => false, 'questions' => [],
            'name_nb' => $page->title_nb, 'name_ru' => $page->title_ru,
            'intro_nb' => $page->excerpt_nb, 'intro_ru' => $page->excerpt_ru,
        ];

        return view('admin.services.other', [
            'page' => $page, 'form' => $form, 'fee' => $fee, 'places' => $this->places($form['type']),
            'version' => OtherRates::version($page->other_form, $fee),
        ]);
    }

    public function update(Request $request, ServicePage $page)
    {
        DB::transaction(function () use ($page, $request) {
            $locked = ServicePage::lockForUpdate()->findOrFail($page->id);
            abort_unless($locked->supportsOtherForm(), 404);
            $fee = DB::table('service_travel_fees')->where('id', 1)->lockForUpdate()->firstOrFail();
            $form = $locked->other_form;
            $type = $form['type'] ?? 'custom';
            $amount = ['integer', 'min:0', 'max:999999'];
            $data = $request->validate([
                'version' => ['required', 'string', Rule::in([OtherRates::version($form, (int) $fee->amount)])],
                'type' => ['sometimes', Rule::in([$type])],
                'place' => ['required', Rule::in($this->places($type))],
                'price' => ['present', 'nullable', ...$amount],
                'fee' => ['required', ...$amount],
                'includes_trip' => ['required', 'boolean'],
                'filter' => $type === 'oil' ? ['required', ...$amount] : ['missing'],
                'litre' => $type === 'oil' ? ['required', ...$amount] : ['missing'],
                'name_nb' => ['required', 'string', 'max:160'],
                'name_ru' => ['required', 'string', 'max:160'],
                'intro_nb' => ['required', 'string', 'max:2000'],
                'intro_ru' => ['required', 'string', 'max:2000'],
                'questions' => ['sometimes', 'array', 'list', 'max:10'],
                'questions.*' => ['array:nb,ru'],
                'questions.*.nb' => ['nullable', 'string', 'max:240'],
                'questions.*.ru' => ['nullable', 'string', 'max:240'],
            ], ['version.in' => __('other_admin.stale')]);

            $questions = [];
            foreach ($data['questions'] ?? [] as $i => $pair) {
                if (blank($pair['nb'] ?? null) && blank($pair['ru'] ?? null)) {
                    continue;
                }
                if (blank($pair['nb'] ?? null) || blank($pair['ru'] ?? null)) {
                    throw ValidationException::withMessages(["questions.$i" => __('other_admin.pair', ['number' => $i + 1])]);
                }
                $questions[] = $pair;
            }
            $locked->other_form = [
                'type' => $type, 'place' => $data['place'], 'price' => $data['price'] === null ? null : (int) $data['price'],
                'filter' => (int) ($data['filter'] ?? $form['filter'] ?? 0),
                'litre' => (int) ($data['litre'] ?? $form['litre'] ?? 0),
                'includes_trip' => $type === 'unlock' || (bool) $data['includes_trip'], 'questions' => $questions,
                'name_nb' => $data['name_nb'], 'name_ru' => $data['name_ru'],
                'intro_nb' => $data['intro_nb'], 'intro_ru' => $data['intro_ru'],
            ];
            $locked->save();
            DB::table('service_travel_fees')->where('id', 1)->update(['amount' => (int) $data['fee']]);
        });

        return redirect()->route('admin.other.edit', $page)->with('status', __('other_admin.saved'));
    }
}
