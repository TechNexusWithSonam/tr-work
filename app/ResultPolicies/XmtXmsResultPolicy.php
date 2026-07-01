<?php

namespace App\ResultPolicies;

/**
 * XMT / XMS (Component-Level Exemption) result policy.
 *
 * SYMBOL MEANINGS
 * ---------------
 * XMF — Full Exemption: student passed this subject; carries all marks
 * XMT — Theory/University exemption: TU/PU marks carried; only need to re-sit internal
 * XMS — Sessional/Internal exemption: TI/PI marks carried; only need to re-sit external
 * PXM — Previous Exemption: carry-forward from prior attempt
 * *   — Grace Applied
 *
 * RULES
 * -----
 * When student passes every subject (overallPass = true):
 *   → Show actual grade. Grace suffix "*" applied.
 *   → Exemption: NIL
 *
 * When student fails at least one subject:
 *   PXM subject        → PXM|GP|GPV
 *   Absent subject     → AB|0|0
 *   Passed subject     → XMF|GP|GPV  (or XMF*|GP|GPV if grace)
 *   Failed subject:
 *     Only TI/PI failed component minimum → XMT|0|0  (TU/PU mark is carried)
 *     Only TU/PU failed component minimum → XMS|0|0  (TI/PI mark is carried)
 *     Both components failed / total-only fail → F|0|0
 *
 * V19 enforced: XMT/XMS only shown for eligible single-component failures.
 * V18 enforced: XMF only shown when overall FAIL.
 * V17 enforced: failed subjects never appear in exemption list (they hold F/XMT/XMS).
 */
class XmtXmsResultPolicy implements ResultPolicy
{
    public function subjectGradeDisplay(array $calc, bool $overallPass): string
    {
        // PXM carry-forward: always show PXM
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

        // Student failed overall — determine per-subject display
        if (!($calc['fail'] ?? false)) {
            // Passed subject in a failed-overall result → Full Exemption
            $suffix = ($calc['graceApplied'] ?? false) ? '*' : '';
            return "XMF{$suffix}|{$calc['gp']}|{$calc['gpv']}";
        }

        // Failed subject — determine which component(s) failed their minimum
        $cf = $calc['componentFails'] ?? [];

        if (count($cf) === 1) {
            $failed = $cf[0]; // 'TU' | 'TI' | 'PU' | 'PI'
            if ($failed === 'TI' || $failed === 'PI') {
                // Internal failed → XMT (carry TU/PU mark forward)
                return 'XMT|0|0';
            }
            if ($failed === 'TU' || $failed === 'PU') {
                // External failed → XMS (carry TI/PI mark forward)
                return 'XMS|0|0';
            }
        }

        // Both components failed / total-only fail / no component mins configured
        return 'F|0|0';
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
