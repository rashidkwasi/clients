<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use App\Traits\HttpResponses;

class ClientsController extends Controller
{
    use HttpResponses;

    /**
     * Display all client records
     */
    public function allclients()
    {
        //$clients = Client::where('businessid', auth()->user()->businessid)->get();
        $clients = Client::all();

        return $this->success($clients);
    }

    /**
     * Create a new client record
     */
    public function createclient(Request $request)
    {
        DB::beginTransaction();

        try {
            $client = Client::create([
                'clientid' => $request->cleintid,
                'business_name' => $request->business_name,
                'business_owner' => $request->business_owner,
                'email' => $request->email,
                'telephone' => $request->telephone,
                'address' => $request->address,
                'city' => $request->city,
                'url' => $request->url,
                'icon' => $request->icon,
                'createdby' => auth()->user()->userid ?? 'system',
                'created_at' => $request->created_at,
                'modifiedby' => auth()->user()->userid ?? 'system',
                'modified_at' => $request->modified_at,
                'plan' => $request->plan,
                'status' => $request->status,
                'businessid' => $request->businessid,
            ]);

            DB::commit();
            return $this->success($client);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Show a single client record
     */
    public function show($id)
    {
        $client = Client::find($id);

        if (!$client) {
            return response()->json(['message' => 'Record not found'], 404);
        }

        return response()->json($client);
    }

    /**
     * Update a client record
     */
    public function updateclient(Request $request)
    {
        $client = Client::find($request->id);

        if (!$client) {
            return response()->json(['message' => 'Record not found'], 404);
        }

        $request->validate([
            'clientid' => 'sometimes|string|max:20|unique:clients,clientid,' . $client->id,
            'business_name' => 'sometimes|string|max:45',
            'business_owner' => 'sometimes|string|max:45',
            'email' => 'sometimes|email|max:128',
            'telephone' => 'sometimes|string|max:15',
            'address' => 'sometimes|string|max:45',
            'city' => 'sometimes|string|max:20',
            'url' => 'sometimes|string|max:256|nullable',
            'icon' => 'sometimes|string|max:256|nullable',
            'createdby' => 'sometimes|string|max:45|nullable',
            'created_at' => 'sometimes|date',
            'modifiedby' => 'sometimes|string|max:45|nullable',
            'modified_at' => 'sometimes|date',
            'plan' => 'sometimes|string|max:45|nullable',
            'status' => 'sometimes|string|max:45|nullable',
            'businessid' => 'sometimes|string|max:20',
        ]);

        $client->update([
            'clientid' => $request->cleintid ?? $client->cleintid,
            'business_name' => $request->business_name ?? $client->business_name,
            'business_owner' => $request->business_owner ?? $client->business_owner,
            'email' => $request->email ?? $client->email,
            'telephone' => $request->telephone ?? $client->telephone,
            'address' => $request->address ?? $client->address,
            'city' => $request->city ?? $client->city,
            'url' => $request->url ?? $client->url,
            'icon' => $request->icon ?? $client->icon,
            'createdby' => $request->createdby ?? $client->createdby,
            'created_at' => $request->created_at ?? $client->created_at,
            'modifiedby' => auth()->user()->userid ?? 'system',
            'modified_at' => $request->modified_at ?? $client->modified_at,
            'plan' => $request->plan ?? $client->plan,
            'status' => $request->status ?? $client->status,
            'businessid' => $request->businessid ?? $client->businessid,
        ]);

        return $this->success($client);
    }

    /**
     * Delete a client record
     */
    public function getClientInformation(Request $request)
    {

        $client = Client::where('clientid', $request->client)->first();

        // Get all invoices for the client
        $invoices = Invoice::where('clientid', $client->clientid)->get();

        // Get all payments for the client
        $payments = Payment::where('clientid', $client->clientid)->get();

        // Calculate the total invoice amount
        $totalInvoices = Invoice::where('clientid', $client->clientid)
            ->sum('totalamount');

        // Calculate the total payment amount
        $totalPayments = Payment::where('clientid', $client->clientid)
            ->sum('amount');

        // Calculate the outstanding balance
        $balance = $totalInvoices - $totalPayments;

        // Prepare the response payload
        $datapayload = [
            "datapayload" => [
                "client" => $client,
                "invoices" => $invoices,
                "payments" => $payments,
                "total_invoices" => $totalInvoices,
                "total_payments" => $totalPayments,
                "balance" => $balance,
            ]
        ];

        // Return the response
        return $this->success($datapayload);
    }

    public function getClientInformationphp(Request $request,Client $client)
    {

        $invoices = Invoice::where('clientid', $client->clientid)->get();

        $payments = Payment::where('clientid', $client->clientid)->get();

        $totalInvoices = Invoice::where('clientid', $client->clientid)
            ->sum('totalamount');

        $totalPayments = Payment::where('clientid', $client->clientid)
            ->sum('amount');

        $balance = $totalInvoices - $totalPayments;

        return view('statement', compact(
            'client',
            'invoices',
            'payments',
            'totalInvoices',
            'totalPayments',
            'balance'
        ));
    }
}
