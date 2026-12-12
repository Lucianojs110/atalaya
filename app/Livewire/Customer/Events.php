<?php

namespace App\Livewire\Customer;

use App\Models\Camera;
use App\Models\DeviceEvent;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.customer')]
class Events extends Component
{
    use WithPagination;

    public ?int $siteId = null;

    public ?int $cameraId = null;

    public string $eventType = '';

    public string $severity = '';

    public string $period = 'today';

    public string $search = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    #[Locked]
    public ?int $selectedEventId = null;

    public bool $showEventModal = false;

    public ?string $successMessage = null;

    public ?string $errorMessage = null;

    /*
    |--------------------------------------------------------------------------
    | Inicialización
    |--------------------------------------------------------------------------
    */

    public function mount(): void
    {
        $this->siteId = $this->availableSites()
            ->value('id');

        $this->dateFrom = now()->toDateString();

        $this->dateTo = now()->toDateString();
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
    | Instalaciones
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
    | Cámaras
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
    | Cambios de filtros
    |--------------------------------------------------------------------------
    */

    public function updatedSiteId(): void
    {
        $this->cameraId = null;

        $this->closeEvent();

        $this->resetPage();
    }

    public function updatedCameraId(): void
    {
        $this->resetPage();
    }

    public function updatedEventType(): void
    {
        $this->resetPage();
    }

    public function updatedSeverity(): void
    {
        $this->resetPage();
    }

    public function updatedPeriod(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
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

        $this->eventType = '';

        $this->severity = '';

        $this->search = '';

        $this->period = 'today';

        $this->dateFrom = now()->toDateString();

        $this->dateTo = now()->toDateString();

        $this->resetValidation();

        $this->resetPage();
    }

    /*
    |--------------------------------------------------------------------------
    | Consulta base de eventos
    |--------------------------------------------------------------------------
    */

    protected function baseEvents(): Builder
    {
        $site = $this->currentSite();

        $query = DeviceEvent::query()
            ->accessibleBy($this->actor())
            ->with([
                'camera',
                'device.site',
                'acknowledgedBy',
            ]);

        if (! $site) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas(
            'device',
            function (Builder $query) use ($site) {

                $query->where('site_id', $site->id);
            }
        );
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

    /*
    |--------------------------------------------------------------------------
    | Aplicar filtros de fecha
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

        if ($from) {

            $query->where(
                'started_at',
                '>=',
                $from->setTimezone($databaseTimezone)
            );
        }

        if ($to) {

            $query->where(
                'started_at',
                '<',
                $to->setTimezone($databaseTimezone)
            );
        }

        return $query;
    }

    /*
    |--------------------------------------------------------------------------
    | Eventos filtrados
    |--------------------------------------------------------------------------
    */

    protected function filteredEvents(): Builder
    {
        $query = $this->baseEvents();

        if ($this->cameraId) {

            $query->where(
                'camera_id',
                $this->cameraId
            );
        }

        if ($this->eventType !== '') {

            $query->where(
                'type',
                $this->eventType
            );
        }

        if ($this->severity !== '') {

            $query->where(
                'severity',
                $this->severity
            );
        }

        if (trim($this->search) !== '') {

            $search = trim($this->search);

            $query->where(function (
                Builder $query
            ) use ($search) {

                $query->where(
                    'title',
                    'like',
                    "%{$search}%"
                )
                    ->orWhere(
                        'description',
                        'like',
                        "%{$search}%"
                    )
                    ->orWhereHas(
                        'camera',
                        function (
                            Builder $query
                        ) use ($search) {

                            $query->where(
                                'name',
                                'like',
                                "%{$search}%"
                            );
                        }
                    );
            });
        }

        return $this->applyPeriod($query)
            ->orderByDesc('started_at')
            ->orderByDesc('id');
    }

    /*
    |--------------------------------------------------------------------------
    | Tipos de eventos
    |--------------------------------------------------------------------------
    */

    protected function availableEventTypes(): array
    {
        return [
            DeviceEvent::TYPE_PERSON =>
            'Personas',

            DeviceEvent::TYPE_VEHICLE =>
            'Vehículos',

            DeviceEvent::TYPE_MOTION =>
            'Movimiento',

            DeviceEvent::TYPE_INTRUSION =>
            'Intrusión',

            DeviceEvent::TYPE_LINE_CROSSING =>
            'Cruce de línea',

            DeviceEvent::TYPE_TAMPERING =>
            'Manipulación de cámara',

            DeviceEvent::TYPE_VIDEO_LOSS =>
            'Pérdida de video',

            DeviceEvent::TYPE_DEVICE_OFFLINE =>
            'Dispositivo desconectado',

            DeviceEvent::TYPE_DEVICE_ONLINE =>
            'Dispositivo conectado',

            DeviceEvent::TYPE_ALARM_INPUT =>
            'Entrada de alarma',

            DeviceEvent::TYPE_STORAGE_ERROR =>
            'Error de almacenamiento',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Abrir detalle de evento
    |--------------------------------------------------------------------------
    */

    public function openEvent(int $eventId): void
    {
        $event = $this->baseEvents()
            ->findOrFail($eventId);

        $this->selectedEventId = $event->id;

        $this->showEventModal = true;
    }

    /*
    |--------------------------------------------------------------------------
    | Cerrar detalle
    |--------------------------------------------------------------------------
    */

    public function closeEvent(): void
    {
        $this->showEventModal = false;

        $this->selectedEventId = null;
    }

    /*
    |--------------------------------------------------------------------------
    | Evento seleccionado
    |--------------------------------------------------------------------------
    */

    protected function selectedEvent(): ?DeviceEvent
    {
        if (
            ! $this->showEventModal
            || ! $this->selectedEventId
        ) {
            return null;
        }

        return $this->baseEvents()
            ->find($this->selectedEventId);
    }

    /*
    |--------------------------------------------------------------------------
    | Permisos de reconocimiento
    |--------------------------------------------------------------------------
    */

    protected function canAcknowledge(
        DeviceEvent $event
    ): bool {
        $user = $this->actor();

        $site = $event->device?->site;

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
    | Reconocer evento
    |--------------------------------------------------------------------------
    */

    public function acknowledgeEvent(
        int $eventId
    ): void {
        $event = $this->baseEvents()
            ->findOrFail($eventId);

        abort_unless(
            $this->canAcknowledge($event),
            403
        );

        $this->clearMessages();

        $updated = $this->baseEvents()
            ->whereKey($event->id)
            ->whereNull('acknowledged_at')
            ->update([
                'acknowledged_by' => $this->actor()->id,
                'acknowledged_at' => now(),
                'updated_at' => now(),
            ]);

        $this->successMessage = $updated
            ? 'Evento marcado como revisado.'
            : 'El evento ya estaba revisado.';
    }

    /*
    |--------------------------------------------------------------------------
    | Mensajes
    |--------------------------------------------------------------------------
    */

    public function clearMessages(): void
    {
        $this->successMessage = null;

        $this->errorMessage = null;
    }

    /*
    |--------------------------------------------------------------------------
    | Estadísticas
    |--------------------------------------------------------------------------
    */

    protected function statistics(): array
    {
        $query = $this->baseEvents();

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
            ->where('started_at', '>=', $from)
            ->where('started_at', '<', $to);

        return [

            'today' => (clone $today)->count(),

            'unacknowledged' => (clone $query)
                ->whereNull('acknowledged_at')
                ->count(),

            'critical' => (clone $today)
                ->where(
                    'severity',
                    DeviceEvent::SEVERITY_CRITICAL
                )
                ->count(),

            'persons' => (clone $today)
                ->where(
                    'type',
                    DeviceEvent::TYPE_PERSON
                )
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
        $sites = $this->availableSites()->get();

        $currentSite = $this->currentSite();

        $cameras = $this->availableCameras()
            ->get();

        $events = $this->filteredEvents()
            ->paginate(15);

        $selectedEvent = $this->selectedEvent();

        /*
    |--------------------------------------------------------------------------
    | Grabaciones disponibles del evento
    |--------------------------------------------------------------------------
    */

        $relatedRecordings = $selectedEvent
            ? $selectedEvent->availableRecordings()
            ->accessibleBy($this->actor())
            ->limit(10)
            ->get()
            : collect();

        /*
    |--------------------------------------------------------------------------
    | Grabaciones pendientes o en procesamiento
    |--------------------------------------------------------------------------
    */

        $recordingPending = $selectedEvent
            ? $selectedEvent->recordingJobs()
            ->whereIn('status', [
                'pending',
                'starting',
                'running',
                'retrying',
            ])
            ->exists()
            : false;

        /*
    |--------------------------------------------------------------------------
    | Grabaciones fallidas
    |--------------------------------------------------------------------------
    */

        $recordingFailed = $selectedEvent
            ? $selectedEvent->recordingJobs()
            ->where('status', 'failed')
            ->exists()
            : false;

        /*
    |--------------------------------------------------------------------------
    | Renderizar vista
    |--------------------------------------------------------------------------
    */

        return view('livewire.customer.events', [

            'sites' => $sites,

            'currentSite' => $currentSite,

            'cameras' => $cameras,

            'events' => $events,

            'eventTypes' => $this->availableEventTypes(),

            'statistics' => $this->statistics(),

            'selectedEvent' => $selectedEvent,

            'relatedRecordings' => $relatedRecordings,

            'recordingPending' => $recordingPending,

            'recordingFailed' => $recordingFailed,

            'timezone' => $this->timezone(),

            'canAcknowledgeEvent' => $selectedEvent
                ? $this->canAcknowledge($selectedEvent)
                : false,
        ]);
    }
}
