<?php

namespace App\ResultPolicies;

/**
 * Default result policy.
 *
 * Grade cell shows GRADE|GP|GPV for every subject.
 * Grace mark is denoted by a "*" suffix on the grade letter (e.g. "P*|4|8").
 * Exemption line lists the failed subject numbers (or NIL when all pass).
 * PXM subjects show PXM|GP|GPV.
 */
class DefaultResultPolicy implements ResultPolicy
{
    public function subjectGradeDisplay(array $calc, bool $overallPass): string
    {
        // PXM carry-forward
        if ($calc['isPxm'] ?? false) {
            return "PXM|{$calc['gp']}|{$calc['gpv']}";
        }

        // Absent
        if ($calc['anyAbsent'] ?? false) {
            return 'AB|0|0';
        }

        // Failed
        if ($calc['fail'] ?? false) {
            return "F|0|0";
        }

        // Passed — grace suffix on grade letter only (not on special symbols)
        $suffix = ($calc['graceApplied'] ?? false) ? '*' : '';
        return "{$calc['grade']}{$suffix}|{$calc['gp']}|{$calc['gpv']}";
    }

    public function exemptionText(array $failNos, array $passNos): string
    {
        $nos = $this->exemptionNos($failNos, $passNos);
        return empty($nos)
            ? 'EXEMPTION : NIL. EXEMPTION'
            : 'EXEMPTION : ' . implode(', ', $nos);
    }

    public function exemptionNos(array $failNos, array $passNos): array
    {
        return $failNos; // Default: list failed subject numbers
    }
}
