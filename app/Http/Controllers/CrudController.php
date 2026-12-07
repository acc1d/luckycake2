<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesImages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Dasar CRUD untuk Product, Material, dan Vendor (ketiganya punya gambar).
 */
abstract class CrudController extends Controller
{
    use HandlesImages;

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    /** Folder penyimpanan gambar di disk "public". */
    abstract protected function imageDir(): string;

    /** Aturan validasi (tanpa aturan gambar). $record = null saat membuat baru. */
    abstract protected function rules(?Model $record): array;

    protected function searchable(): array
    {
        return ['name', 'reference'];
    }

    /** Filter lewat query string, mis. ?status=Active. */
    protected function filterable(): array
    {
        return ['status'];
    }

    protected function relations(): array
    {
        return [];
    }

    /** Kolom yang punya default di database: kalau dikirim null, dilewati. */
    protected function defaulted(): array
    {
        return [];
    }

    /** "required" saat membuat, "sometimes|required" saat update (boleh kirim sebagian field). */
    protected function required(?Model $record): string
    {
        return $record ? 'sometimes|required' : 'required';
    }

    public function index(Request $request): JsonResponse
    {
        $query = ($this->modelClass())::query()->with($this->relations())->orderBy('id');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                foreach ($this->searchable() as $column) {
                    $q->orWhere($column, 'like', "%{$search}%");
                }
            });
        }

        foreach ($this->filterable() as $column) {
            if ($value = $request->query($column)) {
                $query->where($column, $value);
            }
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules(null) + $this->imageRules());
        $data = $this->prepare($validated);

        $path = $this->resolveImagePath($request, $this->imageDir(), null);
        if ($path !== false) {
            $data['image_path'] = $path;
        }

        $record = ($this->modelClass())::create($data);

        return response()->json($record->fresh($this->relations()), 201);
    }

    public function show(string $id): JsonResponse
    {
        $record = ($this->modelClass())::with($this->relations())->findOrFail($id);

        return response()->json($record);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $record = ($this->modelClass())::findOrFail($id);

        $validated = $request->validate($this->rules($record) + $this->imageRules());
        $data = $this->prepare($validated);

        $path = $this->resolveImagePath($request, $this->imageDir(), $record->image_path);
        if ($path !== false) {
            $data['image_path'] = $path;
        }

        $record->update($data);

        return response()->json($record->fresh($this->relations()));
    }

    public function destroy(string $id): JsonResponse
    {
        $record = ($this->modelClass())::findOrFail($id);

        try {
            $record->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'Data tidak bisa dihapus karena masih dipakai data lain.',
            ], 409);
        }

        $this->deleteImage($record->image_path);

        return response()->json(null, 204);
    }

    private function prepare(array $validated): array
    {
        $data = Arr::except($validated, ['image', 'remove_image']);

        foreach ($this->defaulted() as $column) {
            if (array_key_exists($column, $data) && $data[$column] === null) {
                unset($data[$column]);
            }
        }

        return $data;
    }
}
