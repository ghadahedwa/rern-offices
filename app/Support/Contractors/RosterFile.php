<?php

namespace App\Support\Contractors;

use App\Models\AttendanceDay;
use App\Models\AttendanceReview;
use App\Models\Contractor;
use App\Models\ContractorAssignment;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\Profession;
use App\Rules\EgyptianNationalId;
use App\Support\ArabicDigits;
use App\Support\ArabicText;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * ملف «تحديث بيانات العاملين» لمحافظة — طلب م. محمد عبده 2026-12-15.
 *
 * ينزل **معبّأً بعاملي المحافظة الحاليين** (الاسم · الرقم القومي · الموبايل · المقر · الصفة)،
 * فتراجعه المحافظة وتضيف وتحذف، ثم يُرفع **فيحلّ محلّ عاملي المحافظة كلهم**: يُحذف
 * القديم ويُسجَّل ما في الملف وحده (قرار المستخدمة — البرنامج لم يُطبَّق واقعياً بعد،
 * والسيرفر بلا حضور مسجَّل وقت القرار).
 *
 * ⚠️ **«عاملو المحافظة» = مَن آخر تسكينٍ له في مقرٍّ منها** (المفتوح أولاً) — نفس قاعدة
 *    بيان العاملين المطبوع. فمَن نُقل إلى محافظةٍ أخرى لا يُحذف بملف الأولى.
 * ⚠️ **الملف كلّه أو لا شيء**: صفٌّ واحد خاطئ يرفض الاستبدال — حذف القديم وتسجيل نصف
 *    الجديد أسوأ من بقاء القديم. **والملف بلا صفوف مرفوض** (كان سيمحو المحافظة).
 * ⚠️ **الحضور والمراجعات مرتبطة بالعامل بـmorph بلا مفتاح أجنبي** فتُحذف صراحةً معه،
 *    وإلا بقيت صفوفاً يتيمة. والمعاينة تعرض عددها بالأحمر.
 * ⚠️ **الملف يُعاد قراءته عند الحفظ** — لا يُحفظ ما عاش في حالة المكوّن بين طلبين.
 */
class RosterFile
{
    public const KIND = 'contractors-roster';

    public const VERSION = '1';

    /** صفوفٌ فارغة بعد العاملين الحاليين للإضافة. */
    public const EXTRA_ROWS = 200;

    /** رأس كل عمود ← مفتاحه. القراءة بالرأس لا بالموضع. */
    public const HEADERS = [
        'name'        => 'اسم العامل',
        'national_id' => 'الرقم القومي',
        'phone'       => 'رقم الموبايل',
        'office'      => 'المقر',
        'profession'  => 'الصفة',
    ];

    public const PHONE_PATTERN = '/^01[0125]\d{8}$/';

    private const SHEET_DATA       = 'العاملون';
    private const SHEET_LISTS      = 'القوائم';
    private const OFFICE_RANGE     = 'RosterOffices';
    private const PROFESSION_RANGE = 'RosterProfessions';

    /** @param  Collection<int, Office>  $offices مقرات المحافظة (بالنطاق) */
    public function __construct(
        private Governorate $governorate,
        private Collection $offices,
    ) {}

    public function filename(): string
    {
        return 'تحديث بيانات العاملين - '.$this->governorate->name.'.xlsx';
    }

    // ── عاملو المحافظة الحاليون ──────────────────────────────

