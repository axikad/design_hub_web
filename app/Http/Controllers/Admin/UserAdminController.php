<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\Role;
use App\Models\User;
use App\Support\IndiaGstState;
use App\Support\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $users = User::query()
            ->with('role')
            ->withCount([
                'designs as listed_designs_count' => fn ($query) => $query->listed(),
                'folders',
                'catalogs',
                'purchases',
                'folderPurchases',
                'catalogPurchases',
                'saleEarnings',
                'withdrawals',
                'tokens as active_sessions_count' => fn ($query) => $query->where('name', 'mobile'),
            ])
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('mobile_number', 'like', "%{$search}%");
                });
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->whereHas('role', fn ($query) => $query->where('slug', $role)))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user) => array_merge($user->toAdminArray(), [
                'designsCount' => $user->listed_designs_count,
                'foldersCount' => $user->folders_count,
                'catalogsCount' => $user->catalogs_count,
                'purchasesCount' => $user->purchases_count + $user->folder_purchases_count + $user->catalog_purchases_count,
                'financialRecordsCount' => $user->sale_earnings_count + $user->withdrawals_count,
                'activeSessionsCount' => $user->active_sessions_count,
            ]));

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'roles' => $this->roleOptions(),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'role' => $filters['role'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/users/form', [
            'user' => null,
            'roles' => $this->roleOptions(),
            'machines' => $this->machineOptions(),
            'indiaStates' => IndiaGstState::all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateUser($request);
        $role = Role::query()->findOrFail($validated['roleId']);

        $user = User::query()->create([
            'name' => $validated['name'],
            'role_id' => $role->id,
            'email' => $validated['email'],
            'password' => $validated['password'],
            'allow_otp_login' => $validated['allowOtpLogin'],
            'allow_password_login' => $validated['allowPasswordLogin'],
            'country_code' => $validated['countryCode'],
            'mobile_number' => $validated['mobileNumber'],
            'phone_key' => $validated['phoneKey'],
            'status' => $validated['status'],
            'seller_settlement_mode' => $validated['sellerSettlementMode'],
            'tax_state_code' => $validated['taxStateCode'],
            'gst_registered' => $validated['gstRegistered'],
            'gstin' => $validated['gstin'],
        ]);
        $user->machines()->sync($this->machineDatabaseIds($validated['machineIds']));

        return redirect()->route('admin.users.index')->with('success', 'User created.');
    }

    public function edit(string $user): Response
    {
        $model = User::query()->with(['role', 'machines'])->where('public_id', $user)->firstOrFail();

        return Inertia::render('admin/users/form', [
            'user' => [
                ...$model->toAdminArray(),
                'machineIds' => $model->machines->where('is_active', true)->pluck('public_id')->values()->all(),
            ],
            'roles' => $this->roleOptions(),
            'machines' => $this->machineOptions(),
            'indiaStates' => IndiaGstState::all(),
        ]);
    }

    public function update(Request $request, string $user): RedirectResponse
    {
        $model = User::query()->where('public_id', $user)->firstOrFail();
        $validated = $this->validateUser($request, $model->id);
        $role = Role::query()->findOrFail($validated['roleId']);

        $payload = [
            'name' => $validated['name'],
            'role_id' => $role->id,
            'email' => $validated['email'],
            'country_code' => $validated['countryCode'],
            'mobile_number' => $validated['mobileNumber'],
            'phone_key' => $validated['phoneKey'],
            'allow_otp_login' => $validated['allowOtpLogin'],
            'allow_password_login' => $validated['allowPasswordLogin'],
            'status' => $validated['status'],
            'seller_settlement_mode' => $validated['sellerSettlementMode'],
            'tax_state_code' => $validated['taxStateCode'],
            'gst_registered' => $validated['gstRegistered'],
            'gstin' => $validated['gstin'],
        ];

        if ($model->role?->isSuperAdmin() && ($role->id !== $model->role_id || $validated['status'] !== 'active')) {
            throw ValidationException::withMessages([
                'roleId' => 'The Super Admin role and active status cannot be changed.',
            ]);
        }

        if ($validated['password'] !== null) {
            $payload['password'] = Hash::make($validated['password']);
        }

        $model->update($payload);
        $model->machines()->sync($this->machineDatabaseIds($validated['machineIds']));

        return redirect()->route('admin.users.index')->with('success', 'User updated.');
    }

    public function destroy(string $user): RedirectResponse
    {
        $model = User::query()->with('role')->where('public_id', $user)->firstOrFail();

        if ($model->id === auth()->id()) {
            return back()->withErrors(['user' => 'You cannot delete your own account.']);
        }

        if ($model->role?->isSuperAdmin()) {
            return back()->withErrors(['user' => 'The Super Admin account cannot be deleted.']);
        }

        $model->delete();

        return redirect()->route('admin.users.index')->with('success', 'User archived. Their designs, folders, catalogs, purchases, and financial history were retained.');
    }

    public function forceLogout(Request $request, string $user): RedirectResponse
    {
        $model = User::query()->where('public_id', $user)->firstOrFail();
        $sessionCount = $model->tokens()->where('name', 'mobile')->count();

        DB::transaction(function () use ($model) {
            $model->deviceTokens()->whereIn('platform', ['android', 'ios'])->delete();
            $model->tokens()->where('name', 'mobile')->delete();
        });

        Log::notice('Admin forced marketplace user logout.', [
            'actor_id' => $request->user()?->id,
            'user_id' => $model->id,
            'revoked_sessions' => $sessionCount,
        ]);

        return back()->with('success', $sessionCount > 0
            ? 'User logged out from all mobile devices.'
            : 'The user had no active mobile sessions.');
    }

    /** @return list<array{id: int, name: string, slug: string}> */
    private function roleOptions(): array
    {
        return Role::query()
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
            ])
            ->values()
            ->all();
    }

    /** @return list<array{id: string, name: string, imageUri: string|null}> */
    private function machineOptions(): array
    {
        return Machine::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Machine $machine) => [
                'id' => $machine->public_id,
                'name' => $machine->name,
                'imageUri' => $machine->imageUrl(),
            ])
            ->values()
            ->all();
    }

    /** @param list<string> $publicIds */
    private function machineDatabaseIds(array $publicIds): array
    {
        return Machine::query()
            ->whereIn('public_id', $publicIds)
            ->where('is_active', true)
            ->pluck('id')
            ->all();
    }

    /**
     * @return array{
     *     name: string,
     *     roleId: int,
     *     email: string|null,
     *     password: string|null,
     *     countryCode: string|null,
     *     mobileNumber: string|null,
     *     phoneKey: string|null,
     *     allowOtpLogin: bool,
     *     allowPasswordLogin: bool,
     *     machineIds: list<string>
     * }
     */
    private function validateUser(Request $request, ?int $ignoreUserId = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:40'],
            'roleId' => ['required', 'integer', Rule::exists('roles', 'id')],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($ignoreUserId)],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'allowOtpLogin' => ['sometimes', 'boolean'],
            'allowPasswordLogin' => ['sometimes', 'boolean'],
            'countryCode' => ['nullable', 'string', 'max:8'],
            'mobileNumber' => ['nullable', 'string', 'max:20'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'machineIds' => ['sometimes', 'array', 'max:50'],
            'machineIds.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('machines', 'public_id')->where('is_active', true),
            ],
            'sellerSettlementMode' => ['sometimes', Rule::in(['manual', 'automatic'])],
            'taxStateCode' => ['nullable', 'string', Rule::in(IndiaGstState::codes())],
            'gstRegistered' => ['sometimes', 'boolean'],
            'gstin' => ['nullable', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/'],
        ]);

        $role = Role::query()->findOrFail($validated['roleId']);
        $isMarketplace = $role->slug === 'marketplace_user';
        $allowOtpLogin = array_key_exists('allowOtpLogin', $validated)
            ? (bool) $validated['allowOtpLogin']
            : $isMarketplace;
        $allowPasswordLogin = array_key_exists('allowPasswordLogin', $validated)
            ? (bool) $validated['allowPasswordLogin']
            : ! $isMarketplace;

        if (! $allowOtpLogin && ! $allowPasswordLogin) {
            throw ValidationException::withMessages([
                'allowOtpLogin' => 'Enable OTP login or password login. At least one login method is required.',
            ]);
        }

        if ($isMarketplace) {
            $request->validate([
                'countryCode' => ['required', 'string', 'max:8'],
                'mobileNumber' => ['required', 'string', 'max:20'],
                'machineIds' => ['required', 'array', 'min:1', 'max:50'],
            ]);
        }

        $gstRegistered = (bool) ($validated['gstRegistered'] ?? false);
        if ($gstRegistered) {
            $request->validate([
                'taxStateCode' => ['required', 'string', Rule::in(IndiaGstState::codes())],
                'gstin' => ['required', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/'],
            ]);

            if (! str_starts_with(strtoupper((string) $validated['gstin']), (string) $validated['taxStateCode'])) {
                throw ValidationException::withMessages(['gstin' => 'GSTIN must begin with the selected two-digit GST state code.']);
            }
        }

        if ($allowOtpLogin) {
            $request->validate([
                'countryCode' => ['required', 'string', 'max:8'],
                'mobileNumber' => ['required', 'string', 'max:20'],
            ]);
        }

        if ($allowPasswordLogin) {
            $hasExistingPassword = $ignoreUserId !== null
                && User::query()->whereKey($ignoreUserId)->whereNotNull('password')->exists();

            $request->validate([
                'password' => [$hasExistingPassword ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            ]);

            if (blank($validated['email'] ?? null) && blank($validated['mobileNumber'] ?? null)) {
                throw ValidationException::withMessages([
                    'email' => 'Enter an email address or mobile number for password login.',
                ]);
            }
        }

        $phoneKey = null;
        $mobileNumber = isset($validated['mobileNumber']) ? preg_replace('/\D+/', '', $validated['mobileNumber']) : null;
        $countryCode = $validated['countryCode'] ?? null;

        if ($countryCode && $mobileNumber) {
            $phoneKey = PhoneNormalizer::key($countryCode, $mobileNumber);
            if ($phoneKey === null) {
                throw ValidationException::withMessages([
                    'mobileNumber' => 'Enter a valid mobile number.',
                ]);
            }

            $exists = User::query()
                ->where('phone_key', $phoneKey)
                ->when($ignoreUserId, fn ($query) => $query->where('id', '!=', $ignoreUserId))
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'mobileNumber' => 'This mobile number is already registered.',
                ]);
            }
        }

        return [
            'name' => trim($validated['name']),
            'roleId' => (int) $validated['roleId'],
            'email' => $validated['email'] ?? null,
            'password' => $validated['password'] ?? null,
            'allowOtpLogin' => $allowOtpLogin,
            'allowPasswordLogin' => $allowPasswordLogin,
            'countryCode' => $countryCode,
            'mobileNumber' => $mobileNumber,
            'phoneKey' => $phoneKey,
            'status' => $validated['status'],
            'machineIds' => array_values($validated['machineIds'] ?? []),
            'sellerSettlementMode' => $validated['sellerSettlementMode'] ?? 'manual',
            'taxStateCode' => $validated['taxStateCode'] ?? null,
            'gstRegistered' => $gstRegistered,
            'gstin' => $gstRegistered ? strtoupper((string) $validated['gstin']) : null,
        ];
    }
}
