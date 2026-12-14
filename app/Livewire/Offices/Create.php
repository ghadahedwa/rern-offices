<?php

namespace App\Livewire\Offices;

use App\Models\BuffetService;
use App\Models\DeviceType;
use App\Models\OfficeBrokenDevice;
use App\Models\OfficeMedia;
use App\Models\StructuralCondition;
use App\Models\CleanlinessContract;
use App\Models\ConnectionType;
use App\Models\ContractualStatus;
use App\Models\DisabilitieAccess;
use App\Models\DocumentPhotocopyingService;
use App\Models\FireSafety;
use App\Models\Governorate;
use App\Models\LocationDescription;
use App\Models\MicrofilmOption;
use App\Models\Office;
use App\Models\OfficeType;
use App\Models\WorkingHour;
use App\Models\WorkSystem;
use App\Livewire\Offices\Concerns\EditsFieldVisit;
use App\Livewire\Offices\Concerns\EditsOfficeNeed;
use App\Support\ListReturnUrl;
use App\Support\OfficeScope;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('مقر')]
class Create extends Component
{
    use WithFileUploads, EditsFieldVisit, EditsOfficeNeed;
    /**
     * أرقام الخطوات (هي ما في الرابط). تقريرا الزيارة خرجا من الفورم إلى صفحتين
     * مستقلتين بصلاحيتين مستقلتين عن `offices.edit` — App\Livewire\Offices\VisitReport.
     */
    public const STEP_BASIC     = 1;
    public const STEP_SERVICES  = 2;
    public const STEP_MEDIA     = 3;
    /** لمن يعدّل المقر وبعد حفظه — Concerns\EditsFieldVisit */
    public const STEP_FIELD_VISIT = 4;
    /** «احتياجات المقر» — زي الزيارة الميدانية (Concerns\EditsOfficeNeed، 2026-12-14) */
    public const STEP_OFFICE_NEEDS = 5;

    /** خيارات منسدلتي أيام العمل ونوع العدّاد — يتحقق الحفظ منها (`step1Validation`/`step2Validation`) */
    public const WORKING_DAYS = ['full_week', 'one_day', 'two_days', 'three_days', 'four_days', 'five_days'];
    public const METER_TYPES  = ['prepaid', 'invoice', 'entity_meter'];

    #[Url]
    public int $step = 1;
    #[Url]
    public ?int $office_id = null;
    public bool $isEditing = false;

    // Step 1 — Basic Info
    // FK select properties are intentionally untyped (not ?int): a select with an
    // empty <option value=""> sends "" which can't be assigned to a typed ?int and
    // trips Livewire's type guard. Untyped tolerates ""/numeric-string; saved via ?: null.
    // ⚠️ governorate_id هي بيانات المقر (تحدد مالكه) — لا يجب أبداً أن تكون #[Url].
    // وضعها في الـ URL يسرّب قيمة محافظة من رابط/snapshot قديم (نفس المفتاح فلتر في Index)
    // عبر wire:navigate فتظهر بيانات مقر تحت محافظة خاطئة وتُحفظ خارج نطاق المستخدم.
    public $governorate_id = null;
    public $parent_office_id = null;
    public string $name = '';
    public bool $is_vip = false;
    public string $head_name = '';
    public string $head_mobile = '';
    public string $established_at = '';
    public string $opened_at = '';
    public string $mechanization_at = '';
    public $type_id = null;
    public $location_description_id = null;
    public $work_system_id = null;
    public string $address = '';
    public string $google_maps_link = '';
    public string $floors_description = '';
    public $connection_type_id = null;
    public $working_hours_id = null;
    public string $working_days = '';
    public string $avg_daily_transactions = '';
    public $contractual_status_id = null;

    public string $office_area = '';
    public string $district_court = '';

    // Step 2 — Services & Equipment
    public $microfilm_option_id = null;
    public $disabilities_access_id = null;
    public $fire_safety_id = null;
    public $document_photocopying_service_id = null;
    public $buffet_service_id = null;
    public $cleanliness_contract_id = null;
    public string $Braille_sign_device = '';
    public string $queue_management_system = '';
    public string $surveillance_cameras = '';
    public string $payment_machine_count = '';
    public string $computers_count = '';
    public string $monitors_count = '';
    public string $scanners_count = '';
    public string $printers_count = '';
    public string $fingerprints_count = '';

