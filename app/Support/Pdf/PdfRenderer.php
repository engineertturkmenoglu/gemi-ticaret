<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use App\Support\Tenancy\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a Blade view into a printed document: A4, the company's name and the document's title and reference on
 * every page, the moment it was produced in the company's own clock, and page numbers. The views are table-based
 * with embedded CSS (dompdf does not lay out flex or grid) and set in DejaVu Sans, which carries every Turkish glyph.
 *
 * A generated document is a view of figures already recorded, not evidence of its own: it is produced on request
 * and never stored, so the same request tomorrow gives the figures as they stand tomorrow.
 */
final readonly class PdfRenderer
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data, string $title, string $reference): string
    {
        $company = $this->tenant->requireCompany();
        $zone = new DateTimeZone($company->default_timezone);

        $html = view($view, [
            ...$data,
            'pdfMeta' => [
                'title' => $title,
                'reference' => $reference,
                'company' => $company->name,
                'generatedAt' => CarbonImmutable::now('UTC')->setTimezone($zone),
                'zone' => $zone->getName(),
            ],
        ])->render();

        File::ensureDirectoryExists(storage_path('fonts'));

        $dompdf = Pdf::setOption([
            'default_font' => 'DejaVu Sans',
            'font_dir' => storage_path('fonts'),
            'font_cache' => storage_path('fonts'),
            'enable_remote' => false,
            'enable_php' => false,
            'enable_font_subsetting' => true,
            'dpi' => 96,
        ])->loadHTML($html)->setPaper('a4')->getDomPDF();

        $dompdf->render();

        // Page numbers can only be known once the document is laid out, so they are painted on afterwards.
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans') ?? 'helvetica';
        $canvas->page_text(
            $canvas->get_width() - 112,
            $canvas->get_height() - 30,
            __('documents.pdf.page', ['page' => '{PAGE_NUM}', 'pages' => '{PAGE_COUNT}']),
            $font,
            7,
            [0.39, 0.45, 0.55],
        );

        return (string) $dompdf->output();
    }

    /**
     * The bytes as a download, private to the reader and never cached on the way.
     */
    public function download(string $pdf, string $filename): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.self::filename($filename).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * An ASCII file name that survives every mail client and file system: "OP-2026-0001 kapanış" → "OP-2026-0001-kapanis.pdf".
     */
    public static function filename(string $name, string $extension = 'pdf'): string
    {
        return Str::slug(Str::ascii($name), '-', 'en').'.'.$extension;
    }
}
