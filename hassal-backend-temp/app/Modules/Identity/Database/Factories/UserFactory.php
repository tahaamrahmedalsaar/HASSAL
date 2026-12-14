<?php

namespace App\Modules\Identity\Database\Factories;

use App\Modules\Identity\Domain\Enums\UserStatus;
use App\Modules\Identity\Domain\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    // Point the factory at the module's user model instead of Laravel's default App\\User convention.
    // يربط المصنع بنموذج المستخدم داخل الوحدة بدلاً من اصطلاح Laravel الافتراضي App\\User.
    protected $model = User::class;

    /**
     * Cache the test password hash so related factory-created users share the same inexpensive hash.
     * يخزن ملخص كلمة مرور الاختبار مؤقتاً كي لا يعيد إنشاء الملخص المكلف لكل مستخدم مصنع.
     */
    protected static ?string $password;

    /**
     * Define a pending-verification account with safe, unique synthetic profile data.
     * يعرّف حساباً بانتظار التحقق وبيانات ملف تجريبية فريدة وآمنة.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'public_id' => (string) Str::ulid(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone_e164' => null,
            'password_hash' => static::$password ??= Hash::make('password'),
            'status' => UserStatus::PendingVerification,
            'verified_at' => null,
            'last_login_at' => null,
        ];
    }

    /**
     * Keep the account in the pending-verification state.
     * يبقي الحساب في حالة انتظار التحقق.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'verified_at' => null,
            'status' => UserStatus::PendingVerification,
        ]);
    }
    public function verified(): static
    {
        return $this->state(fn (array $attributes) => [
            'verified_at' => now(),
            'status' => UserStatus::Active,
        ]);
    }
}
