<?php

namespace App\Support\Contractors;

/**
 * توزيع بيانٍ مجمَّع (عنوان مجموعة · أسطر · إجمالي) على صفحات — **كل مجموعةٍ كتلةٌ
 * بعرض الصفحة وأسماؤها نصفان متقابلان** (طلب المستخدمة 2026-12-14: العمودان على
 * الصفحة كلها كالجريدة «يلخبط»؛ المطلوب شمال القاهرة أول الصفحة، ثم ١٠٣–١٢٧ في
 * الصفحة التالية قصاد بعض، ثم تبدأ جنوب القاهرة).
 *
 * داخل الكتلة: النصف الأيمن أول الأسماء والأيسر باقيها، فالقراءة من فوق لتحت ثم
 * العمود التالي. والمجموعة التي لا تسعها الصفحة تُقسم كتلاً: كلُّ كتلةٍ في صفحتها
 * نصفان متقابلان، والتالية بعنوانها «(تابع)» والترقيم متصل.
 *
 * ⚠️ **لماذا لا `<columns>` في mpdf**: الجدول داخل الأعمدة يُسقطه («Undefined array
 *    key 0» في `BaseWriter::endPage`). فالصفحة جدولٌ مسطَّح بعددٍ ثابت من الأسطر،
 *    **وكل سطرٍ ارتفاعه سطرٌ واحد** (`nowrap` في القالب) وإلا فاضت الصفحة.
 */
class ColumnPages
{
    /**
     * @param  array<int, array{title: string, rows: array<int, mixed>, total: string}>  $groups
     * @return array<int, array<int, array>> صفحات؛ لكلٍّ أسطرها:
     *         head (title · continued) · pair (right · left: [n, row] أو null) · total (text) · gap
     */
    public static function build(array $groups, int $firstPageRows, int $otherPageRows): array
    {
        $pages = [];
        $page = [];
        $capacity = $firstPageRows;

        $newPage = function () use (&$pages, &$page, &$capacity, $otherPageRows) {
            $pages[] = $page;
            $page = [];
            $capacity = $otherPageRows;
        };

        foreach ($groups as $group) {
            $rows = array_values($group['rows']);
            $offset = 0;
            $continued = false;

            do {
                // فاصلٌ بين محافظتين، ثم العنوان مع سطرٍ واحد على الأقل تحته — وإلا صفحةٌ جديدة.
                // ⚠️ الفاصل يُحسب سطراً: لا يُضاف إلا إن بقي بعده مكانٌ للعنوان وسطر
                $gap = $page !== [] && $page[array_key_last($page)]['type'] === 'total' ? 1 : 0;
                if ($capacity - count($page) - $gap < 2) {
                    $newPage();
                } elseif ($gap) {
                    $page[] = ['type' => 'gap'];
                }
                $free = $capacity - count($page);

                $remaining = count($rows) - $offset;
                $allLines = (int) ceil($remaining / 2);

                if ($allLines + 2 <= $free) {
                    $take = $remaining;              // الباقي كله + الإجمالي
                } else {
                    $take = min($remaining, ($free - 1) * 2);
                    // الباقي يسع السطور لا الإجمالي: يُترك اسمان للصفحة التالية فيلحقهما الإجمالي
                    if ($take === $remaining) {
                        $take = max(1, $remaining - 2);
                    }
                }

                $page[] = ['type' => 'head', 'title' => $group['title'], 'continued' => $continued];

                $half = (int) ceil($take / 2);
                for ($i = 0; $i < $half; $i++) {
                    $r = $offset + $i;
                    $l = $offset + $half + $i;
                    $page[] = [
                        'type'  => 'pair',
                        'right' => [$r + 1, $rows[$r]],
                        'left'  => ($half + $i) < $take ? [$l + 1, $rows[$l]] : null,
                    ];
                }

                $offset += $take;
                $continued = true;

                if ($offset >= count($rows)) {
                    $page[] = ['type' => 'total', 'text' => $group['total']];
                } else {
                    $newPage();
                }
            } while ($offset < count($rows));
        }

        if ($page !== []) {
            $pages[] = $page;
        }

        return $pages;
    }
}
