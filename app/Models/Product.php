<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'products';

    protected $primaryKey = 'id';

    protected $fillable = [
        'name',
        'category_id',
        'currency_id',
        'unit_id',
        'barcode',
        'description',
        'model',
        'latin_name',
        'manufacturer',
        'origin_country',
        'net_weight',
        'stand_weight',
        'load_weight',
        'length',
        'width',
        'height',
        'max_quantity',
        'min_quantity',
        'quantity_modification',
        'created_by',
        'update_history',
    ];

    protected $hidden = [
        'updated_at',
        'deleted_at',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($product) {
            $product->code =
            static::withTrashed()->max('id') + 1;

            $category = Category::find($product->category_id);
            $product->currency_id = $category->currency_id;
        });

        static::updating(function ($product) {
            $category = Category::find($product->category_id);
            $product->currency_id = $category->currency_id;
        });
 
        static::created(function ($product) {
            $PriceTypes = PriceType::get();
          if($PriceTypes)
          {
            foreach($PriceTypes as $PriceType)
            {
                Price::create([
                'product_id'=> $product->id,
                'price_type_id'=> $PriceType->id,
                'value'=>0,
                'created_by' => $product->created_by,
                ]);
            }
          }

          
        });
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function price()
    {
        return $this->hasMany(Price::class);
    }

    public function orders()
    {
        return $this->belongsToMany(Order::class, 'order_products', 'product_id', 'order_id')
            ->withPivot('quantity', 'note');
    }

    public function purchaseInvoices()
    {
        return $this->belongsToMany(
            PurchaseInvoice::class,
            'purchase_invoice_products',
            'product_id',
            'purchase_invoice_id'
        )
            ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note');
    }

    public function returnPurchaseInvoices()
    {
        return $this->belongsToMany(
            ReturnPurchaseInvoice::class,
            'return_purchase_invoice_products',
            'product_id',
            'return_purchase_invoice_id'
        )
            ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note');
    }

    public function saleInvoices()
    {
        return $this->belongsToMany(
            SaleInvoice::class,
            'sale_invoice_products',
            'product_id',
            'sale_invoice_id'
        )
            ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note');
    }

    public function returnSaleInvoices()
    {
        return $this->belongsToMany(
            ReturnSaleInvoice::class,
            'return_sale_invoice_products',
            'product_id',
            'return_sale_invoice_id'
        )
            ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note');
    }

    public function offerPrices()
    {
        return $this->belongsToMany(
            offerPrice::class,
            'offer_price_products',
            'product_id',
            'offer_price_id',
        )
            ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note', 'products_group_id');
    }

    public function storehouseEqualities()
    {
        return $this->belongsToMany(
            StorehouseEquality::class,
            'storehouse_equality_products',
            'product_id',
            'storehouse_equality_id'
        )
            ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note');
    }

    public function firstTermInvoices()
    {
        return $this->belongsToMany(
            FirstTermInvoice::class,
            'first_term_invoice_products',
            'product_id',
            'first_term_invoice_id'
        )
            ->withPivot('price', 'quantity', 'percent_discount', 'net_price', 'note');
    }

    public function productsGroups()
    {
        return $this->belongsToMany(
            ProductsGroup::class,
            'products_group_products',
            'product_id',
            'products_group_id'
        )
            ->withPivot( 'quantity', 'note');
    }


    public function projectOrders()
    {
        return $this->belongsToMany(ProjectOrder::class, 'project_order_products', 'product_id', 'project_order_id')
        ->withPivot('quantity', 'note');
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
}
