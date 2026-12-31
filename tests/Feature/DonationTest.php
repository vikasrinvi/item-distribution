<?php

namespace Tests\Feature;

use App\Exceptions\RegisterException;
use App\Models\Destination;
use App\Models\Issue;
use App\Models\Photo;
use App\Models\Receipt;
use App\Models\Setting;
use App\Services\BackupService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\RegisterTestCase;

/** Bulk entry, goods given away directly, and photos. */
class DonationTest extends RegisterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('approval', '0');
    }

    private function bulk(string $kind, array $rows, array $head = [])
    {
        return $this->post("/bulk/$kind", $head + ['date' => '2026-12-20', 'rows' => json_encode($rows)]);
    }

    private function balance(string $code = 'sari'): float
    {
        return $this->stock()->balance($this->item($code)->id);
    }

    public function test_a_direct_donation_is_received_and_sent_at_once(): void
    {
        $this->receive(5, '2026-12-25');
        $this->actingAs($this->manager);
        $this->get('/bulk/donate')->assertOk()->assertSee('Donate directly')->assertSee('To whom');
        $this->bulk('donate', [['item' => 'Sari', 'quantity' => '40'], ['item' => 'Blanket', 'quantity' => '10']], ['place' => 'Camp at Orchha', 'remark' => 'Winter camp', 'handed_over' => 1])->assertSessionHas('done')->assertRedirect();
        $i = Issue::firstOrFail();
        $r = $i->source;
        $this->assertSame(['approved', 'delivered', 'posted', '2026-12-20', '2026-12-20', 'Camp at Orchha', 'Winter camp'], [$i->status, $i->dispatch_status, $r->status, $i->issued_on->toDateString(), $r->received_on->toDateString(), $i->destination->name_en, $i->remark]);
        $this->assertSame([40.0, 10.0], $r->lines()->orderBy('id')->pluck('quantity')->all());
        // Nothing had to be there before, and nothing is left over.
        $this->assertSame([5.0, 0.0], [$this->balance(), $this->balance('blanket_plain')]);
        $this->get("/issues/$i->id")->assertOk()->assertSee('Direct donation');
        $this->get("/receipts/$r->id")->assertOk()->assertSee('Given on the same day')->assertDontSee('The party of this entry is missing');
        $this->get('/issues?direct=1')->assertOk()->assertSee('Camp at Orchha');
        $this->get('/receipts?missing=1')->assertDontSee('<td>Blanket', false);

        // A correction of the goods sent changes both sides, on a new date as well.
        $l = $i->lines()->orderBy('id')->get();
        $this->put("/issues/$i->id/correct", ['issued_on' => '2026-12-18', 'destination_id' => $i->destination_id, 'line' => [['id' => $l[0]->id, 'item_id' => $l[0]->item_id, 'quantity' => 70], ['id' => $l[1]->id, 'item_id' => $this->item('coat')->id, 'quantity' => 3]]])->assertSessionHasNoErrors()->assertSessionHas('done');
        $this->assertSame([[70.0, 3.0], '2026-12-18'], [$r->lines()->orderBy('id')->pluck('quantity')->all(), $r->fresh()->received_on->toDateString()]);
        $this->assertSame([5.0, 0.0, 0.0], [$this->balance(), $this->balance('blanket_plain'), $this->balance('coat')]);
        $this->assertSame(0.0, $this->stock()->balance($this->item()->id, '2026-12-24'));

        // The goods received cannot be taken away on their own; the party can still be added.
        foreach ([fn () => $this->stock()->cancelReceipt($r->fresh(), 'x', null), fn () => $this->stock()->amend($r->fresh(), ['received_on' => '2026-12-18'], [['item_id' => $this->item()->id, 'quantity' => 1]])] as $try) {
            try {
                $try();
                $this->fail('must be refused');
            } catch (RegisterException) {
            }
        }
        $lines = $r->lines()->get()->map(fn ($l) => ['id' => $l->id, 'item_id' => $l->item_id, 'quantity' => $l->quantity])->all();
        $this->put("/receipts/$r->id", ['received_on' => '2026-12-18', 'new_party' => 'Savita Ji', 'line' => $lines])->assertSessionHas('done');
        $this->assertSame('Savita Ji', $r->fresh()->supplier->name_en);

        $this->post("/issues/$i->id/cancel", ['reason' => 'twice'])->assertSessionHas('done');
        $this->assertSame(['cancelled', 'cancelled', 5.0, 0.0], [$i->fresh()->status, $r->fresh()->status, $this->balance(), $this->balance('coat')]);
    }

    public function test_a_direct_donation_waits_for_approval_when_that_step_is_on(): void
    {
        Setting::put('approval', '1');
        $this->actingAs($this->worker);
        $this->bulk('donate', [['item' => 'Sari', 'quantity' => '40']], ['place' => 'Lalitpur'])->assertRedirect('/my-entries');
        $i = Issue::firstOrFail();
        $this->assertSame('submitted', $i->status);
        // The worker corrects it before the manager looks; the goods received follow.
        $this->put("/issues/$i->id", ['issued_on' => '2026-12-20', 'destination_id' => $i->destination_id, 'quantity' => [$this->item()->id => 55]])->assertSessionHasNoErrors();
        $this->assertSame(55.0, (float) $i->source->lines()->value('quantity'));
        $this->actingAs($this->manager)->post("/issues/$i->id/approve")->assertSessionHas('done');
        $this->assertSame(['approved', 0.0], [$i->fresh()->status, $this->balance()]);
    }

    public function test_bulk_dispatch_groups_rows_and_respects_the_stock(): void
    {
        $this->receive(50, '2026-12-01');
        $this->receive(20, '2026-12-01', 'mask');
        $this->actingAs($this->manager);
        $this->get('/bulk/dispatch')->assertOk()->assertSee('Plain clothes');
        $this->bulk('dispatch', [['item' => 'Sari', 'quantity' => '60']], ['place' => 'Lalitpur'])->assertSessionHas('error', 'Only 50 Sari available.');
        $this->bulk('dispatch', [['item' => 'Sari', 'quantity' => '6'], ['item' => 'Mask', 'quantity' => '']])->assertSessionHas('bulk_wrong', fn ($w) => array_map('array_keys', $w) === [['place'], ['place', 'quantity']]);
        $this->assertSame(0, Issue::count());
        $this->postJson('/bulk/dispatch', ['date' => '2026-12-20', 'rows' => json_encode([['item' => 'Umbrella', 'quantity' => 1]]), 'place' => 'Lalitpur'])->assertStatus(422)->assertJsonPath('wrong.0.item', 'This item is not in your list.');
        $this->postJson('/bulk/dispatch', ['date' => '2026-12-20', 'place' => 'Lalitpur', 'rows' => json_encode([['item' => 'Sari', 'quantity' => 10], ['item' => 'Mask', 'quantity' => 5], ['item' => 'साड़ी', 'quantity' => 7, 'place' => 'Babina'], ['item' => 'Sari', 'quantity' => 1, 'date' => '2026-12-22']])])
            ->assertOk()->assertJsonStructure(['url']);
        $this->assertSame([3, 32.0, 15.0], [Issue::count(), $this->balance(), $this->balance('mask')]);
        $this->assertSame([2, 1, 1], Issue::withCount('lines')->orderBy('id')->pluck('lines_count')->all());
    }

    public function test_bulk_needs_the_permissions_and_only_known_names_without_the_right_to_add(): void
    {
        $this->actingAs($this->viewer);
        foreach (['add', 'dispatch', 'donate'] as $k) {
            $this->get("/bulk/$k")->assertForbidden();
            $this->bulk($k, [['item' => 'Sari', 'quantity' => 1]])->assertForbidden();
        }
        $this->get('/')->assertDontSee('Donate directly');
        $this->actingAs($this->person('store_keeper', ['Plain clothes'], 'keeper'));
        $this->bulk('donate', [['item' => 'Sari', 'quantity' => 1]], ['place' => 'Nowhere', 'party' => 'Nobody'])->assertSessionHas('bulk_wrong', fn ($w) => array_keys($w[0]) === ['party', 'place']);
        $this->bulk('donate', [['item' => 'Mask', 'quantity' => 1]], ['place' => 'Lalitpur'])->assertSessionHas('bulk_wrong', fn ($w) => array_keys($w[0]) === ['item']);
        $this->assertSame([0, 0], [Receipt::count(), Destination::where('name_en', 'Nowhere')->count()]);
        $this->actingAs($this->manager)->bulk('add', [['item' => 'Sari', 'quantity' => 9]], ['type' => 'opening'])->assertSessionHas('done');
        $this->assertSame(['opening', null], [Receipt::first()->type, Receipt::first()->supplier_id]);
    }

    public function test_photos_belong_to_entries_and_names_and_follow_their_rights(): void
    {
        Storage::fake('local');
        $jpg = fn ($n = 'a.jpg') => UploadedFile::fake()->image($n, 40, 30);
        $this->actingAs($this->manager);
        $this->bulk('donate', [['item' => 'Sari', 'quantity' => 1], ['item' => 'Sari', 'quantity' => 1, 'place' => 'Babina']], ['place' => 'Lalitpur', 'photos' => [$jpg(), $jpg('b.png')]])->assertSessionHas('done');
        // Two donations made together share the two files.
        $this->assertSame([4, 2], [Photo::count(), count(Storage::disk('local')->files('attachments'))]);
        [$one, $two] = Issue::orderBy('id')->get();
        $this->get("/issues/$one->id")->assertSee('/photos/'.$one->photos()->first()->id, false);
        $this->get('/photos/'.$one->photos()->first()->id)->assertOk();
        $this->delete('/photos/'.$one->photos()->first()->id)->assertSessionHas('done');
        $this->assertCount(2, Storage::disk('local')->files('attachments'));
        $this->delete('/photos/'.$two->photos()->first()->id)->assertSessionHas('done');
        $this->assertCount(1, Storage::disk('local')->files('attachments'));

        $this->post("/photos/issues/$one->id", ['photos' => [UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml')]])->assertSessionHasErrors(['photos.0' => 'Only photos (JPG, PNG, WebP) and PDF files up to 8 MB can be added.']);
        $sari = $this->item();
        $this->post("/photos/items/$sari->id", ['photos' => [$jpg()]])->assertSessionHas('done');
        $this->get('/lists/items')->assertOk()->assertSee('class="thumb"', false);
        $this->get('/bulk/add')->assertOk()->assertSee('photos\/'.$sari->photos()->value('id'), false);
        $this->post('/lists/destinations', ['name_en' => 'Orchha', 'type' => 'town', 'is_active' => 1, 'photos' => [$jpg()]])->assertSessionHasNoErrors();
        $this->assertSame(1, Destination::where('name_en', 'Orchha')->first()->photos()->count());
        $this->post('/corrections', ['corrected_on' => '2026-12-28', 'item_id' => $sari->id, 'counted_quantity' => 4, 'reason' => 'count', 'photos' => [$jpg()]])->assertSessionHasNoErrors();
        $this->get('/corrections')->assertSee('class="thumb"', false);

        // Another department sees neither the entry's photo nor the item's; a viewer sees but cannot change.
        $pic = $one->photos()->first();
        $this->actingAs($this->person('manager', ['Mukesh items'], 'medical'))->get("/photos/$pic->id")->assertForbidden();
        $this->get('/photos/'.$sari->photos()->value('id'))->assertForbidden();
        $this->post("/photos/items/$sari->id", ['photos' => [$jpg()]])->assertForbidden();
        $this->actingAs($this->viewer)->get("/photos/$pic->id")->assertOk();
        $this->delete("/photos/$pic->id")->assertForbidden();
        $this->post('/photos/nothing/1')->assertNotFound();
    }

    public function test_delivery_takes_a_photo_as_proof(): void
    {
        Storage::fake('local');
        $this->receive(50);
        $i = $this->stock()->approveIssue($this->send(5), null);
        $this->actingAs($this->manager);
        $this->put("/dispatch/$i->id", ['step' => 'dispatch', 'dispatched_on' => '2026-12-12']);
        $this->put("/dispatch/$i->id", ['step' => 'deliver', 'delivered_on' => '2026-12-13', 'photos' => [UploadedFile::fake()->image('proof.jpg')]])->assertSessionHas('done');
        $this->assertSame(1, $i->photos()->count());
        $this->get('/dispatch?status=delivered')->assertOk()->assertSee('class="thumb"', false);
    }

    public function test_old_files_and_backups_keep_their_photos(): void
    {
        $r = $this->receive(5);
        DB::table('receipts')->where('id', $r->id)->update(['attachment' => 'attachments/old-bill.pdf']);
        Photo::fromAttachments();
        Photo::fromAttachments();
        $this->assertSame(['attachments/old-bill.pdf'], $r->photos()->pluck('path')->all());
        $file = app(BackupService::class)->make('test')['file'];
        Photo::query()->delete();
        app(BackupService::class)->restore($file);
        unlink($file);
        $this->assertSame(1, Photo::count());
    }
}
