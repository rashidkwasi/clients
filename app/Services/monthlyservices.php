<?php


namespace App\Services;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Plan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MonthlyBillingService
{
    /**
     * Bill every Active client one Maintenance Fee invoice for the current month.
     *
     * @param Carbon|null $date Date to bill for (defaults to now).
     * @param string $createdby Attribution for the created invoice.
     * @return array{billed:int,skipped:int,errors:array<int,string>,month:string,year:string}
     */
    public function billClientsMonthly(?Carbon $date = null, string $createdby = 'system'): array
    {
        $now = $date ?? now();

        $month = $now->format('m');                       // '01' … '12'
        $year = $now->format('Y');                       // '2026'
        $description = 'Maint. Fee ' . $now->format('M-Y');     // 'Maint. Fee Jan-2026'

        $periodStart = $now->copy()->startOfMonth();
        $periodEnd = $now->copy()->endOfMonth();
        $dueDate = $periodEnd->copy()->addDays(7);

        $billed = 0;
        $skipped = 0;
        $errors = [];

        $clients = Client::where('status', 'Active')->get();

        foreach ($clients as $client) {
            DB::beginTransaction();

            try {
                $plan = Plan::where('planid', $client->plan)->first();

                if (!$plan) {
                    DB::rollBack();
                    $skipped++;
                    $errors[] = "Client {$client->clientid}: plan '{$client->plan}' not found";
                    continue;
                }

                // Guard: don't bill the same client twice for the same month/year
                $already = Invoice::where('clientid', $client->clientid)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->where('item', 'Maintenance Fee')
                    ->exists();

                if ($already) {
                    DB::rollBack();
                    $skipped++;
                    continue;
                }

                $amount = (float)$plan->monthly_fee;
                $nextNo = $this->nextInvoiceNo();

                Invoice::create([
                    'invoiceno' => $nextNo,
                    'period_start' => $periodStart->toDateString(),
                    'period_end' => $periodEnd->toDateString(),
                    'month' => $month,
                    'year' => $year,
                    'clientid' => $client->clientid,
                    'totalamount' => $amount,
                    'paidamount' => 0,
                    'duedate' => $dueDate->toDateString(),
                    'status' => 0,
                    'businessid' => $client->businessid,
                    'createdby' => $createdby,
                    'created_at' => $now,
                    'item' => 'Maintenance Fee',
                    'description' => $description,
                    'tdate' => $now,
                ]);

                DB::commit();
                $billed++;
            } catch (\Throwable $e) {
                DB::rollBack();
                $errors[] = "Client {$client->clientid}: " . $e->getMessage();
                Log::error("Monthly billing failed for {$client->clientid}: " . $e->getMessage());
            }
        }

        return [
            'month' => $month,
            'year' => $year,
            'billed' => $billed,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * Next invoice number: 'INV' + (current row count + 1).
     *
     * NOTE: row-count is not race-safe under concurrent billing runs.
     * If that becomes a problem, switch to max(id)+1 or a DB sequence.
     */
    protected function nextInvoiceNo(): string
    {
        return 'INV' . (Invoice::count() + 1);
    }
}
