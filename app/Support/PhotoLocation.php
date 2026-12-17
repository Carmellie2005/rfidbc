<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

class PhotoLocation
{
    // An uploaded photo may have been taken elsewhere. Use its own embedded GPS.
    public static function fromUpload(UploadedFile $file): array
    {
        if (! function_exists('exif_read_data') || $file->getMimeType() !== 'image/jpeg') {
            return [];
        }

        $exif = @exif_read_data($file->getRealPath(), 'GPS', true);
        $gps = $exif['GPS'] ?? [];
        $latitude = self::degrees($gps['GPSLatitude'] ?? [], $gps['GPSLatitudeRef'] ?? null, 'N', 'S', 90);
        $longitude = self::degrees($gps['GPSLongitude'] ?? [], $gps['GPSLongitudeRef'] ?? null, 'E', 'W', 180);

        return $latitude !== null && $longitude !== null ? compact('latitude', 'longitude') : [];
    }

    private static function degrees(mixed $parts, mixed $direction, string $positive, string $negative, int $max): ?float
    {
        if (! is_array($parts) || count($parts) !== 3 || ! in_array($direction, [$positive, $negative], true)) {
            return null;
        }

        $values = [];
        foreach ($parts as $part) {
            if (! is_string($part) || ! preg_match('~^(\d+)/(\d+)$~D', $part, $ratio) || (int) $ratio[2] === 0) {
                return null;
            }
            $values[] = (float) $ratio[1] / (float) $ratio[2];
        }

        [$degrees, $minutes, $seconds] = $values;
        $value = $degrees + $minutes / 60 + $seconds / 3600;
        if ($minutes >= 60 || $seconds >= 60 || $value > $max) {
            return null;
        }

        return round($direction === $negative ? -$value : $value, 7);
    }
}
