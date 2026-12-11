<?php

namespace App\Services\Protection;

use App\Models\CameraProtectionSetting;
use App\Models\CameraProtectionSchedule;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProtectionScheduleService
{
    /*
    |--------------------------------------------------------------------------
    | Consultar horarios
    |--------------------------------------------------------------------------
    */

    public function getSchedules(
        CameraProtectionSetting $settings
    ): Collection {
        return $settings->schedules()
            ->ordered()
            ->get();
    }

    public function getActiveSchedules(
        CameraProtectionSetting $settings
    ): Collection {
        return $settings->schedules()
            ->active()
            ->ordered()
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Evaluar horarios
    |--------------------------------------------------------------------------
    */

    public function matches(
        CameraProtectionSetting $settings,
        ?CarbonInterface $date = null
    ): bool {
        $date ??= now();

        if ($settings->isAlways()) {
            return true;
        }

        if (! $settings->isScheduled()) {
            return false;
        }

        $timezone = $settings->camera?->device?->site?->timezone
            ?: config('app.timezone', 'UTC');

        $localDate = $date->copy()
            ->setTimezone($timezone);

        return $this->getActiveSchedules($settings)
            ->contains(
                fn(CameraProtectionSchedule $schedule) =>
                $schedule->matches($localDate)
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Identificar horario de día completo
    |--------------------------------------------------------------------------
    */

    public function isAllDaySchedule(
        string $startTime,
        string $endTime
    ): bool {
        return in_array(
            $startTime,
            ['00:00', '00:00:00'],
            true
        ) && in_array(
            $endTime,
            ['00:00', '00:00:00'],
            true
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Guardar horarios
    |--------------------------------------------------------------------------
    */

    public function replaceSchedules(
        CameraProtectionSetting $settings,
        array $schedules
    ): Collection {
        $validated = Validator::make(
            ['schedules' => $schedules],
            [
                'schedules' => [
                    'present',
                    'array',
                ],

                'schedules.*.day_of_week' => [
                    'required',
                    'integer',
                    'between:1,7',
                ],

                'schedules.*.start_time' => [
                    'required',
                    'date_format:H:i',
                ],

                'schedules.*.end_time' => [
                    'required',
                    'date_format:H:i',
                ],

                'schedules.*.is_active' => [
                    'sometimes',
                    'boolean',
                ],
            ]
        )->validate();

        $normalized = [];

        foreach ($validated['schedules'] as $index => $schedule) {

            $startTime = $schedule['start_time'];

            $endTime = $schedule['end_time'];

            $allDay = $this->isAllDaySchedule(
                $startTime,
                $endTime
            );

            /*
            |--------------------------------------------------------------------------
            | Validar horarios
            |--------------------------------------------------------------------------
            |
            | 00:00 - 00:00 representa un día completo.
            |
            | Los demás horarios con inicio y fin iguales
            | continúan siendo inválidos.
            |
            */

            if (
                $startTime === $endTime
                && ! $allDay
            ) {
                throw ValidationException::withMessages([
                    "schedules.{$index}.end_time" =>
                    'La hora de inicio y fin no pueden ser iguales, excepto para protección durante todo el día.',
                ]);
            }

            $normalized[] = [
                'day_of_week' =>
                (int) $schedule['day_of_week'],

                'start_time' =>
                $startTime . ':00',

                'end_time' =>
                $endTime . ':00',

                'is_active' =>
                (bool) ($schedule['is_active'] ?? true),
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Eliminar horarios duplicados
        |--------------------------------------------------------------------------
        */

        $normalized = collect($normalized)
            ->unique(fn(array $schedule) => implode('|', [
                $schedule['day_of_week'],
                $schedule['start_time'],
                $schedule['end_time'],
                (int) $schedule['is_active'],
            ]))
            ->values()
            ->all();

        /*
        |--------------------------------------------------------------------------
        | Guardar dentro de una transacción
        |--------------------------------------------------------------------------
        */

        return DB::transaction(function () use (
            $settings,
            $normalized
        ) {
            $lockedSettings = CameraProtectionSetting::query()
                ->whereKey($settings->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedSettings->schedules()->delete();

            $lockedSettings->schedules()
                ->createMany($normalized);

            return $this->getSchedules(
                $lockedSettings
            );
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Configurar un horario para varios días
    |--------------------------------------------------------------------------
    */

    public function setWeeklySchedule(
        CameraProtectionSetting $settings,
        array $days,
        string $startTime,
        string $endTime
    ): Collection {
        $schedules = [];

        foreach ($days as $day) {

            $schedules[] = [
                'day_of_week' => $day,

                'start_time' => $startTime,

                'end_time' => $endTime,

                'is_active' => true,
            ];
        }

        return $this->replaceSchedules(
            $settings,
            $schedules
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Configurar días completos
    |--------------------------------------------------------------------------
    |
    | Permite proteger durante las 24 horas
    | únicamente los días seleccionados.
    |
    */

    public function setAllDaySchedule(
        CameraProtectionSetting $settings,
        array $days
    ): Collection {
        return $this->setWeeklySchedule(
            $settings,
            $days,
            '00:00',
            '00:00'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Eliminar horarios
    |--------------------------------------------------------------------------
    */

    public function clearSchedules(
        CameraProtectionSetting $settings
    ): void {
        $this->replaceSchedules(
            $settings,
            []
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Días disponibles
    |--------------------------------------------------------------------------
    */

    public function availableDays(): array
    {
        return [
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
            7 => 'Domingo',
        ];
    }
}
