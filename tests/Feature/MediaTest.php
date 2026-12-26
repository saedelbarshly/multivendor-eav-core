<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserType;
use App\Models\Brand;
use App\Models\DeferredInvoice;
use App\Models\Merchant;
use App\Models\Message;
use App\Models\OrderGroup;
use App\Models\Product;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Media\Models\Media;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class MediaTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        // Uploads go to a temporary folder instead of the real storage
        $this->storage = sys_get_temp_dir() . '/media-test-' . uniqid();
        File::makeDirectory($this->storage . '/framework/views', 0755, true);
        $this->app->useStoragePath($this->storage);
        config(['filesystems.disks.public.root' => storage_path('app/public')]);
        Storage::forgetDisk('public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);

        parent::tearDown();
    }

    public function test_updating_a_record_with_its_current_image_keeps_it(): void
    {
        $this->actingAsAdmin();
        $image = $this->uploadedId();
        $brand = $this->createBrand($image);

        $this->updateBrand($brand, $image)->assertOk();

        $this->assertSame($image, $this->fileId($brand, 'image'));
    }

    public function test_replacing_an_image_deletes_the_old_file(): void
    {
        $this->actingAsAdmin();
        $old = Media::find($this->uploadedId());
        $brand = $this->createBrand($old->id);
        $new = $this->uploadedId();

        $this->updateBrand($brand, $new)->assertOk();

        $this->assertSame($new, $this->fileId($brand, 'image'));
        Storage::disk('public')->assertMissing('images/' . $old->name);
        Storage::disk('public')->assertExists('images/' . Media::find($new)->name);
    }

    public function test_a_rolled_back_change_keeps_the_old_file(): void
    {
        $this->actingAsAdmin();
        $old = Media::find($this->uploadedId());
        $brand = $this->createBrand($old->id);
        $new = $this->uploadedId();

        try {
            DB::transaction(function () use ($brand, $new) {
                $brand->syncMedia($new, 'image');
                throw new RuntimeException('A later step failed');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame($old->id, $this->fileId($brand, 'image'));
        Storage::disk('public')->assertExists('images/' . $old->name);
    }

    public function test_deleting_a_video_deletes_its_thumbnail_and_streams(): void
    {
        $disk = Storage::disk('public');
        foreach (['first', 'second'] as $name) {
            $disk->put("videos/$name.mp4", 'video');
            $disk->put("videos/hls/$name/stream_master.m3u8", 'playlist');
            $disk->put("videos/hls/$name/stream_240p_000.ts", 'segment');
            $disk->put("thumbnails/videos/{$name}_thumb.webp", 'thumbnail');
        }
        $video = Media::create([
            'model_type'     => Brand::class,
            'name'           => 'first.mp4',
            'path'           => 'videos',
            'has_thumbnail'  => true,
            'thumbnail_name' => 'first_thumb.webp',
            'has_hls'        => true,
            'hls_name'       => 'stream_master.m3u8',
        ]);

        $video->delete();

        $this->assertEqualsCanonicalizing([
            'videos/second.mp4',
            'videos/hls/second/stream_master.m3u8',
            'videos/hls/second/stream_240p_000.ts',
            'thumbnails/videos/second_thumb.webp',
        ], $disk->allFiles());
    }

    public function test_a_file_uploaded_for_another_model_is_still_linked(): void
    {
        $this->actingAsAdmin();
        $image = $this->uploadedId(model: 'Product');

        $brand = $this->createBrand($image);

        $this->assertSame($image, $this->fileId($brand, 'image'));
    }

    public function test_a_file_of_another_record_is_not_taken(): void
    {
        $this->actingAsAdmin();
        $image = $this->uploadedId();
        $first = $this->createBrand($image);

        $second = $this->createBrand($image);

        $this->assertSame($image, $this->fileId($first, 'image'));
        $this->assertNull($second->fresh()->image);
    }

    public function test_a_guest_cannot_delete_a_linked_file(): void
    {
        $file = $this->linkedFile(Brand::create([]), 'image');

        $this->deleteJson("/api/general/media/{$file->id}")->assertUnauthorized();

        $this->assertModelExists($file);
        Storage::disk('public')->assertExists('images/' . $file->name);
    }

    public function test_a_guest_cannot_delete_a_linked_file_with_an_upload(): void
    {
        $file = $this->linkedFile(Brand::create([]), 'image');

        $this->upload(extra: ['deleted_media' => $file->id])->assertUnauthorized();

        $this->assertModelExists($file);
        // The refused request must not leave its own upload behind
        $this->assertSame(['images/' . $file->name], Storage::disk('public')->allFiles());
    }

    #[DataProvider('usersWithoutTheRight')]
    public function test_a_user_cannot_delete_a_file_of_someone_else(array $user): void
    {
        $product = Product::create(['user_id' => Merchant::factory()->create()->user_id]);
        $file = $this->linkedFile($product, 'gallery');
        $this->actingAs(User::factory()->create($user), 'api');

        $this->deleteJson("/api/general/media/{$file->id}")->assertForbidden();
        $this->upload(extra: ['deleted_media' => $file->id])->assertForbidden();

        $this->assertModelExists($file);
    }

    public static function usersWithoutTheRight(): array
    {
        return [
            'client'         => [['user_type' => UserType::CLIENT, 'is_active' => true]],
            'another vendor' => [['user_type' => UserType::VENDOR, 'is_active' => true]],
            'inactive admin' => [['user_type' => UserType::ADMIN, 'is_active' => false]],
            'banned admin'   => [['user_type' => UserType::ADMIN, 'is_active' => true, 'is_banned' => true]],
        ];
    }

    public function test_an_admin_can_delete_a_linked_file(): void
    {
        $file = $this->linkedFile(Brand::create([]), 'image');
        $this->actingAs(User::factory()->create(['user_type' => UserType::ADMIN, 'is_active' => true]), 'api');

        $this->deleteJson("/api/general/media/{$file->id}")->assertOk();

        $this->assertModelMissing($file);
    }

    public function test_an_admin_can_replace_a_linked_file_with_an_upload(): void
    {
        $file = $this->linkedFile(Brand::create([]), 'image');
        $this->actingAsAdmin();

        $this->upload(extra: ['deleted_media' => $file->id])->assertOk();

        $this->assertModelMissing($file);
    }

    public function test_a_vendor_can_delete_files_of_their_own_products(): void
    {
        $merchant = Merchant::factory()->create();
        $product = Product::create(['user_id' => $merchant->user_id]);
        $variant = Variant::create(['product_id' => $product->id]);
        // An admin can add products for a vendor
        $this->actingAsAdmin();
        $files = [$this->linkedFile($product, 'gallery'), $this->linkedFile($variant, 'variant_gallery')];
        $this->actingAs($merchant->user, 'api');

        foreach ($files as $file) {
            $this->deleteJson("/api/general/media/{$file->id}")->assertOk();

            $this->assertModelMissing($file);
        }
    }

    public function test_a_user_can_delete_the_avatar_from_their_registration(): void
    {
        // Nobody is logged in during registration, so the file has no uploader
        $driver = User::factory()->create(['user_type' => UserType::DRIVER, 'is_active' => true]);
        $file = $this->linkedFile($driver, 'avatar');
        $this->assertNull($file->uploaded_by);
        $this->actingAs($driver, 'api');

        $this->deleteJson("/api/general/media/{$file->id}")->assertOk();

        $this->assertModelMissing($file);
    }

    public function test_a_user_can_delete_a_file_they_linked(): void
    {
        $client = User::factory()->create(['user_type' => UserType::CLIENT, 'is_active' => true]);
        $this->actingAs($client, 'api');
        // A brand has no owner, so only the uploader gives the right here
        $file = $this->linkedFile(Brand::create([]), 'image');
        $this->assertEquals($client->id, $file->uploaded_by);

        $this->deleteJson("/api/general/media/{$file->id}")->assertOk();

        $this->assertModelMissing($file);
    }

    public function test_a_guest_can_delete_a_file_that_is_not_linked_yet(): void
    {
        // A driver can change a document before the registration is sent
        $file = Media::find($this->uploadedId());

        $this->deleteJson("/api/general/media/{$file->id}")->assertOk();

        $this->assertModelMissing($file);
    }

    #[DataProvider('unsafeFiles')]
    public function test_unsafe_files_are_rejected(string $name, string $content): void
    {
        $path = $this->storage . '/upload';
        file_put_contents($path, $content);

        $this->upload(new UploadedFile($path, $name, null, null, true), 'file')->assertStatus(422);

        $this->assertDatabaseCount('media', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public static function unsafeFiles(): array
    {
        return [
            'php'               => ['shell.php', '<?php echo 1;'],
            'php in upper case' => ['shell.PHP', '<?php echo 1;'],
            'phtml'             => ['shell.phtml', '<?php echo 1;'],
            'html'              => ['page.html', '<html><script>alert(1)</script></html>'],
            'htaccess'          => ['.htaccess', 'AddHandler application/x-httpd-php .txt'],
            'svg with a script' => ['icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'html named svg'    => ['icon.svg', '<html><script>alert(1)</script></html>'],
            'no extension'      => ['shell', '<?php echo 1;'],
        ];
    }

    public function test_documents_are_accepted(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('Contract.PDF', "%PDF-1.4\n%%EOF"), 'file')->assertOk();

        $this->assertSame('pdf', Media::sole()->extension);
    }

    public function test_an_image_without_an_extension_is_accepted(): void
    {
        $image = UploadedFile::fake()->image('photo.jpg', 40, 40);

        $this->upload(new UploadedFile($image->getPathname(), 'photo', 'image/jpeg', null, true))->assertOk();

        $this->assertSame('webp', Media::sole()->extension);
    }

    public function test_stream_links_are_returned_after_upload(): void
    {
        if (! is_executable('/usr/bin/ffmpeg')) {
            $this->markTestSkipped('ffmpeg is not installed.');
        }
        $path = $this->storage . '/video.mp4';
        exec("ffmpeg -v error -y -f lavfi -i testsrc=duration=3:size=320x240:rate=10 -f lavfi -i sine=duration=3 -c:v libx264 -pix_fmt yuv420p -shortest $path");

        $data = $this->upload(new UploadedFile($path, 'video.mp4', 'video/mp4', null, true), 'video', ['generate_slh' => 1])
            ->assertOk()->json('data');

        $file = str_replace(asset('storage') . '/', '', $data['hls_name']);
        Storage::disk('public')->assertExists($file);
        $this->assertStringContainsString('stream_1080p.m3u8', Storage::disk('public')->get($file));
        // RESOLUTION needs a width and a height, and players can refuse the list without them
        $this->assertStringNotContainsString('auto', Storage::disk('public')->get($file));
        $this->assertArrayHasKey('hls_240p_name', $data);
        $this->assertArrayNotHasKey('thumbnail_name', $data);
    }

    public function test_a_vendor_can_change_only_the_logo(): void
    {
        $merchant = $this->actingAsVendor();
        $logo = $this->uploadedId(model: 'Merchant');

        $this->putJson('/api/dashboard/vendor/profile', ['logo' => $logo])->assertOk();

        $this->assertSame($logo, $this->fileId($merchant, 'logo'));
    }

    public function test_a_vendor_can_change_the_logo_with_other_fields(): void
    {
        $merchant = $this->actingAsVendor();
        $logo = $this->uploadedId(model: 'Merchant');

        $this->putJson('/api/dashboard/vendor/profile', [
            'logo'                  => $logo,
            'stock_alert_threshold' => 5,
            'en'                    => ['name' => 'Shop'],
        ])->assertOk();

        $this->assertSame($logo, $this->fileId($merchant, 'logo'));
    }

    public function test_an_admin_can_change_the_vendor_logo(): void
    {
        $merchant = Merchant::factory()->create();
        $this->actingAsAdmin();
        $logo = $this->uploadedId(model: 'Merchant');

        $this->putJson("/api/dashboard/admin/vendors/{$merchant->user_id}/profile", ['logo' => $logo])->assertOk();

        $this->assertSame($logo, $this->fileId($merchant, 'logo'));
    }

    public function test_the_cleanup_keeps_the_logo_of_a_pending_request(): void
    {
        $this->actingAsVendor();
        $unused = $this->uploadedId();
        $logo = $this->uploadedId(model: 'Merchant');
        $this->postJson('/api/dashboard/vendor/profile-update-requests', ['logo' => $logo])->assertCreated();

        $this->travel(2)->days();
        $this->artisan('attachment:clean')->assertSuccessful();

        $this->assertNotNull(Media::find($logo));
        $this->assertNull(Media::find($unused));
    }

    public function test_the_cleanup_keeps_files_of_an_unfinished_form(): void
    {
        $file = $this->uploadedId();

        // A driver has an hour to finish registering
        $this->travel(1)->hours();
        $this->artisan('attachment:clean')->assertSuccessful();

        $this->assertNotNull(Media::find($file));
    }

    public function test_deleting_the_uploader_keeps_the_file(): void
    {
        $admin = $this->actingAsAdmin();
        $image = $this->uploadedId();
        $brand = $this->createBrand($image);
        $this->assertSame($admin->id, Media::find($image)->uploaded_by);

        $admin->delete();

        $this->assertSame($image, $this->fileId($brand, 'image'));
    }

    public function test_a_chat_attachment_is_saved_and_returned(): void
    {
        $client = User::factory()->create(['user_type' => UserType::CLIENT, 'is_active' => true]);
        $driver = User::factory()->create(['user_type' => UserType::DRIVER, 'is_active' => true]);
        $order = OrderGroup::forceCreate([
            'number'    => 'ORD-1',
            'client_id' => $client->id,
            'driver_id' => $driver->id,
            'status'    => OrderStatus::ACCEPTED,
        ]);

        foreach (['client' => $client, 'driver' => $driver] as $type => $user) {
            $this->actingAs($user, 'api')->withHeaders(['user-type' => $type, 'agent-token' => 'test-token']);
            $image = $this->uploadedId(model: 'Message');

            $this->postJson("/api/app/$type/chat", [
                'orderId' => $order->id,
                'type'    => 'image',
                'media'   => ['media' => $image],
            ])->assertOk()->assertJsonPath('data.attachments.0.id', $image);

            $this->getJson("/api/app/$type/chat/{$order->id}")->assertOk()->assertSee($image);
        }

        $this->assertSame(2, Message::count());
    }

    public function test_the_identity_of_a_deferred_invoice_is_updated(): void
    {
        $client = User::factory()->create(['user_type' => UserType::CLIENT, 'is_active' => true]);
        $invoice = DeferredInvoice::create(['user_id' => $client->id]);
        $this->actingAs($client, 'api')->withHeaders([
            'user-type' => 'client', 'agent-token' => 'test-token', 'Accept' => 'application/json',
        ]);

        $this->post("/api/app/client/deferred-invoices/{$invoice->id}/identify", [
            'identify' => UploadedFile::fake()->image('id.jpg', 40, 40),
        ])->assertOk()->assertJsonPath('data.identity.type', 'image');

        Storage::disk('public')->assertExists('images/' . $invoice->media()->sole()->name);
    }

    /**
     * The return resources read the images with "return_images ?? []".
     */
    public function test_media_columns_work_with_isset_and_the_null_coalescing_operator(): void
    {
        $this->actingAsAdmin();
        $with = $this->createBrand($image = $this->uploadedId())->fresh();
        $without = Brand::create([]);

        $this->assertSame($image, ($with->image ?? [])['id'] ?? null);
        $this->assertTrue(isset($with->image));
        $this->assertFalse(isset($without->image));
        $this->assertSame('none', $without->image ?? 'none');
        $this->assertTrue(isset($with->id));
        $this->assertFalse(isset($with->unknown));
    }

    #[DataProvider('listsWithImages')]
    public function test_a_list_loads_all_images_in_one_query(string $url): void
    {
        $this->actingAsAdmin();
        $images = [];
        for ($i = 0; $i < 3; $i++) {
            $this->createBrand($images[] = $this->uploadedId());
        }

        DB::enableQueryLog();
        $response = $this->getJson($url)->assertOk();
        $queries = array_filter(DB::getQueryLog(), fn ($query) => preg_match('/from ["`]media["`]/', $query['query']));

        $this->assertCount(1, $queries);
        foreach ($images as $image) {
            $response->assertSee($image);
        }
    }

    public static function listsWithImages(): array
    {
        return [
            'dashboard'                    => ['/api/dashboard/admin/brands'],
            'dashboard without pagination' => ['/api/dashboard/admin/brands/list'],
            'app'                          => ['/api/general/brands'],
        ];
    }

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create(['user_type' => UserType::ADMIN, 'is_super' => true, 'is_active' => true]);
        $this->actingAs($admin, 'api')->withHeader('user-type', 'admin');

        return $admin;
    }

    private function actingAsVendor(): Merchant
    {
        $merchant = Merchant::factory()->create();
        $this->actingAs($merchant->user, 'api')->withHeader('user-type', 'vendor');

        return $merchant;
    }

    private function upload(?UploadedFile $file = null, string $type = 'image', array $extra = [], string $model = 'Brand'): TestResponse
    {
        return $this->withHeader('Accept', 'application/json')->post('/api/general/media', $extra + [
            'file'       => $file ?? UploadedFile::fake()->image('image.jpg', 40, 40),
            'media_type' => $type,
            'model'      => $model,
        ]);
    }

    private function uploadedId(string $model = 'Brand'): string
    {
        return $this->upload(model: $model)->assertOk()->json('data.id');
    }

    private function linkedFile(Model $record, string $column): Media
    {
        $id = $this->uploadedId(class_basename($record));
        $record->syncMedia($id, $column);

        return Media::find($id);
    }

    private function fileId(Model $record, string $column): ?string
    {
        $file = $record->fresh()->{$column};

        return $file ? $file['id'] : null;
    }

    private function createBrand(string $image): Brand
    {
        $this->postJson('/api/dashboard/admin/brands', $this->brandData($image))->assertCreated();

        return Brand::latest('id')->first();
    }

    private function updateBrand(Brand $brand, string $image): TestResponse
    {
        return $this->putJson("/api/dashboard/admin/brands/{$brand->id}", $this->brandData($image));
    }

    private function brandData(string $image): array
    {
        return ['image' => $image, 'ar' => ['name' => 'ماركة'], 'en' => ['name' => 'Brand']];
    }
}
