<?php

namespace Modules\Admin\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Modules\Admin\Models\AdminAction;
use Modules\Identity\Models\User;
use Modules\Reviews\Actions\DecideReview;
use Modules\Reviews\Actions\RemoveReview;
use Modules\Reviews\Models\ReviewVersion;
use Modules\Shared\Places\PlaceDirectory;
use Modules\Trips\Models\Trip;

/** Campers' reviews waiting for a decision, oldest first. Nothing is public before Approve. */
final class TripReviewsQueue extends Page
{
    protected string $view = 'admin::trip-reviews-queue';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static ?string $title = 'Trip reviews';

    public static function getNavigationBadge(): ?string
    {
        $count = ReviewVersion::query()->where('status', ReviewVersion::PENDING)->count();

        return $count > 0 ? (string) $count : null;
    }

    /** @return list<array<string, mixed>> */
    public function getPending(): array
    {
        $places = app(PlaceDirectory::class);

        return ReviewVersion::query()->where('status', ReviewVersion::PENDING)
            ->orderBy('created_at')->orderBy('id')->with('review')->get()
            ->filter(fn (ReviewVersion $v) => $v->review->removed_at === null)
            ->map(function (ReviewVersion $v) use ($places) {
                $review = $v->review;
                $trip = Trip::query()->find($review->trip_id);
                $live = $review->live_version_id === null ? null : ReviewVersion::query()->find($review->live_version_id);
                $place = $places->find($review->place_kind, $review->place_id);

                return [
                    'version' => $v->id,
                    'camper' => User::query()->whereKey($review->user_id)->value('first_name') ?? '',
                    'trip' => $trip?->title ?? ($review->booking_id !== null ? 'Stay' : ''),
                    'organiser' => $review->organiser_id === null ? '' : (User::query()->whereKey($review->organiser_id)->value('first_name') ?? ''),
                    'place' => $place['name']['en'] ?? $review->place_id,
                    'organiserStars' => $v->organiser_stars,
                    'organiserText' => $v->organiser_text,
                    'placeStars' => $v->place_stars,
                    'placeText' => $v->place_text,
                    'photos' => $v->photos,
                    'previous' => $live === null ? null : ['organiserText' => $live->organiser_text, 'placeText' => $live->place_text],
                    'createdAt' => $v->created_at?->toIso8601String(),
                ];
            })->values()->all();
    }

    /**
     * Stars-only reviews of the last 14 days, live at once with nobody looking (lean plan L.3): the team
     * can still remove one (a revenge rating after a dispute).
     *
     * @return list<array<string, mixed>>
     */
    public function getStarsOnly(): array
    {
        return ReviewVersion::query()->where('status', ReviewVersion::APPROVED)->whereNull('decided_by')
            ->where('created_at', '>=', now()->subDays(14))
            ->orderByDesc('created_at')->orderByDesc('id')->with('review')->get()
            ->filter(fn (ReviewVersion $v) => $v->review->removed_at === null && $v->review->live_version_id === $v->id)
            ->map(fn (ReviewVersion $v) => [
                'review' => $v->review_id,
                'camper' => User::query()->whereKey($v->review->user_id)->value('first_name') ?? '',
                'trip' => Trip::query()->whereKey($v->review->trip_id)->value('title') ?? ($v->review->booking_id !== null ? 'Stay' : ''),
                'organiserStars' => $v->organiser_stars,
                'placeStars' => $v->place_stars,
                'createdAt' => $v->created_at?->toIso8601String(),
            ])->values()->all();
    }

    public function removeAction(): Action
    {
        return Action::make('remove')
            ->color('danger')
            ->requiresConfirmation()
            ->action(function (array $arguments) {
                app(RemoveReview::class)($arguments['review'], (string) auth('admin')->id());
                AdminAction::query()->create([
                    'admin_id' => auth('admin')->id(), 'action' => 'review.remove', 'target_kind' => 'review',
                    'target_id' => $arguments['review'], 'changes' => null,
                ]);
            });
    }

    public function approveAction(): Action
    {
        return Action::make('approve')
            ->color('success')
            ->requiresConfirmation()
            ->action(function (array $arguments) {
                app(DecideReview::class)->approve($arguments['version'], (string) auth('admin')->id());
                $this->log('review.approve', $arguments['version'], null);
            });
    }

    public function rejectAction(): Action
    {
        return Action::make('reject')
            ->color('danger')
            ->schema([Textarea::make('reason')->label('Reason (the camper sees it)')->required()->maxLength(500)])
            ->action(function (array $data, array $arguments) {
                app(DecideReview::class)->reject($arguments['version'], $data['reason'], (string) auth('admin')->id());
                $this->log('review.reject', $arguments['version'], ['reason' => $data['reason']]);
            });
    }

    private function log(string $action, string $versionId, ?array $changes): void
    {
        AdminAction::query()->create([
            'admin_id' => auth('admin')->id(), 'action' => $action, 'target_kind' => 'review',
            'target_id' => ReviewVersion::query()->whereKey($versionId)->value('review_id'), 'changes' => $changes,
        ]);
    }
}
