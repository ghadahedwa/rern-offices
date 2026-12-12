<?php

namespace App\Livewire\FeedbackResults\Concerns;

use App\Models\Governorate;
use App\Models\Office;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\FeedbackResults\FeedbackFilterSet;
use App\Support\ArabicText;
use App\Support\FeedbackResults\FeedbackScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * الفلاتر المشتركة لشاشات نتائج بوابة رأي المواطن (محافظة / مقر / فترة).
 * مربوطة بالـ URL حتى تبقى الحالة عند المشاركة أو الرجوع.
 *
 * التطبيق الفعلي للفلترة في App\Support\FeedbackResults\FeedbackFilterSet،
 * والـ trait يبنيه من خصائص المكوّن — عشان كنترولرات التصدير (خارج Livewire)
 * تفلتر بنفس الكود بالضبط، فلا يخرج الملف بأرقام تخالف الشاشة.
 *
 * ملاحظة نطاق: الفلاتر تضيّق النطاق ولا توسّعه — الحدّ الأعلى لما يراه المستخدم
 * يفرضه FeedbackScope داخل كلاسات الاستعلام، فقيمة `gov` مدسوسة في الرابط
 * لا تُخرج صفاً واحداً خارج محافظاته.
 */
trait WithFeedbackFilters
{
    #[Url(as: 'gov', except: '')]
    public string $governorate_id = '';

    #[Url(as: 'office', except: '')]
    public string $office_id = '';

    #[Url(as: 'from', except: '')]
    public string $from = '';

    #[Url(as: 'to', except: '')]
    public string $to = '';

    /** معرَّف / مجهول — يُفحص بالقائمة البيضاء داخل FeedbackFilterSet. */
    #[Url(as: 'identity', except: '')]
    public string $identity = '';

    /**
     * بحث داخل منسدلتي المحافظة والمقر — لا في الرابط: أداة تضييق للقائمة لا فلتر للصفوف.
     * والمقر بعد المحافظة دائماً (أسماء المقرات تتكرر بين المحافظات).
     */
    public string $governorateSearch = '';

    public string $officeSearch = '';

    /** الاختيار يمسح بحث منسدلته — فتُفتح المرة التالية على القائمة كاملة. */
    public function updatedGovernorateId(): void
    {
        $this->office_id = '';
        $this->governorateSearch = '';
        $this->officeSearch = '';
        $this->afterFilterChange();
    }

    public function updatedOfficeId(): void
    {
        $this->officeSearch = '';
        $this->afterFilterChange();
    }

    public function updatedFrom(): void
    {
        $this->afterFilterChange();
    }

    public function updatedTo(): void
    {
        $this->afterFilterChange();
    }

    public function updatedIdentity(): void
    {
        $this->afterFilterChange();
    }

    /** فلتر الهوية يظهر في الشاشات ذات الآراء — شاشة المرفوضات تُعيد تعريفها false. */
    public function showsIdentityFilter(): bool
    {
        return true;
    }

    /** منسدلتا المحافظة والمقر — تُخفيهما شاشة رسائلٍ بلا مقر (فكرة التطوير): كل صفوفها بلا محافظة. */
    public function showsOfficeFilters(): bool
    {
        return true;
    }

    /** اختصارات الفترة الجاهزة. */
    public const PERIODS = ['this_month', 'last_3_months', 'this_year'];

    /**
     * نفس القائمة كدالة — القوالب لا تستطيع قراءة ثابت trait مباشرة
     * (PHP 8.2+ يمنع Trait::CONST خارج الكلاس المستخدِم).
     */
    public function periodOptions(): array
    {
        return self::PERIODS;
    }

    /** يضبط from/to من اختصار جاهز؛ الضغط على المفعّل يلغيه. */
    public function setPeriod(string $key): void
    {
        if ($this->activePeriod() === $key) {
            $this->from = $this->to = '';
            $this->afterFilterChange();

            return;
        }

        $now = CarbonImmutable::now();

        [$from, $to] = match ($key) {
            'this_month'    => [$now->startOfMonth(), $now],
            'last_3_months' => [$now->subMonths(3), $now],
            'this_year'     => [$now->startOfYear(), $now],
            default         => [null, null],
        };

        $this->from = $from?->toDateString() ?? '';
        $this->to   = $to?->toDateString() ?? '';
        $this->afterFilterChange();
    }

