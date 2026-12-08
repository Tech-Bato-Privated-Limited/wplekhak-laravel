@if (config('wplekhak.blog.layout'))
    @include('wplekhak::embedded', ['partial' => 'wplekhak::partials.article'])
@else
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $post->meta_title ?: $post->title }} · {{ config('app.name') }}</title>
    <meta name="description" content="{{ $post->meta_description ?: $post->excerpt }}">
    @include('wplekhak::partials.styles')
</head>
<body>
    @include('wplekhak::partials.article')
</body>
</html>
@endif
