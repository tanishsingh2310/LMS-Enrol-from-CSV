<?php
namespace enrol_csvstudents\local;
defined('MOODLE_INTERNAL') || die();

/** A record occupies one physical line. Bad quoting never shifts subsequent row numbers. */
final class csv {
    const MAXBYTES = 524288;
    const MAXROWS = 1000;
    const MAXLINE = 4096;

    public static function key(string $value): string {
        // Prefix numeric usernames so PHP never converts them into integer array keys.
        return 'k' . \core_text::strtolower(trim($value));
    }

    /** Read a single comma-separated row, with doubled quotes inside quoted fields. */
    private static function fields(string $line): ?array {
        $fields = [];
        $n = strlen($line);
        $i = 0;
        do {
            $field = '';
            while ($i < $n && ($line[$i] === ' ' || $line[$i] === "\t")) { $i++; }
            if ($i < $n && $line[$i] === '"') {
                $i++;
                $closed = false;
                while ($i < $n) {
                    if ($line[$i] !== '"') {
                        $field .= $line[$i++];
                    } else if ($i + 1 < $n && $line[$i + 1] === '"') {
                        $field .= '"';
                        $i += 2;
                    } else {
                        $closed = true;
                        $i++;
                        break;
                    }
                }
                if (!$closed) { return null; }
                while ($i < $n && ($line[$i] === ' ' || $line[$i] === "\t")) { $i++; }
                if ($i < $n && $line[$i] !== ',') { return null; }
            } else {
                $start = $i;
                while ($i < $n && $line[$i] !== ',') {
                    if ($line[$i] === '"') { return null; }
                    $i++;
                }
                $field = substr($line, $start, $i - $start);
            }
            $fields[] = trim($field);
            if (count($fields) > 3 || $i >= $n) { break; }
            $i++;
        } while ($i <= $n);
        return $fields;
    }

    public static function parse(string $raw): array {
        $out = ['rows' => [], 'issues' => []];
        if (strlen($raw) > self::MAXBYTES || strpos($raw, "\0") !== false || !preg_match('//u', $raw)) {
            $out['issues'][] = ['File', '', 'Use a UTF-8 CSV of at most 512 KiB. Excel workbooks and UTF-16 are unsupported.'];
            return $out;
        }
        if (substr($raw, 0, 3) === "\xEF\xBB\xBF") { $raw = substr($raw, 3); }
        $raw = rtrim(str_replace(["\r\n", "\r"], "\n", $raw), "\n");
        if (substr_count($raw, "\n") > self::MAXROWS) {
            $out['issues'][] = ['File', '', 'Split this file into uploads of up to 1,000 data lines, each with the header.'];
            return $out;
        }
        $lines = explode("\n", $raw);
        $head = strlen($lines[0]) <= self::MAXLINE ? self::fields($lines[0]) : null;
        $head = $head ? array_map('strtolower', $head) : [];
        if (count($head) !== 3 || !in_array($head[0], ['enrollmentno.', 'enrollmentno', 'enrollment no.', 'enrollment no'], true)
                || $head[1] !== 'batch' || $head[2] !== 'div') {
            $out['issues'][] = ['1', '', 'Use the template header enrollmentno.,batch,div in this order, separated by commas.'];
            return $out;
        }
        foreach ($lines as $offset => $line) {
            if (!$offset || trim($line) === '') { continue; }
            $row = $offset + 1;
            $hint = trim(explode(',', $line, 2)[0], " \t\"");
            if (strlen($line) > self::MAXLINE || preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $line)) {
                $out['issues'][] = [$row, \core_text::substr($hint, 0, 100), 'Remove control characters or shorten the line to 4,096 bytes.'];
                continue;
            }
            $fields = self::fields($line);
            if ($fields === null || count($fields) > 3) {
                $out['issues'][] = [$row, \core_text::substr($hint, 0, 100), 'Check column count and quotation marks. Put names containing commas in double quotes.'];
                continue;
            }
            [$number, $batch, $div] = array_pad($fields, 3, '');
            if ($number === '' && $batch === '' && $div === '') { continue; }
            if ($number === '' || \core_text::strlen($number) > 100 || preg_match('/\s/u', $number)) {
                $out['issues'][] = [$row, \core_text::substr($number, 0, 100), 'Enter one LMS username without spaces in enrollmentno.'];
                continue;
            }
            $out['rows'][] = ['row' => $row, 'number' => \core_text::strtolower($number),
                'batch' => $batch, 'div' => $div];
        }
        if (!$out['rows'] && !$out['issues']) {
            $out['issues'][] = ['File', '', 'The template has no student rows. Fill it in and upload it again.'];
        }
        return $out;
    }
}
