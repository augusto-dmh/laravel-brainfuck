<?php

declare(strict_types=1);

function landing_body(): string
{
    $arrow = icon('arrow');
    $copy = icon('copy');
    $bolt = icon('bolt');

    return <<<HTML
<main class="landing-main">
    <section class="hero">
        <div class="hero-inner">
            <div class="hero-copy">
                <p class="eyebrow"><span class="live-dot"></span> v1.0.0 · PHP 8.2+ · 8 instructions</p>
                <h1>Laravel, reimagined<br>in <span class="red" aria-label="Brainfuck" title="Brainfuck">Brainf***</span>.</h1>
                <p class="hero-lede">
                    Laravel Brainfuck is a full-stack Brainfuck framework for the most ambitious applications of
                    tomorrow. Routing, sessions, models, queues, workflows and views, powered by
                    the language your compiler forgot.
                </p>
                <div class="hero-actions">
                    <a class="button primary" href="docs/installation.html">Get started {$arrow}</a>
                    <a class="button" href="docs/index.html">Read the docs</a>
                </div>
                <p class="hero-meta">MIT licensed · no production dependencies · tested on PHP 8.2 and 8.3</p>
            </div>
            <div class="hero-visual">
                <div class="window">
                    <div class="window-bar"><span class="dots"><i></i><i></i><i></i></span><span class="window-title">routes.php</span></div>
                    <pre class="code"><code><span class="c-key">use</span> Laravel\\Brainfuck\\Bf;
<span class="c-key">use</span> Laravel\\Brainfuck\\Http\\Response;
<span class="c-key">use</span> Laravel\\Brainfuck\\Http\\Router;

<span class="c-dim">\$router</span> = <span class="c-key">new</span> Router();

<span class="c-dim">\$router</span>-&gt;get(<span class="c-str">'/hello/{name}'</span>, <span class="c-key">function</span> (<span class="c-type">string</span> <span class="c-dim">\$name</span>): Response {
    <span class="c-key">return</span> Response::html(Bf::render(
        <span class="c-str">'&lt;h1&gt;Hello, {{ name }}!&lt;/h1&gt;'</span>,
        [<span class="c-str">'name'</span> =&gt; <span class="c-dim">\$name</span>],
    ));
});</code></pre>
                    <div class="window-output">
                        <span class="output-label">compiled template</span>
                        <code>[-]++++++++[&gt;+++++++++++&lt;]&gt;.&lt;,[.,]&gt;.&lt;[.,]</code>
                    </div>
                </div>
                <p class="visual-caption">Every response is bytes. Some of them are intentional.</p>
            </div>
        </div>
        <dl class="stat-strip">
            <div><dt>8</dt><dd>instructions</dd></div>
            <div><dt>30,000</dt><dd>cells</dd></div>
            <div><dt>1</dt><dd>pointer</dd></div>
            <div><dt>0</dt><dd>production dependencies</dd></div>
        </dl>
    </section>

    <section class="section" id="framework">
        <div class="section-head">
            <p class="eyebrow">01 — Batteries included</p>
            <h2>Everything you need.<br><span class="muted-ink">Nothing you can explain.</span></h2>
            <p class="section-lede">
                The host provides the serious parts. Brainfuck provides the application. Every
                piece below is implemented, documented and covered by the same test suite.
            </p>
        </div>

        <div class="feature-table">
            <div class="feature-row">
                <h3>Requests and pages</h3>
                <ul>
                    <li><a href="docs/routing.html"><strong>Routing</strong><span>Handlers, parameters, groups and middleware.</span></a></li>
                    <li><a href="docs/views.html"><strong>Views</strong><span>Brainfuck Blade with automatic escaping.</span></a></li>
                    <li><a href="docs/auth.html#validation"><strong>Validation</strong><span>Thirty rules, custom messages, database checks.</span></a></li>
                    <li><a href="docs/broadcasting.html#pages-fragments-and-pagination"><strong>Pages &amp; fragments</strong><span>Inertia-style payloads and partial updates.</span></a></li>
                </ul>
            </div>
            <div class="feature-row">
                <h3>Data</h3>
                <ul>
                    <li><a href="docs/database.html#query-builder"><strong>Query builder</strong><span>Bound values for SQLite, MySQL and PostgreSQL.</span></a></li>
                    <li><a href="docs/database.html#models"><strong>Models</strong><span>Casts, timestamps, relations and dirty tracking.</span></a></li>
                    <li><a href="docs/database.html#schema-and-migrations"><strong>Migrations</strong><span>One schema API across three databases.</span></a></li>
                    <li><a href="docs/database.html#seeders-and-factories"><strong>Factories</strong><span>Seeders and model factories for tests.</span></a></li>
                </ul>
            </div>
            <div class="feature-row">
                <h3>Users</h3>
                <ul>
                    <li><a href="docs/auth.html"><strong>Authentication</strong><span>Sessions, remember-me, reset and verification.</span></a></li>
                    <li><a href="docs/auth.html#gates-and-policies"><strong>Authorization</strong><span>Gates and policies, rendered as 403 pages.</span></a></li>
                    <li><a href="docs/auth.html#the-demo-flow"><strong>Social login</strong><span>GitHub and Google OAuth drivers.</span></a></li>
                    <li><a href="docs/queues.html#queued-notifications"><strong>Notifications</strong><span>Mail and database channels, queued or immediate.</span></a></li>
                </ul>
            </div>
            <div class="feature-row">
                <h3>Beyond the request</h3>
                <ul>
                    <li><a href="docs/queues.html"><strong>Queues</strong><span>Database or in-process jobs with retries.</span></a></li>
                    <li><a href="docs/workflows.html"><strong>Workflows</strong><span>Durable runs that survive a restart.</span></a></li>
                    <li><a href="docs/queues.html#scheduling"><strong>Scheduling</strong><span>A five-field cron parser with overlap locks.</span></a></li>
                    <li><a href="docs/broadcasting.html"><strong>Broadcasting</strong><span>Server-Sent Events without a broker.</span></a></li>
                </ul>
            </div>
        </div>
    </section>

    <section class="section" id="code">
        <div class="section-head">
            <p class="eyebrow">02 — Familiar from the first file</p>
            <h2>Write Laravel.<br><span class="muted-ink">Compile to Brainfuck.</span></h2>
            <p class="section-lede">
                If you know Laravel, you know your way around. If you know Brainfuck, you already
                know why not.
            </p>
        </div>

        <div class="showcase">
            <div class="showcase-copy">
                <h3>Expressive routing.</h3>
                <p>Handlers are PHP callables. Parameters arrive by name, coerced to their declared type. Return a response, a string, an array or a program.</p>
                <a class="text-link" href="docs/routing.html">Routing docs {$arrow}</a>
            </div>
            <div class="showcase-code">
                <div class="code-label">routes.php</div>
                <pre class="code"><code><span class="c-dim">\$router</span>-&gt;get(<span class="c-str">'/blog/{id}'</span>, <span class="c-key">function</span> (<span class="c-type">int</span> <span class="c-dim">\$id</span>): Response {
    <span class="c-dim">\$post</span> = Post::find(<span class="c-dim">\$id</span>);
    <span class="c-key">return</span> Response::html(Bf::render(
        <span class="c-str">'&lt;h1&gt;{{ title }}&lt;/h1&gt;'</span>,
        [<span class="c-str">'title'</span> =&gt; <span class="c-dim">\$post</span>-&gt;title],
    ));
});</code></pre>
            </div>
        </div>

        <div class="showcase reverse">
            <div class="showcase-copy">
                <h3>Views that are programs.</h3>
                <p>A template compiles to Brainfuck, consumes one NUL-terminated value per placeholder and writes bytes. Escaping happens before the tape.</p>
                <a class="text-link" href="docs/views.html">View docs {$arrow}</a>
            </div>
            <div class="showcase-code">
                <div class="code-label">Brainfuck Blade</div>
                <pre class="code"><code>Bf::render(<span class="c-str">'Hello, {{ name }}!'</span>, [
    <span class="c-str">'name'</span> =&gt; <span class="c-str">'Augusto'</span>,
]);

<span class="c-dim">// Hello, Augusto!</span></code></pre>
            </div>
        </div>
    </section>

    <section class="section" id="how">
        <div class="section-head">
            <p class="eyebrow">03 — How it works</p>
            <h2>The demo landing page<br><span class="muted-ink">is a Brainfuck program.</span></h2>
            <p class="section-lede">
                In the demo application, the landing page, the blog, the auth screens and every
                error page are compiled from templates into Brainfuck, then executed on a
                30,000-cell tape. There is no PHP template shortcut. This published
                documentation site is static HTML; the tape runs when you run the demo.
            </p>
        </div>
        <div class="pipe">
            <div class="pipe-step"><span class="step-number">01</span><h3>Template</h3><p>Static text and <code>{{ placeholders }}</code>. HTML is escaped before a value reaches the tape.</p></div>
            <div class="pipe-step"><span class="step-number">02</span><h3>Compiler</h3><p>Text becomes optimal <code>+</code>/<code>-</code> runs; each placeholder becomes <code>,[.,]</code>.</p></div>
            <div class="pipe-step"><span class="step-number">03</span><h3>Machine</h3><p>The program runs on 30,000 unsigned cells with a bounded step count and an honest pointer.</p></div>
            <div class="pipe-step"><span class="step-number">04</span><h3>Response</h3><p>The tape writes bytes. The kernel sends them. Somewhere, a browser is grateful.</p></div>
        </div>
        <div class="snippet-card">
            <div class="code-label">compiled from &lt;h2&gt;This page is Brainfuck.&lt;/h2&gt;</div>
            <pre class="code"><code>[-]++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++++.+++++++++++++++++++++++++++++.+++++++..+++.-------------------------------------------------------------------.------------.,[.,]+++++++++++++++++++++++++++++++++.</code></pre>
        </div>
    </section>

    <section class="section" id="performance">
        <div class="section-head">
            <p class="eyebrow">04 — Honest performance</p>
            <h2>272 requests per second.<br><span class="muted-ink">Every byte considered.</span></h2>
            <p class="section-lede">
                Laravel Rust handles 1,774 requests per second. Laravel Brainfuck handles 272
                in-process, while rendering this 25 KB page as compiled Brainfuck: 3.7 ms per
                request with no network in the way.
            </p>
        </div>
        <div class="bench">
            <div class="bench-row bench-head"><span>Framework</span><span>Relative throughput</span><span>Measured</span></div>
            <div class="bench-row"><span>Laravel PHP</span><span class="bar"><i style="width: 6%"></i></span><span>97 req/s</span></div>
            <div class="bench-row"><span>Laravel Rust</span><span class="bar"><i style="width: 100%"></i></span><span>1,774 req/s</span></div>
            <div class="bench-row"><span>Laravel Brainfuck</span><span class="bar"><i style="width: 15%"></i></span><span>272 req/s*</span></div>
        </div>
        <p class="fine-print">
            Laravel PHP and Laravel Rust figures are HTTP, from laravel.com/rust. Laravel
            Brainfuck is measured in-process with <code>php scripts/bench.php</code> on PHP 8.3:
            a real number and an unfair comparison, which is the most honest kind. The socket
            overhead is left to the socket. Requests per second, not promises per second.
        </p>
    </section>

    <section class="section" id="agents">
        <div class="section-head">
            <p class="eyebrow">05 — Built for coding agents</p>
            <h2>Instructions included.<br><span class="muted-ink">Understanding optional.</span></h2>
        </div>
        <div class="agent-grid">
            <div class="agent-card"><span class="agent-icon">{$bolt}</span><h3>AGENTS.md</h3><p>The commands, conventions and definition of done, written for the next agent that opens the repository.</p></div>
            <div class="agent-card"><span class="agent-icon">{$bolt}</span><h3>SPEC.md</h3><p>Brainfuck semantics are binding: wrapping cells, NUL input, tape bounds and step limits.</p></div>
            <div class="agent-card"><span class="agent-icon">{$bolt}</span><h3>composer check</h3><p>PHPUnit and PHPStan level 8. Green or it did not happen. No test is weakened to pass.</p></div>
        </div>
    </section>

    <section class="section" id="faq">
        <div class="section-head">
            <p class="eyebrow">06 — Frequently questioned</p>
            <h2>Laravel Brainfuck FAQ.</h2>
        </div>
        <div class="faq">
            <details open>
                <summary>Do I need to know Brainfuck to use Laravel Brainfuck?</summary>
                <p>No. Nobody knows Brainfuck. The framework ships with a parser, an interpreter, a compiler and enough tests to prove that not knowing is a valid lifestyle.</p>
            </details>
            <details>
                <summary>Is it production ready?</summary>
                <p>It is production. Whether it is ready is between you, your SRE and the tape pointer. Every route is bounded by a step limit, every cell is an unsigned byte, and every incident starts with “we added one too many plus signs.”</p>
            </details>
            <details>
                <summary>Can I use React, Vue or Svelte?</summary>
                <p>You can serve HTML. React can render that HTML. At no point does a virtual DOM need to know about the tape. Laravel Brainfuck is Inertia without the I, the n, the e and most of the r.</p>
            </details>
            <details>
                <summary>How do I debug a program?</summary>
                <p>Run <code>php artisan bf:run program.bf</code>. If the output is wrong, add <code>+</code> until it works. If it still fails, add <code>-</code>. If it never terminates, the step limit will file a report.</p>
            </details>
            <details>
                <summary>Where are the queues, workflows and broadcasting?</summary>
                <p>Shipped. Database and sync queues, failed jobs, queued notifications, durable workflows, a cron scheduler, events and Server-Sent Events are all in <code>src/</code> and covered by the suite. The tape has a database now. It is still not sorry.</p>
            </details>
            <details>
                <summary>Why does this exist?</summary>
                <p>Laravel Go and Laravel Rust already asked the question. We answered it at the lowest possible level. The framework is MIT licensed, so the blame is transferable.</p>
            </details>
        </div>
    </section>

    <section class="final">
        <p class="eyebrow">The tape is waiting</p>
        <h2>Make every byte count.</h2>
        <p>Clone the repository, install the dependencies, and serve a page that no one asked for. The pointer starts at zero. So do you.</p>
        <div class="hero-actions">
            <a class="button primary" href="docs/installation.html">Get started {$arrow}</a>
            <a class="button" href="https://github.com/augusto-dmh/laravel-brainfuck" rel="noopener">View on GitHub</a>
        </div>
        <p class="build-note">The HTML for this page was emitted by a Brainfuck program during the build. <a href="landing.bf">Read the program</a>.</p>
    </section>
</main>
HTML;
}
