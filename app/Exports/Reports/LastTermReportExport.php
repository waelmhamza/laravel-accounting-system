<?php

namespace App\Exports\Reports;

use App\Models\Category;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;

class LastTermReportExport implements FromView, WithColumnWidths, WithStyles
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
        return view('exports.reports.lastTermTotal', [
            'category' => $this->data['category'],
            'currency' => $this->data['currency'],
            'storehouse' => $this->data['storehouse'],
            'pricesTyp' => $this->data['pricesTyp'],
            'product' => $this->data['product'],
            'exchange' => $this->data['exchange'],
            'products' => $this->data['products'],
            'total' => $this->data['total'],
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
