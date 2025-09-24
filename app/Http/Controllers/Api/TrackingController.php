<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Constants\OrderDeliveryTypes;
use App\Http\Controllers\Controller;
use App\Models\InternalOrder;
use App\Models\Order;
use App\Models\Unit;
use App\Traits\ApiResponseTrait;
use App\Traits\NotificationsTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;


class TrackingController extends Controller
{
    use ApiResponseTrait, NotificationsTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Tracking View Finished Orders', ['only' => ['finishedOrders']]);
        $this->middleware('permission:Tracking View Unfinished Orders', ['only' => ['unfinishedOrders']]);
        $this->middleware('permission:Tracking Deliver Order', ['only' => ['deliverOrder']]);
        $this->middleware('permission:Tracking View Finished Internal Orders', ['only' => ['finishedInternalOrders']]);
        $this->middleware('permission:Tracking View Unfinished Internal Orders', ['only' => ['unfinishedInternalOrders']]);
    }

    /**
     * استعلام لاسترداد الطلبات المكتملة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function finishedOrders(Request $request)
    {
        // استلام قيم البحث من الطلب
        $searchCode = $request->input('code'); // رمز البحث
        $searchDate = $request->input('date'); // تاريخ البحث
        $searchCustomer = $request->input('customer'); // اسم العميل للبحث
        $searchCustomerCode = $request->input('customer_code'); // رمز العميل للبحث
        $searchSupplier = $request->input('supplier'); // اسم المورد للبحث
        $searchSupplierCode = $request->input('supplier_code'); // رمز المورد للبحث

        // استعلام لجلب الطلبات المكتملة
        $query = Order::select('id', 'code', 'checked')
            ->selectRaw('IF(customer_id IS NULL, 0, 1) as with_customer') // إضافة حقل جديد لتحديد ما إذا كان الطلب مرتبطًا بعميل
            ->selectRaw('IF(shipping_office IS NULL, 0, 1) as with_shipping_office') // إضافة حقل جديد لتحديد ما إذا كان الطلب مرتبطًا بمكتب الشحن
            ->where('checked', true) // تحديد الطلبات المفحوصة
            ->where(function ($q) {
                $q->whereHas('convertedToPurchase'); // التحقق مما إذا كانت الطلبات قد تم تحويلها إلى مشتريات
                $q->where(function ($subQuery) {
                    $subQuery->whereDoesntHave('customer')->orWhereHas('convertedToPurchase.purchaseInvoice.convertedToSale'); // التحقق مما إذا كانت الطلبات غير مرتبطة بعميل أو قد تم تحويلها إلى مبيعات
                })
                    ->where(function ($subQuery) {
                        // الشرط الأول: يجب أن يحتوي الطلب على تسليمين (مكتب الشحن والعميل)
                        $subQuery->where(function ($query) {
                            $query->whereNotNull('customer_id') // التأكد من أن الطلب مرتبط بعميل
                                ->whereNotNull('shipping_office') // التأكد من أن الطلب مرتبط بمكتب الشحن
                                ->whereHas('delivery', function ($deliveryQuery) {
                                    $deliveryQuery->where('type', OrderDeliveryTypes::SHIPPING_OFFICE); // التحقق من وجود تسليم من مكتب الشحن
                                })
                                ->whereHas('delivery', function ($deliveryQuery) {
                                    $deliveryQuery->where('type', OrderDeliveryTypes::CUSTOMER); // التحقق من وجود تسليم من العميل
                                });
                        })
                            // الشرط الثالث: تسليم واحد من العميل فقط
                            ->orWhere(function ($query) {
                                $query->whereNotNull('customer_id') // التأكد من أن الطلب مرتبط بعميل
                                    ->whereNull('shipping_office') // التأكد من عدم وجود مكتب شحن
                                    ->whereHas('delivery', function ($deliveryQuery) {
                                        $deliveryQuery->where('type', OrderDeliveryTypes::CUSTOMER); // التحقق من وجود تسليم من العميل
                                    });
                            })
                            // الشرط الثاني: تسليم واحد من نوع داخلي ويجب أن يتم تحويل الطلب إلى المخزن
                            ->orWhere(function ($query) {
                                $query->whereNull('customer_id') // التأكد من عدم ارتباط الطلب بعميل
                                    ->whereNull('shipping_office') // التأكد من عدم ارتباط الطلب بمكتب الشحن
                                    ->whereHas('delivery', function ($deliveryQuery) {
                                        $deliveryQuery->where('type', OrderDeliveryTypes::INTERNAL); // التحقق من وجود تسليم داخلي
                                    })
                                    ->whereHas('convertedToInStorehouse'); // التحقق من أن الطلب تم تحويله إلى المخزن
                            });
                    });
            });




        // إضافة شروط البحث
        $query->where(function ($q) use ($searchCode, $searchDate, $searchCustomerCode, $searchCustomer, $searchSupplierCode, $searchSupplier) {
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز الطلب
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الطلب
            }
            if (!empty($searchCustomerCode)) {
                $q->whereHas('customer', function ($query) use ($searchCustomerCode) {
                    $query->where('code', 'like', '%' . $searchCustomerCode . '%'); // البحث برمز العميل
                });
            }
            if (!empty($searchSupplierCode)) {
                $q->whereHas('supplier', function ($query) use ($searchSupplierCode) {
                    $query->where('code', 'like', '%' . $searchSupplierCode . '%'); // البحث برمز المورد
                });
            }
            if (!empty($searchCustomer)) {
                $q->whereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم العميل
                });
            }
            if (!empty($searchSupplier)) {
                $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                    $query->where('name', 'like', '%' . $searchSupplier . '%'); // البحث بإسم المورد
                });
            }
        });

        // جلب البيانات مع تحميل العلاقات المرتبطة وترقيم النتائج
        $orders = $query->with(['convertedToPurchase.purchaseInvoice.convertedToSale', 'convertedToInStorehouse', 'delivery.deliveredBy'])
            ->paginate(50);

        foreach ($orders as $order) {
            $convertedToSale = $order->convertedToPurchase->purchaseInvoice->convertedToSale ?? null;
            $order['converted_to_sale'] = $convertedToSale;
            unset($order->convertedToPurchase->purchaseInvoice);
        }

        // إرجاع البيانات بنجاح
        return $this->apiResponse($orders, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * استعلام لاسترداد الطلبات غير المكتملة.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function unfinishedOrders(Request $request)
    {
        // استلام قيم البحث من الطلب
        $searchCode = $request->input('code'); // رمز البحث
        $searchDate = $request->input('date'); // تاريخ البحث
        $searchCustomer = $request->input('customer'); // اسم العميل للبحث
        $searchCustomerCode = $request->input('customer_code'); // رمز العميل للبحث
        $searchSupplier = $request->input('supplier'); // اسم المورد للبحث
        $searchSupplierCode = $request->input('supplier_code'); // رمز المورد للبحث

        // استعلام لجلب الطلبات غير المكتملة
        $query = Order::select('id', 'code', 'checked')
        ->selectRaw('IF(customer_id IS NULL, 0, 1) as with_customer')
        ->selectRaw('IF(shipping_office IS NULL, 0, 1) as with_shipping_office')
        ->where('checked', false)
        ->orWhereDoesntHave('convertedToPurchase')
        ->orWhere(function ($q) {
            $q->whereHas('customer')
            ->whereDoesntHave('convertedToPurchase.purchaseInvoice.convertedToSale'); 
        })
        ->orWhere(function ($subQuery) {
            $subQuery->where(function ($query) {
                $query->whereNotNull('customer_id')
                ->whereNotNull('shipping_office')
                ->whereDoesntHave('delivery',
                    function ($deliveryQuery) {
                        $deliveryQuery->where('type', OrderDeliveryTypes::SHIPPING_OFFICE);
                    }
                )
                ->orWhereDoesntHave('delivery', function ($deliveryQuery) {
                    $deliveryQuery->where('type', OrderDeliveryTypes::CUSTOMER);
                });
            })
                ->orWhere(function ($query) {
                    $query->whereNull('customer_id')
                        ->whereNull('shipping_office')
                        ->whereDoesntHave('delivery',
                            function ($deliveryQuery) {
                                $deliveryQuery->where('type', OrderDeliveryTypes::INTERNAL);
                            }
                        )
                        ->orWhereDoesntHave('convertedToInStorehouse');
                })
                ->orWhere(function ($query) {
                    $query->whereNotNull('customer_id')
                    ->whereNull('shipping_office')
                    ->whereDoesntHave('delivery',
                        function ($deliveryQuery) {
                            $deliveryQuery->where('type', OrderDeliveryTypes::CUSTOMER);
                        }
                    );
                });
        })
            ->where(function ($subQuery) {
                $subQuery->whereNot(function ($query) {
                    $query->where('checked', true)
                        ->whereHas('convertedToPurchase')
                        ->where(function ($finishedSubQuery) {
                            $finishedSubQuery->whereNotNull('customer_id')
                            ->whereNotNull('shipping_office')
                            ->whereHas('delivery', function ($deliveryQuery) {
                                $deliveryQuery->where('type', OrderDeliveryTypes::SHIPPING_OFFICE);
                            })
                                ->whereHas('delivery', function ($deliveryQuery) {
                                    $deliveryQuery->where('type', OrderDeliveryTypes::CUSTOMER);
                                })
                                ->orWhere(function ($query) {
                                    $query->whereNotNull('customer_id')
                                    ->whereNull('shipping_office')
                                    ->whereHas('delivery', function ($deliveryQuery) {
                                        $deliveryQuery->where('type', OrderDeliveryTypes::CUSTOMER);
                                    });
                                })
                                ->orWhere(function ($query) {
                                    $query->whereNull('customer_id')
                                    ->whereNull('shipping_office')
                                    ->whereHas('delivery', function ($deliveryQuery) {
                                        $deliveryQuery->where('type', OrderDeliveryTypes::INTERNAL);
                                    })
                                        ->whereHas('convertedToInStorehouse');
                                });
                        });
                });
            });

        // إضافة شروط البحث
        $query->where(function ($q) use ($searchCode, $searchDate, $searchCustomerCode, $searchCustomer, $searchSupplierCode, $searchSupplier) {
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%'); // البحث برمز الطلب
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%'); // البحث بتاريخ الطلب
            }
            if (!empty($searchCustomerCode)) {
                $q->whereHas('customer', function ($query) use ($searchCustomerCode) {
                    $query->where('code', 'like', '%' . $searchCustomerCode . '%'); // البحث برمز العميل
                });
            }
            if (!empty($searchSupplierCode)) {
                $q->whereHas('supplier', function ($query) use ($searchSupplierCode) {
                    $query->where('code', 'like', '%' . $searchSupplierCode . '%'); // البحث برمز المورد
                });
            }
            if (!empty($searchCustomer)) {
                $q->whereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%'); // البحث بإسم العميل
                });
            }
            if (!empty($searchSupplier)) {
                $q->whereHas('supplier', function ($query) use ($searchSupplier) {
                    $query->where('name', 'like', '%' . $searchSupplier . '%'); // البحث بإسم المورد
                });
            }
        });

        // جلب البيانات مع تحميل العلاقات المرتبطة وترقيم النتائج
        $orders = $query->with(['convertedToPurchase.purchaseInvoice.convertedToSale', 'convertedToInStorehouse', 'delivery.deliveredBy'])->paginate(50);

        // إرجاع البيانات بنجاح
        return $this->apiResponse($orders, MessageConstants::INDEX_SUCCESS, 200);
    }

    public function deliverOrder(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|exists:orders,id',
            'delivery_type' => 'required|in:1,2',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }
        DB::beginTransaction();
        try {
            $order = Order::find($request['order_id']);
            if (!$order->checked) {
                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
            }
            $type = $request['delivery_type'];
            switch ($type) {
                case OrderDeliveryTypes::SHIPPING_OFFICE:
                    if ($order->delivery) {
                        foreach ($order->delivery as $delivery) {
                            if ($delivery->type == OrderDeliveryTypes::SHIPPING_OFFICE) {
                                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
                            }
                        }
                    }
                    if (empty($order->shipping_office) || empty($order->customer_id))
                        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
                    break;

                case OrderDeliveryTypes::CUSTOMER:
                    if ($order->delivery) {
                        foreach ($order->delivery as $delivery) {
                            if ($delivery->type == OrderDeliveryTypes::CUSTOMER) {
                                return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
                            }
                        }
                    }
                    if (empty($order->customer_id))
                        return $this->apiResponse(null, MessageConstants::QUERY_NOT_EXECUTED, 400);
                    break;
            }

            $order->delivery()->create([
                'type' => $type,
                'delivered_by' => auth()->user()->id
            ]);

            $this->handleOrderNotifications($order, 'deliver');

            DB::commit();
            return $this->apiResponse(null, MessageConstants::QUERY_EXECUTED, 200);
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->apiResponse(null, $e->getMessage(), 500);
        }
    }


    /**
     * استعلام لجلب طلبات التجهيز الداخلية المكتملة .
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function finishedInternalOrders(Request $request)
    {
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCustomer = $request->input('customer');
        $searchCustomerCode = $request->input('customer_code');

        $query = InternalOrder::select('id', 'code', 'prepared')
            ->selectRaw('1 as with_customer')
            ->where('prepared', true)
            ->where(function ($q) {
                $q->whereHas('convertedToSale');
            });

        $query->where(function ($q) use ($searchCode, $searchDate, $searchCustomerCode, $searchCustomer) {
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%');
            }
            if (!empty($searchCustomerCode)) {
                $q->whereHas('customer', function ($query) use ($searchCustomerCode) {
                    $query->where('code', 'like', '%' . $searchCustomerCode . '%');
                });
            }
            if (!empty($searchCustomer)) {
                $q->whereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%');
                });
            }
        });


        $internalOrders = $query->with(['convertedToSale'])->paginate(50);

        return $this->apiResponse($internalOrders, MessageConstants::INDEX_SUCCESS, 200);
    }


    /**
     * عرض طلبات داخلية غير مكتملة بناءً على معايير البحث.
     *
     * تقوم هذه الطريقة بعرض قائمة الطلبات الداخلية غير المكتملة، أي تلك التي لم يتم إعدادها بعد أو التي لم يتم تحويلها إلى بيع.
     * يمكن تصفية النتائج بناءً على المعايير المحددة في الطلب.
     *
     * @param \Illuminate\Http\Request $request بيانات الطلب التي تحتوي على معايير البحث مثل الكود، التاريخ، اسم الزبون، وكود الزبون.
     * @return \Illuminate\Http\Response استجابة تحتوي على قائمة الطلبات الداخلية غير المكتملة أو رسالة خطأ إذا فشل التحقق.
     */
    public function unfinishedInternalOrders(Request $request)
    {
        // استخراج معايير البحث من الطلب
        $searchCode = $request->input('code');
        $searchDate = $request->input('date');
        $searchCustomer = $request->input('customer');
        $searchCustomerCode = $request->input('customer_code');

        // إنشاء استعلام لطلبات داخلية غير مكتملة
        $query = InternalOrder::select('id', 'code', 'prepared')
            ->selectRaw('1 as with_customer')
            ->where('prepared', false)
            ->orWhere(function ($q) {
                $q->doesntHave('convertedToSale');
            });

        // إضافة شروط البحث إلى الاستعلام
        $query->where(function ($q) use ($searchCode, $searchDate, $searchCustomerCode, $searchCustomer) {
            if (!empty($searchCode)) {
                $q->where('code', 'like', '%' . $searchCode . '%');
            }
            if (!empty($searchDate)) {
                $q->where('date', 'like', '%' . $searchDate . '%');
            }
            if (!empty($searchCustomerCode)) {
                $q->whereHas('customer', function ($query) use ($searchCustomerCode) {
                    $query->where('code', 'like', '%' . $searchCustomerCode . '%');
                });
            }
            if (!empty($searchCustomer)) {
                $q->whereHas('customer', function ($query) use ($searchCustomer) {
                    $query->where('name', 'like', '%' . $searchCustomer . '%');
                });
            }
        });

        // استرجاع الطلبات الداخلية غير المكتملة مع العلاقات المرتبطة (الطلبات المحولة إلى بيع) وتقسيم النتائج إلى صفحات
        $internalOrders = $query->with(['convertedToSale'])->paginate(50);

        // إرجاع استجابة تحتوي على قائمة الطلبات الداخلية غير المكتملة
        return $this->apiResponse($internalOrders, MessageConstants::INDEX_SUCCESS, 200);
    }
}
