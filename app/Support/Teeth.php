<?php

namespace App\Support;

/**
 * FDI tooth numbering (ISO 3950): quadrant digit + position digit.
 * Permanent: 11–18, 21–28, 31–38, 41–48. Deciduous: 51–55, 61–65, 71–75, 81–85.
 */
final class Teeth
{
    /**
     * @return list<int>
     */
    public static function permanent(): array
    {
        return self::quadrants([1, 2, 3, 4], 8);
    }

    /**
     * @return list<int>
     */
    public static function deciduous(): array
    {
        return self::quadrants([5, 6, 7, 8], 5);
    }

    /**
     * @return list<int>
     */
    public static function all(): array
    {
        return [...self::permanent(), ...self::deciduous()];
    }

    /**
     * @param  list<int>  $quadrants
     * @return list<int>
     */
    private static function quadrants(array $quadrants, int $teeth): array
    {
        $numbers = [];
        foreach ($quadrants as $quadrant) {
            foreach (range(1, $teeth) as $position) {
                $numbers[] = $quadrant * 10 + $position;
            }
        }

        return $numbers;
    }
}
