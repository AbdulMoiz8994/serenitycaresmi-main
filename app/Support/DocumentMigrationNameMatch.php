<?php

namespace App\Support;

/**
 * Fuzzy person↔Drive name matching for messy Smartsheet / Drive naming.
 *
 * Handles: hyphens (Al-Merhat ≈ Almherat), name order (Ahmad Sabah),
 * initial+last (S Ahmad), double letters (Abbas ≈ Abbass), commas/underscores.
 */
class DocumentMigrationNameMatch
{
    /**
     * Fold then strip everything except a-z0-9 (Al-Merhat → almerhat).
     */
    public static function compact(?string $value): string
    {
        $folded = DocumentMigrationNormalizer::fold((string) $value);

        return preg_replace('/[^a-z0-9]+/', '', $folded) ?? '';
    }

    /**
     * @return list<string>
     */
    public static function tokens(?string $value): array
    {
        $folded = DocumentMigrationNormalizer::fold((string) $value);
        if ($folded === '') {
            return [];
        }

        return array_values(array_filter(explode(' ', $folded), fn ($t) => $t !== ''));
    }

    /**
     * True when haystack (folder or filename) is a strong match for this person.
     */
    public static function haystackMatchesPerson(string $haystack, ?string $first, ?string $last, ?string $normalizedName = null): bool
    {
        return self::score($haystack, $first, $last, $normalizedName) >= 70;
    }

    /**
     * 0–100 confidence that haystack refers to this person.
     */
    public static function score(string $haystack, ?string $first, ?string $last, ?string $normalizedName = null): int
    {
        $hayFold = DocumentMigrationNormalizer::fold($haystack);
        $hayCompact = self::compact($haystack);
        if ($hayFold === '' && $hayCompact === '') {
            return 0;
        }

        $first = DocumentMigrationNormalizer::fold((string) $first);
        $last = DocumentMigrationNormalizer::fold((string) $last);
        $full = $normalizedName !== null && trim($normalizedName) !== ''
            ? DocumentMigrationNormalizer::fold($normalizedName)
            : trim($first.' '.$last);
        $fullCompact = self::compact($full);

        if ($full !== '' && ($hayFold === $full || str_contains($hayFold, $full))) {
            return 100;
        }
        if ($fullCompact !== '' && strlen($fullCompact) >= 5 && str_contains($hayCompact, $fullCompact)) {
            return 95;
        }

        // Compact full-name near-match: Saliha+Almherat vs Saliha+Al-Merhat → salihaalmerhat ≈ salihaalmerhat
        if ($first !== '' && $last !== '') {
            $firstC = self::compact($first);
            $lastC = self::compact($last);
            if ($firstC !== '' && str_starts_with($hayCompact, $firstC)) {
                $hayRest = substr($hayCompact, strlen($firstC));
                // Trim common trailing doc tokens glued on (id, pdf, ssn…)
                $hayRest = preg_replace('/(id|ids|ssn|pdf|png|jpg|jpeg|heic|medicaid|mihealth).*$/', '', $hayRest) ?? $hayRest;
                if ($hayRest !== '' && self::near($hayRest, $lastC)) {
                    return 93;
                }
                if ($hayRest !== '' && self::near(self::stripLeadingAl($hayRest), self::stripLeadingAl($lastC))) {
                    return 93;
                }
            }
        }

        // Reversed "last first" / "LAST, FIRST"
        if ($first !== '' && $last !== '') {
            $rev = $last.' '.$first;
            $revCompact = self::compact($rev);
            if ($hayFold === $rev || str_contains($hayFold, $rev) || str_contains($hayCompact, $revCompact)) {
                return 92;
            }
        }

        // Initial + last: "s ahmad", "s. ahmad"
        if ($first !== '' && $last !== '') {
            $initial = mb_substr($first, 0, 1);
            $initLast = $initial.' '.$last;
            $initCompact = self::compact($initLast);
            if (preg_match('/(?:^|[^a-z0-9])'.preg_quote($initial, '/').'\s+'.preg_quote($last, '/').'(?:[^a-z0-9]|$)/', $hayFold)
                || ($initCompact !== '' && str_contains($hayCompact, $initCompact))) {
                return 78;
            }
        }

        // Both tokens present (order-independent), with fuzzy first/last tolerance
        // (Batol≈Batoul, Al-Zirgan≈Alzigran / Alzirghan).
        if ($first !== '' && $last !== '') {
            $hayTokens = self::tokens($hayFold);
            $firstHit = self::tokenPresent($first, $hayTokens, $hayCompact)
                || self::fuzzyFirstInHaystack($first, $hayTokens);
            $lastHit = self::tokenPresent($last, $hayTokens, $hayCompact)
                || self::fuzzyLastInHaystack($last, $hayTokens, $hayCompact)
                || self::arabicAlLastMatches($last, $hayTokens);
            if ($firstHit && $lastHit) {
                return 88;
            }
        }

        // Last name alone is too weak for matching (many shared surnames).
        return 0;
    }

    /**
     * Generic identity filenames that belong to whoever owns the folder
     * (ID.PNG, SSN.HEIC, mihealth, Adobe Scan…).
     */
    public static function isGenericIdentityFilename(string $filename): bool
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $fold = DocumentMigrationNormalizer::fold($base);
        $compact = self::compact($base);

