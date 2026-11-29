<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * معاملات البوابة — ما يظهر للمواطن في كارت «المستندات المطلوبة».
 *
 * الخانات نصٌّ حرّ كما يأتي في ملف العميل (قرار المستخدمة): المستندات و«خلي بالك»
 * تُلصق بسطورها وترقيمها، والفروع جملة («كافة فروع التوثيق») لا قائمة اختيارات.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('number')->nullable();   // رقم الملف (٠١ · ٠٢…) — ترتيب العرض
            $table->string('name');
            $table->text('service')->nullable();                   // «الخدمة:» سطر يشرح المعاملة
            $table->text('documents');
            $table->text('notes')->nullable();                     // «خلي بالك»
            $table->string('branches');
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->index(['is_visible', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_transactions');
    }
};
