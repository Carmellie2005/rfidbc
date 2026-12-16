<?php

namespace App\Support;

// Keep the priority codes already used by saved reports and signed offline forms.
enum IncidentPriority: string
{
    case Low = 'low';
    case Medium = 'normal';
    case Critical = 'high';

    public const CATEGORIES = [
        'Property Damage / Vandalism' => self::Medium,
        'Safety Hazard' => self::Critical,
        'Medical Emergency' => self::Critical,
        'Fire Emergency' => self::Critical,
        'Facility Issue' => self::Medium,
        'Equipment Issue' => self::Medium,
        'Obstruction / Blocked Area' => self::Medium,
        'Cleanliness / Sanitation Concern' => self::Low,
        'Lost and Found' => self::Low,
        'Other' => self::Medium,
    ];

    public static function options(): array
    {
        return array_column(self::cases(), 'name', 'value');
    }

    public static function acceptedValues(): array
    {
        return [...array_keys(self::options()), 'medium', 'critical'];
    }

    public static function normalize(?string $value): self
    {
        return match ($value) {
            'critical' => self::Critical,
            default => self::tryFrom($value ?? '') ?? self::Medium,
        };
    }

    // Reporters can raise urgency. A category or priority edit cannot silently
    // downgrade a previously routed report before the supervisor reviews it.
    public static function classify(string $category, ?string $requested = null, ?string $previous = null): self
    {
        $levels = [self::CATEGORIES[$category] ?? self::Medium];
        foreach ([$requested, $previous] as $value) {
            if ($value !== null) {
                $levels[] = self::normalize($value);
            }
        }

        if (in_array(self::Critical, $levels, true)) {
            return self::Critical;
        }

        return in_array(self::Medium, $levels, true) ? self::Medium : self::Low;
    }

    public function attributes(): array
    {
        return ['priority' => $this->value, 'severity' => strtolower($this->name)];
    }
}
