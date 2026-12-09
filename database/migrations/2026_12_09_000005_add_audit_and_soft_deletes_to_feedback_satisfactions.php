<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «مدى رضائك بشكل عام» — صار كباقي كروت البوابة (محافظة ومقر وهاتف)، فيُحفظ معه الـIP والمتصفح
 * لمؤشرات التدقيق في اللوحة، وسلة المحذوفات (حذف جماعي يُسترجع منه) لشاشة نتائجه.
 * أعمدة nullable: الصفوف السابقة تبقى بلا IP ولا متصفح، فلا تدخل مؤشرات التدقيق.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback_satisfactions', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable()->after('phone');
            $table->text('user_agent')->nullable()->after('ip_address');
            $table->softDeletes();

            $table->index(['ip_address', 'office_id']);
        });
    }

    public function down(): void
    {
        Schema::table('feedback_satisfactions', function (Blueprint $table) {
            $table->dropIndex(['ip_address', 'office_id']);
            $table->dropSoftDeletes();
            $table->dropColumn(['ip_address', 'user_agent']);
        });
    }
};
