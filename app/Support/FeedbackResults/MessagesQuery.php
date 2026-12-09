<?php

namespace App\Support\FeedbackResults;

use App\Models\FeedbackMessage;
use App\Models\User;
use App\Support\ArabicText;
use Illuminate\Database\Eloquent\Builder;

/**
 * استعلام رسائل نوعٍ بعينه — مصدر واحد للشاشة والحذف الجماعي (والتصدير لاحقاً).
 */
final class MessagesQuery
{
    public const SORTABLE = ['created_at'];

    /**
     * فلاتر اللوحة كما تنطبق على نوعٍ بعينه — كما تطبّقها شاشته: النوع بلا مقر بلا محافظة
     * ولا مقر، والهوية الإلزامية بلا فلتر هوية (وإلا صار «المجهول» صفراً دائماً).
     */
    public static function filtersFor(string $type, FeedbackFilterSet $filters): FeedbackFilterSet
    {
        $config = FeedbackMessage::config($type);
        $withOffice = (bool) $config['office'];

        return new FeedbackFilterSet(
            $withOffice ? $filters->governorateId : '',
            $withOffice ? $filters->officeId : '',
            $filters->from,
            $filters->to,
            $config['identity'] === 'required' ? '' : $filters->identity,
        );
    }

    public static function build(
        string $type,
        FeedbackFilterSet $filters,
        ?User $user = null,
        string $search = '',
        bool $trashed = false,
        bool $scoped = true,
        bool $inText = false,
    ): Builder {
        $query = FeedbackMessage::query()->ofType($type);

        if ($trashed) {
            $query->onlyTrashed();
        }

        // $scoped = false لأفكار التطوير في «آراء المواطنين»: بلا مقر ولا محافظة، فنطاق المحافظات
        // يُسقط كل صفوفها عمّن ليس سوبر أدمن. والفحص (من يرى التاب) في FeedbackAccess قبل الاستدعاء.
        return $filters->apply($scoped ? FeedbackScope::apply($query, $user) : $query)
            ->when(trim($search) !== '', function ($q) use ($search, $inText) {
                $term = trim($search);
                $norm = ArabicText::normalize($term);
                $q->where(function ($sub) use ($term, $norm, $inText) {
                    $sub->whereRaw(ArabicText::sqlNormalize('name').' LIKE ?', ["%{$norm}%"])
                        ->orWhereRaw(ArabicText::sqlNormalize('employee_name').' LIKE ?', ["%{$norm}%"])
                        ->when($inText, fn ($s) => $s->orWhereRaw(ArabicText::sqlNormalize('body').' LIKE ?', ["%{$norm}%"]))   // $inText: «آراء المواطنين» وحدها
                        ->orWhere('national_id', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%");
                });
            });
    }
}