    /** أي اختصار مطابق للفترة الحالية (لتمييز الزر المفعّل)؛ null لو الفترة مخصّصة. */
    public function activePeriod(): ?string
    {
        foreach (self::PERIODS as $key) {
            $now = CarbonImmutable::now();
            [$from, $to] = match ($key) {
                'this_month'    => [$now->startOfMonth(), $now],
                'last_3_months' => [$now->subMonths(3), $now],
                'this_year'     => [$now->startOfYear(), $now],
            };

            if ($this->from === $from->toDateString() && $this->to === $to->toDateString()) {
                return $key;
            }
        }

        return null;
    }

    public function resetFilters(): void
    {
        $this->reset('governorate_id', 'office_id', 'from', 'to', 'identity', 'governorateSearch', 'officeSearch');
        $this->afterFilterChange();
    }

    /** هل في فلتر مفعّل حالياً؟ (لإظهار زر إعادة الضبط) */
    public function hasActiveFilters(): bool
    {
        return $this->governorate_id !== '' || $this->office_id !== ''
            || $this->from !== '' || $this->to !== ''
            || ($this->showsIdentityFilter() && $this->filterSet()->identity !== '');
    }

    /** فلاترٌ تخصّ الشاشة فوق المشتركة والبحث (أسماء خصائص) — يعيد تعريفها المكوّن. */
    protected function screenFilters(): array
    {
        return [];
    }

    /**
     * هل ضيّق المستخدم النتائج بفلترٍ أو بحث؟ يفرّق في الجدول الفاضي بين «لا بيانات أصلاً»
     * و«الفلتر لم يطابق» (دليل التصميم: الجدول الفاضي يقول السبب ويعطي زرّاً يحلّه).
     */
    public function isNarrowed(): bool
    {
        if ($this->hasActiveFilters()) {
            return true;
        }

        foreach ($this->narrowingProperties() as $property) {
            if (trim((string) $this->{$property}) !== '') {
                return true;
            }
        }

        return false;
    }

    /** زرّ الجدول الفاضي: يمسح الفلاتر المشتركة وفلاتر الشاشة والبحث معاً. */
    public function clearNarrowing(): void
    {
        $this->resetFilters();
        $this->reset(...$this->narrowingProperties());
        $this->afterFilterChange();
    }

    private function narrowingProperties(): array
    {
        return array_merge(property_exists($this, 'search') ? ['search'] : [], $this->screenFilters());
    }

