<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\EmailChangeService;
use DomainException;
use Illuminate\Http\Request;

class EmailChangeController extends Controller
{
    public function __construct(private EmailChangeService $service) {}

    public function status(Request $request)
    {
        $active = $this->service->activeFor($request->user());

        return response()->json([
            'status' => $active?->status ?? 'none',
            'new_email' => $active?->new_email,
        ]);
    }

    public function request(Request $request)
    {
        $data = $request->validate([
            'new_email' => ['required', 'email', 'max:255'],
        ]);

        try {
            $this->service->request($request->user(), $data['new_email']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'We sent a 10-character code to your current email address. Enter it to continue.',
            'status' => 'awaiting_old',
        ]);
    }

    public function confirmOld(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:10'],
        ]);

        try {
            $changeRequest = $this->service->confirmOldCode($request->user(), $data['code']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Your current email is confirmed. We sent a verification code to your new address.',
            'status' => 'awaiting_new',
            'new_email' => $changeRequest->new_email,
        ]);
    }

    public function verifyNew(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:10'],
        ]);

        try {
            $this->service->verifyNewEmail($request->user(), $data['code']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Your email address has been changed. For your security, withdrawals and other sensitive actions are paused for 24 hours.',
            'status' => 'completed',
            'sensitive_actions_locked_until' => $request->user()->fresh()->sensitive_actions_locked_until,
        ]);
    }
}
