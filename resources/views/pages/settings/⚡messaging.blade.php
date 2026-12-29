<?php

use App\Enums\MessagingMode;
use App\Enums\MessagingProvider;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\MessagingGateway;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * تنظیمات درگاه پیامک و واتساپ (شماره 72).
 *
 * کلید API فقط برای نقش مدیر قابل خواندن/نوشتن است (مسیر role:admin و خود
 * کامپوننت هم چک می‌کند). مقدار ذخیره‌شده هرگز کامل به view برنمی‌گردد، فقط
 * پوشانده‌شده (`••••XXXX`) نمایش داده می‌شود تا در HTML نشت نکند.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;

    public string $title = 'تنظیمات پیامک و واتساپ';

    public string $provider = 'none';

    public string $mode = 'log';

    public string $sender = '';

    public string $webhookUrl = '';

    /** خالی یعنی کلید ذخیره‌شده تغییر نمی‌کند. */
    public string $apiKey = '';

    public bool $smsEnabled = false;

    public bool $whatsappEnabled = false;

    public string $testTo = '';

    public string $testChannel = 'sms';

    public function mount(): void
    {
        abort_unless(auth()->user()?->canSee(\App\Enums\Section::Settings), 403);

        $this->provider = Setting::messagingProvider()->value;
        $this->mode = Setting::messagingMode()->value;
        $this->sender = (string) Setting::messagingSender();
        $this->webhookUrl = (string) Setting::messagingWebhookUrl();
        $this->smsEnabled = Setting::smsEnabled();
        $this->whatsappEnabled = Setting::whatsappEnabled();
    }

    #[Computed]
    public function providerOptions(): array
    {
        return MessagingProvider::options();
    }

    #[Computed]
    public function modeOptions(): array
    {
        return MessagingMode::options();
    }

    #[Computed]
    public function status(): array
    {
        return app(MessagingGateway::class)->status();
    }

    public function saveSettings(): void
    {
        abort_unless(auth()->user()?->canSee(\App\Enums\Section::Settings), 403);

        $data = $this->validate([
            'provider' => ['required', Rule::in(array_column(MessagingProvider::options(), 'id'))],
            'mode' => ['required', Rule::in(array_column(MessagingMode::options(), 'id'))],
            'sender' => ['nullable', 'string', 'max:40'],
            'webhookUrl' => ['nullable', 'url', 'max:2048'],
            'apiKey' => ['nullable', 'string', 'max:255'],
        ], [], [
            'provider' => 'سرویس',
            'mode' => 'حالت ارسال',
            'sender' => 'شمارهٔ فرستنده',
            'webhookUrl' => 'نشانی وب‌هوک',
            'apiKey' => 'کلید API',
        ]);

        $subject = Setting::firstOrCreate(
            ['key' => Setting::MESSAGING_PROVIDER],
            ['value' => MessagingProvider::None->value, 'group' => 'messaging'],
        );

        $before = [
            'provider' => $subject->value,
            'mode' => Setting::messagingMode()->value,
            'sms_enabled' => Setting::smsEnabled(),
            'whatsapp_enabled' => Setting::whatsappEnabled(),
            'has_api_key' => Setting::messagingApiKey() !== null,
        ];

        Setting::put(Setting::MESSAGING_PROVIDER, $data['provider'], 'messaging');
        Setting::put(Setting::MESSAGING_MODE, $data['mode'], 'messaging');
        Setting::put(Setting::MESSAGING_SENDER, $data['sender'] === '' ? null : $data['sender'], 'messaging');
        Setting::put(Setting::MESSAGING_WEBHOOK_URL, $data['webhookUrl'] === '' ? null : $data['webhookUrl'], 'messaging');

        if ($data['apiKey'] !== null && trim($data['apiKey']) !== '') {
            Setting::put(Setting::MESSAGING_API_KEY, trim($data['apiKey']), 'messaging');
        }

        Setting::put(Setting::MESSAGING_SMS_ENABLED, $this->smsEnabled ? '1' : '0', 'messaging');
        Setting::put(Setting::MESSAGING_WHATSAPP_ENABLED, $this->whatsappEnabled ? '1' : '0', 'messaging');

        $after = [
            'provider' => $data['provider'],
            'mode' => $data['mode'],
            'sms_enabled' => $this->smsEnabled,
            'whatsapp_enabled' => $this->whatsappEnabled,
            'has_api_key' => Setting::messagingApiKey() !== null,
        ];

        ActivityLog::record($subject->refresh(), 'messaging_settings_updated', $before, $after);

        $this->apiKey = '';
        unset($this->status);

        $this->success('ذخیره شد', 'تنظیمات درگاه و وضعیت اتصال به‌روز شد.');
    }

    public function sendTestMessage(): void
    {
        abort_unless(auth()->user()?->canSee(\App\Enums\Section::Settings), 403);

        $this->testTo = to_english_digits($this->testTo);

        $this->validate([
            'testTo' => ['required', 'string', 'regex:/^(\+98|0)?9\d{9}$/'],
            'testChannel' => ['required', Rule::in(['sms', 'whatsapp'])],
        ], [], [
            'testTo' => 'شمارهٔ گیرنده',
            'testChannel' => 'کانال',
        ]);

        $result = app(MessagingGateway::class)->sendTest(
            $this->testTo,
            $this->testChannel,
        );

        unset($this->status);

        if ($result['sent']) {
            $this->success('ارسال آزمایشی موفق', $result['message']);
        } else {
            $this->warning('ارسال نشد', $result['message']);
        }
    }
}
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <a href="{{ route('settings.index') }}" class="text-xs opacity-60 hover:opacity-100">→ بازگشت به تنظیمات</a>
            <h1 class="text-2xl font-bold mt-1">تنظیمات پیامک و واتساپ</h1>
        </div>
        <span class="badge {{ $this->status['status_color'] }}">{{ $this->status['status_label'] }}</span>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="stat bg-base-100 shadow-sm rounded-box p-3">
            <div class="stat-title">سرویس</div>
            <div class="stat-value text-base">{{ $this->status['provider'] }}</div>
        </div>
        <div class="stat bg-base-100 shadow-sm rounded-box p-3">
            <div class="stat-title">حالت</div>
            <div class="stat-value text-base">{{ $this->status['mode'] }}</div>
        </div>
        <div class="stat bg-base-100 shadow-sm rounded-box p-3">
            <div class="stat-title">کلید API</div>
            <div class="stat-value text-base">{{ $this->status['masked_key'] ?? 'وارد نشده' }}</div>
        </div>
        <div class="stat bg-base-100 shadow-sm rounded-box p-3">
            <div class="stat-title">آخرین آزمایش</div>
            <div class="stat-value text-base">
                {{ $this->status['last_test_at'] ? to_persian_digits(jalali_date($this->status['last_test_at'])) : '—' }}
            </div>
            <div class="stat-desc">{{ $this->status['last_test_result'] ?? 'هنوز آزمایشی ارسال نشده' }}</div>
        </div>
    </div>

    <div class="card bg-base-100 shadow-sm">
        <div class="card-body space-y-3">
            <h2 class="card-title text-base">درگاه و کلید</h2>
            <div class="grid gap-3 md:grid-cols-2">
                <x-select label="نام سرویس" wire:model="provider" :options="$this->providerOptions"
                          option-value="id" option-label="name" error="provider" />
                <x-select label="حالت ارسال" wire:model="mode" :options="$this->modeOptions"
                          option-value="id" option-label="name" error="mode" />
                <x-input label="شمارهٔ فرستنده (اختیاری)" dir="ltr" wire:model="sender" error="sender" />
                <x-input label="نشانی وب‌هوک (برای درگاه وب‌هوک)" dir="ltr" wire:model="webhookUrl" error="webhookUrl" />
            </div>
            <x-input label="کلید API" type="password" dir="ltr" wire:model="apiKey" error="apiKey"
                     hint="{{ $this->status['has_key'] ? 'کلیدی ذخیره شده است؛ برای تغییر، کلید تازه را وارد کنید' : 'کلید فقط با نقش مدیر ذخیره و در جای دیگر نمایش داده نمی‌شود' }}" />

            <div class="flex flex-wrap gap-6 text-sm">
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" wire:model="smsEnabled" class="checkbox checkbox-sm" />
                    <span>ارسال پیامک فعال</span>
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" wire:model="whatsappEnabled" class="checkbox checkbox-sm" />
                    <span>ارسال واتساپ فعال</span>
                </label>
            </div>

            <div class="flex justify-end">
                <button type="button" class="btn btn-sm btn-primary" wire:click="saveSettings">ذخیرهٔ تنظیمات</button>
            </div>
        </div>
    </div>

    <div class="card bg-base-100 shadow-sm">
        <div class="card-body space-y-3">
            <h2 class="card-title text-base">ارسال آزمایشی</h2>
            <p class="text-xs opacity-70">
                پیام آزمایشی بدون تماس بیرونی در حالت «آزمایشی» فقط در گزارش ثبت می‌شود؛
                برای ارسال واقعی، حالت را «واقعی» و کلید API را تنظیم کنید.
            </p>
            <div class="flex flex-wrap items-end gap-3">
                <x-input label="شمارهٔ گیرنده" dir="ltr" placeholder="09123456789" wire:model="testTo" error="testTo" class="w-56" />
                <x-select label="کانال" wire:model="testChannel" class="w-44"
                          :options="[['id' => 'sms', 'name' => 'پیامک'], ['id' => 'whatsapp', 'name' => 'واتساپ']]"
                          option-value="id" option-label="name" error="testChannel" />
                <button type="button" class="btn btn-sm btn-outline" wire:click="sendTestMessage">ارسال آزمایشی</button>
            </div>
        </div>
    </div>
</div>
