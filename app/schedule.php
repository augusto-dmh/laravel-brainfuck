<?php

declare(strict_types=1);

use Laravel\Brainfuck\Queue\Jobs\BrainfuckJob;
use Laravel\Brainfuck\Schedule\Schedule;

$schedule = new Schedule();

$schedule->call(static function (): void {
    file_put_contents(
        storage_path('logs/schedule.log'),
        'heartbeat '.date('c').PHP_EOL,
        FILE_APPEND | LOCK_EX,
    );
})
    ->everyMinute()
    ->description('Write a heartbeat to storage/logs/schedule.log');

$schedule->job(
    new BrainfuckJob('++++++++[>++++++++<-]>+.', '', storage_path('logs/brainfuck-jobs.log')),
    'default',
)
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->description('Queue the hello Brainfuck program');

$schedule->command('queue:work --once --queue=default')
    ->everyMinute()
    ->withoutOverlapping()
    ->description('Drain one queued job');

$schedule->command('blog:digest')
    ->daily()
    ->withoutOverlapping()
    ->description('Mail a digest of the last week of posts');

return $schedule;
