<?php

namespace App\Modules\Identity\Application\Services;

use App\Modules\Identity\Application\DTOs\NormalizedContact;
use App\Modules\Identity\Domain\Enums\UserContactType;
use InvalidArgumentException;

/**
 * Validates and canonicalizes the email or Yemen mobile contact supplied by a client.
 * يتحقق من البريد أو رقم الجوال اليمني الوارد من العميل ويوحد صيغته قبل التخزين.
 */
final class ContactNormalizer
{
    private const YEMEN_COUNTRY_CODE = '967';

    // Prefixes and lengths follow Yemen's ITU National Numbering Plan, updated 2026-10-29.
    // https://www.itu.int/dms_pub/itu-t/oth/02/02/T02020000E70004PDFE.pdf
    // تتبع البادئات والأطوال خطة الترقيم الوطنية اليمنية لدى ITU والمحدثة بتاريخ 2026-10-29.
    private const YEMEN_MOBILE_PREFIXES = ['70', '71', '72', '73', '77','78'];

    /**
     * Convert one supported contact value into its canonical lookup and storage representation.
     * يوحد قيمة اتصال مدعومة إلى صيغة معيارية للمطابقة والبحث والتخزين.
     *
     * @throws InvalidArgumentException When the value is empty, malformed, or ambiguous.
     */
    public function normalize(string $value): NormalizedContact
    {
        // Bound untrusted input before Unicode processing to keep normalization cost predictable.
        // نحد حجم المدخل غير الموثوق قبل معالجته لتبقى كلفة التطبيع محدودة ومتوقعة.
        if (strlen($value) > 512) {
            throw $this->invalidContact();
        }

        $value = preg_replace('/^\s+|\s+$/u', '', $value) ?? '';

        if ($value === '') {
            throw $this->invalidContact();
        }

        // An at-sign identifies the email channel; malformed email input is rejected as email, not reinterpreted as a phone.
        // وجود علامة @ يحدد قناة البريد؛ ونرفض البريد المشوه بدلاً من إعادة تفسيره كرقم هاتف.
        if (str_contains($value, '@')) {
            return $this->normalizeEmail($value);
        }

        return $this->normalizePhone($value);
    }

    /**
     * Validate an email address and apply the module's case-insensitive lookup policy.
     * يتحقق من البريد ويطبق سياسة الوحدة التي تعتبر اختلاف حالة الأحرف غير مؤثر في المطابقة.
     *
     * @throws InvalidArgumentException When the email is invalid or exceeds the approved column length.
     */
    private function normalizeEmail(string $value): NormalizedContact
    {
        $normalized = mb_strtolower($value, 'UTF-8');

        // Keep the normalized value within both the data-dictionary limit and PHP's email syntax validation.
        // نحصر القيمة الموحدة ضمن حد قاموس البيانات ونتحقق من بنيتها وفق مدقق البريد في PHP.
        if (strlen($normalized) > 254 || filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            throw $this->invalidContact();
        }

        return new NormalizedContact(UserContactType::Email, $normalized);
    }

    /**
     * Normalize local Yemeni mobile forms or explicit +967 input to E.164.
     * يوحد صيغ الجوال اليمنية المحلية أو المدخل الصريح بمفتاح +967 إلى E.164.
     *
     * @throws InvalidArgumentException When the number is ambiguous, invalid, or contains an unsupported extension.
     */
    private function normalizePhone(string $value): NormalizedContact
    {
        // Translate Arabic and Persian decimal digits so users can enter international numbers with their keyboard.
        // نحول الأرقام العربية والفارسية العشرية لتمكين إدخال الرقم الدولي بلوحة المفاتيح المحلية.
        $value = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        // Accept only digits and common visual separators; extensions and vanity letters are not stored as contacts.
        // نقبل الأرقام والفواصل الشكلية الشائعة فقط؛ ولا نخزن التحويلات الداخلية أو الحروف كجهات اتصال.
        if (preg_match('/\A[0-9+\s().-]+\z/uD', $value) !== 1) {
            throw $this->invalidContact();
        }

        $compact = preg_replace('/[\s().-]+/u', '', $value) ?? '';

        // Local forms are interpreted under the application's fixed Yemen market, never by guessing from user data.
        // تُفسر الصيغ المحلية ضمن سوق التطبيق اليمني المحدد، ولا نخمن الدولة من بيانات المستخدم.
        if (preg_match('/\A\+9670?([0-9]+)\z/D', $compact, $matches) === 1
            || preg_match('/\A009670?([0-9]+)\z/D', $compact, $matches) === 1) {
            $nationalNumber = $matches[1];
        } elseif (str_starts_with($compact, '+') || str_starts_with($compact, '00')) {
            // Reject every explicit international calling code except Yemen's +967.
            // نرفض مفاتيح الاتصال الدولية الصريحة كلها باستثناء مفتاح اليمن +967.
            throw $this->invalidContact();
        } elseif (preg_match('/\A0?([0-9]+)\z/D', $compact, $matches) === 1) {
            // Remove the optional domestic trunk prefix from a Yemeni national number.
            // نحذف بادئة الاتصال المحلية الاختيارية من الرقم الوطني اليمني.
            $nationalNumber = $matches[1];
        } else {
            throw $this->invalidContact();
        }

        // Yemen mobile numbers contain nine national digits and use only the published mobile prefixes.
        // يتكون رقم الجوال اليمني من تسع خانات وطنية ويبدأ بإحدى بادئات الجوال المنشورة.
        if (strlen($nationalNumber) !== 9 || ! in_array(substr($nationalNumber, 0, 2), self::YEMEN_MOBILE_PREFIXES, true)) {
            throw $this->invalidContact();
        }

        return new NormalizedContact(
            UserContactType::Phone,
            '+'.self::YEMEN_COUNTRY_CODE.$nationalNumber,
        );
    }

    /**
     * Return a generic validation exception that does not include personal contact data.
     * يعيد خطأ تحقق عاماً لا يتضمن بيانات الاتصال الشخصية.
     */
    private function invalidContact(): InvalidArgumentException
    {
        return new InvalidArgumentException('The contact value is invalid or cannot be normalized.');
    }
}
