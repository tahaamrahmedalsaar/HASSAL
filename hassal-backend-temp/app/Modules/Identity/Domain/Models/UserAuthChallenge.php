<?php

namespace App\Modules\Identity\Domain\Models;

use App\Modules\Identity\Domain\Enums\AuthChallengePurpose;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hashed, expiring, single-use proof for an authentication workflow.
 * إثبات مجزأ ومحدود الصلاحية والاستخدام لتدفق مصادقة.
 */
class UserAuthChallenge extends Model
{
    // The table has no updated_at column because challenge records are append-oriented audit data.
    // لا يحتوي الجدول على updated_at لأن سجلات التحديات بيانات مراجعة تضاف عند الإنشاء.
    public const UPDATED_AT = null;

    // Map explicitly to the approved table and avoid inferred naming changes.
    // يربط النموذج صراحةً بالجدول المعتمد ويمنع تغير الاسم بالاستنتاج.
    protected $table = 'user_auth_challenges';

    // Prevent ordinary mass assignment; challenge attributes are set only by trusted module workflows.
    // يمنع الإسناد الجماعي المعتاد؛ ولا تضبط حقول التحدي إلا عبر تدفقات الوحدة الموثوقة.
    protected $guarded = ['*'];

    // Never include the verifier digest in serialized model output.
    // لا يضمّن ملخص التحقق في مخرجات النموذج المحولة إلى نص.
    protected $hidden = ['token_hash'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        // The account relation supports ownership checks and account-scoped challenge operations.
        // تدعم علاقة الحساب التحقق من الملكية وحصر عمليات التحدي ضمن الحساب.
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<UserContact, $this> */
    public function userContact(): BelongsTo
    {
        // The optional contact relation identifies the destination associated with this challenge.
        // تحدد علاقة الاتصال الاختيارية الوجهة المرتبطة بهذا التحدي.
        return $this->belongsTo(UserContact::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            // Decode the purpose into the small set of workflows the module explicitly supports.
            // يحول الغرض إلى مجموعة التدفقات المحدودة التي تدعمها الوحدة صراحةً.
            'purpose' => AuthChallengePurpose::class,
            // Use immutable timestamps for validity and consumption decisions.
            // يستخدم طوابع زمنية غير قابلة للتغيير لقرارات الصلاحية والاستهلاك.
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
        ];
    }
}
