<?php

namespace Vecapital\Vebase\Exceptions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class DiscordReporter
{
    private static ?string $commit = null;

    public function __invoke(Throwable $exception): void
    {
        $webhook = config('vebase.discord.webhook_url');

        if (! $webhook) {
            return;
        }

        $key = null;

        try {
            $commit = self::commit();
            $file = Str::after($exception->getFile(), base_path().DIRECTORY_SEPARATOR);
            $key = 'vebase:discord:'.sha1($exception::class.'|'.$file.'|'.$exception->getLine().'|'.$commit);

            if (! Cache::add($key, true, now()->addDays(config('vebase.discord.dedupe_days', 30)))) {
                return;
            }

            Http::timeout(3)->post($webhook, ['content' => $this->message($exception, $file, $commit)])->throw();
        } catch (Throwable) {
            // WHY: reporting must never throw from inside the exception handler. A failed post frees
            // the key so the next occurrence retries instead of staying muted for this commit.
            try {
                $key && Cache::forget($key);
            } catch (Throwable) {
            }
        }
    }

    public static function commit(): string
    {
        return self::$commit ??= self::readGitCommit(base_path('.git'))
            ?? (config('vebase.discord.release') ?: 'unknown');
    }

    private static function readGitCommit(string $git): ?string
    {
        if (is_file($git) && preg_match('/^gitdir: (.+)$/m', (string) @file_get_contents($git), $match)) {
            $git = Str::startsWith($match[1], '/') ? $match[1] : dirname($git).'/'.$match[1];
        }

        $head = trim((string) @file_get_contents($git.'/HEAD'));

        if (! Str::startsWith($head, 'ref: ')) {
            return preg_match('/^[0-9a-f]{40}$/', $head) ? $head : null;
        }

        $ref = substr($head, 5);
        $common = is_file($git.'/commondir') ? $git.'/'.trim(file_get_contents($git.'/commondir')) : $git;

        foreach ([$git, $common] as $dir) {
            $hash = trim((string) @file_get_contents($dir.'/'.$ref));
            if (preg_match('/^[0-9a-f]{40}$/', $hash)) {
                return $hash;
            }
        }

        $packed = (string) @file_get_contents($common.'/packed-refs');

        return preg_match('/^([0-9a-f]{40}) '.preg_quote($ref, '/').'$/m', $packed, $match) ? $match[1] : null;
    }

    private function message(Throwable $exception, string $file, string $commit): string
    {
        $where = app()->runningInConsole()
            ? 'artisan '.implode(' ', array_slice($_SERVER['argv'] ?? [], 1))
            : request()->method().' '.request()->fullUrl();

        $head = implode("\n", [
            '**'.config('app.name').'** ('.app()->environment().') @ `'.substr($commit, 0, 7).'`',
            '**'.$exception::class.'**: '.Str::limit($exception->getMessage(), 500),
            '`'.$file.':'.$exception->getLine().'`',
            Str::limit($where, 200),
        ]);

        $trace = Str::limit($exception->getTraceAsString(), max(0, 1900 - strlen($head)));

        return $head."\n```\n".$trace."\n```";
    }
}
