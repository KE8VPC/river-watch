<?php
declare(strict_types=1);
function pdfChartImages(string $html):string {
 // Dompdf does not lay out inline SVG. Use its local SVG image renderer instead.
 return preg_replace_callback('/<svg\b[^>]*>.*?<\/svg>/si',static function(array $m):string {
  $svg=preg_replace('/<svg\b[^>]*>/', '<svg xmlns="http://www.w3.org/2000/svg" width="740" height="180" viewBox="0 0 740 180" font-family="DejaVu Sans" font-size="12">', $m[0],1);
  return '<img class="report-chart" width="740" height="180" alt="Retained gauge reading history" src="data:image/svg+xml;base64,'.base64_encode($svg).'">';
 },$html);
}
function reportPdf(string $html):string {
 if(!extension_loaded('mbstring')||!extension_loaded('gd'))throw new RuntimeException('Server PDFs require PHP mbstring and GD. Browser printing remains available.');
 require_once dirname(__DIR__).'/lib/dompdf/autoload.inc.php';$temp=dataDirectory().'/pdf-cache';if(!is_dir($temp)&&!mkdir($temp,0700,true))throw new RuntimeException('Cannot create private PDF temporary storage.');
 $html=preg_replace('/<script\b[^>]*>.*?<\/script>/si','',$html);$html=preg_replace('/<div class="print-tools">.*?<\/div>/si','',$html);
 $css=file_get_contents(dirname(__DIR__).'/public/report.css');$html=preg_replace('/<link\b[^>]*>/i','<style>'.$css.' body{background:white;font-family:DejaVu Sans,sans-serif;font-size:10pt}article{max-width:none;margin:0;padding:0}h2,h3{page-break-after:avoid} .agency-header{display:block}.agency-logo{max-height:80px;max-width:110px} section{page-break-inside:auto} tr,img{page-break-inside:avoid} .report-chart{width:100%;height:auto;page-break-inside:avoid} .print-tools{display:none}</style>',$html);
 $html=preg_replace_callback('/src="attachment\.php\?id=(\d+)"/',function($m){$a=query('SELECT * FROM attachments WHERE id=?',[(int)$m[1]])->fetch();if(!$a)return 'src=""';$path=attachmentPath($a);if(!is_file($path)||!hash_equals($a['sha256'],hash_file('sha256',$path)))throw new RuntimeException('Report image integrity check failed.');return 'src="data:'.$a['mime'].';base64,'.base64_encode(file_get_contents($path)).'"';},$html);
 $html=preg_replace_callback('/src="logo\.php\?hash=([a-f0-9]{64})"/',function($m){$path=dataDirectory().'/branding/'.$m[1];if(!is_file($path)||!hash_equals($m[1],hash_file('sha256',$path)))throw new RuntimeException('Report logo integrity check failed.');$info=getimagesize($path);return 'src="data:'.$info['mime'].';base64,'.base64_encode(file_get_contents($path)).'"';},$html);
 $html=pdfChartImages($html);
 $options=new Dompdf\Options();$options->set('isRemoteEnabled',false);$options->set('isPhpEnabled',false);$options->set('isJavascriptEnabled',false);$options->set('chroot',[dataDirectory(),dirname(__DIR__).'/lib/dompdf']);$options->set('tempDir',$temp);$options->set('fontCache',$temp);$options->set('defaultFont','DejaVu Sans');$pdf=new Dompdf\Dompdf($options);$pdf->setPaper('letter');$pdf->loadHtml($html,'UTF-8');$pdf->render();return $pdf->output();
}
