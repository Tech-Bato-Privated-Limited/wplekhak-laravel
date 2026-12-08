@if (config('wplekhak.blog.layout'))
    @include('wplekhak::embedded', ['partial' => 'wplekhak::partials.list'])
@else
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Blog') }} · {{ config('app.name') }}</title>
    @include('wplekhak::partials.styles')
</head>
<body>
    @include('wplekhak::partials.list')
</body>
</html>
@endif
