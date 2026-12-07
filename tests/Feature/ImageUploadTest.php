<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Models\Product;
use RuntimeException;
use Tests\TestCase;

/** Catatan: UploadedFile::fake()->image() membutuhkan ekstensi PHP GD. */
class ImageUploadTest extends TestCase
{
    use RefreshDatabase;

    private function endpoints(): array
    {
        return [
            'products' => ['/api/products', ['reference' => 'FG-IMG', 'name' => 'Img'], 'products'],
            'materials' => ['/api/materials', ['reference' => 'RM-IMG', 'name' => 'Img'], 'materials'],
            'vendors' => ['/api/vendors', ['name' => 'Img Vendor'], 'vendors'],
            'customers' => ['/api/customers', ['name' => 'Img Cust', 'street' => 'Jl. A', 'email' => 'a@example.com'], 'customers'],
        ];
    }

    public function test_upload_replace_remove_and_delete_for_every_resource(): void
    {
        Storage::fake('public');

        foreach ($this->endpoints() as [$url, $payload, $dir]) {
            $created = $this->post($url, $payload + ['image' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])
                ->assertCreated();
            $path = $created->json('image_path');
            $id = $created->json('id');

            $this->assertStringStartsWith("{$dir}/", $path);
            $this->assertNotNull($created->json('image_url'));
            Storage::disk('public')->assertExists($path);

            // ganti gambar: file lama harus terhapus (update multipart lewat POST + _method=PUT)
            $updated = $this->post("{$url}/{$id}", ['_method' => 'PUT', 'image' => UploadedFile::fake()->image('b.jpg')], ['Accept' => 'application/json'])
                ->assertOk();
            $newPath = $updated->json('image_path');
            $this->assertNotSame($path, $newPath);
            Storage::disk('public')->assertMissing($path);
            Storage::disk('public')->assertExists($newPath);

            // hapus gambar
            $this->post("{$url}/{$id}", ['_method' => 'PUT', 'remove_image' => 1], ['Accept' => 'application/json'])
                ->assertOk()->assertJsonPath('image_path', null)->assertJsonPath('image_url', null);
            Storage::disk('public')->assertMissing($newPath);

            // hapus data beserta gambar
            $withImage = $this->post("{$url}/{$id}", ['_method' => 'PUT', 'image' => UploadedFile::fake()->image('c.webp')], ['Accept' => 'application/json'])->json('image_path');
            Storage::disk('public')->assertExists($withImage);
            $this->deleteJson("{$url}/{$id}")->assertNoContent();
            Storage::disk('public')->assertMissing($withImage);
        }
    }


    public function test_failed_database_update_keeps_old_image_and_cleans_new_upload(): void
    {
        Storage::fake('public');

        $created = $this->post('/api/products', [
            'reference' => 'FG-KEEP',
            'name' => 'Produk Gambar',
            'image' => UploadedFile::fake()->image('old.png'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $id = $created->json('id');
        $oldPath = $created->json('image_path');
        Storage::disk('public')->assertExists($oldPath);

        Product::updating(function () {
            throw new RuntimeException('Simulasi kegagalan database.');
        });

        try {
            $this->withoutExceptionHandling()->post("/api/products/{$id}", [
                '_method' => 'PUT',
                'image' => UploadedFile::fake()->image('new.png'),
            ], ['Accept' => 'application/json']);
            $this->fail('Update seharusnya gagal.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulasi kegagalan database.', $exception->getMessage());
        }

        $this->assertSame($oldPath, Product::findOrFail($id)->image_path);
        Storage::disk('public')->assertExists($oldPath);
        $this->assertCount(1, Storage::disk('public')->allFiles('products'));
    }

    public function test_rejects_wrong_type_and_oversize_file(): void
    {
        Storage::fake('public');

        $this->post('/api/products', ['reference' => 'X1', 'name' => 'X', 'image' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('image');

        $this->post('/api/products', ['reference' => 'X2', 'name' => 'X', 'image' => UploadedFile::fake()->image('big.png')->size(2049)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('image');

        $this->post('/api/products', ['reference' => 'X3', 'name' => 'X', 'image' => UploadedFile::fake()->image('ok.png')->size(2048)], ['Accept' => 'application/json'])
            ->assertCreated();
    }
}