    /**
     * عاملو المحافظة: آخر تسكينٍ لهم (المفتوح أولاً، ثم الأحدث بدءاً) في مقرٍّ منها.
     *
     * @return Collection<int, Contractor> مع `roster_office` (اسم المقر)
     */
    public function currentContractors(): Collection
    {
        $officeIds = Office::withTrashed()->where('governorate_id', $this->governorate->id)->pluck('id')->all();

        if ($officeIds === []) {
            return collect();
        }

        $candidates = ContractorAssignment::whereIn('office_id', $officeIds)->distinct()->pluck('contractor_id');

        $latest = ContractorAssignment::whereIn('contractor_id', $candidates)
            ->orderBy('started_on')->orderBy('id')
            ->get()
            ->groupBy('contractor_id')
            ->map(fn (Collection $list) => $list->whereNull('ended_on')->last() ?? $list->last())
            ->filter(fn (ContractorAssignment $a) => in_array($a->office_id, $officeIds, true));

        $names = Office::withTrashed()->whereIn('id', $latest->pluck('office_id')->unique())->pluck('name', 'id');

        return Contractor::with('profession')
            ->whereIn('id', $latest->keys())
            ->get()
            ->each(fn (Contractor $c) => $c->setAttribute('roster_office', $names[$latest[$c->id]->office_id] ?? ''))
            ->sortBy([['roster_office', 'asc'], ['name', 'asc']])
            ->values();
    }

    /** @param  array<int,int>  $ids */
    public static function attendanceCount(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        return AttendanceDay::where('attendable_type', Contractor::class)->whereIn('attendable_id', $ids)->count()
            + AttendanceReview::where('attendable_type', Contractor::class)->whereIn('attendable_id', $ids)->count();
    }

    // ── البناء ──────────────────────────────────────────────

    public function saveTo(string $path): string
    {
        $spreadsheet = $this->build();

        (new Xlsx($spreadsheet))->save($path);

        // ⚠️ مراجع PhpSpreadsheet الدائرية — بلا هذا تبقى المصنّفات في الذاكرة
        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    public function build(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SHEET_DATA);
        $sheet->setRightToLeft(true);

        $professions = $this->writeListsSheet($spreadsheet);
        $this->writeHeader($sheet);

        $current = $this->currentContractors();
        $line    = 2;

        foreach ($current as $contractor) {
            $sheet->setCellValue([1, $line], $contractor->name);
            $sheet->setCellValueExplicit([2, $line], (string) $contractor->national_id, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit([3, $line], (string) $contractor->phone, DataType::TYPE_STRING);
            $sheet->setCellValue([4, $line], $contractor->roster_office);
            $sheet->setCellValue([5, $line], $contractor->profession?->name ?? '');
            $line++;
        }

        $last = $line - 1 + self::EXTRA_ROWS;

        // الصفة الافتراضية في الصفوف الفارغة — القارئ يقيس الفراغ بغيرها
        $default = $this->defaultProfession($professions);

        if ($default !== null) {
            for ($row = $line; $row <= $last; $row++) {
                $sheet->setCellValue([5, $row], $default->name);
            }
        }

        // ⚠️ نصّي قبل الكتابة: الرقم القومي ١٤ رقماً يصير 2.9E+13، والموبايل يفقد صفره
        $sheet->getStyle('B2:C'.$last)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('A2:E'.$last)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        if ($this->offices->isNotEmpty()) {
            $this->addListValidation($sheet, 'D2:D'.$last, self::OFFICE_RANGE, 'مقر غير معروف', 'اختر مقراً من القائمة المنسدلة.');
        }

        $this->addListValidation($sheet, 'E2:E'.$last, self::PROFESSION_RANGE, 'صفة غير معروفة', 'اختر صفة من القائمة المنسدلة.');

        $spreadsheet->setActiveSheetIndex(0);
        $sheet->setSelectedCell('A2');

        return $spreadsheet;
    }

    private function writeHeader(Worksheet $sheet): void
    {
        $col = 1;

        foreach (self::HEADERS as $title) {
            $sheet->setCellValue([$col++, 1], $title);
        }

        $sheet->getStyle('A1:E1')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 12],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C9A847']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'B8962E']]],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->getColumnDimension('A')->setWidth(32);
        $sheet->getColumnDimension('B')->setWidth(18);
        $sheet->getColumnDimension('C')->setWidth(16);
        $sheet->getColumnDimension('D')->setWidth(55);
        $sheet->getColumnDimension('E')->setWidth(16);
        $sheet->freezePane('A2');

        $sheet->getComment('B1')->getText()->createTextRun('١٤ رقماً — اختياري، والمكتوب يُفحص.');
        $sheet->getComment('C1')->getText()->createTextRun('١١ رقماً يبدأ بـ010 أو 011 أو 012 أو 015 — إلزامي.');
        $sheet->getComment('D1')->getText()->createTextRun('اختر المقر من القائمة المنسدلة.');
        $sheet->getComment('E1')->getText()->createTextRun('اختر الصفة من القائمة المنسدلة.');
    }