    // Step 2 — extra
    public string $windows_count = '';
    public string $air_conditioners_count = '';
    public string $ups_count = '';
    public string $fire_extinguishers_count = '';
    public string $electricity_meter_type = '';
    public string $electricity_meter_debt = '';
    public string $water_meter_type = '';
    public string $water_meter_debt = '';

    // Step 2 — Broken devices (array of [device_type_id => int, count => int])
    public array $brokenDevices = [];

    // Step 4 — Statistics
    public array $transactionStats = []; // [year, value]
    public array $formSalesStats    = []; // [year, month, value]
    public array $folderSalesStats  = []; // [year, month, value]

    // Step 4 — Media uploads
    public array $newPhotos   = [];   // multiple photos, instant save
    public mixed $newVideo    = null;
    public mixed $newDocument = null;
     public array $newVideos    = [];
    public array $newDocuments = [];

    /**
     * ⚠️ `office_id` في الرابط (لاستئناف الإنشاء) فهو خاصية عامة، لكن لا عنصر في الواجهة يغيّره —
     *    تغييرُه من العميل بعد `mount()` (الذي فحص النطاق) هو كتابةٌ على مقرٍّ آخر برقمه، بياناتٍ ووسائط.
     */
    public function updatingOfficeId(): void
    {
        abort(403);
    }

    public function mount(?Office $office = null): void
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();

        if ($office) {
            abort_unless($user?->hasRole('super-admin') || $user?->can('offices.edit'), 403);
            $this->assertOfficeInScope($office);
            $this->isEditing = true;
            $this->office_id = $office->id;
            $this->loadOffice($office);
        } elseif ($this->office_id) {
            // Resuming a create session (e.g. browser back) — office already persisted
            $existing = Office::find($this->office_id);
            if ($existing) {
                abort_unless($user?->hasRole('super-admin') || $user?->can('offices.create') || $user?->can('offices.edit'), 403);
                $this->assertOfficeInScope($existing);
                $this->loadOffice($existing);
            } else {
                $this->office_id = null;
                abort_unless($user?->hasRole('super-admin') || $user?->can('offices.create'), 403);
            }
        } else {
            abort_unless($user?->hasRole('super-admin') || $user?->can('offices.create'), 403);
        }

