<?php

namespace App\Exports;

use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;

class ReturnPurchaseInvoiceExport implements FromView, WithColumnWidths, WithStyles
{
    use ApiResponseTrait;

    protected $returnPurchaseInvoice, $unitCounts;

    public function __construct($returnPurchaseInvoice, $unitCounts)
    {
        $this->returnPurchaseInvoice = $returnPurchaseInvoice;
        $this->unitCounts = $unitCounts;
    }

    /**
     * @return View
     */
    public function view(): View
    {
        return view('exports.returnPurchaseInvoice', ['returnPurchaseInvoice' => $this->returnPurchaseInvoice, 'unitCounts' => $this->unitCounts]);
    }

    public function columnWidths(): array
    {
        return [
            'A' => 15,
            'B' => 15,
            'C' => 15,
            'D' => 15,
            'E' => 15,
            'F' => 15,
            'G' => 15,
            'H' => 15,
            'I' => 15,
            'J' => 15,
            'K' => 15,
            'L' => 15,
            'M' => 15,
            'N' => 15,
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
