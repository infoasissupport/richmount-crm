@php
    use App\Models\WorkCompletionCertificate as WCC;
    use Illuminate\Support\Facades\Storage;

    /*
     * Work Completion Report (company form RMC-WCR), rendered by dompdf.
     * Page 1: details, job type, inspection check points, scope, comments, signatories.
     * Next pages: site photos, three rows per page — a plain two-column grid,
     * or Before (left) / After (right) pairs when photo_layout = before_after.
     */
    $docNumber = $wcc->certificate_number . ' [' . $project->project_number . ']';
    $logo = public_path('images/rich-mount-logo.png');
    $jobTypes = $wcc->job_types ?? [];
    $box = fn (bool $on) => $on ? '☒' : '☐';

    // Fit a stored photo inside a fixed box without stretching it (dompdf has no object-fit).
    // A preview's not-yet-saved uploads carry their temporary file in preview_path.
    $fit = function ($photo, int $maxW, int $maxH) {
        if (! $photo) return null;
        $path = $photo->preview_path ?? Storage::disk('public')->path($photo->file_path);
        if (! is_file($path)) return null;
        [$w, $h] = @getimagesize($path) ?: [0, 0];
        if (! $w || ! $h) return null;
        $scale = min($maxW / $w, $maxH / $h);
        return ['src' => $path, 'w' => (int) floor($w * $scale), 'h' => (int) floor($h * $scale)];
    };

    $isPairs = $wcc->photo_layout === 'before_after';
    $photoRows = $isPairs
        ? collect($wcc->photoPairs())
        : $wcc->photos->where('position', 'photo')->values()->chunk(2)->map(fn ($c) => $c->values());
    $photoPages = $photoRows->chunk(3);
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $wcc->certificate_number }} - Work Completion Report</title>
    <style>
        @page { margin: 150px 42px 60px 42px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10.5px; color: #111; margin: 0; }
        .box-glyph { font-family: 'DejaVu Sans', sans-serif; font-size: 12px; }

        /* repeated on every page */
        #page-head { position: fixed; top: -128px; left: 0; right: 0; height: 120px; }
        #page-head .doc-meta td { font-size: 9px; color: #444; padding: 1px 14px 1px 0; }
        #page-head .logo { position: absolute; top: -6px; right: 0; width: 130px; text-align: center; }
        #page-head .logo img { width: 112px; }
        #page-head h1 { position: absolute; top: 72px; left: 0; right: 0; margin: 0; text-align: center; color: #C00000; font-size: 22px; font-weight: bold; letter-spacing: .3px; }

        table.grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.grid.fixed { table-layout: fixed; }
        table.inner { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.grid table.inner td { border: 0; border-right: 1px solid #111; padding: 6px 8px; }
        table.grid table.inner td.last { border-right: 0; }
        table.grid table.inner tr.top td { border-bottom: 1px solid #111; }
        table.grid td, table.grid th { border: 1px solid #111; padding: 6px 8px; vertical-align: middle; }
        table.grid th, table.grid td.lbl { background: #0B2259; color: #fff; font-weight: normal; text-align: left; }

        table.grid td.c { text-align: center; }
        .sn { text-align: center; }
        .red { color: #C00000; font-weight: bold; }

        table.sign { width: 100%; border-collapse: separate; border-spacing: 0; margin-bottom: 12px; page-break-inside: avoid; }
        table.sign td.gap { width: 4%; }
        table.sign .sbox { width: 48%; border: 1px solid #111; vertical-align: top; padding: 0; }
        table.sign .sbox .h { background: #0B2259; color: #fff; padding: 6px 8px; }
        table.sign .sbox .b { height: 44px; padding: 8px 14px; font-size: 10.5px; }

        table.photos { width: 100%; border-collapse: collapse; }
        table.photos th { background: #0B2259; color: #fff; font-weight: normal; padding: 6px; border: 1px solid #111; text-align: center; }
        table.photos td { width: 50%; height: 262px; page-break-inside: avoid; border: 1px solid #111; text-align: center; vertical-align: middle; padding: 6px; }
        table.photos td.cap { height: auto; padding: 4px 8px; text-align: left; font-size: 9.5px; background: #F2F4F8; }
        table.photos .empty { color: #999; font-size: 9.5px; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    <div id="page-head">
        <table class="doc-meta">
            <tr><td>Document No.:</td><td>{{ $docNumber }}</td></tr>
            <tr><td>Version No.:</td><td>{{ WCC::FORM_VERSION }}</td></tr>
            <tr><td>Effective Date:</td><td>{{ WCC::FORM_EFFECTIVE }}</td></tr>
        </table>
        <div class="logo">
            @if(is_file($logo))<img src="{{ $logo }}" alt="Rich Mount">@else<b>RICH MOUNT</b>@endif
        </div>
        <h1>WORK COMPLETION REPORT</h1>
    </div>

    {{-- Report details --}}
    <table class="grid fixed">
        <tr>
            <td class="lbl" style="width: 17%;">Contractor/Supplier</td>
            <td style="width: 38%;">RICH MOUNT CONTRACTING &amp; INTERIORS L.L.C</td>
            <td class="lbl" style="width: 18%;">P.O. No.</td>
            <td style="width: 27%;">{{ $project->client_po_number ?: '—' }}</td>
        </tr>
        <tr>
            <td class="lbl">Client</td>
            <td>{{ strtoupper($project->client_name) }}</td>
            <td class="lbl">Supplier Quote No.</td>
            <td>{{ $project->quotation?->quote_number ?? '—' }}</td>
        </tr>
        <tr>
            <td class="lbl">Property</td>
            <td>{{ $wcc->property ? strtoupper($wcc->property) : '—' }}</td>
            <td class="lbl">Location</td>
            <td>{{ $wcc->location ? strtoupper($wcc->location) : '—' }}</td>
        </tr>
        <tr>
            <td class="lbl">Work Completion Date</td>
            <td>{{ $wcc->completion_date->format('d-m-Y') }}</td>
            <td class="lbl">Report Date</td>
            <td>{{ $wcc->certificate_date->format('d-m-Y') }}</td>
        </tr>
        <tr>
            <td class="lbl">Work Summary</td>
            <td colspan="3">{{ strtoupper($wcc->work_summary ?: $project->name) }}</td>
        </tr>
        <tr>
            <td class="lbl">Job Type</td>
            <td colspan="3" style="padding: 0;">
                <table class="inner">
                    <tr class="top">
                        @foreach(WCC::JOB_TYPES as $key => $label)
                            <td @class(['last' => $loop->last]) style="width: {{ $loop->first ? '45.8%' : '18.07%' }};"><span class="box-glyph">{{ $box(in_array($key, $jobTypes, true)) }}</span>{{ $label }}</td>
                        @endforeach
                    </tr>
                    <tr>
                        <td><span class="box-glyph">{{ $box(filled($wcc->job_type_other)) }}</span>Other</td>
                        <td class="last" colspan="3">{{ $wcc->job_type_other }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Inspection check points --}}
    <table class="grid">
        <tr>
            <th colspan="2">Inspection Check Points:</th>
            <th style="width: 7%; text-align: center;">Yes</th>
            <th style="width: 7%; text-align: center;">No</th>
            <th style="width: 34%; text-align: center;">Comments:</th>
        </tr>
        @foreach($wcc->checklistRows() as $i => $row)
            <tr>
                <td class="sn" style="width: 4%;">{{ $i + 1 }}.</td>
                <td style="width: 48%;">{{ $row['question'] }}</td>
                <td class="c"><span class="box-glyph">{{ $box($row['answer'] === 'yes') }}</span></td>
                <td class="c">@if($row['answer'] !== null)<span class="box-glyph">{{ $box(in_array($row['answer'], ['no', 'na'], true)) }}</span>@endif</td>
                <td>{{ $row['comment'] ?: ($row['answer'] === 'na' ? 'N/A' : '') }}</td>
            </tr>
        @endforeach
    </table>

    {{-- Scope and inspector's comments --}}
    <table class="grid">
        <tr><th class="sn" style="width: 4%;">Sn.</th><th>Description of Scope as Per Contract/Po</th></tr>
        @foreach($wcc->scopeLines() as $i => $line)
            <tr><td class="sn">{{ $i + 1 }}.</td><td style="height: 34px;">{{ strtoupper($line) }}</td></tr>
        @endforeach
        <tr><th class="sn">Sn.</th><th>Inspector’s Comments</th></tr>
        <tr><td class="sn"></td><td style="height: 54px; vertical-align: top;">{!! nl2br(e($wcc->inspector_comments)) !!}</td></tr>
    </table>

    {{-- Signatories --}}
    <table class="sign">
        <tr>
            <td class="sbox"><div class="h">RM Representative Name &amp; Signature</div><div class="b">{{ strtoupper($wcc->rm_representative_name ?? $engineer?->name ?? '') }}</div></td>
            <td class="gap"></td>
            <td class="sbox"><div class="h">Client Representative &amp; Signature</div><div class="b">{{ strtoupper($wcc->client_representative_name ?? '') }}@if($wcc->client_representative_title)<br><span style="font-size: 9px; color: #555;">{{ $wcc->client_representative_title }}</span>@endif</div></td>
        </tr>
    </table>
    <table class="sign">
        <tr>
            <td class="sbox"><div class="h">RM Manager Name &amp; Signature</div><div class="b">{{ strtoupper($wcc->rm_manager_name ?? '') }}</div></td>
            <td class="gap"></td>
            <td class="sbox"><div class="h">Client Manager Name &amp; Signature</div><div class="b">{{ strtoupper($wcc->client_manager_name ?? '') }}</div></td>
        </tr>
    </table>

    {{-- Site photos: three rows per page --}}
    @foreach($photoPages as $pageIndex => $rows)
        <div class="page-break"></div>
        <table class="photos">
            @if($isPairs)
                <tr><th>Before</th><th>After</th></tr>
            @elseif($loop->first)
                <tr><th colspan="2">Photos</th></tr>
            @endif

            @foreach($rows as $row)
                @php
                    $cells = $isPairs ? [$row['before'], $row['after']] : [$row[0] ?? null, $row[1] ?? null];
                    $caption = $isPairs ? ($row['before']?->caption ?? $row['after']?->caption) : null;
                @endphp
                @if($caption)
                    <tr><td class="cap" colspan="2">{{ $caption }}</td></tr>
                @endif
                <tr>
                    @foreach($cells as $cellIndex => $photo)
                        @php $img = $fit($photo, 320, $isPairs ? 222 : 250); @endphp
                        <td @if($isPairs) style="height: 232px;" @endif>
                            @if($img)
                                <img src="{{ $img['src'] }}" width="{{ $img['w'] }}" height="{{ $img['h'] }}" alt="">
                            @elseif($isPairs)
                                <span class="empty">No {{ $cellIndex === 0 ? 'before' : 'after' }} photo</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    @endforeach
</body>
</html>
