# Seasonal booking

Run migrations before deploying the form. From application/, run
`php artisan db:seed --class=SeasonalExtrasSeeder` to add missing optional
tariffs. Existing prices are untouched. Wipers and hub cleaning start at
700 and 350 NOK. Enter and publish actual four- and six-wheel hotel rates in
the price admin before quoting them. Mixed large-vehicle groups require manual pricing.

Only on staging, `php artisan db:seed --class=StagingSeasonalScheduleSeeder`
adds sample Monday–Friday hours to an entirely empty calendar. Never copy these
hours to production without owner approval. Edit hours and closures in
/admin/booking-calendar. Workshop intervals need 20-minute slots and capacity
one. Mobile intervals are requested arrival windows, not reservations; a pending
enquiry does not block the entire window. Blackouts suppress overlapping windows.
If a location has no schedule rows at all, customers can request a period
without a reservation. To close it, deactivate rows rather than deleting all of them.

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
