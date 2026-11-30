<?php

namespace App\Services\DocumentMigration;

use App\Support\DocumentMigrationNameMatch;
use App\Support\DocumentMigrationNormalizer;

class DocumentMigrationFolderMatcher
{
    /**
     * @param  array<string, mixed>  $person
     * @param  list<array{relative: string, name: string, normalized: string, absolute: string}>  $folders
     * @return array{relative: ?string, confidence: string, reason: ?string}
     */
    public function match(array $person, array $folders): array
    {
        if ($folders === []) {
            return ['relative' => null, 'confidence' => 'not_found', 'reason' => 'no Drive folders found'];
        }

        $first = trim((string) ($person['first_name'] ?? ''));
        $last = trim((string) ($person['last_name'] ?? ''));
        $name = trim((string) ($person['normalized_name'] ?? ''));
        if ($name === '') {
            $name = DocumentMigrationNormalizer::name($first, $last);
        }
        $ids = array_values(array_filter([
            $person['excel_key'] ?? null,
            $person['medicaid_id'] ?? null,
            $person['medicare_id'] ?? null,
            $person['champs_provider_id'] ?? null,
        ]));

        $exact = [];
        foreach ($folders as $folder) {
            $norm = $folder['normalized'];
            $raw = DocumentMigrationNormalizer::fold($folder['name'].' '.$folder['relative']);

            foreach ($ids as $id) {
                $idNorm = DocumentMigrationNormalizer::fold((string) $id);
                if ($idNorm !== '' && (str_contains($raw, $idNorm) || str_contains($norm, $idNorm))) {
                    $exact[] = $folder;
                    continue 2;
                }
            }

            if ($name !== '' && $norm === $name) {
                $exact[] = $folder;
            }
        }

        $exact = $this->uniqueByRelative($exact);
        if (count($exact) === 1) {
            return ['relative' => $exact[0]['relative'], 'confidence' => 'exact', 'reason' => null];
        }
        if (count($exact) > 1) {
            $byName = array_values(array_filter($exact, fn ($f) => ($f['normalized'] ?? '') === $name));
            if (count($byName) === 1) {
                return ['relative' => $byName[0]['relative'], 'confidence' => 'exact', 'reason' => null];
            }

            return ['relative' => null, 'confidence' => 'ambiguous', 'reason' => 'multiple exact folder matches'];
        }

        if ($name === '' && $first === '' && $last === '') {
            return ['relative' => null, 'confidence' => 'not_found', 'reason' => 'missing person name for folder match'];
        }

        // Fuzzy: hyphen variants, reversed order, Abbas/Abbass, initial+last.
        $fuzzy = [];
        foreach ($folders as $folder) {
            $hay = $folder['name'].' '.$folder['relative'].' '.($folder['normalized'] ?? '');
            $score = DocumentMigrationNameMatch::score($hay, $first, $last, $name);
            if ($score >= 70) {
                $fuzzy[] = ['folder' => $folder, 'score' => $score];
            }
        }

        usort($fuzzy, fn ($a, $b) => $b['score'] <=> $a['score']);
        $fuzzyFolders = $this->uniqueByRelative(array_map(fn ($row) => $row['folder'], $fuzzy));

        if (count($fuzzyFolders) === 1) {
            $confidence = ($fuzzy[0]['score'] ?? 0) >= 90 ? 'exact' : 'high';

            return ['relative' => $fuzzyFolders[0]['relative'], 'confidence' => $confidence, 'reason' => null];
        }
        if (count($fuzzyFolders) > 1) {
            // Prefer the single highest unique score if it clearly wins.
            $top = $fuzzy[0]['score'] ?? 0;
            $second = $fuzzy[1]['score'] ?? 0;
            if ($top >= 88 && ($top - $second) >= 10) {
                return [
                    'relative' => $fuzzy[0]['folder']['relative'],
                    'confidence' => 'high',
                    'reason' => null,
                ];
            }

            return ['relative' => null, 'confidence' => 'ambiguous', 'reason' => 'multiple fuzzy folder name matches'];
        }

        return ['relative' => null, 'confidence' => 'not_found', 'reason' => 'no Drive folder matched'];
    }

    /**
     * @param  list<array{relative: string}>  $folders
     * @return list<array{relative: string}>
     */
    protected function uniqueByRelative(array $folders): array
    {
        $seen = [];
        $out = [];
        foreach ($folders as $folder) {
            $key = $folder['relative'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $folder;
        }

        return $out;
    }
}
