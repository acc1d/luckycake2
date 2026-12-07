<?php

namespace App\Http\Controllers;

use App\Models\Bom;
use App\Models\ManufacturingOrder;
use App\Models\Material;
use App\Models\Product;
use App\Support\ReferenceGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManufacturingOrderController extends Controller
{
    private const WITH = ['product:id,reference,name,unit', 'bom:id,reference,product_id,quantity'];

    public function index(Request $request): JsonResponse
    {
        $query = ManufacturingOrder::with(self::WITH)->orderBy('id');

        if ($state = $request->query('state')) {
            $query->where('state', $state);
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'bom_id' => ['required', 'integer', 'exists:boms,id'],
            'quantity_to_produce' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'planned_date' => ['nullable', 'date'],
            'responsible' => ['nullable', 'string', 'max:255'],
        ]);

        $this->assertBomMatchesProduct($data['bom_id'], $data['product_id']);

        $mo = DB::transaction(function () use ($data) {
            return ManufacturingOrder::create($data + [
                'reference' => ReferenceGenerator::next('manufacturing_orders', 'MO/'),
                'state' => 'Draft',
            ]);
        });

        return response()->json($mo->load(self::WITH), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(ManufacturingOrder::with(self::WITH)->findOrFail($id));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['sometimes', 'required', 'integer', 'exists:products,id'],
            'bom_id' => ['sometimes', 'required', 'integer', 'exists:boms,id'],
            'quantity_to_produce' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:99999999'],
            'planned_date' => ['nullable', 'date'],
            'responsible' => ['nullable', 'string', 'max:255'],
            'state' => ['sometimes', 'required', 'in:'.implode(',', ManufacturingOrder::STATES)],
        ]);

        $mo = DB::transaction(function () use ($id, $data) {
            $mo = ManufacturingOrder::lockForUpdate()->findOrFail($id);

            if ($mo->state === 'Done') {
                $this->fail('state', 'MO yang sudah Done tidak bisa diubah lagi.');
            }

            $newState = $data['state'] ?? $mo->state;
            unset($data['state']);

            $mo->fill($data);
            $this->assertBomMatchesProduct($mo->bom_id, $mo->product_id);

            if ($newState !== $mo->state) {
                // Hanya boleh maju satu langkah: Draft -> Confirmed -> In Progress -> Done
                $current = array_search($mo->state, ManufacturingOrder::STATES, true);
                $target = array_search($newState, ManufacturingOrder::STATES, true);

                if ($target !== $current + 1) {
                    $this->fail('state', "Status tidak bisa berubah dari {$mo->state} ke {$newState}. Urutannya: Draft → Confirmed → In Progress → Done.");
                }

                if ($newState === 'Done') {
                    $this->consumeAndProduce($mo);
                }

                $mo->state = $newState;
            }

            $mo->save();

            return $mo;
        });

        return response()->json($mo->fresh(self::WITH));
    }

    public function destroy(string $id): JsonResponse
    {
        $mo = ManufacturingOrder::findOrFail($id);

        if ($mo->state === 'Done') {
            return response()->json(['message' => 'MO yang sudah Done tidak bisa dihapus.'], 422);
        }

        $mo->delete();

        return response()->json(null, 204);
    }

    /** Saat MO Done: stok bahan berkurang, stok produk bertambah. */
    private function consumeAndProduce(ManufacturingOrder $mo): void
    {
        $bom = Bom::with('lines')->findOrFail($mo->bom_id);
        $produce = (float) $mo->quantity_to_produce;
        $factor = $produce / (float) $bom->quantity; // BoM berlaku untuk "bom.quantity" produk

        $needs = [];
        $shortages = [];

        foreach ($bom->lines as $line) {
            $material = Material::lockForUpdate()->findOrFail($line->material_id);
            $needed = round((float) $line->quantity * $factor, 4);

            if (! $material->track_inventory) {
                continue;
            }

            if ((float) $material->qty_on_hand < $needed) {
                $shortages[] = "{$material->name}: butuh {$needed} {$material->unit}, stok {$material->qty_on_hand}";
            }

            $needs[] = [$material, $needed];
        }

        if ($shortages) {
            $this->fail('state', 'Stok bahan tidak cukup — '.implode('; ', $shortages));
        }

        foreach ($needs as [$material, $needed]) {
            $material->qty_on_hand = round((float) $material->qty_on_hand - $needed, 4);
            $material->save();
        }

        $product = Product::lockForUpdate()->findOrFail($mo->product_id);
        if ($product->track_inventory) {
            $product->qty_on_hand = round((float) $product->qty_on_hand + $produce, 4);
            $product->save();
        }
    }

    private function assertBomMatchesProduct(int|string $bomId, int|string $productId): void
    {
        if (! Bom::where('id', $bomId)->where('product_id', $productId)->exists()) {
            $this->fail('bom_id', 'BoM yang dipilih bukan untuk produk ini.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
