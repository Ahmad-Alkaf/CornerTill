@component('mail::message')
# SERVER UPDATE

Businesses: **{{ $businesses }}**<br>
Users: **{{ $users }}**<br>
Products: **{{ $products }}**<br>
Bills: **{{ $bills }}**<br>
@isset($newBusinesses)
New businesses in the last 7 days: **{{ $newBusinesses }}**<br>
@endisset
@isset($activeBusinesses)
Businesses with a bill in the last 7 days: **{{ $activeBusinesses }}**<br>
@endisset

Yours,<br>
CornerTill
@endcomponent
