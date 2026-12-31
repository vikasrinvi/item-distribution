<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedByItems;
use Illuminate\Database\Eloquent\Model;

class Issue extends Model
{
    use LogsActivity, ScopedByItems;

    use Concerns\HasPhotos;

    public const DISPATCH = ['pending', 'dispatched', 'delivered'];

    public const STATUSES = ['draft', 'submitted', 'approved', 'rejected', 'cancelled'];

    protected $fillable = ['gate_pass_no', 'issued_on', 'destination_id', 'requested_by', 'received_by', 'remark', 'status', 'reason', 'created_by', 'approved_by', 'approved_at', 'cancelled_by', 'import_batch_id', 'department_id', 'vehicle_id', 'driver_id', 'dispatch_status', 'dispatched_on', 'delivered_on', 'delivery_note', 'receipt_id'];

    protected $attributes = ['status' => 'draft'];

    protected $casts = ['issued_on' => 'date:Y-m-d', 'approved_at' => 'datetime', 'dispatched_on' => 'date:Y-m-d', 'delivered_on' => 'date:Y-m-d'];

    public function lines()
    {
        return $this->hasMany(IssueLine::class);
    }

    public function destination()
    {
        return $this->belongsTo(Destination::class);
    }

    /** The entry of goods received that was made with it, when the goods were given away directly. */
    public function source()
    {
        return $this->belongsTo(Receipt::class, 'receipt_id');
    }

    /** Goods of a direct donation come in and go out together, so the stock in between does not limit them. */
    public function isPaired(): bool
    {
        return $this->receipt_id && $this->source()->value('status') === 'posted';
    }

    public function requester()
    {
        return $this->belongsTo(Person::class, 'requested_by');
    }

    public function receiver()
    {
        return $this->belongsTo(Person::class, 'received_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Entries brought in from a file were not typed by the person who imported them. */
    public function issuedBy(): ?string
    {
        return $this->import_batch_id ? __('Imported by :name', ['name' => $this->creator?->name]) : $this->creator?->name;
    }

    /** The person who checked and approved it; the old register did not record one. */
    public function reviewedBy(): ?string
    {
        if ($this->import_batch_id) {
            return __('Not recorded');
        }

        return in_array($this->status, ['approved', 'cancelled'], true) ? $this->approver?->name : null;
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function driver()
    {
        return $this->belongsTo(Driver::class);
    }

    public function editable(): bool
    {
        return in_array($this->status, ['draft', 'submitted', 'rejected'], true);
    }
}
