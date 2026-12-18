<?php

namespace App\Livewire\Customer;

use App\Models\Camera;
use App\Models\Recording;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.customer')]
class Recordings extends Component
{
    use WithPagination;

    public ?int $siteId = null;

    public ?int $cameraId = null;

    public string $recordingType = '';

    public string $period = 'today';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $timeFrom = '';

    public string $timeTo = '';

    public string $search = '';

    public bool $protectedOnly = false;

    public string $sortDirection = 'desc';

    #[Locked]
    public ?int $selectedRecordingId = null;

    public bool $showRecordingModal = false;

    /*
    |--------------------------------------------------------------------------
    | Inicialización
    |--------------------------------------------------------------------------
    */

    public function mount(): void
    {
        $this->siteId = $this->availableSites()
            ->value('id');

        $this->resetDates();
    }

    /*
    |--------------------------------------------------------------------------
    | Usuario autenticado
    |--------------------------------------------------------------------------
    */

    protected function actor(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        abort_unless(
            $user->hasAnyRole([
                'customer',
                'viewer',
                'super_admin',
            ]),
            403
        );

        return $user;
    }

    /*
    |--------------------------------------------------------------------------
    | Instalaciones disponibles
    |--------------------------------------------------------------------------
    */

    protected function availableSites(): Builder
    {
        return Site::query()
            ->accessibleBy($this->actor())
            ->active()
            ->orderBy('name');
    }

    protected function currentSite(): ?Site
    {
        if (! $this->siteId) {
            return null;
        }

        return $this->availableSites()
            ->find($this->siteId);
    }

    /*
    |--------------------------------------------------------------------------
    | Cámaras disponibles
    |--------------------------------------------------------------------------
    */

    protected function availableCameras(): Builder
    {
        $site = $this->currentSite();

        $query = Camera::query()
            ->accessibleBy($this->actor())
            ->ordered();

        if (! $site) {
            return $query->whereRaw('1 = 0');
        }

        return $query->forSite($site->id);
    }

    /*
    |--------------------------------------------------------------------------
    | Zona horaria
    |--------------------------------------------------------------------------
    */

    protected function timezone(): string
    {
        return $this->currentSite()?->timezone
            ?: config('app.timezone', 'UTC');
    }

    protected function resetDates(): void
    {
        $today = now($this->timezone())
            ->toDateString();

        $this->dateFrom = $today;

        $this->dateTo = $today;
    }

    /*
    |--------------------------------------------------------------------------
    | Cambios de filtros
    |--------------------------------------------------------------------------
    */

    public function updatedSiteId(): void
    {
        $this->cameraId = null;

        $this->closeRecording();

        $this->resetDates();

        $this->resetValidation();

        $this->resetPage();
    }

    public function updatedCameraId(): void
    {
        $this->resetPage();
    }

    public function updatedRecordingType(): void
    {
        $this->resetPage();
    }

    public function updatedPeriod(): void
    {
        $this->resetValidation();

        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetValidation();

        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetValidation();

        $this->resetPage();
    }

    public function updatedTimeFrom(): void
    {
        $this->resetValidation();

        $this->resetPage();
    }

