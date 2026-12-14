<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Store only hashed, expiring, one-time authentication challenges.
     * يخزن تحديات مصادقة مجزأة ومحدودة الصلاحية والاستخدام.
     */
    public function up(): void
    {
        Schema::create('user_auth_challenges', function (Blueprint $table): void {
            // Internal identifier for referencing one challenge lifecycle.
            // معرف داخلي للإشارة إلى دورة حياة تحدٍ واحد.
            $table->id();
            // The account this challenge authenticates or helps recover.
            // الحساب الذي يثبت التحدي هويته أو يساعد في استعادته.
            $table->unsignedBigInteger('user_id');
            // Optional destination used to deliver the code through an approved contact channel.
            // وجهة اختيارية لإرسال الرمز عبر قناة اتصال معتمدة.
            $table->unsignedBigInteger('user_contact_id')->nullable();
            // Restricts how the challenge may be used, such as verification or password recovery.
            // يحدد الغرض المسموح للتحدي مثل التحقق أو استعادة كلمة المرور.
            $table->string('purpose', 30);
            // Store only a keyed digest; the raw one-time code is never persisted.
            // نخزن ملخصاً مشفراً بمفتاح فقط ولا نحفظ رمز الاستخدام الواحد بصورته الخام.
            $table->char('token_hash', 64);
            // Expiration and consumption timestamps enforce the one-time validity window.
            // يفرض تاريخا الانتهاء والاستهلاك نافذة صلاحية التحدي واستخدامه مرة واحدة.
            $table->dateTime('expires_at', 6);
            $table->dateTime('consumed_at', 6)->nullable();
            // Failed checks are counted and capped to limit repeated guessing attempts.
            // تحصى المحاولات الفاشلة وتحدد بحد أقصى للحد من التخمين المتكرر.
            $table->unsignedSmallInteger('attempts');
            $table->unsignedSmallInteger('max_attempts');
            // Creation time supports ordering and operational audit queries.
            // يدعم وقت الإنشاء ترتيب التحديات واستعلامات المراجعة التشغيلية.
            $table->dateTime('created_at', 6);

            // Prevents collisions and makes a digest lookup unambiguous.
            // يمنع التصادم ويجعل البحث عن الملخص محدداً دون التباس.
            $table->unique('token_hash', 'auth_challenges_token_hash_unique');
            // Supports retrieving the newest challenges for an account and purpose.
            // يسرع استرجاع أحدث تحديات الحساب والغرض المحدد.
            $table->index(['user_id', 'purpose', 'created_at'], 'auth_challenges_user_purpose_created_index');
            $table->index('user_contact_id', 'auth_challenges_contact_index');
            $table->index('expires_at', 'auth_challenges_expiry_index');

            // Preserve parent records and prevent identity history from being detached by deletion or key changes.
            // يحافظ على السجلات الأصلية ويمنع فصل سجل الهوية بالحذف أو تغيير المفاتيح.
            $table->foreign('user_id', 'auth_challenges_user_id_foreign')
                ->references('id')->on('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreign('user_contact_id', 'auth_challenges_contact_id_foreign')
                ->references('id')->on('user_contacts')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });
    }

    /**
     * Refuse to erase challenge audit data through an automatic rollback.
     * يمنع التراجع الآلي محو سجل التحديات.
     */
    public function down(): void
    {
        throw new LogicException('Dropping user_auth_challenges requires an approved retention plan.');
    }
};
