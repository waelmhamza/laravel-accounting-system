<?php

namespace App\Exports\Reports;

use App\Models\Category;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;

class PartnersProfitAndLossReportExport implements FromView, WithColumnWidths, WithStyles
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
        return view(
            'exports.reports.partnersProfitAndLossReport',
            [
                'reportCurrency' => $this->data['report_currency'],
                'dataCurrency' => $this->data['data_currency'],
                'category' => $this->data['category'],
                'priceType' => $this->data['price_type'],
                'data' => $this->data['data'],
            ]
        );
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
            'J' => 30,
            'K' => 30,
            'L' => 30,
        ];
    }

    public function styles($sheet)
    {
        $sheet->setRightToLeft(true);

        $sheet->getStyle('A1:N1')->applyFromArray([
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT,
            ],
        ]);
    }
}
