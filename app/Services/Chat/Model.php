<?php

namespace App\Services\Chat;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Talks to a language model. "local" is Ollama on this computer: free, and nothing leaves the building. "online" is any
 * service with the OpenAI way of asking; its key is AI_KEY in .env, never in the database.
 */
class Model
{
    public const LOCAL = 'http://127.0.0.1:11434';

    public const LOCAL_MODEL = 'qwen3:4b-instruct-2507-q4_K_M';

    public string $mode;

    public string $url;

    public string $name;

    public function __construct()
    {
        $this->mode = Setting::get('ai_mode', 'local');
        $this->url = rtrim((string) (Setting::get('ai_url') ?: ($this->mode === 'online' ? '' : self::LOCAL)), '/');
        $this->name = (string) (Setting::get('ai_model') ?: ($this->mode === 'online' ? '' : self::LOCAL_MODEL));
    }

    /** @return array{0: string, 1: ?string} ok, off, unreachable, missing or unset; and a detail */
    public function status(): array
    {
        if ($this->mode === 'off') {
            return ['off', null];
        }
        if ($this->mode === 'online') {
            return $this->url && $this->name && config('services.ai.key') ? ['ok', $this->name] : ['unset', null];
        }
        try {
            $have = array_column($this->http('GET', $this->url.'/api/tags', null, 3)['models'] ?? [], 'name');
        } catch (RuntimeException $e) {
            return ['unreachable', $e->getMessage()];
        }
        $want = str_contains($this->name, ':') ? $this->name : $this->name.':latest';

        return in_array($want, $have, true) ? ['ok', $this->name] : ['missing', $this->name];
    }

    /** Asked before every question, so an answer never waits long for a program that is not there. */
    public function ready(): bool
    {
        if ($this->mode === 'off' || app()->runningUnitTests() && ! app()->bound('chat.http')) {
            return false;
        }

        return Cache::remember('ai.ready.'.md5($this->mode.$this->url.$this->name), 60, fn () => $this->status()[0]) === 'ok';
    }

    public static function forget(): void
    {
        $m = new self;
        Cache::forget('ai.ready.'.md5($m->mode.$m->url.$m->name));
    }

    /**
     * One step of the conversation.
     *
     * @param array $messages system, user, assistant and tool messages in the OpenAI form
     * @return array{text: string, calls: array<int, array{id: string, name: string, args: array}>, raw: array}
     */
    public function ask(array $messages, array $tools): array
    {
        $tools = array_map(fn ($t) => ['type' => 'function', 'function' => $t], $tools);
        if ($this->mode === 'online') {
            $r = $this->http('POST', $this->url.'/chat/completions', ['model' => $this->name, 'messages' => $messages, 'temperature' => 0.1] + ($tools ? ['tools' => $tools] : []), 90);
            $m = $r['choices'][0]['message'] ?? throw new RuntimeException('The answer has no message.');
        } else {
            // Ollama's own way: it lets us set the size of the memory and keep the model loaded.
            $plain = array_map(function ($x) {
                foreach ($x['tool_calls'] ?? [] as $i => $c) {
                    $x['tool_calls'][$i]['function']['arguments'] = (object) (json_decode($c['function']['arguments'], true) ?: []);
                }

                return $x;
            }, $messages);
            $r = $this->http('POST', $this->url.'/api/chat', ['model' => $this->name, 'messages' => $plain, 'tools' => $tools, 'stream' => false, 'think' => false, 'keep_alive' => '30m', 'options' => ['temperature' => 0.1, 'num_ctx' => 8192]], 280);
            $m = $r['message'] ?? throw new RuntimeException('The answer has no message.');
        }
        $calls = [];
        foreach ($m['tool_calls'] ?? [] as $i => $c) {
            $a = $c['function']['arguments'] ?? [];
            $calls[] = ['id' => (string) ($c['id'] ?? "call_$i"), 'name' => (string) ($c['function']['name'] ?? ''), 'args' => is_array($a) ? $a : (json_decode((string) $a, true) ?: [])];
        }
        // Some models write their thoughts into the answer.
        $text = trim(preg_replace('/<think>.*?(<\/think>|$)/su', '', (string) ($m['content'] ?? '')));

        return ['text' => $text, 'calls' => $calls, 'raw' => ['role' => 'assistant', 'content' => $text] + ($calls ? ['tool_calls' => array_map(fn ($c) => ['id' => $c['id'], 'type' => 'function', 'function' => ['name' => $c['name'], 'arguments' => json_encode((object) $c['args'], JSON_UNESCAPED_UNICODE)]], $calls)] : [])];
    }

    private function http(string $method, string $url, ?array $body, int $seconds): array
    {
        if (app()->bound('chat.http')) {
            return app('chat.http')($method, $url, $body);
        }
        $head = ['Content-Type: application/json', 'Accept: application/json'];
        if ($this->mode === 'online') {
            $head[] = 'Authorization: Bearer '.config('services.ai.key');
        }
        $json = $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (function_exists('curl_init')) {
            $h = curl_init($url);
            curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $head, CURLOPT_CONNECTTIMEOUT => $this->mode === 'online' ? 8 : 2, CURLOPT_TIMEOUT => $seconds] + ($json === null ? [] : [CURLOPT_POSTFIELDS => $json]) + ($this->mode === 'online' ? [] : [CURLOPT_PROXY => '']));
            $out = curl_exec($h);
            $code = (int) curl_getinfo($h, CURLINFO_HTTP_CODE);
            $why = curl_error($h);
            curl_close($h);
        } else {
            $out = @file_get_contents($url, false, stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $head), 'timeout' => $seconds, 'ignore_errors' => true] + ($json === null ? [] : ['content' => $json])]));
            $code = (int) (preg_match('/ (\d{3})/', $http_response_header[0] ?? '', $m) ? $m[1] : 0);
            $why = 'no connection';
        }
        if ($out === false || $code === 0) {
            throw new RuntimeException($why ?: 'no connection');
        }
        $r = json_decode((string) $out, true);
        if ($code >= 400 || ! is_array($r)) {
            $say = is_array($r) ? ($r['error']['message'] ?? $r['error'] ?? $r[0]['error']['message'] ?? '') : '';
            throw new RuntimeException("HTTP $code ".mb_substr(is_string($say) ? $say : '', 0, 200));
        }

        return $r;
    }
}
