@extends('seopul::layout', [
    'pageTitle' => $site['site_title'] ?? 'Guest Posts',
    'metaDescription' => $site['description'] ?? '',
])

@section('content')
    <h1>{{ $site['site_title'] ?? 'Guest Posts' }}</h1>

    <form class="seopul-search" method="get" action="{{ $prefixPath }}">
        <input
            type="search"
            name="keyword"
            value="{{ $keyword }}"
            placeholder="Search articles..."
            aria-label="Search articles"
        >
        <select name="order_type" aria-label="Sort order">
            <option value="desc" @if($orderType === 'desc') selected @endif>Newest</option>
            <option value="asc" @if($orderType === 'asc') selected @endif>Oldest</option>
        </select>
        <button type="submit">Search</button>
    </form>

    @if(count($items) === 0)
        <p>No articles found.</p>
    @else
        <ul class="seopul-list">
            @foreach($items as $item)
                @php
                    $itemSlug = is_string($item['slug'] ?? null) ? ltrim($item['slug'], '/') : '';
                    $itemHref = $itemSlug !== '' ? ($prefixPath . '/' . rawurlencode($itemSlug)) : $prefixPath;
                @endphp
                <li class="seopul-card">
                    <h2><a href="{{ $itemHref }}">{{ $item['title'] ?? '' }}</a></h2>
                    @if(!empty($item['created_at']))
                        <div class="seopul-meta">{{ $item['created_at'] }}</div>
                    @endif
                    @if(!empty($item['description']))
                        <p>{{ $item['description'] }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @php
        $currentPage = (int) ($pagination['current_page'] ?? $pagination['page'] ?? $page ?? 1);
        $totalPages = (int) ($pagination['total_pages'] ?? 1);
        $queryBase = array_filter([
            'keyword' => $keyword !== '' ? $keyword : null,
            'order_type' => $orderType !== '' ? $orderType : null,
        ], static fn ($v) => $v !== null);
    @endphp

    @if($totalPages > 1)
        <nav class="seopul-pagination" aria-label="Pagination">
            @if($currentPage > 1)
                <a href="{{ $prefixPath }}?{{ http_build_query(array_merge($queryBase, ['page' => $currentPage - 1])) }}">Previous</a>
            @endif
            <span class="active">Page {{ $currentPage }} of {{ $totalPages }}</span>
            @if($currentPage < $totalPages)
                <a href="{{ $prefixPath }}?{{ http_build_query(array_merge($queryBase, ['page' => $currentPage + 1])) }}">Next</a>
            @endif
        </nav>
    @endif
@endsection
