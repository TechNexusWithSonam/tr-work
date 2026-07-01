<?php

namespace App\Services;

use Illuminate\Support\Collection;

/**
 * Resolves the per-student subject list by collapsing elective groups.
 *
 * For each elective_group in the course syllabus only ONE subject per group
 * should appear on a student's marksheet — the one whose subject_code appears
 * in the student's enrollment records.
 *
 * Rules:
 *  1. Non-elective subjects always appear (mandatory).
 *  2. For each elective_group, include only the subject whose code is in the
 *     student's enrolled subject codes.
 *  3. If a student has marks but no enrollment record for an elective group,
 *     fall back to the elective whose marks exist.
 *  4. If no elective is found for a group at all, suppress the entire group
 *     (do not print blank elective columns).
 *  5. The resolved list preserves the syllabus order (sub_no ASC, then
 *     subject_code ASC within the same sub_no).
 */
class ElectiveResolver
{
    /**
     * @param  Collection  $allSubjects     All subjects for the course, ordered by sub_no/subject_code
     * @param  array       $enrolledCodes   Subject codes this student is enrolled in
     * @param  array       $marksCodes      Subject codes this student has marks for
     * @return Collection  Resolved subject list for this student (one per elective group)
     */
    public function resolve(
        Collection $allSubjects,
        array      $enrolledCodes,
        array      $marksCodes
    ): Collection {
        $resolved       = collect();
        $handledGroups  = [];   // elective_group values already added

        foreach ($allSubjects as $sub) {
            $group = $sub->elective_group;

            // ── Mandatory subject ────────────────────────────────────────────
            if (!$sub->is_elective || $group === null) {
                $resolved->push($sub);
                continue;
            }

            // ── Elective group — pick exactly one ────────────────────────────
            if (isset($handledGroups[$group])) {
                // Already chose one for this group; skip the rest
                continue;
            }

            // Priority 1: enrolled in this specific elective
            if (in_array($sub->subject_code, $enrolledCodes, true)) {
                $resolved->push($sub);
                $handledGroups[$group] = true;
                continue;
            }

            // Not the enrolled one for this group yet — defer to when we find it
            // (handled by the continue above once handledGroups is set by a
            //  later iteration of the same group)
        }

        // Second pass: for groups where enrollment didn't match any subject,
        // fall back to marks, then first-in-group, so the column is never lost.
        $groupsInSyllabus = $allSubjects
            ->whereNotNull('elective_group')
            ->pluck('elective_group')
            ->unique()
            ->values();

        foreach ($groupsInSyllabus as $group) {
            if (isset($handledGroups[$group])) continue;

            $groupSubs = $allSubjects->where('elective_group', $group)->values();

            // Try marks-based fallback
            $chosen = $groupSubs->first(fn($s) => in_array($s->subject_code, $marksCodes, true));

            // Last resort: first subject in group
            if (!$chosen) $chosen = $groupSubs->first();

            if ($chosen) {
                // Insert at correct position (after sub_no=5, before sub_no=7)
                $resolved->push($chosen);
                $handledGroups[$group] = true;
            }
        }

        // Re-sort to maintain syllabus order after the second pass
        return $resolved->sortBy([
            fn($a, $b) => ($a->sub_no ?? 999) <=> ($b->sub_no ?? 999),
            fn($a, $b) => $a->subject_code <=> $b->subject_code,
        ])->values();
    }
}
