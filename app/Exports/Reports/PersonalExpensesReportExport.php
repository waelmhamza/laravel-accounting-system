<?php

namespace App\Exports\Reports;

use App\Models\Category;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;

class PersonalExpensesReportExport implements FromView, WithColumnWidths, WithStyles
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
            'exports.reports.personalExpensesReport',
            [

                'PersonFirstName' => $this->data['PersonFirstName'],
                'PersonLastName' => $this->data['PersonLastName'],
                'dataCurrency' => $this->data['dataCurrency'],
                'reportCurrency' => $this->data['reportCurrency'],
                'box' => $this->data['box'],
                'fromDate' => $this->data['fromDate'],
                'toDate' => $this->data['toDate'],
                'PersonalExpensesBonds' => $this->data['PersonalExpensesBonds'],
                'totalAmount' => $this->data['totalAmount'],

            ]
        );
    }

    public function columnWidths(): array
    {
        return [
            'A' => 45,
            'B' => 45,
            'C' => 45,
            'D' => 45,
            'E' => 45,
            'F' => 45,
            'G' => 45,
            'H' => 45,
            'I' => 45,
            'J' => 45,
            'K' => 45,
            'L' => 45,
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
