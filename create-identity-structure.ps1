
$ProjectRoot = "C:\wamp64\www\HASSAL\hassal-backend-temp"

if (-not (Test-Path "$ProjectRoot\artisan")) {
    throw "Laravel project not found at: $ProjectRoot"
}

# Directories
$Directories = @(
    "app\Modules\Identity\Domain\Models",
    "app\Modules\Identity\Domain\Enums",
    "app\Modules\Identity\Domain\Events",
    "app\Modules\Identity\Domain\Exceptions",
    "app\Modules\Identity\Domain\Contracts",

    "app\Modules\Identity\Application\Actions",
    "app\Modules\Identity\Application\DTOs",
    "app\Modules\Identity\Application\Services",

    "app\Modules\Identity\Infrastructure\Notifications\Notifications",
    "app\Modules\Identity\Infrastructure\Tokens",
    "app\Modules\Identity\Infrastructure\Persistence",

    "app\Modules\Identity\Presentation\Http\Controllers",
    "app\Modules\Identity\Presentation\Http\Requests",
    "app\Modules\Identity\Presentation\Http\Resources",
    "app\Modules\Identity\Presentation\Http\Routes",

    "app\Modules\Identity\Database\Migrations",
    "app\Modules\Identity\Database\Seeders",

    "app\Modules\Identity\Tests\Unit",
    "app\Modules\Identity\Tests\Feature",
    "app\Modules\Identity\Tests\Security",

    "app\Modules\Shared\Application\Idempotency",
    "app\Modules\Shared\Domain\Idempotency",
    "app\Modules\Shared\Infrastructure\Persistence",

    "docs\architecture",
    "docs\api",
    "docs\learning"
)

foreach ($Directory in $Directories) {
    $Path = Join-Path $ProjectRoot $Directory

    if (-not (Test-Path $Path)) {
        New-Item -ItemType Directory -Path $Path -Force | Out-Null
        Write-Host "[DIR]  $Directory" -ForegroundColor Cyan
    }
}