        if ($fold === '' && $compact === '') {
            return false;
        }

        if (in_array($compact, ['id', 'ids', 'ssn', 'ss', 'medicaid', 'medcaid', 'mihealth', 'medicare', 'license', 'licence', 'dl'], true)) {
            return true;
        }

        // "Medicaid Medicare .pdf", "ID & Medicaid", bare dual-card labels with no person name.
        if (preg_match('/^(medicaid|medcaid|mediaciad|medicare|mihealth)(\s+(medicaid|medcaid|medicare|mihealth|card|id|&|and))*$/', $fold)) {
            return true;
        }

        if (preg_match('/^(adobe\s+scan|scan|img|image|photo|picture|screenshot)/', $fold)) {
            return true;
        }

        if (preg_match('/\b(mihealth|medicaid\s*card|health\s*card|state\s*id|driver)/', $fold)) {
            return true;
        }

        // Caregiver subfolder generics: "Caregiver ID & Social.pdf"
        if (preg_match('/^caregiver\s+(id|ids|ssn|social|insurance|medicaid)/', $fold)) {
            return true;
        }

        return false;
    }

    /**
     * @param  list<string>  $hayTokens
     */
    protected static function tokenPresent(string $needle, array $hayTokens, string $hayCompact): bool
    {
        if ($needle === '') {
            return false;
        }
        $needleC = self::compact($needle);
        foreach ($hayTokens as $tok) {
            if ($tok === $needle || self::compact($tok) === $needleC) {
                return true;
            }
        }

        // Compact substring only for longer needles. Short names like "amal" falsely
        // match inside glued other names ("mariamalmkhelfi" contains "amal").
        if (strlen($needleC) < 5) {
            return false;
        }

        return str_contains($hayCompact, $needleC);
    }

    /**
     * Batol ≈ Batoul (1 edit on first name).
     *
     * @param  list<string>  $hayTokens
     */
    protected static function fuzzyFirstInHaystack(string $first, array $hayTokens): bool
    {
        $firstC = self::compact($first);
        if ($firstC === '' || strlen($firstC) < 4) {
            return false;
        }

        foreach ($hayTokens as $tok) {
            $tokC = self::compact($tok);
            if ($tokC === '' || strlen($tokC) < 4) {
                continue;
            }
            if ($tokC === $firstC || levenshtein($firstC, $tokC) <= 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Abbas ≈ Abbass, Merhat ≈ Mherat, Alzirgan ≈ Alzigran (small edits on last name).
     *
     * @param  list<string>  $hayTokens
     */
    protected static function fuzzyLastInHaystack(string $last, array $hayTokens, string $hayCompact): bool
    {
        $lastC = self::compact($last);
        if ($lastC === '' || strlen($lastC) < 4) {
            return false;
        }
        $lastCore = self::stripLeadingAl($lastC);

        foreach ($hayTokens as $tok) {
            $tokC = self::compact($tok);
            if ($tokC === '' || strlen($tokC) < 4) {
                continue;
            }
            if ($tokC === $lastC) {
                return true;
            }
            // Abbas/Abbass needs 1 edit. Cap at 1 for shorter names so Khalil ≉ Khalida.
            $max = strlen($lastC) >= 8 ? 2 : 1;
            if (levenshtein($lastC, $tokC) <= $max) {
                return true;
            }
            // Compare cores without leading "al" (Al-Zirgan ↔ Alzigran ↔ Alzirghan).
            $tokCore = self::stripLeadingAl($tokC);
            if ($lastCore !== '' && $tokCore !== '' && strlen($lastCore) >= 4
                && levenshtein($lastCore, $tokCore) <= (strlen($lastCore) >= 8 ? 2 : 1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Al-Merhat (tokens al + merhat) ≈ Almherat / Almerhat.
     *
     * @param  list<string>  $hayTokens
     */
    protected static function arabicAlLastMatches(string $last, array $hayTokens): bool
    {
        $lastC = self::compact($last);
        if ($lastC === '' || strlen($lastC) < 5) {
            return false;
        }
        $lastCore = self::stripLeadingAl($lastC);

        for ($i = 0; $i < count($hayTokens); $i++) {
            $tokC = self::compact($hayTokens[$i]);
            if ($tokC === 'al' && isset($hayTokens[$i + 1])) {
                $next = self::compact($hayTokens[$i + 1]);
                $combined = 'al'.$next;
                if ($combined === $lastC || self::near($combined, $lastC) || self::near($next, $lastCore)) {
                    return true;
                }
            }
            if ($tokC !== '' && (self::near(self::stripLeadingAl($tokC), $lastCore) || self::near($tokC, $lastC))) {
                return true;
            }
        }

        return false;
    }

    protected static function stripLeadingAl(string $compact): string
    {
        if (str_starts_with($compact, 'al') && strlen($compact) > 4) {
            return substr($compact, 2);
        }

        return $compact;
    }

    protected static function near(string $a, string $b): bool
    {
        if ($a === '' || $b === '' || abs(strlen($a) - strlen($b)) > 2) {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        $max = max(strlen($a), strlen($b)) >= 5 ? 2 : 1;

        return levenshtein($a, $b) <= $max;
    }
}
