<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Services\Chat\Dataset;
use App\Services\Chat\Python;
use Illuminate\Support\Facades\Cache;
use Tests\RegisterTestCase;

/** Needs ai/venv, or AI_PYTHON with the path of a Python that has the libraries of ai/requirements.txt. */
class PythonChatTest extends RegisterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\Setting::put('approval', '0');
        $this->receive(500, '2025-05-01');
        $this->receive(300, '2025-05-01', 'mask');
        foreach ([['sari', 40, '2025-06-10', 'Babina'], ['sari', 25, '2026-06-10', 'Babina'], ['mask', 90, '2026-07-01', 'Lalitpur'], ['sari', 60, '2026-08-01', 'Lalitpur']] as [$c, $q, $d, $p]) {
            $this->stock()->approveIssue($this->stock()->saveIssue(null, ['issued_on' => $d, 'destination_id' => $this->place($p)->id], [['item_id' => $this->item($c)->id, 'quantity' => $q]], true), null);
        }
        Cache::flush();
        app()->instance('chat.python', true);
    }

    private function python(): void
    {
        Python::path() || $this->markTestSkipped('Python is not set up.');
        $this->assertSame('ok', Python::status()[0], (string) Python::status()[1]);
    }

    private function ask(string $q, ?Chat $chat = null): ChatMessage
    {
        $r = $this->post('/assistant', ['text' => $q] + ($chat ? ['chat' => $chat->id] : []))->assertOk();
        $lines = array_map(fn ($l) => json_decode($l, true), array_filter(explode("\n", $r->streamedContent())));
        $this->assertArrayHasKey('done', end($lines));

        return ChatMessage::where('role', 'answer')->latest('id')->first();
    }

    public function test_it_knows_who_asks_and_offers_questions(): void
    {
        $this->python();
        $this->actingAs($this->manager);
        $m = $this->ask('who am i');
        $this->assertStringContainsString($this->manager->name, $m->text);
        $this->assertStringContainsString($this->manager->role->name, $m->text);
        $this->assertStringContainsString(config('app.version'), $this->ask('which version is this')->text);
        $this->assertStringContainsString('Only the admin', $this->ask('when was the last backup')->text);

        $m = $this->ask('asdfgh');
        $this->assertTrue($m->data['pick']);
        $this->assertNotEmpty($m->data['next']);
        $this->get('/assistant/'.$m->chat_id)->assertOk()->assertSee('data-try', false)->assertSee($m->data['next'][0]);
        // A number takes one of them
        $this->assertNotSame($m->text, $this->ask('1', Chat::find($m->chat_id))->text);
    }

    public function test_python_answers_and_goes_on(): void
    {
        $this->python();
        $this->actingAs($this->manager);
        $m = $this->ask('How many saris are in stock?');
        $this->assertSame('python', $m->data['by']);
        $this->assertStringContainsString('375', $m->text);
        $this->assertStringContainsString('210', $this->ask('and mask?', Chat::first())->text);

        $m = $this->ask('babina ko pichle saal kitni sari di');
        $this->assertStringContainsString('40 नग', $m->text);
        $this->assertStringContainsString('25', $this->ask('is saal?', Chat::latest('id')->first())->text);

        // The last answer counts, not the first one of the conversation.
        $this->assertStringContainsString('60', $this->ask('aur lalitpur?', Chat::latest('id')->first())->text);

        $m = $this->ask('compare Babina and Lalitpur');
        $this->assertStringContainsString('150', $m->text);
        $this->assertStringContainsString('<svg', $m->data['sources'][0]['chart']);
        $this->get('/assistant/'.$m->chat_id)->assertOk()->assertSee('Figures from the register')->assertSee('Worked out from the entries');

        $m = $this->ask('last 2 entries');
        $this->assertCount(2, $m->data['sources'][0]['table']['rows']);
        $this->get($m->data['sources'][0]['table']['rows'][0]['url'])->assertOk()->assertSee('Lalitpur');
        $this->assertStringContainsString('I cannot answer this', $this->ask('what is the capital of France?')->text);
        $m = $this->ask('what is a gate pass?');
        $this->assertSame('talk', $m->data['by']);
        $this->assertStringContainsString('goes with the goods', $m->text);
        $this->assertStringContainsString('Print gate pass', $this->ask('tell me more', Chat::find($m->chat_id))->text);
        $m = $this->ask('how are you?');
        $this->assertSame('talk', $m->data['by']);
        $this->get('/assistant/'.$m->chat_id)->assertOk()->assertDontSee('Worked out from the entries');
        $this->assertStringContainsString('Suggestions for', $this->ask('where the donation can be done in coming month')->text);
        $this->assertStringContainsString('only read', $this->ask('delete the last entry')->text);
    }

    public function test_python_gets_only_what_the_user_may_see(): void
    {
        $u = $this->person('manager', ['Mukesh items'], 'few');
        $t = (new Dataset($u))->tables();
        $this->assertSame(['Mask'], array_values(array_unique(array_column($t['sent']['rows'], 6))));
        $this->assertNotContains('Sari', array_column($t['names']['rows'], 1));

        $t = (new Dataset($this->worker))->tables();
        $this->assertSame([], $t['sent']['rows'], 'a worker sees only the own entries');
        $this->assertArrayNotHasKey('prices', $t);
        $this->assertSame([null], array_unique([null, ...array_column($t['sent']['rows'], 18)]));

        $t = (new Dataset($this->admin))->tables();
        $this->assertCount(4, $t['sent']['rows']);
        $this->assertSame(215.0, array_sum(array_column($t['sent']['rows'], 15)));
    }

    public function test_python_knows_the_rows_of_the_imported_sheet(): void
    {
        $b = \App\Models\ImportBatch::create(['type' => 'workbook', 'file_name' => 'old.xls', 'status' => 'confirmed']);
        $code = $this->item('sari')->code;
        $row = fn (int $no, string $kind, array $p, string $level = 'ok', bool $use = true) => \App\Models\ImportRow::create(['import_batch_id' => $b->id, 'sheet' => 'plain clothes', 'row_no' => $no, 'kind' => $kind, 'payload' => $p, 'level' => $level, 'include' => $use, 'problem' => $level === 'ok' ? null : json_encode([['Date in the sheet is ":old". Please check.', ['old' => '31-02-2023']]])]);
        $row(3, 'receipt', ['date' => '2023-04-10', 'lines' => [$code => 100]]);
        $row(4, 'issue', ['date' => '2023-04-12', 'lines' => [$code => 130], 'destination' => 'Babina'], 'check');
        $row(21, 'rate', ['code' => $code, 'rate' => 400, 'summary' => ['2023-24' => 150]]);

        $t = (new Dataset($this->manager))->tables();
        $this->assertSame([['old.xls', 'plain clothes', 4, 'sent', '2023-04-12', 'Sari', 130.0, 'Babina', null, 'check', 1, 'Date in the sheet is "31-02-2023". Please check.']], array_slice($t['sheet_rows']['rows'], 1));
        $this->assertSame([['Sari', '2023-24', 150.0, 21, 130.0]], $t['sheet_summary']['rows']);
        $this->assertArrayNotHasKey('sheet_rows', (new Dataset($this->worker))->tables());

        $this->python();
        $this->actingAs($this->manager);
        $this->assertStringContainsString('tab "plain clothes", row 4, 12-04-2023, short by 30', $this->ask('where is the issue in the imported sheet')->text);
    }

    public function test_without_python_the_built_in_assistant_answers(): void
    {
        config(['services.ai.python' => '/no/such/python']);
        $this->assertSame('missing', Python::status()[0]);
        $this->actingAs($this->manager);
        $m = $this->ask('How many saris are in stock?');
        $this->assertSame('rules', $m->data['by']);
        $this->assertStringContainsString('375', $m->text);
        $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee('The Python assistant is not installed');

        // A program that is there but does not work is said to be broken, and the question is still answered.
        config(['services.ai.python' => PHP_BINARY]);
        $this->assertSame('broken', Python::status()[0]);
        $this->actingAs($this->manager);
        $this->assertSame('rules', $this->ask('How many saris are in stock?')->data['by']);
    }
}
