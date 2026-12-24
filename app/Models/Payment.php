<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
	protected $table = 'payments';
	protected $primaryKey = 'PaymentId';
	public $timestamps = false;

	protected $casts = [
		'OrderId' => 'int', // Đã thêm
		'TicketId' => 'int',
		'Amount' => 'float',
		'PaymentDate' => 'datetime',
		'CreatedAt' => 'datetime',
		'UpdatedAt' => 'datetime',
		'CreatedBy' => 'int',
		'UpdatedBy' => 'int'
	];

	protected $fillable = [
		'OrderId', 
		'TicketId',
		'Amount',
		'PaymentMethod',
		'PaymentStatus',
		'PaymentDate',
		'Status',
		'CreatedAt',
		'UpdatedAt',
		'CreatedBy',
		'UpdatedBy'
	];

	// Auto set các giá trị thời gian khi tạo mới
    protected static function booted()
    {
        static::creating(function ($payment) {
            if (empty($payment->PaymentDate)) $payment->PaymentDate = Carbon::now();
            if (empty($payment->CreatedAt)) $payment->CreatedAt = Carbon::now();
            if (empty($payment->UpdatedAt)) $payment->UpdatedAt = Carbon::now();
        });

        static::updating(function ($payment) {
            $payment->UpdatedAt = Carbon::now();
        });
    }

	public function ticket()
	{
		return $this->belongsTo(Ticket::class, 'TicketId');
	}

	public function user()
	{
		return $this->belongsTo(User::class, 'UpdatedBy');
	}

	public function order()
    {
        return $this->belongsTo(Order::class, 'OrderId', 'OrderId');
    }
}