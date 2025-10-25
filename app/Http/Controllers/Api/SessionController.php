<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Session;
use App\Models\Voucher;
use App\Services\RadiusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SessionController extends Controller
{
    protected $radiusService;

    public function __construct(RadiusService $radiusService)
    {
        $this->radiusService = $radiusService;
    }

    public function index(Request $request)
    {
        $user = $request->user();
        
        $sessions = Session::where('user_id', $user->id)
            ->orderBy('start_time', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $sessions,
        ]);
    }

    public function active(Request $request)
    {
        $user = $request->user();
        
        $activeSessions = $user->activeSessions()
            ->with('apDevice')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $activeSessions,
        ]);
    }

    public function terminate(Request $request, $sessionId)
    {
        $user = $request->user();
        
        $session = Session::where('session_id', $sessionId)
            ->where('user_id', $user->id)
            ->first();

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'Session not found',
            ], 404);
        }

        if (!$session->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Session is not active',
            ], 400);
        }

        $success = $this->radiusService->disconnectSession($sessionId);

        if ($success) {
            return response()->json([
                'success' => true,
                'message' => 'Session terminated successfully',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Failed to terminate session',
        ], 500);
    }

    public function redeemVoucher(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = $request->user();
        $voucher = Voucher::where('code', $request->code)->first();

        if (!$voucher) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid voucher code',
            ], 400);
        }

        if (!$voucher->isUsable()) {
            return response()->json([
                'success' => false,
                'message' => 'Voucher is not usable',
            ], 400);
        }

        $success = $voucher->use($user->id);

        if (!$success) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to redeem voucher',
            ], 500);
        }

        // Add minutes to account balance or create a time-based credit
        $account = $user->account;
        $account->add($voucher->value);

        return response()->json([
            'success' => true,
            'message' => 'Voucher redeemed successfully',
            'data' => [
                'minutes' => $voucher->minutes,
                'value' => $voucher->value,
            ],
        ]);
    }

    public function stats(Request $request)
    {
        $user = $request->user();
        
        $stats = [
            'total_sessions' => $user->sessions()->count(),
            'active_sessions' => $user->activeSessions()->count(),
            'total_duration' => $user->sessions()->sum('duration_seconds'),
            'total_bytes' => $user->sessions()->sum('total_bytes'),
            'total_cost' => $user->sessions()->sum('cost'),
            'current_balance' => $user->account->balance,
        ];

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
