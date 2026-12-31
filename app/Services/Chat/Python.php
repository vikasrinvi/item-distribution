<?php

namespace App\Services\Chat;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Starts the Python assistant (ai/main.py) for one question. There is no service and no port: the program gets the
 * question and the data on its input, writes lines of JSON and ends.
 */
class Python
{
    private const SECONDS = 60;

    public static function path(): ?string
    {
        $own = config('services.ai.python');
        foreach ($own ? [$own] : [base_path('ai/venv/Scripts/python.exe'), base_path('ai/venv/bin/python')] as $p) {
            if (is_file($p)) {
                return $p;
            }
        }

        return null;
    }

    /** @return array{0: string, 1: ?string} ok, missing (not installed) or broken; and a detail */
    public static function status(): array
    {
        $p = self::path();
        if (! $p) {
            return ['missing', null];
        }
        if (! function_exists('proc_open')) {
            return ['broken', 'proc_open'];
        }

        // Loading the libraries takes a moment, so a good answer is kept for an hour and a bad one for a minute.
        $key = self::key($p);
        if ($have = Cache::get($key)) {
            return $have;
        }
        try {
            $r = null;
            self::run($p, ['--check'], '', function (array $x) use (&$r) {
                $r = $x;
            });
            $s = ! empty($r['ok']) ? ['ok', 'Python '.$r['python'].', scikit-learn '.$r['sklearn']] : ['broken', 'no answer'];
        } catch (RuntimeException $e) {
            $s = ['broken', mb_substr($e->getMessage(), 0, 300)];
        }
        Cache::put($key, $s, $s[0] === 'ok' ? 3600 : 60);

        return $s;
    }

    public static function ready(): bool
    {
        return (! app()->runningUnitTests() || app()->bound('chat.python')) && self::status()[0] === 'ok';
    }

    public static function forget(): void
    {
        ($p = self::path()) && Cache::forget(self::key($p));
    }

    private static function key(string $path): string
    {
        return 'ai.python.'.md5($path.filemtime($path).config('app.version'));
    }

    /**
     * @param array $ask question, lang, state, before, model, tables, today
     * @param \Closure(string): void $step told the name of each step
     * @return array the answer of ai/main.py
     */
    public static function ask(array $ask, \Closure $step): array
    {
        $end = null;
        $ask['seconds'] = self::SECONDS + ($ask['model']['seconds'] ?? 0);
        self::run((string) self::path(), [], json_encode($ask, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), function (array $x) use (&$end, $step) {
            isset($x['step']) ? $step($x['step']) : $end = $x;
        });
        if (! isset($end['answer']['text'])) {
            throw new RuntimeException($end['error'] ?? 'no answer');
        }

        return $end['answer'];
    }

    /** @param \Closure(array): void $line */
    private static function run(string $python, array $args, string $input, \Closure $line): void
    {
        // Errors go to a file: two pipes read one after the other can block each other, above all on Windows.
        $log = tempnam(sys_get_temp_dir(), 'sev');
        $p = @proc_open([$python, '-X', 'utf8', base_path('ai/main.py'), ...$args], [['pipe', 'r'], ['pipe', 'w'], ['file', $log, 'w']], $pipe, base_path('ai'));
        if (! is_resource($p)) {
            @unlink($log);
            throw new RuntimeException('Python could not be started: '.$python);
        }
        try {
            // The program reads everything before it writes, so this cannot block.
            for ($at = 0; $at < strlen($input);) {
                $n = @fwrite($pipe[0], substr($input, $at, 65536));
                if (! $n) {
                    break;
                }
                $at += $n;
            }
            fclose($pipe[0]);
            $some = false;
            while (($s = fgets($pipe[1])) !== false) {
                $x = json_decode($s, true);
                if (is_array($x)) {
                    $some = true;
                    $line($x);
                }
            }
            fclose($pipe[1]);
            $code = proc_close($p);
            if (! $some) {
                throw new RuntimeException("Python ended with $code: ".trim(mb_substr(mb_scrub((string) @file_get_contents($log)), -400)));
            }
        } finally {
            @unlink($log);
        }
    }
}
