<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\ScopedByItems;
use Illuminate\Database\Eloquent\Model;

class Receipt extends Model
{
    use LogsActivity, ScopedByItems;

    public const TYPES = ['purchase', 'return', 'opening'];

    protected $fillable = ['received_on', 'type', 'supplier_id', 'destination_id', 'invoice_no', 'remark', 'attachment', 'status', 'cancel_reason', 'created_by', 'cancelled_by', 'import_batch_id', 'department_id'];

    protected $casts = ['received_on' => 'date:Y-m-d'];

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

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
