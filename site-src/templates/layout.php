<?php

declare(strict_types=1);

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name, string $class = 'icon'): string
{
    $paths = [
        'search' => '<circle cx="7.5" cy="7.5" r="4.75"/><path d="M11.2 11.2 14.5 14.5"/>',
        'sun' => '<circle cx="8" cy="8" r="3"/><path d="M8 1.5v1.2M8 13.3v1.2M1.5 8h1.2M13.3 8h1.2M3.4 3.4l.9.9M11.7 11.7l.9.9M12.6 3.4l-.9.9M4.3 11.7l-.9.9"/>',
        'moon' => '<path d="M13.2 9.6A5.6 5.6 0 0 1 6.4 2.8a5.8 5.8 0 1 0 6.8 6.8Z"/>',
        'github' => '<path d="M8 1.2a6.8 6.8 0 0 0-2.15 13.25c.34.06.46-.15.46-.33v-1.28c-1.9.41-2.3-.8-2.3-.8-.31-.79-.76-1-.76-1-.62-.42.05-.41.05-.41.68.05 1.04.7 1.04.7.61 1.04 1.6.74 1.99.57.06-.44.24-.74.43-.91-1.51-.17-3.1-.76-3.1-3.37 0-.75.27-1.36.7-1.84-.07-.17-.3-.87.07-1.81 0 0 .57-.18 1.87.7a6.5 6.5 0 0 1 3.4 0c1.3-.88 1.87-.7 1.87-.7.37.94.14 1.64.07 1.81.44.48.7 1.09.7 1.84 0 2.62-1.59 3.2-3.1 3.37.24.21.46.63.46 1.27v1.88c0 .18.12.39.46.33A6.8 6.8 0 0 0 8 1.2Z"/>',
        'menu' => '<path d="M2 4.5h12M2 8h12M2 11.5h12"/>',
        'close' => '<path d="m3.5 3.5 9 9M12.5 3.5l-9 9"/>',
        'arrow' => '<path d="M3 8h9.5M9 4.5 12.5 8 9 11.5"/>',
        'chevron' => '<path d="m6 3.5 4.5 4.5L6 12.5"/>',
        'copy' => '<rect x="5.5" y="5.5" width="7" height="8" rx="1"/><path d="M3.5 10.5v-7a1 1 0 0 1 1-1h6"/>',
        'check' => '<path d="m3.5 8.5 3 3 6-7"/>',
        'bolt' => '<path d="M9 1.5 3.5 9H8l-1 5.5L12.5 7H8l1-5.5Z"/>',
    ];

    $body = $paths[$name] ?? '';

    return '<svg class="'.$class.'" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        .$body.'</svg>';
}

function mark(): string
{
    return <<<'SVG'
<svg class="brand-mark" viewBox="0 0 32 32" aria-hidden="true">
    <rect x="1" y="1" width="30" height="30" rx="7" fill="#ff2d20"/>
    <text x="16" y="20.6" text-anchor="middle" font-family="ui-monospace, SFMono-Regular, Menlo, Consolas, monospace" font-size="12.5" font-weight="700" letter-spacing="-0.5" fill="#fff">BF</text>
</svg>
SVG;
}

/**
 * @param array{groups: array<string, list<string>>, pages: array<string, array<string, string>>} $manifest
 */
function docs_link(array $manifest, string $slug, bool $isDocs, string $root): string
{
    return $isDocs ? $slug.'.html' : $root.'docs/'.$slug.'.html';
}

/**
 * @param array{groups: array<string, list<string>>, pages: array<string, array<string, string>>} $manifest
 */
function docs_nav(array $manifest, bool $isDocs, string $current): string
{
    $html = '<a class="docs-nav-home'.($current === 'index' ? ' active' : '').'" href="index.html">Documentation</a>';

    foreach ($manifest['groups'] as $group => $slugs) {
        $html .= '<p class="docs-nav-label">'.e($group).'</p><ul class="docs-nav-list">';

        foreach ($slugs as $slug) {
            $title = $manifest['pages'][$slug]['title'] ?? $slug;
            $active = $current === $slug ? ' class="active" aria-current="page"' : '';
            $html .= '<li><a'.$active.' href="'.$slug.'.html">'.e($title).'</a></li>';
        }

        $html .= '</ul>';
    }

    return $html;
}

/**
 * @param array{name: string, version: string, github: string} $manifest
 */
