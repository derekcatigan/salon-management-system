<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\UpdateProfileRequest;
use App\Models\Profile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileWebController extends Controller
{
    public function index(): Response
    {
        $user = auth()->user();
        $profile = $user->profile ?? $user->profile()->create($this->emptyProfile());

        return Inertia::render('Website/ProfileWeb', [
            'profile' => [
                'email' => $user->email,
                'firstname' => $profile->firstname ?? '',
                'middlename' => $profile->middlename ?? '',
                'lastname' => $profile->lastname ?? '',
                'suffix' => $profile->suffix ?? '',
                'contact' => $profile->contact ?? '',
                'birthdate' => $profile->birthdate?->format('Y-m-d') ?? '',
                'address' => $profile->address ?? '',
            ],
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $shouldUpdatePassword = $request->filled('password');

        DB::transaction(function () use ($user, $data, $shouldUpdatePassword) {
            $profile = $user->profile ?? $user->profile()->create($this->emptyProfile());

            // Defensive in-transaction re-check. Without a DB unique index,
            // two concurrent requests could both pass FormRequest validation
            // before either writes. Doing the check inside the transaction,
            // with lockForUpdate, serializes writers and rolls back the loser.
            $this->assertNoDuplicates($profile, $data);

            $profile->fill([
                'firstname' => $data['firstname'] ?? null,
                'middlename' => $data['middlename'] ?? null,
                'lastname' => $data['lastname'] ?? null,
                'suffix' => $data['suffix'] ?? null,
                'contact' => $data['contact'] ?? null,
                'birthdate' => $data['birthdate'] ?? null,
                'address' => $data['address'] ?? null,
            ])->save();

            if ($shouldUpdatePassword) {
                $user->update([
                    'password' => $data['password'],
                ]);
            }
        });

        return back()->with('success', 'Your profile has been updated.');
    }

    /**
     * Rollback-safe duplicate check inside the transaction.
     *
     * @throws ValidationException
     */
    private function assertNoDuplicates(Profile $current, array $data): void
    {
        $profileId = $current->id;

        /* ------------------------------------------------------------------ */
        /* 1. Contact uniqueness (only when a contact is provided) */
        /* ------------------------------------------------------------------ */
        $contact = $data['contact'] ?? null;

        if ($contact !== null && $contact !== '') {
            $contactTaken = Profile::query()
                ->whereKeyNot($profileId)
                ->where('contact', $contact)
                ->lockForUpdate()
                ->exists();

            if ($contactTaken) {
                throw ValidationException::withMessages([
                    'contact' => 'This contact number is already registered to another account.',
                ]);
            }
        }

        /* ------------------------------------------------------------------ */
        /* 2. Name composite uniqueness (firstname + lastname + suffix) */
        /* ------------------------------------------------------------------ */
        $firstname = $this->normalizeName($data['firstname'] ?? null);
        $lastname = $this->normalizeName($data['lastname'] ?? null);
        $suffix = $this->normalizeName($data['suffix'] ?? null);

        if ($firstname !== '' && $lastname !== '') {
            $nameTaken = Profile::query()
                ->whereKeyNot($profileId)
                ->whereRaw('LOWER(TRIM(firstname)) = ?', [$firstname])
                ->whereRaw('LOWER(TRIM(lastname)) = ?', [$lastname])
                ->whereRaw("LOWER(TRIM(COALESCE(suffix, ''))) = ?", [$suffix])
                ->lockForUpdate()
                ->exists();

            if ($nameTaken) {
                throw ValidationException::withMessages([
                    'firstname' => 'A user with this name already exists. Please check the first name, last name, and suffix.',
                ]);
            }
        }
    }

    private function normalizeName($value): string
    {
        return Str::lower(Str::squish((string) ($value ?? '')));
    }

    /**
     * Sensible defaults when creating a blank profile row.
     * `contact` MUST be null (not '') so empty profiles don't collide
     * on a unique index.
     */
    private function emptyProfile(): array
    {
        return [
            'firstname' => null,
            'middlename' => null,
            'lastname' => null,
            'suffix' => null,
            'contact' => null,
            'address' => null,
        ];
    }
}
