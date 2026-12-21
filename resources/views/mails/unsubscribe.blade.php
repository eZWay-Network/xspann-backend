<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="referrer" content="no-referrer"><title>Email preferences</title></head>
<body style="font:1rem system-ui;max-width:32rem;margin:12vh auto;padding:1rem">
<h1>Promotional email</h1>
@if($done)
<p>You have unsubscribed from promotional email.</p>
@else
<p>Stop receiving promotional emails from {{ config('app.name') }}.</p>
<form method="post">@csrf <button type="submit">Unsubscribe</button></form>
@endif
</body></html>
