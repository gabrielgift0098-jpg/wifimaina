<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RadiusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RadiusController extends Controller
{
    protected $radiusService;

    public function __construct(RadiusService $radiusService)
    {
        $this->radiusService = $radiusService;
    }

    public function auth(Request $request)
    {
        $username = $request->input('username');
        $password = $request->input('password');

        if (!$username || !$password) {
            return response()->json([
                'success' => false,
                'message' => 'Username and password required',
            ], 400);
        }

        $result = $this->radiusService->authenticate($username, $password);

        return response()->json($result);
    }

    public function accounting(Request $request)
    {
        $packet = $request->getContent();
        
        if (empty($packet)) {
            return response()->json([
                'success' => false,
                'message' => 'Empty packet',
            ], 400);
        }

        Log::info('RADIUS Accounting packet received', [
            'packet' => $packet,
            'ip' => $request->ip(),
        ]);

        $result = $this->radiusService->handleAccounting($packet);

        return response()->json($result);
    }

    public function disconnect(Request $request)
    {
        $sessionId = $request->input('session_id');

        if (!$sessionId) {
            return response()->json([
                'success' => false,
                'message' => 'Session ID required',
            ], 400);
        }

        $success = $this->radiusService->disconnectSession($sessionId);

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Session disconnected' : 'Failed to disconnect session',
        ]);
    }
}
