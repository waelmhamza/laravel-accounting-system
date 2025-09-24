<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;

class purchaseInvoicesExport implements FromView, WithColumnWidths, WithStyles
{
    protected $purchaseInvoices;

    public function __construct($purchaseInvoices)
    {
        $this->purchaseInvoices = $purchaseInvoices;
    }
    /**
     * @return View
     */
    public function view(): View
    {
        return view('exports.PurchaseInvoices', [
            'purchaseInvoices' => $this->purchaseInvoices,
        ]);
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