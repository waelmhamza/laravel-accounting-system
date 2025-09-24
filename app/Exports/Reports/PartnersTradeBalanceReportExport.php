<?php

namespace App\Exports\Reports;

use App\Models\Category;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;

class PartnersTradeBalanceReportExport implements FromView, WithColumnWidths, WithStyles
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
        // dd($this->data);
        return view('exports.reports.partnersTradeBalanceReport', [
            'dataCurrency' => $this->data['dataCurrency'],
            'reportCurrency' => $this->data['reportCurrency'],
            'category' => $this->data['category'],
            'priceType' => $this->data['priceType'],
            'debtor' => $this->data['debtor'],
            'lender' => $this->data['lender'],
            'totalDebtor' => $this->data['totalDebtor'],
            'totalLender' => $this->data['totalLender'],
            'total' => $this->data['total'],
            'partners' => $this->data['partners'],


        ]);
    }

    public function columnWidths(): array
    {
        return [
            'A' => 30,
            'B' => 30,
            'C' => 30,
            'D' => 30,
            'E' => 30,
            'F' => 30,
            'G' => 30,
            'H' => 30,
            'I' => 30,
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
