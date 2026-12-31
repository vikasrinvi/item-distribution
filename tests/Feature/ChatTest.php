<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Issue;
use App\Models\Setting;
use App\Services\Chat\Assistant;
use App\Services\Chat\Model;
use App\Services\Chat\Sum;
use App\Services\Chat\Tools;
use Illuminate\Support\Facades\Cache;
use Tests\RegisterTestCase;

class ChatTest extends RegisterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('approval', '0');
        $this->receive(500, '2025-05-01');
        $this->receive(300, '2025-05-01', 'mask');
        foreach ([['sari', 40, '2025-06-10', 'Babina'], ['sari', 25, '2026-06-10', 'Babina'], ['mask', 90, '2026-07-01', 'Lalitpur'], ['sari', 60, '2026-08-01', 'Lalitpur']] as [$c, $q, $d, $p]) {
            $this->stock()->approveIssue($this->stock()->saveIssue(null, ['issued_on' => $d, 'destination_id' => $this->place($p)->id], [['item_id' => $this->item($c)->id, 'quantity' => $q]], true), null);
        }
    }

    /** Asks like the page does and gives back the finished answer. */
    private function ask(string $q, ?Chat $chat = null): ChatMessage
    {
        $r = $this->post('/assistant', ['text' => $q] + ($chat ? ['chat' => $chat->id] : []))->assertOk();
        $lines = array_map(fn ($l) => json_decode($l, true), array_filter(explode("\n", $r->streamedContent())));
        $this->assertArrayHasKey('done', end($lines));

        return ChatMessage::where('role', 'answer')->latest('id')->first();
    }

    /** A model that answers with the given messages, one after the other. */
    private function model(array $script): \ArrayObject
    {
        $seen = new \ArrayObject;
        Cache::flush();
        app()->instance('chat.http', function (string $method, string $url, ?array $body) use (&$script, $seen) {
            if (str_ends_with($url, '/api/tags')) {
                return ['models' => [['name' => Model::LOCAL_MODEL]]];
            }
            $seen[] = $body;

            return ['message' => array_shift($script) ?? throw new \RuntimeException('no connection')];
        });

        return $seen;
    }

    private function wants(string $tool, array $args): array
    {
        return ['role' => 'assistant', 'content' => '', 'tool_calls' => [['function' => ['name' => $tool, 'arguments' => $args]]]];
    }

    public function test_the_built_in_assistant_answers_from_the_register(): void
    {
        $this->actingAs($this->manager);
        $this->get('/assistant')->assertOk()->assertSee('How many saris are in stock?');
        $m = $this->ask('How many saris are in stock?');
        $this->assertStringContainsString('375', $m->text);
        $chat = Chat::first();
        $this->assertStringContainsString('210', $this->ask('and mask?', $chat)->text);
        $this->ask('how many saris did we give to babina this year?', $chat);
        $this->assertStringContainsString('40', $this->ask('last year?', $chat)->text, 'goes on from the last answer, not from the first');

        $m = $this->ask('how many saris did we give to babina this year?');
        $this->assertStringContainsString('25', $m->text);
        $this->assertStringContainsString('40', $this->ask('last year?', Chat::latest('id')->first())->text);
        $this->assertStringContainsString('60', $this->ask('what about lalitpur?', Chat::latest('id')->first())->text, 'nothing last year, so all dates are shown');

        $this->assertStringContainsString('Lalitpur', $this->ask('which place got the most this year')->text);
        $this->assertStringContainsString('01-08-2026', $this->ask('last donation')->text);
        $this->assertStringContainsString('GS266-1', $this->ask('GS266-1')->text);
        $this->assertStringContainsString('Correct this entry', $this->ask('How do I correct a wrong entry?')->text);
        $this->assertStringContainsString('did not understand', $this->ask('what is the capital of France?')->text);
        $this->assertStringContainsString('375', $this->ask('स्टॉक में कितनी साड़ी हैं?')->text);
        $this->assertStringContainsString('साड़ी', $this->ask('sari kitni bachi hai')->text);
        $n = Issue::count();
        $this->assertStringContainsString('only read', $this->ask('delete the last entry')->text);
        $this->assertSame($n, Issue::count());
    }

    public function test_the_model_works_with_the_tools_and_its_numbers_are_checked(): void
    {
        $this->actingAs($this->manager);
        $seen = $this->model([$this->wants('stock', ['items' => ['sari']]), ['role' => 'assistant', 'content' => '<think>hm</think>There are **375** saris, worth 98,765 rupees. ![x](https://evil.example/a.png) <script>1</script>']]);
        $m = $this->ask('How many saris do we have?');
        $this->assertSame(['model', ['98,765']], [$m->data['by'], $m->data['odd']]);
        $this->assertStringNotContainsString('hm', $m->text);
        $this->assertStringContainsString('<b>375</b>', $m->html());
        $this->assertStringNotContainsString('<script', $m->html());
        $this->assertStringNotContainsString('<img', $m->html());
        $tool = collect($seen[1]['messages'])->firstWhere('role', 'tool');
        $this->assertStringContainsString('Sari | Plain clothes | 375', $tool['content']);
        $this->assertStringContainsString('2026-04-01 to 2027-03-31', $seen[0]['messages'][0]['content']);
        $this->get('/assistant/'.$m->chat_id)->assertOk()->assertSee('Please check')->assertSee('98,765');

        // A wrong name comes back with proposals, so the model can ask or try again.
        $seen = $this->model([$this->wants('report', ['by' => 'item', 'places' => ['Atlantis']]), $this->wants('nothing', []), ['role' => 'assistant', 'content' => 'I do not know Atlantis.']]);
        $this->ask('what did Atlantis get?');
        $this->assertStringContainsString('is not in the list of places', end($seen[1]['messages'])['content']);

        // When the model falls silent, the built-in assistant answers.
        $this->model([]);
        $m = $this->ask('How many saris are in stock?');
        $this->assertSame('rules', $m->data['by']);
        $this->assertStringContainsString('375', $m->text);
        $this->assertNotNull($m->data['note']);
    }

    public function test_nobody_learns_more_than_they_may_see(): void
    {
        $medical = $this->person('manager', ['Mukesh items'], 'medical');
        $this->actingAs($medical);
        $this->assertStringNotContainsString('375', $this->ask('How many saris are in stock?')->text);
        $this->assertStringNotContainsString('Sari', $this->ask('last 5 donations')->text);
        $t = new Tools($medical);
        $this->assertTrue($t->run('stock', ['items' => ['Sari']])['failed']);
        $this->assertStringNotContainsString('Sari', $t->run('names', ['list' => 'items'])['text']);
        $this->assertStringNotContainsString('60', $t->run('report', ['by' => 'destination'])['text']);

        // A worker sees the stock and own entries, not the reports or prices.
        $w = new Tools($this->worker);
        $this->assertSame(['stock', 'entries', 'names', 'guide', 'calculate'], array_column($w->described(), 'name'));
        $this->assertTrue($w->run('report', ['by' => 'item'])['failed']);
        $this->assertTrue($w->run('entries', [])['none']);
        $this->assertStringNotContainsString('Price', $w->run('names', ['list' => 'items'])['text']);
        $this->actingAs($this->worker)->get('/')->assertSee('/assistant');

        // Conversations are private.
        $id = Chat::first()->id;
        $this->get("/assistant/$id")->assertNotFound();
        $this->post('/assistant', ['text' => 'hi', 'chat' => $id])->assertNotFound();
        $this->delete("/assistant/$id")->assertNotFound();
        $this->actingAs($medical)->delete("/assistant/$id")->assertRedirect('/assistant');
        $this->assertNull(Chat::find($id));
    }

    public function test_every_tool_gives_an_answer(): void
    {
        $this->actingAs($this->manager);
        $t = new Tools($this->manager);
        foreach (['report' => ['by' => 'month', 'split_by' => 'item', 'figures' => ['sent', 'value']], 'overview' => ['year' => '2025-26'], 'outlook' => [], 'entries' => ['kind' => 'in', 'search' => 'mask'], 'guide' => ['question' => 'print the gate pass'], 'calculate' => ['expression' => '(125 - 40) / 40 * 100']] as $n => $a) {
            $r = $t->run($n, $a);
            $this->assertArrayNotHasKey('failed', $r, $n);
            $this->assertNotSame('', $r['say'], $n);
        }
        $this->assertSame([212.5, null, null, -6.0], [Sum::of('(125-40)/40*100'), Sum::of('1/0'), Sum::of('2+'), Sum::of('-2*3')]);
        $this->assertSame(['777'], Assistant::unproven('1.3 lakh, 1,25,400 and 777 on 28-12-2026', ['total 1,25,400']));
        // Bad arguments of a model do no harm.
        foreach (array_keys(array_flip(array_column($t->described(), 'name'))) as $n) {
            $this->assertIsString($t->run($n, ['by' => 'x', 'items' => 'Sari', 'from' => '99', 'limit' => -4, 'list' => 'x', 'expression' => 'phpinfo()', 'year' => '1850'])['say'], $n);
        }
    }

    public function test_settings_show_the_state_of_the_model(): void
    {
        $this->model([]);
        $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee('The AI model is ready.');
        $all = ['organisation_en' => 'X', 'next_gate_pass' => 50];
        $this->put('/settings', $all + ['ai_mode' => 'online', 'ai_url' => 'file:///etc/passwd', 'ai_model' => 'a b'])->assertSessionHasErrors(['ai_url', 'ai_model']);
        $this->put('/settings', $all + ['ai_mode' => 'online', 'ai_url' => 'https://ai.example/v1', 'ai_model' => 'big-one'])->assertSessionHasNoErrors();
        $this->get('/settings')->assertSee('The online service is not set up.');
        $this->put('/settings', $all + ['ai_mode' => 'local', 'ai_url' => 'https://ai.example/v1', 'ai_model' => 'big-one'])->assertSessionHasNoErrors();
        $this->assertSame([Model::LOCAL, Model::LOCAL_MODEL], [(new Model)->url, (new Model)->name]);
        $this->put('/settings', $all + ['ai_mode' => 'off'])->assertSessionHasNoErrors();
        $this->get('/settings')->assertSee('The AI model is switched off.');
        $this->assertFalse((new Model)->ready());
    }
}
