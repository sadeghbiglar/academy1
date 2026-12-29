<?php

namespace Tests\Feature;

use App\Enums\MessagingProvider;
use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\MessagingGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| تنظیمات پیامک و واتساپ (شماره 72)
|--------------------------------------------------------------------------|
| کلید API فقط مدیر می‌بیند و ذخیره می‌کند؛ وضعیت اتصال و ارسال آزمایشی در
| دو حالت آزمایشی (لاگ) و واقعی (HTTP) بررسی می‌شوند.
*/

class MessagingSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_open_messaging_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('settings.messaging'))
            ->assertOk()
            ->assertSee('تنظیمات پیامک و واتساپ');

        foreach ([Role::Deputy, Role::Finance, Role::Staff, Role::Reception, Role::Teacher, Role::Student] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('settings.messaging'))
                ->assertForbidden();
        }

        // اکشن‌ها هم مستقل از مسیر چک می‌شوند؛ کامپوننت با مدیر ساخته می‌شود
        // تا mount جلوی تست اکشن را نگیرد، سپس کاربر به معاون تغییر می‌کند
        $admin = User::factory()->admin()->create();
        $deputy = User::factory()->role(Role::Deputy)->create();
        $component = Livewire::actingAs($admin)->test('pages::settings.messaging');
        Livewire::actingAs($deputy);
        $component->call('saveSettings')->assertForbidden();

        auth()->logout();
        $this->get(route('settings.messaging'))->assertRedirect(route('login'));
    }

    public function test_admin_saves_provider_key_and_channels_without_leaking_the_key(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test('pages::settings.messaging')
            ->set('provider', MessagingProvider::Kavenegar->value)
            ->set('mode', 'log')
            ->set('sender', '30007777')
            ->set('apiKey', 'very-secret-api-key-9876')
            ->set('smsEnabled', true)
            ->set('whatsappEnabled', false)
            ->call('saveSettings')
            ->assertHasNoErrors()
            ->assertSet('apiKey', '');

        $this->assertSame('kavenegar', Setting::messagingProvider()->value);
        $this->assertSame('log', Setting::messagingMode()->value);
        $this->assertSame('30007777', Setting::messagingSender());
        $this->assertSame('very-secret-api-key-9876', Setting::messagingApiKey());
        $this->assertTrue(Setting::smsEnabled());
        $this->assertFalse(Setting::whatsappEnabled());
        $this->assertDatabaseHas('activity_logs', ['event' => 'messaging_settings_updated']);

        $html = $this->actingAs($admin)->get(route('settings.messaging'))->assertOk()->getContent();
        $this->assertStringNotContainsString('very-secret-api-key-9876', $html);
        $this->assertStringContainsString('••••9876', $html);

        $settingsHtml = $this->actingAs($admin)->get(route('settings.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('very-secret-api-key-9876', $settingsHtml);
    }

    public function test_empty_api_key_on_save_keeps_existing_key(): void
    {
        Setting::put(Setting::MESSAGING_API_KEY, 'kept-key-4321', 'messaging');
        Setting::put(Setting::MESSAGING_PROVIDER, MessagingProvider::Kavenegar->value, 'messaging');

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::settings.messaging')
            ->set('smsEnabled', true)
            ->call('saveSettings')
            ->assertHasNoErrors();

        $this->assertSame('kept-key-4321', Setting::messagingApiKey());
    }

    public function test_test_message_in_log_mode_records_result_and_writes_log(): void
    {
        Setting::put(Setting::MESSAGING_PROVIDER, MessagingProvider::Kavenegar->value, 'messaging');
        Setting::put(Setting::MESSAGING_API_KEY, 'key-1234', 'messaging');
        Setting::put(Setting::MESSAGING_SMS_ENABLED, '1', 'messaging');
        Setting::put(Setting::MESSAGING_SENDER, '30007777', 'messaging');

        Log::spy();
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::settings.messaging')
            ->set('testTo', '۰۹۱۲۳۴۵۶۷۸۹')
            ->set('testChannel', 'sms')
            ->call('sendTestMessage')
            ->assertHasNoErrors();

        Log::shouldHaveReceived('info')->once()->with(
            'academy.messaging.outbound',
            \Mockery::on(fn (array $context) => $context['to'] === '09123456789'
                && $context['provider'] === 'kavenegar'
                && $context['mode'] === 'log'
                && ! array_key_exists('api_key', $context)),
        );

        $this->assertSame(today()->toDateString(), Setting::get(Setting::MESSAGING_LAST_TEST_AT));
        $this->assertStringContainsString('آزمایشی', (string) Setting::get(Setting::MESSAGING_LAST_TEST_RESULT));
    }

    public function test_test_message_rejects_invalid_mobile_disabled_channel_and_missing_configuration(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::settings.messaging')
            ->set('testTo', '12345')
            ->call('sendTestMessage')
            ->assertHasErrors(['testTo']);

        Setting::put(Setting::MESSAGING_PROVIDER, MessagingProvider::Kavenegar->value, 'messaging');
        Setting::put(Setting::MESSAGING_API_KEY, 'key-1234', 'messaging');
        Setting::put(Setting::MESSAGING_SMS_ENABLED, '1', 'messaging');

        $result = app(MessagingGateway::class)->sendTest('09123456789', 'whatsapp');
        $this->assertFalse($result['sent']);
        $this->assertStringContainsString('واتساپ فعال نیست', $result['message']);

        Setting::put(Setting::MESSAGING_MODE, 'http', 'messaging');
        Setting::put(Setting::MESSAGING_API_KEY, null, 'messaging');

        $result = app(MessagingGateway::class)->sendTest('09123456789', 'sms');
        $this->assertFalse($result['sent']);
        $this->assertStringContainsString('کلید API', $result['message']);
    }

    public function test_http_mode_calls_the_provider_and_reports_failures_cleanly(): void
    {
        Setting::put(Setting::MESSAGING_PROVIDER, MessagingProvider::Kavenegar->value, 'messaging');
        Setting::put(Setting::MESSAGING_MODE, 'http', 'messaging');
        Setting::put(Setting::MESSAGING_API_KEY, 'real-key-1111', 'messaging');
        Setting::put(Setting::MESSAGING_SMS_ENABLED, '1', 'messaging');
        Setting::put(Setting::MESSAGING_SENDER, '30007777', 'messaging');

        Http::fakeSequence()
            ->push(['return' => true], 200)
            ->push([], 401);

        $result = app(MessagingGateway::class)->sendTest('09123456789', 'sms');
        $this->assertTrue($result['sent']);
        $this->assertStringContainsString('موفقیت', $result['message']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'real-key-1111')
            && $request['receptor'] === '09123456789');

        $failed = app(MessagingGateway::class)->send('09123456789', 'تست', 'sms');
        $this->assertFalse($failed['sent']);
        $this->assertStringContainsString('401', $failed['message']);
    }

    public function test_status_reports_configuration_and_last_test(): void
    {
        Setting::put(Setting::MESSAGING_PROVIDER, MessagingProvider::Ghasedak->value, 'messaging');
        Setting::put(Setting::MESSAGING_MODE, 'http', 'messaging');
        Setting::put(Setting::MESSAGING_API_KEY, 'abcd-5678', 'messaging');
        Setting::put(Setting::MESSAGING_SMS_ENABLED, '1', 'messaging');
        Setting::put(Setting::MESSAGING_LAST_TEST_AT, '2026-10-04', 'messaging');
        Setting::put(Setting::MESSAGING_LAST_TEST_RESULT, 'پیام با موفقیت ارسال شد', 'messaging');

        $status = app(MessagingGateway::class)->status();

        $this->assertTrue($status['configured']);
        $this->assertSame('غصه‌داد', $status['provider']);
        $this->assertSame('فعال (ارسال واقعی)', $status['status_label']);
        $this->assertSame('••••••5678', $status['masked_key']);
        $this->assertSame('1405/07/12', jalali_date($status['last_test_at']));
    }
}
