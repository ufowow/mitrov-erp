<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A work center of the workshop (stage 10, design §1): a section the order
 * stages are routed through. The daily capacity is not a column — it is
 * counted from the workers and the hours of the shift.
 */
class WorkCenter extends Model
{
    use BelongsToTenant;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'color',
        'workers_count',
        'hours_per_day',
        'working_days',
        'is_active',
        'position',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'workers_count' => 'integer',
            'hours_per_day' => 'decimal:2',
            'working_days' => 'array',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function memberships(): BelongsToMany
    {
        // The pivot is named from the membership side, the keys are given
        // explicitly — the convention alone misresolves them.
        return $this->belongsToMany(Membership::class, 'membership_work_centers', 'work_center_id', 'membership_id');
    }

    /**
     * The capacity of a day: the workers times the hours of the shift,
     * in minutes (design §1).
     */
    public function dailyCapacityMinutes(): int
    {
        return (int) round((int) ($this->workers_count ?? 0) * (float) ($this->hours_per_day ?? 0) * 60);
    }

    /**
     * The working days as ISO numbers (1 — Monday … 7 — Sunday); an empty or
     * a broken list falls back to the five-day week.
     *
     * @return list<int>
     */
    public function workingDays(): array
    {
        $days = array_filter(
            array_map('intval', (array) ($this->working_days ?? [])),
            fn (int $day): bool => $day >= 1 && $day <= 7,
        );

        return $days === [] ? [1, 2, 3, 4, 5] : array_values($days);
    }

    /**
     * The short labels of the ISO days for the screens (one place, both the
     * list and the form use it).
     *
     * @return array<int, string>
     */
    public static function dayNames(): array
    {
        return [1 => 'Пн', 2 => 'Вт', 3 => 'Ср', 4 => 'Чт', 5 => 'Пт', 6 => 'Сб', 7 => 'Вс'];
    }

    /**
     * The working days as a label for the screens: the solid run — «Пн–Пт»,
     * the broken list — through the comma. One place for the settings list
     * and the workshop screen.
     */
    public function daysLabel(): string
    {
        $names = self::dayNames();
        $days = array_values(array_filter($this->workingDays(), fn (int $day): bool => isset($names[$day])));
        sort($days);

        if ($days === []) {
            return '—';
        }

        return $days === range($days[0], $days[count($days) - 1])
            ? $names[$days[0]].'–'.$names[$days[count($days) - 1]]
            : implode(', ', array_map(fn (int $day): string => $names[$day], $days));
    }
}
