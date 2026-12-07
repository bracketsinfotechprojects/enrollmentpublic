<?php
/**
 * Course label helpers — display courses as "CODE-Title",
 * e.g. "CHC33021-Certificate III in Individual Support (Ageing)".
 *
 * Note: in the `courses` table, course_sname holds the title and
 * course_name holds the code.
 */

if (!function_exists('nca_course_label')) {
    function nca_course_label($title, $code) {
        $title = trim((string) $title);
        $code  = trim((string) $code);
        if ($code !== '' && $title !== '') return $code . '-' . $title;
        return $code !== '' ? $code : $title;
    }
}

if (!function_exists('nca_course_code_first')) {
    /**
     * Re-orders an already-built course string (e.g. a stored qualification_code_title)
     * from "Title - CODE" / "CODE - Title" to "CODE-Title". Handles comma-separated
     * lists and keeps any trailing fee such as " ($1,500.00)".
     */
    function nca_course_code_first($text) {
        $text = (string) $text;
        if (trim($text) === '') return $text;

        $code_re = '[A-Z]{2,5}\d{4,6}[A-Z]?';
        $items   = preg_split('/,\s*(?=[A-Za-z])/u', $text);
        foreach ($items as &$item) {
            $item = trim($item);
            $fee  = '';
            if (preg_match('/\s*(\(\$[\d,.]+\))\s*$/u', $item, $m)) {
                $fee  = ' ' . $m[1];
                $item = trim(substr($item, 0, -strlen($m[0])));
            }
            if (preg_match('/^(.+?)\s*[-–—]\s*(' . $code_re . ')$/u', $item, $m)) {
                $item = $m[2] . '-' . trim($m[1]);
            } elseif (preg_match('/^(' . $code_re . ')\s*[-–—]\s*(.+)$/u', $item, $m)) {
                $item = $m[1] . '-' . trim($m[2]);
            }
            $item .= $fee;
        }
        unset($item);
        return implode(', ', $items);
    }
}
