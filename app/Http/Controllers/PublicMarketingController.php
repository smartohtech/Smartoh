<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\IspApplication;
use App\Models\SaasPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\RateLimiter;

class PublicMarketingController extends Controller
{
    public function features()
    {
        return view('features');
    }

    public function pricing()
    {
        SaasPlan::ensureDefaultPlansExist();

        $plans = SaasPlan::where('is_active', true)
            ->with('currentVersion')
            ->orderBy('sort_order')
            ->get();

        return view('pricing', compact('plans'));
    }

    public function applicationStatus(Request $request)
    {
        $application = null;
        $verified = $request->session()->get('verified_isp_application');

        if (
            is_array($verified) &&
            ($verified['expires'] ?? 0) > now()->timestamp
        ) {
            $application = IspApplication::with([
                'saasPlan.currentVersion',
                'provisionedTenant'
            ])->find($verified['id']);
        }

        return response()
            ->view('auth.application_status', compact('application'))
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function requestStatusLink(Request $request)
    {
        $validated = $request->validate([
            'ref' => 'required|string|max:255',
        ]);

        $ref = trim($validated['ref']);

        $application = IspApplication::query()
            ->where(function ($query) use ($ref) {
                $query->where('application_number', $ref)
                    ->orWhereRaw('LOWER(email) = ?', [strtolower($ref)]);
            })
            ->latest()
            ->first();

        if ($application) {
            $key = 'isp-verification:' .
                hash('sha256', strtolower($application->email));

            RateLimiter::attempt($key, 3, function () use ($application) {
                $url = URL::temporarySignedRoute(
                    'application.verify',
                    now()->addMinutes(30),
                    ['application' => $application->id]
                );

                try {
                    Mail::raw(
                        "Smartoh ISP Application Verification\n\n" .
                        "Use the secure link below to access your application:\n\n" .
                        $url .
                        "\n\nThis link expires in 30 minutes.\n" .
                        "If you did not request this link, ignore this email.",
                        function ($message) use ($application) {
                            $message->to($application->email)
                                ->subject('Smartoh Application Verification');
                        }
                    );
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }, 900);
        }

        return redirect()->route('application.status')
            ->with('success',
                'If a matching application exists, a secure verification link will be sent to its registered email address.'
            );
    }

    public function verifyStatusLink(
        Request $request,
        IspApplication $application
    ) {
        abort_unless($request->hasValidSignature(), 403);

        $request->session()->regenerate();

        $request->session()->put('verified_isp_application', [
            'id' => $application->id,
            'expires' => min(
                now()->addMinutes(30)->timestamp,
                (int) $request->query('expires')
            ),
        ]);

        return redirect()->route('application.status')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, private');
    }

    public function submitInfoResponse(
        Request $request,
        IspApplication $application
    ) {
        $verified = $request->session()->get('verified_isp_application');

        abort_unless(
            is_array($verified) &&
            (string) ($verified['id'] ?? '') === (string) $application->id &&
            ($verified['expires'] ?? 0) > now()->timestamp,
            403,
            'Applicant verification required.'
        );

        $validated = $request->validate([
            'resubmitted_notes' => 'required|string|min:10|max:2000',
        ]);

        DB::transaction(function () use ($application, $validated, $request) {
            $application = IspApplication::query()
                ->lockForUpdate()
                ->findOrFail($application->id);

            abort_unless(
                $application->isInfoRequested(),
                409,
                'This application is not eligible for resubmission.'
            );

            $application->update([
                'status' => 'pending_approval',
                'resubmitted_notes' => $validated['resubmitted_notes'],
            ]);

            AuditLog::create([
                'action' => 'ISP_APPLICATION_INFO_RESUBMITTED',
                'details' => "Verified applicant resubmitted information for {$application->application_number}.",
                'ip_address' => $request->ip() ?? '127.0.0.1',
            ]);
        });

        return redirect()->route('application.status')
            ->with('success',
                'Your additional information has been submitted. Our team will review your application shortly!'
            );
    }
}
