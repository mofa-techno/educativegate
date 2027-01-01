<?php

/**
 * @file classes/RevisionDeadline.php
 *
 * @class RevisionDeadline
 *
 * @brief The last day to send a revised manuscript after the editor asked for
 *  one. Dates are "Y-m-d"; EducativeGate only reports them and never declines
 *  or e-mails anybody by itself.
 */

namespace EducativeGate;

class RevisionDeadline
{
    private const MONTHS = [
        'id_ID' => ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
        'en_US' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    ];

    /**
     * Last day for a request sent today ('' = no limit). A reminder sent while
     * the author still has to answer an earlier request keeps the earlier day;
     * after a new file, or once that day has passed, a new period starts.
     *
     * @param string $earlier Last day of the earlier request ('' = none)
     * @param bool $answered The author sent a file after the earlier request
     */
    public static function due(string $today, int $days, string $earlier = '', bool $answered = false): string
    {
        if ($days <= 0) {
            return '';
        }
        $earlier = substr($earlier, 0, 10);
        if ($earlier !== '' && !$answered && $earlier >= $today) {
            return $earlier;
        }
        return (new \DateTimeImmutable($today))->modify("+$days days")->format('Y-m-d');
    }

    /** Days from $today to $due: 0 = today is the last day, negative = late. */
    public static function daysLeft(string $today, string $due): int
    {
        return (int) (new \DateTimeImmutable($today))->diff(new \DateTimeImmutable(substr($due, 0, 10)))->format('%r%a');
    }

    /** "15 January 2027", or "15 Januari 2027" in Indonesian */
    public static function text(string $due, string $locale): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', substr($due, 0, 10)));
        $months = self::MONTHS[strpos($locale, 'id') === 0 ? 'id_ID' : 'en_US'];
        return $d . ' ' . $months[$m - 1] . ' ' . $y;
    }

    /** Does the message as sent still name this day? (The editor may have edited it.) */
    public static function isIn(string $message, string $due): bool
    {
        $text = preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($message), ENT_QUOTES, 'UTF-8'));
        return strpos((string) $text, self::text($due, 'en_US')) !== false || strpos((string) $text, self::text($due, 'id_ID')) !== false;
    }
}
