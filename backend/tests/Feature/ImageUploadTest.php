<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImageUploadTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminUserSeeder::class);
        $this->actingAs(User::where('username', 'admin')->first(), 'sanctum');
    }

    private function upload(string $name, string $content)
    {
        // Not UploadedFile::fake(), which trusts the file name instead of checking the content.
        $file = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($file, $content);

        return $this->postJson('/api/images', ['image' => new UploadedFile($file, $name, test: true)]);
    }

    public function test_an_uploaded_image_is_served_to_everyone(): void
    {
        $path = $this->upload('logo.png', base64_decode(self::PNG))->assertCreated()->json('path');
        $this->app['auth']->forgetGuards();

        $response = $this->get($path)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(base64_decode(self::PNG), $response->getContent());
        $this->get('/api/images/not-an-id')->assertNotFound();
    }

    public function test_only_real_images_of_a_reasonable_size_are_accepted(): void
    {
        $this->upload('page.png', '<html><script>alert(1)</script></html>')->assertJsonValidationErrors(['image']);
        $this->upload('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')->assertJsonValidationErrors(['image']);
        $this->upload('big.png', base64_decode(self::PNG).str_repeat('x', 2049 * 1024))->assertJsonValidationErrors(['image']);
        $this->postJson('/api/images')->assertJsonValidationErrors(['image']);
        $this->assertSame(0, Image::count());
    }

    public function test_saving_settings_deletes_old_images_that_are_no_longer_used(): void
    {
        $old = $this->upload('old.png', base64_decode(self::PNG))->json('path');
        $logo = $this->upload('logo.png', base64_decode(self::PNG))->json('path');
        $this->travel(2)->days();
        $unsaved = $this->upload('new.png', base64_decode(self::PNG))->json('path');

        $this->postJson('/api/settings', [
            'platform_logo_url' => $logo, 'instructor_image_url' => '/assets/arwa_profile.jpg', 'platform_name_ar' => null,
        ])->assertOk();

        $this->get($old)->assertNotFound();
        $this->get($logo)->assertOk();
        $this->get($unsaved)->assertOk();
    }
}
