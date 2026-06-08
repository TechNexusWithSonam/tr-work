@extends('layouts.app')

@section('title', 'Student Results')

@section('content')
<div class="card">
    <div class="card-title">Student Results – Tabulation Register</div>

    <form method="GET" action="{{ route('results.index') }}" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap; margin-bottom:16px;">
        <div class="form-group" style="margin:0; min-width:200px;">
            <label>Course Code</label>
            <select name="course_code" class="form-control">
                <option value="">-- Select Course --</option>
                @foreach($courses as $c)
                    <option value="{{ $c->course_code }}" {{ $courseCode == $c->course_code ? 'selected' : '' }}>
                        {{ $c->course_code }}{{ $c->course_name ? ' - ' . $c->course_name : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary">View Results</button>
        @if($courseCode)
            <a href="{{ route('upload.index') }}" class="btn btn-success">Upload More Data</a>
        @endif
    </form>

    @if($courseCode && $results->isEmpty())
        <p style="color:#888; font-style:italic;">No results found for course {{ $courseCode }}. Please upload a CSV first.</p>
    @elseif($results->isNotEmpty())

        @php
            if (!function_exists('trGradeInfo')) {
                function trGradeInfo(int $total, int $maxMarks): array {
                    if ($maxMarks <= 0) return ['gr' => '-', 'gp' => 0];
                    $pct = ($total / $maxMarks) * 100;
                    if ($pct >= 90) return ['gr' => 'O',   'gp' => 10];
                    if ($pct >= 80) return ['gr' => 'A+',  'gp' => 9];
                    if ($pct >= 70) return ['gr' => 'A',   'gp' => 8];
                    if ($pct >= 60) return ['gr' => 'B+',  'gp' => 7];
                    if ($pct >= 55) return ['gr' => 'B',   'gp' => 6];
                    if ($pct >= 50) return ['gr' => 'C',   'gp' => 5];
                    if ($pct >= 40) return ['gr' => 'P',   'gp' => 4];
                    return ['gr' => 'F', 'gp' => 0];
                }
            }

            $totalMaxMarks = 0;
            $totalMinMarks = 0;
            $totalCredits  = 0;
            foreach ($subjects as $sub) {
                $totalMaxMarks += ($sub->max_tu ?? 0) + ($sub->max_ti ?? 0)
                                + ($sub->max_pu ?? 0) + ($sub->max_pi ?? 0);
                $totalMinMarks += ($sub->min_marks ?? 0);
                $totalCredits  += ($sub->credit ?? 0);
            }
        @endphp

        <p style="font-size:13px; color:#555; margin-bottom:12px;">
            Course: <strong>{{ $courseCode }}</strong> &nbsp;|&nbsp;
            Students: <strong>{{ $results->count() }}</strong> &nbsp;|&nbsp;
            Subjects: <strong>{{ $subjects->count() }}</strong>
            @if($hasMarks) &nbsp;<span style="background:#d4edda;color:#155724;padding:2px 8px;border-radius:3px;font-size:12px;">Marks loaded</span> @endif
            @if($hasEnrollments) &nbsp;<span style="background:#cce5ff;color:#004085;padding:2px 8px;border-radius:3px;font-size:12px;">Enrollment loaded</span> @endif
        </p>

        @php
            $unconfiguredSubs = $subjects->filter(fn($s) =>
                !$s->max_tu && !$s->max_ti && !$s->max_pu && !$s->max_pi
            );
        @endphp
        @if($unconfiguredSubs->isNotEmpty())
            <div style="background:#fff3cd;border:1px solid #ffc107;border-radius:4px;padding:8px 14px;margin-bottom:10px;font-size:12px;color:#856404;">
                ⚠ Max marks not configured for {{ $unconfiguredSubs->count() }} subject(s):
                <strong>{{ $unconfiguredSubs->pluck('subject_code')->implode(', ') }}</strong>
                — grades will show as <code>-|0|0</code>.
                <a href="{{ route('subjects.config') }}?course_code={{ $courseCode }}" style="color:#856404;font-weight:bold;">Configure now →</a>
            </div>
        @endif

        <div style="overflow-x:auto;">
        <table class="tr-tbl">
            <thead>
                <!-- Header row 1: sub numbers with credits + summary labels -->
                <tr>
                    <th rowspan="5" class="th-sm">ROLL<br>NO</th>
                    <th rowspan="5" class="th-sm">LN</th>
                    @if($hasEnrollments)
                        <th rowspan="5" class="th-prn">PRN / ENRL NO</th>
                    @endif
                    <th rowspan="5" class="th-name">NAME OF THE CANDIDATE</th>
                    @if($hasEnrollments)
                        <th rowspan="5" class="th-name">MOTHER'S NAME</th>
                        <th rowspan="5" class="th-sm">CEN</th>
                        <th rowspan="5" class="th-sm">CAT</th>
                        <th rowspan="5" class="th-sm">GEN</th>
                        <th rowspan="5" class="th-sm">MED</th>
                    @else
                        <th rowspan="5" class="th-sm">COL</th>
                        <th rowspan="5" class="th-sm">TYPE</th>
                    @endif
                    @foreach($subjects as $sub)
                        <th colspan="2" class="th-sub-cr" title="{{ $sub->subject_name ?? '' }}">
                            {{ $sub->sub_no ?? $loop->iteration }}(CR:{{ $sub->credit ?? 2 }})
                        </th>
                    @endforeach
                    <th class="th-sm">TOTAL<br>MARKS</th>
                    <th class="th-sm">TOTCR/<br>GP</th>
                    <th class="th-sm">RESULT</th>
                </tr>
                <!-- Header row 2: SUB labels + max totals -->
                <tr>
                    @foreach($subjects as $sub)
                        <th colspan="2" class="th-sub-lbl" title="{{ $sub->subject_name ?? $sub->subject_code }}">
                            {{ $sub->abbreviation ?? ($sub->subject_name ? \Illuminate\Support\Str::limit($sub->subject_name, 10, '') : $sub->subject_code) }}
                        </th>
                    @endforeach
                    <th class="th-sub-lbl">{{ $totalMaxMarks ?: '-' }}</th>
                    <th class="th-sub-lbl">GP</th>
                    <th class="th-sub-lbl"></th>
                </tr>
                <!-- Header row 3: max_tu | max_ti per subject -->
                <tr>
                    @foreach($subjects as $sub)
                        <th class="th-mk">{{ $sub->max_tu ?? ($sub->max_pu ?? '-') }}</th>
                        <th class="th-mk">{{ $sub->max_ti ?? ($sub->max_pi ?? '-') }}</th>
                    @endforeach
                    <th class="th-mk">MAX</th>
                    <th class="th-mk">GP</th>
                    <th class="th-mk">RESULT</th>
                </tr>
                <!-- Header row 4: min marks per subject -->
                <tr>
                    @foreach($subjects as $sub)
                        <th colspan="2" class="th-min">{{ $sub->min_marks ?? '-' }}</th>
                    @endforeach
                    <th class="th-min">{{ $totalMinMarks ?: '-' }}</th>
                    <th class="th-min">SGPA(10)</th>
                    <th class="th-min"></th>
                </tr>
                <!-- Header row 5: GR|GP|GPV labels -->
                <tr>
                    @foreach($subjects as $sub)
                        <th colspan="2" class="th-gr">GR|GP|GPV</th>
                    @endforeach
                    <th class="th-gr"></th>
                    <th class="th-gr"></th>
                    <th class="th-gr"></th>
                </tr>
            </thead>

            <tbody>
            @foreach($results as $i => $student)
            @php
                $sumGPV    = 0;
                $earnedCr  = 0;
                $anyFail   = false;
                $gInfo     = [];

                foreach ($subjects as $sub) {
                    $sc     = $sub->subject_code;
                    $s      = $student['subjects'][$sc] ?? null;
                    $maxSub = ($sub->max_tu ?? 0) + ($sub->max_ti ?? 0)
                            + ($sub->max_pu ?? 0) + ($sub->max_pi ?? 0);
                    $cr     = $sub->credit ?? 0;
                    $minMk  = $sub->min_marks ?? 0;

                    if ($s && $s['total'] !== null && $maxSub > 0) {
                        $gi   = trGradeInfo((int)$s['total'], $maxSub);
                        $fail = ($s['total'] < $minMk);
                        $gpv  = $fail ? 0 : ($gi['gp'] * $cr);
                        $gInfo[$sc] = [
                            'gr'   => $fail ? 'F'       : $gi['gr'],
                            'gp'   => $fail ? 0         : $gi['gp'],
                            'gpv'  => $gpv,
                            'fail' => $fail,
                        ];
                        if (!$fail) { $sumGPV += $gpv; $earnedCr += $cr; }
                        else        { $anyFail = true; }
                    } else {
                        $gInfo[$sc] = ['gr' => '-', 'gp' => 0, 'gpv' => 0, 'fail' => false];
                    }
                }

                $sgpa        = $earnedCr > 0 ? round($sumGPV / $earnedCr, 2) : 0;
                $resultLabel = $anyFail ? 'FAIL' : ($earnedCr > 0 ? 'PASS' : '-');
            @endphp

            <!-- Student row 1: abbreviations + total-credits column -->
            <tr class="tr-s1">
                <td rowspan="4" class="td-inf td-rn">{{ $student['roll_no'] }}</td>
                <td rowspan="4" class="td-inf">{{ $i + 1 }}</td>
                @if($hasEnrollments)
                    <td rowspan="4" class="td-inf td-prn">{{ $student['enrollment_no'] ?? '-' }}</td>
                @endif
                <td rowspan="4" class="td-inf td-nm text-left">{{ $student['student_name'] }}</td>
                @if($hasEnrollments)
                    <td rowspan="4" class="td-inf td-nm text-left">{{ $student['mother_name'] ?? '-' }}</td>
                    <td rowspan="4" class="td-inf">{{ $student['college_code'] ?? '-' }}</td>
                    <td rowspan="4" class="td-inf">{{ $student['category'] ?? '-' }}</td>
                    <td rowspan="4" class="td-inf">{{ $student['gender'] ?? '-' }}</td>
                    <td rowspan="4" class="td-inf">{{ $student['medium'] ?? '-' }}</td>
                @else
                    <td rowspan="4" class="td-inf">{{ $student['college_code'] }}</td>
                    <td rowspan="4" class="td-inf">{{ $student['exam_type'] }}</td>
                @endif

                @foreach($subjects as $sub)
                    <td colspan="2" class="td-abbr" title="{{ $sub->subject_name ?? $sub->subject_code }}">
                        {{ $sub->abbreviation ?? ($sub->subject_name ? \Illuminate\Support\Str::limit($sub->subject_name, 10, '') : $sub->subject_code) }}
                    </td>
                @endforeach
                <td class="td-sum"></td>
                <td class="td-sum"></td>
                <td class="td-sum"></td>
            </tr>

            <!-- Student row 2: TU | TI marks + earned credits in col B -->
            <tr class="tr-s2">
                @foreach($subjects as $sub)
                    @php
                        $s = $student['subjects'][$sub->subject_code] ?? null;
                        $tuDisp = $s && $s['tu'] !== null ? ($s['tu'] < 0 ? 'AB' : $s['tu']) : '-';
                        $tiDisp = $s && $s['ti'] !== null ? ($s['ti'] < 0 ? 'AB' : $s['ti']) : '-';
                    @endphp
                    <td class="td-tu {{ ($s && $s['tu'] < 0) ? 'td-fail' : '' }}">{{ $tuDisp }}</td>
                    <td class="td-ti {{ ($s && $s['ti'] < 0) ? 'td-fail' : '' }}">{{ $tiDisp }}</td>
                @endforeach
                <td class="td-sum"></td>
                <td class="td-sum cr-val">{{ $earnedCr > 0 ? $earnedCr : '' }}</td>
                <td class="td-sum"></td>
            </tr>

            <!-- Student row 3: per-subject totals + grand total, sumGPV, result -->
            <tr class="tr-s3">
                @foreach($subjects as $sub)
                    @php
                        $s  = $student['subjects'][$sub->subject_code] ?? null;
                        $gd = $gInfo[$sub->subject_code] ?? null;
                        $fl = $gd && $gd['fail'];
                    @endphp
                    <td colspan="2" class="td-stot {{ $fl ? 'td-fail' : '' }}">
                        <strong>{{ $s && $s['total'] !== null ? $s['total'] : '-' }}{{ $fl ? '#' : '' }}</strong>
                    </td>
                @endforeach
                <td class="td-grand"><strong>{{ $student['grand_total'] ?: '-' }}</strong></td>
                <td class="td-gpv"><strong>{{ $sumGPV > 0 ? $sumGPV : '' }}</strong></td>
                <td class="td-result {{ $resultLabel === 'PASS' ? 'td-pass' : ($resultLabel === 'FAIL' ? 'td-fail-r' : '') }}">
                    <strong>{{ $resultLabel }}</strong>
                </td>
            </tr>

            <!-- Student row 4: GR|GP|GPV per subject + SGPA in col B -->
            <tr class="tr-s4">
                @foreach($subjects as $sub)
                    @php $gd = $gInfo[$sub->subject_code] ?? null; @endphp
                    <td colspan="2" class="td-gr {{ ($gd && $gd['fail']) ? 'td-fail' : '' }}">
                        {{ $gd ? "{$gd['gr']}|{$gd['gp']}|{$gd['gpv']}" : '-' }}
                    </td>
                @endforeach
                <td class="td-sum"></td>
                <td class="td-sgpa"><strong>{{ $sgpa > 0 ? $sgpa : '' }}</strong></td>
                <td class="td-sum"></td>
            </tr>
            @endforeach
            </tbody>
        </table>
        </div>

    @else
        <p style="color:#888; font-style:italic;">Select a course above to view results.</p>
    @endif
</div>

<style>
.tr-tbl {
    border-collapse: collapse;
    font-size: 11px;
    font-family: 'Courier New', Courier, monospace;
    width: 100%;
}
.tr-tbl th, .tr-tbl td {
    border: 1px solid #999;
    padding: 3px 5px;
    text-align: center;
    vertical-align: middle;
    white-space: nowrap;
}

/* ---- Header rows ---- */
.tr-tbl thead tr:nth-child(1) th,
.tr-tbl thead tr:nth-child(2) th {
    background: #1a3c5e; color: #fff;
}
.tr-tbl thead tr:nth-child(3) th,
.tr-tbl thead tr:nth-child(4) th {
    background: #2d6ba4; color: #fff; font-size: 10px;
}
.tr-tbl thead tr:nth-child(5) th {
    background: #3d7bbf; color: #dde; font-size: 9px; font-style: italic;
}
.th-sm   { min-width: 36px; }
.th-prn  { min-width: 110px; font-size: 10px; }
.th-name { min-width: 150px; text-align: left; padding-left: 6px; }
.th-sub-cr  { min-width: 80px; }
.th-sub-lbl { font-size: 10px; }
.th-mk  { font-size: 10px; min-width: 30px; }
.th-min { font-size: 10px; }
.th-gr  { font-size: 9px; }

/* ---- Student block borders ---- */
.tr-s1 td { border-top: 2px solid #333; border-bottom: none; }
.tr-s2 td { border-top: none;           border-bottom: none; }
.tr-s3 td { border-top: none;           border-bottom: none; }
.tr-s4 td { border-top: none;           border-bottom: 2px solid #333; }

/* ---- Info/fixed cells (rowspan=4) ---- */
.td-inf { background: #f7f9fc; vertical-align: middle; }
.td-rn  { font-weight: 700; font-size: 12px; }
.td-prn { font-size: 9px; min-width: 110px; }
.td-nm  { text-align: left; padding-left: 6px; min-width: 140px; max-width: 200px; white-space: normal; }

/* ---- Subject data cells ---- */
.td-abbr { font-weight: 700; background: #dde8f5; letter-spacing: 0.5px; }
.td-tu, .td-ti { font-size: 11px; min-width: 28px; }
.td-stot { font-size: 12px; background: #eef2fa; }
.td-gr   { font-size: 10px; color: #222; background: #f8f8f8; }

/* ---- Summary (rightmost) cells ---- */
.td-sum   { background: #f0f0f0; }
.cr-val   { font-weight: 600; color: #1a3c5e; }
.td-grand { background: #e0eee0; font-size: 13px; }
.td-gpv   { background: #e8f4e8; font-size: 12px; color: #1a3c5e; }
.td-sgpa  { background: #e0e8f8; font-size: 12px; color: #1a3c5e; }
.td-result { font-size: 12px; min-width: 52px; }

/* ---- Pass / Fail colouring ---- */
.td-fail   { color: #c0392b !important; background: #fff0f0 !important; }
.td-pass   { color: #155724; background: #d4edda !important; }
.td-fail-r { color: #721c24; background: #f8d7da !important; }
</style>
@endsection
