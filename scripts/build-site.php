#!/usr/bin/env php
<?php

declare(strict_types=1);

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use Laravel\Brainfuck\Builder;
use Laravel\Brainfuck\Machine;

require dirname(__DIR__).'/vendor/autoload.php';

$root = dirname(__DIR__);
$manifest = require $root.'/site-src/manifest.php';
require $root.'/site-src/templates/layout.php';
require $root.'/site-src/templates/landing.php';

$environment = new Environment([
    'html_input' => 'allow',
    'allow_unsafe_links' => false,
    'heading_permalink' => [
        'html_class' => 'heading-anchor',
        'id_prefix' => '',
        'fragment_prefix' => '',
        'insert' => 'before',
        'symbol' => '#',
        'title' => 'Permalink',
        'aria_hidden' => true,
        'apply_id_to_heading' => true,
    ],
]);
$environment->addExtension(new CommonMarkCoreExtension());
$environment->addExtension(new HeadingPermalinkExtension());
$environment->addExtension(new TableExtension());
$environment->addExtension(new AutolinkExtension());
$environment->addExtension(new StrikethroughExtension());
$converter = new MarkdownConverter($environment);

$site = $root.'/site';
removeDirectory($site);
mkdir($site.'/assets', 0777, true);
mkdir($site.'/docs', 0777, true);

// Files served verbatim from the site root, such as search-engine verification files.
foreach (glob($root.'/site-src/root/*') ?: [] as $file) {
    copy($file, $site.'/'.basename($file));
}

foreach (['site.css', 'site.js', 'favicon.svg', 'og.png'] as $asset) {
    copy($root.'/site-src/assets/'.$asset, $site.'/assets/'.$asset);
}

$search = [];
$flat = [];

foreach ($manifest['groups'] as $slugs) {
    foreach ($slugs as $slug) {
        $flat[] = $slug;
    }
}

$search[] = [
    'page' => 'index',
    'title' => 'Documentation',
    'section' => 'Overview',
    'anchor' => '',
    'text' => 'Every guide to Laravel Brainfuck: installation, routing, views, database, authentication, queues, workflows, broadcasting and testing.',
];

foreach ($flat as $index => $slug) {
    $page = $manifest['pages'][$slug] ?? null;

    if ($page === null) {
        continue;
    }

    $markdown = file_get_contents($root.'/docs/'.$slug.'.md');

    if ($markdown === false) {
        fwrite(STDERR, "Missing docs/{$slug}.md\n");
        exit(1);
    }

    $html = $converter->convert($markdown)->getContent();
    $html = rewriteLinks($html);
    $html = stripFirstHeading($html);
    $toc = buildToc($html);
    $prev = $index > 0 ? ['slug' => $flat[$index - 1]] + $manifest['pages'][$flat[$index - 1]] : null;
    $next = $index < count($flat) - 1 ? ['slug' => $flat[$index + 1]] + $manifest['pages'][$flat[$index + 1]] : null;

    $document = docs_page(
        $manifest,
        $slug,
        $page['title'],
        $page['description'],
        $html,
        $toc,
        $prev,
        $next,
    );

    if (file_put_contents($site.'/docs/'.$slug.'.html', $document) === false) {
        fwrite(STDERR, "Unable to write docs/{$slug}.html\n");
        exit(1);
    }

    $search[] = [
        'page' => $slug,
        'title' => $page['title'],
        'section' => $page['title'],
        'anchor' => '',
        'text' => $page['description'],
    ];

    foreach (splitSections($html) as $section) {
        $search[] = [
            'page' => $slug,
            'title' => $page['title'],
            'section' => $section['title'],
            'anchor' => $section['anchor'],
            'text' => $section['text'],
        ];
    }
}

$indexContent = '<p>Nine focused guides cover the whole framework, from the first <code>composer install</code> to durable workflows and Server-Sent Events. Every example is taken from the demo application in this repository.</p>';

foreach ($manifest['groups'] as $group => $slugs) {
    $indexContent .= '<p class="doc-group-label">'.e($group).'</p><div class="doc-cards">';

    foreach ($slugs as $slug) {
        $page = $manifest['pages'][$slug] ?? null;

        if ($page === null) {
            continue;
        }

        $indexContent .= '<a class="doc-card" href="'.$slug.'.html"><strong>'.e($page['title']).'</strong><span>'.e($page['description']).'</span></a>';
    }

    $indexContent .= '</div>';
}

$first = $flat[0] ?? null;
$next = $first === null ? null : ['slug' => $first] + $manifest['pages'][$first];

file_put_contents(
    $site.'/docs/index.html',
    docs_page(
        $manifest,
        'index',
        'Documentation',
        'Every guide to Laravel Brainfuck: installation, routing, views, database, authentication, queues, workflows, broadcasting and testing.',
        $indexContent,
        '',
        null,
        $next,
        true,
    ),
);

$landing = landing_page($manifest, landing_body());
$builder = Builder::make()->echo($landing);
$landingProgram = $builder->program('landing');
$machine = new Machine(stepLimit: 50_000_000);
$tapeOutput = $machine->execute($landingProgram);

