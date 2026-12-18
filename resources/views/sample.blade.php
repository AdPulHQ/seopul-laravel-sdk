@extends('seopul::layout', [
    'pageTitle' => $content['title'] ?? 'Welcome to Your Guest Post Platform',
    'metaDescription' => $content['description'] ?? ($site['description'] ?? ''),
])

@section('content')
    <article>
        <h1>{{ $content['title'] ?? 'Welcome to Your Guest Post Platform' }}</h1>

        @if(is_string($content['body'] ?? null) && $content['body'] !== '')
            <div class="seopul-article-body">{!! $content['body'] !!}</div>
        @else
            <div class="seopul-article-body">
                <p>Connection verified. Your SEOPul Auto Guest Post Laravel plugin is active and ready to serve published articles.</p>
                @if(!empty($site['domain_url']))
                    <p>Connected domain: <strong>{{ $site['domain_url'] }}</strong></p>
                @endif
            </div>
        @endif
    </article>
@endsection
