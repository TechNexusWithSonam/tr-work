@extends('layouts.app')

@section('title', 'Upload CSV')

@section('content')
<div class="card" style="max-width:640px; margin-top:16px;">
    <div class="card-title">Upload CSV Data</div>

    <p style="font-size:13px; color:#555; margin-bottom:16px;">
        The system auto-detects the CSV format. Upload <strong>Marks CSV</strong> (contains TIMARKS/TUMARKS) or
        <strong>Enrollment CSV</strong> (contains StudRegdNumber/Attendance) — both can be uploaded for the same course.
    </p>

    <form method="POST" action="{{ route('upload.store') }}" enctype="multipart/form-data">
        @csrf

        <div class="form-group">
            <label for="course_code">Course Code *</label>
            <select name="course_code" id="course_code" class="form-control" required>
                <option value="">-- Select Course Code --</option>
                @foreach($courses as $c)
                    <option value="{{ $c->course_code }}" {{ old('course_code') == $c->course_code ? 'selected' : '' }}>
                        {{ $c->course_code }}{{ $c->course_name ? ' - ' . $c->course_name : '' }}
                    </option>
                @endforeach
                <option value="1281" {{ old('course_code') == '1281' ? 'selected' : '' }}>1281</option>
            </select>
            <small style="color:#888; font-size:12px;">Only rows matching this course code will be imported.</small>
        </div>

        <div class="form-group">
            <label for="csv_file">CSV File *</label>
            <input type="file" name="csv_file" id="csv_file" class="form-control" accept=".csv,.txt" required>
        </div>

        <button type="submit" class="btn btn-success">Import CSV</button>
    </form>
</div>

<div style="display:flex; gap:16px; flex-wrap:wrap;">
    <div class="card" style="flex:1; min-width:280px;">
        <div class="card-title" style="font-size:15px;">Format 1 — Marks CSV</div>
        <table>
            <thead><tr><th>Column</th><th>Example</th></tr></thead>
            <tbody>
                <tr><td class="text-left">centrecode</td><td>14</td></tr>
                <tr><td class="text-left">CourseCode</td><td>1281</td></tr>
                <tr><td class="text-left">SubjectCode</td><td>11007</td></tr>
                <tr><td class="text-left">RollNo</td><td>700166</td></tr>
                <tr><td class="text-left">StudentName</td><td>ACHAL DEVIDAS MOHANKAR</td></tr>
                <tr><td class="text-left">CollegeCode</td><td>'014</td></tr>
                <tr><td class="text-left">TIMARKS</td><td>5</td></tr>
                <tr><td class="text-left">TUMARKS</td><td>22</td></tr>
                <tr><td class="text-left">ModerationMarks</td><td>NULL</td></tr>
                <tr><td class="text-left">examtype</td><td>R</td></tr>
                <tr><td class="text-left">DataType</td><td>Valuation</td></tr>
            </tbody>
        </table>
    </div>

    <div class="card" style="flex:1; min-width:280px;">
        <div class="card-title" style="font-size:15px;">Format 2 — Enrollment CSV</div>
        <table>
            <thead><tr><th>Column</th><th>Example</th></tr></thead>
            <tbody>
                <tr><td class="text-left">CourseCode</td><td>1241</td></tr>
                <tr><td class="text-left">ExamTypeCode</td><td>R</td></tr>
                <tr><td class="text-left">ExamYMCode</td><td>202512</td></tr>
                <tr><td class="text-left">StudRegdNumber</td><td>A25078031</td></tr>
                <tr><td class="text-left">StudyInstituteCode</td><td>'741</td></tr>
                <tr><td class="text-left">SubjectCode</td><td>11013</td></tr>
                <tr><td class="text-left">SubjectName</td><td>INTRO TO SOCIAL WORK</td></tr>
                <tr><td class="text-left">SubjectType</td><td>TH / PR</td></tr>
                <tr><td class="text-left">NewRollNo</td><td>700791</td></tr>
                <tr><td class="text-left">Attendance</td><td>A / P / NULL</td></tr>
                <tr><td class="text-left">EnrollmentNo</td><td>2.03E+13</td></tr>
                <tr><td class="text-left">StudentLName</td><td>VANSH VINOD YERANE</td></tr>
                <tr><td class="text-left">MotherName</td><td>PUSHPA</td></tr>
                <tr><td class="text-left">Gender</td><td>MALE / FEMALE</td></tr>
                <tr><td class="text-left">Medium</td><td>MARATHI / ENGLISH</td></tr>
                <tr><td class="text-left">Category</td><td>1</td></tr>
            </tbody>
        </table>
    </div>
</div>
@endsection
