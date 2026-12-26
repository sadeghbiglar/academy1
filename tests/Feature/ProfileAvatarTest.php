<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| عکس پروفایل کاربر (شماره 76)
|--------------------------------------------------------------------------|
| تا امروز صفحهٔ پروفایل فقط متن بود و هیچ راهی برای بارگذاری تصویر نداشت.
*/

class ProfileAvatarTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create(['first_name' => 'علی', 'last_name' => 'رضایی']);
    }

    protected function tearDown(): void
    {
        foreach (User::query()->whereNotNull('avatar_path')->pluck('avatar_path') as $path) {
            @unlink(public_path($path));
        }

        parent::tearDown();
    }

    public function test_the_profile_shows_the_initial_when_no_avatar_is_set(): void
    {
        $this->actingAs($this->admin())
            ->get(route('profile'))
            ->assertOk()
            ->assertSee('ع')
            ->assertDontSee('avatars/user-');
    }

    public function test_an_image_can_be_uploaded_and_is_shown_in_the_profile(): void
    {
        $user = $this->admin();

        Livewire::actingAs($user)
            ->test('pages::profile.index')
            ->set('avatar', UploadedFile::fake()->image('me.jpg'))
            ->call('uploadAvatar')
            ->assertHasNoErrors();

        $path = $user->fresh()->avatar_path;

        $this->assertNotNull($path);
        $this->assertStringStartsWith('avatars/user-'.$user->id.'-', $path);
        $this->assertFileExists(public_path($path));

        $this->actingAs($user)
            ->get(route('profile'))
            ->assertOk()
            ->assertSee(asset($path));
    }

    public function test_replacing_the_avatar_deletes_the_old_file(): void
    {
        $user = $this->admin();

        $first = Livewire::actingAs($user)
            ->test('pages::profile.index')
            ->set('avatar', UploadedFile::fake()->image('first.png'))
            ->call('uploadAvatar');

        $oldPath = $user->fresh()->avatar_path;
        $this->assertFileExists(public_path($oldPath));

        $first->set('avatar', UploadedFile::fake()->image('second.jpg'))
            ->call('uploadAvatar')
            ->assertHasNoErrors();

        $newPath = $user->fresh()->avatar_path;

        $this->assertNotSame($oldPath, $newPath);
        $this->assertFileExists(public_path($newPath));
        $this->assertFileDoesNotExist(public_path($oldPath));
    }

    public function test_a_non_image_file_is_rejected(): void
    {
        $user = $this->admin();

        Livewire::actingAs($user)
            ->test('pages::profile.index')
            ->set('avatar', UploadedFile::fake()->create('notes.txt', 10, 'text/plain'))
            ->call('uploadAvatar')
            ->assertHasErrors(['avatar']);

        $this->assertNull($user->fresh()->avatar_path);
    }

    public function test_removing_the_avatar_deletes_the_file(): void
    {
        $user = $this->admin();

        Livewire::actingAs($user)
            ->test('pages::profile.index')
            ->set('avatar', UploadedFile::fake()->image('me.jpg'))
            ->call('uploadAvatar');

        $path = $user->fresh()->avatar_path;
        $this->assertFileExists(public_path($path));

        Livewire::actingAs($user)
            ->test('pages::profile.index')
            ->call('removeAvatar')
            ->assertHasNoErrors();

        $this->assertNull($user->fresh()->avatar_path);
        $this->assertFileDoesNotExist(public_path($path));
    }

    public function test_a_guest_cannot_open_the_profile(): void
    {
        $this->get(route('profile'))->assertRedirect(route('login'));
    }
}
