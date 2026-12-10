<?php

namespace App\Http\Controllers;

use App\Modules\Content\Models\ServicePage;
use App\Modules\ServiceBooking\OtherRates;
use App\Modules\ServiceBooking\ServiceRequestCreator;
use App\Rules\CustomerPhone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OtherServiceController extends Controller
{
    private function pages()
    {
        return ServicePage::where('publication_status', 'published')->whereNotNull('other_form');
    }

    private function prefix()
    {
        return app()->getLocale() === 'ru' ? 'storefront.preview.' : 'storefront.';
    }

    private function places(array $f)
    {
        return $f['place'] === 'both' ? ['workshop', 'mobile'] : [$f['place']];
    }

    public function show(string $slug)
    {
        $pages = $this->pages()->orderBy('sort_order')->get();
        $form = $pages->firstWhere('slug', $slug)?->other_form;
        abort_unless($form, 404);
        $fee = (int) DB::table('service_travel_fees')->where('id', 1)->value('amount');
        $places = $this->places($form);

        return view('storefront.requests.other', compact('form', 'pages', 'slug', 'places') + [
            'prefix' => $this->prefix(), 'lang' => app()->getLocale(), 'version' => OtherRates::version($form, $fee),
            'quotes' => collect($places)->mapWithKeys(fn ($p) => [$p => OtherRates::quote($form, $fee, $p)])]);
    }

    public function store(Request $request, string $slug, ServiceRequestCreator $creator)
    {
        $scope = $request->session()->get('service_request_scope') ?: Str::uuid()->toString();
        $request->session()->put('service_request_scope', $scope);
        $item = DB::transaction(function () use ($request, $slug, $creator, $scope) {
            $form = $this->pages()->where('slug', $slug)->sharedLock()->firstOrFail()->other_form;
            $fee = (int) DB::table('service_travel_fees')->where('id', 1)->sharedLock()->value('amount');
            if ($request->input('version') !== OtherRates::version($form, $fee)) {
                throw ValidationException::withMessages(['version' => __('other.changed')]);
            }
            $type = $form['type'];
            $mobile = $request->input('fulfilment') === 'mobile';
            $rules = [
                'submission_token' => 'required|uuid', 'website' => 'prohibited', 'consent' => 'accepted',
                'fulfilment' => ['required', Rule::in($this->places($form))],
                'registration_number' => 'required|string|max:32', 'name' => 'required|string|max:120',
                'phone' => ['required', 'string', 'max:40', new CustomerPhone],
                'email' => 'nullable|email|max:190', 'note' => 'nullable|string|max:1200',
                'preferred_date' => 'required|date_format:Y-m-d|after_or_equal:'.now('Europe/Oslo')->toDateString(),
                'address' => $mobile ? 'required|string|max:255' : 'exclude',
            ];
            if ($type === 'oil') {
                if ($mobile) {
                    $rules['garage'] = 'required|in:yes';
                }
                $rules['filters'] = 'sometimes|array|max:3';
                $rules['filters.*'] = 'distinct|in:air,cabin,fuel';
            }
            if ($type === 'battery') {
                $rules['detail'] = 'required|in:change,test,start';
            }
            if (in_array($type, ['diagnosis', 'lights'])) {
                $rules['detail'] = 'required|string|max:600';
            }
            foreach ($form['questions'] as $i => $q) {
                $rules["answers.$i"] = 'required|string|max:400';
            }
            $data = $request->validate($rules, ['garage.*' => __('other.garage_only')], [
                'preferred_date' => __('booking.date'), 'registration_number' => __('other.plate'), 'detail' => __('other.detail_'.$type),
                'phone' => __('booking.phone'), 'address' => __('booking.address'), 'name' => __('booking.name'), 'consent' => __('booking.consent')]);
            $quote = OtherRates::quote($form, $fee, $data['fulfilment']);
            $nb = fn ($key) => __('other.'.$key, [], 'nb');
            $lines = [$form['name_nb']];
            if (isset($data['detail'])) {
                $lines[] = $type === 'battery' ? $nb($data['detail']) : $data['detail'];
            }
            if (isset($data['garage'])) {
                $lines[] = $nb('garage').' Ja';
            }
            foreach ($data['filters'] ?? [] as $filter) {
                $lines[] = $nb($filter);
            }
            foreach ($form['questions'] as $i => $q) {
                $lines[] = $q['nb'].': '.$data['answers'][$i];
            }
            foreach ($quote['lines'] as $k => $amount) {
                $lines[] = $nb($k).": $amount kr";
            }
            $lines[] = $quote['total'] === null ? $nb('manual') : $nb('total').': '.$quote['total'].' kr';
            $lines[] = $data['note'] ?? '';
            $data['note'] = implode("\n", $lines);
            $data['_other_quote'] = $quote + ['type' => $type, 'place' => $data['fulfilment']];

            return $creator->createPublic($data, $slug, hash('sha256', $scope), app()->getLocale());
        }, 3);

        return redirect()->route($this->prefix().'requests.thanks',$item->reference);
    }
}
