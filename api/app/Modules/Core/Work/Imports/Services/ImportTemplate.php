<?php

namespace App\Modules\Core\Work\Imports\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * A module's import template, as Excel: its fields' labels as headers (a required one marked with *), an example
 * row, and a "Choices" sheet with what each reference or choice may name.
 */
final class ImportTemplate
{
    /** @return array{path: string, name: string} a temporary file */
    public function write(ModuleImport $import): array
    {
        $resolver = new ImportResolver($import);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(__('imports.sheetRows'), 0, 31));
        $choices = $book->createSheet();
        $choices->setTitle(mb_substr(__('imports.sheetChoices'), 0, 31));
        $col = 1;
        foreach ($import->fields as $f) {
            $label = ModuleImport::label($f);
            $sheet->setCellValue([$col, 1], $label.($f['required'] ? ' *' : ''));
            $sheet->getColumnDimensionByColumn($col)->setWidth(max(14, mb_strlen($label) + 4));
            $values = $f['refers'] !== null ? $resolver->records($f) : ($f['choices'] !== null ? $resolver->options($f) : []);
            if ($values !== []) {
                $choices->setCellValue([$col, 1], $label);
                foreach ($values as $i => $v) {
                    $choices->setCellValue([$col, $i + 2], $v['label']);
                }
                $sheet->setCellValue([$col, 2], $values[0]['label']); // the example row names a real choice
            }
            $col++;
        }
        $sheet->getStyle([1, 1, $col - 1, 1])->getFont()->setBold(true);
        $path = (string) tempnam(sys_get_temp_dir(), 'tpl');
        (new Xlsx($book))->save($path);

        return ['path' => $path, 'name' => strtolower($import->module).' - '.__('imports.templateName').'.xlsx'];
    }
}
