<?php

/**
 * University result policy configuration.
 *
 * All university-specific rules are configurable here.
 * Individual course or subject overrides stored in the DB take precedence.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | CBCS Grade Scale
    |--------------------------------------------------------------------------
    | Format: [min_percentage, max_percentage, grade_letter, grade_point]
    | Must be ordered highest-to-lowest and cover 0-100 without gaps.
    |--------------------------------------------------------------------------
    */
    'grades' => [
        [90, 100, 'O',  10],
        [80,  89, 'A+',  9],
        [70,  79, 'A',   8],
        [60,  69, 'B+',  7],
        [55,  59, 'B',   6],
        [50,  54, 'C',   5],
        [40,  49, 'P',   4],
        [ 0,  39, 'F',   0],
    ],

    /*
    |--------------------------------------------------------------------------
    | Grade Point Mapping
    |--------------------------------------------------------------------------
    | Must mirror the grade_point column in the grades table above.
    |--------------------------------------------------------------------------
    */
    'grade_points' => [
        'O'  => 10,
        'A+' =>  9,
        'A'  =>  8,
        'B+' =>  7,
        'B'  =>  6,
        'C'  =>  5,
        'P'  =>  4,
        'F'  =>  0,
        'AB' =>  0,
    ],

    /*
    |--------------------------------------------------------------------------
    | Grace Marks (Default)
    |--------------------------------------------------------------------------
    | Max grace marks per subject. Set 0 to disable globally.
    | Override per-subject via `grace_marks` column in subjects table.
    | Grace applies only when: no component minimum violated AND deficit ≤ limit.
    |--------------------------------------------------------------------------
    */
    'grace_marks_default' => 0,

    /*
    |--------------------------------------------------------------------------
    | Result Symbols
    |--------------------------------------------------------------------------
    | All symbols used in the marksheet. Keep these configurable.
    | symbol => description (used in legend/footer)
    |--------------------------------------------------------------------------
    */
    'symbols' => [
        '#'   => 'FAIL',
        '*'   => 'GRACE APPLIED',
        'AB'  => 'ABSENT',
        'XMF' => 'FULL EXEMPTION',
        'XMT' => 'EXEMPTED IN UNIV. ASSESSMENT (THEORY/EXTERNAL)',
        'XMS' => 'EXEMPTED IN COLLEGE ASSESSMENT (SESSIONAL/INTERNAL)',
        'PXM' => 'PREVIOUS EXEMPTION',
    ],

    /*
    |--------------------------------------------------------------------------
    | Display Order for Subject Columns
    |--------------------------------------------------------------------------
    | Defines the canonical display order for every subject in the marksheet.
    | 1 = External Marks (TU or PU)
    | 2 = Internal Marks (TI or PI)
    | 3 = Subject Total
    | 4 = Grade
    | 5 = Grade Point (GP)
    | 6 = Grade Point Value (GPV = Credit × GP)
    |--------------------------------------------------------------------------
    */
    'display_order' => ['external', 'internal', 'total', 'grade', 'gp', 'gpv'],

    /*
    |--------------------------------------------------------------------------
    | SGPA Rounding
    |--------------------------------------------------------------------------
    | Number of decimal places for SGPA display.
    |--------------------------------------------------------------------------
    */
    'sgpa_decimal_places' => 2,

    /*
    |--------------------------------------------------------------------------
    | Exemption Rules
    |--------------------------------------------------------------------------
    | Controls when exemption labels are generated.
    |   xmf_requires_overall_fail : XMF is only shown for passed subjects when
    |                                the student fails overall.
    |   nil_when_all_pass          : Show "NIL" when student passes all subjects.
    |   failed_subjects_in_list    : Include failed sub numbers in exemption line
    |                                (Default policy).
    |--------------------------------------------------------------------------
    */
    'exemption' => [
        'xmf_requires_overall_fail'  => true,
        'nil_when_all_pass'          => true,
        'failed_subjects_in_list'    => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Elective Subject Rules
    |--------------------------------------------------------------------------
    | Elective subjects do not count toward FAIL determination but their GPV
    | is still included in the total GPV and SGPA calculation.
    |--------------------------------------------------------------------------
    */
    'elective' => [
        'counts_toward_fail'  => false,
        'counts_toward_sgpa'  => true,
        'counts_toward_credits' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | PXM (Previous Exemption) Rules
    |--------------------------------------------------------------------------
    | A subject marked pxm_eligible = true in the subjects table will show
    | PXM in the grade cell when the student has a carry-forward pass from a
    | prior attempt. PXM subjects are treated as passed for credit purposes.
    |--------------------------------------------------------------------------
    */
    'pxm' => [
        'carry_forward_gp'  => true,   // Use stored GP value for SGPA
        'carry_forward_gpv' => true,   // Use stored GPV value for total
    ],

    /*
    |--------------------------------------------------------------------------
    | Pass-by-Grace Result Label
    |--------------------------------------------------------------------------
    | When a student passes every subject but some via grace marks, the result
    | label can optionally be distinguished. Set to null to use 'PASS'.
    |--------------------------------------------------------------------------
    */
    'pass_by_grace_label' => null,  // null = 'PASS'; set to 'PASS BY GRACE' to distinguish
];