# Files
$Files = @(
    # Identity Domain - Models
    "app\Modules\Identity\Domain\Models\User.php",
    "app\Modules\Identity\Domain\Models\UserContact.php",
    "app\Modules\Identity\Domain\Models\UserAuthChallenge.php",

    # Identity Domain - Enums
    "app\Modules\Identity\Domain\Enums\UserStatus.php",
    "app\Modules\Identity\Domain\Enums\UserContactType.php",
    "app\Modules\Identity\Domain\Enums\AuthChallengePurpose.php",

    # Identity Domain - Events
    "app\Modules\Identity\Domain\Events\UserRegistered.php",
    "app\Modules\Identity\Domain\Events\UserContactVerified.php",

    # Identity Domain - Exceptions and Contracts
    "app\Modules\Identity\Domain\Exceptions\InvalidAuthChallenge.php",
    "app\Modules\Identity\Domain\Contracts\ContactVerificationSender.php",

    # Identity Application - Actions
    "app\Modules\Identity\Application\Actions\RegisterUser.php",
    "app\Modules\Identity\Application\Actions\VerifyUserContact.php",
    "app\Modules\Identity\Application\Actions\ResendAuthChallenge.php",
    "app\Modules\Identity\Application\Actions\LoginUser.php",
    "app\Modules\Identity\Application\Actions\LogoutUser.php",
    "app\Modules\Identity\Application\Actions\RequestPasswordReset.php",
    "app\Modules\Identity\Application\Actions\ResetPassword.php",
    "app\Modules\Identity\Application\Actions\ChangePassword.php",
    "app\Modules\Identity\Application\Actions\UpdateProfile.php",
    "app\Modules\Identity\Application\Actions\RevokeUserTokens.php",

    # Identity Application - DTOs
    "app\Modules\Identity\Application\DTOs\RegisterUserData.php",
    "app\Modules\Identity\Application\DTOs\LoginUserData.php",
    "app\Modules\Identity\Application\DTOs\UpdateProfileData.php",

    # Identity Application - Services
    "app\Modules\Identity\Application\Services\ContactNormalizer.php",
    "app\Modules\Identity\Application\Services\AuthChallengeService.php",

    # Identity Infrastructure
    "app\Modules\Identity\Infrastructure\Notifications\LaravelContactVerificationSender.php",
    "app\Modules\Identity\Infrastructure\Notifications\Notifications\VerifyContactNotification.php",
    "app\Modules\Identity\Infrastructure\Tokens\SanctumTokenIssuer.php",
    "app\Modules\Identity\Infrastructure\Persistence\EloquentUserRepository.php",

    # Identity Presentation - Controllers
    "app\Modules\Identity\Presentation\Http\Controllers\AuthController.php",
    "app\Modules\Identity\Presentation\Http\Controllers\ProfileController.php",

    # Identity Presentation - Requests
    "app\Modules\Identity\Presentation\Http\Requests\RegisterRequest.php",
    "app\Modules\Identity\Presentation\Http\Requests\VerifyContactRequest.php",
    "app\Modules\Identity\Presentation\Http\Requests\ResendChallengeRequest.php",
    "app\Modules\Identity\Presentation\Http\Requests\LoginRequest.php",
    "app\Modules\Identity\Presentation\Http\Requests\ForgotPasswordRequest.php",
    "app\Modules\Identity\Presentation\Http\Requests\ResetPasswordRequest.php",
    "app\Modules\Identity\Presentation\Http\Requests\ChangePasswordRequest.php",
    "app\Modules\Identity\Presentation\Http\Requests\UpdateProfileRequest.php",

    # Identity Presentation - Resources and Routes
    "app\Modules\Identity\Presentation\Http\Resources\UserResource.php",
    "app\Modules\Identity\Presentation\Http\Routes\api.php",

    # Identity Database
    "app\Modules\Identity\Database\Migrations\create_users_table.php",
    "app\Modules\Identity\Database\Migrations\create_user_contacts_table.php",
    "app\Modules\Identity\Database\Seeders\IdentityDemoSeeder.php",

    # Identity Tests
    "app\Modules\Identity\Tests\Unit\ContactNormalizerTest.php",
    "app\Modules\Identity\Tests\Unit\AuthChallengeServiceTest.php",

    "app\Modules\Identity\Tests\Feature\RegistrationTest.php",
    "app\Modules\Identity\Tests\Feature\ContactVerificationTest.php",
    "app\Modules\Identity\Tests\Feature\LoginTest.php",
    "app\Modules\Identity\Tests\Feature\LogoutTest.php",
    "app\Modules\Identity\Tests\Feature\PasswordLifecycleTest.php",
    "app\Modules\Identity\Tests\Feature\ProfileTest.php",

    "app\Modules\Identity\Tests\Security\AuthenticationAbuseTest.php",
    "app\Modules\Identity\Tests\Security\ProfileMassAssignmentTest.php",

    "app\Modules\Identity\Tests\Architecture\IdentityBoundariesTest.php",

    # Identity Service Provider
    "app\Modules\Identity\IdentityServiceProvider.php",

    # Shared
    "app\Modules\Shared\Application\Idempotency\ExecuteIdempotentRequest.php",
    "app\Modules\Shared\Domain\Idempotency\IdempotencyResult.php",
    "app\Modules\Shared\Infrastructure\Persistence\create_idempotency_keys_table.php",

    # Root API routes
    "routes\api.php",

    # Architecture documentation
    "docs\architecture\ADR-001-authentication-mechanism.md",
    "docs\architecture\ADR-002-contact-verification.md",
    "docs\architecture\stack.md",
    "docs\architecture\identity-erd.md",

    # API documentation
    "docs\api\identity-openapi.yaml"
)

$Created = 0
$Skipped = 0

foreach ($File in $Files) {
    $Path = Join-Path $ProjectRoot $File
    $Parent = Split-Path $Path -Parent

    if (-not (Test-Path $Parent)) {
        New-Item -ItemType Directory -Path $Parent -Force | Out-Null
    }

    if (-not (Test-Path $Path)) {
        New-Item -ItemType File -Path $Path -Force | Out-Null
        Write-Host "[FILE] $File" -ForegroundColor Green
        $Created++
    }
    else {
        Write-Host "[SKIP] $File (already exists)" -ForegroundColor Yellow
        $Skipped++
    }
}

Write-Host ""
Write-Host "Identity structure creation completed." -ForegroundColor Green
Write-Host "Created files: $Created"
Write-Host "Skipped existing files: $Skipped"
Write-Host "Project: $ProjectRoot"
