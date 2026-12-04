<?php

declare(strict_types=1);

namespace App\Console;

use App\Models\Post;
use Laravel\Brainfuck\Mail\Message;
use Laravel\Brainfuck\Support\Facades\Mail;

/**
 * Mails a digest of the posts published in the last few days.
 */
final class BlogDigestCommand
{
    /**
     * @param  list<string>  $args
     * @param  resource  $out
     * @param  resource  $err
     */
    public function run(array $args, $out, $err): int
    {
        $days = $this->integerConfig('mail.digest.days', 7);
        $limit = $this->integerConfig('mail.digest.limit', 5);
        $address = $this->stringConfig('mail.digest.address', 'demo@example.com');
        $since = date('Y-m-d H:i:s', time() - ($days * 86400));

        $posts = Post::query()
            ->where('published_at', '>=', $since)
            ->orderBy('published_at', 'desc')
            ->limit(max(1, $limit))
            ->get();

        if ($posts === []) {
            fwrite($out, sprintf('No posts in the last %d day(s). The digest is empty.%s', $days, PHP_EOL));

            return 0;
        }

        $base = rtrim($this->stringConfig('app.url', 'http://localhost'), '/');
        $items = '';
        $lines = [];

        foreach ($posts as $post) {
            if (! $post instanceof Post) {
                continue;
            }

            $title = (string) $post->title;
            $url = $base.'/blog/'.$post->getKey();
            $date = $post->published_at?->format('F j, Y') ?? 'Unpublished';
            $items .= '<li><a href="'.htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'">'
                .htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                .'</a> — '.htmlspecialchars($date, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</li>';
            $lines[] = '- '.$title.' ('.$url.')';
        }

        $count = count($lines);

        Mail::to($address)->sendMessage(
            (new Message())
                ->subject('The tape digest: '.$count.' post(s)')
                ->html(
                    '<h1>Recent posts from the tape</h1>'
                    .'<p>'.htmlspecialchars($this->stringConfig('app.name', 'Laravel Brainfuck'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    .' published '.$count.' post(s) in the last '.$days.' day(s).</p>'
                    .'<ul>'.$items.'</ul>',
                )
                ->text("Recent posts from the tape\n\n".implode(PHP_EOL, $lines)),
        );

        fwrite($out, sprintf('Digested %d post(s) to %s.%s', $count, $address, PHP_EOL));

        return 0;
    }

    private function integerConfig(string $key, int $default): int
    {
        $value = config($key, $default);

        return is_int($value) && $value > 0 ? $value : $default;
    }

    private function stringConfig(string $key, string $default): string
    {
        $value = config($key, $default);

        if (! is_string($value) || $value === '') {
            return $default;
        }

        return $value;
    }
}
