<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedByItems;
use Illuminate\Database\Eloquent\Model;

class Receipt extends Model
{
    use LogsActivity, ScopedByItems;

    use Concerns\HasPhotos;

    public const TYPES = ['purchase', 'return', 'opening'];

    protected $fillable = ['received_on', 'type', 'supplier_id', 'destination_id', 'invoice_no', 'bill_date', 'remark', 'attachment', 'status', 'cancel_reason', 'created_by', 'cancelled_by', 'import_batch_id', 'department_id'];

    protected $casts = ['received_on' => 'date:Y-m-d', 'bill_date' => 'date:Y-m-d'];

    public function lines()
    {
        return $this->hasMany(ReceiptLine::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function destination()
    {
        return $this->belongsTo(Destination::class);
    }

    /** The entry of goods sent that belongs to it, when the goods were given away directly. */
    public function donation()
    {
        return $this->hasOne(Issue::class, 'receipt_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Entries brought in from a file were not typed by the person who imported them. */
    public function enteredBy(): ?string
    {
        return $this->import_batch_id ? __('Imported by :name', ['name' => $this->creator?->name]) : $this->creator?->name;
    }

    /** Bought goods must name the party; older entries may not. */
    public function partyMissing(): bool
    {
        return $this->type === 'purchase' && ! $this->supplier_id && ! $this->donation;
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