    public function updatedTimeTo(): void
    {
        $this->resetValidation();

        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedProtectedOnly(): void
    {
        $this->resetPage();
    }

    public function updatedSortDirection(): void
    {
        $this->resetPage();
    }

    /*
    |--------------------------------------------------------------------------
    | Limpiar filtros
    |--------------------------------------------------------------------------
    */

    public function clearFilters(): void
    {
        $this->cameraId = null;

        $this->recordingType = '';

        $this->period = 'today';

        $this->timeFrom = '';

        $this->timeTo = '';

        $this->search = '';

        $this->protectedOnly = false;

        $this->sortDirection = 'desc';

        $this->resetDates();

        $this->resetValidation();

        $this->resetPage();
    }

    /*
    |--------------------------------------------------------------------------
    | Filtros rápidos desde estadísticas
    |--------------------------------------------------------------------------
    */

    public function filterByStatistic(string $filter): void
    {
        if (! in_array($filter, [
            'today',
            'events_today',
            'total',
            'protected',
        ], true)) {
            return;
        }

        $this->clearFilters();

        switch ($filter) {

            case 'today':

                $this->period = 'today';

                break;

            case 'events_today':

                $this->period = 'today';

                $this->recordingType = Recording::TYPE_EVENT;

                break;

            case 'total':

                $this->period = 'all';

                break;

            case 'protected':

                $this->period = 'all';

                $this->protectedOnly = true;

                break;
        }

        $this->resetPage();
    }

    /*
    |--------------------------------------------------------------------------
    | Cantidad de filtros activos
    |--------------------------------------------------------------------------
    */

    protected function activeFiltersCount(): int
    {
        $count = 0;

        if ($this->cameraId) {
            $count++;
        }

        if ($this->recordingType !== '') {
            $count++;
        }

        if ($this->period !== 'today') {
            $count++;
        }

        if ($this->timeFrom !== '' || $this->timeTo !== '') {
            $count++;
        }

        if (trim($this->search) !== '') {
            $count++;
        }

        if ($this->protectedOnly) {
            $count++;
        }

        if ($this->sortDirection === 'asc') {
            $count++;
        }

        return $count;
    }

    /*
    |--------------------------------------------------------------------------
    | Resumen de filtros
    |--------------------------------------------------------------------------
    */

    protected function filtersSummary(): string
    {
        $parts = [];

        $parts[] = match ($this->period) {
            'today' => 'Hoy',
            'yesterday' => 'Ayer',
            'week' => 'Últimos 7 días',
            'month' => 'Últimos 30 días',
            'custom' => 'Fechas personalizadas',
            'all' => 'Todas las fechas',
            default => 'Período',
        };

        if ($this->cameraId) {

            $camera = $this->availableCameras()
                ->find($this->cameraId);

            if ($camera) {
                $parts[] = $camera->name;
            }
        } else {

            $parts[] = 'Todas las cámaras';
        }

        if ($this->recordingType !== '') {

            $types = $this->availableRecordingTypes();

            if (isset($types[$this->recordingType])) {
                $parts[] = $types[$this->recordingType];
            }
        }

        if ($this->timeFrom !== '' || $this->timeTo !== '') {

            $from = $this->timeFrom ?: '00:00';

            $to = $this->timeTo ?: '23:59';

            $parts[] = "{$from} - {$to}";
        }

        if ($this->protectedOnly) {
            $parts[] = 'Protegidas';
        }

        if (trim($this->search) !== '') {
            $parts[] = 'Búsqueda activa';
        }

        if ($this->sortDirection === 'asc') {
            $parts[] = 'Más antiguas primero';
        }

        return implode(' · ', $parts);
    }

    /*
    |--------------------------------------------------------------------------
    | Consulta base de grabaciones
    |--------------------------------------------------------------------------
    */

    protected function baseRecordings(): Builder
    {
        $site = $this->currentSite();

        $query = Recording::query()
            ->accessibleBy($this->actor())
            ->available()
            ->where(function (Builder $query) {

                $query->where('is_protected', true)
                    ->orWhereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->with([
                'camera',
                'camera.device.site',
            ]);

        if (! $site) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas(
            'camera.device',
            function (Builder $query) use ($site) {

                $query->where('site_id', $site->id);
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Aplicar período
    |--------------------------------------------------------------------------
    */

    protected function applyPeriod(
        Builder $query
    ): Builder {
        $timezone = $this->timezone();

        $now = now($timezone);

        $from = null;

        $to = null;

        switch ($this->period) {

            case 'today':

                $from = $now->copy()
                    ->startOfDay();

                $to = $from->copy()
                    ->addDay();

                break;

            case 'yesterday':

                $from = $now->copy()
                    ->subDay()
                    ->startOfDay();

                $to = $from->copy()
                    ->addDay();

                break;

            case 'week':

                $from = $now->copy()
                    ->subDays(6)
                    ->startOfDay();

                $to = $now->copy()
                    ->startOfDay()
                    ->addDay();

                break;

            case 'month':

                $from = $now->copy()
                    ->subDays(29)
                    ->startOfDay();

                $to = $now->copy()
                    ->startOfDay()
                    ->addDay();

                break;

            case 'custom':

                $validator = validator(
                    [
                        'dateFrom' => $this->dateFrom,
                        'dateTo' => $this->dateTo,
                    ],
                    [
                        'dateFrom' => [
                            'required',
                            'date_format:Y-m-d',
                        ],

                        'dateTo' => [
                            'required',
                            'date_format:Y-m-d',
                            'after_or_equal:dateFrom',
                        ],
                    ]
                );

                if ($validator->fails()) {
                    return $query->whereRaw('1 = 0');
                }

                $from = Carbon::parse(
                    $this->dateFrom,
                    $timezone
                )->startOfDay();

                $to = Carbon::parse(
                    $this->dateTo,
                    $timezone
                )->startOfDay()->addDay();

                break;

            case 'all':

                return $query;

            default:

                return $query->whereRaw('1 = 0');
        }

        $databaseTimezone = config(
            'app.timezone',
            'UTC'
        );

        $from->setTimezone($databaseTimezone);

        $to->setTimezone($databaseTimezone);

        return $query->between($from, $to);
    }

    /*
    |--------------------------------------------------------------------------
    | Aplicar filtro horario
    |--------------------------------------------------------------------------
    |
    | Filtra por la hora de inicio de la grabación.
    | Respeta la zona horaria de la instalación.
    | Permite rangos que atraviesan la medianoche.
    |
    */

    protected function applyTimeFilter(
        Builder $query
    ): Builder {
        if ($this->timeFrom === '' && $this->timeTo === '') {
            return $query;
        }

        $validator = validator(
            [
                'timeFrom' => $this->timeFrom ?: null,
                'timeTo' => $this->timeTo ?: null,
            ],
            [
                'timeFrom' => [
                    'nullable',
                    'date_format:H:i',
                ],

                'timeTo' => [
                    'nullable',
                    'date_format:H:i',
                ],
            ]
        );

        if ($validator->fails()) {
            return $query->whereRaw('1 = 0');
        }

        $timezone = $this->timezone();

        $databaseTimezone = config(
            'app.timezone',
            'UTC'
        );

        $bounds = (clone $query)
            ->reorder()
            ->selectRaw(
                'MIN(recordings.started_at) as first_at,
                 MAX(recordings.started_at) as last_at'
            )
            ->toBase()
            ->first();

        if (! $bounds?->first_at || ! $bounds?->last_at) {
            return $query->whereRaw('1 = 0');
        }

        $day = Carbon::parse(
            $bounds->first_at,
            $databaseTimezone
        )
            ->setTimezone($timezone)
            ->startOfDay();

        $lastDay = Carbon::parse(
            $bounds->last_at,
            $databaseTimezone
        )
            ->setTimezone($timezone)
            ->startOfDay();

        $fromTime = $this->timeFrom ?: '00:00';

        $toTime = $this->timeTo ?: '23:59';

        return $query->where(function (Builder $hours) use (
            $day,
            $lastDay,
            $fromTime,
            $toTime,
            $databaseTimezone
        ) {

            while ($day->lte($lastDay)) {

                $ranges = $fromTime <= $toTime
                    ? [
                        [$fromTime, $toTime],
                    ]
                    : [
                        ['00:00', $toTime],
                        [$fromTime, '23:59'],
                    ];

                foreach ($ranges as [$start, $end]) {

                    $from = $day->copy()
                        ->setTimeFromTimeString($start)
                        ->setTimezone($databaseTimezone);

                    $to = $day->copy()
                        ->setTimeFromTimeString($end)
                        ->addMinute()
                        ->setTimezone($databaseTimezone);

                    $hours->orWhere(function (
                        Builder $range
                    ) use ($from, $to) {

                        $range
                            ->where(
                                'recordings.started_at',
                                '>=',
                                $from
                            )
                            ->where(
                                'recordings.started_at',
                                '<',
                                $to
                            );
                    });
                }

                $day->addDay();
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Tipos de grabaciones
    |--------------------------------------------------------------------------
    */

    protected function availableRecordingTypes(): array
    {
        return [

            Recording::TYPE_CONTINUOUS =>
            'Grabación continua',

            Recording::TYPE_EVENT =>
            'Eventos y detecciones',

            Recording::TYPE_SCHEDULED =>
            'Grabación programada',

            Recording::TYPE_MANUAL =>
            'Grabación manual',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Grabaciones filtradas
    |--------------------------------------------------------------------------
    */

    protected function filteredRecordings(): Builder
    {
        $query = $this->baseRecordings();

        /*
        |--------------------------------------------------------------------------
        | Cámara
        |--------------------------------------------------------------------------
        */

        if ($this->cameraId) {

            $query->forCamera(
                $this->cameraId
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Tipo de grabación
        |--------------------------------------------------------------------------
        */

        if ($this->recordingType !== '') {

            if (! array_key_exists(
                $this->recordingType,
                $this->availableRecordingTypes()
            )) {

                return $query->whereRaw('1 = 0');
            }

            $query->where(
                'type',
                $this->recordingType
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Grabaciones protegidas
        |--------------------------------------------------------------------------
        */

        if ($this->protectedOnly) {

            $query->where(
                'is_protected',
                true
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Búsqueda
        |--------------------------------------------------------------------------
        */

        if (trim($this->search) !== '') {

            $search = trim($this->search);

            $query->where(function (
                Builder $query
            ) use ($search) {

                $query->whereHas(
                    'camera',
                    function (
                        Builder $query
                    ) use ($search) {

                        $query->where(
                            'name',
                            'like',
                            "%{$search}%"
                        )
                            ->orWhere(
                                'location',
                                'like',
                                "%{$search}%"
                            );
                    }
                );
            });
        }

        /*
        |--------------------------------------------------------------------------
        | Período y horario
        |--------------------------------------------------------------------------
        */

        $query = $this->applyPeriod($query);

        $query = $this->applyTimeFilter($query);

        /*
        |--------------------------------------------------------------------------
        | Ordenamiento
        |--------------------------------------------------------------------------
        */

        $direction = $this->sortDirection === 'asc'
            ? 'asc'
            : 'desc';

        return $query
            ->orderBy('started_at', $direction)
            ->orderBy('id', $direction);
    }

    /*
    |--------------------------------------------------------------------------
    | Abrir grabación
    |--------------------------------------------------------------------------
    */

    public function openRecording(
        int $recordingId
    ): void {
        $recording = $this->baseRecordings()
            ->findOrFail($recordingId);

        $this->selectedRecordingId =
            $recording->id;

        $this->showRecordingModal = true;
    }

    /*
    |--------------------------------------------------------------------------
    | Cerrar grabación
    |--------------------------------------------------------------------------
    */

    public function closeRecording(): void
    {
        $this->showRecordingModal = false;

        $this->selectedRecordingId = null;
    }

    public function updatedShowRecordingModal(
        bool $value
    ): void {
        if (! $value) {

            $this->selectedRecordingId = null;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Grabación seleccionada
    |--------------------------------------------------------------------------
    */

    protected function selectedRecording(): ?Recording
    {
        if (
            ! $this->showRecordingModal
            || ! $this->selectedRecordingId
        ) {
            return null;
        }

        return $this->baseRecordings()
            ->find($this->selectedRecordingId);
    }

    /*
    |--------------------------------------------------------------------------
    | URL de reproducción
    |--------------------------------------------------------------------------
    */

    protected function playbackUrl(
        ?Recording $recording
    ): ?string {
        if (! $recording) {
            return null;
        }

        if (! Route::has('customer.recordings.video')) {
            return null;
        }

        return route(
            'customer.recordings.video',
            [
                'recording' => $recording->uuid,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | URL de miniatura
    |--------------------------------------------------------------------------
    */

    protected function thumbnailUrl(
        ?Recording $recording
    ): ?string {
        if (
            ! $recording
            || ! $recording->thumbnail_path
        ) {
            return null;
        }

        if (! Route::has(
            'customer.recordings.thumbnail'
        )) {
            return null;
        }

        return route(
            'customer.recordings.thumbnail',
            [
                'recording' => $recording->uuid,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Permiso de descarga
    |--------------------------------------------------------------------------
    */

    protected function canDownload(
        Recording $recording
    ): bool {
        $user = $this->actor();

        $site = $recording->camera?->device?->site;

        if (
            ! $site
            || $site->trashed()
            || ! $site->is_active
        ) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasRole('customer')
            && $site->isOwnedBy($user);
    }

    /*
    |--------------------------------------------------------------------------
    | URL de descarga
    |--------------------------------------------------------------------------
    */

    protected function downloadUrl(
        ?Recording $recording
    ): ?string {
        if (! $recording) {
            return null;
        }

        if (! $this->canDownload($recording)) {
            return null;
        }

        if (! Route::has(
            'customer.recordings.download'
        )) {
            return null;
        }

        return route(
            'customer.recordings.download',
            [
                'recording' => $recording->uuid,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Estadísticas
    |--------------------------------------------------------------------------
    */

    protected function statistics(): array
    {
        $query = $this->baseRecordings();

        $timezone = $this->timezone();

        $databaseTimezone = config(
            'app.timezone',
            'UTC'
        );

        $from = now($timezone)
            ->startOfDay();

        $to = $from->copy()
            ->addDay();

        $from->setTimezone($databaseTimezone);

        $to->setTimezone($databaseTimezone);

        $today = (clone $query)
            ->between($from, $to);

        return [

            'today' => (clone $today)
                ->count(),

            'events_today' => (clone $today)
                ->where(
                    'type',
                    Recording::TYPE_EVENT
                )
                ->count(),

            'total' => (clone $query)
                ->count(),

            'protected' => (clone $query)
                ->where('is_protected', true)
                ->count(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Renderizar vista
    |--------------------------------------------------------------------------
    */

    public function render()
    {
        $sites = $this->availableSites()
            ->get();

        $currentSite = $this->currentSite();

        $cameras = $this->availableCameras()
            ->get();

        $recordings = $this->filteredRecordings()
            ->paginate(24);

        $selectedRecording =
            $this->selectedRecording();

        $thumbnailUrls = [];

        foreach ($recordings as $recording) {

            $thumbnailUrls[$recording->id] =
                $this->thumbnailUrl($recording);
        }

        return view('livewire.customer.recordings', [

            'sites' => $sites,

            'currentSite' => $currentSite,

            'cameras' => $cameras,

            'recordings' => $recordings,

            'recordingTypes' =>
            $this->availableRecordingTypes(),

            'statistics' => $this->statistics(),

            'activeFiltersCount' =>
            $this->activeFiltersCount(),

            'filtersSummary' =>
            $this->filtersSummary(),

            'selectedRecording' =>
            $selectedRecording,

            'playbackUrl' =>
            $this->playbackUrl($selectedRecording),

            'downloadUrl' =>
            $this->downloadUrl($selectedRecording),

            'selectedThumbnailUrl' =>
            $this->thumbnailUrl($selectedRecording),

            'thumbnailUrls' => $thumbnailUrls,

            'timezone' => $this->timezone(),
        ]);
    }
}