if ($tapeOutput !== $landing) {
    fwrite(STDERR, "The Brainfuck program did not reproduce the landing page.\n");
    exit(1);
}

file_put_contents($site.'/index.html', $tapeOutput);
file_put_contents($site.'/landing.bf', $landingProgram->code());

fwrite(STDOUT, sprintf(
    "landing: %d bytes emitted by Brainfuck in %d steps; program %d bytes.\n",
    strlen($tapeOutput),
    $machine->steps(),
    strlen($landingProgram->code()),
));

$notFound = '<main class="section" style="min-height:58vh"><p class="eyebrow">404</p><h2>The pointer left the tape.</h2><p class="section-lede">Nothing lives at this address. The tape is 30,000 cells wide and every one of them is disappointed.</p><p style="margin-top:28px"><a class="button primary" href="index.html">Go home</a></p></main>';
$notFoundHeader = str_replace('href="#', 'href="index.html#', site_header($manifest, '', false));
file_put_contents(
    $site.'/404.html',
    document_head('404', 'The pointer left the tape.', '', 'landing')
        .$notFoundHeader
        .$notFound
        .site_footer($manifest, '')
        .'</body></html>',
);

file_put_contents(
    $site.'/assets/search.json',
    json_encode($search, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
);

$base = site_base();
$urls = [$base.'/'];

foreach ($flat as $slug) {
    $urls[] = $base.'/docs/'.$slug.'.html';
}

$urls[] = $base.'/docs/';

$sitemap = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

foreach ($urls as $url) {
    $sitemap .= '  <url><loc>'.e($url).'</loc><lastmod>'.gmdate('Y-m-d').'</lastmod></url>'."\n";
}

$sitemap .= '</urlset>'."\n";
file_put_contents($site.'/sitemap.xml', $sitemap);
file_put_contents($site.'/robots.txt', "User-agent: *\nAllow: /\nSitemap: {$base}/sitemap.xml\n");

fwrite(STDOUT, sprintf(
    "Built site/: %d pages, %d search entries, assets and sitemap.\n",
    count($flat) + 1,
    count($search),
));

function rewriteLinks(string $html): string
{
    return (string) preg_replace_callback('/href="([^"]+)"/', static function (array $matches): string {
        $href = $matches[1];

        if (preg_match('#^[a-z]+://#i', $href) === 1 || str_starts_with($href, '#') || str_starts_with($href, 'mailto:')) {
            return 'href="'.$href.'"';
        }

        $href = (string) preg_replace('/README\.md(?=($|#))/', 'index.html', $href);
        $href = (string) preg_replace('/\.md(?=($|#))/', '.html', $href);

        return 'href="'.$href.'"';
    }, $html);
}

function stripFirstHeading(string $html): string
{
    return (string) preg_replace('/<h1\b[^>]*>.*?<\/h1>\s*/s', '', $html, 1);
}

function buildToc(string $html): string
{
    if (preg_match_all('/<h([23])\b[^>]*id="([^"]+)"[^>]*>(.*?)<\/h\1>/s', $html, $matches, PREG_SET_ORDER) === false) {
        return '';
    }

    $links = '';

    foreach ($matches as $match) {
        $level = $match[1];
        $id = $match[2];
        $title = trim(html_entity_decode(strip_tags($match[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $title = trim(str_replace('#', '', $title));
        $class = $level === '3' ? ' class="toc-sub"' : '';
        $links .= '<a'.$class.' href="#'.e($id).'">'.e($title).'</a>';
    }

    return $links;
}

/**
 * @return list<array{title: string, anchor: string, text: string}>
 */
function splitSections(string $html): array
{
    $chunks = preg_split('/(<h[23]\b[^>]*>.*?<\/h[23]>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

    if ($chunks === false) {
        return [];
    }

    $sections = [];
    $current = null;

    foreach ($chunks as $chunk) {
        if (preg_match('/<h([23])\b[^>]*id="([^"]+)"[^>]*>(.*?)<\/h\1>/s', $chunk, $match) === 1) {
            if ($current !== null) {
                $current['text'] = trim((string) preg_replace('/\s+/', ' ', $current['text']));
                $sections[] = $current;
            }

            $current = [
                'title' => trim(html_entity_decode(strip_tags($match[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'anchor' => $match[2],
                'text' => '',
            ];

            continue;
        }

        if ($current !== null) {
            $current['text'] .= ' '.strip_tags($chunk);
        }
    }

    if ($current !== null) {
        $current['text'] = trim((string) preg_replace('/\s+/', ' ', $current['text']));
        $sections[] = $current;
    }

    foreach ($sections as $index => $section) {
        $sections[$index]['text'] = mb_substr($section['text'], 0, 420);
    }

    return $sections;
}

function removeDirectory(string $path): void
{
    if (! is_dir($path)) {
        return;
    }

    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $full = $path.'/'.$item;

        if (is_dir($full)) {
            removeDirectory($full);

            continue;
        }

        @unlink($full);
    }

    @rmdir($path);
}
