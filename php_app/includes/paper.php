<?php
/** Uthenga's logo on paper: tickets, receipts and reports, on screen, printed and as PDF files. */

/** The logo as part of the page itself, for papers that are kept as a file and opened without the website. */
function uthenga_logo_inside(): string
{
    static $data = null;
    return $data ??= 'data:image/jpeg;base64,' . base64_encode((string) @file_get_contents(__DIR__ . '/../assets/images/logo-paper.jpg'));
}

/** Seen only when a dashboard page is printed: the logo, what the page is, whose it is and when it was printed. */
function uthenga_print_head(string $title, string $whose = ''): string
{
    return '<div class="pr-head" aria-hidden="true"><img src="' . BASE_URL . 'assets/images/logo-light.png" alt=""><div>'
        . ($title !== '' ? '<strong>' . e($title) . '</strong>' : '') . '<span>' . ($whose !== '' ? e($whose) . '<br>' : '') . 'Printed ' . uthenga_local_time(gmdate('Y-m-d H:i:s'), 'j F Y, H:i') . '</span></div></div>';
}

/** Words as the PDF's own fonts can show them. */
function uthenga_pdf_words(string $text): string
{
    $plain = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
    $text = preg_replace('/[^\x20-\x7E]/', '', is_string($plain) && $plain !== '' ? $plain : $text) ?? '';
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
}

/** An A4 PDF from drawing commands, one list for each page. The logo is in the top right corner of the first page. Fonts: F1 plain, F2 bold. */
function uthenga_pdf(array $pages): string
{
    $file = __DIR__ . '/../assets/images/logo-paper.jpg';
    $logo = (string) @file_get_contents($file);
    $size = $logo !== '' ? @getimagesizefromstring($logo) : false;
    $objects = [3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>', 4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>'];
    $picture = $draw = '';
    if ($size) {
        $objects[5] = '<< /Type /XObject /Subtype /Image /Width ' . $size[0] . ' /Height ' . $size[1] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($logo) . " >>\nstream\n" . $logo . "\nendstream";
        $picture = ' /XObject << /Logo 5 0 R >>';
        $high = 72; $wide = $high * $size[0] / $size[1];
        $draw = sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Logo Do Q\n", $wide, $high, 595.28 - 42 - $wide, 841.89 - 30 - $high);
    }
    $kids = [];
    $next = 6;
    foreach (array_values($pages) ?: [[]] as $n => $lines) {
        $words = ($n ? '' : $draw) . implode("\n", $lines);
        $objects[$next] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>' . $picture . ' >> /Contents ' . ($next + 1) . ' 0 R >>';
        $objects[$next + 1] = '<< /Length ' . strlen($words) . " >>\nstream\n" . $words . "\nendstream";
        $kids[] = $next . ' 0 R';
        $next += 2;
    }
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n";
    $at = [];
    foreach ($objects as $id => $body) { $at[$id] = strlen($pdf); $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n"; }
    $table = strlen($pdf);
    $pdf .= "xref\n0 " . $next . "\n0000000000 65535 f \n";
    for ($i = 1; $i < $next; $i++) $pdf .= isset($at[$i]) ? sprintf("%010d 00000 n \n", $at[$i]) : "0000000000 65535 f \n";
    return $pdf . "trailer\n<< /Size " . $next . " /Root 1 0 R >>\nstartxref\n" . $table . "\n%%EOF";
}

/** A one-page report: a title, a line under it, and a list of facts. */
function uthenga_report_pdf(string $title, string $under, array $facts): string
{
    $line = static fn(float $x, float $y, string $words, int $size = 12, string $font = 'F1'): string => sprintf('BT /%s %d Tf %.2F %.2F Td (%s) Tj ET', $font, $size, $x, $y, uthenga_pdf_words($words));
    $y = 775.0;
    $out = [];
    foreach (explode("\n", wordwrap($title, 38, "\n", true)) as $part) { $out[] = $line(42, $y, $part, 20, 'F2'); $y -= 24; }
    foreach (explode("\n", wordwrap($under, 70, "\n", true)) as $part) { $out[] = $line(42, $y, $part, 11); $y -= 16; }
    $y = min($y - 14, 705.0);
    foreach ($facts as $label => $value) {
        $parts = explode("\n", wordwrap((string) $value, 52, "\n", true));
        if ($y - 16 * count($parts) < 60) break;
        $out[] = sprintf('0.85 G 0.7 w 42 %.2F m 553.28 %.2F l S', $y + 17, $y + 17);
        $out[] = $line(42, $y, (string) $label);
        foreach ($parts as $part) { $out[] = $line(230, $y, $part, 12, 'F2'); $y -= 16; }
        $y -= 10;
    }
    return uthenga_pdf([$out]);
}
