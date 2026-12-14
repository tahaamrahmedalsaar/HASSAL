<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Align Laravel's existing users table with the approved Identity schema.
     * توحّد هذه الترحيلة جدول users الموجود مع مخطط Identity دون إنشاء جدول بديل.
     */
    public function up(): void
    {
        // Read preconditions directly so Laravel's --pretend mode still checks the real MySQL schema.
        // نقرأ الشروط مباشرة كي يفحص --pretend مخطط MySQL الحقيقي دون تسجيل استعلامات القراءة كـ SQL ترحيلي.
        // Resolve the active connection so the safety audit targets the same database as this migration.
        // نحدد الاتصال النشط لضمان أن فحص السلامة يراجع قاعدة البيانات نفسها التي ستطبق عليها الترحيلة.
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        // Confirm the pre-existing table is present before attempting any schema alteration.
        // نتحقق من وجود الجدول الحالي قبل محاولة تعديل بنيته.
        $tableCount = (int) $pdo->query(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'"
        )->fetchColumn();

        if ($tableCount !== 1) {
            throw new RuntimeException('The existing users table is required before Identity alignment.');
        }

        // Count rows at execution time; new users appearing after the audit must stop this migration.
        // نعد السجلات وقت التنفيذ؛ ظهور مستخدمين بعد المراجعة يستوجب إيقاف الترحيلة.
        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn();

        if ($userCount > 0) {
            throw new RuntimeException(
                'Users data appeared after the reviewed zero-row audit; stop and prepare a preservation migration.'
            );
        }

        Schema::table('users', function (Blueprint $table): void {
            // Keep Laravel authentication working while adopting the approved Identity column names.
            // نحافظ على توافق مصادقة Laravel مع اعتماد أسماء الأعمدة المحددة في مخطط Identity.
            $table->renameColumn('password', 'password_hash');
            $table->renameColumn('email_verified_at', 'verified_at');
        });

        Schema::table('users', function (Blueprint $table): void {
            // Bound display names and email addresses to the lengths defined by the data dictionary.
            // نضبط أطوال الاسم والبريد وفق الحدود المعتمدة في قاموس البيانات.
            $table->string('name', 150)->change();
            $table->string('email', 254)->nullable()->change();
            // Use microsecond precision consistently for Identity timestamps.
            // نوحد دقة التواريخ في جداول Identity إلى أجزاء الثانية المعتمدة.
            $table->dateTime('verified_at', 6)->nullable()->change();
            $table->dateTime('created_at', 6)->nullable(false)->change();
            $table->dateTime('updated_at', 6)->nullable(false)->change();

            // Give every account a stable public identifier without exposing its numeric primary key.
            // نمنح كل حساب معرفاً عاماً ثابتاً دون كشف المفتاح الرقمي الداخلي.
            $table->char('public_id', 26)->unique('users_public_id_unique')->after('id');
            // Store an optional normalized phone number and prevent duplicate values when supplied.
            // نخزن رقم هاتف موحداً اختيارياً ونمنع تكراره عند إدخاله.
            $table->string('phone_e164', 20)->nullable()->unique('users_phone_e164_unique')->after('email');
            // Persist the account lifecycle state independently from credentials.
            // نخزن حالة دورة حياة الحساب مستقلة عن بيانات الاعتماد.
            $table->string('status', 30)->after('password_hash');
            // Record the most recent successful sign-in when the authentication flow updates it.
            // نسجل آخر دخول ناجح عندما يقوم تدفق المصادقة بتحديث هذه القيمة.
            $table->dateTime('last_login_at', 6)->nullable()->after('verified_at');
        });
    }

    /**
     * Refuse a destructive rollback that could discard identity or credential data.
     * يمنع هذا التراجع حذف بيانات الهوية أو الاعتمادات بصمت.
     */
    public function down(): void
    {
        throw new LogicException('Identity schema rollback requires an approved data-preservation plan.');
    }
};
