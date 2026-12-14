<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create normalized contact channels with explicit referential actions.
     * ينشئ قنوات اتصال موحدة مع سياسات مرجعية صريحة.
     */
    public function up(): void
    {
        Schema::create('user_contacts', function (Blueprint $table): void {
            // Surrogate key used by relations and challenge records.
            // مفتاح داخلي تستخدمه العلاقات وسجلات التحديات.
            $table->id();
            // Owner account; a foreign key below prevents orphan contacts.
            // الحساب المالك؛ ويمنع المفتاح الخارجي أدناه بقاء جهة اتصال بلا مستخدم.
            $table->unsignedBigInteger('user_id');
            // Distinguishes supported channels such as email and phone.
            // يحدد قناة الاتصال المدعومة مثل البريد أو الهاتف.
            $table->string('type', 20);
            // Holds the normalized address or E.164 phone value used for delivery.
            // يحتوي عنواناً موحداً أو رقماً بصيغة E.164 لاستخدامه في الإرسال.
            $table->string('value', 254);
            // Marks the preferred contact channel for workflows that need one destination.
            // يحدد قناة الاتصال المفضلة للتدفقات التي تحتاج وجهة واحدة.
            $table->boolean('is_primary');
            // Null means unverified; a timestamp records when ownership was confirmed.
            // تعني القيمة الفارغة أن القناة غير متحققة، ويسجل التاريخ وقت إثبات ملكيتها.
            $table->dateTime('verified_at', 6)->nullable();
            // Creation and modification timestamps support auditing and normal Eloquent behavior.
            // يدعم تاريخا الإنشاء والتعديل المراجعة وسلوك Eloquent المعتاد.
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);

            // The same normalized destination cannot be claimed twice for the same channel type.
            // يمنع تكرار الوجهة الموحدة ضمن نوع قناة الاتصال نفسه.
            $table->unique(['type', 'value'], 'user_contacts_type_value_unique');
            // Supports listing a user's contacts and filtering their preferred channel efficiently.
            // يسرع استرجاع قنوات المستخدم وتحديد قناته المفضلة.
            $table->index('user_id', 'user_contacts_user_id_index');
            $table->index(['user_id', 'is_primary'], 'user_contacts_user_primary_index');
            // Restrict deletion and key changes so contact history cannot be detached silently.
            // يمنع الحذف وتغيير المفتاح فصل سجل الاتصال عن مالكه بصمت.
            $table->foreign('user_id', 'user_contacts_user_id_foreign')
                ->references('id')->on('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });
    }

    /**
     * Refuse to drop contact history through an automatic rollback.
     * يمنع التراجع الآلي حذف سجل قنوات الاتصال.
     */
    public function down(): void
    {
        throw new LogicException('Dropping user_contacts requires an approved data-preservation plan.');
    }
};
