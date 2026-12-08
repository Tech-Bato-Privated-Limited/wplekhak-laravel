@extends(config('wplekhak.blog.layout'))

@section('content')
    @include('wplekhak::partials.styles')
    @include($partial)
@endsection
