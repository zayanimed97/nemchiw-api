<?php

namespace Modules\Organisers\Actions;

use Illuminate\Validation\ValidationException;
use Modules\Identity\Contracts\People;
use Modules\Organisers\Models\Organiser;
use Modules\Organisers\Models\OrganiserApplication;
use Modules\Organisers\Support\ApplicationStatus;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;

/** Creates or edits the person's application. Editing a refused one makes it a draft again. */
final class SaveApplication
{
    public function __construct(private readonly People $people) {}

    /** @param array{name: string, regions: list<string>, experienceYears: int, publicPhone?: ?string, referralCode?: ?string} $fields */
    public function __invoke(string $userId, array $fields): OrganiserApplication
    {
        $application = $this->editable($userId);
        $application->fill([
            'name' => $fields['name'],
            'regions' => array_values($fields['regions']),
            'experience_years' => $fields['experienceYears'],
            'public_phone' => $fields['publicPhone'] ?? null,
            'status' => ApplicationStatus::DRAFT,
            'rejection_reason' => null,
        ]);
        // Left as it was when the form doesn't send the field.
        if (array_key_exists('referralCode', $fields)) {
            $application->referred_by = self::referrer($userId, $fields['referralCode']);
        }
        $application->save();

        return $application;
    }

    /**
     * The certified organiser whose transfer reference (NMW- and the end of their id, as
     * Billing\Support\Reference writes it) is the code, never the applicant.
     */
    private static function referrer(string $userId, ?string $code): ?string
    {
        $code = strtolower(trim((string) $code));
        if ($code === '') {
            return null;
        }
        $suffix = preg_replace('/^nmw-?/', '', $code);
        $owner = strlen((string) $suffix) === 6 && ctype_alnum((string) $suffix)
            ? Organiser::query()->whereNotNull('certified_at')->where('user_id', 'like', '%'.$suffix)->value('user_id')
            : null;
        if ($owner === null || $owner === $userId) {
            throw ValidationException::withMessages(['referralCode' => 'No organiser has this code']);
        }

        return $owner;
    }

    /** The application the person may change now, created on first use. */
    public function editable(string $userId): OrganiserApplication
    {
        $readiness = $this->people->tripReadiness($userId);
        if (! $readiness['ready']) {
            throw new ApiException(ApiErrorCode::NotTripReady, 'Finish your trip-ready profile first');
        }
        // Organisers are always checked: campers trust the face on the organiser card.
        if (! $readiness['verifiedPhoto']) {
            throw new ApiException(ApiErrorCode::VerifiedRequired, 'Pass the photo check first');
        }
        $application = OrganiserApplication::query()->firstOrNew(['user_id' => $userId], [
            'name' => '', 'regions' => [], 'experience_years' => 0, 'status' => ApplicationStatus::DRAFT,
        ]);
        if ($application->exists && ! in_array($application->status, ApplicationStatus::EDITABLE, true)) {
            throw new ApiException(ApiErrorCode::AlreadyRequested, 'This application is already sent');
        }

        return $application;
    }
}
