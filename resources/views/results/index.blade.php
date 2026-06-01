@extends('layouts.app')

@section('title', 'Student Results')

@section('content')
<div class="card">
    <div class="card-title">Student Results</div>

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
        <p style="font-size:13px; color:#555; margin-bottom:12px;">
            Course: <strong>{{ $courseCode }}</strong> |
            Students: <strong>{{ $results->count() }}</strong> |
            Subjects: <strong>{{ $subjects->count() }}</strong>
        </p>

        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Roll No</th>
                        <th class="text-left">Student Name</th>
                        <th>College</th>
                        <th>Type</th>
                        @foreach($subjects as $sub)
                            <th colspan="3">Sub {{ $sub->subject_code }}</th>
                        @endforeach
                        <th>Grand Total</th>
                    </tr>
                    <tr style="background:#2d6ba4;">
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        @foreach($subjects as $sub)
                            <th>TI</th>
                            <th>TU</th>
                            <th>Total</th>
                        @endforeach
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($results as $i => $student)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $student['roll_no'] }}</td>
                        <td class="text-left">{{ $student['student_name'] }}</td>
                        <td>{{ $student['college_code'] }}</td>
                        <td>{{ $student['exam_type'] }}</td>
                        @foreach($subjects as $sub)
                            @php $s = $student['subjects'][$sub->subject_code] ?? null; @endphp
                            <td>{{ $s ? $s['ti'] : '-' }}</td>
                            <td>{{ $s ? $s['tu'] : '-' }}</td>
                            <td><strong>{{ $s ? $s['total'] : '-' }}</strong></td>
                        @endforeach
                        <td><strong>{{ $student['grand_total'] }}</strong></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p style="color:#888; font-style:italic;">Select a course above to view results.</p>
    @endif
</div>
@endsection
