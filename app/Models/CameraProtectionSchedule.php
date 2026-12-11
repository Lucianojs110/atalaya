<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CameraProtectionSchedule extends Model
{
    use HasFactory;

    public const MONDAY = 1;
    public const TUESDAY = 2;
    public const WEDNESDAY = 3;
    public const THURSDAY = 4;
    public const FRIDAY = 5;
    public const SATURDAY = 6;
    public const SUNDAY = 7;

    protected $fillable = [
        'camera_protection_setting_id',
        'day_of_week',
        'start_time',
        'end_time',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relaciones
    |--------------------------------------------------------------------------
    */

    public function protectionSetting(): BelongsTo
    {
        return $this->belongsTo(
            CameraProtectionSetting::class,
            'camera_protection_setting_id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForDay(
        Builder $query,
        int $day
    ): Builder {
        return $query->where('day_of_week', $day);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('day_of_week')
            ->orderBy('start_time');
    }

    /*
    |--------------------------------------------------------------------------
    | Día completo
    |--------------------------------------------------------------------------
    */

    public function isAllDay(): bool
    {
        return in_array(
            $this->start_time,
            ['00:00', '00:00:00'],
            true
        ) && in_array(
            $this->end_time,
            ['00:00', '00:00:00'],
            true
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Horario nocturno
    |--------------------------------------------------------------------------
    */

    public function crossesMidnight(): bool
    {
        if ($this->isAllDay()) {
            return false;
        }

        return $this->end_time < $this->start_time;
    }

    /*
    |--------------------------------------------------------------------------
    | Evaluar horario de protección
    |--------------------------------------------------------------------------
    */

    public function matches(CarbonInterface $date): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $day = $date->dayOfWeekIso;

        $time = $date->format('H:i:s');

        // Protección durante todo el día seleccionado.

        if ($this->isAllDay()) {
            return $day === $this->day_of_week;
        }

        // Rechazar horarios iguales que no representen
        // un día completo.

        if ($this->start_time === $this->end_time) {
            return false;
        }

        // Horario dentro del mismo día.

        if (! $this->crossesMidnight()) {

            return $day === $this->day_of_week
                && $time >= $this->start_time
                && $time < $this->end_time;
        }

        // Horario que continúa al día siguiente.

        $nextDay = $this->day_of_week === 7
            ? 1
            : $this->day_of_week + 1;

        return (
            $day === $this->day_of_week
            && $time >= $this->start_time
        ) || (
            $day === $nextDay
            && $time < $this->end_time
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Atributos
    |--------------------------------------------------------------------------
    */

    public function getDayLabelAttribute(): string
    {
        return match ($this->day_of_week) {
            self::MONDAY => 'Lunes',
            self::TUESDAY => 'Martes',
            self::WEDNESDAY => 'Miércoles',
            self::THURSDAY => 'Jueves',
            self::FRIDAY => 'Viernes',
            self::SATURDAY => 'Sábado',
            self::SUNDAY => 'Domingo',
            default => 'Desconocido',
        };
    }

    public function getTimeLabelAttribute(): string
    {
        if ($this->isAllDay()) {
            return 'Todo el día';
        }

        return substr($this->start_time, 0, 5)
            . ' - '
            . substr($this->end_time, 0, 5);
    }

    public function getIsAllDayAttribute(): bool
    {
        return $this->isAllDay();
    }
}
