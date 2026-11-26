<?php

namespace Modules\Admin\Filament\Resources\Centres\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Filament\Resources\Centres\CentreResource;
use Modules\Admin\Models\AdminAction;
use Modules\Bookings\Actions\BookingTransitions;
use Modules\Centres\Actions\LinkManager;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Identity\Contracts\People;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Support\ContactHash;

final class EditCentre extends EditRecord
{
    protected static string $resource = CentreResource::class;

    public function getSubheading(): ?string
    {
        $manager = CentreResource::manager($this->record->getKey(), withContact: true);

        return $manager === null ? 'Manager: none linked' : "Manager: {$manager}";
    }

    protected function getHeaderActions(): array
    {
        $owner = fn () => app(CentreManagers::class)->ownerOf($this->record->getKey());
        $refusals = [
            'organiser_account' => 'This person is an organiser or has an organiser application. They can\'t run a centre.',
            'already_managing' => 'This person already runs another centre.',
            'centre_has_manager' => 'This centre already has a manager.',
            'verified_required' => 'This person must pass the photo check in the app first.',
        ];

        return [
            Action::make('photos')->url(fn () => CentreResource::getUrl('photos', ['record' => $this->record])),
            Action::make('linkManager')->label('Link manager')->visible(fn () => $owner() === null)
                ->schema([TextInput::make('contact')->label('Verified phone or confirmed email')->required()
                    ->helperText('One manager per centre. Organisers and people with an organiser application can\'t be linked.')])
                ->action(function (array $data) use ($refusals) {
                    $normalised = ContactHash::normalise($data['contact']);
                    $userId = $normalised === null ? null : app(People::class)->findByContact($normalised);
                    if ($userId === null) {
                        throw ValidationException::withMessages(['mountedActions.0.data.contact' => 'Nobody has this verified phone or confirmed email.']);
                    }
                    try {
                        app(LinkManager::class)->link($this->record->getKey(), $userId);
                    } catch (ApiException $e) {
                        throw ValidationException::withMessages(['mountedActions.0.data.contact' => $refusals[$e->error->value] ?? $e->getMessage()]);
                    }
                    $this->log('centre.link', ['userId' => $userId]);
                }),
            Action::make('unlinkManager')->label('Unlink manager')->color('danger')->requiresConfirmation()->visible(fn () => $owner() !== null)
                ->modalDescription('Accepted bookings keep running. Nobody can show their codes until a new manager is linked.')
                ->action(function () use ($owner) {
                    $userId = $owner();
                    app(LinkManager::class)->unlink($this->record->getKey());
                    $this->log('centre.unlink', ['userId' => $userId]);
                }),
            Action::make('takeOffBookings')->label('Take off bookings')->color('warning')->requiresConfirmation()
                ->visible(fn () => $this->record->bookings_off_at === null)
                ->modalDescription('The centre stays on the map as a plain place. Pending requests are declined; accepted bookings still run.')
                ->action(function () {
                    $this->record->forceFill(['bookings_off_at' => now()])->save();
                    app(BookingTransitions::class)->declinePending($this->record->getKey());
                    $this->log('centre.off');
                }),
            Action::make('putBackOnBookings')->label('Put back on bookings')->visible(fn () => $this->record->bookings_off_at !== null)
                ->action(function () {
                    $this->record->forceFill(['bookings_off_at' => null])->save();
                    $this->log('centre.on');
                }),
            Action::make('history')->label('Edit history')->color('gray')->modalSubmitAction(false)
                ->modalContent(fn () => view('admin::centre-edits', [
                    'edits' => DB::table('centre_edits')->where('centre_id', $this->record->getKey())->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get(),
                ])),
            DeleteAction::make(),
        ];
    }

    private function log(string $action, ?array $changes = null): void
    {
        AdminAction::query()->create([
            'admin_id' => auth('admin')->id(), 'action' => $action, 'target_kind' => 'centre', 'target_id' => $this->record->getKey(), 'changes' => $changes,
        ]);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['open_months'] = array_map('intval', $data['open_months'] ?? []);

        return $data;
    }
}
