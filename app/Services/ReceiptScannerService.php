<?php

namespace App\Services;

use App\Models\CompanyCard;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Support\ExpenseCategory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

class ReceiptScannerService
{
    /**
     * Scan an uploaded receipt or parse client-extracted OCR text into structured expense fields.
     *
     * @return array<string, mixed>
     */
    public function scan(?UploadedFile $file, ?string $ocrText = null): array
    {
        if ($ocrText !== null && trim($ocrText) !== '') {
            $parsed = $this->parseText($ocrText);

            return [
                'success' => true,
                'source' => 'ocr_text',
                'data' => $this->enrichWithDatabaseMatches($parsed),
            ];
        }

        if (! $file) {
            return [
                'success' => false,
                'message' => 'Please select a receipt file to scan.',
            ];
        }

        // 1. Optional AI Vision extraction when API keys are configured
        if ($vision = $this->tryVisionApi($file)) {
            return [
                'success' => true,
                'source' => 'vision_ai',
                'data' => $this->enrichWithDatabaseMatches($vision),
            ];
        }

        // 2. Optional server-side CLI OCR (tesseract / pdftotext) when available
        if ($serverText = $this->tryServerCliOcr($file)) {
            $parsed = $this->parseText($serverText);

            return [
                'success' => true,
                'source' => 'server_ocr',
                'data' => $this->enrichWithDatabaseMatches($parsed),
            ];
        }

        // 3. Fall back to browser-side OCR (Tesseract.js / PDF.js)
        return [
            'success' => true,
            'needs_client_ocr' => true,
        ];
    }

    /**
     * Parse raw receipt text into normalized expense fields.
     *
     * @return array<string, mixed>
     */
    public function parseText(string $rawText): array
    {
        $normalized = $this->normalizeText($rawText);
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R+/', $normalized) ?: [])));

        $vendorTrn = $this->extractTrn($normalized);
        [$vendorName, $vendorBrand] = $this->extractVendor($lines, $normalized, $vendorTrn);
        $vendorAddress = $this->extractVendorAddress($lines, $vendorName);
        $category = $this->detectCategory($normalized, $vendorBrand);
        $date = $this->extractDate($normalized);
        $billNumber = $this->extractBillNumber($normalized);
        [$lpoNumber, $paymentTerms, $jobReference] = $this->extractInvoiceReferences($normalized);
        [$paymentMethod, $cardLastFour] = $this->extractPaymentMethod($normalized);
        $vehicleNumber = $this->extractVehicleNumber($normalized, $lines);
        $amounts = $this->extractAmounts($normalized, $lines);
        $items = $this->extractLineItems($lines);

        // no readable totals block: fall back to the sum of the item lines
        if ($items && empty($amounts['subtotal'])) {
            $amounts['subtotal'] = round(array_sum(array_column($items, 'gross')), 2);
            $amounts['vat_amount'] ??= round(array_sum(array_column($items, 'vat_amount')), 2);
            $amounts['grand_total'] ??= round($amounts['subtotal'] + $amounts['vat_amount'], 2);
        }
        $description = $this->buildDescription($lines, $normalized, $category, $vendorName, $vehicleNumber, $cardLastFour, $items);

        return [
            'vendor_name' => $vendorName,
            'vendor_trn' => $vendorTrn,
            'vendor_address' => $vendorAddress,
            'category' => $category,
            'date' => $date,
            'bill_number' => $billNumber,
            'lpo_number' => $lpoNumber,
            'payment_terms' => $paymentTerms,
            'job_reference' => $jobReference,
            'type' => $paymentMethod,
            'card_last_four' => $cardLastFour,
            'vehicle_number' => $vehicleNumber,
            'subtotal' => $amounts['subtotal'],
            'vat_amount' => $amounts['vat_amount'],
            'vat_rate' => $amounts['vat_rate'],
            'grand_total' => $amounts['grand_total'],
            'items' => $items,
            'description' => $description,
            'raw_text' => mb_substr($normalized, 0, 4000),
        ];
    }

