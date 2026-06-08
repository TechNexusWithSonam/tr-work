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

        // Auto-detect format by checking key columns
        if (isset($headerMap['TIMARKS'])) {
            $result = $this->importTheoryMarksFormat($handle, $headers, $headerMap, $courseCode);
        } elseif (isset($headerMap['PIMARKS'])) {
            $result = $this->importPracticalMarksFormat($handle, $headers, $headerMap, $courseCode);
        } elseif (isset($headerMap['StudRegdNumber'])) {
            $result = $this->importEnrollmentFormat($handle, $headers, $headerMap, $courseCode);
        } else {
            fclose($handle);
            return back()->withErrors(['csv_file' => 'Unknown CSV format. Expected columns: TIMARKS (theory marks), PIMARKS (practical marks), or StudRegdNumber (enrollment).']);
        }

        fclose($handle);

        if (isset($result['error'])) {
            return back()->withErrors(['csv_file' => $result['error']]);
        }

        return redirect()->route('results.index', ['course_code' => $courseCode])
            ->with('success', "Import complete ({$result['type']}): {$result['inserted']} records inserted/updated, {$result['skipped']} skipped.");
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** Convert 'AB' → -1, 'NULL'/''/non-numeric → 0, otherwise cast to int. */
    private function parseMarks(string $raw): int
    {
        $v = strtoupper(trim($raw));
        if ($v === 'AB')                        return -1;
        if ($v === '' || $v === 'NULL')         return 0;
        if (is_numeric($v))                     return (int) $v;
        return 0;
    }

    /** Convert scientific notation like "2.03E+13" to plain string. */
    private function normalizeScientific(mixed $value): ?string
    {
        $val = trim($value);
        if ($val === '' || strtoupper($val) === 'NULL' || $val === '0') return null;
        if (stripos($val, 'E') !== false) {
            return number_format((float) $val, 0, '.', '');
        }
        return $val;
    }

    // -------------------------------------------------------------------------
    // Format 1 — Theory marks: TIMARKS, TUMARKS, ModerationMarks, DataType
    // -------------------------------------------------------------------------
    private function importTheoryMarksFormat(mixed $handle, array $headers, array $headerMap, int $courseCode): array
    {
        $required = ['centrecode', 'CourseCode', 'SubjectCode', 'RollNo', 'StudentName',
                     'CollegeCode', 'TIMARKS', 'TUMARKS', 'ModerationMarks', 'examtype', 'DataType'];

        foreach ($required as $col) {
            if (!isset($headerMap[$col])) {
                return ['error' => "Theory marks format: missing required column '{$col}'."];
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

                $centreCode  = (int) trim($data['centrecode']);
                $subjectCode = (int) trim($data['SubjectCode']);
                $rollNo      = (int) trim($data['RollNo']);
                $studentName = trim($data['StudentName']);
                $collegeCode = ltrim(trim($data['CollegeCode']), "'");
                $tiMarks     = $this->parseMarks($data['TIMARKS']);
                $tuMarks     = $this->parseMarks($data['TUMARKS']);
                $modRaw      = strtoupper(trim($data['ModerationMarks']));
                $moderation  = ($modRaw === 'NULL' || $modRaw === '') ? null : (is_numeric($modRaw) ? (int)$modRaw : null);
                $examType    = trim($data['examtype']);
                $dataType    = trim($data['DataType']);

                College::firstOrCreate(['centre_code' => $centreCode, 'college_code' => $collegeCode]);
                Course::firstOrCreate(['course_code' => $rowCourse]);
                Subject::firstOrCreate(['subject_code' => $subjectCode], [
                    'course_code'  => $rowCourse,
                    'subject_type' => 'TH',
                ]);
                Student::updateOrCreate(
                    ['roll_no' => $rollNo],
                    ['student_name' => $studentName, 'college_code' => $collegeCode, 'course_code' => $rowCourse]
                );

                Mark::updateOrCreate(
                    ['course_code' => $rowCourse, 'subject_code' => $subjectCode, 'roll_no' => $rollNo],
                    [
                        'centre_code'      => $centreCode,
                        'student_name'     => $studentName,
                        'college_code'     => $collegeCode,
                        'ti_marks'         => $tiMarks,
                        'tu_marks'         => $tuMarks,
                        'moderation_marks' => $moderation,
                        'exam_type'        => $examType,
                        'data_type'        => $dataType,
                    ]
                );

                $inserted++;
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['error' => 'Theory marks import failed: ' . $e->getMessage()];
        }

        return ['type' => 'Theory Marks', 'inserted' => $inserted, 'skipped' => $skipped];
    }

    // -------------------------------------------------------------------------
    // Format 2 — Practical marks: PIMARKS, PUMARKS (no ModerationMarks/DataType)
    // -------------------------------------------------------------------------
    private function importPracticalMarksFormat(mixed $handle, array $headers, array $headerMap, int $courseCode): array
    {
        $required = ['centrecode', 'CourseCode', 'SubjectCode', 'RollNo',
                     'StudentName', 'CollegeCode', 'PIMARKS', 'PUMARKS', 'examtype'];

        foreach ($required as $col) {
            if (!isset($headerMap[$col])) {
                return ['error' => "Practical marks format: missing required column '{$col}'."];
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

                $centreCode  = (int) trim($data['centrecode']);
                $subjectCode = (int) trim($data['SubjectCode']);
                $rollNo      = (int) trim($data['RollNo']);
                $studentName = trim($data['StudentName']);
                $collegeCode = ltrim(trim($data['CollegeCode']), "'");
                $piMarks     = $this->parseMarks($data['PIMARKS']); // practical internal → ti_marks
                $puMarks     = $this->parseMarks($data['PUMARKS']); // practical university → tu_marks
                $examTypeRaw = strtoupper(trim($data['examtype']));
                $examType    = ($examTypeRaw === 'NULL' || $examTypeRaw === '') ? 'R' : trim($data['examtype']);

                College::firstOrCreate(['centre_code' => $centreCode, 'college_code' => $collegeCode]);
                Course::firstOrCreate(['course_code' => $rowCourse]);
                Subject::firstOrCreate(['subject_code' => $subjectCode], [
                    'course_code'  => $rowCourse,
                    'subject_type' => 'PR',
                ]);
                Student::updateOrCreate(
                    ['roll_no' => $rollNo],
                    ['student_name' => $studentName, 'college_code' => $collegeCode, 'course_code' => $rowCourse]
                );

                Mark::updateOrCreate(
                    ['course_code' => $rowCourse, 'subject_code' => $subjectCode, 'roll_no' => $rollNo],
                    [
                        'centre_code'      => $centreCode,
                        'student_name'     => $studentName,
                        'college_code'     => $collegeCode,
                        'ti_marks'         => $piMarks,
                        'tu_marks'         => $puMarks,
                        'moderation_marks' => null,
                        'exam_type'        => $examType,
                        'data_type'        => 'Practical',
                    ]
                );

                $inserted++;
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['error' => 'Practical marks import failed: ' . $e->getMessage()];
        }

        return ['type' => 'Practical Marks', 'inserted' => $inserted, 'skipped' => $skipped];
    }

    // -------------------------------------------------------------------------
    // Format 3 — Student enrollment: StudRegdNumber, Attendance, etc.
    // -------------------------------------------------------------------------
    private function importEnrollmentFormat(mixed $handle, array $headers, array $headerMap, int $courseCode): array
    {
        $required = ['CourseCode', 'ExamTypeCode', 'ExamYMCode', 'StudRegdNumber',
                     'StudyInstituteCode', 'SubjectCode', 'SubjectName', 'SubjectType',
                     'SYCode', 'CentreCode', 'TOWNCODE', 'NewRollNo', 'Attendance',
                     'MALLPRACTICE', 'EnrollmentNo', 'StudentLName', 'MotherName',
                     'ABCID', 'Medium', 'Gender', 'Category'];

        foreach ($required as $col) {
            if (!isset($headerMap[$col])) {
                return ['error' => "Enrollment format: missing required column '{$col}'."];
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

                $rollNo        = (int) trim($data['NewRollNo']);
                $subjectCode   = (int) trim($data['SubjectCode']);
                $centreCodeRaw = ltrim(trim($data['CentreCode']), "'");
                $centreCode    = is_numeric($centreCodeRaw) ? (int) $centreCodeRaw : null;
                $instituteCode = ltrim(trim($data['StudyInstituteCode']), "'");
                $townCode      = ltrim(trim($data['TOWNCODE']), "'");
                $studentName   = trim($data['StudentLName']);
                $subjectType   = strtoupper(trim($data['SubjectType']));
                $enrollmentNo  = $this->normalizeScientific($data['EnrollmentNo']);
                $abcId         = $this->normalizeScientific($data['ABCID']);
                $attendanceRaw = strtoupper(trim($data['Attendance']));
                $attendance    = in_array($attendanceRaw, ['A', 'P']) ? $attendanceRaw : null;
                $malpractice   = strtoupper(trim($data['MALLPRACTICE'])) === 'NULL' ? null : trim($data['MALLPRACTICE']);
                $malpractice   = ($malpractice === '') ? null : $malpractice;
                $syCode        = is_numeric(trim($data['SYCode'])) ? (int) trim($data['SYCode']) : null;

                Course::firstOrCreate(['course_code' => $rowCourse]);

                // Update subject_name/type from enrollment even if subject was created by marks import first
                Subject::updateOrCreate(
                    ['subject_code' => $subjectCode],
                    [
                        'subject_name' => trim($data['SubjectName']),
                        'course_code'  => $rowCourse,
                        'subject_type' => $subjectType,
                    ]
                );

                Student::updateOrCreate(
                    ['roll_no' => $rollNo],
                    ['student_name' => $studentName, 'college_code' => $instituteCode, 'course_code' => $rowCourse]
                );

                // One enrollment row per student-subject — update if already exists
                StudentEnrollment::updateOrCreate(
                    ['course_code' => $rowCourse, 'roll_no' => $rollNo, 'subject_code' => $subjectCode],
                    [
                        'exam_type_code'       => trim($data['ExamTypeCode']),
                        'exam_ym_code'         => trim($data['ExamYMCode']),
                        'stud_regd_number'     => trim($data['StudRegdNumber']),
                        'study_institute_code' => $instituteCode,
                        'subject_name'         => trim($data['SubjectName']),
                        'subject_type'         => $subjectType,
                        'sy_code'              => $syCode,
                        'centre_code'          => $centreCode,
                        'town_code'            => $townCode,
                        'attendance'           => $attendance,
                        'malpractice'          => $malpractice,
                        'enrollment_no'        => $enrollmentNo,
                        'student_name'         => $studentName,
                        'mother_name'          => trim($data['MotherName']) ?: null,
                        'abc_id'               => $abcId,
                        'medium'               => trim($data['Medium']) ?: null,
                        'gender'               => trim($data['Gender']) ?: null,
                        'category'             => trim($data['Category']) ?: null,
                    ]
                );

                $inserted++;
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['error' => 'Enrollment import failed: ' . $e->getMessage()];
        }

        return ['type' => 'Enrollment', 'inserted' => $inserted, 'skipped' => $skipped];
    }
}
