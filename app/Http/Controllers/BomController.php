<?php

namespace App\Http\Controllers;

use App\Models\Bom;
use App\Support\ReferenceGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BomController extends Controller
{
    private const WITH = ['product:id,reference,name,unit', 'lines.material:id,reference,name,unit'];

    public function index(Request $request): JsonResponse
    {
        $query = Bom::with(self::WITH)->orderBy('id');

        if ($productId = $request->query('product_id')) {
            $query->where('product_id', $productId);
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(null));

        $bom = DB::transaction(function () use ($data) {
            $bom = Bom::create([
                'reference' => $data['reference'] ?? ReferenceGenerator::next('boms', 'BOM/'),
                'product_id' => $data['product_id'],
                'quantity' => $data['quantity'] ?? 1,
                'bom_type' => $data['bom_type'] ?? 'Manufacture',
            ]);

            $bom->lines()->createMany($data['lines']);

            return $bom;
        });

        return response()->json($bom->load(self::WITH), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(Bom::with(self::WITH)->findOrFail($id));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $bom = Bom::findOrFail($id);
        $data = $request->validate($this->rules($bom));

        DB::transaction(function () use ($bom, $data) {
            $bom->update(array_filter(
                [
                    'reference' => $data['reference'] ?? null,
                    'product_id' => $data['product_id'] ?? null,
                    'quantity' => $data['quantity'] ?? null,
                    'bom_type' => $data['bom_type'] ?? null,
                ],
                fn ($value) => $value !== null
            ));

            // Kalau "lines" dikirim, seluruh isi resep diganti.
            if (isset($data['lines'])) {
                $bom->lines()->delete();
                $bom->lines()->createMany($data['lines']);
            }
        });

        return response()->json($bom->fresh(self::WITH));
    }

    public function destroy(string $id): JsonResponse
    {
        $bom = Bom::findOrFail($id);

        try {
            $bom->delete(); // bom_lines ikut terhapus (cascade)
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'BoM tidak bisa dihapus karena sudah dipakai Manufacturing Order.',
            ], 409);
        }

        return response()->json(null, 204);
    }

    private function rules(?Bom $bom): array
    {
        $sometimes = $bom ? 'sometimes' : 'required';

        return [
            'reference' => ['nullable', 'string', 'max:50', Rule::unique('boms', 'reference')->ignore($bom?->id)],
            'product_id' => [$bom ? 'sometimes' : 'required', 'integer', 'exists:products,id'],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'bom_type' => ['nullable', 'string', 'max:50'],
            'lines' => [$sometimes, 'array', 'min:1'],
            'lines.*.material_id' => ['required', 'integer', 'distinct', 'exists:materials,id'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
        ];
    }
}