    /**
     * Match extracted vehicle number and card last 4 digits against saved DB records.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function enrichWithDatabaseMatches(array $data): array
    {
        $data['vehicle_id'] = null;
        $data['vehicle_registration'] = null;

        if (! empty($data['vehicle_number'])) {
            $needle = $this->normalizeAlnum((string) $data['vehicle_number']);
            if ($needle !== '') {
                $vehicles = Vehicle::active()->orderBy('registration_number')->get();
                // Exact normalized match first, then substring match (e.g. "DXB A 87910" contains "87910")
                $matched = $vehicles->first(fn (Vehicle $v) => $this->normalizeAlnum($v->registration_number) === $needle)
                    ?? $vehicles->first(fn (Vehicle $v) => str_contains($this->normalizeAlnum($v->registration_number), $needle)
                        || str_contains($needle, $this->normalizeAlnum($v->registration_number)));

                if ($matched) {
                    $data['vehicle_id'] = $matched->id;
                    $data['vehicle_registration'] = $matched->registration_number;
                }
            }
        }

        $data['company_card_id'] = null;
        $data['company_card_label'] = null;

        if (! empty($data['card_last_four'])) {
            $lastFour = preg_replace('/\D/', '', (string) $data['card_last_four']);
            if (strlen($lastFour) === 4) {
                $cards = CompanyCard::active()->orderBy('card_name')->get();
                $matchedCard = $cards->first(fn (CompanyCard $c) => $c->last_four === $lastFour)
                    ?? $cards->first(fn (CompanyCard $c) => str_contains($c->card_name, $lastFour));

                if ($matchedCard) {
                    $data['company_card_id'] = $matchedCard->id;
                    $data['company_card_label'] = $matchedCard->displayLabel();
                }
            }
        }

        if (! empty($data['vendor_trn'])) {
            $matchedVendor = Vendor::where('trn', (string) $data['vendor_trn'])->first();
            if ($matchedVendor) {
                if (empty($data['vendor_name']) || $this->isOcrNoiseLine((string) $data['vendor_name'])) {
                    $data['vendor_name'] = $matchedVendor->name;
                }
                if (empty($data['vendor_address']) && ! empty($matchedVendor->address)) {
                    $data['vendor_address'] = $matchedVendor->address;
                }
            }
        }

        if (! empty($data['vendor_name']) && $this->isOcrNoiseLine((string) $data['vendor_name'])) {
            $data['vendor_name'] = null;
        }
        if (! empty($data['vendor_address']) && $this->isOcrNoiseLine((string) $data['vendor_address'])) {
            $data['vendor_address'] = null;
        }

        return $data;
    }

    protected function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Normalize common OCR spacing artifacts around colons and currency
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * @param  list<string>  $lines
     * @return array{0: ?string, 1: ?string}
     */
    protected function extractVendor(array $lines, string $text, ?string $vendorTrn = null): array
    {
        $knownVendors = [
            ['pattern' => '/\bEM[AO]R[AO]T\b/i', 'name' => 'Emarat', 'brand' => 'emarat'],
            ['pattern' => '/\bENOC(?:\s+RETAIL(?:\s+LLC)?)?\b/i', 'name' => 'ENOC Retail LLC', 'brand' => 'enoc'],
            ['pattern' => '/\bEPPCO\b/i', 'name' => 'EPPCO', 'brand' => 'eppco'],
            ['pattern' => '/\bADNOC(?:\s+DISTRIBUTION)?\b/i', 'name' => 'ADNOC Distribution', 'brand' => 'adnoc'],
            ['pattern' => '/\bDANUBE(?:\s+(?:BUILDING\s+MATERIALS|HOME))?\b/i', 'name' => 'Danube Building Materials', 'brand' => 'danube'],
            ['pattern' => '/\bAL[\s\-]*FUTTAIM\b/i', 'name' => 'Al-Futtaim Building Materials', 'brand' => 'alfuttaim'],
            ['pattern' => '/\bACE\s+HARDWARE\b/i', 'name' => 'ACE Hardware', 'brand' => 'ace'],
            ['pattern' => '/\bSPEEDY\s+HARDWARE\b/i', 'name' => 'Speedy Hardware', 'brand' => 'hardware'],
            ['pattern' => '/\bCARREFOUR\b/i', 'name' => 'Carrefour', 'brand' => 'supermarket'],
            ['pattern' => '/\bLULU\b/i', 'name' => 'LuLu Hypermarket', 'brand' => 'supermarket'],
            ['pattern' => '/\bSALIK\b/i', 'name' => 'Salik', 'brand' => 'salik'],
            ['pattern' => '/\bDUBAI\s+MUNICIPALITY\b/i', 'name' => 'Dubai Municipality', 'brand' => 'municipality'],
            ['pattern' => '/\bRTA\b/i', 'name' => 'RTA Dubai', 'brand' => 'rta'],
        ];

        foreach ($knownVendors as $known) {
            if (preg_match($known['pattern'], $text)) {
                $name = $known['name'];
                // If Emarat has station name like "Dana" right below, optionally preserve clean "Emarat"
                if ($known['brand'] === 'emarat' && preg_match('/\bDana\b/i', $text)) {
                    $name = 'Emarat - Dana';
                }

                return [$name, $known['brand']];
            }
        }

        // Known UAE supplier TRNs when stylized logos (e.g. Emarat eagle) are not OCR'd
        $knownTrns = [
            '100293326300003' => ['name' => 'Emarat', 'brand' => 'emarat'],
            '100221692500003' => ['name' => 'ENOC Retail LLC', 'brand' => 'enoc'],
        ];
        if ($vendorTrn && isset($knownTrns[$vendorTrn])) {
            $entry = $knownTrns[$vendorTrn];
            $name = $entry['name'];
            if ($entry['brand'] === 'emarat' && preg_match('/\bDana\b/i', $text)) {
                $name = 'Emarat - Dana';
            }

            return [$name, $entry['brand']];
        }

        // Restrict generic company detection to supplier header lines before Bill To / Customer block
        $headerLines = [];
        foreach (array_slice($lines, 0, 14) as $line) {
            if (preg_match('/\b(BILL\s+TO|SHIP\s+TO|SOLD\s+TO|CUSTOMER\s*(?:NAME|DETAILS)?|CONSIGNEE|BUYER|RICH\s*MOUNT)\b/i', $line)) {
                break;
            }
            $headerLines[] = $line;
        }

        // Generic fallback: look for explicit legal/company suffixes (LLC, Trading, etc.) first
        foreach ($headerLines as $line) {
            if (preg_match('/\b(L\.?L\.?C\.?|EST\.?|W\.?L\.?L\.?|P\.?J\.?S\.?C\.?|F\.?Z\.?E\.?|F\.?Z\.?C\.?O\.?|TRADING|HARDWARE|MATERIALS|ENTERPRISES|SUPERMARKET|RESTAURANT|CAFETERIA|CONTRACTING|INTERIORS|ENGINEERING|INDUSTRIES|TECHNICAL|LIMITED|LTD\.?|CO\.?)\b/i', $line)) {
                $clean = $this->cleanVendorLine($this->stripVendorLineNoise($line));
                if ($clean !== null) {
                    return [$clean, null];
                }
            }
        }

        // Handle explicit "Vendor:" / "Supplier:" / "Company:" label if printed
        if (preg_match('/\b(?:SUPPLIER|VENDOR|COMPANY(?:\s+NAME)?|FROM)\s*[:\-]\s*([^\r\n]{3,120})/i', $text, $m)) {
            $clean = $this->cleanVendorLine($this->stripVendorLineNoise($m[1]));
            if ($clean !== null && ! preg_match('/\bRICH\s*MOUNT\b/i', $clean)) {
                return [$clean, null];
            }
        }

        foreach (array_slice($headerLines, 0, 8) as $line) {
            if (preg_match('/\b(TAX\s+INVOICE|INVOICE\s*(?:NO|DATE|#)|RECEIPT|TRN|VAT|DATE|TEL|PHONE|P\.?\s*O\.?\s*BOX|DUBAI|ABU\s+DHABI|SHARJAH|UAE|SITE\s+\d|PAGE\s+\d|GRAND\s*TOTAL|TOTAL\s*AMOUNT|NET\s*TOTAL|SUB[\s\-]*TOTAL|AMOUNT\s*(?:PAID|DUE)?|PAYMENT|AUTH\s*CODE|APPROVAL|TERMINAL|MEMBER\s*ID|PUMP\s*NO|BATCH)\b/i', $line)) {
                continue;
            }
            $clean = $this->cleanVendorLine($this->stripVendorLineNoise($line));
            if ($clean !== null) {
                return [$clean, null];
            }
        }

        return [null, null];
    }

    protected function stripVendorLineNoise(string $line): string
    {
        $stripped = preg_split('/\s+(?:TAX\s+INVOICE|INVOICE\s*(?:NO|NUM|#|DATE)|TRN\b|VAT\s*REG|TAX\s*REG|TEL\.?\b|PHONE\b|P\.?\s*O\.?\s*BOX\b)/i', $line)[0] ?? $line;

        return trim($stripped, " \t-:|,");
    }

    protected function cleanVendorLine(string $line): ?string
    {
        if ($this->isOcrNoiseLine($line)) {
            return null;
        }

        $clean = preg_replace('/[^A-Za-z0-9&\-\.\'\s]/', ' ', $line) ?? $line;
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);

        if (mb_strlen($clean) < 3 || is_numeric($clean) || preg_match_all('/[A-Za-z]/', $clean) < 3 || $this->isOcrNoiseLine($clean)) {
            return null;
        }

        // Ignore OCR gibberish with mostly 1-2 character fragments
        $words = explode(' ', $clean);
        $meaningful = array_filter($words, fn (string $w) => mb_strlen($w) >= 3);
        if (empty($meaningful)) {
            return null;
        }

