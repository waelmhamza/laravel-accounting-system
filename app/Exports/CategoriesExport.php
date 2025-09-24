<?php

namespace App\Exports;

use App\Models\Category;
use App\Traits\ApiResponseTrait;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;

class CategoriesExport implements FromView, WithColumnWidths, WithStyles
{
    use ApiResponseTrait;

    protected $categories;

    public function __construct($categories)
    {
        $this->categories = $categories;
    }

    /**
     * @return View
     */
    public function view(): View
    {
        return view('exports.categories', ['categories' => $this->categories]);
    }

    public function columnWidths(): array
    {
        return [
            'A' => 45,
            'B' => 45,
            'C' => 45,
            'D' => 45,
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
