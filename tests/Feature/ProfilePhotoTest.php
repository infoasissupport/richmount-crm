<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');

        $this->user = User::where('role_name', 'estimation')->firstOrFail();
        $this->actingAs($this->user);
    }

    public function test_uploading_a_photo_shows_it_and_replaces_the_old_file(): void
    {
        $this->put(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('me.jpg')])
            ->assertRedirect(route('profile.edit'));
        $firstPath = $this->user->refresh()->photo_path;
        Storage::disk('public')->assertExists($firstPath);

        $this->get(route('profile.edit'))->assertOk()->assertSee('storage/'.$firstPath);

        $this->put(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('new.png')]);
        Storage::disk('public')->assertExists($this->user->refresh()->photo_path);
        Storage::disk('public')->assertMissing($firstPath);
    }

    public function test_files_that_are_not_photos_are_rejected(): void
    {
        $this->put(route('profile.photo.update'), ['photo' => UploadedFile::fake()->create('script.svg', 10, 'image/svg+xml')])
            ->assertSessionHasErrors('photo');

        $this->assertNull($this->user->refresh()->photo_path);
    }

    public function test_removing_the_photo_deletes_the_file_and_brings_back_the_initials(): void
    {
        $this->put(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('me.jpg')]);
        $path = $this->user->refresh()->photo_path;

        $this->delete(route('profile.photo.destroy'))->assertRedirect(route('profile.edit'));

        $this->assertNull($this->user->refresh()->photo_path);
        Storage::disk('public')->assertMissing($path);
    }
}
