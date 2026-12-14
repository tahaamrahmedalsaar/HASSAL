<?php

namespace App\Modules\Identity\Tests\Unit;

use App\Modules\Identity\Application\Services\ContactNormalizer;
use App\Modules\Identity\Domain\Enums\UserContactType;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit checks for deterministic contact canonicalization and invalid-input rejection.
 * اختبارات وحدوية لتوحيد قنوات الاتصال بصورة حتمية ورفض المدخلات غير الصالحة.
 */
final class ContactNormalizerTest extends TestCase
{
    private ContactNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->normalizer = new ContactNormalizer;
    }

    public function test_it_trims_and_case_folds_email_addresses(): void
    {
        $contact = $this->normalizer->normalize('  Taha.User@Example.Test  ');

        $this->assertSame(UserContactType::Email, $contact->type);
        $this->assertSame('taha.user@example.test', $contact->value);
    }

    public function test_it_normalizes_yemeni_mobile_formats_to_the_same_e164_value(): void
    {
        $plain = $this->normalizer->normalize('+967771234567');
        $internationallyFormatted = $this->normalizer->normalize('+967 (77) 123-4567');
        $localWithTrunkPrefix = $this->normalizer->normalize('077 123 4567');
        $localWithoutTrunkPrefix = $this->normalizer->normalize('77-123-4567');
        $internationalDialingPrefix = $this->normalizer->normalize('00967 77 123 4567');
        $arabicDigits = $this->normalizer->normalize('٠٧٧ ١٢٣ ٤٥٦٧');

        $this->assertSame(UserContactType::Phone, $plain->type);
        $this->assertSame('+967771234567', $plain->value);
        $this->assertSame($plain->value, $internationallyFormatted->value);
        $this->assertSame($plain->value, $localWithTrunkPrefix->value);
        $this->assertSame($plain->value, $localWithoutTrunkPrefix->value);
        $this->assertSame($plain->value, $internationalDialingPrefix->value);
        $this->assertSame($plain->value, $arabicDigits->value);
    }

    #[DataProvider('supportedYemenMobilePrefixes')]
    public function test_it_accepts_mobile_prefixes_published_in_the_yemeni_numbering_plan(string $prefix): void
    {
        $contact = $this->normalizer->normalize('0'.$prefix.'1234567');

        $this->assertSame(UserContactType::Phone, $contact->type);
        $this->assertSame('+967'.$prefix.'1234567', $contact->value);
    }

    public function test_it_does_not_merge_distinct_phone_numbers(): void
    {
        $first = $this->normalizer->normalize('+967771234567');
        $second = $this->normalizer->normalize('+967772234567');

        $this->assertNotSame($first->value, $second->value);
    }

    #[DataProvider('invalidContactValues')]
    public function test_it_rejects_invalid_or_ambiguous_contact_values(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The contact value is invalid or cannot be normalized.');

        $this->normalizer->normalize($value);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidContactValues(): array
    {
        return [
            'empty input' => ['   '],
            'malformed email' => ['taha@@example.test'],
            'oversized input' => [str_repeat('x', 513)],
            'foreign country code' => ['+966771234567'],
            'unsupported landline for sms contact' => ['01234567'],
            'unsupported yemeni mobile prefix' => ['0741234567'],
            'incorrect yemeni mobile length' => ['077123456'],
            'unknown country calling code' => ['+999123456789'],
            'unsupported phone extension' => ['+967771234567 ext. 12'],
            'phone containing letters' => ['+967CALLME123'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function supportedYemenMobilePrefixes(): array
    {
        return [
            'prefix 70' => ['70'],
            'prefix 71' => ['71'],
            'prefix 72' => ['72'],
            'prefix 73' => ['73'],
            'prefix 77' => ['77'],
        ];
    }
}
