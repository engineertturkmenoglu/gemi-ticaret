<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use App\Domain\Contract\Enums\ContractType;
use App\Domain\Document\Actions\StoreDocument;
use App\Domain\Document\Contracts\HasDocuments;
use App\Domain\Document\Enums\DocumentType;
use App\Models\Contract;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Small but genuine PDFs for the demo — a bill of lading, a charter party, a survey report — stored through
 * StoreDocument like an upload, so every file on a demo screen opens, downloads and verifies its hash.
 */
final class DemoDocuments
{
    private const int LINES_PER_PAGE = 46;

    /**
     * @param  list<string>  $lines
     */
    public static function store(?User $actor, HasDocuments&Model $parent, DocumentType $type, string $filename, string $title, array $lines, ?string $notes = null): Document
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'demo-doc');
        file_put_contents($path, self::pdf($title, $lines));

        try {
            return app(StoreDocument::class)($actor, $parent, new UploadedFile($path, $filename, 'application/pdf', null, true), $type, $title, $notes);
        } finally {
            @unlink($path);
        }
    }

    /**
     * The signed copy of a contract: its structured terms written out as the paper has them, plus the usual
     * boilerplate, so the stored original and the typed terms can be compared on screen.
     */
    public static function forContract(?User $actor, Contract $contract): Document
    {
        $contract->loadMissing(['counterparty', 'commodity', 'loadPort', 'dischargePort']);
        $type = match ($contract->contract_type) {
            ContractType::VoyageCharter, ContractType::ContractOfAffreightment, ContractType::TimeCharter => DocumentType::CharterParty,
            ContractType::Purchase => DocumentType::PurchaseContract,
            ContractType::Sales => DocumentType::SalesContract,
            ContractType::Logistics => DocumentType::Other,
        };
        $date = fn ($at): string => $at !== null ? $at->format('j F Y') : 'to be advised';
        $quantity = $contract->quantity_original !== null
            ? rtrim(rtrim($contract->quantity_original, '0'), '.').' '.$contract->quantity_unit.($contract->quantity_tolerance_pct !== null ? ' +/- '.rtrim(rtrim($contract->quantity_tolerance_pct, '0'), '.').' % in buyer\'s option' : '')
            : 'as per nomination';
        $price = match (true) {
            $contract->price_formula !== null => $contract->price_formula,
            $contract->unit_price !== null => $contract->price_currency.' '.rtrim(rtrim($contract->unit_price, '0'), '.').' per '.$contract->price_unit,
            default => 'not applicable',
        };

        $lines = [
            'Contract reference: '.$contract->reference,
            'Date: '.$date($contract->contract_date),
            'Between: Atlas Commodities ("Atlas") and '.($contract->counterparty->legal_name ?? $contract->counterparty->name),
            '',
            '1. Cargo: '.($contract->commodity !== null ? $contract->commodity->name : 'as described in the annex'),
            '2. Quantity: '.$quantity,
            '3. Delivery: '.($contract->incoterm !== null ? $contract->incoterm->value.' ' : '').'load port '.($contract->loadPort !== null ? $contract->loadPort->name : 'one safe port').', discharge port '.($contract->dischargePort !== null ? $contract->dischargePort->name : 'one safe berth'),
            '4. Laycan: '.$date($contract->laycan_start).' - '.$date($contract->laycan_end),
            '5. Price: '.$price,
        ];
        if ($contract->laytime_basis !== null) {
            $lines[] = '6. Laytime: '.($contract->laytime_allowed_hours !== null ? rtrim(rtrim($contract->laytime_allowed_hours, '0'), '.').' running hours' : 'at the agreed discharge rate per weather working day').', '.strtoupper($contract->laytime_basis->value).', notice time '.($contract->notice_time_hours ?? 0).' hours after valid NOR tendered.';
            $lines[] = '7. Demurrage '.$contract->demurrage_currency.' '.number_format((float) $contract->demurrage_rate_per_day, 0).' per day pro rata; despatch '.$contract->demurrage_currency.' '.number_format((float) $contract->despatch_rate_per_day, 0).' per day on laytime saved.';
        }
        if ($contract->claim_time_bar_days !== null) {
            $lines[] = '8. Claims: to be presented in writing with all supporting documents within '.$contract->claim_time_bar_days.' days of completion of discharge, failing which they are waived and absolutely time-barred.';
        }
        $lines = [...$lines,
            '',
            'Weights and quality: as ascertained by an independent surveyor appointed by mutual agreement; the surveyor\'s',
            'certificates are final and binding save for manifest error.',
            'Payment: by telegraphic transfer against presentation of the commercial invoice and the documents listed in the annex.',
            'Force majeure, sanctions and anti-corruption clauses as per the parties\' framework agreement of 2025.',
            'Law and arbitration: English law, London arbitration (LMAA Terms current at the date of reference).',
            '',
            $contract->notes ?? '',
            '',
            'For Atlas Commodities                                   For '.$contract->counterparty->name,
            '',
            '(signed)                                                         (signed)',
        ];

        return self::store($actor, $contract, $type, Str::slug($contract->reference).'.pdf', $contract->contract_type->label().' '.$contract->reference, $lines);
    }

    /**
     * A plain A4 PDF: the title in bold, then one line of Helvetica per entry, new pages as needed.
     *
     * @param  list<string>  $lines
     */
    public static function pdf(string $title, array $lines): string
    {
        $wrapped = [];
        foreach ($lines as $line) {
            array_push($wrapped, ...explode("\n", wordwrap($line, 100, "\n", true)));
        }
        $pages = array_chunk($wrapped === [] ? [''] : $wrapped, self::LINES_PER_PAGE);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $kids = [];
        $next = 5;
        foreach ($pages as $number => $pageLines) {
            $stream = "BT\n/F2 14 Tf\n56 790 Td\n(".self::text($title).") Tj\n/F1 10 Tf\n0 -26 Td\n14 TL\n";
            foreach ($pageLines as $line) {
                $stream .= '('.self::text($line).") '\n";
            }
            $stream .= "ET\nBT\n/F1 8 Tf\n56 40 Td\n(".self::text(sprintf('Page %d of %d', $number + 1, count($pages))).") Tj\nET";

            $content = $next++;
            $page = $next++;
            $objects[$content] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
            $objects[$page] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$content} 0 R >>";
            $kids[] = "{$page} 0 R";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /**
     * WinAnsi has ü, ö and ç but not the Turkish dotless i, ş or ğ; those fall back to their Latin letters.
     */
    private static function text(string $value): string
    {
        $value = strtr($value, ['ı' => 'i', 'İ' => 'I', 'ş' => 's', 'Ş' => 'S', 'ğ' => 'g', 'Ğ' => 'G', '—' => '-', '–' => '-', '→' => '->', '≈' => '~', '×' => 'x']);
        $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $value);

        return strtr($encoded === false ? $value : $encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }
}
