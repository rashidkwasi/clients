<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Http;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\Log;

class PaystackController extends Controller
{
    public function verify(Request $request)
    {
        $request->validate([
            'reference'  => 'required|string',
            'invoice_id' => 'required|integer',
            'amount'     => 'required|numeric|min:0.01',
        ]);

        $reference = $request->reference;
        $invoiceId = $request->invoice_id;

        // Verify with Paystack
        $response = Http::withToken(config('services.paystack.secret_key'))
            ->get("https://api.paystack.co/transaction/verify/{$reference}");

        if (!$response->successful()) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to reach Paystack.',
            ], 500);
        }

        $body = $response->json();

        Log::info('Verify paystack', $body);

        if (!($body['status'] ?? false) || ($body['data']['status'] ?? '') !== 'success') {
            return response()->json([
                'success' => false,
                'message' => 'Payment not successful.',
            ], 400);
        }

       // $paidAmount   = $body['data']['amount'] / 100; // convert from kobo/pesewas
       // $paidCurrency = $body['data']['currency'];


        // ---- Top-level fields ----
        $apiStatus   = $body['status']  ?? false;
        $apiMessage  = $body['message'] ?? null;
        $data        = $body['data']    ?? [];

        // ---- Core transaction fields ----
        $txStatus         = $data['status']           ?? null;    // "success"
        $txReference      = $data['reference']        ?? null;    // "TPOS-2-1791743895346"
        $txReceipt        = $data['receipt_number']   ?? null;    // "10101"
        $txAmount         = $data['amount']           ?? 0;       // 110050 (in pesewas)
        $txRequestedAmt   = $data['requested_amount'] ?? 0;
        $txCurrency       = $data['currency']         ?? 'GHS';   // "GHS"
        $txChannel        = $data['channel']          ?? null;    // "mobile_money"
        $txGatewayResp    = $data['gateway_response'] ?? null;    // "Approved"
        $txPaidAt         = $data['paid_at']          ?? null;    // "2026-10-11T18:38:30.000Z"
        $txCreatedAt      = $data['created_at']       ?? null;
        $txFees           = $data['fees']             ?? 0;       // 2146 (pesewas)
        $txId             = $data['id']               ?? null;    // 6648112990
        $txDomain         = $data['domain']           ?? null;    // "test" or "live"

        // ---- Metadata (custom_fields you sent from the frontend) ----
        $metadata        = $data['metadata']            ?? [];
        $customFields    = $metadata['custom_fields']   ?? [];
        $invoiceRefFromMeta = null;
        $clientIdFromMeta   = null;

        foreach ($customFields as $field) {
            if (($field['variable_name'] ?? null) === 'invoice_ref') {
                $invoiceRefFromMeta = $field['value'] ?? null;
            }
            if (($field['variable_name'] ?? null) === 'client_id') {
                $clientIdFromMeta = $field['value'] ?? null;
            }
            if (($field['variable_name'] ?? null) === 'item') {
                $clientItemFromMeta = $field['value'] ?? null;
            }
            if (($field['variable_name'] ?? null) === 'description') {
                $clientDescriptionFromMeta = $field['value'] ?? null;
            }

        }

        // ---- Customer fields ----
        $customer        = $data['customer'] ?? [];
        $customerEmail   = $customer['email']         ?? null;
        $customerCode    = $customer['customer_code'] ?? null;
        $customerId      = $customer['id']            ?? null;

        // ---- Authorization (payment method details) ----
        $authorization   = $data['authorization'] ?? [];
        $authChannel     = $authorization['channel']      ?? null;   // "mobile_money"
        $authBank        = $authorization['bank']         ?? null;   // "MTN"
        $authBrand       = $authorization['brand']        ?? null;   // "Mtn"
        $authLast4       = $authorization['last4']        ?? null;   // "X987"
        $authMobile      = $authorization['mobile_money_number'] ?? null;
        $authCode        = $authorization['authorization_code']  ?? null;

        // ---- Convert amounts from smallest unit to main unit ----
        $paidAmount      = $txAmount       / 100;   // 110050 -> 1100.50 GHS
        $paidFees        = $txFees         / 100;   // 2146   -> 21.46 GHS
        $paidCurrency    = $txCurrency;             // "GHS"


        // Prevent duplicate processing
        if (Payment::where('paymentno', $reference)->exists()) {
            return response()->json([
                'success' => true,
                'message' => 'Payment already recorded.',
            ]);
        }

        $invoice = Invoice::findOrFail($invoiceId);

        // Record the payment
        Payment::create([
            'clientid'          => $invoice->clientid ?? 'system',
            'item'              => $clientItemFromMeta,
            'description'       => $clientDescriptionFromMeta,
            'invoiceno'         => $invoice->invoiceno,
            'paymentno'         => $txId,
            'amount'            => $paidAmount,
            'tdate'             => now(),
            'currency'          => $txCurrency,
            'channel'           => $authChannel,
            'bank'              => $authBank,
            'mobilenumber'      => $authMobile,
            'createdby'         => 'paystack',
            'fees'              => $paidFees,
            'businessid'        => $invoice->businessid,
            'reference'         => $reference,
            'receiptno'    => $txId,

        ]);

        // Update the invoice's paid amount
        $invoice->paidamount = ($invoice->paidamount ?? 0) + $paidAmount;
        $invoice->save();

        return response()->json([
            'success' => true,
            'message' => 'Payment verified and recorded.',
        ]);
    }


    public function webhook(Request $request)
    {
        $secret = config('services.paystack.secret_key');

        // Verify webhook signature
        $signature = $request->header('x-paystack-signature');
        $computed  = hash_hmac('sha512', $request->getContent(), $secret);



        if ($signature !== $computed) {
            return response()->json(['status' => 'invalid signature'], 401);
        }

        $event = $request->input('event');

        Log::info('Webhook received - header'.$event);

        if ($event === 'charge.success') {
            $data      = $request->input('data');
            $reference = $data['reference'];
            $amount    = $data['amount'] / 100;
            $txtCurrency = $data['currency'];
            $authChannel = $data['channel'];
            $txFees      = $data['fees'];
            $txId        = $data['id'];
            $invoiceId = $data['metadata']['custom_fields'][0]['value'] ?? null;

            if ($invoiceId && !Payment::where('reference', $reference)->exists()) {
                $invoice = Invoice::find($invoiceId);
                if ($invoice) {
                    Payment::create([
                       // 'clientid'          => $invoice->clientid,
                       // 'invoice_id'        => $invoice->invoiceno,
                       // 'payment_reference' => $reference,
                       // 'amount'            => $amount,
                       // 'payment_date'      => now(),
                       // 'method'            => 'Paystack',

                        'clientid'          => $invoice->clientid ?? 'system',
                        'item'              => $reference,
                        'description'       => $reference,
                        'invoiceno'         => $invoice->invoiceno,
                        'paymentno'         => $reference,
                        'amount'            => $amount,
                        'tdate'             => now(),
                        'currency'          => $txtCurrency,
                        'channel'           => $authChannel,
                        'bank'              => 'authBank',
                        'mobilenumber'      => 'authMobile',
                        'createdby'         => 'paystack',
                        'fees'              => 0,
                        'businessid'        => 'businessid',
                        'reference'         => $txId,
                        'receiptno'    => 'receiptno',
                    ]);

                    $invoice->paidamount = ($invoice->paidamount ?? 0) + $amount;
                    $invoice->save();
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
