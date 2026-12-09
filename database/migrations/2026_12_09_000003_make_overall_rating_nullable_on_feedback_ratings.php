<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «التقييم العام» خرج من فورم «تقييم الخدمة» (2026-12-09) — صار كارت «مدى رضائك بشكل عام» وحده.
 * العمود يصير nullable: التقييمات القديمة تبقى بقيمها، والجديدة بلا قيمة (المتوسطات تتجاهل NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback_ratings', function (Blueprint $table) {
            $table->unsignedTinyInteger('overall_rating')->nullable()->change();
        });
    }

    public function down(): void
    {
        // لا يُرجَع NOT NULL على صفوف بلا قيمة — تُملأ بـ٣ (منتصف السلّم) قبل الإرجاع
        DB::table('feedback_ratings')->whereNull('overall_rating')->update(['overall_rating' => 3]);

        Schema::table('feedback_ratings', function (Blueprint $table) {
            $table->unsignedTinyInteger('overall_rating')->nullable(false)->change();
        });
    }
};
