@extends('layouts.app')

@section('title', 'Upload CSV')

@section('content')

<style>
.upload-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-top: 16px;
}
@media (max-width: 960px) {
    .upload-grid { grid-template-columns: 1fr; }
}
.upload-card {
    background: #fff;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    padding: 22px;
    border-top: 4px solid #ccc;
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.upload-card.theory    { border-top-color: #2d6ba4; }
.upload-card.practical { border-top-color: #28a745; }
.upload-card.enrollment{ border-top-color: #e67e22; }

.upload-card-title {
    font-size: 15px;
    font-weight: 700;
    color: #1a3c5e;
    margin-bottom: 2px;
}
.upload-card-sub {
    font-size: 12px;
    color: #777;
    margin-bottom: 4px;
}
.badge {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 8px;
}
.badge-theory     { background: #dce8f5; color: #2d6ba4; }
.badge-practical  { background: #d4edda; color: #155724; }
.badge-enrollment { background: #fdebd0; color: #784212; }

.col-list {
    font-size: 11px;
    color: #555;
    background: #f8f9fa;
    border-radius: 4px;
    padding: 8px 10px;
    font-family: 'Courier New', monospace;
    line-height: 1.7;
}
.col-list span.key-col { color: #c0392b; font-weight: 700; }

.btn-theory     { background: #2d6ba4; color: #fff; }
.btn-theory:hover { background: #1a3c5e; color:#fff; }
.btn-practical  { background: #28a745; color: #fff; }
.btn-practical:hover { background: #1e7e34; color:#fff; }
.btn-enrollment { background: #e67e22; color: #fff; }
.btn-enrollment:hover { background: #ca6f1e; color:#fff; }
</style>

<div style="margin-bottom:14px;">
    <h2 style="font-size:18px; font-weight:700; color:#1a3c5e; margin-bottom:4px;">Upload CSV Data</h2>
    <p style="font-size:13px; color:#666;">Upload each file type separately. All three must be uploaded for a course to generate the complete TR.</p>
</div>

<div class="upload-grid">

    {{-- ── 1. Theory Marks ──────────────────────────────────────────── --}}
    <div class="upload-card theory">
        <div>
            <span class="badge badge-theory">Format 1</span>
            <div class="upload-card-title">Theory Marks</div>
            <div class="upload-card-sub">Columns: TIMARKS &amp; TUMARKS</div>
        </div>

        <div class="col-list">
            centrecode<br>
            CourseCode<br>
            SubjectCode<br>
            RollNo<br>
            StudentName<br>
            CollegeCode<br>
            <span class="key-col">TIMARKS</span><br>
            <span class="key-col">TUMARKS</span><br>
            ModerationMarks<br>
            examtype<br>
            DataType
        </div>

        <form method="POST" action="{{ route('upload.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="form-group" style="margin-bottom:10px;">
                <label style="font-size:12px; font-weight:600; color:#555;">Course Code *</label>
                <select name="course_code" class="form-control" required>
                    <option value="">-- Select --</option>
                    @foreach($courses as $c)
                        <option value="{{ $c->course_code }}">
                            {{ $c->course_code }}{{ $c->course_name ? ' – '.$c->course_name : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin-bottom:12px;">
                <label style="font-size:12px; font-weight:600; color:#555;">Theory CSV File *</label>
                <input type="file" name="csv_file" class="form-control" accept=".csv,.txt" required>
            </div>
            <button type="submit" class="btn btn-theory" style="width:100%;">Upload Theory Marks</button>
        </form>
    </div>

    {{-- ── 2. Practical Marks ───────────────────────────────────────── --}}
    <div class="upload-card practical">
        <div>
            <span class="badge badge-practical">Format 2</span>
            <div class="upload-card-title">Practical Marks</div>
            <div class="upload-card-sub">Columns: PIMARKS &amp; PUMARKS</div>
        </div>

        <div class="col-list">
            centrecode<br>
            CourseCode<br>
            SubjectCode<br>
            RollNo<br>
            StudentName<br>
            CollegeCode<br>
            <span class="key-col">PIMARKS</span><br>
            <span class="key-col">PUMARKS</span><br>
            examtype
        </div>

        <form method="POST" action="{{ route('upload.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="form-group" style="margin-bottom:10px;">
                <label style="font-size:12px; font-weight:600; color:#555;">Course Code *</label>
                <select name="course_code" class="form-control" required>
                    <option value="">-- Select --</option>
                    @foreach($courses as $c)
                        <option value="{{ $c->course_code }}">
                            {{ $c->course_code }}{{ $c->course_name ? ' – '.$c->course_name : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin-bottom:12px;">
                <label style="font-size:12px; font-weight:600; color:#555;">Practical CSV File *</label>
                <input type="file" name="csv_file" class="form-control" accept=".csv,.txt" required>
            </div>
            <button type="submit" class="btn btn-practical" style="width:100%;">Upload Practical Marks</button>
        </form>
    </div>

    {{-- ── 3. Student Enrollment ────────────────────────────────────── --}}
    <div class="upload-card enrollment">
        <div>
            <span class="badge badge-enrollment">Format 3</span>
            <div class="upload-card-title">Student Enrollment</div>
            <div class="upload-card-sub">Column: StudRegdNumber &amp; Attendance</div>
        </div>

        <div class="col-list">
            CourseCode<br>
            ExamTypeCode<br>
            StudRegdNumber<br>
            StudyInstituteCode<br>
            SubjectCode · SubjectType<br>
            CentreCode<br>
            <span class="key-col">NewRollNo</span><br>
            <span class="key-col">Attendance</span><br>
            EnrollmentNo<br>
            StudentLName · MotherName<br>
            Gender · Medium · Category<br>
            ABCID
        </div>

        <form method="POST" action="{{ route('upload.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="form-group" style="margin-bottom:10px;">
                <label style="font-size:12px; font-weight:600; color:#555;">Course Code *</label>
                <select name="course_code" class="form-control" required>
                    <option value="">-- Select --</option>
                    @foreach($courses as $c)
                        <option value="{{ $c->course_code }}">
                            {{ $c->course_code }}{{ $c->course_name ? ' – '.$c->course_name : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin-bottom:12px;">
                <label style="font-size:12px; font-weight:600; color:#555;">Enrollment CSV File *</label>
                <input type="file" name="csv_file" class="form-control" accept=".csv,.txt" required>
            </div>
            <button type="submit" class="btn btn-enrollment" style="width:100%;">Upload Enrollment</button>
        </form>
    </div>

</div>
@endsection
