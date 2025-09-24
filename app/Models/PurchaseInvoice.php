<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Tymon\JWTAuth\Claims\Custom;

class PurchaseInvoice extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'purchase_invoices';

    protected $primaryKey = 'id';

    protected $fillable = [
        'date',
        'status',
        'type',
        'stock_exchange',
        'delivery_place',
        'shipping_office',
        'note',
        'percent_discount',
        'const_discount',
        'total_net_price',
        'total_net_price_name',
        'pdf_path',
        'supplier_id',
        'customer_id',
        'box_id',
        'price_type_id',
        'currency_id',
        'storehouse_id',
        'tathbeet_id',
        'project_id',
        'branch_id',
        'created_by',
        'update_history',
        'is_finished',
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($purchaseInvoice) {
            $purchaseInvoice->code = static::withTrashed()->max('id') + 1;

        });
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }
    
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function box()
    {
        return $this->belongsTo(Box::class);
    }

    public function priceType()
    {
        return $this->belongsTo(PriceType::class);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function storehouse()
    {
        return $this->belongsTo(Storehouse::class);
    }

    public function tathbeet()
    {
        return $this->belongsTo(Tathbeet::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'purchase_invoice_products', 'purchase_invoice_id', 'product_id')
            ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note');
    }

    public function exchanges(): MorphMany
    {
        return $this->morphMany(InvoicesExchange::class, 'invoicesable');
    }

    public function notificationLogs(): MorphMany
    {
        return $this->morphMany(NotificationsLog::class, 'notifiable');
    }

    public function convertedToSale()
    {
        return $this->morphOne(ConvertedToSale::class, 'convertible');
    }

    public function convertedFrom()
    {
        return $this->hasOne(ConvertedToPurchase::class);
    }

    public function expensesBonds()
    {
        return $this->hasMany(ExpensesBond::class);
    }

    public function customsData()
    {
        return $this->hasMany(CustomsData::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getUpdateHistoryAttribute($value)
    {
        $updateHistory = json_decode($value, true) ?? [];
        foreach ($updateHistory as &$history) {
            $user = User::find($history['user_id']);
            $history['user_full_name'] = $user->first_name . ' ' . $user->last_name;
        }
        return $updateHistory;
    }

    public function setUpdateHistoryAttribute($value)
    {
        $this->attributes['update_history'] = json_encode($value);
    }

    public function files()
    {
        return $this->hasMany(PurchaseInvoiceFile::class);
    }
}
