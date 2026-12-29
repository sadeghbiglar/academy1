<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;

/**
 * تولید واقعی فایل PDF از viewهای چاپی (شماره 75).
 *
 * پیش از این «PDF» فقط نمای چاپ مرورگر بود (R4/R5). این سرویس همان viewها
 * را با dompdf به فایل PDF تبدیل می‌کند؛ فونت Vazirmatn در مخزن بسته شده تا
 * حروف فارسی در محیط بدون فونت هم درست بماند و به اینترنت وابسته نباشد.
 *
 * نکتهٔ فونت: dompdf `local('Vazirmatn')` را نمی‌فهمد، پس در HTML خروجی
 * `@font-face` را به مسیر واقعی فونت داخل مخزن تبدیل می‌کنیم.
 */
class PdfGenerator
{
    public function html(string $view, array $data = []): string
    {
        $html = view($view, $data)->render();

        $regular = resource_path('fonts/Vazirmatn-Regular.ttf');
        $bold = resource_path('fonts/Vazirmatn-Bold.ttf');

        $fontFace = <<<CSS
<style>
@font-face { font-family: 'Vazirmatn'; font-style: normal; font-weight: normal; src: url('{$regular}') format('truetype'); }
@font-face { font-family: 'Vazirmatn'; font-style: normal; font-weight: bold; src: url('{$bold}') format('truetype'); }
html, body { direction: rtl; unicode-bidi: embed; font-family: 'Vazirmatn', sans-serif !important; }
table, th, td { direction: rtl; }
.no-print { display: none !important; }
</style>
CSS;

        $html = str_replace("@font-face { font-family: 'Vazirmatn'; src: local('Vazirmatn'); }", $fontFace, $html);

        if (! str_contains($html, 'Vazirmatn-Regular.ttf')) {
            $html = str_replace('</head>', $fontFace.'
</head>', $html);
        }

        return $html;
    }

    /** بایت‌های خام PDF. */
    public function make(string $view, array $data = []): string
    {
        $fontCache = storage_path('framework/dompdf-fonts');

        if (! is_dir($fontCache)) {
            mkdir($fontCache, 0775, true);
        }

        $options = new Options([
            'font_dir' => resource_path('fonts'),
            'font_cache' => $fontCache,
            'enable_remote' => false,
            'chroot' => base_path(),
            'default_font' => 'Vazirmatn',
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isHtml5ParserEnabled' => true,
        ]);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($view, $data), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /** پاسخ دانلود با Content-Type و نام فایل مناسب. */
    public function download(string $view, array $data, string $filename): Response
    {
        return response($this->make($view, $data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
