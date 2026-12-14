<?php

namespace App\Support\Contractors;

/**
 * توزيع بيانٍ مجمَّع على صفحات — **كل مجموعةٍ (محافظة) كتلةٌ بعرض الصفحة وأسماؤها
 * نصفان متقابلان** (طلب المستخدمة 2026-12-14: العمودان على الصفحة كلها كالجريدة
 * «يلخبط»؛ المطلوب شمال القاهرة أول الصفحة، ثم ١٠٣–١٢٧ في الصفحة التالية قصاد
 * بعض، ثم تبدأ جنوب القاهرة).
 *
 * والمجموعة أقسامٌ اختيارية (الصفات — «المحافظة ثم الصفة» بقرارها): لكل قسمٍ عنوانٌ
 * فرعي ومسلسلٌ من ١ وإجمالي، ثم إجمالي المجموعة. وبلا أقسام (صفةٌ واحدة) لا عنوان فرعي.
 *
 * داخل الكتلة: النصف الأيمن أول الأسماء والأيسر باقيها. وما لا تسعه الصفحة يكمل في
 * التالية بعنوانه «(تابع)» (والعنوان الفرعي كذلك) والترقيم متصل، ونصفاه متقابلان.
 *
 * ⚠️ **لماذا لا `<columns>` في mpdf**: الجدول داخل الأعمدة يُسقطه («Undefined array
 *    key 0» في `BaseWriter::endPage`). فالصفحة جدولٌ مسطَّح بعددٍ ثابت من الأسطر،
 *    **وكل سطرٍ ارتفاعه سطرٌ واحد** (`nowrap` في القالب) وإلا فاضت الصفحة.
 */
class ColumnPages
{
    /**
     * @param  array<int, array{title: string, total: string, rows?: array, sections?: array<int, array{title: string, rows: array, total: string}>}>  $groups
     *         `rows` لمجموعةٍ بلا أقسام، أو `sections` لأقسامها
     * @return array<int, array<int, array>> صفحات؛ لكلٍّ أسطرها:
     *         head (title · continued) · sub (title · continued) · pair (right · left: [n, row] أو null)
     *         · subtotal (text) · total (text) · gap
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
        $free = function () use (&$page, &$capacity) {
            return $capacity - count($page);
        };

        foreach ($groups as $group) {
            $titled = isset($group['sections']);
            $sections = $titled
                ? array_values($group['sections'])
                : [['title' => null, 'rows' => $group['rows'], 'total' => null]];

            // فاصلٌ بين مجموعتين، ثم العنوان مع ما يلزم تحته (عنوان القسم + سطر) — وإلا صفحةٌ جديدة.
            // ⚠️ الفاصل يُحسب سطراً: لا يُضاف إلا إن بقي بعده مكانٌ لما يليه
            $need = $titled ? 3 : 2;
            $gap = $page !== [] && $page[array_key_last($page)]['type'] === 'total' ? 1 : 0;
            if ($free() - $gap < $need) {
                $newPage();
            } elseif ($gap) {
                $page[] = ['type' => 'gap'];
            }
            $page[] = ['type' => 'head', 'title' => $group['title'], 'continued' => false];

            foreach ($sections as $si => $section) {
                $rows = array_values($section['rows']);
                $last = $si === array_key_last($sections);

                // عنوان القسم مع سطرٍ تحته — لا يقع وحيداً آخر الصفحة
                if ($titled) {
                    if ($free() < 2) {
                        $newPage();
                        $page[] = ['type' => 'head', 'title' => $group['title'], 'continued' => true];
                    }
                    $page[] = ['type' => 'sub', 'title' => $section['title'], 'continued' => false];
                }

                // ما يلي الأسماء: إجمالي القسم · وإجمالي المجموعة بعد آخر قسم
                $tail = ($titled ? 1 : 0) + ($last ? 1 : 0);
                $offset = 0;

                while ($offset < count($rows)) {
                    $remaining = count($rows) - $offset;

                    if ((int) ceil($remaining / 2) + $tail <= $free()) {
                        $take = $remaining;
                    } else {
                        $take = min($remaining, $free() * 2);
                        // الأسماء تسعها والإجماليات لا: يُترك اسمان للصفحة التالية فتلحقهما الإجماليات
                        if ($take === $remaining) {
                            $take = max(1, $remaining - 2);
                        }
                    }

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

                    if ($offset < count($rows)) {
                        $newPage();
                        $page[] = ['type' => 'head', 'title' => $group['title'], 'continued' => true];
                        if ($titled) {
                            $page[] = ['type' => 'sub', 'title' => $section['title'], 'continued' => true];
                        }
                    }
                }

                // ⚠️ الإجماليات لا تفيض: ما لم يسعه الحساب أعلاه (اسمٌ واحد متبقٍّ) يُرحَّل بعنوانه
                $needed = ($titled ? 1 : 0) + ($last ? 1 : 0);
                if ($free() < $needed) {
                    $newPage();
                    $page[] = ['type' => 'head', 'title' => $group['title'], 'continued' => true];
                }
                if ($titled) {
                    $page[] = ['type' => 'subtotal', 'text' => $section['total']];
                }
            }

            $page[] = ['type' => 'total', 'text' => $group['total']];
        }

        if ($page !== []) {
            $pages[] = $page;
        }

        return $pages;
    }
}
