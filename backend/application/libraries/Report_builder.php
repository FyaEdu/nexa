<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kirim laporan tabel sebagai file Excel (PhpSpreadsheet) atau PDF (Dompdf).
 *
 * $report = array(
 *   'title'    => 'Laporan ...', 'subtitle' => 'Periode ...', 'filename' => 'nexa-laporan-x',
 *   'columns'  => array(array('key' => 'code', 'label' => 'Kode', 'type' => 'text|int|money')),
 *   'rows'     => array(array('code' => ...)),
 *   'totals'   => array('key' => nilai)   // opsional, baris total
 * );
 */
class Report_builder
{
	public function xlsx($report)
	{
		$book  = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
		$sheet = $book->getActiveSheet();
		$sheet->setTitle('Laporan');
		$cols  = $report['columns'];
		$last  = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($cols));

		$sheet->setCellValue('A1', $report['title'])->getStyle('A1')->getFont()->setBold(TRUE)->setSize(14);
		$sheet->setCellValue('A2', $report['subtitle']);
		$r = 4;
		foreach ($cols as $i => $c) {
			$sheet->setCellValueByColumnAndRow($i + 1, $r, $c['label']);
		}
		$sheet->getStyle("A{$r}:{$last}{$r}")->getFont()->setBold(TRUE);
		$sheet->getStyle("A{$r}:{$last}{$r}")->getFill()->setFillType('solid')->getStartColor()->setRGB('E8EEF7');

		foreach ($report['rows'] as $row) {
			$r++;
			foreach ($cols as $i => $c) {
				$sheet->setCellValueByColumnAndRow($i + 1, $r, $row[$c['key']]);
			}
		}
		if ( ! empty($report['totals'])) {
			$r++;
			$sheet->setCellValue("A{$r}", 'Total');
			foreach ($cols as $i => $c) {
				if (isset($report['totals'][$c['key']])) {
					$sheet->setCellValueByColumnAndRow($i + 1, $r, $report['totals'][$c['key']]);
				}
			}
			$sheet->getStyle("A{$r}:{$last}{$r}")->getFont()->setBold(TRUE);
		}
		foreach ($cols as $i => $c) {
			$col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
			if ($c['type'] === 'money') {
				$sheet->getStyle("{$col}5:{$col}{$r}")->getNumberFormat()->setFormatCode('"Rp" #,##0;-"Rp" #,##0');
			}
			$sheet->getColumnDimension($col)->setAutoSize(TRUE);
		}

		$this->headers($report['filename'] . '.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		(new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
	}

	public function pdf($report)
	{
		$CI   = get_instance();
		$html = $CI->load->view('reports/pdf', array('report' => $report, 'fmt' => array($this, 'format')), TRUE);
		$pdf  = new \Dompdf\Dompdf(array('defaultFont' => 'DejaVu Sans'));
		$pdf->loadHtml($html);
		$pdf->setPaper('A4', count($report['columns']) > 6 ? 'landscape' : 'portrait');
		$pdf->render();

		$this->headers($report['filename'] . '.pdf', 'application/pdf');
		echo $pdf->output();
	}

	/** Format nilai sel untuk tampilan PDF */
	public function format($value, $type)
	{
		if ($value === NULL || $value === '') {
			return '–';
		}
		if ($type === 'money') {
			return ($value < 0 ? '-' : '') . 'Rp ' . number_format(abs($value), 0, ',', '.');
		}
		if ($type === 'int') {
			return number_format($value, 0, ',', '.');
		}

		return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
	}

	private function headers($filename, $type)
	{
		header('Content-Type: ' . $type);
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		header('Access-Control-Expose-Headers: Content-Disposition');
		header('Cache-Control: no-store');
	}
}
