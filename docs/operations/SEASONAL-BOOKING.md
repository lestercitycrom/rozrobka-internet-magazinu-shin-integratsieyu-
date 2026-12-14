# Seasonal booking

Run migrations before deploying the form. The confirmed-rates migration updates
matching pilot rows already present; it does not overwrite operator-edited rates,
restore deleted entries, or reprice bookings. For a populated environment that
has never seeded these services, review missing entries with operations and run
`php artisan db:seed --class=SeasonalExtrasSeeder`,
`php artisan db:seed --class=WheelLabourPriceSeeder`, and
`php artisan db:seed --class=OtherServiceFormSeeder` as applicable. Do not reseed
deliberately removed entries. A fresh `DatabaseSeeder` includes these defaults.

Seasonal hotel rates for a motorhome or large van are 900 NOK for four wheels and
1,350 NOK for six, separate from seasonal wheel-change prices. Wipers and hub
cleaning start at 700 and 350 NOK respectively. Mixed large-vehicle groups require
manual pricing. The stand-alone lights, headlights and wipers form is separate
from the seasonal wiper add-on. Lockout is mobile only and the default 2,500 NOK
already includes the call-out.

For balancing without mounting, the published four-wheel tariff includes a
single 200 NOK fee, whether the wheels are fitted or loose. One to three wheels
use `200 NOK + count × (four-wheel tariff − 200 NOK) / 4`, rounded once to the
nearest øre. This uses the latest four-wheel totals and reproduces the approved
R16 example: 310/420/530/640 NOK. R17 uses 125 NOK labour per wheel, yielding
325/450/575/700 NOK. Do not add the fee to mounting (which already includes
balancing) or puncture repair. For R21 mounting with customer-supplied tyres,
one costs 534 NOK, two or three are multiples of that price, and the published
four-wheel bundle stays at 2,135 NOK.

Only on staging, `php artisan db:seed --class=StagingSeasonalScheduleSeeder`
adds sample Monday–Friday hours to an entirely empty calendar. Never copy these
hours to production without owner approval. Edit hours and closures in
/admin/booking-calendar. Workshop intervals need 20-minute slots and capacity
one. Mobile intervals are requested arrival windows, not reservations; a pending
enquiry does not block the entire window. Blackouts suppress overlapping windows.
If a location has no schedule rows at all, customers can request a period
without a reservation. To close it, deactivate rows rather than deleting all of them.

Public seasonal bookings are closed on Sundays (Europe/Oslo) for both mobile
and workshop service, even with fallback windows or an active Sunday interval.
The picker, availability response and final reservation validation enforce this.
This does not cancel existing bookings or change the general admin calendar.

The seasonal mobile form takes an address, not a separate district. District
data on earlier requests and the admin field remain intact. Public storage
choices are yes/no; choosing yes and marking an already stored set means renewal.
LAST remains supported for older submissions and internal operations, not offered
as a third storefront choice. The wheel-size checkbox is per vehicle; without
it the passenger car gets an estimated range, not a preselected diameter.

Calendar owners can set evening percentage, group and early discounts and
optionally extend early booking to workshop visits. The published homepage
promotion with content key issue-46-offer-early-booking controls early booking.
An end date is mandatory; both dates are inclusive in Europe/Oslo at order time.
An absent, unpublished or expired campaign gives no discount. The original seeded
teaser derives its deadline from the end date. Review custom campaign wording,
amounts and terms whenever changing rules. Only the larger discount per car
applies, capped at the change price. Evening starts at 17:00 and is calculated
on the undiscounted mobile change only. Storage, wipers and hub cleaning are
never surcharged. LAST means return a stored set without a new storage charge.

Public seasonal submissions must include the signed `seasonal_version` from
the rendered form. A changed published tariff, pricing rule or campaign expiry
requires a fresh review and consent. A rejected attempt reserves no time and
creates no notification. A retry of an already accepted submission token still
returns the original booking in the same customer session.

Before enabling customer traffic, verify workshop address, cancellation terms,
hours, campaign wording and manual SMS confirmation arrangements with operations.
The seasonal form does not itself send confirmation SMS or charge cancellation fees.
