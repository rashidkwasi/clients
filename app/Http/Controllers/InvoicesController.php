<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use App\Traits\HttpResponses;
use App\Services\SmsService;
use App\Models\Customer;
use App\Services\MonthlyBillingService;

class InvoicesController extends Controller
{
    use HttpResponses;

    /**
     * Display a listing of the resource.
     */
    public function allInvoices()
    {
        $invoices = Invoice::all();
        return $this->success($invoices);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function createInvoice(Request $request)
    {
        DB::beginTransaction();

        try {
            $validatedData = $request->validate([
                'invoiceno' => 'required|string|max:20|unique:invoices,invoiceno',
                'period_start' => 'required|date',
                'period_end' => 'required|date',
                'clientid' => 'required|string',
                'month' => 'required|string|max:2',
                'year' => 'required|string|max:4',
                'item'=> 'required|string|max:45',
                'description' => 'sometimes|string|max:45',
                'tdate'       => 'sometimes|date',
                'totalamount' => 'required|numeric',
                'paidamount' => 'required|numeric',
                'duedate' => 'required|date',
                'status' => 'required|integer',
                'businessid' => 'required|string|max:45',
                'createdby' => 'required|string|max:45',
                'created_at' => 'required|date',
            ]);

            $invoice = Invoice::create([
                'invoiceno' => $request->invoiceno,
                'period_start' => $request->period_start,
                'period_end' => $request->period_end,
                'month' => $request->month,
                'year' => $request->year,
                'clientid' => $request->clientid,
                'description'=>$request->description,
                'item'=>$request->item,
                'tdate'=>$request->tdate,
                'totalamount' => $request->totalamount,
                'paidamount' => $request->paidamount,
                'duedate' => $request->duedate,
                'status' => $request->status,
                'businessid' => $request->businessid ?? '',
                'createdby' => $request->businessid ?? 'system',
                'created_at' => $request->created_at,
            ]);



            DB::commit();
            // Send SMS notification after invoice creation
            $this->sendInvoiceSms($invoice);
            return $this->success($invoice, 'Invoice created successfully', 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Send SMS notification for invoice creation
     */
    private function sendInvoiceSms($invoice)
    {
        // You can implement the logic to find customer information from invoice data
        // For now, we'll just log that the method was called
        \Log::info("Invoice created - SMS notification would be sent here");

        // Example implementation if you have customer information in the invoice:
        // $customer = Customer::where('businessid', $invoice->businessid)->first();
        // if ($customer && $customer->telephone) {
        //     $smsService = new SmsService();
        //     $message = "Invoice {$invoice->invoiceno} created for amount GHS {$invoice->totalamount}. Due date: {$invoice->duedate}";
        //     $smsService->sendSms($customer->telephone, $message);
        // }
    }

    /**
     * Display the specified resource.
     */
    public function show($invoice)
    {
        $invoice = Invoice::find($invoice);

        if (!$invoice) {
            return response()->json(['message' => 'Record not found'], 404);
        }

        // Ensure business ID filtering for data isolation
        if ($invoice->businessid !== auth()->user()->businessid) {
            return response()->json(['message' => 'Unauthorized access to this record'], 403);
        }

        return $this->success($invoice);
    }

    /**
     * Update the specified resource in storage.
     */
    public function updateInvoice(Request $request)
    {
        DB::beginTransaction();

        try {
            $invoice = Invoice::find($request->id);

            if (!$invoice) {
                return response()->json(['message' => 'Record not found'], 404);
            }

            // Ensure business ID filtering for data isolation
            if ($invoice->businessid !== auth()->user()->businessid) {
                return response()->json(['message' => 'Unauthorized access to this record'], 403);
            }

            $validatedData = $request->validate([
                'invoiceno' => 'string|max:20|unique:invoices,invoiceno,' . $invoice->id,
                'period_start' => 'date',
                'period_end' => 'date',
                'month' => 'string|max:2',
                'year' => 'string|max:4',
                'totalamount' => 'numeric',
                'paidamount' => 'numeric',
                'duedate' => 'date',
                'status' => 'integer',
                'businessid' => 'string|max:45',
                'clientid' => 'string|max:45',
                'createdby' => 'string|max:45',
                'created_at' => 'date',
            ]);

            $invoice->update([
                'invoiceno' => $request->invoiceno ?? $invoice->invoiceno,
                'period_start' => $request->period_start ?? $invoice->period_start,
                'period_end' => $request->period_end ?? $invoice->period_end,
                'month' => $request->month ?? $invoice->month,
                'year' => $request->year ?? $invoice->year,
                'totalamount' => $request->totalamount ?? $invoice->totalamount,
                'paidamount' => $request->paidamount ?? $invoice->paidamount,
                'duedate' => $request->duedate ?? $invoice->duedate,
                'status' => $request->status ?? $invoice->status,
                'businessid' => $request->businessid ?? $invoice->businessid,
                'createdby' => $request->createdby ?? $invoice->createdby,
                'created_at' => $request->created_at ?? $invoice->created_at,
                'modifiedby' => auth()->user()->userid ?? 'system',
            ]);

            DB::commit();
            return $this->success($invoice, 'Invoice updated successfully');

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($invoiceId)
    {
        DB::beginTransaction();

        try {
            $invoice = Invoice::find($invoiceId);

            if (!$invoice) {
                return response()->json(['message' => 'Record not found'], 404);
            }

            // Ensure business ID filtering for data isolation
            if ($invoice->businessid !== auth()->user()->businessid) {
                return response()->json(['message' => 'Unauthorized access to this record'], 403);
            }

            $invoice->delete();

            DB::commit();
            return $this->success(null, 'Invoice deleted successfully');

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Monthly billing run — call at the start of every month.
     * Bills every Active client one Maintenance Fee invoice for the current month,
     * using the monthly_fee of the plan they are subscribed to.
     */


    public function billClientsMonthly(MonthlyBillingService $billing)
    {
        $result = $billing->billClientsMonthly();

        return $this->success(
            $result,
            "Billed {$result['billed']} client(s), skipped {$result['skipped']}"
        );
    }
//    public function billClientsMonthly()
//    {
//        $now = now();
//        $month = $now->format('m');          // '01' … '12'
//        $year  = $now->format('Y');          // '2026'
//        $description = 'Maint. Fee ' . $now->format('M-Y'); // 'Maint. Fee Jan-2026'
//
//        // period = whole current month
//        $periodStart = $now->copy()->startOfMonth();
//        $periodEnd   = $now->copy()->endOfMonth();
//        $dueDate     = $periodEnd->copy()->addDays(7);
//
//        $billed = 0;
//        $skipped = 0;
//        $errors = [];
//
//        // Active clients only
//        $clients = Client::where('status', 'Active')->get();
//
//        foreach ($clients as $client) {
//            DB::beginTransaction();
//            try {
//                // Resolve the plan's monthly fee by planid
//                $plan = Plan::where('planid', $client->plan)->first();
//
//                if (!$plan) {
//                    DB::rollBack();
//                    $skipped++;
//                    $errors[] = "Client {$client->clientid}: plan '{$client->plan}' not found";
//                    continue;
//                }
//
//                $amount = (float) $plan->monthly_fee;
//
//                // Avoid double-billing the same client for the same month/year
//                $already = Invoice::where('clientid', $client->clientid)
//                    ->where('month', $month)
//                    ->where('year', $year)
//                    ->where('item', 'Maintenance Fee')
//                    ->exists();
//
//                if ($already) {
//                    DB::rollBack();
//                    $skipped++;
//                    continue;
//                }
//
//                // Invoice number: 'INV' + current row count + 1
//                $nextNo = 'INV' . (Invoice::count() + 1);
//
//                Invoice::create([
//                    'invoiceno'    => $nextNo,
//                    'period_start' => $periodStart->toDateString(),
//                    'period_end'   => $periodEnd->toDateString(),
//                    'month'        => $month,
//                    'year'         => $year,
//                    'clientid'     => $client->clientid,
//                    'totalamount'  => $amount,
//                    'paidamount'   => 0,
//                    'duedate'      => $dueDate->toDateString(),
//                    'status'       => 0,
//                    'businessid'   => $client->businessid,
//                    'createdby'    => 'system',
//                    'created_at'   => $now,
//                    'item'         => 'Maintenance Fee',
//                    'description'  => $description,
//                    'tdate'        => $now,
//                ]);
//
//                DB::commit();
//                $billed++;
//            } catch (\Exception $e) {
//                DB::rollBack();
//                $errors[] = "Client {$client->clientid}: " . $e->getMessage();
//                \Log::error("Monthly billing failed for {$client->clientid}: " . $e->getMessage());
//            }
//        }
//
//        return $this->success([
//            'month'   => $month,
//            'year'    => $year,
//            'billed'  => $billed,
//            'skipped' => $skipped,
//            'errors'  => $errors,
//        ], "Billed {$billed} client(s), skipped {$skipped}");
//    }
}
