<?php

namespace App\Http\Controllers\Api;

use App\Constants\MessageConstants;
use App\Http\Controllers\Controller;
use App\Models\BankMoneyTransferBond;
use App\Models\BoxBalanceBond;
use App\Models\Currency;
use App\Models\DifferenceBond;
use App\Models\Exchange;
use App\Models\ExpensesBond;
use App\Models\FirstTermBond;
use App\Models\GainDiscountBond;
use App\Models\GivenDiscountBond;
use App\Models\MoneyTransferBond;
use App\Models\OfferPrice;
use App\Models\OpeningBalanceBond;
use App\Models\PartnerPayBond;
use App\Models\PartnersExpensesBond;
use App\Models\PayBond;
use App\Models\PersonalExpensesBond;
use App\Models\PurchaseInvoice;
use App\Models\ReceiptBond;
use App\Models\ReturnPurchaseInvoice;
use App\Models\ReturnSaleInvoice;
use App\Models\SaleInvoice;
use App\Models\StorehouseEquality;
use App\Models\Tathbeet;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;


class CurrencyController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        $this->middleware('check.company.settings');
        $this->middleware('check.inactive.role');

        $this->middleware('permission:Currencies View Currencies', ['only' => ['index']]);
        $this->middleware('permission:Currencies View Currency By ID', ['only' => ['show']]);
        $this->middleware('permission:Currencies Edit Currency', ['only' => ['update']]);
        $this->middleware('permission:Currencies Delete Currency', ['only' => ['delete']]);

    }

    /**
     * جلب قائمة بجميع العملات مع بيانات صندوق العملة الافتراضي لكل عملة.
     * يتم استخدام الدالة `with('defaultBox')` لجلب بيانات صندوق العملة الافتراضي المرتبط بها.
     * يتم تنسيق البيانات لكي تُرجع بشكل مناسب في الاستجابة، حيث يتم إنشاء مصفوفة جديدة للصندوق الافتراضي
     * وتعيين معرف واسم الصندوق لها.
     * في النهاية، يتم حذف الخاصية `defaultBox` من كل عملة لتجنب عرضها في الاستجابة.
     *
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على قائمة العملات مع بيانات صناديقها الافتراضية
     */
    public function index()
    {
        $currencies = Currency::with('defaultBox')->get();

        return $this->apiResponse($currencies, MessageConstants::INDEX_SUCCESS, 200);
    }

    /**
     * تخزين عملة جديدة في قاعدة البيانات.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:currencies|max:255', // اسم العملة مطلوب وفريد ويجب ألا يتجاوز 255 حرفاً
            'type' => 'required|string|max:255', // نوع العملة
            'is_default' => 'boolean', // حالة العملة كعملة افتراضية يجب أن تكون قيمة منطقية
        ]);

        // إذا فشل التحقق، إرجاع الأخطاء مع الاستجابة
        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // التحقق من وجود فواتير أو سندات، وإذا وجد، إرجاع رسالة خطأ
        if ($this->checkExistingInvoicesAndBonds()) {
            return $this->apiResponse(null, 'لا يمكن إضافة عملة جديدة لوجود فواتير أو سندات', 400);
        }

        // إذا كانت العملة الجديدة هي الافتراضية، ضبط العملة الافتراضية السابقة لتكون غير افتراضية
        if ($request->input('is_default', false)) {
            $this->unsetPreviousDefaultCurrency();
        }

        // تخزين العملة الجديدة وإرجاع استجابة ناجحة
        $currency = Currency::create($request->all());

        return $this->apiResponse($currency, MessageConstants::STORE_SUCCESS, 201);
    }

    /**
     * عرض تفاصيل عملة مع بيانات صندوق العملة الافتراضي لها.
     * يتم استخدام الدالة `with('defaultBox')` لجلب بيانات صندوق العملة الافتراضي المرتبط بها.
     * في نهاية العملية، يتم تنسيق البيانات لكي تُرجع بشكل مناسب في الاستجابة.
     *
     * @param int $id معرف العملة المراد عرض تفاصيلها
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على تفاصيل العملة مع بيانات صندوقها الافتراضي
     */
    public function show($id)
    {
        $currency = Currency::with(['defaultBox'])->find($id);

        if (!$currency) {
            return $this->apiResponse($currency, MessageConstants::NOT_FOUND, 404);
        }

        return $this->apiResponse(null, MessageConstants::SHOW_SUCCESS, 200);
    }

    /**
     * تقوم هذه الدالة بتحديث بيانات عملة معينة استنادًا إلى البيانات المرسلة في الطلب.
     * قبل تحديث البيانات، يتم التحقق من صحة البيانات المرسلة باستخدام الـ Validator.
     * إذا فشل التحقق، يتم إرجاع استجابة JSON تحتوي على أخطاء الصحة.
     * ثم يتم البحث عن العملة المطلوبة للتحديث.
     * إذا لم يتم العثور على العملة، يتم إرجاع استجابة JSON تشير إلى عدم العثور على العملة.
     * بعد ذلك، يتم التحقق مما إذا كانت العملة الجديدة ستكون العملة الافتراضية.
     * إذا كانت العملة الجديدة ستكون الافتراضية، يتم التحقق مما إذا كان لديها فواتير مرتبطة بها.
     * إذا كانت لديها فواتير مرتبطة بها، يتم إرجاع استجابة تُشير إلى عدم إمكانية تعيين العملة الافتراضية.
     * ثم يتم تحديث العملة السابقة لغير الافتراضية.
     * بعد ذلك، يتم تحديث بيانات العملة وإرجاع استجابة ناجحة.
     *
     * @param Request $request الطلب الوارد من العميل
     * @param int $id معرف العملة المطلوبة للتحديث
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحتوي على العملة المحدثة في حالة النجاح، أو أخطاء الصحة أو عدم العثور في حالة الفشل
     */
    public function update(Request $request, $id)
    {
        // التحقق من صحة البيانات المرسلة
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('currencies')->ignore($id),
                'max:255',
            ],
            'type' => 'required|string|max:255', // نوع العملة
            'is_default' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->apiResponse(null, $validator->errors(), 400);
        }

        // البحث عن العملة المطلوبة للتحديث
        $currency = Currency::find($id);

        if (!$currency) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إذا كانت العملة الجديدة هي الافتراضية، ضبط العملة الافتراضية السابقة لتكون غير افتراضية
        if ($request->input('is_default') == true && $currency->is_default == false) {
            if(Exchange::exists()){
                return $this->apiResponse(null, 'لا يمكن تعيين هذه العملة كافتراضية!', 400);
            }
            $this->unsetPreviousDefaultCurrency();
        }

        // تحديث بيانات العملة
        $currency->update($request->all());

        // التحقق مما إذا كان التحديث ناجحًا
        if ($currency) {
            return $this->apiResponse($currency, MessageConstants::UPDATE_SUCCESS, 200);
        }
    }

    /**
     * يقوم بحذف العملة المحددة بواسطة معرفها.
     * في حالة عدم وجود العملة المحددة، يتم إرجاع استجابة خطأ.
     * إذا كانت العملة المحددة هي العملة الافتراضية، يتم إرجاع استجابة خطأ.
     * بعد الحذف بنجاح، يتم إرجاع استجابة ناجحة.
     *
     * @param int $id معرف العملة المراد حذفها
     * @return \Illuminate\Http\JsonResponse استجابة JSON تحمل رسالة نجاح في حالة نجاح العملية
     */
    public function delete($id)
    {
        // البحث عن العملة المراد حذفها بواسطة معرفها
        $currency = Currency::find($id);

        // في حالة عدم وجود العملة المحددة، يتم إرجاع استجابة خطأ
        if (!$currency) {
            return $this->apiResponse(null, MessageConstants::NOT_FOUND, 404);
        }

        // إذا كانت العملة المحددة هي العملة الافتراضية، يتم إرجاع استجابة خطأ
        if ($currency->is_default == true) {
            return $this->apiResponse(null, 'لا يمكن حذف العملة الافتراضية', 400);
        }
        try{
        // حذف العملة
        $currency->delete();

            return $this->apiResponse(null, MessageConstants::DELETE_SUCCESS, 200);
        } catch (\Illuminate\Database\QueryException $e) {
            // Check for integrity constraint violation (foreign key constraint)
            if ($e->getCode() == '23000') {
                return $this->apiResponse(null, 'لا يمكن حذف هذه العملة لأنه تمت الإشارة إليها بواسطة سجلات أخرى.', 400);
            }
            // Handle other query exceptions
            return $this->apiResponse(null, 'حدث خطأ في قاعدة البيانات.', 400);
        } catch (\Exception $e) {
            // Handle general exceptions
            return $this->apiResponse(null, 'حدث خطأ غير متوقع.', 400);
        }
    }

    /**
     * التحقق من وجود فواتير أو سندات في قاعدة البيانات.
     *
     * @return bool
     */
    private function checkExistingInvoicesAndBonds()
    {
        return Tathbeet::exists() || PurchaseInvoice::exists() || ReturnPurchaseInvoice::exists() || SaleInvoice::exists()
            || ReturnSaleInvoice::exists() || OfferPrice::exists() || StorehouseEquality::exists() || ReceiptBond::exists()
            || PayBond::exists() || MoneyTransferBond::exists() || PersonalExpensesBond::exists() || ExpensesBond::exists()
            || GainDiscountBond::exists() || GivenDiscountBond::exists() || OpeningBalanceBond::exists() || FirstTermBond::exists()
            || BoxBalanceBond::exists() || PartnersExpensesBond::exists() || PartnerPayBond::exists() || DifferenceBond::exists()
            || BankMoneyTransferBond::exists();
    }

    /**
     * ضبط العملة الافتراضية السابقة لتكون غير افتراضية.
     *
     * @return void
     */
    private function unsetPreviousDefaultCurrency()
    {
        $defaultCurrency = Currency::where('is_default', true)->first();

        if ($defaultCurrency) {
            $defaultCurrency->is_default = false;
            $defaultCurrency->save();
        }
    }

}
