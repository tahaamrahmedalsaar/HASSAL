<?php

namespace App\Modules\Identity\Presentation\Http\Controllers;

use App\Modules\Identity\Application\Actions\ChangePassword;
use App\Modules\Identity\Application\Actions\LoginUser;
use App\Modules\Identity\Application\Actions\LogoutUser;
use App\Modules\Identity\Application\Actions\RegisterUser;
use App\Modules\Identity\Application\Actions\RequestPasswordReset;
use App\Modules\Identity\Application\Actions\ResendAuthChallenge;
use App\Modules\Identity\Application\Actions\ResetPassword;
use App\Modules\Identity\Application\Actions\VerifyUserContact;
use App\Modules\Identity\Application\DTOs\ChangePasswordData;
use App\Modules\Identity\Application\DTOs\ForgotPasswordData;
use App\Modules\Identity\Application\DTOs\LoginUserData;
use App\Modules\Identity\Application\DTOs\RegisterUserData;
use App\Modules\Identity\Application\DTOs\ResendAuthChallengeData;
use App\Modules\Identity\Application\DTOs\ResetPasswordData;
use App\Modules\Identity\Application\DTOs\VerifyUserContactData;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Presentation\Http\Requests\ChangePasswordRequest;
use App\Modules\Identity\Presentation\Http\Requests\ForgotPasswordRequest;
use App\Modules\Identity\Presentation\Http\Requests\LoginRequest;
use App\Modules\Identity\Presentation\Http\Requests\RegisterRequest;
use App\Modules\Identity\Presentation\Http\Requests\ResendChallengeRequest;
use App\Modules\Identity\Presentation\Http\Requests\ResetPasswordRequest;
use App\Modules\Identity\Presentation\Http\Requests\VerifyContactRequest;
use App\Modules\Shared\Domain\Idempotency\IdempotencyKeyReuseException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Adapts versioned guest HTTP requests to Identity application actions.
 * يحول طلبات HTTP العامة إلى Actions الخاصة بوحدة Identity.
 */
final class AuthController
{
    public function forgotPassword(ForgotPasswordRequest $request, RequestPasswordReset $action): JsonResponse
    {
        $input = $request->validated();
        $action->execute(new ForgotPasswordData($input['identifier']));

        return response()->json([
            'message' => 'If the account is eligible, password reset instructions will be sent.',
        ], 202);
    }

    public function resetPassword(ResetPasswordRequest $request, ResetPassword $action): JsonResponse
    {
        $input = $request->validated();

        if (! $action->execute(new ResetPasswordData(
            identifier: $input['identifier'],
            code: $input['code'],
            password: $input['password'],
        ))) {
            return response()->json([
                'message' => 'The password reset request is invalid or no longer usable.',
            ], 422);
        }

        return response()->json([
            'message' => 'The password has been reset.',
        ], 200);
    }

    public function changePassword(ChangePasswordRequest $request, ChangePassword $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $input = $request->validated();

        if (! $action->execute($user, new ChangePasswordData(
            currentPassword: $input['current_password'],
            newPassword: $input['password'],
        ))) {
            return response()->json([
                'message' => 'The password could not be changed.',
            ], 422);
        }

        return response()->json([
            'message' => 'The password has been changed.',
        ], 200);
    }

    public function logout(Request $request, LogoutUser $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $action->execute($user)) {
            return response()->json([
                'message' => 'The logout request could not be completed.',
            ], 401);
        }

        return response()->json([
            'message' => 'Logged out.',
        ], 200);
    }

    public function login(LoginRequest $request, LoginUser $action): JsonResponse
    {
        $input = $request->validated();

        try {
            $result = $action->execute(new LoginUserData(
                identifier: $input['identifier'],
                password: $input['password'],
            ));
        } catch (AuthenticationException) {
            return response()->json([
                'message' => 'The login credentials are invalid.',
            ], 401);
        }

        $user = $result->user;

        return response()->json([
            'message' => 'Login successful.',
            'access_token' => $result->plainTextToken,
            'token_type' => 'Bearer',
            'user' => [
                'public_id' => $user->public_id,
                'name' => $user->name,
                'email' => $user->email,
                'phone_e164' => $user->phone_e164,
                'status' => $user->status->value,
                'verified_at' => $user->verified_at?->toJSON(),
                'last_login_at' => $user->last_login_at?->toJSON(),
            ],
        ], 200);
    }

    public function register(RegisterRequest $request, RegisterUser $action): JsonResponse
    {
        // Reject malformed retry identifiers at the HTTP boundary before the idempotency store is touched.
        // نرفض مفتاح إعادة المحاولة المشوه عند حد HTTP قبل الوصول إلى مخزن Idempotency.
        $idempotencyKey = $request->header('Idempotency-Key', '');
        if (preg_match('/\A[\x21-\x7E]{16,100}\z/D', $idempotencyKey) !== 1) {
            return response()->json([
                'message' => 'A valid Idempotency-Key header is required.',
                'code' => 'INVALID_IDEMPOTENCY_KEY',
            ], 400);
        }

        $input = $request->validated();
        $data = new RegisterUserData(
            name: $input['name'],
            password: $input['password'],
            email: $input['email'] ?? null,
            phone: $input['phone'] ?? null,
        );

        try {
            $result = $action->execute($data, $idempotencyKey);
        } catch (IdempotencyKeyReuseException) {
            return response()->json([
                'message' => 'This Idempotency-Key was already used for different request data.',
                'code' => 'IDEMPOTENCY_KEY_REUSED',
            ], 409);
        }

        return response()->json($result->responseJson, $result->responseCode);
    }

    public function verify(VerifyContactRequest $request, VerifyUserContact $action): JsonResponse
    {
        $input = $request->validated();
        if (! $action->execute(new VerifyUserContactData($input['contact'], $input['code']))) {
            return response()->json([
                'message' => 'The verification code is invalid, expired, or no longer usable.',
                'code' => 'VERIFICATION_FAILED',
            ], 422);
        }

        return response()->json(['message' => 'The contact has been verified.'], 200);
    }

    public function resend(ResendChallengeRequest $request, ResendAuthChallenge $action): JsonResponse
    {
        $input = $request->validated();
        // Symfony resolves this IP using only the proxy allowlist configured by Identity.
        // يستخرج Symfony هذا العنوان اعتماداً على قائمة الوكلاء الموثوقين التي ضبطتها Identity فقط.
        $result = $action->execute(new ResendAuthChallengeData(
            contact: $input['contact'],
            sourceAddress: (string) $request->ip(),
        ));

        if (! $result->accepted) {
            return response()->json(
                ['message' => 'If the contact can receive a challenge, instructions will be sent.'],
                429,
                ['Retry-After' => (string) max(1, $result->retryAfterSeconds ?? 1)],
            );
        }

        return response()->json([
            'message' => 'If the contact can receive a challenge, instructions will be sent.',
        ], 202);
    }
}
