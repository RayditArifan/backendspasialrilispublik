<?php

namespace Tests\Unit;

use App\Traits\CleansUpFileOnDelete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DummyFileModel extends Model
{
    use CleansUpFileOnDelete;

    protected $table = 'dummy_file_models';

    public $timestamps = false;

    protected $fillable = ['file_path'];

    protected array $fileFields = ['file_path'];
}

class CleansUpFileOnDeleteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        Schema::create('dummy_file_models', function (Blueprint $table) {
            $table->id();
            $table->string('file_path')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('dummy_file_models');
        parent::tearDown();
    }

    public function test_deleting_model_automatically_deletes_physical_file_from_storage(): void
    {
        // Simpan file fake di storage
        $path = 'profiles/test-orphan.webp';
        Storage::disk('public')->put($path, 'fake image content');
        Storage::disk('public')->assertExists($path);

        // Buat model dengan referensi file tersebut
        $model = DummyFileModel::create(['file_path' => $path]);

        // Hapus model
        $model->delete();

        // File fisik di storage HARUS otomatis terhapus
        Storage::disk('public')->assertMissing($path);
    }
}
