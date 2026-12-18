@php
    $lang = is_string($site['lang_code'] ?? null) && $site['lang_code'] !== '' ? $site['lang_code'] : 'en';
    $resolvedTitle = $pageTitle ?? ($site['site_title'] ?? 'Guest Posts');
    $resolvedDescription = $metaDescription ?? '';
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $resolvedTitle }}</title>
@if($resolvedDescription !== '')
    <meta name="description" content="{{ $resolvedDescription }}">
@endif
    <style>
        body { font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; line-height: 1.6; color: #1f2937; margin: 0; padding: 0; background: #ffffff; }
        .seopul-container { max-width: 860px; margin: 0 auto; padding: 2rem 1.25rem; }
        .seopul-header { border-bottom: 1px solid #e5e7eb; padding-bottom: 1rem; margin-bottom: 2rem; }
        .seopul-header a { color: #111827; text-decoration: none; font-weight: 600; }
        .seopul-list { list-style: none; padding: 0; margin: 0; display: grid; gap: 1.5rem; }
        .seopul-card { border: 1px solid #e5e7eb; border-radius: 8px; padding: 1.25rem; }
        .seopul-card h2 { margin: 0 0 0.5rem; font-size: 1.25rem; }
        .seopul-card h2 a { color: #111827; text-decoration: none; }
        .seopul-card h2 a:hover { text-decoration: underline; }
        .seopul-meta { color: #6b7280; font-size: 0.875rem; margin-bottom: 0.5rem; }
        .seopul-search { display: flex; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
        .seopul-search input, .seopul-search select, .seopul-search button { padding: 0.5rem 0.75rem; border: 1px solid #d1d5db; border-radius: 6px; font-size: 0.95rem; }
        .seopul-search button { background: #111827; color: #ffffff; cursor: pointer; border-color: #111827; }
        .seopul-article-body img { max-width: 100%; height: auto; }
        .seopul-related { margin-top: 3rem; border-top: 1px solid #e5e7eb; padding-top: 1.5rem; }
        .seopul-pagination { display: flex; gap: 0.5rem; margin-top: 2rem; align-items: center; }
        .seopul-pagination a, .seopul-pagination span { padding: 0.4rem 0.75rem; border: 1px solid #d1d5db; border-radius: 6px; text-decoration: none; color: #111827; }
        .seopul-pagination .active { background: #111827; color: #ffffff; border-color: #111827; }
    </style>
</head>
<body>
    <div class="seopul-container">
        <header class="seopul-header">
            <a href="{{ $prefixPath ?? '/gposts' }}">{{ $site['site_title'] ?? 'Guest Posts' }}</a>
        </header>
        <main>
            @yield('content')
        </main>
    </div>
</body>
</html>
