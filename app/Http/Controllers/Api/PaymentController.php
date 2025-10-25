<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PaymentController extends Controller
{
    protected $paymentService;

    public function __construct(PaymentService $paymentService)
    {
        $this->paymentService = $paymentService;
    }

    public function initiate(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0.01',
            'gateway' => 'required|in:stripe,bank,mobile_money',
            'currency' => 'sometimes|string|size:3',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = $request->user();
        $account = $user->account;

        // Create transaction
        $transaction = Transaction::create([
            'account_id' => $account->id,
            'amount' => $request->amount,
            'type' => 'topup',
            'status' => 'pending',
            'reference' => 'TXN-' . time() . '-' . $user->id,
            'description' => 'Account top-up',
        ]);

        // Create payment record
        $payment = Payment::create([
            'transaction_id' => $transaction->id,
            'gateway' => $request->gateway,
            'status' => 'pending',
            'amount' => $request->amount,
            'currency' => $request->currency ?? config('system.currency', 'USD'),
        ]);

        // Initiate payment with gateway
        $result = $this->paymentService->initiatePayment($payment, $request->all());

        return response()->json([
            'success' => $result['success'],
            'message' => $result['message'],
            'data' => $result['data'] ?? null,
        ]);
    }

    public function webhook(Request $request, $gateway)
    {
        $payload = $request->getContent();
        $signature = $request->header('X-Signature');

        $result = $this->paymentService->handleWebhook($gateway, $payload, $signature);

        return response()->json($result);
    }

    public function status(Request $request, $transactionId)
    {
        $transaction = Transaction::where('reference', $transactionId)
            ->whereHas('account.user', function ($query) use ($request) {
                $query->where('id', $request->user()->id);
            })
            ->with('payment')
            ->first();

        if (!$transaction) {
            return response()->json([
                'success' => false,
                'message' => 'Transaction not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'transaction' => $transaction,
                'payment' => $transaction->payment,
            ],
        ]);
    }

    public function history(Request $request)
    {
        $user = $request->user();
        
        $transactions = $user->transactions()
            ->with('payment')
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $transactions,
        ]);
    }
}
