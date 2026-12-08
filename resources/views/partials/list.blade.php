<div class="wplekhak">
    <h1>{{ __('Blog') }}</h1>
    @forelse ($posts as $post)
        <a class="card" href="{{ route('wplekhak.blog.show', $post->slug) }}">
            <h2>{{ $post->title }}</h2>
            @if ($post->excerpt)<p>{{ $post->excerpt }}</p>@endif
        </a>
    @empty
        <p>{{ __('No articles yet.') }}</p>
    @endforelse
    {{ $posts->links() }}
</div>
