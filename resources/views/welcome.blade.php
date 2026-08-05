<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Sacredion') }}</title>
</head>
<body>
    <script>window.location.href = "{{ route('login') }}";</script>
    <p><a href="{{ route('login') }}">Go to login</a></p>
</body>
</html>
