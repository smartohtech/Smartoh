<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SystemNotification;
use App\Models\Technician;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StaffPortalAuthController extends Controller
{
    /**
     * Resolve ISP branding from subdomain (e.g., zurifiber.staff.smartoh.com) or query parameter (?isp=zurifiber).
     * Never allows employees to self-register or pick an arbitrary ISP during authentication.
     */
    protected function resolveBrandedTenant(Request $request): ?Tenant
    {
        $host = strtolower($request->getHost());
        // Support <subdomain>.staff.smartoh.com or <subdomain>.smartoh.com
        $parts = explode('.', $host);
        $candidateSubdomain = $parts[0] ?? null;

        if ($candidateSubdomain && !in_array($candidateSubdomain, ['staff', 'www', 'localhost', '127', 'smartoh', 'app', 'api'], true)) {
            $tenant = Tenant::where('subdomain', $candidateSubdomain)->where('status', 'active')->first();
            if ($tenant) {
                return $tenant;
            }
        }

        if ($request->filled('isp')) {
            $slug = strtolower(trim((string) $request->query('isp')));
            return Tenant::where('subdomain', $slug)->where('status', 'active')->first();
        }

        if (Auth::check() && Auth::user()->tenant_id) {
            return Tenant::find(Auth::user()->tenant_id);
        }

        return null;
    }

    /**
     * Show Standalone Smartoh Staff Portal Login Page.
     */
    public function showLogin(Request $request)
    {
        if (Auth::check()) {
            $user = Auth::user();
            if (!$user->isSuperAdmin() && !$user->isClient() && $user->tenant_id) {
                return redirect()->route('technician.portal');
            }
        }

        $brandedTenant = $this->resolveBrandedTenant($request);
        return view('staff_portal.auth.login', compact('brandedTenant'));
    }

    /**
     * Authenticate Employee by Email OR Staff Number + Password.
     * Supports MFA verification if enabled on the employee's profile.
     */
    public function login(Request $request)
    {
        $validated = $request->validate([
            'identifier' => 'required|string|max:160', // Email or Staff Number (e.g. STF-1-89A2 or TECH-0002)
            'password'   => 'required|string',
            'mfa_code'   => 'nullable|string|max:10',
        ]);

        $identifier = trim($validated['identifier']);
        $brandedTenant = $this->resolveBrandedTenant($request);

        // 1. Locate employee by Staff Number first, or by Email
        $employeeQuery = Technician::withoutGlobalScopes()->with(['user', 'tenant']);
        if ($brandedTenant) {
            $employeeQuery->where('tenant_id', $brandedTenant->id);
        }

        $employee = (clone $employeeQuery)
            ->where(function ($q) use ($identifier) {
                $q->where('staff_id_number', $identifier)
                  ->orWhere('email', $identifier);
            })
            ->first();

        $user = $employee?->user;

        if (!$user) {
            // Try locating User by email
            $userQuery = User::query();
            if ($brandedTenant) {
                $userQuery->where('tenant_id', $brandedTenant->id);
            }
            $user = $userQuery->where('email', $identifier)->first();

            if ($user && $user->tenant_id) {
                $employee = Technician::withoutGlobalScopes()
                    ->where('tenant_id', $user->tenant_id)
                    ->where('user_id', $user->id)
                    ->first();
            }
        }

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return back()->withInput(['identifier' => $identifier])
                ->withErrors(['identifier' => 'Invalid Staff Number / Email or password. Please verify your employer-issued credentials.']);
        }

        if ($user->isSuperAdmin() || $user->isClient() || !$user->tenant_id) {
            return back()->withInput(['identifier' => $identifier])
                ->withErrors(['identifier' => 'This login portal is strictly reserved for ISP-provisioned employees.']);
        }

        // Enforce ISP Subdomain Isolation if accessed via a branded ISP URL
        if ($brandedTenant && (int) $user->tenant_id !== (int) $brandedTenant->id) {
            return back()->withInput(['identifier' => $identifier])
                ->withErrors(['identifier' => 'Tenant Isolation Violation: Your staff account does not belong to ' . $brandedTenant->name . '.']);
        }

        // Check employee account status (suspended / deactivated)
        if ($employee) {
            if (in_array($employee->portal_status, ['suspended', 'deactivated'], true) || in_array($employee->employment_status, ['suspended', 'terminated'], true)) {
                return back()->withInput(['identifier' => $identifier])
                    ->withErrors(['identifier' => 'Your Staff Portal access is currently ' . ($employee->portal_status ?: $employee->employment_status) . '. Please contact your ISP HR Administrator.']);
            }

            // Optional MFA verification check
            if ($employee->mfa_enabled) {
                if (empty($validated['mfa_code'])) {
                    $code = (string) random_int(100000, 999999);
                    $employee->update([
                        'mfa_code' => $code,
                        'mfa_expires_at' => now()->addMinutes(10),
                    ]);

                    SystemNotification::withoutGlobalScopes()->create([
                        'tenant_id' => $user->tenant_id,
                        'user_id' => $user->id,
                        'title' => 'Staff Portal MFA Verification Code',
                        'message' => "Your one-time verification code is {$code} (valid for 10 minutes).",
                        'type' => 'info',
                    ]);

                    return back()->withInput(['identifier' => $identifier, 'require_mfa' => true])
                        ->with('mfa_prompt', "Multi-Factor Authentication is enabled. Enter your 6-digit verification code (Demo/Dispatch code: {$code}).");
                }

                if ($employee->mfa_code !== trim($validated['mfa_code']) || ($employee->mfa_expires_at && $employee->mfa_expires_at->isPast())) {
                    return back()->withInput(['identifier' => $identifier, 'require_mfa' => true])
                        ->withErrors(['mfa_code' => 'Invalid or expired MFA verification code.']);
                }

                $employee->update(['mfa_code' => null, 'mfa_expires_at' => null]);
            }

            if ($employee->portal_status === 'invited') {
                $employee->update([
                    'portal_status' => 'active',
                    'activated_at' => now(),
                ]);
            }

            $employee->update(['last_active_at' => now()]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        session([
            'active_tenant_id' => $user->tenant_id,
            'staff_portal_session' => true,
            'staff_portal_last_activity' => now()->timestamp,
        ]);

        AuditLog::create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'event' => 'staff_portal.auth.login',
            'auditable_type' => Technician::class,
            'auditable_id' => $employee?->id ?? $user->id,
            'new_values' => [
                'staff_number' => $employee?->staff_id_number,
                'role' => $employee?->employee_role ?? $user->role,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return redirect()->route('technician.portal');
    }

    /**
     * Show Employee Account Activation Invitation Page.
     */
    public function showActivate(Request $request, ?string $token = null)
    {
        $token = $token ?: $request->query('token');
        $employee = null;
        if ($token) {
            $employee = Technician::withoutGlobalScopes()
                ->with(['tenant', 'user'])
                ->where('activation_token', $token)
                ->first();
        }
        $brandedTenant = $employee?->tenant ?? $this->resolveBrandedTenant($request);

        return view('staff_portal.auth.activate', compact('employee', 'token', 'brandedTenant'));
    }

    /**
     * Complete Employee Account Activation & Set Personal Password.
     */
    public function activateAccount(Request $request)
    {
        $validated = $request->validate([
            'activation_token' => 'required|string',
            'staff_number'     => 'required|string',
            'password'         => 'required|string|min:8|confirmed',
        ]);

        $employee = Technician::withoutGlobalScopes()
            ->with(['user', 'tenant'])
            ->where('activation_token', $validated['activation_token'])
            ->where('staff_id_number', trim($validated['staff_number']))
            ->first();

        if (!$employee || !$employee->user) {
            return back()->withInput()->withErrors([
                'activation_token' => 'Invalid activation token or Staff Number. Please contact your ISP Administrator for a fresh invitation.',
            ]);
        }

        $employee->user->update([
            'password' => Hash::make($validated['password']),
            'is_approved' => true,
            'email_verified_at' => now(),
        ]);

        $employee->update([
            'portal_status' => 'active',
            'activation_token' => null,
            'activated_at' => now(),
            'last_active_at' => now(),
        ]);

        Auth::login($employee->user);
        $request->session()->regenerate();
        session([
            'active_tenant_id' => $employee->tenant_id,
            'staff_portal_session' => true,
        ]);

        AuditLog::create([
            'tenant_id' => $employee->tenant_id,
            'user_id' => $employee->user_id,
            'event' => 'staff_portal.account_activated',
            'auditable_type' => Technician::class,
            'auditable_id' => $employee->id,
            'new_values' => [
                'staff_number' => $employee->staff_id_number,
                'portal_status' => 'active',
            ],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return redirect()->route('technician.portal')
            ->with('success', "Welcome to {$employee->tenant?->name} Staff Portal! Your employee account is now activated.");
    }

    /**
     * Show Forgot / Reset Password Form for Staff Portal.
     */
    public function showForgotPassword(Request $request)
    {
        $brandedTenant = $this->resolveBrandedTenant($request);
        return view('staff_portal.auth.forgot', compact('brandedTenant'));
    }

    /**
     * Request Password Reset Token by Staff Number or Email, or Reset Password with Token.
     */
    public function handlePasswordReset(Request $request)
    {
        $action = $request->input('action', 'request_token');

        if ($action === 'request_token') {
            $validated = $request->validate([
                'identifier' => 'required|string|max:160',
            ]);

            $identifier = trim($validated['identifier']);
            $employee = Technician::withoutGlobalScopes()
                ->with(['user', 'tenant'])
                ->where('staff_id_number', $identifier)
                ->orWhere('email', $identifier)
                ->first();

            if (!$employee || !$employee->user) {
                return back()->withErrors(['identifier' => 'No active employee account matched that Staff Number or Email.']);
            }

            $resetToken = strtoupper(Str::random(8));
            $employee->update([
                'password_reset_token' => $resetToken,
                'password_reset_expires_at' => now()->addMinutes(30),
            ]);

            SystemNotification::withoutGlobalScopes()->create([
                'tenant_id' => $employee->tenant_id,
                'user_id' => $employee->user_id,
                'title' => 'Staff Portal Password Reset Requested',
                'message' => "Password reset token generated for {$employee->staff_id_number}: {$resetToken} (Expires in 30 mins).",
                'type' => 'warning',
            ]);

            return back()->with([
                'reset_token_generated' => $resetToken,
                'reset_staff_number' => $employee->staff_id_number,
                'success' => "Password reset verification code issued for {$employee->staff_id_number}. Use code: {$resetToken}",
            ]);
        }

        // Complete password reset
        $validated = $request->validate([
            'staff_number' => 'required|string',
            'reset_token'  => 'required|string',
            'password'     => 'required|string|min:8|confirmed',
        ]);

        $employee = Technician::withoutGlobalScopes()
            ->with('user')
            ->where('staff_id_number', trim($validated['staff_number']))
            ->where('password_reset_token', trim($validated['reset_token']))
            ->first();

        if (!$employee || !$employee->user || ($employee->password_reset_expires_at && $employee->password_reset_expires_at->isPast())) {
            return back()->withInput()->withErrors(['reset_token' => 'Invalid or expired password reset token.']);
        }

        $employee->user->update([
            'password' => Hash::make($validated['password']),
        ]);

        $employee->update([
            'password_reset_token' => null,
            'password_reset_expires_at' => null,
        ]);

        AuditLog::create([
            'tenant_id' => $employee->tenant_id,
            'user_id' => $employee->user_id,
            'event' => 'staff_portal.password_reset_completed',
            'auditable_type' => Technician::class,
            'auditable_id' => $employee->id,
            'new_values' => ['staff_number' => $employee->staff_id_number],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return redirect()->route('staff.login')
            ->with('success', 'Your Staff Portal password has been reset. You may now sign in.');
    }

    /**
     * Logout from Standalone Smartoh Staff Portal.
     */
    public function logout(Request $request)
    {
        $tenantSubdomain = Auth::user()?->tenant?->subdomain;
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('staff.login', $tenantSubdomain ? ['isp' => $tenantSubdomain] : [])
            ->with('success', 'You have signed out of the Smartoh Staff Portal.');
    }
}