        // الرابط قد يحمل خطوةً غير موجودة (رابط قديم كان فيه التقريران)، أو خطوةً بعد
        // الأولى لمقرٍّ لم يُحفظ بعد
        if (! $this->office_id || ! array_key_exists($this->step, $this->steps())) {
            $this->step = self::STEP_BASIC;
        }
        $this->enteredStep();
    }

    /** الخطوات: رقمها => عنوانها */
    public function steps(): array
    {
        return [
            self::STEP_BASIC    => __('home.step_1_label'),
            self::STEP_SERVICES => __('home.step_2_label'),
            self::STEP_MEDIA    => __('home.step_4_label'),
        ] + ($this->canEditFieldVisit() ? [self::STEP_FIELD_VISIT => __('home.fv_tab')] : [])
          + ($this->canEditOfficeNeed() ? [self::STEP_OFFICE_NEEDS => __('home.nd_tab')] : []);
    }

    /** ما تحتاجه الخطوة عند دخولها — الزيارة تُحمَّل من الداتابيز في كل دخول (ما غادرها حُفظ أو لم يتغيّر) */
    private function enteredStep(): void
    {
        if ($this->step === self::STEP_FIELD_VISIT) {
            $this->loadVisit();
        } elseif ($this->step === self::STEP_OFFICE_NEEDS) {
            $this->loadNeed();
        }
    }

    /** الخطوة الظاهرة التالية (+1) أو السابقة (-1)، أو null */
    private function adjacentStep(int $direction): ?int
    {
        $nums = array_keys($this->steps());
        $i    = array_search($this->step, $nums, true);

        return $i === false ? null : ($nums[$i + $direction] ?? null);
    }

    /**
     * يمنع المستخدم العادي من فتح/تعديل مقر خارج محافظاته (super-admin مستثنى).
     * حارس جانب الخادم — لا يكفي قصر الـ select على محافظات المستخدم في الواجهة.
     */
    private function assertOfficeInScope(Office $office): void
    {
        // المحافظة + قيد النوع/الوصف على الدور
        abort_unless(OfficeScope::allows(auth()->user(), $office), 403);
    }

    /** معرّفات محافظات المستخدم الحالي (فارغة لـ super-admin = بلا قيد). */
    private function allowedGovernorateIds(): array
    {
        return auth()->user()?->governorates()->pluck('id')->all() ?? [];
    }

    private function loadOffice(Office $office): void
    {
        // Step 1
        $this->governorate_id          = $office->governorate_id;
        $this->parent_office_id        = $office->parent_office_id;
        $this->name                    = $office->name ?? '';
        $this->is_vip                  = (bool) $office->is_vip;
        $this->head_name               = $office->head_name ?? '';
        $this->head_mobile             = $office->head_mobile ?? '';
        $this->established_at          = $office->established_at?->format('Y-m-d') ?? '';
        $this->opened_at               = $office->opened_at?->format('Y-m-d') ?? '';
        $this->mechanization_at        = $office->mechanization_at?->format('Y-m-d') ?? '';
        $this->type_id                 = $office->type_id;
        $this->location_description_id = $office->location_description_id;
        $this->work_system_id          = $office->work_system_id;
        $this->address                 = $office->address ?? '';
        $this->google_maps_link        = $office->google_maps_link ?? '';
        $this->floors_description      = $office->floors_description ?? '';
        $this->connection_type_id      = $office->connection_type_id;
        $this->working_hours_id        = $office->working_hours_id;
        $this->working_days            = $office->working_days ?? '';
        $this->avg_daily_transactions  = (string) ($office->avg_daily_transactions ?? '');
        $this->contractual_status_id   = $office->contractual_status_id;
        $this->office_area             = (string) ($office->office_area ?? '');
        $this->district_court          = $office->district_court ?? '';

        // Step 2
        $this->microfilm_option_id              = $office->microfilm_option_id;
        $this->disabilities_access_id           = $office->disabilities_access_id;
        $this->fire_safety_id                   = $office->fire_safety_id;
        $this->document_photocopying_service_id = $office->document_photocopying_service_id;
        $this->buffet_service_id                = $office->buffet_service_id;
        $this->cleanliness_contract_id          = $office->cleanliness_contract_id;
        $this->Braille_sign_device              = $office->Braille_sign_device ?? '';
        $this->queue_management_system          = $office->queue_management_system ?? '';
        $this->surveillance_cameras             = $office->surveillance_cameras ?? '';
        $this->payment_machine_count            = (string) ($office->payment_machine_count ?? '');
        $this->computers_count                  = (string) ($office->computers_count ?? '');
        $this->monitors_count                   = (string) ($office->monitors_count ?? '');
        $this->scanners_count                   = (string) ($office->scanners_count ?? '');
        $this->printers_count                   = (string) ($office->printers_count ?? '');
        $this->fingerprints_count               = (string) ($office->fingerprints_count ?? '');
        $this->windows_count                    = (string) ($office->windows_count ?? '');
        $this->air_conditioners_count           = (string) ($office->air_conditioners_count ?? '');
        $this->ups_count                        = (string) ($office->ups_count ?? '');
        $this->fire_extinguishers_count         = (string) ($office->fire_extinguishers_count ?? '');
        $this->electricity_meter_type           = $office->electricity_meter_type ?? '';
        $this->electricity_meter_debt           = $office->electricity_meter_debt ?? '';
        $this->water_meter_type                 = $office->water_meter_type ?? '';
        $this->water_meter_debt                 = $office->water_meter_debt ?? '';

        $this->brokenDevices = $office->brokenDevices()
            ->get()
            ->map(fn($d) => ['device_type_id' => $d->device_type_id, 'count' => $d->count])
            ->values()
            ->toArray();

        $stats = $office->statistics()->get();
        $this->transactionStats = $stats->where('stat_type_id', 1)
            ->map(fn($s) => ['year' => $s->year, 'value' => $s->value])
            ->values()->toArray();
        $this->formSalesStats = $stats->where('stat_type_id', 2)
            ->map(fn($s) => ['year' => $s->year, 'month' => $s->month, 'value' => $s->value])
            ->values()->toArray();
        $this->folderSalesStats = $stats->where('stat_type_id', 3)
            ->map(fn($s) => ['year' => $s->year, 'month' => $s->month, 'value' => $s->value])
            ->values()->toArray();
    }

    private function step1Validation(): void
    {
        // المستخدم العادي لا يستطيع حفظ مقر في محافظة خارج نطاقه (يمنع نقل المقر خارج رؤيته).
        $governorateRule = ['required', 'exists:governorates,id'];
        if (! auth()->user()?->hasRole('super-admin')) {
            $governorateRule[] = \Illuminate\Validation\Rule::in($this->allowedGovernorateIds());
        }

        $this->validate([
            'governorate_id'  => $governorateRule,
            'name'            => 'required|string|max:255',
            'head_name'       => 'nullable|string|max:255',
            'head_mobile'     => ['nullable', 'regex:/^01[0-9]{9}$/'],
            'type_id'         => 'required|exists:office_types,id',
            'location_description_id' => 'required|exists:location_descriptions,id',
            'working_hours_id' => 'nullable|exists:working_hours,id',
            // ⚠️ قيم المنسدلات تصل من العميل — قيمةٌ ليست من خياراتها كانت تُسقط الحفظ كله بخطأ قاعدة بيانات
            //    (`work_system_id = not_working` على السيرفر 2026-10-17 و10-25)
            'parent_office_id'      => ['nullable', Rule::exists(Office::class, 'id')],
            'work_system_id'        => ['nullable', Rule::exists(WorkSystem::class, 'id')],
            'connection_type_id'    => ['nullable', Rule::exists(ConnectionType::class, 'id')],
            'contractual_status_id' => ['nullable', Rule::exists(ContractualStatus::class, 'id')],
            'working_days'          => ['nullable', Rule::in(self::WORKING_DAYS)],
        ], [
            'governorate_id.required'   => 'يرجى اختيار المحافظة',
            'governorate_id.in'         => 'لا يمكنك حفظ مقر في محافظة خارج نطاقك',
            'name.required'             => 'يرجى إدخال اسم المقر',
            'head_mobile.regex'         => __('home.head_mobile_invalid'),
            'type_id.required'          => 'يرجى اختيار نوع المقر',
            'location_description_id.required' => 'يرجى اختيار وصف المقر',
        ]);

        // الدور المقيَّد بنوع/وصف لا يحفظ مقراً خارجهما — وإلا خرج المقر من رؤيته بعد الحفظ
        // (والمنسدلتان مضيّقتان، لكن القيمة تصل من العميل)
        if (! OfficeScope::allowsAttributes(auth()->user(), $this->type_id, $this->location_description_id)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'location_description_id' => __('home.office_scope_out_of_role'),
            ]);
        }
    }

    public function clearPhotos(): void    { $this->newPhotos   = []; }
    public function clearVideo(): void     { $this->newVideo    = null; }
    public function clearDocuments(): void { $this->newDocument = null; }

    public function uploadPhoto(): void
    {
        $this->validate(
            [
                'newPhotos'   => 'required|array',
                'newPhotos.*' => 'image|max:5120',
            ],
            [
                'newPhotos.required'  => 'يرجى اختيار صورة على الأقل',
                'newPhotos.*.image'   => 'يجب أن تكون الملفات صوراً',
                'newPhotos.*.max'     => 'الحد الأقصى لحجم الصورة 5 ميجا',
            ]
        );

        $existing  = OfficeMedia::where('office_id', $this->office_id)->where('type', 'photo')->count();
        $remaining = max(0, 10 - $existing);

        foreach (array_slice($this->newPhotos, 0, $remaining) as $photo) {
            $path = $photo->store("offices/{$this->office_id}/photos", 'public');
            OfficeMedia::create([
                'office_id'     => $this->office_id,
                'type'          => 'photo',
                'path'          => $path,
                'original_name' => $photo->getClientOriginalName(),
            ]);
        }

        $this->newPhotos = [];
        $this->dispatch('mediaUploaded');
    }

    public function uploadVideo(): void
    {
        $this->validate(
            ['newVideo' => 'required|mimetypes:video/mp4,video/avi,video/x-msvideo,video/quicktime,video/webm|max:102400'],
            ['newVideo.required' => 'يرجى اختيار فيديو', 'newVideo.mimetypes' => 'نوع الفيديو غير مدعوم (MP4, AVI, MOV فقط)', 'newVideo.max' => 'الحد الأقصى 100 ميجا']
        );

        $existing = OfficeMedia::where('office_id', $this->office_id)->where('type', 'video')->count();
        if ($existing >= 1) { return; }
        $path = $this->newVideo->store("offices/{$this->office_id}/videos", 'public');
        OfficeMedia::create(['office_id' => $this->office_id, 'type' => 'video', 'path' => $path, 'original_name' => $this->newVideo->getClientOriginalName()]);


        $this->newVideo = null;
        $this->dispatch('mediaUploaded');
    }

    public function uploadDocument(): void
    {
        $this->validate(
            ['newDocument' => 'required|mimes:pdf|max:10240'],
            ['newDocument.required' => 'يرجى اختيار ملف', 'newDocument.mimes' => 'يجب أن يكون الملف PDF', 'newDocument.max' => 'الحد الأقصى 10 ميجا']
        );
$existing = OfficeMedia::where('office_id', $this->office_id)->where('type', 'document')->count();
        if ($existing >= 1) { return; }
        $path = $this->newDocument->store("offices/{$this->office_id}/documents", 'public');
        OfficeMedia::create(['office_id' => $this->office_id, 'type' => 'document', 'path' => $path, 'original_name' => $this->newDocument->getClientOriginalName()]);

        $this->newDocument = null;
        $this->dispatch('mediaUploaded');
    }

    private function mediaValidation(): void
    {
        $existingCount = $this->office_id
            ? OfficeMedia::where('office_id', $this->office_id)->where('type', 'photo')->count()
            : 0;
        $remaining = max(0, 10 - $existingCount);

        $existingvideoCount = $this->office_id
            ? OfficeMedia::where('office_id', $this->office_id)->where('type', 'video')->count()
            : 0;
        $remainingvideo = max(0, 10 - $existingCount);

        $this->validate([
            'newPhotos'    => "array|max:{$remaining}",
            'newPhotos.*'  => 'image|max:5120',
            'newVideos'    => "array|max:{$remainingvideo}",
            'newVideo'     => 'nullable|mimetypes:video/mp4,video/avi,video/quicktime|max:102400',
            'newDocuments'   => 'array',
            'newDocuments.*' => 'mimes:pdf|max:10240',
        ], [
            'newPhotos.max'        => "الحد الأقصى {$remaining} صورة متبقية",
            'newPhotos.*.image'    => 'يجب أن تكون الملفات صوراً',
            'newPhotos.*.max'      => 'الحد الأقصى لحجم الصورة 5 ميجا',
            'newVideo.max'         => 'الحد الأقصى لحجم الفيديو 100 ميجا',
            'newDocuments.*.mimes' => 'يجب أن تكون الملفات بصيغة PDF',
            'newDocuments.*.max'   => 'الحد الأقصى لحجم الملف 10 ميجا',
        ]);
    }

    public function deleteMedia(int $id): void
    {
        $media = OfficeMedia::find($id);
        if ($media && $media->office_id === $this->office_id) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($media->path);
            $media->delete();
        }
    }

    private function step1Data(): array
    {
        return [
            'governorate_id'         => $this->governorate_id,
            'parent_office_id'       => $this->parent_office_id ?: null,
            'name'                   => $this->name,
            'is_vip'                 => $this->is_vip,
            'head_name'              => $this->head_name ?: null,
            'head_mobile'            => $this->head_mobile ?: null,
            'established_at'         => $this->established_at ?: null,
            'opened_at'              => $this->opened_at ?: null,
            'mechanization_at'       => $this->mechanization_at ?: null,
            'type_id'                => $this->type_id,
            'location_description_id' => $this->location_description_id ?: null,
            'work_system_id'         => $this->work_system_id ?: null,
            'address'                => $this->address ?: null,
            'google_maps_link'       => $this->google_maps_link ?: null,
            'floors_description'     => $this->floors_description ?: null,
            'connection_type_id'     => $this->connection_type_id ?: null,
            // «اختر» في المنسدلة = '' — يُحفظ NULL، وإلا رفضه MySQL فسقط الحفظ كله (السيرفر 2026-10-21)
            'working_hours_id'       => $this->working_hours_id ?: null,
            'working_days'           => $this->working_days ?: null,
            'avg_daily_transactions' => $this->avg_daily_transactions !== '' ? (int) $this->avg_daily_transactions : null,
            'contractual_status_id'  => $this->contractual_status_id ?: null,
            'office_area'            => $this->office_area !== '' ? (int) $this->office_area : null,
            'district_court'         => $this->district_court ?: null,
            'windows_count'          => $this->windows_count !== '' ? (int) $this->windows_count : null,
        ];
    }

    private function step2Data(): array
    {
        return [
            'microfilm_option_id'               => $this->microfilm_option_id ?: null,
            'disabilities_access_id'            => $this->disabilities_access_id ?: null,
            'fire_safety_id'                    => $this->fire_safety_id ?: null,
            'document_photocopying_service_id'  => $this->document_photocopying_service_id ?: null,
            'buffet_service_id'                 => $this->buffet_service_id ?: null,
            'cleanliness_contract_id'           => $this->cleanliness_contract_id ?: null,
            'Braille_sign_device'               => $this->Braille_sign_device ?: null,
            'queue_management_system'           => $this->queue_management_system ?: null,
            'surveillance_cameras'              => $this->surveillance_cameras ?: null,
            'payment_machine_count'             => $this->payment_machine_count !== '' ? (int) $this->payment_machine_count : null,
            'computers_count'                   => $this->computers_count !== '' ? (int) $this->computers_count : null,
            'monitors_count'                    => $this->monitors_count !== '' ? (int) $this->monitors_count : null,
            'scanners_count'                    => $this->scanners_count !== '' ? (int) $this->scanners_count : null,
            'printers_count'                    => $this->printers_count !== '' ? (int) $this->printers_count : null,
            'fingerprints_count'                => $this->fingerprints_count !== '' ? (int) $this->fingerprints_count : null,
            'air_conditioners_count'            => $this->air_conditioners_count !== '' ? (int) $this->air_conditioners_count : null,
            'ups_count'                         => $this->ups_count !== '' ? (int) $this->ups_count : null,
            'fire_extinguishers_count'          => $this->fire_extinguishers_count !== '' ? (int) $this->fire_extinguishers_count : null,
            'electricity_meter_type'            => $this->electricity_meter_type ?: null,
            'electricity_meter_debt'            => $this->electricity_meter_debt ?: null,
            'water_meter_type'                  => $this->water_meter_type ?: null,
            'water_meter_debt'                  => $this->water_meter_debt ?: null,
        ];
    }

    private function persistStep1(): void
    {
        if ($this->office_id) {
            // `office_id` خاصية في الرابط تصل من العميل — يُفحص المقر الحالي قبل الكتابة عليه
            $office = Office::find($this->office_id);
            if ($office) {
                $this->assertOfficeInScope($office);
                $office->update($this->step1Data());
            }
        } else {
            $office = Office::create($this->step1Data());
            $this->office_id = $office->id;
        }
    }

    /**
     * قيم منسدلات الخطوة الثانية من خياراتها وحدها. أعمدة الحالات نصّية فقيمةٌ غريبة
     * كانت تُحفظ **صامتةً** (لا خطأ قاعدة بيانات يكشفها كما في المعرّفات).
     */
    private function step2Validation(): void
    {
        $this->validate([
            'microfilm_option_id'              => ['nullable', Rule::exists(MicrofilmOption::class, 'id')],
            'disabilities_access_id'           => ['nullable', Rule::exists(DisabilitieAccess::class, 'id')],
            'fire_safety_id'                   => ['nullable', Rule::exists(FireSafety::class, 'id')],
            'document_photocopying_service_id' => ['nullable', Rule::exists(DocumentPhotocopyingService::class, 'id')],
            'buffet_service_id'                => ['nullable', Rule::exists(BuffetService::class, 'id')],
            'cleanliness_contract_id'          => ['nullable', Rule::exists(CleanlinessContract::class, 'id')],
            'Braille_sign_device'              => ['nullable', Rule::in(['available', 'not_available'])],
            'queue_management_system'          => ['nullable', Rule::in(['working', 'not_working', 'not_available'])],
            'surveillance_cameras'             => ['nullable', Rule::in(['available', 'not_available', 'broken'])],
            'electricity_meter_type'           => ['nullable', Rule::in(self::METER_TYPES)],
            'electricity_meter_debt'           => ['nullable', Rule::in(['yes', 'no'])],
            'water_meter_type'                 => ['nullable', Rule::in(self::METER_TYPES)],
            'water_meter_debt'                 => ['nullable', Rule::in(['yes', 'no'])],
        ]);
    }

    private function persistStep2(): void
    {
        $office = Office::find($this->office_id);
        if (! $office) {
            return;
        }
        $this->step2Validation();
        $this->assertOfficeInScope($office);
        $office->update($this->step2Data());

        OfficeBrokenDevice::where('office_id', $this->office_id)->delete();
        foreach ($this->brokenDevices as $row) {
            if (!empty($row['device_type_id']) && isset($row['count']) && (int) $row['count'] > 0) {
                OfficeBrokenDevice::create([
                    'office_id'      => $this->office_id,
                    'device_type_id' => $row['device_type_id'],
                    'count'          => (int) $row['count'],
                ]);
            }
        }
    }

    public function addTransactionStat(): void  { array_unshift($this->transactionStats,  ['year' => '', 'value' => '']); }
    public function removeTransactionStat(int $i): void { array_splice($this->transactionStats, $i, 1); }

    public function addFormSaleStat(): void     { array_unshift($this->formSalesStats,    ['year' => '', 'month' => '', 'value' => '']); }
    public function removeFormSaleStat(int $i): void { array_splice($this->formSalesStats, $i, 1); }

    public function addFolderSaleStat(): void   { array_unshift($this->folderSalesStats,  ['year' => '', 'month' => '', 'value' => '']); }
    public function removeFolderSaleStat(int $i): void { array_splice($this->folderSalesStats, $i, 1); }

    public function addBrokenDevice(): void
    {
        $this->brokenDevices[] = ['device_type_id' => '', 'count' => 1];
    }

    public function removeBrokenDevice(int $index): void
    {
        array_splice($this->brokenDevices, $index, 1);
    }

    private function persistMedia(): void
    {
        $this->mediaValidation();

        $existingPhotos = OfficeMedia::where('office_id', $this->office_id)->where('type', 'photo')->count();

        foreach ($this->newPhotos as $photo) {
            if ($existingPhotos >= 10) break;
            $path = $photo->store("offices/{$this->office_id}/photos", 'public');
            OfficeMedia::create(['office_id' => $this->office_id, 'type' => 'photo', 'path' => $path, 'original_name' => $photo->getClientOriginalName()]);
            $existingPhotos++;
        }

        if ($this->newVideo) {
            OfficeMedia::where('office_id', $this->office_id)->where('type', 'video')
                ->each(fn($m) => \Illuminate\Support\Facades\Storage::disk('public')->delete($m->path));
            OfficeMedia::where('office_id', $this->office_id)->where('type', 'video')->delete();
            $path = $this->newVideo->store("offices/{$this->office_id}/videos", 'public');
            OfficeMedia::create(['office_id' => $this->office_id, 'type' => 'video', 'path' => $path, 'original_name' => $this->newVideo->getClientOriginalName()]);
        }

        foreach ($this->newDocuments as $doc) {
            $path = $doc->store("offices/{$this->office_id}/documents", 'public');
            OfficeMedia::create(['office_id' => $this->office_id, 'type' => 'document', 'path' => $path, 'original_name' => $doc->getClientOriginalName()]);
        }

        $this->newPhotos    = [];
        $this->newVideo     = null;
        $this->newDocuments = [];
    }

    public function saveAndExit(): void
    {
        $this->step1Validation();
        $this->persistStep1();
        Flux::toast(variant: 'success', text: __('home.office_created'));
        $this->redirect(ListReturnUrl::back('offices.index'), navigate: true);
    }

    public function nextStep(): void
    {
        $next = $this->adjacentStep(1);
        if ($next === null) return;

        if ($this->step === self::STEP_BASIC) {
            $this->step1Validation();
            $this->persistStep1();
        } else {
            $this->saveCurrentStep();
        }
        $this->step = $next;
        $this->enteredStep();
    }

    public function prevStep(): void
    {
        $prev = $this->adjacentStep(-1);
        if ($prev === null) return;

        $this->saveCurrentStep();
        $this->step = $prev;
        $this->enteredStep();
    }

    /** بعد حفظ البيانات الأساسية تُفتح أي خطوة ظاهرة بلا ترتيب */
    public function goToStep(int $target): void
    {
        if (! $this->office_id || $target === $this->step || ! array_key_exists($target, $this->steps())) return;
        $this->saveCurrentStep();
        $this->step = $target;
        $this->enteredStep();
    }

    /**
     * ⚠️ خطوة الوسائط لا تحفظ شيئاً عند مغادرتها (الرفع فوري). كانت تستدعي حفظ
     *    الإحصائيات القديم الذي **يحذف كل إحصائيات المقر** ثم يعيد ثلاثة أنواع منها فقط —
     *    فكانت ضغطة «السابق» من الوسائط تمسح إحصائيات الشهر والسجل وقانوني ٩ و٢٧.
     */
    private function saveCurrentStep(): void
    {
        match($this->step) {
            self::STEP_SERVICES  => $this->persistStep2(),
            self::STEP_FIELD_VISIT => $this->persistVisit(),
            self::STEP_OFFICE_NEEDS => $this->persistNeed(),
            default => null,
        };
    }

    public function save(): void
    {
        // الزر الأخير يقع على آخر خطوة — الاحتياجات (أو الزيارة) حين تظهر
        $this->saveCurrentStep();
        Flux::toast(variant: 'success', text: __('home.office_created'));
        $this->redirect(ListReturnUrl::back('offices.index'), navigate: true);
    }

    public function render()
    {
        $user = auth()->user();
        $allowedTypeIds = OfficeScope::allowedTypeIds($user);
        $allowedDescIds = OfficeScope::allowedDescriptionIds($user);

        return view('livewire.offices.create', [
            'canView'             => $user?->hasRole('super-admin') || $user?->can('offices.view'),
            'steps'               => $this->steps(),
            'savedOffice'         => $this->office_id
                ? Office::with(['governorate:id,name', 'officeType:id,name'])->find($this->office_id, ['id', 'name', 'governorate_id', 'type_id'])
                : null,
            'governorates'        => $user?->hasRole('super-admin')
                ? Governorate::orderBy('order')->orderBy('id')->get()
                : auth()->user()->governorates()->orderBy('order')->orderBy('id')->get(),
            'mainOffices'         => Office::with('officeType')->whereNotNull('type_id')->orderBy('name')->get(),
            // الدور المقيَّد يرى ما يحقّ له حفظه وحده (والحارس الحقيقي في step1Validation)
            'types'               => OfficeType::when($allowedTypeIds !== null, fn ($q) => $q->whereIn('id', $allowedTypeIds))->orderBy('id')->get(),
            'locations'           => LocationDescription::when($allowedDescIds !== null, fn ($q) => $q->whereIn('id', $allowedDescIds))->orderBy('id')->get(),
            'workSystems'         => WorkSystem::orderBy('id')->get(),
            'connections'         => ConnectionType::orderBy('id')->get(),
            'workingHoursOptions' => WorkingHour::orderBy('id')->get(),
            'contractualStatuses' => ContractualStatus::orderBy('id')->get(),
            'microfilmOptions'             => MicrofilmOption::orderBy('id')->get(),
            'disabilitiesOptions'          => DisabilitieAccess::orderBy('id')->get(),
            'fireSafetyOptions'            => FireSafety::orderBy('id')->get(),
            'photocopyingOptions'          => DocumentPhotocopyingService::orderBy('id')->get(),
            'buffetOptions'               => BuffetService::orderBy('id')->get(),
            'cleanlinessContractOptions'  => CleanlinessContract::orderBy('id')->get(),
            'structuralConditions'        => StructuralCondition::orderBy('id')->get(),
            'deviceTypes'                 => DeviceType::orderBy('id')->get(),
            'existingMedia'               => $this->office_id
                ? OfficeMedia::where('office_id', $this->office_id)->get()->groupBy('type')
                : collect(),
        ]);
    }
}
