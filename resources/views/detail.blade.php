@extends('seopul::layout', [
    'pageTitle' => $content['title'] ?? ($site['site_title'] ?? 'Guest Post'),
    'metaDescription' => $content['description'] ?? '',
])

@section('content')
    <article>
        <h1>{{ $content['title'] ?? '' }}</h1>

        @if(!empty($content['created_at']))
            <div class="seopul-meta">{{ $content['created_at'] }}</div>
        @endif

        @if(!empty($content['image_url']) && is_string($content['image_url']))
            <p><img src="{{ $content['image_url'] }}" alt="{{ $content['title'] ?? '' }}" style="max-width:100%;height:auto;"></p>
        @endif

        <div class="seopul-article-body">{!! $content['body'] ?? '' !!}</div>
    </article>

    @if(!empty($related) && is_array($related))
        <section class="seopul-related">
            <h2>Related Articles</h2>
            <ul class="seopul-list">
                @foreach($related as $item)
                    @php
                        $itemSlug = is_string($item['slug'] ?? null) ? ltrim($item['slug'], '/') : '';
                        $itemHref = $itemSlug !== '' ? ($prefixPath . '/' . rawurlencode($itemSlug)) : $prefixPath;
                    @endphp
                    <li class="seopul-card">
                        <h3><a href="{{ $itemHref }}">{{ $item['title'] ?? '' }}</a></h3>
                        @if(!empty($item['description']))
                            <p>{{ $item['description'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
