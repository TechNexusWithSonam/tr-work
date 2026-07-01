<?php

namespace App\ResultPolicies;

/**
 * XMF (Full Exemption) result policy.
 *
 * RULES
 * -----
 * When student passes every subject (overallPass = true):
 *   → Show actual grade. Grace suffix "*" applied where applicable.
 *   → Exemption: NIL
 *
 * When student fails at least one subject:
 *   Passed subject     → XMF|GP|GPV  (exempt from re-sitting)
 *   Absent subject     → AB|0|0
 *   Failed subject     → F|0|0
 *   PXM subject        → PXM|GP|GPV  (always, regardless of overall result)
 *   Grace subject      → XMF*|GP|GPV (if passed via grace in a failed-overall result)
 *
 * Exemption line lists the passed subject numbers (they hold XMF).
 *
 * V17/V18 enforced: failed subjects never appear in exemption list,
 * XMF only shown when overall is FAIL.
 */
class XmfResultPolicy implements ResultPolicy
{
    public function subjectGradeDisplay(array $calc, bool $overallPass): string
    {
        // PXM always shows PXM (carry-forward from previous attempt)
        if ($calc['isPxm'] ?? false) {
            return "PXM|{$calc['gp']}|{$calc['gpv']}";
        }

        // Absent
        if ($calc['anyAbsent'] ?? false) {
            return 'AB|0|0';
        }

        // Student passed all subjects: show actual grade
        if ($overallPass) {
            $suffix = ($calc['graceApplied'] ?? false) ? '*' : '';
            return "{$calc['grade']}{$suffix}|{$calc['gp']}|{$calc['gpv']}";
        }

        // Student failed overall
        if ($calc['fail'] ?? false) {
            return "F|0|0";
        }

        // Passed subject in a failed-overall result → XMF
        // Grace suffix kept so the record is accurate
        $suffix = ($calc['graceApplied'] ?? false) ? '*' : '';
        return "XMF{$suffix}|{$calc['gp']}|{$calc['gpv']}";
    }

    public function exemptionText(array $failNos, array $passNos): string
    {
        $nos = $this->exemptionNos($failNos, $passNos);
        return empty($nos)
            ? 'EXEMPTION : NIL'
            : 'EXEMPTION : ' . implode(', ', $nos);
    }

    public function exemptionNos(array $failNos, array $passNos): array
    {
        if (empty($failNos)) return []; // all passed → NIL
        return $passNos;               // list subjects that hold XMF
    }
}
