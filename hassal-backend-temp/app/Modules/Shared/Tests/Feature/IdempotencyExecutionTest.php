<?php

namespace App\Modules\Shared\Tests\Feature;

use App\Modules\Shared\Application\Idempotency\ExecuteIdempotentRequest;
use App\Modules\Shared\Domain\Idempotency\IdempotencyKeyReuseException;
use App\Modules\Shared\Domain\Idempotency\IdempotencyScope;
use App\Modules\Shared\Domain\Idempotency\IdempotencyStatus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IdempotencyExecutionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::setDefaultConnection('mysql');
        $this->assertSame('mysql', DB::connection()->getDriverName());
        DB::beginTransaction();
        config(['idempotency.hash_key' => 'test-idempotency-key-that-is-long-enough']);
    }

    protected function tearDown(): void
    {
        if (DB::connection()->transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_same_key_and_same_request_replays_the_original_response_without_repeating_the_effect(): void
    {
        $service = app(ExecuteIdempotentRequest::class);
        $effects = 0;
        $operation = function () use (&$effects): array {
            $effects++;
            return ['response_code' => 202, 'response_json' => ['message' => 'accepted']];
        };

        $first = $service->execute(IdempotencyScope::System, 0, 'test.create', 'same-request-key-0001', ['item' => 1], $operation);
        $replay = $service->execute(IdempotencyScope::System, 0, 'test.create', 'same-request-key-0001', ['item' => 1], $operation);

        $this->assertSame(IdempotencyStatus::Completed, $first->status);
        $this->assertSame(IdempotencyStatus::Completed, $replay->status);
        $this->assertTrue($replay->replayed);
        $this->assertSame(['message' => 'accepted'], $replay->responseJson);
        $this->assertSame(1, $effects);
        $this->assertSame(1, DB::table('idempotency_keys')->where('key', 'same-request-key-0001')->count());
    }

    public function test_reusing_a_key_with_a_different_request_is_rejected(): void
    {
        $service = app(ExecuteIdempotentRequest::class);
        $operation = static fn (): array => ['response_code' => 200, 'response_json' => ['message' => 'done']];
        $service->execute(IdempotencyScope::System, 0, 'test.create', 'different-payload-key-1', ['item' => 1], $operation);

        $this->expectException(IdempotencyKeyReuseException::class);
        $service->execute(IdempotencyScope::System, 0, 'test.create', 'different-payload-key-1', ['item' => 2], $operation);
    }

    public function test_a_retry_while_the_original_request_is_processing_does_not_run_a_second_effect(): void
    {
        $service = app(ExecuteIdempotentRequest::class);
        $nestedResult = null;
        $effects = 0;

        $service->execute(
            IdempotencyScope::System,
            0,
            'test.concurrent',
            'processing-request-key-1',
            ['item' => 'same'],
            function () use ($service, &$nestedResult, &$effects): array {
                $effects++;
                $nestedResult = $service->execute(
                    IdempotencyScope::System,
                    0,
                    'test.concurrent',
                    'processing-request-key-1',
                    ['item' => 'same'],
                    static fn (): array => ['response_code' => 200, 'response_json' => ['message' => 'must not run']],
                );
                return ['response_code' => 200, 'response_json' => ['message' => 'complete']];
            },
        );

        $this->assertSame(IdempotencyStatus::Processing, $nestedResult->status);
        $this->assertSame(409, $nestedResult->responseCode);
        $this->assertSame(1, $effects);
    }

    public function test_failure_rolls_back_the_effect_and_replays_a_generic_failure(): void
    {
        $service = app(ExecuteIdempotentRequest::class);
        $effects = 0;
        $operation = function () use (&$effects): array {
            $effects++;
            DB::table('idempotency_keys')->insert([
                'scope_type' => 'SYSTEM', 'scope_id' => 0,
                'operation' => 'test.side-effect', 'key' => 'transaction-side-effect-key',
                'request_hash' => str_repeat('a', 64), 'status' => 'PROCESSING',
                'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            throw new \RuntimeException('sensitive SQL details and payload');
        };

        $failed = $service->execute(IdempotencyScope::System, 0, 'test.failure', 'failure-request-key-1', ['item' => 1], $operation);
        $replay = $service->execute(IdempotencyScope::System, 0, 'test.failure', 'failure-request-key-1', ['item' => 1], $operation);

        $this->assertSame(IdempotencyStatus::Failed, $failed->status);
        $this->assertSame(503, $failed->responseCode);
        $this->assertSame($failed->responseJson, $replay->responseJson);
        $this->assertStringNotContainsString('sensitive SQL', json_encode($replay->responseJson));
        $this->assertSame(1, $effects);
        $this->assertSame(0, DB::table('idempotency_keys')->where('operation', 'test.side-effect')->count());
    }

    public function test_system_scope_requires_the_reserved_zero_identifier(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(ExecuteIdempotentRequest::class)->execute(
            IdempotencyScope::System, 1, 'test.invalid-scope', 'invalid-system-scope-key', [],
            static fn (): array => ['response_code' => 200, 'response_json' => []],
        );
    }
}
