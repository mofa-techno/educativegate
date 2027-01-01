<?php

/**
 * @file classes/Provinces.php
 *
 * @class Provinces
 *
 * @brief The 38 provinces of Indonesia, for checking the province of a contributor
 *  (the same list as ContributorProvince in the themes).
 */

namespace EducativeGate;

class Provinces
{
    public const COUNTRY = 'ID';

    public const NAMES = [
        'Aceh', 'Bali', 'Banten', 'Bengkulu', 'DI Yogyakarta', 'DKI Jakarta', 'Gorontalo', 'Jambi',
        'Jawa Barat', 'Jawa Tengah', 'Jawa Timur', 'Kalimantan Barat', 'Kalimantan Selatan', 'Kalimantan Tengah',
        'Kalimantan Timur', 'Kalimantan Utara', 'Kepulauan Bangka Belitung', 'Kepulauan Riau', 'Lampung', 'Maluku',
        'Maluku Utara', 'Nusa Tenggara Barat', 'Nusa Tenggara Timur', 'Papua', 'Papua Barat', 'Papua Barat Daya',
        'Papua Pegunungan', 'Papua Selatan', 'Papua Tengah', 'Riau', 'Sulawesi Barat', 'Sulawesi Selatan',
        'Sulawesi Tengah', 'Sulawesi Tenggara', 'Sulawesi Utara', 'Sumatera Barat', 'Sumatera Selatan', 'Sumatera Utara',
    ];

    /** Is the province missing (or unknown) for a contributor from Indonesia? */
    public static function missing(string $country, string $province): bool
    {
        return strtoupper(trim($country)) === self::COUNTRY && !in_array(trim($province), self::NAMES, true);
    }
}
