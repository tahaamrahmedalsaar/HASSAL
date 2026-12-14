<?php

namespace App\Modules\Identity\Presentation\Http\Controllers;

use App\Modules\Identity\Application\Actions\AddUserContact;
use App\Modules\Identity\Application\Actions\ChangeUserContact;
use App\Modules\Identity\Application\Actions\DeleteUserContact;
use App\Modules\Identity\Application\Actions\SetPrimaryUserContact;
use App\Modules\Identity\Application\Actions\UpdateProfile;
use App\Modules\Identity\Application\Actions\VerifyChangedUserContact;
use App\Modules\Identity\Application\DTOs\AddUserContactData;
use App\Modules\Identity\Application\DTOs\ChangeUserContactData;
use App\Modules\Identity\Application\DTOs\DeleteUserContactData;
use App\Modules\Identity\Application\DTOs\SetPrimaryContactData;
use App\Modules\Identity\Application\DTOs\UpdateProfileData;
use App\Modules\Identity\Application\DTOs\VerifyChangedContactData;
use App\Modules\Identity\Domain\Models\User;
use App\Modules\Identity\Presentation\Http\Requests\AddUserContactRequest;
use App\Modules\Identity\Presentation\Http\Requests\ChangeUserContactRequest;
use App\Modules\Identity\Presentation\Http\Requests\UpdateProfileRequest;
use App\Modules\Identity\Presentation\Http\Requests\VerifyChangedContactRequest;
use App\Modules\Identity\Presentation\Http\Resources\UserResource;
use App\Modules\Shared\Domain\Idempotency\IdempotencyKeyReuseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Returns the profile of the Sanctum-authenticated account only.
 * يعيد ملف الحساب المرتبط برمز Sanctum المصادق عليه فقط.
 */
final class ProfileController
{
    private function idempotencyKey(Request $request): ?string
    {
        $key = (string) $request->header('Idempotency-Key', '');

        return preg_match('/\A[\x21-\x7E]{16,100}\z/D', $key) === 1 ? $key : null;
    }

    private function invalidIdempotencyKey(): JsonResponse
    {
        return response()->json([
            'message' => 'A valid Idempotency-Key header is required.',
            'code' => 'INVALID_IDEMPOTENCY_KEY',
        ], 400);
    }

    private function idempotencyKeyReused(): JsonResponse
    {
        return response()->json([
            'message' => 'This Idempotency-Key was already used for different request data.',
            'code' => 'IDEMPOTENCY_KEY_REUSED',
        ], 409);
    }

    public function me(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        return new UserResource($user);
    }

    public function update(UpdateProfileRequest $request, UpdateProfile $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $input = $request->validated();

        try {
            $updated = $action->execute(
                $user,
                new UpdateProfileData($input['name']),
            );
        } catch (InvalidArgumentException) {
            return response()->json([
                'message' => 'The profile data is invalid.',
            ], 422);
        }

        return response()->json([
            'data' => (new UserResource($updated))->resolve($request),
        ], 200);
    }

    public function addContact(AddUserContactRequest $request, AddUserContact $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $input = $request->validated();
        $idempotencyKey = $this->idempotencyKey($request);
        if ($idempotencyKey === null) {
            return $this->invalidIdempotencyKey();
        }

        try {
            $action->execute($user, new AddUserContactData($input['value']), $idempotencyKey);
        } catch (IdempotencyKeyReuseException) {
            return $this->idempotencyKeyReused();
        }

        return response()->json([
            'message' => 'If the contact can be added, verification instructions will be sent.',
        ], 202);
    }

    public function changeContact(
        ChangeUserContactRequest $request,
        ChangeUserContact $action,
        int $contact,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $input = $request->validated();
        $idempotencyKey = $this->idempotencyKey($request);
        if ($idempotencyKey === null) {
            return $this->invalidIdempotencyKey();
        }

        try {
            $success = $action->execute($user, new ChangeUserContactData($contact, $input['value']), $idempotencyKey);
        } catch (IdempotencyKeyReuseException) {
            return $this->idempotencyKeyReused();
        }

        if (! $success) {
            return response()->json([
                'message' => 'The contact could not be changed.',
            ], 422);
        }

        return response()->json([
            'message' => 'The contact was changed and requires verification.',
        ], 200);
    }

    public function verifyChangedContact(
        VerifyChangedContactRequest $request,
        VerifyChangedUserContact $action,
        int $contact,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $input = $request->validated();

        if (! $action->execute($user, new VerifyChangedContactData($contact, $input['code']))) {
            return response()->json([
                'message' => 'The contact verification is invalid, expired, or no longer usable.',
            ], 422);
        }

        return response()->json([
            'message' => 'The contact has been verified.',
        ], 200);
    }

    public function makePrimary(
        Request $request,
        SetPrimaryUserContact $action,
        int $contact,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $idempotencyKey = $this->idempotencyKey($request);
        if ($idempotencyKey === null) {
            return $this->invalidIdempotencyKey();
        }

        try {
            $success = $action->execute($user, new SetPrimaryContactData($contact), $idempotencyKey);
        } catch (IdempotencyKeyReuseException) {
            return $this->idempotencyKeyReused();
        }

        if (! $success) {
            return response()->json([
                'message' => 'The contact cannot be made primary.',
            ], 422);
        }

        return response()->json([
            'message' => 'The primary contact has been updated.',
        ], 200);
    }

    public function deleteContact(
        Request $request,
        DeleteUserContact $action,
        int $contact,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $idempotencyKey = $this->idempotencyKey($request);
        if ($idempotencyKey === null) {
            return $this->invalidIdempotencyKey();
        }

        try {
            $success = $action->execute($user, new DeleteUserContactData($contact), $idempotencyKey);
        } catch (IdempotencyKeyReuseException) {
            return $this->idempotencyKeyReused();
        }

        if (! $success) {
            return response()->json([
                'message' => 'The contact could not be deleted.',
            ], 422);
        }

        return response()->json([
            'message' => 'The contact has been deleted.',
        ], 200);
    }
}
