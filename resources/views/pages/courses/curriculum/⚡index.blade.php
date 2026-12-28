<?php

use App\Enums\ResourceKind;
use App\Enums\Role;
use App\Models\Course;
use App\Models\CourseChapter;
use App\Models\CourseResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * سرفصل و منابع دوره (شماره 69).
 *
 * فصل‌ها ترتیب دارند و با بالا/پایین جابه‌جا می‌شوند؛ منابع یا به فصل
 * می‌چسبند یا عمومی دوره‌اند. ویرایش فقط برای مدیر/معاون و دبیرِ خودِ دوره
 * است؛ بقیه نقش‌ها (پذیرش، کارمند، دبیر دوره‌های دیگر) فقط می‌بینند —
 * مجوز در خود اکشن‌ها چک می‌شود، نه با پنهان‌کردن دکمه (R7).
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;

    public Course $course;

    public string $title = 'سرفصل دوره';

    public bool $showChapterModal = false;

    public ?int $editingChapterId = null;

    public string $chapter_title = '';

    public string $chapter_description = '';

    public bool $showResourceModal = false;

    public ?int $editingResourceId = null;

    public string $resource_title = '';

    public string $resource_kind = '';

    public string $resource_chapter_id = '';

    public string $resource_author = '';

    public string $resource_publisher = '';

    public string $resource_url = '';

    public bool $showDeleteChapterModal = false;

    public ?int $deletingChapterId = null;

    public string $deletingChapterTitle = '';

    public int $deletingChapterResources = 0;

    public bool $showDeleteResourceModal = false;

    public ?int $deletingResourceId = null;

    public string $deletingResourceTitle = '';

    public function mount(Course $course): void
    {
        $this->course = $course->load(['subject', 'teacher']);
    }

    /** مدیر/سوپرادمین/معاون همهٔ دوره‌ها را؛ دبیر فقط دورهٔ خودش را. */
    #[Computed]
    public function canManage(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        if ($user->role->isPrivileged() || $user->role === Role::Deputy) {
            return true;
        }

        return $user->role === Role::Teacher
            && $user->teacher_id !== null
            && (int) $this->course->teacher_id === (int) $user->teacher_id;
    }

    private function ensureCanManage(): void
    {
        abort_unless($this->canManage, 403, 'ویرایش سرفصل برای شما مجاز نیست.');
    }

    #[Computed]
    public function chapters()
    {
        return $this->course->chapters()->with('resources')->get();
    }

    #[Computed]
    public function generalResources()
    {
        return $this->course->resources()->whereNull('chapter_id')->get();
    }

    #[Computed]
    public function resourceKindOptions(): array
    {
        return ResourceKind::options();
    }

    #[Computed]
    public function chapterOptions(): array
    {
        return $this->course->chapters()->get()
            ->map(fn (CourseChapter $chapter) => ['id' => (string) $chapter->id, 'name' => $chapter->title])
            ->prepend(['id' => '', 'name' => 'عمومی دوره (بدون فصل)'])
            ->values()
            ->all();
    }

    public function openCreateChapter(): void
    {
        $this->ensureCanManage();

        $this->resetChapterForm();
        $this->showChapterModal = true;
    }

    public function openEditChapter(int $id): void
    {
        $this->ensureCanManage();

        $chapter = $this->course->chapters()->findOrFail($id);

        $this->editingChapterId = $chapter->id;
        $this->chapter_title = $chapter->title;
        $this->chapter_description = (string) $chapter->description;
        $this->resetValidation();
        $this->showChapterModal = true;
    }

    public function saveChapter(): void
    {
        $this->ensureCanManage();

        $this->validate([
            'chapter_title' => ['required', 'string', 'min:2', 'max:255'],
            'chapter_description' => ['nullable', 'string', 'max:3000'],
        ], [], [
            'chapter_title' => 'عنوان فصل',
            'chapter_description' => 'توضیح فصل',
        ]);

        if ($this->editingChapterId === null) {
            $this->course->chapters()->create([
                'title' => $this->chapter_title,
                'description' => $this->chapter_description === '' ? null : $this->chapter_description,
            ]);

            $this->success('فصل اضافه شد', 'فصل جدید به انتهای سرفصل چسبید.');
        } else {
            $chapter = $this->course->chapters()->findOrFail($this->editingChapterId);
            $chapter->update([
                'title' => $this->chapter_title,
                'description' => $this->chapter_description === '' ? null : $this->chapter_description,
            ]);

            $this->info('ذخیره شد', 'عنوان و توضیح فصل به‌روز شد.');
        }

        $this->showChapterModal = false;
        $this->resetChapterForm();
        unset($this->chapters, $this->chapterOptions);
    }

    public function moveChapter(int $id, int $direction): void
    {
        $this->ensureCanManage();

        $chapters = $this->course->chapters()->get()->values();
        $index = $chapters->search(fn (CourseChapter $chapter) => $chapter->id === $id);

        if ($index === false) {
            return;
        }

        $target = $index + ($direction < 0 ? -1 : 1);

        if ($target < 0 || $target >= $chapters->count()) {
            return;
        }

        DB::transaction(function () use ($chapters, $index, $target) {
            $moved = $chapters[$index];
            $other = $chapters[$target];

            $movedPosition = $moved->position;
            $moved->update(['position' => $other->position]);
            $other->update(['position' => $movedPosition]);

            // شماره‌ها را ۱..n تمیز کن تا پس از چند جابه‌جایی/حذف درهم نروند
            $this->course->chapters()->get()->values()->each(
                fn (CourseChapter $chapter, int $i) => $chapter->update(['position' => $i + 1])
            );
        });

        unset($this->chapters, $this->chapterOptions);
    }

    public function confirmDeleteChapter(int $id): void
    {
        $this->ensureCanManage();

        $chapter = $this->course->chapters()->withCount('resources')->findOrFail($id);

        $this->deletingChapterId = $chapter->id;
        $this->deletingChapterTitle = $chapter->title;
        $this->deletingChapterResources = $chapter->resources_count;
        $this->showDeleteChapterModal = true;
    }

    public function deleteChapter(): void
    {
        $this->ensureCanManage();

        if ($this->deletingChapterId === null) {
            return;
        }

        $chapter = $this->course->chapters()->findOrFail($this->deletingChapterId);
        $chapter->delete();

        // ترتیب باقی‌مانده را دوباره ۱..n کن
        DB::transaction(function () {
            $this->course->chapters()->get()->values()->each(
                fn (CourseChapter $chapter, int $i) => $chapter->update(['position' => $i + 1])
            );
        });

        $this->showDeleteChapterModal = false;
        $this->deletingChapterId = null;
        unset($this->chapters, $this->chapterOptions);

        $this->warning('حذف شد', 'فصل و منابع چسبیده به آن پاک شدند.');
    }

    public function openCreateResource(?int $chapterId = null): void
    {
        $this->ensureCanManage();

        $this->resetResourceForm();
        $this->resource_chapter_id = $chapterId === null ? '' : (string) $chapterId;
        $this->resource_kind = ResourceKind::Book->value;
        $this->showResourceModal = true;
    }

    public function openEditResource(int $id): void
    {
        $this->ensureCanManage();

        $resource = $this->course->resources()->findOrFail($id);

        $this->editingResourceId = $resource->id;
        $this->resource_title = $resource->title;
        $this->resource_kind = $resource->kind?->value ?? ResourceKind::Other->value;
        $this->resource_chapter_id = $resource->chapter_id === null ? '' : (string) $resource->chapter_id;
        $this->resource_author = (string) $resource->author;
        $this->resource_publisher = (string) $resource->publisher;
        $this->resource_url = (string) $resource->url;
        $this->resetValidation();
        $this->showResourceModal = true;
    }

    public function saveResource(): void
    {
        $this->ensureCanManage();

        $this->validate([
            'resource_title' => ['required', 'string', 'min:2', 'max:255'],
            'resource_kind' => ['required', Rule::in(array_column(ResourceKind::options(), 'id'))],
            'resource_chapter_id' => [
                'nullable',
                Rule::exists('course_chapters', 'id')->where('course_id', $this->course->id),
            ],
            'resource_author' => ['nullable', 'string', 'max:255'],
            'resource_publisher' => ['nullable', 'string', 'max:255'],
            'resource_url' => ['nullable', 'required_if:resource_kind,'.ResourceKind::Link->value, 'url', 'max:2048'],
        ], [], [
            'resource_title' => 'عنوان منبع',
            'resource_kind' => 'نوع منبع',
            'resource_chapter_id' => 'فصل',
            'resource_author' => 'نویسنده',
            'resource_publisher' => 'ناشر',
            'resource_url' => 'نشانی',
        ]);

        $data = [
            'chapter_id' => $this->resource_chapter_id === '' ? null : (int) $this->resource_chapter_id,
            'kind' => $this->resource_kind,
            'title' => $this->resource_title,
            'author' => $this->resource_author === '' ? null : $this->resource_author,
            'publisher' => $this->resource_publisher === '' ? null : $this->resource_publisher,
            'url' => $this->resource_url === '' ? null : $this->resource_url,
        ];

        if ($this->editingResourceId === null) {
            $this->course->resources()->create($data);
            $this->success('منبع اضافه شد', 'به '.($data['chapter_id'] === null ? 'منابع عمومی دوره' : 'فصل انتخاب‌شده').' اضافه شد.');
        } else {
            $resource = $this->course->resources()->findOrFail($this->editingResourceId);
            $resource->update($data);
            $this->info('ذخیره شد', 'اطلاعات منبع به‌روز شد.');
        }

        $this->showResourceModal = false;
        $this->resetResourceForm();
        unset($this->chapters, $this->generalResources);
    }

    public function confirmDeleteResource(int $id): void
    {
        $this->ensureCanManage();

        $resource = $this->course->resources()->findOrFail($id);

        $this->deletingResourceId = $resource->id;
        $this->deletingResourceTitle = $resource->title;
        $this->showDeleteResourceModal = true;
    }

    public function deleteResource(): void
    {
        $this->ensureCanManage();

        if ($this->deletingResourceId === null) {
            return;
        }

        $this->course->resources()->findOrFail($this->deletingResourceId)->delete();

        $this->showDeleteResourceModal = false;
        $this->deletingResourceId = null;
        unset($this->chapters, $this->generalResources);

        $this->warning('حذف شد', 'منبع از سرفصل پاک شد.');
    }

    private function resetChapterForm(): void
    {
        $this->editingChapterId = null;
        $this->chapter_title = '';
        $this->chapter_description = '';
        $this->resetValidation();
    }

    private function resetResourceForm(): void
    {
        $this->editingResourceId = null;
        $this->resource_title = '';
        $this->resource_kind = '';
        $this->resource_chapter_id = '';
        $this->resource_author = '';
        $this->resource_publisher = '';
        $this->resource_url = '';
        $this->resetValidation();
    }
}
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <a href="{{ route('courses.index') }}" class="text-xs opacity-60 hover:opacity-100">→ بازگشت به دوره‌ها</a>
            <h1 class="text-2xl font-bold mt-1">سرفصل «{{ $course->title }}»</h1>
            <p class="text-sm opacity-60">
                {{ $course->subject?->name ?? '—' }}
                @if ($course->teacher)
                    · {{ $course->teacher->first_name }} {{ $course->teacher->last_name }}
                @endif
                @unless ($this->canManage)
                    · <span class="badge badge-ghost badge-sm">فقط مشاهده</span>
                @endunless
            </p>
        </div>

        @if ($this->canManage)
            <div class="flex gap-2">
                <button type="button" class="btn btn-sm btn-outline" wire:click="openCreateResource">منبع عمومی تازه</button>
                <button type="button" class="btn btn-sm btn-primary" wire:click="openCreateChapter">فصل تازه</button>
            </div>
        @endif
    </div>

    {{-- منابع عمومی دوره (بدون فصل) --}}
    <div class="card bg-base-100 shadow-sm">
        <div class="card-body">
            <h2 class="card-title text-base">منابع عمومی دوره</h2>

            @forelse ($this->generalResources as $resource)
                <div class="flex items-start justify-between gap-3 border-b border-base-200 last:border-0 py-2" wire:key="general-resource-{{ $resource->id }}">
                    <div class="text-sm">
                        <span class="badge badge-sm {{ $resource->kind?->color() }}">{{ $resource->kindLabel() }}</span>
                        <span class="font-medium">{{ $resource->title }}</span>
                        @if ($resource->author || $resource->publisher)
                            <span class="opacity-60 text-xs">— {{ $resource->author }}{{ $resource->author && $resource->publisher ? ' · ' : '' }}{{ $resource->publisher }}</span>
                        @endif
                        @if ($resource->url)
                            <a href="{{ $resource->url }}" target="_blank" rel="noopener" class="link link-primary text-xs block">{{ $resource->url }}</a>
                        @endif
                    </div>
                    @if ($this->canManage)
                        <div class="flex gap-1 shrink-0">
                            <button type="button" class="btn btn-xs btn-ghost" wire:click="openEditResource({{ $resource->id }})">ویرایش</button>
                            <button type="button" class="btn btn-xs btn-outline btn-error" wire:click="confirmDeleteResource({{ $resource->id }})">حذف</button>
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-sm opacity-60">منبع عمومی ثبت نشده است.</p>
            @endforelse
        </div>
    </div>

    {{-- فصل‌ها --}}
    @forelse ($this->chapters as $index => $chapter)
        <div class="card bg-base-100 shadow-sm" wire:key="chapter-{{ $chapter->id }}">
            <div class="card-body">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="font-bold">
                            <span class="badge badge-neutral badge-sm">{{ to_persian_digits($chapter->position) }}</span>
                            {{ $chapter->title }}
                        </h2>
                        @if ($chapter->description)
                            <p class="text-sm opacity-70 mt-1 whitespace-pre-line">{{ $chapter->description }}</p>
                        @endif
                    </div>

                    @if ($this->canManage)
                        <div class="flex flex-wrap gap-1">
                            <button type="button" class="btn btn-xs btn-ghost" wire:click="moveChapter({{ $chapter->id }}, -1)"
                                @disabled($loop->first) title="بالا">↑</button>
                            <button type="button" class="btn btn-xs btn-ghost" wire:click="moveChapter({{ $chapter->id }}, 1)"
                                @disabled($loop->last) title="پایین">↓</button>
                            <button type="button" class="btn btn-xs btn-ghost" wire:click="openCreateResource({{ $chapter->id }})">منبع تازه</button>
                            <button type="button" class="btn btn-xs btn-ghost" wire:click="openEditChapter({{ $chapter->id }})">ویرایش</button>
                            <button type="button" class="btn btn-xs btn-outline btn-error" wire:click="confirmDeleteChapter({{ $chapter->id }})">حذف</button>
                        </div>
                    @endif
                </div>

                @forelse ($chapter->resources as $resource)
                    <div class="flex items-start justify-between gap-3 border-t border-base-200 pt-2 mt-2 text-sm" wire:key="resource-{{ $resource->id }}">
                        <div>
                            <span class="badge badge-sm {{ $resource->kind?->color() }}">{{ $resource->kindLabel() }}</span>
                            <span class="font-medium">{{ $resource->title }}</span>
                            @if ($resource->author || $resource->publisher)
                                <span class="opacity-60 text-xs">— {{ $resource->author }}{{ $resource->author && $resource->publisher ? ' · ' : '' }}{{ $resource->publisher }}</span>
                            @endif
                            @if ($resource->url)
                                <a href="{{ $resource->url }}" target="_blank" rel="noopener" class="link link-primary text-xs block">{{ $resource->url }}</a>
                            @endif
                        </div>
                        @if ($this->canManage)
                            <div class="flex gap-1 shrink-0">
                                <button type="button" class="btn btn-xs btn-ghost" wire:click="openEditResource({{ $resource->id }})">ویرایش</button>
                                <button type="button" class="btn btn-xs btn-outline btn-error" wire:click="confirmDeleteResource({{ $resource->id }})">حذف</button>
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-sm opacity-60 border-t border-base-200 pt-2 mt-2">منبعی برای این فصل ثبت نشده است.</p>
                @endforelse
            </div>
        </div>
    @empty
        <div class="card bg-base-100 shadow-sm">
            <div class="card-body text-sm opacity-60">
                هنوز فصلی برای این دوره ثبت نشده است.
            </div>
        </div>
    @endforelse

    {{-- مودال فصل --}}
    @if ($showChapterModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-lg">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">{{ $editingChapterId === null ? 'فصل تازه' : 'ویرایش فصل' }}</h2>
                    <x-input label="عنوان فصل" wire:model="chapter_title" error="chapter_title" />
                    <x-input label="توضیح (اختیاری)" wire:model="chapter_description" error="chapter_description" />
                    <div class="flex justify-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showChapterModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="saveChapter">ذخیره</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- مودال منبع --}}
    @if ($showResourceModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-lg">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">{{ $editingResourceId === null ? 'منبع تازه' : 'ویرایش منبع' }}</h2>
                    <x-select label="نوع منبع" wire:model="resource_kind" :options="$this->resourceKindOptions"
                              option-value="id" option-label="name" error="resource_kind" />
                    <x-select label="فصل (یا عمومی دوره)" wire:model="resource_chapter_id" :options="$this->chapterOptions"
                              option-value="id" option-label="name" error="resource_chapter_id" />
                    <x-input label="عنوان" wire:model="resource_title" error="resource_title" />
                    <div class="grid gap-3 md:grid-cols-2">
                        <x-input label="نویسنده (اختیاری)" wire:model="resource_author" error="resource_author" />
                        <x-input label="ناشر (اختیاری)" wire:model="resource_publisher" error="resource_publisher" />
                    </div>
                    <x-input label="نشانی اینترنتی (اختیاری؛ برای پیوند الزامی)" dir="ltr" wire:model="resource_url" error="resource_url" />
                    <div class="flex justify-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showResourceModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-primary" wire:click="saveResource">ذخیره</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- تأیید حذف فصل --}}
    @if ($showDeleteChapterModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-sm">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">حذف فصل؟</h2>
                    <p class="text-sm opacity-70">
                        فصل «{{ $deletingChapterTitle }}»
                        @if ($deletingChapterResources > 0)
                            و {{ to_persian_digits($deletingChapterResources) }} منبع چسبیده به آن
                        @endif
                        حذف می‌شود؛ برگشت‌پذیر نیست.
                    </p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showDeleteChapterModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-error" wire:click="deleteChapter">حذف کن</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- تأیید حذف منبع --}}
    @if ($showDeleteResourceModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div class="card bg-base-100 shadow-xl w-full max-w-sm">
                <div class="card-body space-y-3">
                    <h2 class="card-title text-base">حذف منبع؟</h2>
                    <p class="text-sm opacity-70">منبع «{{ $deletingResourceTitle }}» حذف می‌شود.</p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-sm btn-ghost" wire:click="$set('showDeleteResourceModal', false)">انصراف</button>
                        <button type="button" class="btn btn-sm btn-error" wire:click="deleteResource">حذف کن</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
