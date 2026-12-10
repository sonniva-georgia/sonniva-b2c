<?php

namespace App\Http\Controllers;

use App\Jobs\UpdateBusinessCentralCustomer;
use App\Models\User;
use App\Services\Account\DeleteAccountService;
use App\Services\BusinessCentralService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Propaganistas\LaravelPhone\PhoneNumber;

class AccountController extends Controller
{
    protected $bcService;

    public function __construct(BusinessCentralService $bcService)
    {
        $this->bcService = $bcService;
    }

    public function index()
    {
        $user = Auth::user();

        return Inertia::render('Account/Index', [
            'user' => $user,
        ]);
    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $user = auth()->user();

        if (Hash::check($request->current_password, $user->password)) {
            $user->fill(['password' => Hash::make($request->password)])->save();
        } else {
            return back()->withErrors(['message' => __('Current password is incorrect.')]);
        }

        Auth::logout();

        // regenerate CSRF token
        $request->session()->regenerateToken();

        inertia()->clearHistory();

        return to_route('login')->with(['message' => __('Password changed successfully. Please log in again.')]);
    }

    public function update(Request $request, User $user)
    {
        Gate::authorize('edit-user', $user);

        $phoneChanged = $request->input('phone') !== $user->getRawOriginal('phone');
        $userType = $request->input('user_type') ?? $user->user_type;
        $taxIdChanged = $request->input('tax_id') !== $user->tax_id || $userType !== $user->user_type;

        $validated = $request->validate([
            'user_type' => 'nullable|string|in:individual,legal_entity',
            'name' => 'required|string|max:30',
            'lastname' => 'required_if:user_type,individual|max:30',
            'phone_country' => 'required|string',
            'phone' => ['required', 'string', ...($phoneChanged ? ['phone:phone_country'] : [])],
            'email' => 'nullable|email|unique:users,email,'.$user->id,
            'tax_id' => ['required', 'string', ...($taxIdChanged ? [
                ...User::taxIdRules($userType, (bool) $user->is_foreign_resident),
                Rule::unique(User::class, 'tax_id')->ignore($user->id),
            ] : [])],
            'address' => [$user->role === 'admin' ? 'nullable' : 'required', 'string', 'max:100'],
        ],
            [
                'tax_id.required' => __($user->user_type === 'individual' ? 'The ID number is required.' : 'The tax id is required.'),
                'lastname.required_if' => __('The lastname field is required for the individual users.'),
                'tax_id.unique' => __('This tax ID is already registered to another customer.'),
            ]);

        if ($phoneChanged) {
            $phone = new PhoneNumber($validated['phone'], $validated['phone_country']);

            if (User::where('phone', $phone->formatE164())->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['phone' => __('This phone number is already registered.')]);
            }
        }

        if (Auth::user()->can('edit-user-benefits', $user)) {
            $validated = array_merge($validated, $request->only([
                'is_handyman',
                'is_entrepreneur',
                'can_view_wholesales',
                'can_view_vip',
                'can_view_inventory',
                'allow_cash_payment',
                'has_free_delivery',
            ]), $request->validate([
                'bc_customer_no' => [
                    'nullable', 'string', 'max:50',
                    Rule::when($request->input('bc_customer_no') !== $user->bc_customer_no, [
                        Rule::unique(User::class, 'bc_customer_no')->ignore($user->id),
                    ]),
                ],
            ]));
        }

        $bcCustomerNo = array_key_exists('bc_customer_no', $validated) ? $validated['bc_customer_no'] : $user->bc_customer_no;

        // BC rejects a customer update outright if the VAT number is already claimed by a
        // different customer record - check for that up front instead of letting the queued
        // sync job fail silently after "updated successfully" has already been shown.
        if ($validated['tax_id'] !== $user->tax_id && $bcCustomerNo) {
            try {
                $vatCheckEndpoint = "Customers?\$filter=VAT_Registration_No eq '".$validated['tax_id']."'";
                $bcCustomer = $this->bcService->getCustomer($vatCheckEndpoint);

                if (! empty($bcCustomer['value']) && $bcCustomer['value'][0]['No'] !== $bcCustomerNo) {
                    return back()->withErrors(['tax_id' => __('This tax ID is already registered to another customer.')]);
                }
            } catch (\Exception) {
                // BC unreachable - don't block the local profile update over a transient
                // failure, the queued sync job below will retry and log as before.
            }
        }

        if (($validated['user_type'] ?? $user->user_type) === 'legal_entity') {
            $validated['lastname'] = null;
        }

        $user->update($validated);
        $user->refresh();

        $payload = [
            'Address' => $user->address ?? '',
            'Address_2' => '',
            'Phone_No' => $user->phone,
            'E_Mail' => $user->email ?? '',
            'Prices_Including_VAT' => true,
            'VAT_Registration_No' => $user->tax_id,
            'Gen_Bus_Posting_Group' => 'DOMESTIC',
            'Customer_Posting_Group' => 'DOMESTIC',
        ];

        $endpoint = "Customers(No='{$user->bc_customer_no}')";

        $userId = $user->id;

        UpdateBusinessCentralCustomer::dispatch($userId, $payload, $endpoint)->afterCommit();

        return back()->with('message', __('Account updated successfully!'));
    }

    public function destroy(Request $request, DeleteAccountService $deleteAccount)
    {
        $request->validate([
            'password' => 'required|string',
        ]);

        $user = $request->user();

        if (! Hash::check($request->password, $user->password)) {
            return back()->withErrors(['password' => __('Current password is incorrect.')]);
        }

        if ($deleteAccount->hasActiveOrders($user)) {
            return back()->withErrors(['message' => __('You have orders in progress. You can delete your account once they are completed.')]);
        }

        $deleteAccount->delete($user);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        inertia()->clearHistory();

        return to_route('home')->with(['message' => __('Your account has been deleted.')]);
    }
}
