<div class="bg-base-100 rounded-box shadow p-4 space-y-3">
    <h3 class="font-bold">ثبت پرداخت</h3>

    <label class="form-control w-full">
        <span class="label-text mb-1">مبلغ (تومان)</span>
        <input
            type="text"
            inputmode="numeric"
            wire:model="amount"
            placeholder="مثلاً ۲٬۰۰۰٬۰۰۰"
            class="input input-bordered input-sm w-full" />
        @error('amount')
            <span class="text-error text-xs mt-1">{{ $message }}</span>
        @enderror
    </label>

    <label class="form-control w-full">
        <span class="label-text mb-1">روش پرداخت</span>
        <select wire:model="method" class="select select-bordered select-sm w-full">
            @foreach (\App\Enums\PaymentMethod::options() as $option)
                <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
            @endforeach
        </select>
        @error('method')
            <span class="text-error text-xs mt-1">{{ $message }}</span>
        @enderror
    </label>

    <div>
        <livewire:jalali-date-picker wire:model.live="paidAt" label="تاریخ پرداخت (شمسی)" />
        @error('paidAt')
            <span class="text-error text-xs mt-1">{{ $message }}</span>
        @enderror
    </div>

    <label class="form-control w-full">
        <span class="label-text mb-1">شمارهٔ پیگیری</span>
        <input
            type="text"
            wire:model="reference"
            class="input input-bordered input-sm w-full" />
        <span class="label-text-alt opacity-60">برای کارت و چک الزامی است.</span>
        @error('reference')
            <span class="text-error text-xs mt-1">{{ $message }}</span>
        @enderror
    </label>

    <button
        type="button"
        wire:click="save"
        wire:loading.attr="disabled"
        wire:target="save"
        class="btn btn-primary btn-sm w-full">
        ثبت پرداخت
    </button>
</div>
