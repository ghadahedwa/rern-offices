<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تنبيهات «أُعيد فتحه» و«متأخر» المُرسَلة قبل فلتريهما كانت تفتح «آراء المواطنين» على «جديد»
 * (st=new) — والرأي المُعاد فتحه «قيد الإجراء» فلا يظهر هناك. تُوجَّه لفلتر نوعها كالجديدة.
 */
return new class extends Migration
{
    private const MAP = [
        'opinion_reopened' => 'reopened',
        'opinion_late'     => 'late',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('app_notifications')) {
            return;
        }

        foreach (self::MAP as $type => $filter) {
            DB::table('app_notifications')->where('type', $type)
                ->update(['url' => DB::raw("REPLACE(url, 'st=new', 'st={$filter}')")]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('app_notifications')) {
            return;
        }

        foreach (self::MAP as $type => $filter) {
            DB::table('app_notifications')->where('type', $type)
                ->update(['url' => DB::raw("REPLACE(url, 'st={$filter}', 'st=new')")]);
        }
    }
};
