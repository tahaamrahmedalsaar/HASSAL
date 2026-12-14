<?php

namespace App\Modules\Identity\Domain\Models;

use App\Modules\Identity\Domain\Enums\UserContactType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A normalized contact channel owned by one user.
 * قناة اتصال موحدة يملكها مستخدم واحد.
 */
class UserContact extends Model
{
    // Explicit table mapping keeps the model name independent from the approved plural table name.
    // يثبت اسم الجدول صراحةً ليفصل اسم النموذج عن صيغة الجمع المعتمدة للجدول.
    protected $table = 'user_contacts';

    // The owning user is assigned through the relationship; callers may edit only contact details.
    // يحدد المستخدم المالك عبر العلاقة، ويسمح للمستدعي بتعديل تفاصيل الاتصال فقط.
    protected $fillable = [
        'type',
        'value',
        'is_primary',
        'verified_at',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        // Each contact belongs to exactly one account, enforced again by the database foreign key.
        // تنتمي كل قناة اتصال إلى حساب واحد، ويؤكد المفتاح الخارجي ذلك على مستوى قاعدة البيانات.
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            // Restrict contact types to the module's approved channel values.
            // يقيد أنواع الاتصال بقيم القنوات المعتمدة في الوحدة.
            'type' => UserContactType::class,
            // Treat the primary-channel flag as a boolean in PHP.
            // يتعامل مع علامة القناة الأساسية كقيمة منطقية في PHP.
            'is_primary' => 'boolean',
            // Keep verification time immutable when read by application code.
            // يحافظ على وقت التحقق غير قابل للتغيير عند قراءته في التطبيق.
            'verified_at' => 'immutable_datetime',
        ];
    }
}
