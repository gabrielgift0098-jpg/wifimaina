<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Session;
use App\Models\Transaction;
use App\Models\Voucher;
use App\Models\ApDevice;
use App\Services\RadiusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    protected $radiusService;

    public function __construct(RadiusService $radiusService)
    {
        $this->radiusService = $radiusService;
        $this->middleware('auth:sanctum');
        $this->middleware('role:admin|operator');
    }

    public function dashboard()
    {
        $stats = [
            'total_users' => User::count(),
            'active_users' => User::where('status', 'active')->count(),
            'total_sessions' => Session::count(),
            'active_sessions' => Session::where('status', 'active')->count(),
            'total_revenue' => Transaction::where('type', 'topup')
                ->where('status', 'completed')
                ->sum('amount'),
            'total_aps' => ApDevice::count(),
            'online_aps' => ApDevice::where('status', 'online')->count(),
        ];

        $recentSessions = Session::with('user')
            ->orderBy('start_time', 'desc')
            ->limit(10)
            ->get();

        $recentTransactions = Transaction::with('account.user')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'stats' => $stats,
                'recent_sessions' => $recentSessions,
                'recent_transactions' => $recentTransactions,
            ],
        ]);
    }

    public function users(Request $request)
    {
        $query = User::with('account');

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('created_at', 'desc')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $users,
        ]);
    }

    public function userDetails($id)
    {
        $user = User::with(['account', 'sessions', 'transactions'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $user,
        ]);
    }

    public function updateUserStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:active,inactive,suspended,pending',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::findOrFail($id);
        $oldStatus = $user->status;
        $user->update(['status' => $request->status]);

        // Log the change
        AuditLog::log(
            $request->user()->id,
            'user_status_changed',
            $user,
            ['status' => $oldStatus],
            ['status' => $user->status],
            $request->ip(),
            $request->userAgent()
        );

        return response()->json([
            'success' => true,
            'message' => 'User status updated successfully',
            'data' => $user,
        ]);
    }

    public function sessions(Request $request)
    {
        $query = Session::with(['user', 'account']);

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->has('date_from')) {
            $query->whereDate('start_time', '>=', $request->date_from);
        }

        if ($request->has('date_to')) {
            $query->whereDate('start_time', '<=', $request->date_to);
        }

        $sessions = $query->orderBy('start_time', 'desc')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $sessions,
        ]);
    }

    public function forceDisconnect(Request $request, $sessionId)
    {
        $session = Session::findOrFail($sessionId);

        if (!$session->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Session is not active',
            ], 400);
        }

        $success = $this->radiusService->disconnectSession($session->session_id);

        if ($success) {
            // Log the action
            AuditLog::log(
                $request->user()->id,
                'session_force_disconnected',
                $session,
                null,
                null,
                $request->ip(),
                $request->userAgent()
            );

            return response()->json([
                'success' => true,
                'message' => 'Session disconnected successfully',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Failed to disconnect session',
        ], 500);
    }

    public function createVouchers(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'count' => 'required|integer|min:1|max:1000',
            'minutes' => 'required|integer|min:1',
            'value' => 'required|numeric|min:0.01',
            'expires_at' => 'nullable|date|after:now',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $vouchers = Voucher::createBulk(
            $request->count,
            $request->minutes,
            $request->value,
            $request->user()->id,
            $request->expires_at
        );

        return response()->json([
            'success' => true,
            'message' => "Created {$request->count} vouchers successfully",
            'data' => [
                'count' => $request->count,
                'minutes' => $request->minutes,
                'value' => $request->value,
            ],
        ]);
    }

    public function vouchers(Request $request)
    {
        $query = Voucher::with(['user', 'issuer']);

        if ($request->has('used')) {
            $query->where('used', $request->boolean('used'));
        }

        if ($request->has('search')) {
            $query->where('code', 'like', "%{$request->search}%");
        }

        $vouchers = $query->orderBy('created_at', 'desc')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $vouchers,
        ]);
    }

    public function reports(Request $request)
    {
        $dateFrom = $request->input('date_from', now()->startOfMonth());
        $dateTo = $request->input('date_to', now()->endOfMonth());

        $reports = [
            'revenue' => $this->getRevenueReport($dateFrom, $dateTo),
            'sessions' => $this->getSessionReport($dateFrom, $dateTo),
            'users' => $this->getUserReport($dateFrom, $dateTo),
            'aps' => $this->getApReport($dateFrom, $dateTo),
        ];

        return response()->json([
            'success' => true,
            'data' => $reports,
        ]);
    }

    protected function getRevenueReport($dateFrom, $dateTo)
    {
        return [
            'total_revenue' => Transaction::where('type', 'topup')
                ->where('status', 'completed')
                ->whereBetween('created_at', [$dateFrom, $dateTo])
                ->sum('amount'),
            'daily_revenue' => Transaction::where('type', 'topup')
                ->where('status', 'completed')
                ->whereBetween('created_at', [$dateFrom, $dateTo])
                ->selectRaw('DATE(created_at) as date, SUM(amount) as revenue')
                ->groupBy('date')
                ->orderBy('date')
                ->get(),
        ];
    }

    protected function getSessionReport($dateFrom, $dateTo)
    {
        return [
            'total_sessions' => Session::whereBetween('start_time', [$dateFrom, $dateTo])->count(),
            'total_duration' => Session::whereBetween('start_time', [$dateFrom, $dateTo])->sum('duration_seconds'),
            'total_bytes' => Session::whereBetween('start_time', [$dateFrom, $dateTo])->sum('total_bytes'),
            'average_duration' => Session::whereBetween('start_time', [$dateFrom, $dateTo])->avg('duration_seconds'),
        ];
    }

    protected function getUserReport($dateFrom, $dateTo)
    {
        return [
            'new_users' => User::whereBetween('created_at', [$dateFrom, $dateTo])->count(),
            'active_users' => User::where('status', 'active')->count(),
            'suspended_users' => User::where('status', 'suspended')->count(),
        ];
    }

    protected function getApReport($dateFrom, $dateTo)
    {
        return [
            'total_aps' => ApDevice::count(),
            'online_aps' => ApDevice::where('status', 'online')->count(),
            'offline_aps' => ApDevice::where('status', 'offline')->count(),
        ];
    }
}
