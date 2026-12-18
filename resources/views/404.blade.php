@extends('seopul::layout', [
    'pageTitle' => '404 - Guest Post Not Found',
    'metaDescription' => '',
])

@section('content')
    <section>
        <h1>404 - Guest Post Not Found</h1>
        <p>The requested guest post could not be found.</p>
        <p><a href="{{ $prefixPath ?? '/gposts' }}">Return to Guest Posts</a></p>
    </section>
@endsection