    /** الورقة المخفية: المقرات (A) · الصفات (B) · البصمة (D). @return Collection<int, Profession> */
    private function writeListsSheet(Spreadsheet $spreadsheet): Collection
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle(self::SHEET_LISTS);
        $sheet->setRightToLeft(true);

        foreach ($this->offices->values() as $i => $office) {
            $sheet->setCellValue([1, $i + 1], $office->name);
        }

        $professions = Profession::selectable()->ordered()->get();

        foreach ($professions->values() as $i => $profession) {
            $sheet->setCellValue([2, $i + 1], $profession->name);
        }

        $sheet->setCellValue('D1', self::KIND);
        $sheet->setCellValue('D2', self::VERSION);
        $sheet->setCellValue('D3', (string) $this->governorate->id);
        $sheet->setCellValue('D4', $this->governorate->name);

        $sheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        $spreadsheet->addNamedRange(new NamedRange(self::OFFICE_RANGE, $sheet, '$A$1:$A$'.max(1, $this->offices->count())));
        $spreadsheet->addNamedRange(new NamedRange(self::PROFESSION_RANGE, $sheet, '$B$1:$B$'.max(1, $professions->count())));

        return $professions;
    }

    /** ⚠️ من نطاقٍ مسمّى: القائمة المضمّنة محدودة بـ٢٥٥ حرفاً وأسماء المقرات طويلة. */
    private function addListValidation(Worksheet $sheet, string $range, string $named, string $title, string $error): void
    {
        $validation = $sheet->getCell(explode(':', $range)[0])->getDataValidation();

        $validation->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank(true)
            ->setShowErrorMessage(true)
            ->setShowDropDown(true)
            ->setErrorTitle($title)
            ->setError($error)
            ->setFormula1('='.$named);

        $sheet->setDataValidation($range, clone $validation);
    }

    /** الأساسية بـ`is_system` لا بأول الترتيب (قاعدة الاستيراد نفسها). */
    private function defaultProfession(Collection $professions): ?Profession
    {
        return $professions->firstWhere('is_system', true) ?? $professions->first();
    }

    // ── القراءة ─────────────────────────────────────────────

    /**
     * يقرأ الملف ويفحصه — بلا حفظ.
     *
     * @return array{error: ?string, rows: array<int, array>, current: array<int,int>}
     *   `error` خطأ في الملف كله (ليس ملف المحافظة · بلا صفوف) · `rows` الصفوف بحالتها
     *   · `current` معرّفات عاملي المحافظة الحاليين (مَن سيُحذف).
     */
    public function parse(string $path): array
    {
        $result = ['error' => null, 'rows' => [], 'current' => []];

        try {
            $spreadsheet = IOFactory::load($path);
        } catch (\Throwable) {
            return ['error' => __('home.ct_roster_err_not_roster')] + $result;
        }

        $lists = $spreadsheet->getSheetByName(self::SHEET_LISTS);

        if (! $lists || $this->text($lists, 'D1') !== self::KIND) {
            $spreadsheet->disconnectWorksheets();

            return ['error' => __('home.ct_roster_err_not_roster')] + $result;
        }

        if ($this->text($lists, 'D3') !== (string) $this->governorate->id) {
            // ⚠️ الاسم يُقرأ قبل فصل الأوراق — بعده لا خلايا
            $name = $this->text($lists, 'D4');
            $spreadsheet->disconnectWorksheets();

            return ['error' => __('home.ct_roster_err_other_governorate', ['name' => $name])] + $result;
        }

        $sheet   = $spreadsheet->getSheet(0);
        $columns = $this->mapColumns($sheet);

        if (count($columns) < count(self::HEADERS)) {
            $spreadsheet->disconnectWorksheets();

            return ['error' => __('home.ct_roster_err_headers')] + $result;
        }

        $raw = [];

        for ($line = 2, $max = $sheet->getHighestDataRow(); $line <= $max; $line++) {
            $values = [];

            foreach ($columns as $key => $letter) {
                $values[$key] = $this->text($sheet, $letter.$line);
            }

            // ⚠️ الفراغ يُقاس بغير الصفة — الصفوف الفارغة تأتي بالصفة الافتراضية
            if ($values['name'] === '' && $values['national_id'] === '' && $values['phone'] === '' && $values['office'] === '') {
                continue;
            }

            $raw[$line] = $values;
        }

        $spreadsheet->disconnectWorksheets();

        $current = $this->currentContractors();
        $result['current'] = $current->pluck('id')->all();

        if ($raw === []) {
            return ['error' => __('home.ct_roster_err_empty')] + $result;
        }

        $result['rows'] = $this->evaluate($raw, $current);

        return $result;
    }

    /** @param  array<int, array<string,string>>  $raw */
    private function evaluate(array $raw, Collection $current): array
    {
        $officesByName = $this->offices->keyBy(fn ($o) => ArabicText::normalize($o->name));

        // الصفات المتاحة + ما يحمله عاملو المحافظة الآن (المعطَّلة تبقى على أصحابها)
        $professions = Profession::selectable()->ordered()->get()
            ->merge($current->pluck('profession')->filter())
            ->unique('id');
        $professionsByName = $professions->keyBy(fn ($p) => ArabicText::normalize($p->name));
        $default           = $this->defaultProfession(Profession::selectable()->ordered()->get());

        $rows = [];

        foreach ($raw as $line => $v) {
            $nid   = preg_replace('/\D+/', '', ArabicDigits::toLatin($v['national_id'])) ?? '';
            $phone = preg_replace('/\D+/', '', ArabicDigits::toLatin($v['phone'])) ?? '';

            $row = [
                'line'          => $line,
                'name'          => preg_replace('/\s+/u', ' ', $v['name']),
                'national_id'   => $nid,
                'phone'         => $phone,
                'office'        => $v['office'],
                'office_id'     => null,
                'profession'    => $v['profession'],
                'profession_id' => null,
                'errors'        => [],
            ];

            if ($row['name'] === '') {
                $row['errors'][] = __('home.ct_import_row_no_name');
            }

            // الرقم القومي اختياري (قرار المستخدمة 2026-12-15) — والمكتوب يُفحص
            if ($nid !== '') {
                $check = Validator::make(['n' => $nid], ['n' => [new EgyptianNationalId()]]);

                if ($check->fails()) {
                    $row['errors'][] = $check->errors()->first('n');
                }
            }

            if ($phone === '') {
                $row['errors'][] = __('home.ct_roster_row_no_phone');
            } elseif (! preg_match(self::PHONE_PATTERN, $phone)) {
                $row['errors'][] = __('home.ct_roster_row_bad_phone');
            }

            if ($v['office'] === '') {
                $row['errors'][] = __('home.ct_import_row_no_office');
            } elseif ($office = $officesByName->get(ArabicText::normalize($v['office']))) {
                $row['office_id'] = $office->id;
                $row['office']    = $office->name;
            } else {
                $row['errors'][] = __('home.ct_import_row_unknown_office');
            }

            if ($v['profession'] === '') {
                $row['profession']    = $default?->name ?? '';
                $row['profession_id'] = $default?->id;
            } elseif ($p = $professionsByName->get(ArabicText::normalize($v['profession']))) {
                $row['profession']    = $p->name;
                $row['profession_id'] = $p->id;
            } else {
                $row['errors'][] = __('home.ct_import_row_unknown_profession');
            }

            $rows[] = $row;
        }

        // ⚠️ الرقم القومي مكرَّر داخل الملف — الصفّان كلاهما خطأ ليُرى الاثنان
        $byNid = collect($rows)->filter(fn ($r) => $r['national_id'] !== '')->groupBy('national_id');

        foreach ($rows as &$row) {
            $same = $byNid->get($row['national_id']);

            if ($same && $same->count() > 1) {
                $others = $same->pluck('line')->reject(fn ($l) => $l === $row['line'])->implode('، ');
                $row['errors'][] = __('home.ct_roster_row_nid_repeated', ['lines' => $others]);
            }
        }
        unset($row);

        // ⚠️ ومسجَّل لعاملٍ لن يُحذف (محافظةٌ أخرى) — القيد الفريد كان سيُسقط الحفظ كله
        $taken = Contractor::whereIn('national_id', $byNid->keys())
            ->whereNotIn('id', $current->pluck('id'))
            ->with('currentAssignment.office.governorate')
            ->get()
            ->keyBy('national_id');

        foreach ($rows as &$row) {
            if ($other = $taken->get($row['national_id'])) {
                $row['errors'][] = __('home.ct_roster_row_nid_elsewhere', [
                    'name' => $other->name,
                    'gov'  => $other->currentAssignment?->office?->governorate?->name ?? '—',
                ]);
            }
        }
        unset($row);

        return $rows;
    }

    /** @return array<string, string> مفتاح ← حرف العمود */
    private function mapColumns(Worksheet $sheet): array
    {
        $wanted = collect(self::HEADERS)->map(fn ($t) => ArabicText::normalize($t))->flip();
        $found  = [];

        foreach (range('A', 'J') as $letter) {
            $key = $wanted->get(ArabicText::normalize($this->text($sheet, $letter.'1')));

            if ($key !== null && ! isset($found[$key])) {
                $found[$key] = $letter;
            }
        }

        return $found;
    }

    /** ⚠️ رقمٌ في خلية عامة (لُصق) يُقرأ بكل أرقامه لا بصيغة 2.9E+13. */
    private function text(Worksheet $sheet, string $coordinate): string
    {
        $value = $sheet->getCell($coordinate)->getValue();

        if (is_int($value) || (is_float($value) && floor($value) === $value)) {
            return sprintf('%.0f', $value);
        }

        return trim((string) $sheet->getCell($coordinate)->getFormattedValue());
    }

    // ── الاستبدال ───────────────────────────────────────────

    /**
     * يحذف عاملي المحافظة الحاليين (بحضورهم ومراجعاتهم وتسكيناتهم) ويسجّل صفوف الملف.
     *
     * ⚠️ يُستدعى بصفوفٍ بلا أخطاء فقط، والحاليون يُعاد حسابهم هنا داخل المعاملة.
     *
     * @param  array<int, array>  $rows
     * @return array{deleted:int, created:int}
     */
    public function replace(array $rows, string $startedOn): array
    {
        return DB::transaction(function () use ($rows, $startedOn) {
            // قفلٌ على صفّ المحافظة: رفعان متزامنان لا يتداخلان
            Governorate::whereKey($this->governorate->id)->lockForUpdate()->first();

            $ids = $this->currentContractors()->pluck('id')->all();

            if ($ids !== []) {
                AttendanceDay::where('attendable_type', Contractor::class)->whereIn('attendable_id', $ids)->delete();
                AttendanceReview::where('attendable_type', Contractor::class)->whereIn('attendable_id', $ids)->delete();
                ContractorAssignment::whereIn('contractor_id', $ids)->delete();
                Contractor::whereIn('id', $ids)->delete();
            }

            foreach ($rows as $row) {
                $contractor = Contractor::create([
                    'name'          => $row['name'],
                    // ⚠️ الفارغ NULL لا '' — القيد الفريد يرفض نصّين فارغين
                    'national_id'   => $row['national_id'] !== '' ? $row['national_id'] : null,
                    'phone'         => $row['phone'],
                    'profession_id' => $row['profession_id'],
                ]);

                $contractor->assignments()->create([
                    'office_id'  => $row['office_id'],
                    'started_on' => $startedOn,
                ]);
            }

            return ['deleted' => count($ids), 'created' => count($rows)];
        });
    }
}
