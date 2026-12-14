<?php

namespace App\Modules\Identity\Domain\Models;

use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * The single authentication model for a natural person in HASSAL.
 * نموذج المصادقة الوحيد للشخص الطبيعي في حصّال.
 *
 * @use HasFactory<UserFactory>
 */
class User extends Authenticatable
{
    // Adds personal access token support for the single Identity user model.
    // يضيف دعم رموز الوصول الشخصية إلى نموذج المستخدم الوحيد في Identity.
    use HasApiTokens;

    // Connects this model to Laravel's user factory for deterministic tests and seeding.
    // يربط النموذج بمصنع المستخدمين لاستخدامه في الاختبارات والبذور المنضبطة.
    use HasFactory;

    // Enables Laravel notifications for account messages and verification workflows.
    // يتيح إشعارات Laravel لرسائل الحساب وتدفقات التحقق.
    use Notifiable;

    /**
     * Resolve the factory from the Identity module's owned database namespace.
     * يحدد مصنع المستخدمين من مساحة قاعدة البيانات التابعة لوحدة Identity.
     */
    protected static function newFactory(): Factory
    {
        return UserFactory::new();
    }

    // Only these profile fields may be assigned through ordinary mass-assignment operations.
    // هذه فقط حقول الملف الشخصي المسموح بتعيينها عبر الإسناد الجماعي المعتاد.
    protected $fillable = [
        'name',
        'email',
        'phone_e164',
    ];

    // Never expose password material or the session remember token in serialized responses.
    // لا نكشف بيانات كلمة المرور أو رمز تذكر الجلسة في المخرجات المحولة إلى نص.
    protected $hidden = [
        'password_hash',
        'remember_token',
    ];

    /** Return the password column Laravel's authentication provider must verify.
     * يحدد عمود كلمة المرور الذي يتحقق منه مزود المصادقة في Laravel.
     */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /** @return HasMany<UserContact, $this> */
    public function contacts(): HasMany
    {
        // A user may own multiple verified or pending email and phone destinations.
        // يمكن للمستخدم امتلاك عدة وجهات بريد وهاتف، سواء تحققت أم بقيت معلقة.
        return $this->hasMany(UserContact::class);
    }

    /** @return HasMany<UserAuthChallenge, $this> */
    public function challenges(): HasMany
    {
        // Challenges remain owned by their account for expiry, attempts, and audit history.
        // تبقى التحديات مرتبطة بحسابها لمتابعة الانتهاء والمحاولات وسجل المراجعة.
        return $this->hasMany(UserAuthChallenge::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            // Hydrate the account lifecycle value as its approved enum.
            // يحول حالة دورة حياة الحساب إلى التعداد المعتمد.
            'status' => UserStatus::class,
            // Use immutable date objects so callers cannot accidentally mutate stored timestamps.
            // يستخدم تواريخ غير قابلة للتغيير لمنع تعديل الطوابع الزمنية عرضياً.
            'verified_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            // Hash passwords on assignment while preserving Laravel's authentication contract.
            // يشفر كلمات المرور عند تعيينها مع الحفاظ على عقد المصادقة في Laravel.
            'password_hash' => 'hashed',
        ];
    }
}
