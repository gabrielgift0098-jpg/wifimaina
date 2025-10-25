<?php

namespace App\Services;

use App\Models\Session;
use App\Models\RadAccounting;
use App\Models\User;
use App\Models\Account;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class RadiusService
{
    protected $secret;
    protected $host;
    protected $port;

    public function __construct()
    {
        $this->secret = config('radius.secret', 'testing123');
        $this->host = config('radius.host', 'freeradius');
        $this->port = config('radius.port', 1812);
    }

    public function authenticate($username, $password)
    {
        try {
            $user = User::where('email', $username)->first();
            
            if (!$user || !$user->isActive()) {
                return $this->createRadiusResponse(false, 'User not found or inactive');
            }

            if (!$user->canStartSession()) {
                return $this->createRadiusResponse(false, 'Insufficient balance');
            }

            // Check concurrent session limits
            $activeSessions = $user->activeSessions()->count();
            $maxSessions = config('system.max_concurrent_sessions', 1);
            
            if ($activeSessions >= $maxSessions) {
                return $this->createRadiusResponse(false, 'Maximum concurrent sessions exceeded');
            }

            return $this->createRadiusResponse(true, 'Authentication successful', [
                'Session-Timeout' => config('system.session_timeout', 3600),
                'Idle-Timeout' => 300,
            ]);

        } catch (\Exception $e) {
            Log::error('RADIUS authentication error: ' . $e->getMessage());
            return $this->createRadiusResponse(false, 'Authentication failed');
        }
    }

    public function handleAccounting($packet)
    {
        try {
            $parsedFields = $this->parseAccountingPacket($packet);
            
            // Store raw packet
            $radAccounting = RadAccounting::create([
                'raw_packet' => $packet,
                'parsed_fields' => $parsedFields,
                'acct_session_id' => $parsedFields['Acct-Session-Id'] ?? null,
                'username' => $parsedFields['User-Name'] ?? null,
                'nas_ip' => $parsedFields['NAS-IP-Address'] ?? null,
                'acct_status_type' => $parsedFields['Acct-Status-Type'] ?? null,
                'packet_time' => now(),
            ]);

            $statusType = $parsedFields['Acct-Status-Type'] ?? null;
            $sessionId = $parsedFields['Acct-Session-Id'] ?? null;
            $username = $parsedFields['User-Name'] ?? null;

            if (!$sessionId || !$username) {
                return $this->createRadiusResponse(true, 'Missing required fields');
            }

            switch ($statusType) {
                case 'Start':
                    return $this->handleSessionStart($parsedFields);
                case 'Stop':
                    return $this->handleSessionStop($parsedFields);
                case 'Interim-Update':
                    return $this->handleSessionUpdate($parsedFields);
                default:
                    return $this->createRadiusResponse(true, 'Unknown status type');
            }

        } catch (\Exception $e) {
            Log::error('RADIUS accounting error: ' . $e->getMessage());
            return $this->createRadiusResponse(false, 'Accounting failed');
        }
    }

    protected function handleSessionStart($fields)
    {
        $user = User::where('email', $fields['User-Name'])->first();
        
        if (!$user) {
            return $this->createRadiusResponse(false, 'User not found');
        }

        $session = Session::create([
            'user_id' => $user->id,
            'account_id' => $user->account->id,
            'session_id' => $fields['Acct-Session-Id'],
            'nas_ip' => $fields['NAS-IP-Address'],
            'nas_identifier' => $fields['NAS-Identifier'] ?? null,
            'calling_station_id' => $fields['Calling-Station-Id'] ?? null,
            'framed_ip_address' => $fields['Framed-IP-Address'] ?? null,
            'ap_id' => $fields['AP-ID'] ?? null,
            'ap_mac' => $fields['AP-MAC'] ?? null,
            'start_time' => now(),
            'status' => 'active',
            'radius_attributes' => $fields,
        ]);

        // Log session start event
        Event::log('session_started', $user->id, [
            'session_id' => $session->session_id,
            'nas_ip' => $session->nas_ip,
        ]);

        return $this->createRadiusResponse(true, 'Session started');
    }

    protected function handleSessionStop($fields)
    {
        $session = Session::where('session_id', $fields['Acct-Session-Id'])->first();
        
        if (!$session) {
            return $this->createRadiusResponse(false, 'Session not found');
        }

        $session->stop_time = now();
        $session->duration_seconds = $session->start_time->diffInSeconds($session->stop_time);
        $session->bytes_in = $fields['Acct-Input-Octets'] ?? 0;
        $session->bytes_out = $fields['Acct-Output-Octets'] ?? 0;
        $session->total_bytes = $session->bytes_in + $session->bytes_out;
        $session->status = 'stopped';
        $session->termination_reason = $fields['Acct-Terminate-Cause'] ?? 'User-Request';
        $session->save();

        // Calculate and deduct cost
        $this->calculateSessionCost($session);

        // Log session end event
        Event::log('session_ended', $session->user_id, [
            'session_id' => $session->session_id,
            'duration' => $session->duration_seconds,
            'bytes' => $session->total_bytes,
            'cost' => $session->cost,
        ]);

        return $this->createRadiusResponse(true, 'Session stopped');
    }

    protected function handleSessionUpdate($fields)
    {
        $session = Session::where('session_id', $fields['Acct-Session-Id'])->first();
        
        if (!$session) {
            return $this->createRadiusResponse(false, 'Session not found');
        }

        $session->bytes_in = $fields['Acct-Input-Octets'] ?? $session->bytes_in;
        $session->bytes_out = $fields['Acct-Output-Octets'] ?? $session->bytes_out;
        $session->total_bytes = $session->bytes_in + $session->bytes_out;
        $session->save();

        return $this->createRadiusResponse(true, 'Session updated');
    }

    protected function calculateSessionCost($session)
    {
        // Get user's plan or default rate
        $ratePerMinute = 0.01; // Default rate, should come from user's plan
        
        $cost = $session->calculateCost($ratePerMinute);
        $session->cost = $cost;
        $session->save();

        // Deduct from account balance
        if ($cost > 0) {
            $account = $session->account;
            $account->deduct($cost);

            // Create transaction record
            Transaction::create([
                'account_id' => $account->id,
                'amount' => $cost,
                'type' => 'usage',
                'status' => 'completed',
                'reference' => 'SESSION-' . $session->id,
                'description' => 'Session usage cost',
                'metadata' => [
                    'session_id' => $session->session_id,
                    'duration' => $session->duration_seconds,
                    'bytes' => $session->total_bytes,
                ],
            ]);
        }
    }

    protected function parseAccountingPacket($packet)
    {
        // This is a simplified parser - in production, use a proper RADIUS packet parser
        $fields = [];
        
        // Parse common RADIUS attributes
        $commonAttributes = [
            'User-Name',
            'Acct-Session-Id',
            'Acct-Status-Type',
            'NAS-IP-Address',
            'NAS-Identifier',
            'Calling-Station-Id',
            'Framed-IP-Address',
            'Acct-Input-Octets',
            'Acct-Output-Octets',
            'Acct-Session-Time',
            'Acct-Terminate-Cause',
        ];

        foreach ($commonAttributes as $attr) {
            if (preg_match("/$attr:\s*(.+)/", $packet, $matches)) {
                $fields[$attr] = trim($matches[1]);
            }
        }

        return $fields;
    }

    protected function createRadiusResponse($success, $message, $attributes = [])
    {
        return [
            'success' => $success,
            'message' => $message,
            'attributes' => $attributes,
        ];
    }

    public function disconnectSession($sessionId)
    {
        try {
            $session = Session::where('session_id', $sessionId)->first();
            
            if (!$session || !$session->isActive()) {
                return false;
            }

            $session->terminate('Admin disconnect');
            
            // Send CoA (Change of Authorization) packet to NAS
            // This would require implementing CoA protocol
            
            return true;
        } catch (\Exception $e) {
            Log::error('Session disconnect error: ' . $e->getMessage());
            return false;
        }
    }
}
