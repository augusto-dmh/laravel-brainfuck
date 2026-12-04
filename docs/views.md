# Views

Views are Brainfuck programs. A template is compiled into Brainfuck, the
prepared values are fed to the tape as NUL-terminated bytes, and the tape's
output is the response body. There is no PHP template shortcut.

```php
use Laravel\Brainfuck\Bf;

$html = Bf::render('<h1>Hello, {{ name }}!</h1>', ['name' => 'Augusto']);
// <h1>Hello, Augusto!</h1>
```

`Bf::render()` creates a `Template`, compiles the string and runs it. In the
demo, routes keep one `Template` in a closure and call `render()` for each
post, so the compiled program is reused across requests.

## Syntax

| Syntax | Behaviour |
|---|---|
| `{{ name }}` | HTML-escape the value, then write it to the tape |
| `{{ $name }}` | The same; the leading `$` is optional |
| `{!! name !!}` | Write the value raw (already trusted HTML) |
| `@{{ name }}` | Render the literal text `{{ name }}` |
| `{!! posts !!}` | Insert a string built from other templates |

Values are consumed in placeholder order. If a key appears twice, it must be
present once in the data and is consumed twice; that is how a Brainfuck program
reads a stream.

```php
Bf::render('{{ greeting }}, {{ name }}!', [
    'greeting' => 'Hello',
    'name' => 'Tape',
]);
```

Escaping happens before a value enters the tape, using
`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`. A value
containing `<script>` therefore arrives as `&lt;script&gt;`, which is what a
browser will display.

## Rules and errors

- Values must be `string`, `int`, `float`, `bool`, `null` or `Stringable`.
  Arrays and plain objects throw `InvalidArgumentException`.
- NUL bytes are rejected: NUL is the separator between values, and boundaries
  matter.
- Placeholder names must match `[A-Za-z_][A-Za-z0-9_]*`.
- A missing key throws instead of rendering an empty string, so a typo is loud.
- An unclosed `{{` or `{!!` is emitted as literal text rather than silently
  eating the rest of the template.

## What a compiled template looks like

```brainfuck
[-]++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++.+++++++++++++++++++++++++++++.+++++++..+++.-------------------------------------------------------------------.------------.,[.,]+++++++++++++++++++++++++++++++++.
```

Static text becomes optimal `+`/`-` runs. Each placeholder becomes `,[.,]`:
read a byte, echo it, repeat until NUL. The result is a normal `Program`, so it
can be stored, run by the interpreter, or compiled ahead of time with
`Bf::compile()`.

## Building a page

Large pages are compositions. The demo builds a list of posts by rendering one
card per post, then interpolates the concatenated HTML with `{!! posts !!}`:

```php
$items = '';

foreach ($posts as $post) {
    $items .= Bf::render('<article><h2>{{ title }}</h2><p>{{ excerpt }}</p></article>', [
        'title' => $post->title,
        'excerpt' => $excerpt,
    ]);
}

return Response::html(Bf::render('<main>{!! posts !!}</main>', ['posts' => $items]));
```

The outer template escapes nothing it did not receive: `{!! posts !!}` is
trusted because the inner template escaped every value.

## Caching and reuse

`Template::compile()` caches compiled programs by template string, and
`Template::compiledCount()` reports the cache size. Long-running workers should
keep one `Template` instance rather than creating one per job:

```php
$template = Bf::template();

$first = $template->render('Hello, {{ name }}!', ['name' => 'A']);
$second = $template->render('Hello, {{ name }}!', ['name' => 'B']);
// compiledCount() === 1
```

Next: [database](database.md).
