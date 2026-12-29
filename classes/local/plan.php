<?php
namespace enrol_csvstudents\local;
defined('MOODLE_INTERNAL') || die();

/** Compute the complete preview before writing anything. In-memory inputs allow isolated tests. */
final class plan {
    private static function rows(array $numbers): string {
        sort($numbers, SORT_NUMERIC);
        return implode(', ', array_unique($numbers));
    }

    public static function build(array $file, array $state): array {
        $issues = $file['issues'];
        $index = ['batch' => [], 'div' => []];
        $labels = ['batch' => 'Batch', 'div' => 'Division'];
        foreach ($labels as $kind => $label) {
            foreach ($state[$kind] as $id => $name) {
                $index[$kind][csv::key($name)][] = (int)$id;
            }
        }
        // Negative identifiers are local to this preview; existing database IDs are positive.
        $newnames = ['batch' => [], 'div' => []];
        $create = ['batch' => [], 'div' => []];
        $groups = [];
        foreach ($file['rows'] as $row) {
            $groups[csv::key($row['number'])][] = $row;
        }
        $items = [];
        $counts = ['enrol' => 0, 'batches' => 0, 'divisions' => 0, 'unchanged' => 0, 'overlap' => 0];
        foreach ($groups as $key => $group) {
            $number = $group[0]['number'];
            $lines = self::rows(array_column($group, 'row'));
            $person = $state['people'][$key] ?? null;
            $requested = ['batch' => [], 'div' => []];
            $distinct = [];
            $namedrows = [];
            $start = count($issues);
            foreach ($group as $row) {
                foreach ($labels as $kind => $label) {
                    $value = $row[$kind];
                    if ($value === '') { continue; }
                    // Use the displayed name, including the legacy ampersand correction.
                    $value = trim(str_replace('&emp;', '&', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                    $lookup = csv::key($value);
                    $namedrows[] = $row['row'];
                    if ($kind === 'div') {
                        $distinct[$lookup]['name'] = $value;
                        $distinct[$lookup]['rows'][] = $row['row'];
                    }
                    if ($state['grouperror'] !== '') { continue; }
                    $ids = $index[$kind][$lookup] ?? [];
                    if (count($ids) > 1) {
                        $issues[] = [$row['row'], $number, "{$label} “{$value}” matches more than one name in this course. Check Div / Batch."];
                    } else if ($ids) {
                        $requested[$kind][$ids[0]] = $state[$kind][$ids[0]];
                    } else {
                        // Creation follows the same name length limit as Div / Batch.
                        // Refuse values which would be changed again by the display-name decoder.
                        if ($value === '' || \core_text::strlen($value) > 254 || preg_match('/[<>\x00-\x1F\x7F]/u', $value)
                                || str_replace('&emp;', '&', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== $value) {
                            $issues[] = [$row['row'], $number, "{$label} name is invalid. Use plain text of 1–254 characters."];
                            continue;
                        }
                        if (!isset($newnames[$kind][$lookup])) {
                            $tempid = -(count($newnames[$kind]) + 1);
                            $newnames[$kind][$lookup] = ['id' => $tempid, 'name' => $value];
                        }
                        $new = $newnames[$kind][$lookup];
                        $requested[$kind][$new['id']] = $new['name'];
                    }
                }
            }
            if ($namedrows && $state['grouperror'] !== '') {
                $issues[] = [self::rows($namedrows), $number, $state['grouperror']];
            }
            if (count($distinct) > 1) {
                $parts = [];
                $affected = [];
                foreach ($distinct as $d) {
                    $parts[] = '“'.$d['name'].'” ('.self::rows($d['rows']).')';
                    $affected = array_merge($affected, $d['rows']);
                }
                $issues[] = [self::rows($affected), $number,
                    'Multiple divisions in this file — '.implode(', ', $parts).'. Keep only one division for this student.'];
            }
            if (!$person || !empty($person['error'])) {
                $issues[] = [$lines, $number, $person['error'] ?? 'No matching local student account. Check the LMS username.'];
                continue;
            }
            if (!$person['active'] && $state['enrolerror'] !== '') {
                $issues[] = [$lines, $number, $state['enrolerror']];
            }
            $currentdiv = $person['division'];
            if ($currentdiv && $state['grouperror'] === '') {
                foreach ($distinct as $dkey => $d) {
                    if ($dkey !== csv::key($currentdiv['name'])) {
                        $issues[] = [self::rows($d['rows']), $number, 'Already in “'.$currentdiv['name'].
                            '”. Cannot also assign “'.$d['name'].'”. Leave div blank or first remove the existing division in Div / Batch.'];
                    }
                }
            }
            if (count($issues) !== $start) { continue; }
            $add = array_diff_key($requested['batch'], $person['batches']);
            $div = $currentdiv ? [] : $requested['div'];
            foreach (['batch' => $add, 'div' => $div] as $kind => $memberships) {
                foreach ($memberships as $gid => $name) {
                    if ($gid < 0) {
                        $create[$kind][$gid] = $name;
                    }
                }
            }
            $overlap = (bool)$add && count($person['batches'] + $add) > 1;
            $items[] = [
                'rows' => $lines, 'number' => $number, 'name' => $person['name'], 'uid' => $person['id'],
                'enrol' => !$person['active'], 'add' => $add, 'div' => $div, 'overlap' => $overlap,
                'currentbatches' => $person['batches'], 'currentdiv' => $currentdiv,
            ];
            $counts['enrol'] += (int)!$person['active'];
            $counts['batches'] += count($add);
            $counts['divisions'] += count($div);
            $counts['unchanged'] += (int)($person['active'] && !$add && !$div);
            $counts['overlap'] += (int)$overlap;
        }
        usort($issues, static function($a, $b) { return (int)$a[0] <=> (int)$b[0]; });
        // Any error blocks the entire import, including creation of new definitions.
        if ($issues) { $create = ['batch' => [], 'div' => []]; }
        $counts['newbatches'] = count($create['batch']);
        $counts['newdivisions'] = count($create['div']);
        return ['issues' => $issues, 'items' => $items, 'counts' => $counts, 'create' => $create,
            'instanceid' => $state['instanceid'], 'roleid' => $state['roleid'], 'period' => $state['period']];
    }
}