    /** الصفحات ذات الـ pagination ترجع للصفحة الأولى عند تغيّر الفلتر. */
    protected function afterFilterChange(): void
    {
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    /** الفلاتر الحالية ككائن مستقل — يشاركه المكوّن مع كنترولرات التصدير. */
    public function filterSet(): FeedbackFilterSet
    {
        // ⚠️ المنسدلتان المخفيتان لا تُطبَّقان — `?gov=` من رابطٍ منسوخ كان يُفرغ شاشة أفكار التطوير
        $withOffice = $this->showsOfficeFilters();

        return new FeedbackFilterSet(
            $withOffice ? $this->governorate_id : '',
            $withOffice && $this->showsOfficeSelect() ? $this->office_id : '',
            $this->from,
            $this->to,
            $this->showsIdentityFilter() ? $this->identity : '',
            $withOffice ? $this->pickedOfficeIds() : [],
        );
    }

    /** منسدلة المقر الواحد (تتبع المحافظة) — يعطّلها تقرير يختار مقراتٍ متعددة بمنتقٍ مستقل. */
    public function showsOfficeSelect(): bool
    {
        return true;
    }

    /** مقراتٌ متعددة مختارة (للشاشة التي تعرض المنتقي المتعدد) — الافتراضي بلا قيد. */
    protected function pickedOfficeIds(): array
    {
        return [];
    }

    /**
     * يطبّق فلاتر المحافظة/المقر/الفترة على أي استعلام فيه
     * الأعمدة office_id / created_at (والمحافظة عبر filterByGovernorate).
     */
    protected function applyFilters(Builder $query): Builder
    {
        return $this->filterSet()->apply(
            $this->applyScope($query),
            fn ($q) => $this->filterByGovernorate($q),
        );
    }

    /** فلترة الفترة وحدها (لجدول لا تنطبق عليه بقية الفلاتر كما هي). */
    protected function applyDateRange(Builder $query): Builder
    {
        return $this->filterSet()->applyDateRange($query);
    }

    /** التاريخ يأتي من الـ URL فقد يكون تالفاً — نتجاهله بدل الانهيار. */
    protected function parsedDate(string $value): ?CarbonImmutable
    {
        return FeedbackFilterSet::parse($value);
    }

    /**
     * فلترة المحافظة — الافتراضي على العمود المخزَّن (التقييمات/المقترحات).
     * جدول المحاولات المرفوضة ليس فيه العمود، فيتجاوزها المكوّن عبر علاقة المقر.
     */
    protected function filterByGovernorate(Builder $query): Builder
    {
        return $query->where('governorate_id', $this->governorate_id);
    }

    /**
     * نطاق رؤية المستخدم — يفوّض لـ FeedbackScope حتى تسري نفس الفلترة
     * على الشاشة وعلى الملف المصدَّر معاً.
     */
    protected function applyScope(Builder $query): Builder
    {
        return FeedbackScope::apply($query, Auth::user());
    }

    /** محافظات المستخدم — null لبلا حدّ (super-admin). تُقرأ مرة في الطلب. */
    protected function scopedGovernorateIds(): ?array
    {
        return FeedbackAccess::governorateIds(Auth::user());
    }

    /** قائمة المحافظات في الفلتر = ما يراه المستخدم فعلاً، لا كل المحافظات. */
    #[Computed]
    public function governorateOptions()
    {
        $allowed = $this->scopedGovernorateIds();

        return $this->searchOptions(
            Governorate::when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed)),
            $this->governorateSearch,
            $this->governorate_id,
        )->orderBy('order')->orderBy('name')->get(['id', 'name']);
    }

    /**
     * يضيّق منسدلةً ببحثٍ عربي مطبَّع (ArabicText). ⚠️ **المختار يبقى ظاهراً ولو لم
     * يطابق** — وإلا اختفى من المنسدلة فبدا الفلتر مُلغى وهو ما زال يفلتر الصفوف.
     */
    private function searchOptions(Builder $query, string $search, string $selected): Builder
    {
        $term = ArabicText::normalize($search);

        return $query->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
            ->whereRaw(ArabicText::sqlNormalize('name').' LIKE ?', ['%'.$term.'%'])
            ->when(ctype_digit($selected), fn ($s) => $s->orWhere('id', (int) $selected))));
    }

    /**
     * مقرات المحافظة المختارة — كل المقرات لا العامة فقط، لأن رأياً قديماً
     * قد يكون معلّقاً على مقر تغيّر نوعه لاحقاً فيلزم أن يظل قابلاً للفلترة.
     *
     * ⚠️ مقيَّدة بنطاق المستخدم أيضاً: `?gov=` يأتي من الـURL، فبلا هذا القيد
     *    يقرأ مَن يعدّل الرابط أسماء مقرات محافظة ليست له (الأرقام مفلترة
     *    بـFeedbackScope، لكن القائمة نفسها كانت ستُبنى بلا قيد).
     */
    #[Computed]
    public function officeOptions()
    {
        if ($this->governorate_id === '') {
            return collect();
        }

        $allowed = $this->scopedGovernorateIds();

        if ($allowed !== null && ! in_array((int) $this->governorate_id, $allowed, true)) {
            return collect();
        }

        // المحذوفة حذفاً ناعماً في آخر القائمة بوسمها — لتبقى آراؤها قابلة للفلترة
        return $this->searchOptions(
            Office::withTrashed()->where('governorate_id', $this->governorate_id),
            $this->officeSearch,
            $this->office_id,
        )->orderByRaw('deleted_at IS NOT NULL')->orderBy('name')->get(['id', 'name', 'deleted_at'])
            ->each(function (Office $o) {
                if ($o->trashed()) {
                    $o->name .= ' ('.__('home.fr_deleted_office').')';
                }
            });
    }
}