        return mb_substr($clean, 0, 120);
    }

    /**
     * Detect background texture / logo OCR gibberish (e.g. fabric weave producing many 1-2 char fragments or brackets).
     */
    protected function isOcrNoiseLine(string $line): bool
    {
        $trimmed = trim($line);
        if ($trimmed === '') {
            return true;
        }

        if (preg_match_all('/[{}\[\]~^<>`]/', $trimmed) >= 2) {
            return true;
        }

        $tokens = preg_split('/\s+/', $trimmed) ?: [];
        $count = count($tokens);
        if ($count < 4) {
            return false;
        }

        $shortCount = 0;
        $strangeMixCount = 0;
        $totalAlphaLen = 0;

        foreach ($tokens as $tok) {
            $alnum = preg_replace('/[^A-Za-z0-9]/', '', $tok) ?? '';
            $len = mb_strlen($alnum);
            $totalAlphaLen += $len;
            if ($len <= 2) {
                $shortCount++;
            }
            if ($len >= 2 && $len <= 4 && preg_match('/^[a-z]{2,3}$|^[A-Z][a-z]$/', $alnum)) {
                $strangeMixCount++;
            }
        }

        if (($shortCount / $count) >= 0.45) {
            return true;
        }

        if ($count >= 6 && ($totalAlphaLen / $count) < 2.9 && ! preg_match('/\b(?:L\.?L\.?C|DUBAI|UAE|BOX|TRN|VAT|TOTAL|AED)\b/i', $trimmed)) {
            return true;
        }

        if ($count >= 6 && ($strangeMixCount / $count) >= 0.55) {
            return true;
        }

        return false;
    }

    protected function extractTrn(string $text): ?string
    {
        // Prefer supplier TRN before the Bill To / Customer section so buyer TRN is never picked first
        $sections = preg_split('/\b(?:BILL\s+TO|SHIP\s+TO|SOLD\s+TO|CUSTOMER\s*(?:DETAILS|NAME)?|BUYER)\b/i', $text, 2);
        $headerSection = $sections[0] ?? $text;

        foreach ([$headerSection, $text] as $chunk) {
            if (trim($chunk) === '') {
                continue;
            }

            if (preg_match('/(?:T\.?\s*R\.?\s*N\.?|TAX\s*REG(?:ISTRATION)?(?:\s*(?:NO|NUM|NUMBER))?|VAT\s*REG(?:ISTRATION)?(?:\s*(?:NO|NUM|NUMBER))?|VAT\s*(?:NO|NUM|NUMBER|#))\s*(?:NO|NUM|NUMBER|#)?[:.\s#-]*([0-9OIl][0-9OIl\s\-]{11,24}[0-9OIl])/i', $chunk, $m)) {
                $digits = preg_replace('/\D/', '', strtr($m[1], ['O' => '0', 'o' => '0', 'I' => '1', 'l' => '1'])) ?? '';
                if (strlen($digits) >= 13 && strlen($digits) <= 15) {
                    return $digits;
                }
            }

            // Standard 15-digit UAE TRN starting with 100 (allow spaces/hyphens from OCR)
            if (preg_match('/\b(100(?:[\s\-]?\d){12})\b/', $chunk, $m)) {
                $digits = preg_replace('/\D/', '', $m[1]) ?? '';
                if (strlen($digits) === 15) {
                    return $digits;
                }
            }
        }

        return null;
    }

    protected function detectCategory(string $text, ?string $vendorBrand): string
    {
        if (in_array($vendorBrand, ['emarat', 'enoc', 'eppco', 'adnoc'], true)
            || preg_match('/\b(FUEL|PETROL|DIESEL|SUPER\s*98|E[\-\s]*PLUS|SPECIAL|PUMP\s*NO|ODOMETER|LITRE|LTR)\b/i', $text)) {
            return 'fuel';
        }

        if (preg_match('/\b(PARKING|MAWAQIF|PARKONIC)\b/i', $text)) {
            return 'parking';
        }

        if (preg_match('/\b(AIRLINE|FLIGHT|AIRWAYS|EMIRATES|ETIHAD|FLYDUBAI|METRO|NOL\s*CARD|TAXI|UBER|CAREEM)\b/i', $text)) {
            return 'travelling';
        }

        if (in_array($vendorBrand, ['salik', 'rta'], true)
            || preg_match('/\b(TOLL|TRANSPORT|DELIVERY|FREIGHT|COURIER)\b/i', $text)) {
            return 'transport';
        }

        if (in_array($vendorBrand, ['municipality'], true)
            || preg_match('/\b(MUNICIPALITY|PERMIT|GATE\s*PASS|APPROVAL\s+FEE|TASHEEL|AMER|LICENSE\s+FEE)\b/i', $text)) {
            return 'permits';
        }

        if (preg_match('/\b(CLEANING|HOUSEKEEPING|JANITORIAL|SANITATION)\b/i', $text)) {
            return 'housekeeping';
        }

        if (preg_match('/\b(SOFTWARE|SUBSCRIPTION|CLOUD|DOMAIN|HOSTING|IT\s*SERVICE|INTERNET|DIGITAL)\b/i', $text)) {
            return 'digital_it';
        }

        if (preg_match('/\b(DRILL|GRINDER|SAW|HAMMER|WRENCH|DISC|BLADE|TOOLS?|EQUIPMENT|COMPRESSOR)\b/i', $text)) {
            return 'asset_purchase';
        }

        if (in_array($vendorBrand, ['danube', 'alfuttaim', 'ace', 'hardware'], true)
            || preg_match('/\b(CEMENT|STEEL|GYPSUM|PAINT|PLYWOOD|TIMBER|PIPE|CABLE|WIRE|SAND|AGGREGATE|HARDWARE|BUILDING\s+MATERIAL)\b/i', $text)) {
            return 'purchase';
        }

        if (preg_match('/\b(RESTAURANT|CAFETERIA|CAFE|COFFEE|BAKERY|LUNCH|DINNER|BREAKFAST|MEAL|CATERING|SANDWICH|BIRYANI)\b/i', $text)) {
            return 'meals';
        }

        if (preg_match('/\b(LABOR|LABOUR|WAGES|DAILY\s+WORKER)\b/i', $text)) {
            return 'wages';
        }

        return 'purchase';
    }

    protected function extractDate(string $text): ?string
    {
        // 1. Labeled date or explicit DD/MM/YYYY or DD-MM-YYYY or DD.MM.YYYY
        $patterns = [
            '/(?:DATE|DATED)[:\s]*(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](20\d{2})\b/i',
            '/\b(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](20\d{2})\b/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $p1 = (int) $m[1];
                    $p2 = (int) $m[2];
                    $year = (int) $m[3];

                    // UAE format is DD/MM/YYYY; fall back to MM/DD/YYYY only if day > 12 fits second slot
                    if ($p2 >= 1 && $p2 <= 12 && $p1 >= 1 && $p1 <= 31 && checkdate($p2, $p1, $year)) {
                        return sprintf('%04d-%02d-%02d', $year, $p2, $p1);
                    }
                    if ($p1 >= 1 && $p1 <= 12 && $p2 >= 1 && $p2 <= 31 && checkdate($p1, $p2, $year)) {
                        return sprintf('%04d-%02d-%02d', $year, $p1, $p2);
                    }
                }
            }
        }

        // 2. ISO date YYYY-MM-DD
        if (preg_match('/\b(20\d{2})[\/\-](0[1-9]|1[0-2])[\/\-](0[1-9]|[12]\d|3[01])\b/', $text, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return "{$m[1]}-{$m[2]}-{$m[3]}";
            }
        }

        // 3. Textual month (e.g., 21 Oct 2026, 21-Nov-2026, 21/Nov/2026)
        if (preg_match('/\b(\d{1,2})[\s\-\/\.]+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec)[a-z]*[\s,\-\/\.]+(20\d{2})\b/i', $text, $m)) {
            $parsed = strtotime("{$m[1]} {$m[2]} {$m[3]}");
            if ($parsed !== false) {
                return date('Y-m-d', $parsed);
            }
        }

        // 4. Fallback: YYYYMMDD embedded inside POS Invoice No / Payment Transaction No (e.g., 202611061275041788328 or 0010492026102120070008919853)
        if (preg_match('/(?:INVOICE|RECEIPT|TRANSACTION|TXN|BATCH|STAN)[\s\S]{0,60}?(202\d)(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])/i', $text, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return "{$m[1]}-{$m[2]}-{$m[3]}";
            }
        }

        return null;
    }

    /**
     * The supplier's address block: the lines printed under the vendor name, up to the TRN /
     * "Tax Invoice" / "Bill To" line. Only lines that look like an address are kept.
     *
     * @param  array<int, string>  $lines
     */
    protected function extractVendorAddress(array $lines, ?string $vendorName): ?string
    {
        $start = 0;
        $matchedVendor = false;

        if ($vendorName) {
            $vendorNorm = $this->normalizeAlnum($vendorName);
            $vendorWords = array_values(array_filter(
                explode(' ', preg_replace('/[^a-z0-9\s]/i', ' ', strtolower($vendorName)) ?? ''),
                fn (string $w) => strlen($w) >= 3 && ! in_array($w, ['llc', 'est', 'fze', 'fzco', 'wll', 'ltd', 'limited', 'retail', 'dana'], true)
            ));

            foreach ($lines as $i => $line) {
                if (preg_match('/\b(BILL\s+TO|SHIP\s+TO|CUSTOMER|BUYER|RICH\s*MOUNT)\b/i', $line)) {
                    break;
                }
                if (stripos($line, $vendorName) !== false
                    || ($vendorNorm !== '' && str_contains($this->normalizeAlnum($line), $vendorNorm))
                    || (count($vendorWords) >= 1 && collect($vendorWords)->take(2)->every(fn (string $w) => stripos($line, $w) !== false))) {
                    $start = $i + 1;
                    $matchedVendor = true;
                    break;
                }
            }
        }

        $addressHint = '/(?:\b(?:P\.?\s?O\.?\s*BOX|POBOX|OFFICE|BUILDING|BLDG|TOWER|STREET|ST\.|ROAD|RD\.?|AREA|INDUSTRIAL|IND\.?|SHOP|WAREHOUSE|PLOT|SUITE|FLAT|FLOOR|NEAR|OPP\.?|BEHIND|PARK|BRANCH|CENTRE|CENTER|QUOZ|DEIRA|BUR\s+DUBAI|NAIF|KARAMA|QUSAIS|JEBEL\s+ALI|MUSSAFAH|ABU\s+HAIL|DUBAI|SHARJAH|ABU\s*DHABI|AJMAN|AL\s*AIN|RAS\s*AL\s*KHAIMAH|FUJAIRAH|UMM\s*AL|U\.?A\.?E\.?)\b|\b(?:TEL|PH(?:ONE)?|MOB(?:ILE)?|FAX)\.?\s*(?::|\+?\d[\d\s\-]{5,})|\b(?:E-?MAIL|EMAIL)\s*[:.]\s*\S+|[\w.+\-]+@[\w\-]+\.[\w.]+|\bWWW\.[A-Z0-9\-]+\.[A-Z]{2,}|\+971\b|\b0[24679][\-\s]\d{6,7}\b)/i';
        $hardStop = '/\b(BILL\s+TO|SHIP\s+TO|SOLD\s+TO|CUSTOMER|BUYER|SL#?|SR\.?\s*NO|ITEM\s+DESC|DESCRIPTION\s+QTY|RECEIPT\s*NO|PAYMENT\s*METHOD)\b/i';
        $metaStop = '/\b(TRN|TAX\s+REG|VAT\s+REG|TAX\s+INVOICE|INVOICE|DATE)\b/i';

        $address = [];
        foreach (array_slice($lines, $start, 10) as $line) {
            if (preg_match($hardStop, $line)) {
                break;
            }
            if ($this->isOcrNoiseLine($line)) {
                continue;
            }
            if (preg_match($metaStop, $line)) {
                // If an address fragment sits beside TRN / Invoice No in a 2-column PDF row, keep the left address part
                $leftPart = trim((string) (preg_split('/\s*(?:\bTRN\b|\bTAX\s+REG|\bVAT\s+REG|\bTAX\s+INVOICE\b|\bINVOICE\s*(?:NO|#|DATE)\b|\bDATE\b)[:.\s]?/i', $line)[0] ?? ''), " \t,;|");
                if ($leftPart !== '' && ! $this->isOcrNoiseLine($leftPart) && preg_match($addressHint, $leftPart)) {
                    $address[] = $leftPart;
                }
                if ($address && ! $matchedVendor) {
                    break;
                }
                if ($matchedVendor && preg_match('/^\s*(?:TRN|TAX\s+REG|VAT\s+REG|TAX\s+INVOICE)\b/i', $line) && $address) {
                    break;
                }

                continue;
            }
            if (preg_match($addressHint, $line)) {
                $address[] = trim($line, " \t,;|");
            }
        }

        return $address ? mb_substr(implode("\n", $address), 0, 500) : null;
    }

    /**
     * Invoice item rows such as "1 PVC CYLINDRICAL VERTICAL TANK 1 1,500.00 1,500.00 75.00 1,575.00"
     * (Sl, Description, Qty, Rate, Gross, VAT, Amount Inc. VAT).
     * A row only counts when its numbers agree (qty × rate = gross and gross + VAT = amount), so totals
     * lines are ignored. Fuel-slip lines ("Diesel 45.20 3.15 142.38") are VAT-inclusive and deliberately not read.
     *
     * @param  array<int, string>  $lines
     * @return array<int, array{description: string, quantity: float, rate: float, gross: float, vat_amount: float}>
     */
    protected function extractLineItems(array $lines): array
    {
        $money = '(\d{1,3}(?:,\d{3})*(?:\.\d{1,2})|\d+\.\d{1,2})';
        $pattern = '/^(?:\d{1,3}[\s.)]+)?(.{3,}?)\s+(\d{1,6}(?:\.\d{1,3})?)\s+'.$money.'\s+'.$money.'\s+'.$money.'\s+'.$money.'\s*$/';
        $num = fn (string $v) => (float) str_replace(',', '', $v);

        $items = [];
        foreach ($lines as $line) {
            if (! preg_match($pattern, $line, $m)) {
                continue;
            }

            $description = trim($m[1], " \t-:|");
            [$quantity, $rate, $gross, $vat, $amount] = [$num($m[2]), $num($m[3]), $num($m[4]), $num($m[5]), $num($m[6])];

            if (! preg_match('/[A-Za-z]{3}/', $description)
                || preg_match('/\b(TOTAL|SUBTOTAL|BALANCE)\b/i', $description)
                || $quantity <= 0
                || abs($quantity * $rate - $gross) > 0.05
                || abs($gross + $vat - $amount) > 0.05) {
                continue;
            }

            $items[] = [
                'description' => mb_substr($description, 0, 255),
                'quantity' => $quantity,
                'rate' => $rate,
                'gross' => $gross,
                'vat_amount' => $vat,
            ];
        }

        return $items;
    }

    /**
     * LPO No., payment Terms and Job Details as printed on UAE supplier tax invoices.
     * "PO Box" is deliberately not treated as an LPO.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    protected function extractInvoiceReferences(string $text): array
    {
        $lpo = null;
        $lpoLabel = '(?:L\.?\s*P\.?\s*O\.?|LOCAL\s+PURCHASE\s+ORDER|PURCHASE\s+ORDER|CUST(?:OMER)?\.?\s*P\.?\s*O\.?(?!\s*BOX)|P\.?\s*O\.?(?!\s*BOX)\s*(?:NO|NUM|NUMBER|REF|#))';
        if (preg_match('/\b'.$lpoLabel.'[ \t]*(?:NO|NUM|NUMBER|REF|#)?[ \t]*[:.\-#=]*[ \t]*([A-Z0-9][A-Z0-9\-\/\.]{0,30})\b/i', $text, $m)
            && preg_match('/\d/', $m[1])) {
            $lpo = rtrim(trim($m[1]), '.');
        } elseif (preg_match('/\b'.$lpoLabel.'[ \t]*(?:NO|NUM|NUMBER|REF|#)?[ \t]*[:.\-#=]*\R[ \t]*(?!(?:TERMS|DATE|INVOICE|JOB|TRN|BILL\s+TO)\b)([A-Z0-9][A-Z0-9\-\/]{0,30})\b/i', $text, $m)
            && preg_match('/\d/', $m[1])) {
            $lpo = trim($m[1]);
        }

        $terms = null;
        if (preg_match('/\b(?:PAYMENT\s+)?TERMS\s*[:.]?\s*(\d{1,3}(?:\s*DAYS?)?|NET\s*\d{1,3}(?:\s*DAYS?)?|CASH|CREDIT|C\.?O\.?D\.?|IMMEDIATE|ADVANCE)\b/i', $text, $m)) {
            $terms = trim($m[1]);
        }

        $job = null;
        if (preg_match('/\bJOB\s*(?:DETAILS?|NO|NUMBER|REF(?:ERENCE)?|#)\s*[:.]?\s*([A-Z0-9][A-Z0-9\-\/]{1,30})\b/i', $text, $m)
            && preg_match('/\d/', $m[1])) {
            $job = trim($m[1]);
        }

        return [$lpo, $terms, $job];
    }

    protected function extractBillNumber(string $text): ?string
    {
        $receiptNo = null;
        if (preg_match('/\bRECEIPT\s*(?:NO|NUM|NUMBER|#)?[:.\s]*([A-Z0-9][A-Z0-9\-\/]{3,24})\b/i', $text, $m)) {
            $receiptNo = trim($m[1]);
        }

        $invoiceNo = null;
        if (preg_match('/\b(?:TAX\s+)?INVOICE\s*(?:NO|NUM|NUMBER|#)[:.\s]*(?:\R\s*)?([A-Z0-9][A-Z0-9\-\/]{3,32})\b/i', $text, $m)) {
            $candidate = trim($m[1]);
            // Avoid matching words like "FEE" or "SUMMARY" on noisy headers
            if (preg_match('/\d{3,}/', $candidate)) {
                $invoiceNo = $candidate;
            }
        }

        $billNo = null;
        if (preg_match('/\b(?:BILL|REF(?:ERENCE)?)\s*(?:NO|NUM|NUMBER|#)[:.\s]*([A-Z0-9][A-Z0-9\-\/]{3,24})\b/i', $text, $m)) {
            if (preg_match('/\d{3,}/', $m[1])) {
                $billNo = trim($m[1]);
            }
        }

        // Prefer compact invoice number (< 18 chars, e.g. INV-2026-0041); if invoice number is a 20+ digit POS sequence and Receipt No exists, prefer clean Receipt No
        if ($invoiceNo !== null && strlen($invoiceNo) <= 16) {
            return $invoiceNo;
        }
        if ($receiptNo !== null) {
            return $receiptNo;
        }
        if ($invoiceNo !== null) {
            return $invoiceNo;
        }

        return $billNo;
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    protected function extractPaymentMethod(string $text): array
    {
        $cardLastFour = null;

        // Masked card pattern e.g. 518055******7965, ****1648, XXXX 7965
        if (preg_match('/(?:\*{3,}|X{3,}|\d{4,6}[*xX]{2,})\s*(\d{4})\b/', $text, $m)) {
            $cardLastFour = $m[1];
        } elseif (preg_match('/(?:CARD\s*(?:NO|NUMBER)|TOKEN\s*(?:NO|NUMBER)|TOKENNO)[^\w\r\n]{0,6}(?:\d\s*\n\s*)?\d{5,16}(\d{4})\b/i', $text, $m)) {
            // Handles noisy OCR where ****** asterisks between BIN and last-4 are dropped (e.g. 518055447965 / 534931648)
            $cardLastFour = $m[1];
        }

        $isCard = $cardLastFour !== null
            || preg_match('/\b(?:PAYMENT\s*METHOD[:\s]*(?:BANK(?:\s+CARD)?|CARD|VISA|MASTERCARD|DEBIT|CREDIT)|BANK\s*CARD|VISA|MASTERCARD|APPROVAL\s*CODE|AUTH\s*CODE|PAN\s*SEQ)\b/i', $text);

        if ($isCard) {
            return ['card', $cardLastFour];
        }

        if (preg_match('/\bPAYMENT\s*(?:METHOD)?[:\s]*CASH\b|\bCASH\s*(?:PAID|TENDERED|PAYMENT)\b/i', $text)) {
            return ['cash', null];
        }

        return ['cash', null];
    }

    /**
     * @param  list<string>  $lines
     */
    protected function extractVehicleNumber(string $text, array $lines): ?string
    {
        $patterns = [
            '/\bVEHICLE[ ]*(?:NO|NUM|NUMBER|#)?[:.\- ]*([A-Z0-9][A-Z0-9\- ]{1,15})/i',
            '/\bPLATE[ ]*(?:NO|NUM|NUMBER|#)?[:.\- ]*([A-Z0-9][A-Z0-9\- ]{1,15})/i',
            // OCR artifact fallback observed on Emarat receipt ("Vehicle No:" misread as "vocono a7910")
            '/\bv[eo][ch][il1o]{1,3}n[o0][ ]+[a-z]?(\d{3,6})\b/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $raw = trim($m[1]);
                // Stop before trailing noise tokens like "ed" / "Points"
                $raw = preg_split('/\s+(?:ed|points|odometer|pump|product)\b/i', $raw)[0] ?? $raw;
                $raw = trim($raw, " .-:/\t\n\r");
                // Must contain at least 2 digits to be a vehicle/plate number
                if (preg_match('/\d{2,}/', $raw)) {
                    // Clean up OCR letter-before-digits artifact when it's strictly a lowercase letter before 4-5 digits like "a7910"
                    if (preg_match('/^[a-z](\d{4,5})$/', $raw, $digitMatch)) {
                        return $digitMatch[1];
                    }

                    return mb_substr(strtoupper($raw), 0, 20);
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     * @return array{subtotal: ?float, vat_amount: ?float, vat_rate: float, grand_total: ?float}
     */
    protected function extractAmounts(string $text, array $lines): array
    {
        $vatAmount = $this->findVatAmount($lines, $text);
        $explicitSubtotal = $this->findSubtotal($lines, $text);
        $hasVatMention = (bool) preg_match('/\b(VAT|TAX\s*INVOICE|TRN|5\s*%)\b/i', $text);
        $isZeroVat = (bool) preg_match('/\bVAT\s*(?:RATE)?[:\s]*0\s*%/i', $text) && ! preg_match('/\b5\s*%/i', $text);

        $vatRate = $isZeroVat ? 0.0 : ($hasVatMention ? 0.05 : 0.05);

        // If VAT amount found is 0 and explicitly shown as 0.00
        if ($vatAmount !== null && $vatAmount == 0.0 && $isZeroVat) {
            $vatRate = 0.0;
        }

        $expectedFromVat = ($vatAmount !== null && $vatAmount > 0 && $vatRate > 0)
            ? round($vatAmount * (1 + $vatRate) / $vatRate, 2)
            : null;

        $grandTotal = $this->findGrandTotal($lines, $text, $expectedFromVat);

        // Fallback to fuel Qty * Price = Total row (e.g. "50.24 4.28 215.03") or VAT consistency match
        if ($grandTotal === null) {
            $grandTotal = $this->findFuelLineTotal($lines, $text);
        }

        if ($grandTotal === null && $expectedFromVat !== null) {
            foreach ($this->findDecimalCandidates($text) as $cand) {
                if (abs($cand - $expectedFromVat) <= 0.25) {
                    $grandTotal = $cand;
                    break;
                }
                // Recover leading Dirham glyph merged as an extra digit (e.g. "Đ215.03" read as "2215.03")
                $candStr = number_format($cand, 2, '.', '');
                if (strlen($candStr) >= 7) {
                    $trimmed = (float) substr($candStr, 1);
                    if ($trimmed > 0 && abs($trimmed - $expectedFromVat) <= 0.25) {
                        $grandTotal = $trimmed;
                        break;
                    }
                }
            }
            if ($grandTotal === null && $explicitSubtotal === null) {
                $grandTotal = $expectedFromVat;
            }
        }

        $subtotal = null;

        if ($grandTotal !== null) {
            if ($vatRate == 0.0) {
                $subtotal = $grandTotal;
                $vatAmount = 0.0;
            } else {
                // 1. Check if explicit subtotal / line-item net amount matches grandTotal / 1.05
                if ($explicitSubtotal !== null && abs(($explicitSubtotal * 1.05) - $grandTotal) <= 0.05) {
                    $subtotal = round($explicitSubtotal, 2);
                    $vatAmount = round($grandTotal - $subtotal, 2);
                } else {
                    // 2. Scan all numeric amounts in text to see if a pre-VAT line total exists (e.g. ENOC 171.43 for 180.00)
                    $candidates = $this->findDecimalCandidates($text);
                    foreach ($candidates as $cand) {
                        if ($cand > 0 && $cand < $grandTotal && abs(($cand * 1.05) - $grandTotal) <= 0.05) {
                            $subtotal = round($cand, 2);
                            $vatAmount = round($grandTotal - $subtotal, 2);
                            break;
                        }
                    }
                }

                // 3. If VAT amount was explicitly extracted and consistent (~5% of net)
                if ($subtotal === null && $vatAmount !== null && $vatAmount > 0 && $vatAmount < $grandTotal) {
                    $net = round($grandTotal - $vatAmount, 2);
                    if (abs(($net * 0.05) - $vatAmount) <= 0.05) {
                        $subtotal = $net;
                    }
                }

                // 4. Default mathematical split for UAE 5% VAT-inclusive total
                if ($subtotal === null) {
                    $subtotal = round($grandTotal / 1.05, 2);
                    $vatAmount = round($grandTotal - $subtotal, 2);
                }
            }
        } elseif ($explicitSubtotal !== null) {
            $subtotal = round($explicitSubtotal, 2);
            $vatAmount = round($subtotal * $vatRate, 2);
            $grandTotal = round($subtotal + $vatAmount, 2);
        }

        return [
            'subtotal' => $subtotal,
            'vat_amount' => $vatAmount,
            'vat_rate' => $vatRate,
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * Extract fuel-row total when Qty * Rate ≈ Line Total (e.g. "50.24 4.28 215.03").
     *
     * @param  list<string>  $lines
     */
    protected function findFuelLineTotal(array $lines, string $text): ?float
    {
        foreach ($lines as $line) {
            if (preg_match('/\b(\d{1,4}[.,]\d{1,2})\s+(\d{1,2}[.,]\d{2})\s+(?:[^\d\r\n]{0,4}\s*)?(\d{1,6}(?:,\d{3})*[.,]\d{2})\b/u', $line, $m)) {
                $qty = (float) str_replace(',', '.', $m[1]);
                $rate = (float) str_replace(',', '.', $m[2]);
                $total = (float) str_replace(',', '.', preg_replace('/,(?=\d{3}[.,])/', '', $m[3]) ?? $m[3]);
                if ($qty > 0 && $rate > 0 && $total > 0 && abs(($qty * $rate) - $total) <= 0.15) {
                    return round($total, 2);
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     */
    protected function findGrandTotal(array $lines, string $text, ?float $expectedFromVat = null): ?float
    {
        $candidates = [];
        $totalKeyword = '/(?:\b(?:GRAND\s*T[O0]T[AEIL1!|]+|NET\s*T[O0]T[AEIL1!|]+|AMOUNT\s*(?:PAID|DUE)|B[AO]NK)\b|\bT[O0]T[AEIL1!|]{2,}\s*(?:AMOUNT|DUE|PAYABLE)?)/iu';
        $skipLine = '/\b(SUB[\s\-]*TOTAL|TAXABLE|VAT\s*AMT|VAT\s*RATE|UNIT\s*PRICE|ODOMETER|POINTS|DISCOUNT|TOTAL\s*QTY|PAYMENT\s*METHOD)\b/i';

        foreach ($lines as $i => $line) {
            // Skip subtotal / VAT lines when hunting for Grand Total
            if (preg_match($skipLine, $line)) {
                continue;
            }

            if (preg_match($totalKeyword, $line)) {
                $lineCandidates = [$line];
                if (isset($lines[$i + 1]) && ! preg_match($skipLine, $lines[$i + 1])) {
                    $lineCandidates[] = $lines[$i + 1];
                }

                $foundOnThisLine = false;
                foreach ($lineCandidates as $idx => $targetLine) {
                    $priorityBase = $idx === 0 ? 3 : 2;
                    // Match standard 2-decimal currency amounts even when prefixed by new UAE Dirham glyph (Đ/Ð/D/B/etc.) or commas
                    if (preg_match_all('/(?:^|[\s:A-Za-zÐĐ€£¥¢$=|#~\[\](){}])(\d{1,6}(?:,\d{3})*[.,]\s*\d{2})\b/u', $targetLine, $m)) {
                        foreach ($m[1] as $val) {
                            $cleanVal = preg_replace('/\s+/', '', $val) ?? $val;
                            if (substr_count($cleanVal, '.') === 0 && substr_count($cleanVal, ',') === 1 && preg_match('/,\d{2}$/', $cleanVal)) {
                                $cleanVal = str_replace(',', '.', $cleanVal);
                            } else {
                                $cleanVal = str_replace(',', '', $cleanVal);
                            }
                            $num = (float) $cleanVal;
                            // If a leading Dirham glyph was OCR'd as an extra digit (e.g. "2215.03" when VAT implies ~215), strip leading digit
                            if ($expectedFromVat !== null && strlen((string) (int) $num) >= 4 && abs($num - $expectedFromVat) > 1) {
                                $numStr = number_format($num, 2, '.', '');
                                $trimmed = (float) substr($numStr, 1);
                                if ($trimmed > 0 && abs($trimmed - $expectedFromVat) <= 0.25) {
                                    $num = $trimmed;
                                }
                            }
                            if ($num > 0) {
                                $candidates[] = [
                                    'val' => $num,
                                    'priority' => $priorityBase + (($expectedFromVat !== null && abs($num - $expectedFromVat) <= 0.25) ? 2 : 0),
                                ];
                                $foundOnThisLine = true;
                            }
                        }
                    }
                    if ($foundOnThisLine) {
                        break;
                    }
                }

                if (! $foundOnThisLine && preg_match('/\bTOTAL[:\s]+(?:AED|DHS)\s*(\d{1,6}(?:,\d{3})*(?:\.\d{1,2})?)\b/i', $line, $m)) {
                    // Integer total explicitly prefixed with AED/DHS (e.g. "TOTAL: AED 180")
                    $num = (float) str_replace(',', '', $m[1]);
                    if ($num > 0) {
                        $candidates[] = ['val' => $num, 'priority' => 2];
                    }
                } elseif (! $foundOnThisLine && preg_match('/(?:TOTAL\s*AMOUNT|AMOUNT|BANK)\b[^\d\r\n]{0,8}[BĐÐDPE]?(\d{3,6})\b/iu', $line, $m)) {
                    // Recover OCR missing decimal point on thermal print (e.g. "B21501" -> 215.01)
                    $digits = $m[1];
                    if (strlen($digits) >= 4) {
                        $implied = (float) (substr($digits, 0, -2).'.'.substr($digits, -2));
                        if ($expectedFromVat !== null && strlen((string) (int) $implied) >= 4 && abs($implied - $expectedFromVat) > 1) {
                            $trimmed = (float) substr(number_format($implied, 2, '.', ''), 1);
                            if ($trimmed > 0 && abs($trimmed - $expectedFromVat) <= 0.25) {
                                $implied = $trimmed;
                            }
                        }
                        $candidates[] = [
                            'val' => $implied,
                            'priority' => 1 + (($expectedFromVat !== null && abs($implied - $expectedFromVat) <= 0.25) ? 2 : 0),
                        ];
                    }
                }
            }
        }

        if (empty($candidates)) {
            return null;
        }

        // Prefer highest priority; on tie prefer last/highest
        usort($candidates, fn (array $a, array $b) => $b['priority'] <=> $a['priority'] ?: $b['val'] <=> $a['val']);

        return $candidates[0]['val'];
    }

    /**
     * @param  list<string>  $lines
     */
    protected function findVatAmount(array $lines, string $text): ?float
    {
        foreach ($lines as $line) {
            if (preg_match('/\b(?:VAT(?:\s*AMT|\s*AMOUNT)?|TAX\s*AMT)\b/i', $line) && ! preg_match('/\b(?:REG(?:ISTRATION)?|RATE|NUMBER|NO)\b/i', $line)) {
                if (preg_match('/(?:AED|DHS)?\s*(\d{1,5}(?:,\d{3})*\.\d{2})\b/i', $line, $m)) {
                    return (float) str_replace(',', '', $m[1]);
                }
            }
        }

        // VAT summary table row right under "CODE PERCENT VAT Amt" (e.g., "C 5% 10.24")
        if (preg_match('/VAT\s*AMT[\s\S]{0,60}?5\s*%?\s+(\d{1,5}\.\d{2})\b/i', $text, $m)) {
            return (float) $m[1];
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     */
    protected function findSubtotal(array $lines, string $text): ?float
    {
        foreach ($lines as $line) {
            if (preg_match('/\b(SUB[\s\-]*TOTAL|TAXABLE\s*AMOUNT|NET\s*AMOUNT|EXCL\.?\s*VAT)\b/i', $line)) {
                if (preg_match('/(?:AED|DHS)?\s*(\d{1,6}(?:,\d{3})*\.\d{2})\b/i', $line, $m)) {
                    return (float) str_replace(',', '', $m[1]);
                }
            }
        }

        return null;
    }

    /**
     * @return list<float>
     */
    protected function findDecimalCandidates(string $text): array
    {
        preg_match_all('/\b(\d{1,6}(?:,\d{3})*\.\d{2})\b/', $text, $matches);

        return array_values(array_unique(array_map(
            fn (string $v) => (float) str_replace(',', '', $v),
            $matches[1] ?? []
        )));
    }

    /**
     * @param  list<string>  $lines
     * @param  array<int, array{description: string, quantity: float, rate: float, gross: float, vat_amount: float}>  $items
     */
    protected function buildDescription(
        array $lines,
        string $text,
        string $category,
        ?string $vendorName,
        ?string $vehicleNumber,
        ?string $cardLastFour,
        array $items = []
    ): ?string {
        $parts = [];

        if ($category === 'fuel') {
            $grade = null;
            if (preg_match('/\b(?:PRODUCT[:\s]+)?(SPECIAL|SUPER\s*98|E[\-\s]*PLUS\s*91|DIESEL|PETROL)\b/i', $text, $m)) {
                $grade = ucwords(strtolower(trim($m[1])));
            }
            $fuelLabel = $grade ? "Fuel ({$grade})" : 'Fuel & Petrol';

            // Extract qty & unit price if present
            if (preg_match('/\b(?:SPECIAL|SUPER|DIESEL|E-PLUS)[^\d\n]{0,15}(\d{1,4}\.\d{1,2})\s+(?:AED\s*)?(\d{1,3}\.\d{2})\b/i', $text, $m)) {
                $qty = $m[1];
                $second = (float) $m[2];
                // In Emarat: Qty 53.22 Price 4.04; in ENOC: Qty 42.05 Amount 171.43 (with UNIT PRICE AED 4.28 elsewhere)
                if ($second > 0 && $second < 15) {
                    $fuelLabel .= " - {$qty} L @ AED {$m[2]}";
                } elseif (preg_match('/\bUNIT\s*PRICE[:\s]*(?:AED\s*)?(\d{1,3}\.\d{2})\b/i', $text, $up)) {
                    $fuelLabel .= " - {$qty} L @ AED {$up[1]}";
                } else {
                    $fuelLabel .= " - {$qty} L";
                }
            }

            $parts[] = $fuelLabel;
        } elseif (! empty($items)) {
            $itemDescs = array_values(array_filter(array_map(
                fn (array $it) => trim((string) ($it['description'] ?? '')),
                array_slice($items, 0, 3)
            )));
            if (! empty($itemDescs)) {
                $parts[] = implode(', ', $itemDescs);
            }
        } else {
            // Collect up to 3 item-looking lines with trailing numeric columns/prices, or clean vendor label
            $itemLines = [];
            $skipLinePattern = '/\b(TOTAL|SUB[\s\-]*TOTAL|GROSS|NET\s+AMOUNT|TAXABLE|VAT|TAX|DATE|TRN|RECEIPT|INVOICE|CHANGE|CASH|CARD|BANK|IBAN|SWIFT|ACCOUNT|BALANCE|POINTS|THANK|AUTH|LPO|TERMS|JOB|BILL\s+TO|SHIP\s+TO|CUSTOMER|TEL|PHONE|FAX|EMAIL|P\.?\s*O\.?\s*BOX|AED|AMOUNT\s+IN\s+WORDS|SIGNATURE|PREPARED)\b/i';
            foreach ($lines as $line) {
                if (preg_match($skipLinePattern, $line)) {
                    continue;
                }
                if (preg_match('/^(?:\d{1,3}[\s.)]+)?(.{3,100}?)\s+(?:(?:\d{1,6}(?:\.\d{1,3})?\s+){0,4}\d{1,3}(?:,\d{3})*(?:\.\d{2})|\d{1,6}(?:\.\d{1,2})?)\s*$/', $line, $m)) {
                    $desc = trim(preg_replace('/[^A-Za-z0-9\s\-\/\(\)\.&,]/', ' ', $m[1]) ?? $m[1]);
                    // Strip trailing numeric columns that slipped into the description capture
                    $desc = trim((string) preg_replace('/(?:\s+\d{1,3}(?:,\d{3})*(?:\.\d{1,3})?)+$/', '', $desc));
                    if (mb_strlen($desc) >= 3 && ! is_numeric($desc) && preg_match('/[A-Za-z]{3}/', $desc)) {
                        $itemLines[] = $desc;
                        if (count($itemLines) >= 3) {
                            break;
                        }
                    }
                }
            }

            if (! empty($itemLines)) {
                $parts[] = implode(', ', $itemLines);
            } elseif ($vendorName) {
                $parts[] = "Purchase from {$vendorName}";
            }
        }

        if ($vehicleNumber) {
            $parts[] = "Vehicle: {$vehicleNumber}";
        }
        if ($cardLastFour) {
            $parts[] = "Card: •••• {$cardLastFour}";
        }

        return ! empty($parts) ? implode(' | ', $parts) : null;
    }

    protected function normalizeAlnum(string $value): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));
    }

    /**
     * Try optional Gemini or OpenAI Vision API if configured in .env.
     *
     * @return array<string, mixed>|null
     */
    protected function tryVisionApi(UploadedFile $file): ?array
    {
        $mime = $file->getMimeType() ?: 'image/jpeg';
        $bytes = @file_get_contents($file->getRealPath());
        if ($bytes === false) {
            return null;
        }
        $base64 = base64_encode($bytes);

        $prompt = <<<'PROMPT'
Extract fields from this UAE expense receipt/tax invoice and return ONLY valid JSON with these keys:
{
  "vendor_name": string|null,
  "vendor_trn": string|null,
  "vendor_address": string|null,
  "category": "purchase"|"asset_purchase"|"asset_purchase_vehicle"|"transport"|"travelling"|"fuel"|"meals"|"parking"|"permits"|"wages"|"housekeeping"|"digital_it"|"other",
  "date": "YYYY-MM-DD"|null,
  "bill_number": string|null,
  "lpo_number": string|null,
  "payment_terms": string|null,
  "job_reference": string|null,
  "type": "cash"|"card",
  "card_last_four": string|null,
  "vehicle_number": string|null,
  "subtotal": number|null,
  "vat_amount": number|null,
  "vat_rate": 0.05|0,
  "grand_total": number|null,
  "items": [{"description": string, "quantity": number, "rate": number, "gross": number, "vat_amount": number|null, "amount": number|null}],
  "description": string|null
}
Notes:
- UAE receipts show dates in DD/MM/YYYY or DD-MM-YYYY; convert to YYYY-MM-DD.
- "subtotal" must be the pre-VAT amount (excluding 5% VAT). If receipt only prints Total incl. 5% VAT and VAT amount, subtract VAT amount from Total.
- category: "purchase" = materials/tools/site fuel/rental, "asset_purchase" = FA & equipments, "asset_purchase_vehicle" = vehicle purchase, "transport" = delivery & transportation/freight/toll, "travelling" = air/metro/taxi travel, "fuel" = vehicle fuel, "meals" = food & refreshment, "parking" = vehicle parking fees, "permits" = permit & gate pass / government fees, "wages" = outside labour wages, "housekeeping" = cleaning/housekeeping, "digital_it" = digital & IT service/software, else "other".
- For fuel receipts (Emarat, ENOC, ADNOC, EPPCO), set category="fuel" and extract vehicle_number (e.g. "87910", "29980") and fuel summary in description.
- If paid by bank/card/Visa/Mastercard, set type="card" and extract 4-digit card_last_four if visible.
- "items" lists every product/service row of the invoice table (Description, Qty, Rate, Gross, VAT, Amount Inc. VAT); use [] when the receipt has no item table (e.g. fuel slips).
- "vendor_address" is the supplier's own address block under its name (office, PO Box, area, city, phone/email), one line per printed line; never the "Bill To" customer address.
- "bill_number" is the Invoice No. / Receipt No. "lpo_number" is the LPO No. (never the PO Box). "payment_terms" is the Terms value as printed (e.g. "0", "30 days"). "job_reference" is the Job Details / Job No. value (e.g. "P-5445").
PROMPT;

        $geminiKey = config('services.gemini.key');
        if ($geminiKey) {
            try {
                $model = config('services.gemini.model', 'gemini-2.5-flash');
                $response = Http::timeout(25)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$geminiKey}",
                    [
                        'contents' => [[
                            'parts' => [
                                ['text' => $prompt],
                                ['inline_data' => ['mime_type' => $mime, 'data' => $base64]],
                            ],
                        ]],
                        'generationConfig' => [
                            'responseMimeType' => 'application/json',
                            'temperature' => 0.1,
                        ],
                    ]
                );

                if ($response->successful()) {
                    $jsonText = data_get($response->json(), 'candidates.0.content.parts.0.text');
                    if (is_string($jsonText) && ($decoded = $this->decodeVisionJson($jsonText))) {
                        return $decoded;
                    }
                }
            } catch (\Throwable) {
                // Fall through to next provider / OCR
            }
        }

        $openAiKey = config('services.openai.key');
        if ($openAiKey && str_starts_with($mime, 'image/')) {
            try {
                $model = config('services.openai.model', 'gpt-4o-mini');
                $response = Http::withToken($openAiKey)->timeout(25)->post(
                    'https://api.openai.com/v1/chat/completions',
                    [
                        'model' => $model,
                        'response_format' => ['type' => 'json_object'],
                        'temperature' => 0.1,
                        'messages' => [[
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => $prompt],
                                ['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$base64}"]],
                            ],
                        ]],
                    ]
                );

                if ($response->successful()) {
                    $jsonText = data_get($response->json(), 'choices.0.message.content');
                    if (is_string($jsonText) && ($decoded = $this->decodeVisionJson($jsonText))) {
                        return $decoded;
                    }
                }
            } catch (\Throwable) {
                // Fall through
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function decodeVisionJson(string $raw): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($raw)) ?? trim($raw);
        $decoded = json_decode($clean, true);
        if (! is_array($decoded)) {
            return null;
        }

        return [
            'vendor_name' => $decoded['vendor_name'] ?? null,
            'vendor_trn' => $decoded['vendor_trn'] ?? null,
            'vendor_address' => isset($decoded['vendor_address']) ? mb_substr((string) $decoded['vendor_address'], 0, 500) : null,
            'category' => ExpenseCategory::tryFrom((string) ($decoded['category'] ?? ''))?->value ?? ExpenseCategory::Purchase->value,
            'date' => $decoded['date'] ?? null,
            'bill_number' => $decoded['bill_number'] ?? null,
            'lpo_number' => isset($decoded['lpo_number']) ? (string) $decoded['lpo_number'] : null,
            'payment_terms' => isset($decoded['payment_terms']) ? (string) $decoded['payment_terms'] : null,
            'job_reference' => isset($decoded['job_reference']) ? (string) $decoded['job_reference'] : null,
            'items' => collect(is_array($decoded['items'] ?? null) ? $decoded['items'] : [])
                ->filter(fn ($item) => is_array($item) && (! empty($item['description']) || (float) ($item['rate'] ?? 0) > 0))
                ->map(fn ($item) => [
                    'description' => mb_substr((string) ($item['description'] ?? ''), 0, 255),
                    'quantity' => (float) ($item['quantity'] ?? 1) ?: 1.0,
                    'rate' => round((float) ($item['rate'] ?? 0), 2),
                    'gross' => round((float) ($item['gross'] ?? 0), 2),
                    'vat_amount' => isset($item['vat_amount']) ? round((float) $item['vat_amount'], 2) : null,
                ])
                ->take(100)->values()->all(),
            'type' => in_array($decoded['type'] ?? 'cash', ['cash', 'card'], true) ? $decoded['type'] : 'cash',
            'card_last_four' => $decoded['card_last_four'] ?? null,
            'vehicle_number' => $decoded['vehicle_number'] ?? null,
            'subtotal' => isset($decoded['subtotal']) ? round((float) $decoded['subtotal'], 2) : null,
            'vat_amount' => isset($decoded['vat_amount']) ? round((float) $decoded['vat_amount'], 2) : null,
            'vat_rate' => isset($decoded['vat_rate']) && (float) $decoded['vat_rate'] == 0.0 ? 0.0 : 0.05,
            'grand_total' => isset($decoded['grand_total']) ? round((float) $decoded['grand_total'], 2) : null,
            'description' => $decoded['description'] ?? null,
        ];
    }

    protected function canRunShellExec(): bool
    {
        if (! function_exists('shell_exec')) {
            return false;
        }

        $disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));

        return ! in_array('shell_exec', $disabled, true);
    }

    protected function tryServerCliOcr(UploadedFile $file): ?string
    {
        if (! $this->canRunShellExec()) {
            return null;
        }

        $path = $file->getRealPath();
        if (! $path || ! is_file($path)) {
            return null;
        }

        $mime = $file->getMimeType() ?: '';
        $ext = strtolower($file->getClientOriginalExtension());

        if ($mime === 'application/pdf' || $ext === 'pdf') {
            $pdftotext = trim((string) @shell_exec('command -v pdftotext 2>/dev/null'));
            if ($pdftotext !== '') {
                $cmd = escapeshellcmd($pdftotext).' '.escapeshellarg($path).' - 2>/dev/null';
                $out = trim((string) @shell_exec($cmd));
                if ($out !== '') {
                    return $out;
                }
            }

            return null;
        }

        $tesseract = trim((string) @shell_exec('command -v tesseract 2>/dev/null'));
        if ($tesseract !== '') {
            $cmd = escapeshellcmd($tesseract).' '.escapeshellarg($path).' stdout --psm 6 2>/dev/null';
            $out = trim((string) @shell_exec($cmd));
            if ($out !== '') {
                return $out;
            }
        }

        return null;
    }
}
