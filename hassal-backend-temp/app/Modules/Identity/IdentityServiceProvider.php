<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Application\Services\ContactNormalizer;
use App\Modules\Identity\Domain\Contracts\ContactVerificationSender;
use App\Modules\Identity\Domain\Contracts\PersonalAccessTokenIssuer;
use App\Modules\Identity\Domain\Contracts\SmsGateway;
use App\Modules\Identity\Infrastructure\Notifications\FakeContactVerificationSender;
use App\Modules\Identity\Infrastructure\Notifications\LaravelContactVerificationSender;
use App\Modules\Identity\Infrastructure\Tokens\SanctumTokenIssuer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies as TrustProxiesMiddleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use LogicException;

/** Registers Identity persistence resources and production safety policies.
 * يسجل موارد التخزين وسياسات الأمان التشغيلي الخاصة بوحدة Identity.
 */
class IdentityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Keep module migrations discoverable by Artisan without moving them into the root folder.
        // يتيح اكتشاف ترحيلات الوحدة عبر Artisan مع إبقائها في مسار Identity.
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        // Apply proxy trust only after Laravel has loaded config, avoiding early untrusted header decisions.
        // نطبق إعداد الوكلاء بعد تحميل إعدادات Laravel لتجنب قرارات مبكرة حول رؤوس غير موثوقة.
        TrustProxiesMiddleware::at(config('identity.trusted_proxies', []));
        TrustProxiesMiddleware::withHeaders(
            Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Fail closed if production lacks the dedicated secret or a shared cache driver.
        // نوقف التشغيل في الإنتاج عند غياب المفتاح المخصص أو Cache مشترك بين نسخ التطبيق.
        if ($this->app->environment('production')) {
            if (strlen((string) config('identity.challenge.hash_key')) < 32) {
                throw new LogicException('IDENTITY_CHALLENGE_HASH_KEY must contain at least 32 characters in production.');
            }

            if (strlen((string) config('idempotency.hash_key')) < 32) {
                throw new LogicException('IDEMPOTENCY_HASH_KEY must contain at least 32 characters in production.');
            }

            if (in_array(config('cache.default'), ['array', 'file', 'null'], true)) {
                throw new LogicException('Identity rate limiting requires a shared production cache store.');
            }
        }

        // Registration is also bounded by source address to protect the database and challenge delivery budget.
        // يخضع التسجيل أيضاً لحد عنوان المصدر لحماية قاعدة البيانات وميزانية إرسال التحديات.
        RateLimiter::for('identity-register', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip() ?? 'unknown'));

        // Login uses two independent counters: trusted source address and normalized, keyed identifier.
        // يستخدم الدخول عدادين مستقلين: عنوان المصدر الموثوق والمعرف المطبّع والمجزأ بمفتاح آمن.
        RateLimiter::for('identity-login', function (Request $request): array {
            $source = $request->ip() ?? 'unknown';
            $identifier = (string) $request->input('identifier', '');

            try {
                $identifier = app(ContactNormalizer::class)->normalize(substr($identifier, 0, 512))->value;
            } catch (InvalidArgumentException) {
                $identifier = 'invalid';
            }

            $identifierKey = self::hashIdentifierForRateLimit($identifier);

            return [
                Limit::perMinute(5)->by('identity-login:source:'.$source),
                Limit::perMinute(5)->by('identity-login:identifier:'.$identifierKey),
            ];
        });

        // Forgot-password limits cover source and normalized contact independently.
        // تغطي حدود استعادة كلمة المرور المصدر وجهة الاتصال المعيارية بصورة مستقلة.
        RateLimiter::for('identity-password-reset-request', function (Request $request): array {
            $source = $request->ip() ?? 'unknown';
            $identifier = (string) $request->input('identifier', '');

            try {
                $identifier = app(ContactNormalizer::class)->normalize(substr($identifier, 0, 512))->value;
            } catch (InvalidArgumentException) {
                $identifier = 'invalid';
            }

            $identifierKey = self::hashIdentifierForRateLimit($identifier);

            return [
                Limit::perMinutes(15, 10)->by('identity-password-reset-request:source:'.$source),
                Limit::perMinutes(15, 3)->by('identity-password-reset-request:identifier:'.$identifierKey),
            ];
        });

        // Reset attempts are bounded by source and normalized identifier before challenge lookup.
        // تحد محاولات إعادة التعيين حسب المصدر والمعرف المعياري قبل البحث عن التحدي.
        RateLimiter::for('identity-password-reset', function (Request $request): array {
            $source = $request->ip() ?? 'unknown';
            $identifier = (string) $request->input('identifier', '');

            try {
                $identifier = app(ContactNormalizer::class)->normalize(substr($identifier, 0, 512))->value;
            } catch (InvalidArgumentException) {
                $identifier = 'invalid';
            }

            $identifierKey = self::hashIdentifierForRateLimit($identifier);

            return [
                Limit::perMinutes(15, 10)->by('identity-password-reset:source:'.$source),
                Limit::perMinutes(15, 5)->by('identity-password-reset:identifier:'.$identifierKey),
            ];
        });

        // Change-password abuse is bounded by authenticated user and trusted source address.
        // تحد إساءة تغيير كلمة المرور بحسب المستخدم المصادق عليه وعنوان المصدر الموثوق.
        RateLimiter::for('identity-change-password', function (Request $request): array {
            $source = $request->ip() ?? 'unknown';
            $userId = (string) ($request->user()?->getAuthIdentifier() ?? 'anonymous');

            return [
                Limit::perMinutes(10, 5)->by('identity-change-password:user:'.$userId),
                Limit::perMinutes(10, 5)->by('identity-change-password:source:'.$source),
            ];
        });
    }

    public function register(): void
    {
        if ($this->app->environment(['local', 'testing'])) {
            $this->app->singleton(FakeContactVerificationSender::class);
        }

        $this->app->singleton(ContactVerificationSender::class, function ($app): ContactVerificationSender {
            if ($app->environment(['local', 'testing'])) {
                return $app->make(FakeContactVerificationSender::class);
            }

            // Resolve an approved, provider-neutral SMS transport only when a phone message is sent.
            // لا يُحل ناقل SMS المعتمد والمستقل عن المزود إلا عند إرسال رسالة هاتف.
            $smsGateway = $app->bound(SmsGateway::class)
                ? $app->make(SmsGateway::class)
                : null;

            return new LaravelContactVerificationSender($smsGateway);
        });

        $this->app->singleton(PersonalAccessTokenIssuer::class, SanctumTokenIssuer::class);
    }

    private static function hashIdentifierForRateLimit(string $identifier): string
    {
        $secret = (string) config('identity.challenge.hash_key');

        if (strlen($secret) < 32) {
            throw new LogicException('IDENTITY_CHALLENGE_HASH_KEY must contain at least 32 characters.');
        }

        return hash_hmac('sha256', $identifier, $secret);
    }
}
