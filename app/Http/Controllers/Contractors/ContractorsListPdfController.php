<?php

namespace App\Http\Controllers\Contractors;

use App\Http\Controllers\Controller;
use App\Models\Governorate;
use App\Models\Office;
use App\Models\OfficeType;
use App\Models\Profession;
use App\Support\ArabicText;
use App\Support\Contractors\ColumnPages;
use App\Support\Contractors\ContractorsListQuery;
use App\Support\PdfFonts;
use Illuminate\Http\Request;
use Mpdf\Mpdf;

/**
 * بيان العاملين بالتعاقد المطبوع — طلب م. محمد عبده 2026-12-14 («المحافظة واسم
 * المدخل، مسلسل عشان أعرف كل محافظة فيها إجمالي»).
 *
 * الصفوف من فلاتر الشاشة نفسها (`ContractorsListQuery`) — بالرابط فيُشارَك ويُحفظ.
 * مجمَّعة بمحافظة **آخر تسكين** (الحالي لمن على رأس العمل)، والمسلسل يبدأ من ١
 * في كل محافظة فآخر رقمٍ فيها عددها.
 *
 * ⚠️ الحارس `contractors.export` هنا لا في الشاشة وحدها: الرابط يُفتح منسوخاً.
 */
class ContractorsListPdfController extends Controller
{
    public const MAX_ROWS = 5000;

    /** أسطر العمود — مقيسةٌ بعدد صفحات الملف المبنيّ (`ContractorsListPdfTest`) لا مقدَّرة. */
    public const FIRST_PAGE_ROWS = 44;
    public const PAGE_ROWS = 48;

    public function __invoke(Request $request)
    {
        abort_unless($request->user()?->can('contractors.index') && $request->user()->can('contractors.export'), 403);

        $filters = ContractorsListQuery::fromInput($request->query());

        $contractors = $filters->query()
            ->with([
                'assignments' => fn ($q) => $q->orderByDesc('started_on')->orderByDesc('id'),
                'assignments.office:id,governorate_id',
                'assignments.office.governorate:id,name,order',
            ])
            ->limit(self::MAX_ROWS + 1)
            ->get(['contractors.id', 'contractors.name', 'contractors.profession_id']);

        $truncated = $contractors->count() > self::MAX_ROWS;
        $contractors = $contractors->take(self::MAX_ROWS);

        $groups = $contractors
            ->groupBy(fn ($c) => $c->assignments->first()?->office?->governorate?->id ?? 0)
            ->map(fn ($items, $govId) => [
                'governorate' => $items->first()->assignments->first()?->office?->governorate,
                'rows' => $items->sortBy(fn ($c) => ArabicText::normalize($c->name))->values(),
            ])
            // المحافظات بترتيب المصلحة، ومَن لا تسكين له آخراً
            ->sortBy(fn ($g) => [$g['governorate'] ? 0 : 1, $g['governorate']->order ?? 0, $g['governorate']->name ?? ''])
            ->values();

        // أقسام الصفات داخل كل محافظة (قرار المستخدمة: «المحافظة ثم الصفة») — إلا لصفةٍ واحدة، فاسمها في العنوان
        $bySection = count($filters->professionIds) !== 1;
        $professions = Profession::ordered()->get(['id', 'name']);
        $professionOrder = $professions->pluck('id')->flip();

        $data = [
            'groups'         => $groups,
            'pages'          => ColumnPages::build($groups->map(function ($g) use ($bySection, $professions, $professionOrder) {
                $title = $g['governorate']?->name ?? __('home.ct_list_pdf_no_assignment');
                $group = [
                    'title' => $title,
                    'total' => __('home.ct_list_pdf_gov_total', ['name' => $title]).': '.$g['rows']->count(),
                ];

                if (! $bySection) {
                    return $group + ['rows' => $g['rows']->map(fn ($c) => ['name' => $c->name])->all()];
                }

                return $group + ['sections' => $g['rows']
                    ->groupBy('profession_id')
                    ->sortBy(fn ($items, $id) => $professionOrder[$id] ?? PHP_INT_MAX)
                    ->map(function ($items, $id) use ($professions) {
                        $name = $professions->firstWhere('id', $id)?->name ?? '—';

                        return [
                            'title' => $name,
                            'rows'  => $items->map(fn ($c) => ['name' => $c->name])->values()->all(),
                            'total' => __('home.ct_list_pdf_gov_total', ['name' => $name]).': '.$items->count(),
                        ];
                    })->values()->all()];
            })->all(), self::FIRST_PAGE_ROWS, self::PAGE_ROWS),
            'total'          => $contractors->count(),
            'truncated'      => $truncated,
            'maxRows'        => self::MAX_ROWS,
            'filters'        => $this->describe($filters),
            'title'          => $this->title($filters),
            'generatedAt'    => now(),
            'logoBase64'     => $this->logoBase64(),
        ];

        ini_set('memory_limit', '512M');
        @set_time_limit(120);

        $mpdf = new Mpdf(PdfFonts::config() + [
            'mode'          => 'utf-8',
            'format'        => 'A4',
            'margin_top'    => 10,
            'margin_bottom' => 12,
            'margin_left'   => 12,
            'margin_right'  => 12,
            'tempDir'       => storage_path('mpdf'),
        ]);
        $mpdf->SetDirectionality('rtl');
        $mpdf->setFooter('{PAGENO} / {nbpg}');
        $mpdf->WriteHTML(view('print.contractors-list-pdf', $data)->render());

        return response($mpdf->Output('', 'S'), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="contractors-'.now()->format('Ymd-His').'.pdf"',
            'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'              => 'no-cache',
        ]);
    }

    /** العنوان يسمّي الصفة حين تُختار: «بيان مدخل بيانات بالمحافظات». */
    private function title(ContractorsListQuery $filters): string
    {
        $profession = $filters->professionIds
            ? Profession::whereIn('id', $filters->professionIds)->ordered()->pluck('name')->implode('، ')
            : null;

        return $profession
            ? __('home.ct_list_pdf_title_profession', ['profession' => $profession])
            : __('home.ct_list_pdf_title');
    }

    /** سطر الفلاتر المطبَّقة — بيانٌ بلا سياق فلتره رقمٌ بلا معنى. */
    private function describe(ContractorsListQuery $filters): array
    {
        $parts = [__('home.ct_worker_status') => match ($filters->status) {
            'ended' => __('home.ct_worker_status_ended'),
            'all'   => __('home.ct_worker_status_all'),
            default => __('home.ct_worker_status_active'),
        }];

        if ($filters->officeId) {
            $parts[__('home.ct_worker_office')] = Office::find($filters->officeId)?->name;
        } else {
            if ($filters->governorateId) {
                $parts[__('home.ct_worker_governorate')] = Governorate::find($filters->governorateId)?->name;
            }
            if ($filters->typeId) {
                $parts[__('home.ct_list_pdf_office_type')] = OfficeType::find($filters->typeId)?->name;
            }
        }

        if ($filters->professionIds) {
            $parts[__('home.ct_profession')] = Profession::whereIn('id', $filters->professionIds)->ordered()->pluck('name')->implode('، ');
        }

        if ($filters->search !== '') {
            $parts[__('home.search')] = $filters->search;
        }

        return array_filter($parts);
    }

    private function logoBase64(): ?string
    {
        $path = public_path('images/logo3.png');

        return file_exists($path)
            ? 'data:image/png;base64,'.base64_encode(file_get_contents($path))
            : null;
    }
}
