<?php

namespace App\Exports\Reports;

use App\Models\Category;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;

class PurchaseInvoicesReportExport implements FromView, WithColumnWidths, WithStyles
{
    use ApiResponseTrait;

    protected $data;

    public function __construct($data)
    {
        $this->data = $data;
    }

    /**
     * @return View
     */
    public function view(): View
    {
        return view('exports.reports.PurchaseInvoicesTotal', [
            'fromDate' => $this->data['fromDate'],
            'toDate' => $this->data['toDate'],
            'invocesCurrency' => $this->data['invocesCurrency'],
            'reportCurrency' => $this->data['reportCurrency'],
            'category' => $this->data['category'],
            'product' => $this->data['product'],
            'supplier' => $this->data['supplier'],
            'customer' => $this->data['customer'],
            'storehouse' => $this->data['storehouse'],
            'status' => $this->data['status'],
            'PurchaseInvoices' => $this->data['PurchaseInvoices'],
            'totalNetPrice' => $this->data['totalNetPrice'],
        ]);
    }

    public function columnWidths(): array
    {
        return [
            'A' => 25,
            'B' => 25,
            'C' => 25,
            'D' => 25,
            'E' => 25,
            'F' => 25,
            'G' => 25,
            'H' => 25,
            'I' => 25,
        ];
    }

    public function styles($sheet)
    {
        // Apply RTL direction to all cells
        $sheet->setRightToLeft(true);

        // Apply specific RTL styles to the header row
        $sheet->getStyle('A1:N1')->applyFromArray([
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT,
            ],
        ]);
    }
}