function site_header(array $manifest, string $root, bool $isDocs, string $current = ''): string
{
    $docsHref = $isDocs ? 'index.html' : $root.'docs/index.html';
    $frameworkHref = $isDocs ? $root.'index.html#framework' : '#framework';
    $performanceHref = $isDocs ? $root.'index.html#performance' : '#performance';
    $faqHref = $isDocs ? $root.'index.html#faq' : '#faq';
    $docsActive = $isDocs || $current !== '' ? ' class="active"' : '';

    $search = $isDocs
        ? '<button type="button" class="search-button" data-search-open aria-label="Search documentation">'.icon('search')
            .'<span class="search-label">Search</span><kbd>⌘K</kbd></button>'
        : '';

    $mark = mark();
    $sun = icon('sun');
    $moon = icon('moon');
    $github = icon('github');
    $menuIcon = icon('menu');
    $closeIcon = icon('close');

    return <<<HTML
<header class="site-header">
    <div class="header-inner">
        <a class="brand" href="{$root}index.html" aria-label="Laravel Brainfuck home">
            {$mark}
            <span class="brand-name">Laravel <strong>Brainfuck</strong></span>
        </a>
        <nav class="main-nav" id="main-nav" aria-label="Main">
            <a href="{$frameworkHref}">Framework</a>
            <a{$docsActive} href="{$docsHref}">Docs</a>
            <a href="{$performanceHref}">Performance</a>
            <a href="{$faqHref}">FAQ</a>
        </nav>
        <div class="header-actions">
            {$search}
            <button type="button" class="icon-button" data-theme-toggle aria-label="Toggle color theme">
                <span class="theme-light">{$sun}</span>
                <span class="theme-dark">{$moon}</span>
            </button>
            <a class="icon-button github-link" href="{$manifest['github']}" aria-label="GitHub repository" rel="noopener">{$github}</a>
            <span class="version-pill">v{$manifest['version']}</span>
            <button type="button" class="icon-button mobile-menu" data-nav-toggle aria-label="Open navigation" aria-expanded="false">
                <span class="menu-open">{$menuIcon}</span>
                <span class="menu-close">{$closeIcon}</span>
            </button>
        </div>
    </div>
</header>
HTML;
}

/**
 * @param array{groups: array<string, list<string>>, pages: array<string, array<string, string>>, github: string, version: string} $manifest
 */
function site_footer(array $manifest, string $root, bool $isDocs = false): string
{
    $docs = static fn (string $slug): string => ($isDocs ? '' : 'docs/').$slug.'.html';
    $mark = mark();

    return <<<HTML
<footer class="site-footer">
    <div class="footer-inner">
        <div class="footer-brand">
            <a class="brand" href="{$root}index.html">{$mark}<span class="brand-name">Laravel <strong>Brainfuck</strong></span></a>
            <p>The full-stack Brainfuck framework.<br>Batteries included. Sanity optional.</p>
            <p class="footer-meta">v{$manifest['version']} · MIT · Not affiliated with Laravel. Obviously.</p>
        </div>
        <div class="footer-col">
            <p class="footer-label">Framework</p>
            <a href="{$docs('routing')}">Routing</a>
            <a href="{$docs('views')}">Views</a>
            <a href="{$docs('database')}">Database</a>
            <a href="{$docs('auth')}">Authentication</a>
        </div>
        <div class="footer-col">
            <p class="footer-label">Beyond the request</p>
            <a href="{$docs('queues')}">Queues &amp; scheduling</a>
            <a href="{$docs('workflows')}">Workflows</a>
            <a href="{$docs('broadcasting')}">Broadcasting</a>
            <a href="{$docs('testing')}">Testing</a>
        </div>
        <div class="footer-col">
            <p class="footer-label">Project</p>
            <a href="{$docs('installation')}">Installation</a>
            <a href="{$manifest['github']}" rel="noopener">GitHub</a>
            <a href="{$root}index.html#faq">FAQ</a>
        </div>
    </div>
    <div class="footer-bottom">
        <p>Every byte is a decision.</p>
        <p>Built with PHP and eight instructions.</p>
    </div>
</footer>
HTML;
}

function site_base(): string
{
    $url = getenv('SITE_URL');

    return rtrim($url !== false && $url !== '' ? $url : 'https://augusto-dmh.github.io/laravel-brainfuck', '/');
}

/**
 * $path is the page's address below the site root ('' for the landing page);
 * null marks a page that search engines should not index.
 */
function document_head(string $title, string $description, string $root, string $bodyClass, ?string $path = null): string
{
    $fullTitle = $title === '' ? 'Laravel Brainfuck: the full-stack Brainfuck framework' : e($title).' | Laravel Brainfuck';
    $safeDescription = e($description);
    $base = site_base();
    $image = $base.'/assets/og.png';
    $seo = '';

    if ($path === null) {
        $seo = '<meta name="robots" content="noindex">';
    } else {
        $url = e($base.'/'.$path);
        $seo = <<<HTML
<link rel="canonical" href="{$url}">
    <meta property="og:url" content="{$url}">
HTML;
    }

    $schema = '';

    if ($path === '') {
        $json = json_encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebSite',
                    'name' => 'Laravel Brainfuck',
                    'url' => $base.'/',
                ],
                [
                    '@type' => 'SoftwareSourceCode',
                    'name' => 'Laravel Brainfuck',
                    'alternateName' => ['Laravel BF', 'laravel-brainfuck'],
                    'description' => $description,
                    'url' => $base.'/',
                    'codeRepository' => 'https://github.com/augusto-dmh/laravel-brainfuck',
                    'programmingLanguage' => ['Brainfuck', 'PHP'],
                    'runtimePlatform' => 'PHP 8.2+',
                    'license' => 'https://opensource.org/licenses/MIT',
                    'version' => '1.0.0',
                    'author' => [
                        '@type' => 'Person',
                        'name' => 'augusto-dmh',
                        'url' => 'https://github.com/augusto-dmh',
                    ],
                ],
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        $schema = '<script type="application/ld+json">'.$json.'</script>';
    }

    return <<<HTML
