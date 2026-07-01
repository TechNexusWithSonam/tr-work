<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Corrects the subject master for course 1281 (BSW Semester I) to match
 * the university syllabus exactly:
 *
 *  01  ISW  – INTRODUCTION TO SOCIAL WORK PROFESSION   (sub_no 1)
 *  02  W/I  – WORKING WITH INDIVIDUAL                  (sub_no 2)
 *  03  SSW  – SCHOOL SOCIAL WORK                       (sub_no 3)
 *  04  PSW  – PSYCHOLOGY FOR SOCIAL WORK               (sub_no 4)
 *  05  WSE  – WRITING SKILL ENGLISH                    (sub_no 5)
 *  06  MAR  – MARATHI (Elective Group-I)               (sub_no 6)
 *  06  HIN  – HINDI   (Elective Group-I)               (sub_no 6)
 *  06  S&E  – SUPPLEMENTARY ENGLISH (Elective Group-I) (sub_no 6)
 *  07  CEP  – COMMUNITY ENGAGEMENT PROGRAM             (sub_no 7)
 *  08  SWP  – SOCIAL WORK PRACTICUM                    (sub_no 8)
 *
 * ALL subjects for course 1281 whose codes are NOT in this list are deleted,
 * including any extra subjects imported from marks/enrollment CSVs
 * (e.g. E-WS, M-LK, H-LK, SE, ITSW, M) that do not belong to this syllabus.
 * Each syllabus subject is then upserted with the correct name, abbreviation,
 * sub_no, type, marks, and elective_group.
 */
return new class extends Migration
{
    // Syllabus definition for course 1281
    // [subject_code, sub_no, abbreviation, subject_name, subject_type, credit, max_tu, max_ti, min_marks, is_elective, elective_group]
    private const SYLLABUS = [
        [11508, 1, 'ISW', 'INTRODUCTION TO SOCIAL WORK PROFESSION', 'TH', 2, 40, 10, 20, false, null],
        [11502, 2, 'W/I', 'WORKING WITH INDIVIDUAL',                'TH', 2, 40, 10, 20, false, null],
        [11503, 3, 'SSW', 'SCHOOL SOCIAL WORK',                     'TH', 2, 40, 10, 20, false, null],
        [11504, 4, 'PSW', 'PSYCHOLOGY FOR SOCIAL WORK',             'TH', 2, 40, 10, 20, false, null],
        [11511, 5, 'WSE', 'WRITING SKILL ENGLISH',                  'TH', 2, 40, 10, 20, false, null],
        [11512, 6, 'MAR', 'MARATHI',                                'TH', 2, 40, 10, 20, true,  'G1'],
        [11505, 6, 'HIN', 'HINDI',                                  'TH', 2, 40, 10, 20, true,  'G1'],
        [11506, 6, 'S&E', 'SUPPLEMENTARY ENGLISH',                  'TH', 2, 40, 10, 20, true,  'G1'],
        [11507, 7, 'CEP', 'COMMUNITY ENGAGEMENT PROGRAM',           'TH', 2, 40, 10, 20, false, null],
        [11509, 8, 'SWP', 'SOCIAL WORK PRACTICUM',                  'PR', 2, 40, 10, 20, false, null],
    ];

    public function up(): void
    {
        // 1. Remove ANY subject for course 1281 that is not in the university syllabus.
        //    This covers both the original stale codes and any extra subjects that may
        //    have been imported via marks/enrollment CSVs (e.g. E-WS, M-LK, H-LK, SE,
        //    ITSW, M) whose codes do not appear in SYLLABUS.
        $syllabusCodes = array_column(self::SYLLABUS, 0);
        DB::table('subjects')
            ->where('course_code', 1281)
            ->whereNotIn('subject_code', $syllabusCodes)
            ->delete();

        // 2. Upsert each syllabus subject
        foreach (self::SYLLABUS as [$code, $subNo, $abbr, $name, $type, $credit, $maxTu, $maxTi, $minMarks, $isElective, $group]) {
            $exists = DB::table('subjects')->where('subject_code', $code)->first();

            if ($exists) {
                DB::table('subjects')->where('subject_code', $code)->update([
                    'course_code'    => 1281,
                    'subject_name'   => $name,
                    'sub_no'         => $subNo,
                    'abbreviation'   => $abbr,
                    'subject_type'   => $type,
                    'credit'         => $credit,
                    'max_tu'         => $maxTu,
                    'max_ti'         => $maxTi,
                    'max_pu'         => null,
                    'max_pi'         => null,
                    'min_marks'      => $minMarks,
                    'is_elective'    => $isElective,
                    'elective_group' => $group,
                    'updated_at'     => now(),
                ]);
            } else {
                DB::table('subjects')->insert([
                    'subject_code'   => $code,
                    'course_code'    => 1281,
                    'subject_name'   => $name,
                    'sub_no'         => $subNo,
                    'abbreviation'   => $abbr,
                    'subject_type'   => $type,
                    'credit'         => $credit,
                    'max_tu'         => $maxTu,
                    'max_ti'         => $maxTi,
                    'max_pu'         => null,
                    'max_pi'         => null,
                    'min_marks'      => $minMarks,
                    'is_elective'    => $isElective,
                    'elective_group' => $group,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Remove the seeded syllabus subjects
        $seedCodes = array_column(self::SYLLABUS, 0);
        DB::table('subjects')
            ->where('course_code', 1281)
            ->whereIn('subject_code', $seedCodes)
            ->delete();
    }
};
