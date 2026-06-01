<?php

namespace App\Http\Controllers;

use App\Models\College;
use App\Models\Course;
use App\Models\Mark;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CsvUploadController extends Controller
{
    public function index()
    {
        $courses = Course::orderBy('course_code')->get();
        return view('upload.index', compact('courses'));
    }

    public function upload(Request $request)
    {
        $request->validate([
            'csv_file'    => 'required|file|mimes:csv,txt|max:20480',
            'course_code' => 'required|integer',
        ]);

        $file       = $request->file('csv_file');
        $courseCode = (int) $request->input('course_code');
        $handle     = fopen($file->getRealPath(), 'r');

        if (!$handle) {
            return back()->withErrors(['csv_file' => 'Could not read the file.']);
        }

        $headers = fgetcsv($handle);
        if (!$headers) {
            fclose($handle);
            return back()->withErrors(['csv_file' => 'CSV file is empty or unreadable.']);
        }

        $headers   = array_map('trim', $headers);
        $headerMap = array_flip($headers);

        // Auto-detect format by checking for key columns
        if (isset($headerMap['TIMARKS'])) {
            $result = $this->importMarksFormat($handle, $headers, $headerMap, $courseCode);
        } elseif (isset($headerMap['StudRegdNumber'])) {
            $result = $this->importEnrollmentFormat($handle, $headers, $headerMap, $courseCode);
        } else {
            fclose($handle);
            return back()->withErrors(['csv_file' => 'Unknown CSV format. Expected columns: TIMARKS (marks format) or StudRegdNumber (enrollment format).']);
        }

        fclose($handle);

        if (isset($result['error'])) {
            return back()->withErrors(['csv_file' => $result['error']]);
        }

        return redirect()->route('results.index', ['course_code' => $courseCode])
            ->with('success', "Import complete ({$result['type']}): {$result['inserted']} records inserted, {$result['skipped']} skipped.");
    }

    // -------------------------------------------------------------------------
    // Format 1: centrecode, CourseCode, SubjectCode, RollNo, ... TIMARKS, TUMARKS
    // -------------------------------------------------------------------------
    private function importMarksFormat($handle, array $headers, array $headerMap, int $courseCode): array
    {
        $required = ['centrecode', 'CourseCode', 'SubjectCode', 'RollNo', 'StudentName',
                     'CollegeCode', 'TIMARKS', 'TUMARKS', 'ModerationMarks', 'examtype', 'DataType'];

        foreach ($required as $col) {
            if (!isset($headerMap[$col])) {
                return ['error' => "Marks format: missing required column: {$col}"];
            }
        }

        $inserted = 0;
        $skipped  = 0;

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) < count($headers)) { $skipped++; continue; }

                $data       = array_combine($headers, $row);
                $rowCourse  = (int) trim($data['CourseCode']);

                if ($rowCourse !== $courseCode) { $skipped++; continue; }

                $centreCode  = (int) trim($data['centrecode']);
                $subjectCode = (int) trim($data['SubjectCode']);
                $rollNo      = (int) trim($data['RollNo']);
                $studentName = trim($data['StudentName']);
                $collegeCode = ltrim(trim($data['CollegeCode']), "'");
                $tiMarks     = is_numeric(trim($data['TIMARKS'])) ? (int) trim($data['TIMARKS']) : 0;
                $tuMarks     = is_numeric(trim($data['TUMARKS'])) ? (int) trim($data['TUMARKS']) : 0;
                $moderation  = strtoupper(trim($data['ModerationMarks'])) === 'NULL' ? null : (is_numeric(trim($data['ModerationMarks'])) ? (int) trim($data['ModerationMarks']) : null);
                $examType    = trim($data['examtype']);
                $dataType    = trim($data['DataType']);

                College::firstOrCreate(['centre_code' => $centreCode, 'college_code' => $collegeCode]);
                Course::firstOrCreate(['course_code' => $rowCourse]);
                Subject::firstOrCreate(['subject_code' => $subjectCode], ['course_code' => $rowCourse]);
                Student::updateOrCreate(
                    ['roll_no' => $rollNo],
                    ['student_name' => $studentName, 'college_code' => $collegeCode, 'course_code' => $rowCourse]
                );

                Mark::create([
                    'centre_code'      => $centreCode,
                    'course_code'      => $rowCourse,
                    'subject_code'     => $subjectCode,
                    'roll_no'          => $rollNo,
                    'student_name'     => $studentName,
                    'college_code'     => $collegeCode,
                    'ti_marks'         => $tiMarks,
                    'tu_marks'         => $tuMarks,
                    'moderation_marks' => $moderation,
                    'exam_type'        => $examType,
                    'data_type'        => $dataType,
                ]);

                $inserted++;
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['error' => 'Marks import failed: ' . $e->getMessage()];
        }

        return ['type' => 'Marks', 'inserted' => $inserted, 'skipped' => $skipped];
    }

    // -------------------------------------------------------------------------
    // Format 2: CourseCode, ExamTypeCode, ExamYMCode, StudRegdNumber, ...
    // -------------------------------------------------------------------------
    private function importEnrollmentFormat($handle, array $headers, array $headerMap, int $courseCode): array
    {
        $required = ['CourseCode', 'ExamTypeCode', 'ExamYMCode', 'StudRegdNumber',
                     'StudyInstituteCode', 'SubjectCode', 'SubjectName', 'SubjectType',
                     'SYCode', 'CentreCode', 'TOWNCODE', 'NewRollNo', 'Attendance',
                     'MALLPRACTICE', 'EnrollmentNo', 'StudentLName', 'MotherName',
                     'ABCID', 'Medium', 'Gender', 'Category'];

        foreach ($required as $col) {
            if (!isset($headerMap[$col])) {
                return ['error' => "Enrollment format: missing required column: {$col}"];
            }
        }

        $inserted = 0;
        $skipped  = 0;

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) < count($headers)) { $skipped++; continue; }

                $data      = array_combine($headers, $row);
                $rowCourse = (int) trim($data['CourseCode']);

                if ($rowCourse !== $courseCode) { $skipped++; continue; }

                $rollNo       = (int) trim($data['NewRollNo']);
                $subjectCode  = (int) trim($data['SubjectCode']);
                $centreCode   = is_numeric(trim($data['CentreCode'])) ? (int) trim($data['CentreCode']) : null;
                $instituteCode = ltrim(trim($data['StudyInstituteCode']), "'");
                $townCode     = ltrim(trim($data['TOWNCODE']), "'");
                $studentName  = trim($data['StudentLName']);
                $enrollmentNo = $this->normalizeScientific($data['EnrollmentNo']);
                $abcId        = $this->normalizeScientific($data['ABCID']);
                $attendance   = strtoupper(trim($data['Attendance']));
                $attendance   = in_array($attendance, ['A', 'P']) ? $attendance : null;
                $malpractice  = strtoupper(trim($data['MALLPRACTICE'])) === 'NULL' ? null : trim($data['MALLPRACTICE']);
                $malpractice  = ($malpractice === '') ? null : $malpractice;
                $syCode       = is_numeric(trim($data['SYCode'])) ? (int) trim($data['SYCode']) : null;

                Course::firstOrCreate(['course_code' => $rowCourse]);
                Subject::firstOrCreate(
                    ['subject_code' => $subjectCode],
                    ['subject_name' => trim($data['SubjectName']), 'course_code' => $rowCourse]
                );
                Student::updateOrCreate(
                    ['roll_no' => $rollNo],
                    ['student_name' => $studentName, 'college_code' => $instituteCode, 'course_code' => $rowCourse]
                );

                StudentEnrollment::create([
                    'course_code'          => $rowCourse,
                    'exam_type_code'       => trim($data['ExamTypeCode']),
                    'exam_ym_code'         => trim($data['ExamYMCode']),
                    'stud_regd_number'     => trim($data['StudRegdNumber']),
                    'study_institute_code' => $instituteCode,
                    'subject_code'         => $subjectCode,
                    'subject_name'         => trim($data['SubjectName']),
                    'subject_type'         => trim($data['SubjectType']),
                    'sy_code'              => $syCode,
                    'centre_code'          => $centreCode,
                    'town_code'            => $townCode,
                    'roll_no'              => $rollNo,
                    'attendance'           => $attendance,
                    'malpractice'          => $malpractice,
                    'enrollment_no'        => $enrollmentNo,
                    'student_name'         => $studentName,
                    'mother_name'          => trim($data['MotherName']) ?: null,
                    'abc_id'               => $abcId,
                    'medium'               => trim($data['Medium']) ?: null,
                    'gender'               => trim($data['Gender']) ?: null,
                    'category'             => trim($data['Category']) ?: null,
                ]);

                $inserted++;
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['error' => 'Enrollment import failed: ' . $e->getMessage()];
        }

        return ['type' => 'Enrollment', 'inserted' => $inserted, 'skipped' => $skipped];
    }

    // Convert scientific notation like "2.03E+13" to plain integer string
    private function normalizeScientific($value): ?string
    {
        $val = trim($value);
        if ($val === '' || strtoupper($val) === 'NULL' || $val === '0') return null;
        if (stripos($val, 'E') !== false) {
            return number_format((float) $val, 0, '.', '');
        }
        return $val;
    }
}
