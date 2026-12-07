<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\PurchaseOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillController extends Controller
{
    private const WITH = ['vendor:id,name', 'purchaseOrder:id,reference,vendor_id,total_amount,billing_status'];

    public function index(Request $request): JsonResponse
    {
        $query = Bill::with(self::WITH)->orderBy('id');
        if ($state = $request->query('state')) {
            $query->where('state', $state);
        }
        if ($paymentState = $request->query('payment_state')) {
            $query->where('payment_state', $paymentState);
        }
        return response()->json($query->get());
    }

    /** Create Bill / Save Draft. Nilai total selalu disalin dari Purchase Order. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'purchase_order_id' => ['required', 'integer', 'exists:purchase_orders,id'],
            'bill_reference' => ['nullable', 'string', 'max:255'],
            'bill_date' => ['nullable', 'date'],
            'accounting_date' => ['nullable', 'date'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
        ]);

        $bill = DB::transaction(function () use ($data) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($data['purchase_order_id']);
            if ($po->state !== 'Purchase Order') {
                $this->fail('purchase_order_id', 'Bill hanya bisa dibuat dari Purchase Order yang sudah dikonfirmasi.');
            }
            if ($po->billing_status !== 'Waiting Bills') {
                $this->fail('purchase_order_id', 'Purchase Order ini tidak sedang menunggu Bill atau sudah ditagihkan.');
            }

            $bill = Bill::create([
                'purchase_order_id' => $po->id,
                'vendor_id' => $po->vendor_id,
                'bill_reference' => $data['bill_reference'] ?? null,
                'bill_date' => $data['bill_date'] ?? now()->toDateString(),
                'accounting_date' => $data['accounting_date'] ?? ($data['bill_date'] ?? now()->toDateString()),
                'payment_terms' => $data['payment_terms'] ?? null,
                'state' => 'Draft',
                'payment_state' => 'Not Paid',
                'untaxed_amount' => $po->untaxed_amount,
                'tax_amount' => $po->tax_amount,
                'total_amount' => $po->total_amount,
                'amount_due' => $po->total_amount,
            ]);

            $po->update(['billing_status' => 'Fully Billed']);
            return $bill;
        });

        return response()->json($bill->load(self::WITH), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(Bill::with(self::WITH)->findOrFail($id));
    }

    /** Hanya Bill Draft yang boleh diedit. Nilai total tetap bersumber dari PO. */
    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'bill_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'bill_date' => ['sometimes', 'nullable', 'date'],
            'accounting_date' => ['sometimes', 'nullable', 'date'],
            'payment_terms' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $bill = Bill::findOrFail($id);
        if ($bill->state !== 'Draft') {
            $this->fail('state', 'Hanya Bill Draft yang bisa diedit.');
        }
        $bill->update($data);
        return response()->json($bill->fresh(self::WITH));
    }

    public function destroy(string $id): JsonResponse
    {
        $bill = DB::transaction(function () use ($id) {
            $bill = Bill::lockForUpdate()->findOrFail($id);
            if ($bill->state !== 'Draft') {
                $this->fail('state', 'Hanya Bill Draft yang bisa dihapus.');
            }
            $po = PurchaseOrder::lockForUpdate()->findOrFail($bill->purchase_order_id);
            $bill->delete();
            $po->update(['billing_status' => 'Waiting Bills']);
            return $bill;
        });
        return response()->json(null, 204);
    }

    /** Post Bill dan buat nomor BILL/YYYY/MM/0001. */
    public function post(string $id): JsonResponse
    {
        $bill = DB::transaction(function () use ($id) {
            $bill = Bill::lockForUpdate()->findOrFail($id);
            if ($bill->state !== 'Draft') {
                $this->fail('state', 'Hanya Bill Draft yang bisa di-Post.');
            }
            $date = $bill->bill_date?->format('Y-m-d') ?? now()->toDateString();
            $period = \Illuminate\Support\Carbon::parse($date)->format('Y/m');
            $prefix = "BILL/{$period}/";
            $last = Bill::where('reference', 'like', $prefix.'%')->orderByDesc('id')->lockForUpdate()->value('reference');
            $number = $last ? ((int) substr($last, strrpos($last, '/') + 1)) + 1 : 1;
            $bill->reference = $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
            $bill->state = 'Posted';
            $bill->save();
            return $bill;
        });
        return response()->json($bill->fresh(self::WITH));
    }

    /** Register Payment + Validate: skema Notion mencatat pelunasan penuh. */
    public function payments(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'payment_journal' => ['required', 'string', 'max:255'],
            'payment_date' => ['required', 'date'],
            'payment_memo' => ['nullable', 'string', 'max:255'],
        ]);

        $bill = DB::transaction(function () use ($id, $data) {
            $bill = Bill::lockForUpdate()->findOrFail($id);
            if ($bill->state !== 'Posted') {
                $this->fail('state', 'Bill harus di-Post sebelum pembayaran divalidasi.');
            }
            if ($bill->payment_state === 'Paid') {
                $this->fail('payment_state', 'Bill ini sudah lunas.');
            }
            $bill->update($data + [
                'amount_due' => 0,
                'payment_state' => 'Paid',
            ]);
            return $bill;
        });
        return response()->json($bill->fresh(self::WITH));
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
