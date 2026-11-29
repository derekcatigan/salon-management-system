<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\UpdateProfileRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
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
     * Sensible defaults when creating a blank profile row.
     * These are only used when the customer has no profile yet —
     * birthdate/avatar stay null since "no date" is meaningful.
     */
    private function emptyProfile(): array
    {
        return [
            'firstname' => '',
            'middlename' => '',
            'lastname' => '',
            'suffix' => '',
            'contact' => '',
            'address' => '',
        ];
    }
}
