<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>ShipLabel</title>
        <link rel="icon" type="image/svg+xml" href="{{ asset('shiplabel.svg') }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @fonts
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
