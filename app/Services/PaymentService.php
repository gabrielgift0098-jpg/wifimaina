<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Transaction;
use App\Models\Account;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class PaymentService
{
    public function initiatePayment(Payment $payment, array $data)
    {
        try {
            switch ($payment->gateway) {
                case 'stripe':
                    return $this->initiateStripePayment($payment, $data);
                case 'bank':
                    return $this->initiateBankPayment($payment, $data);
                case 'mobile_money':
                    return $this->initiateMobileMoneyPayment($payment, $data);
                default:
                    return [
                        'success' => false,
                        'message' => 'Unsupported payment gateway',
                    ];
            }
        } catch (\Exception $e) {
            Log::error('Payment initiation error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Payment initiation failed',
            ];
        }
    }

    protected function initiateStripePayment(Payment $payment, array $data)
    {
        try {
            $stripe = new \Stripe\StripeClient(config('stripe.secret_key'));
            
            $intent = $stripe->paymentIntents->create([
                'amount' => $payment->amount * 100, // Convert to cents
                'currency' => $payment->currency,
                'metadata' => [
                    'transaction_id' => $payment->transaction_id,
                    'user_id' => $payment->transaction->account->user_id,
                ],
            ]);

            $payment->update([
                'gateway_transaction_id' => $intent->id,
                'response_payload' => $intent->toArray(),
            ]);

            return [
                'success' => true,
                'message' => 'Stripe payment initiated',
                'data' => [
                    'client_secret' => $intent->client_secret,
                    'payment_intent_id' => $intent->id,
                ],
            ];
        } catch (\Exception $e) {
            $payment->markAsFailed($e->getMessage());
            return [
                'success' => false,
                'message' => 'Stripe payment failed: ' . $e->getMessage(),
            ];
        }
    }

    protected function initiateBankPayment(Payment $payment, array $data)
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . config('bank.api_key'),
                'Content-Type' => 'application/json',
            ])->post(config('bank.api_url') . '/payments', [
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'reference' => $payment->transaction->reference,
                'callback_url' => route('api.payments.webhook', ['gateway' => 'bank']),
                'customer' => [
                    'email' => $payment->transaction->account->user->email,
                    'name' => $payment->transaction->account->user->name,
                ],
            ]);

            if ($response->successful()) {
                $responseData = $response->json();
                
                $payment->update([
                    'gateway_transaction_id' => $responseData['transaction_id'],
                    'response_payload' => $responseData,
                ]);

                return [
                    'success' => true,
                    'message' => 'Bank payment initiated',
                    'data' => $responseData,
                ];
            } else {
                $payment->markAsFailed($response->body());
                return [
                    'success' => false,
                    'message' => 'Bank payment failed: ' . $response->body(),
                ];
            }
        } catch (\Exception $e) {
            $payment->markAsFailed($e->getMessage());
            return [
                'success' => false,
                'message' => 'Bank payment failed: ' . $e->getMessage(),
            ];
        }
    }

    protected function initiateMobileMoneyPayment(Payment $payment, array $data)
    {
        try {
            $phone = $data['phone'] ?? $payment->transaction->account->user->phone;
            
            if (!$phone) {
                return [
                    'success' => false,
                    'message' => 'Phone number required for mobile money payment',
                ];
            }

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $this->getMpesaToken(),
                'Content-Type' => 'application/json',
            ])->post('https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest', [
                'BusinessShortCode' => config('mpesa.shortcode'),
                'Password' => $this->getMpesaPassword(),
                'Timestamp' => now()->format('YmdHis'),
                'TransactionType' => 'CustomerPayBillOnline',
                'Amount' => $payment->amount,
                'PartyA' => $phone,
                'PartyB' => config('mpesa.shortcode'),
                'PhoneNumber' => $phone,
                'CallBackURL' => route('api.payments.webhook', ['gateway' => 'mobile_money']),
                'AccountReference' => $payment->transaction->reference,
                'TransactionDesc' => 'Hotspot Billing Payment',
            ]);

            if ($response->successful()) {
                $responseData = $response->json();
                
                $payment->update([
                    'gateway_transaction_id' => $responseData['CheckoutRequestID'],
                    'response_payload' => $responseData,
                ]);

                return [
                    'success' => true,
                    'message' => 'Mobile money payment initiated',
                    'data' => $responseData,
                ];
            } else {
                $payment->markAsFailed($response->body());
                return [
                    'success' => false,
                    'message' => 'Mobile money payment failed: ' . $response->body(),
                ];
            }
        } catch (\Exception $e) {
            $payment->markAsFailed($e->getMessage());
            return [
                'success' => false,
                'message' => 'Mobile money payment failed: ' . $e->getMessage(),
            ];
        }
    }

    public function handleWebhook($gateway, $payload, $signature)
    {
        try {
            switch ($gateway) {
                case 'stripe':
                    return $this->handleStripeWebhook($payload, $signature);
                case 'bank':
                    return $this->handleBankWebhook($payload, $signature);
                case 'mobile_money':
                    return $this->handleMobileMoneyWebhook($payload, $signature);
                default:
                    return [
                        'success' => false,
                        'message' => 'Unsupported gateway',
                    ];
            }
        } catch (\Exception $e) {
            Log::error('Webhook handling error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Webhook processing failed',
            ];
        }
    }

    protected function handleStripeWebhook($payload, $signature)
    {
        $endpointSecret = config('stripe.webhook_secret');
        
        try {
            $event = \Stripe\Webhook::constructEvent($payload, $signature, $endpointSecret);
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Invalid signature',
            ];
        }

        switch ($event->type) {
            case 'payment_intent.succeeded':
                return $this->processStripePaymentSuccess($event->data->object);
            case 'payment_intent.payment_failed':
                return $this->processStripePaymentFailure($event->data->object);
            default:
                return [
                    'success' => true,
                    'message' => 'Event not handled',
                ];
        }
    }

    protected function processStripePaymentSuccess($paymentIntent)
    {
        $payment = Payment::where('gateway_transaction_id', $paymentIntent->id)->first();
        
        if (!$payment) {
            return [
                'success' => false,
                'message' => 'Payment not found',
            ];
        }

        $payment->markAsCompleted();
        $payment->transaction->markAsCompleted();
        
        // Add funds to account
        $account = $payment->transaction->account;
        $account->add($payment->amount);

        return [
            'success' => true,
            'message' => 'Payment processed successfully',
        ];
    }

    protected function processStripePaymentFailure($paymentIntent)
    {
        $payment = Payment::where('gateway_transaction_id', $paymentIntent->id)->first();
        
        if ($payment) {
            $payment->markAsFailed('Payment failed');
            $payment->transaction->markAsFailed();
        }

        return [
            'success' => true,
            'message' => 'Payment failure processed',
        ];
    }

    protected function handleBankWebhook($payload, $signature)
    {
        // Verify signature
        $expectedSignature = hash_hmac('sha256', $payload, config('bank.api_secret'));
        
        if (!hash_equals($expectedSignature, $signature)) {
            return [
                'success' => false,
                'message' => 'Invalid signature',
            ];
        }

        $data = json_decode($payload, true);
        
        if ($data['status'] === 'success') {
            $payment = Payment::where('gateway_transaction_id', $data['transaction_id'])->first();
            
            if ($payment) {
                $payment->markAsCompleted();
                $payment->transaction->markAsCompleted();
                
                $account = $payment->transaction->account;
                $account->add($payment->amount);
            }
        }

        return [
            'success' => true,
            'message' => 'Bank webhook processed',
        ];
    }

    protected function handleMobileMoneyWebhook($payload, $signature)
    {
        $data = json_decode($payload, true);
        
        if ($data['ResultCode'] === 0) {
            $payment = Payment::where('gateway_transaction_id', $data['CheckoutRequestID'])->first();
            
            if ($payment) {
                $payment->markAsCompleted();
                $payment->transaction->markAsCompleted();
                
                $account = $payment->transaction->account;
                $account->add($payment->amount);
            }
        }

        return [
            'success' => true,
            'message' => 'Mobile money webhook processed',
        ];
    }

    protected function getMpesaToken()
    {
        $response = Http::withBasicAuth(
            config('mpesa.consumer_key'),
            config('mpesa.consumer_secret')
        )->get('https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials');

        return $response->json()['access_token'];
    }

    protected function getMpesaPassword()
    {
        $timestamp = now()->format('YmdHis');
        $shortcode = config('mpesa.shortcode');
        $passkey = config('mpesa.passkey');
        
        return base64_encode($shortcode . $passkey . $timestamp);
    }
}
