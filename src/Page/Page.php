<?php

declare(strict_types=1);

namespace Laravel\Brainfuck\Page;

use JsonException;
use JsonSerializable;
use Laravel\Brainfuck\Bf;
use Laravel\Brainfuck\Http\Request;
use Laravel\Brainfuck\Http\Response;

/**
 * An Inertia-style page: a component name plus props.
 *
 * A JSON or X-Inertia request receives the payload; a browser receives a shell
 * document. Named fragments are rendered by Brainfuck templates and can be
 * requested alone with the X-Fragment header, which is what a partial update
 * (HTMX-style) needs.
 *
 * The shell is host infrastructure, not an application view; the fragments and
 * every other view in the demo remain Brainfuck templates.
 */
final class Page implements JsonSerializable
{
    private const SHELL = <<<'HTML'
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ title }}</title>
</head>
<body>
<div id="page" data-page="{{ page }}"></div>
{!! fragments !!}
<script>
(function () {
    var element = document.getElementById('page');
    var page = JSON.parse(element.dataset.page);
    element.setAttribute('data-component', page.component);
    element.textContent = page.component + ' ' + JSON.stringify(page.props);
})();
</script>
</body>
</html>
HTML;

    /** @var array<string, array{template: string, data: array<string, mixed>}> */
    private array $fragments = [];

    /** @var list<string> */
    private array $only = [];

    /** @var list<string> */
    private array $except = [];

    /**
     * @param  array<string, mixed>  $props
     */
    public function __construct(
        private string $component,
        private array $props = [],
        private string $title = '',
        private string $url = '',
        private string $version = '1',
    ) {
    }

    /**
     * @param  array<string, mixed>  $props
     */
    public static function make(string $component, array $props = []): self
    {
        return new self($component, $props);
    }

    public function with(string $key, mixed $value): self
    {
        $clone = clone $this;
        $clone->props[$key] = $value;

        return $clone;
    }

    public function title(string $title): self
    {
        $clone = clone $this;
        $clone->title = $title;

        return $clone;
    }

    public function url(string $url): self
    {
        $clone = clone $this;
        $clone->url = $url;

        return $clone;
    }

    public function version(string $version): self
    {
        $clone = clone $this;
        $clone->version = $version;

        return $clone;
    }

    /**
     * @param  string|list<string>  $keys
     */
    public function only(string|array $keys): self
    {
        $clone = clone $this;
        $clone->only = is_string($keys) ? [$keys] : $keys;

        return $clone;
    }

    /**
     * @param  string|list<string>  $keys
     */
    public function except(string|array $keys): self
    {
        $clone = clone $this;
        $clone->except = is_string($keys) ? [$keys] : $keys;

        return $clone;
    }

    /**
     * Register a fragment rendered by a Brainfuck template.
     *
     * @param  array<string, mixed>  $data
     */
    public function fragment(string $name, string $template, array $data = []): self
    {
        $clone = clone $this;
        $clone->fragments[$name] = ['template' => $template, 'data' => $data];

        return $clone;
    }

    public function component(): string
    {
        return $this->component;
    }

    /**
     * @return array<string, mixed>
     */
    public function props(): array
    {
        return $this->props;
    }

    public function toResponse(Request $request): Response
    {
        $fragment = $request->header('X-Fragment');

        if ($fragment !== null) {
            if (! isset($this->fragments[$fragment])) {
                return Response::notFound('Unknown fragment ['.$fragment.'].');
            }

            return Response::html($this->renderFragment($fragment), 200, ['Vary' => 'X-Fragment']);
        }

        $payload = [
            'component' => $this->component,
            'props' => $this->filteredProps($request),
            'url' => $this->url !== '' ? $this->url : $request->fullUrl(),
            'version' => $this->version,
        ];

        if ($request->header('X-Inertia') !== null || $request->expectsJson()) {
            return Response::json($payload, 200, ['X-Inertia' => 'true', 'Vary' => 'X-Inertia']);
        }

        $fragments = '';

        foreach (array_keys($this->fragments) as $name) {
            $fragments .= '<section id="fragment-'.htmlspecialchars($name, ENT_QUOTES).'" data-fragment="'
                .htmlspecialchars($name, ENT_QUOTES).'">'.$this->renderFragment($name).'</section>';
        }

        return Response::html(Bf::render(self::SHELL, [
            'title' => $this->title !== '' ? $this->title : $this->component,
            'page' => $this->encode($payload),
            'fragments' => $fragments,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'component' => $this->component,
            'props' => $this->props,
            'url' => $this->url,
            'version' => $this->version,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private function renderFragment(string $name): string
    {
        $fragment = $this->fragments[$name] ?? null;

        if ($fragment === null) {
            return '';
        }

        return Bf::render($fragment['template'], $fragment['data']);
    }

    /**
     * @return array<string, mixed>
     */
    private function filteredProps(Request $request): array
    {
        $props = $this->props;

        if ($this->only !== []) {
            $props = array_intersect_key($props, array_flip($this->only));
        }

        if ($this->except !== []) {
            $props = array_diff_key($props, array_flip($this->except));
        }

        $partial = $request->header('X-Inertia-Partial-Component');

        if ($partial !== null && $partial === $this->component) {
            $only = $request->header('X-Inertia-Partial-Data');

            if ($only !== null && $only !== '') {
                $props = array_intersect_key($props, array_flip(explode(',', $only)));
            }

            $except = $request->header('X-Inertia-Partial-Except');

            if ($except !== null && $except !== '') {
                $props = array_diff_key($props, array_flip(explode(',', $except)));
            }
        }

        return $props;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(array $payload): string
    {
        try {
            // Hex-escaped output is safe inside the HTML attribute.
            return json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
            );
        } catch (JsonException $exception) {
            throw new PageException('The page props cannot be encoded: '.$exception->getMessage(), 0, $exception);
        }
    }
}
