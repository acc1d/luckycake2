<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Support\ReferenceGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderController extends Controller
{
    private const WITH = ['vendor:id,name', 'lines.material:id,reference,name,unit'];

    public function index(Request $request): JsonResponse
    {
        $query = PurchaseOrder::with(self::WITH)->orderBy('id');

        if ($state = $request->query('state')) {
            $query->where('state', $state);
        }
        if ($billingStatus = $request->query('billing_status')) {
            $query->where('billing_status', $billingStatus);
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(false));

        $po = DB::transaction(function () use ($data) {
            $po = PurchaseOrder::create([
                'reference' => ReferenceGenerator::next('purchase_orders', 'P'),
                'vendor_id' => $data['vendor_id'],
                'vendor_reference' => $data['vendor_reference'] ?? null,
                'order_date' => $data['order_date'] ?? now()->toDateString(),
                'state' => 'RFQ',
            ]);

            $this->saveLines($po, $data['lines']);

            return $po;
        });

        return response()->json($po->load(self::WITH), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(PurchaseOrder::with(self::WITH)->findOrFail($id));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate($this->rules(true));

        $po = DB::transaction(function () use ($id, $data) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($id);

            // Kalau sudah Purchase Order, tidak bisa diedit lagi.
            if ($po->state === 'Purchase Order') {
                $this->fail('state', 'Purchase Order tidak bisa diedit lagi.');
            }

            // State yang sama dengan sekarang dianggap tidak berubah (aman untuk tombol Save di frontend).
            if (isset($data['state']) && $data['state'] !== $po->state) {
                $current = array_search($po->state, PurchaseOrder::STATES, true);
                $target = array_search($data['state'], PurchaseOrder::STATES, true);

                if ($target !== $current + 1) {
                    $this->fail('state', "Status hanya boleh maju satu tahap: RFQ → RFQ Sent → Purchase Order.");
                }

                $po->state = $data['state'];
                if ($data['state'] === 'Purchase Order') {
                    // Bill baru boleh dibuat setelah barang diterima (lihat receive()).
                    $po->billing_status = 'Nothing to Bill';
                    $po->receipt_status = 'Not Received';
                    $po->confirmation_date = now()->toDateString();
                }
            }

            foreach (['vendor_id', 'vendor_reference', 'order_date'] as $field) {
                if (array_key_exists($field, $data) && ! ($field === 'vendor_id' && $data[$field] === null)) {
                    $po->{$field} = $data[$field];
                }
            }

            $po->save();

            if (isset($data['lines'])) {
                $po->lines()->delete();
                $this->saveLines($po, $data['lines']);
            }

            return $po;
        });

        return response()->json($po->fresh(self::WITH));
    }

    /**
     * Receive: barang dari vendor diterima di gudang.
     * - qty_on_hand setiap bahan baku bertambah sesuai quantity baris PO
     * - receipt_status menjadi Fully Received, receipt_date diisi hari ini
     * - billing_status Nothing to Bill menjadi Waiting Bills (Bill baru bisa dibuat)
     *
     * Semua dalam satu transaksi. Baris PO dikunci (lockForUpdate) sebelum status dicek,
     * sehingga request bersamaan untuk PO yang sama tidak bisa menambah stok dua kali.
     */
    public function receive(string $id): JsonResponse
    {
        $po = DB::transaction(function () use ($id) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($id);

            if ($po->state !== 'Purchase Order') {
                $this->fail('state', 'Hanya Purchase Order yang bisa di-Receive.');
            }
            if ($po->receipt_status === 'Fully Received') {
                $this->fail('receipt_status', 'Barang untuk PO ini sudah diterima.');
            }

            $lines = $po->lines()->get();
            if ($lines->isEmpty()) {
                $this->fail('lines', 'Purchase Order tidak punya baris material.');
            }

            foreach ($lines as $line) {
                $updated = Material::whereKey($line->material_id)->increment('qty_on_hand', $line->quantity);
                if ($updated === 0) {
                    $this->fail('lines', "Material dengan id {$line->material_id} tidak ditemukan.");
                }
            }

            $po->receipt_status = 'Fully Received';
            $po->receipt_date = now()->toDateString();
            // Jangan menimpa status penagihan yang sudah berjalan (mis. PO lama yang sudah Fully Billed).
            if ($po->billing_status === 'Nothing to Bill') {
                $po->billing_status = 'Waiting Bills';
            }
            $po->save();

            return $po;
        });

        return response()->json($po->fresh(self::WITH));
    }

    public function destroy(string $id): JsonResponse
    {
        $po = PurchaseOrder::findOrFail($id);

        if ($po->state === 'Purchase Order') {
            return response()->json(['message' => 'Purchase Order tidak bisa dihapus.'], 422);
        }

        $po->delete(); // baris ikut terhapus (cascade)

        return response()->json(null, 204);
    }

    /**
     * Simpan baris dan hitung total di server:
     *   subtotal = qty x harga
     *   pajak    = (total subtotal yang kena pajak) x 11/12 x 12%
     *   total    = semua subtotal + pajak
     */
    private function saveLines(PurchaseOrder $po, array $lines): void
    {
        $materials = Material::whereIn('id', array_column($lines, 'material_id'))->get()->keyBy('id');

        $untaxed = 0.0;
        $taxable = 0.0;

        foreach ($lines as $line) {
            $price = $line['unit_price'] ?? $materials[$line['material_id']]->cost;
            $subtotal = round((float) $line['quantity'] * (float) $price, 2);

            // "tax" tidak dikirim => pajak default (12%). Dikirim null/kosong => tanpa pajak.
            $tax = array_key_exists('tax', $line) ? ($line['tax'] ?: null) : PurchaseOrderLine::DEFAULT_TAX;

            $po->lines()->create([
                'material_id' => $line['material_id'],
                'quantity' => $line['quantity'],
                'unit_price' => $price,
                'tax' => $tax,
                'subtotal' => $subtotal,
            ]);

            $untaxed += $subtotal;
            if ($tax !== null) {
                $taxable += $subtotal;
            }
        }

        $taxAmount = round($taxable * 11 / 12 * 0.12, 2);

        $po->update([
            'untaxed_amount' => round($untaxed, 2),
            'tax_amount' => $taxAmount,
            'total_amount' => round($untaxed + $taxAmount, 2),
        ]);
    }

    private function rules(bool $updating): array
    {
        return [
            'vendor_id' => [$updating ? 'sometimes' : 'required', 'integer', 'exists:vendors,id'],
            'vendor_reference' => ['nullable', 'string', 'max:255'],
            'order_date' => ['nullable', 'date'],
            'state' => ['sometimes', 'required', 'in:'.implode(',', PurchaseOrder::STATES)],
            'lines' => [$updating ? 'sometimes' : 'required', 'array', 'min:1'],
            'lines.*.material_id' => ['required', 'integer', 'exists:materials,id'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.tax' => ['nullable', 'string', 'max:100'],
        ];
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
