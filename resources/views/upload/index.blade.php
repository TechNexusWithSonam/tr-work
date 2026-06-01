@extends('layouts.app')

@section('title', 'Upload CSV')

@section('content')
<div class="card" style="max-width:600px; margin-top:16px;">
    <div class="card-title">Upload Marks CSV</div>

    <form method="POST" action="{{ route('upload.store') }}" enctype="multipart/form-data">
        @csrf

        <div class="form-group">
            <label for="course_code">Course Code *</label>
            <select name="course_code" id="course_code" class="form-control" required>
                <option value="">-- Select or type Course Code --</option>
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
            <small style="color:#888; font-size:12px;">
                Expected columns: centrecode, CourseCode, SubjectCode, RollNo, StudentName,
                CollegeCode, TIMARKS, TUMARKS, ModerationMarks, examtype, DataType
            </small>
        </div>

        <button type="submit" class="btn btn-success">Import CSV</button>
    </form>
</div>

<div class="card" style="max-width:600px;">
    <div class="card-title">CSV Format Reference</div>
    <table>
        <thead>
            <tr>
                <th>Column</th>
                <th>Description</th>
                <th>Example</th>
            </tr>
        </thead>
        <tbody>
            <tr><td class="text-left">centrecode</td><td class="text-left">Centre / Exam Code</td><td>14</td></tr>
            <tr><td class="text-left">CourseCode</td><td class="text-left">Course Code</td><td>1281</td></tr>
            <tr><td class="text-left">SubjectCode</td><td class="text-left">Subject Code</td><td>11007</td></tr>
            <tr><td class="text-left">RollNo</td><td class="text-left">Student Roll Number</td><td>700166</td></tr>
            <tr><td class="text-left">StudentName</td><td class="text-left">Full Name</td><td>ACHAL DEVIDAS MOHANKAR</td></tr>
            <tr><td class="text-left">CollegeCode</td><td class="text-left">College Code</td><td>'014</td></tr>
            <tr><td class="text-left">TIMARKS</td><td class="text-left">Theory Internal Marks</td><td>5</td></tr>
            <tr><td class="text-left">TUMARKS</td><td class="text-left">Theory University Marks</td><td>22</td></tr>
            <tr><td class="text-left">ModerationMarks</td><td class="text-left">Moderation (NULL if none)</td><td>NULL</td></tr>
            <tr><td class="text-left">examtype</td><td class="text-left">R = Regular, etc.</td><td>R</td></tr>
            <tr><td class="text-left">DataType</td><td class="text-left">Data type label</td><td>Valuation</td></tr>
        </tbody>
    </table>
</div>
@endsection
