<?php

namespace App\ResultPolicies;

interface ResultPolicy
{
    /**
     * Returns the grade cell display string for a subject.
     *
     * Canonical format: SYMBOL|GP|GPV
     * Examples: "P*|4|8", "XMF|8|16", "AB|0|0", "F|0|0", "PXM|8|16", "XMT|0|0"
     *
     * Display order within the grade cell is always: Grade → GP → GPV.
     *
     * @param  array $calc         Full result array from SubjectResultCalculator
     * @param  bool  $overallPass  True when student passed every mandatory subject
     * @return string
     */
    public function subjectGradeDisplay(array $calc, bool $overallPass): string;

    /**
     * Returns the exemption line text.
     *
     * @param  array $failNos  1-based subject numbers that failed (mandatory)
     * @param  array $passNos  1-based subject numbers that passed
     * @return string
     */
    public function exemptionText(array $failNos, array $passNos): string;

    /**
     * Returns the list of subject numbers that should appear in the exemption list.
     * Used for validation: empty = NIL.
     */
    public function exemptionNos(array $failNos, array $passNos): array;
}
