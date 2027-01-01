<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use App\Services\Chat\Assistant;
use App\Services\Chat\Model;
use App\Services\Chat\Python;
use App\Services\Chat\Rules;
use Illuminate\Http\Request;

/** The assistant: a conversation about the data of this register. Everyone sees only their own conversations. */
class ChatController extends Controller
{
    public function show(Request $request, ?int $chat = null)
    {
        $mine = Chat::where('user_id', $request->user()->id);
        $open = $chat ? (clone $mine)->with('messages')->findOrFail($chat) : null;

        return view('chat.show', ['chat' => $open, 'chats' => $mine->latest('updated_at')->limit(40)->get(), 'examples' => Rules::examples($request->user(), Python::ready()), 'smart' => (new Model)->ready(), 'python' => Python::ready(), 'ask' => $open ? '' : mb_substr((string) $request->input('ask'), 0, 500)]);
    }

    /** Sends lines of JSON: what is being done, then the finished answer. A local model may need a minute, so the reader sees that it works. */
    public function ask(Request $request)
    {
        $data = $request->validate(['text' => 'required|string|max:500', 'chat' => 'nullable|integer']);
        $me = $request->user();
        $text = trim($data['text']);
        $chat = isset($data['chat']) ? Chat::where('user_id', $me->id)->findOrFail($data['chat']) : Chat::create(['user_id' => $me->id, 'title' => mb_strimwidth($text, 0, 70, '…')]);

        return response()->stream(function () use ($chat, $text, $me) {
            ignore_user_abort(true);
            set_time_limit(600);
            $send = function (array $x) {
                echo json_encode($x, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
                app()->runningUnitTests() || (ob_get_level() && @ob_flush());
                flush();
            };
            $send(['chat' => $chat->id, 'title' => $chat->title, 'url' => route('chat', $chat->id)]);
            try {
                $r = (new Assistant($me))->answer($chat, $text, fn (string $s) => $send(['step' => $s]));
            } catch (\Throwable $e) {
                report($e);
                $r = ['text' => __('Something went wrong with this question. Please ask it in another way.'), 'data' => ['by' => 'rules', 'sources' => []]];
            }
            $chat->messages()->create(['role' => 'user', 'text' => $text]);
            $m = $chat->messages()->create(['role' => 'answer', 'text' => $r['text'], 'data' => $r['data']]);
            $chat->touch();
            $send(['done' => view('chat.answer', ['m' => $m])->render()]);
        }, 200, ['Content-Type' => 'application/x-ndjson', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
    }

    public function destroy(Request $request, int $chat)
    {
        $c = Chat::where('user_id', $request->user()->id)->findOrFail($chat);
        $c->messages()->delete();
        $c->delete();

        return redirect()->route('chat')->with('done', __('Conversation deleted.'));
    }
}
