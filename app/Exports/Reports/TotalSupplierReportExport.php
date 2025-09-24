<?php

namespace App\Exports\Reports;

use App\Models\Category;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;

class TotalSupplierReportExport implements FromView, WithColumnWidths, WithStyles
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
        return view('exports.reports.supplierReport', [
            'supplier' => $this->data['supplier'],
            'reportCurrency' => $this->data['reportCurrency'],
            'dataCurrency' => $this->data['dataCurrency'],
            'fromDate' => $this->data['fromDate'],
            'toDate' => $this->data['toDate'],
            'category' => $this->data['category'],
            'bonds' => $this->data['bonds'],
            'matching' => $this->data['matching'],
            'data' => $this->data['data']['data']['data'],
            'totalDebtor' => $this->data['data']['data']['totalDebtor'],
            'totalLender' => $this->data['data']['data']['totalLender'],
            'totalBalance' => $this->data['data']['data']['totalBalance'],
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
