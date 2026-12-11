<?php

/**
 * Builds subscriber CSV payloads without touching the filesystem.
 */
class sxSubscriberCsv
{
    /** UTF-8 byte order mark so Excel decodes Cyrillic correctly (#184). */
    public const BOM = "\xEF\xBB\xBF";

    public const ALLOWED_FIELDS = array(
        'id',
        'user_id',
        'email',
        'username',
        'fullname',
        'phone',
        'mobilephone',
    );

    public const PROFILE_FIELDS = array('fullname', 'phone', 'mobilephone');

    /**
     * @param string $optionCsv Comma-separated setting value
     * @return string[]
     */
    public static function resolveFields($optionCsv)
    {
        $requested = array_filter(array_map('trim', explode(',', (string) $optionCsv)));
        return array_values(array_intersect($requested, self::ALLOWED_FIELDS));
    }

    /**
     * @param string[] $fields
     * @return bool
     */
    public static function needsUserJoin(array $fields)
    {
        return in_array('username', $fields, true);
    }

    /**
     * @param string[] $fields
     * @return bool
     */
    public static function needsProfileJoin(array $fields)
    {
        return (bool) array_intersect($fields, self::PROFILE_FIELDS);
    }

    /**
     * @param string[] $fields
     * @param string $subscriberAlias
     * @return string[]
     */
    public static function selectColumns(array $fields, $subscriberAlias = 'sxSubscriber')
    {
        $columns = array();
        foreach ($fields as $field) {
            if (in_array($field, self::PROFILE_FIELDS, true)) {
                $columns[] = 'Profile.' . $field;
            } elseif ($field === 'username') {
                $columns[] = 'User.' . $field;
            } else {
                $columns[] = $subscriberAlias . '.' . $field;
            }
        }

        return $columns;
    }

    /**
     * Header row for the exported columns.
     *
     * @param string[] $fields
     * @return string
     */
    public static function encodeHeader(array $fields)
    {
        return self::encodeLine(array_values($fields));
    }

    /**
     * CSV body (no BOM, no header) for one chunk of rows.
     *
     * @param array[] $rows
     * @return string
     */
    public static function encodeRows(array $rows)
    {
        $fp = fopen('php://temp', 'r+');
        if ($fp === false) {
            return '';
        }

        foreach ($rows as $row) {
            self::writeRow($fp, (array) $row);
        }
        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return $csv === false ? '' : $csv;
    }

    /**
     * Complete CSV document: BOM + header + rows.
     *
     * @param array[] $rows Associative rows in export field order
     * @param string[] $fields Header fields; defaults to the first row keys
     * @return string
     */
    public static function encode(array $rows, array $fields = array())
    {
        if (empty($fields) && !empty($rows)) {
            $fields = array_keys(reset($rows));
        }

        $header = !empty($fields) ? self::encodeHeader($fields) : '';

        return self::BOM . $header . self::encodeRows($rows);
    }

    /**
     * Prefix formula-like values so Excel/LibreOffice do not execute them.
     * Phone numbers such as +79001234567 keep their leading plus (#184) and
     * get a leading tab so Excel treats the cell as text instead of a formula
     * and does not drop the plus (#241).
     *
     * @param mixed $value
     * @return string
     */
    public static function neutralizeCsvCell($value)
    {
        $value = (string) $value;
        if ($value === '') {
            return $value;
        }
        // Spreadsheet importers trim leading whitespace before formula
        // detection, so leading space/LF/VT/FF must not smuggle a formula
        // past the checks below (#281).
        $trimmed = ltrim($value, " \t\r\n\v\f");
        if (preg_match('/^\+[\d\s()-]+$/', $trimmed) === 1) {
            return "\t" . $trimmed;
        }
        if (preg_match('/^[=+@-]/', $trimmed) === 1) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * @param resource $fp
     * @param array $row
     * @return void
     */
    private static function writeRow($fp, array $row)
    {
        $cells = array();
        foreach (array_values($row) as $value) {
            $cells[] = self::neutralizeCsvCell($value);
        }
        fputcsv($fp, $cells, ',', '"', '\\');
    }

    /**
     * @param array $cells
     * @return string
     */
    private static function encodeLine(array $cells)
    {
        $fp = fopen('php://temp', 'r+');
        if ($fp === false) {
            return '';
        }

        foreach ($cells as $index => $cell) {
            $cells[$index] = self::neutralizeCsvCell($cell);
        }
        fputcsv($fp, $cells, ',', '"', '\\');
        rewind($fp);
        $line = stream_get_contents($fp);
        fclose($fp);

        return $line === false ? '' : $line;
    }
}
