<?php

declare(strict_types=1);

namespace App\Modules\Core\Organization\Support;

final class GstStateCodes
{
    /**
     * Official 2-digit Indian GST State / Union Territory codes.
     * Note: PHP coerces numeric keys >= 10 without leading zeros to int.
     *
     * @var array<int|string, string>
     */
    private const CODES = [
        '01' => 'Jammu and Kashmir',
        '02' => 'Himachal Pradesh',
        '03' => 'Punjab',
        '04' => 'Chandigarh',
        '05' => 'Uttarakhand',
        '06' => 'Haryana',
        '07' => 'Delhi',
        '08' => 'Rajasthan',
        '09' => 'Uttar Pradesh',
        '10' => 'Bihar',
        '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland',
        '14' => 'Manipur',
        '15' => 'Mizoram',
        '16' => 'Tripura',
        '17' => 'Meghalaya',
        '18' => 'Assam',
        '19' => 'West Bengal',
        '20' => 'Jharkhand',
        '21' => 'Odisha',
        '22' => 'Chhattisgarh',
        '23' => 'Madhya Pradesh',
        '24' => 'Gujarat',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu',
        '27' => 'Maharashtra',
        '29' => 'Karnataka',
        '30' => 'Goa',
        '31' => 'Lakshadweep',
        '32' => 'Kerala',
        '33' => 'Tamil Nadu',
        '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana',
        '37' => 'Andhra Pradesh',
        '38' => 'Ladakh',
        '97' => 'Other Territory',
    ];

    /**
     * @return array<int|string, string>
     */
    public static function map(): array
    {
        return self::CODES;
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(
            static fn (int|string $code): string => (string) $code,
            array_keys(self::CODES),
        );
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::CODES as $code => $name) {
            $options[] = [
                'code' => (string) $code,
                'name' => $name,
            ];
        }

        return $options;
    }

    public static function isValid(string $code): bool
    {
        return in_array($code, self::codes(), true);
    }

    public static function nameFor(string $code): ?string
    {
        return self::map()[$code] ?? null;
    }

    public static function gstinMatchesState(string $gstin, string $stateCode): bool
    {
        if (strlen($gstin) < 2) {
            return false;
        }

        return substr($gstin, 0, 2) === $stateCode;
    }
}