<!doctype html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$fullTitle}</title>
    <meta name="description" content="{$safeDescription}">
    {$seo}
    <meta name="color-scheme" content="dark light">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Laravel Brainfuck">
    <meta property="og:title" content="{$fullTitle}">
    <meta property="og:description" content="{$safeDescription}">
    <meta property="og:image" content="{$image}">
    <meta property="og:image:width" content="1280">
    <meta property="og:image:height" content="640">
    <meta property="og:image:alt" content="Laravel Brainfuck: the full-stack Brainfuck framework">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{$image}">
    {$schema}
    <link rel="icon" href="{$root}assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="{$root}assets/site.css">
    <script>try{var t=localStorage.getItem('bf-theme');if(t){document.documentElement.dataset.theme=t}else if(window.matchMedia('(prefers-color-scheme: light)').matches){document.documentElement.dataset.theme='light'}}catch(e){}</script>
</head>
<body class="{$bodyClass}" data-root="{$root}">
HTML;
}

/**
 * @param array{name: string, version: string, github: string, groups: array<string, list<string>>, pages: array<string, array<string, string>>} $manifest
 */
function landing_page(array $manifest, string $body): string
{
    return document_head('', 'Laravel Brainfuck is the full-stack Brainfuck framework for PHP: routing, sessions, Eloquent-style models, queues, workflows and Blade-style views, powered by eight instructions.', '', 'landing', '')
        .site_header($manifest, '', false)
        .$body
        .site_footer($manifest, '')
        .'<script src="assets/site.js" defer></script></body></html>';
}

/**
 * @param array{name: string, version: string, github: string, groups: array<string, list<string>>, pages: array<string, array<string, string>>} $manifest
 * @param array{title: string, description: string}|null $prev
 * @param array{title: string, description: string}|null $next
 */
function docs_page(
    array $manifest,
    string $slug,
    string $title,
    string $description,
    string $content,
    string $toc,
    ?array $prev,
    ?array $next,
    bool $isIndex = false,
): string {
    $nav = docs_nav($manifest, true, $slug);
    $active = $slug === 'index' ? 'index' : $slug;
    $crumb = $isIndex ? 'Documentation' : '<a href="index.html">Documentation</a> / '.e($title);
    $lede = $isIndex ? '' : '<p class="page-lede">'.e($description).'</p>';
    $heading = $isIndex ? '<h1>Documentation</h1>' : '<h1>'.e($title).'</h1>';
    $pager = '';

    if ($prev !== null || $next !== null) {
        $pager = '<nav class="pager" aria-label="Documentation pages">';

        if ($prev !== null) {
            $pager .= '<a class="pager-link prev" href="'.$prev['slug'].'.html"><span>Previous</span><strong>'.e($prev['title']).'</strong></a>';
        } else {
            $pager .= '<span></span>';
        }

        if ($next !== null) {
            $pager .= '<a class="pager-link next" href="'.$next['slug'].'.html"><span>Next</span><strong>'.e($next['title']).'</strong>'.icon('arrow').'</a>';
        }

        $pager .= '</nav>';
    }

    $tocBlock = $toc === ''
        ? ''
        : '<aside class="docs-toc" aria-label="On this page"><p class="toc-label">On this page</p><nav>'.$toc.'</nav></aside>';

    $head = document_head($title, $description, '../', 'docs', $isIndex ? 'docs/' : 'docs/'.$slug.'.html')
        .site_header($manifest, '../', true, $active)
        .'<div class="docs-frame">'
        .'<aside class="docs-sidebar" id="docs-sidebar" aria-label="Documentation">'.$nav.'</aside>'
        .'<main class="docs-main" id="content">'
        .'<nav class="breadcrumb" aria-label="Breadcrumb">'.$crumb.'</nav>'
        .'<article class="prose">'.$heading.$lede.$content.'</article>'
        .$pager
        .'<div class="docs-footer"><p>Laravel Brainfuck '.e($manifest['version']).' · MIT</p><p><a href="../index.html">Back to the framework</a> · <a href="'.$manifest['github'].'" rel="noopener">GitHub</a></p></div>'
        .'</main>'
        .$tocBlock
        .'</div>'
        .'<div class="nav-scrim" data-nav-scrim></div>'
        .'<dialog class="search-dialog" id="search-dialog" aria-label="Search the documentation">'
        .'<div class="search-box">'.icon('search').'<input id="search-input" type="search" placeholder="Search installation, routing, queues…" autocomplete="off" spellcheck="false"><kbd>Esc</kbd></div>'
        .'<div class="search-results" id="search-results"><p class="search-hint">Search every guide. Press <kbd>↑</kbd> <kbd>↓</kbd> to move, <kbd>Enter</kbd> to open.</p></div>'
        .'</dialog>'
        .'<script src="../assets/site.js" defer></script></body></html>';

    return $head;
}
