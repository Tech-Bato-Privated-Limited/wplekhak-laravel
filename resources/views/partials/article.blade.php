<article class="wplekhak">
    <h1>{{ $post->title }}</h1>
    <p class="meta">{{ optional($post->published_at)->toFormattedDateString() }}@if ($post->category) · {{ $post->category }}@endif</p>
    @if ($post->featured_image)
        <img class="cover" src="{{ \Illuminate\Support\Str::startsWith($post->featured_image, ['http://', 'https://']) ? $post->featured_image : \Illuminate\Support\Facades\Storage::disk(config('wplekhak.image.disk', 'public'))->url($post->featured_image) }}" alt="">
    @endif
    {{-- Sent by WPLekhak, cleaned there (safe tags only). --}}
    {!! $post->content !!}
</article>
