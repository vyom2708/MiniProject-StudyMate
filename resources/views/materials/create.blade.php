@php
    $types = $limits['allowed_types'];
    $typeLabel = collect($types)->map(fn ($t) => strtoupper($t))->join(', ', ' or ');
    $accept = collect($types)->map(fn ($t) => '.'.$t)->join(',');
    $tab = old('text') !== null || $errors->has('text') ? 'text' : 'file';
    $uploadConfig = [
        'tab' => $tab,
        'types' => $types,
        'maxBytes' => $limits['max_upload_mb'] * 1024 * 1024,
        'errors' => (object) $errors->getMessages(),
        'title' => $tab === 'file' ? (string) old('title', '') : '',
        'messages' => [
            'type' => 'Only '.$typeLabel.' files are allowed.',
            'size' => 'The file may not be larger than '.$limits['max_upload_mb'].' MB.',
        ],
    ];
@endphp

<x-layout.app title="Add material">
    <x-page-header title="Add material" description="Upload a file or paste your notes. StudyMate extracts the text so you can study it."
        :back="route('materials.index')" back-label="Materials" />

    <div class="mt-8 max-w-2xl" x-data="materialUpload(@js($uploadConfig))">
        @if ($limitReached)
            <x-callout tone="warning" title="Material limit reached" class="mb-6">
                You can keep up to {{ $limits['max_per_user'] }} materials. Delete one to add a new one.
            </x-callout>
        @endif

        <x-callout tone="error" class="mb-6" x-show="error('material')" x-cloak>
            <span x-text="error('material')">{{ $errors->first('material') }}</span>
        </x-callout>
        @error('material')
            <noscript><x-callout tone="error" class="mb-6">{{ $message }}</x-callout></noscript>
        @enderror

        <x-card :padding="false">
            {{-- Tabs --}}
            <div role="tablist" aria-label="Material type" class="flex gap-1 border-b border-line px-3 pt-3 sm:px-4"
                 x-on:keydown.right.prevent="tab = 'text'; $nextTick(() => $refs.tabText.focus())"
                 x-on:keydown.left.prevent="tab = 'file'; $nextTick(() => $refs.tabFile.focus())">
                @foreach (['file' => ['Upload file', 'cloud-upload', 'tabFile'], 'text' => ['Paste text', 'clipboard-paste', 'tabText']] as $key => [$label, $icon, $ref])
                    <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" x-ref="{{ $ref }}"
                            x-on:click="tab = @js($key)"
                            x-bind:aria-selected="(tab === @js($key)).toString()"
                            x-bind:tabindex="tab === @js($key) ? 0 : -1"
                            aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                            class="-mb-px inline-flex h-11 items-center gap-2 border-b-2 border-transparent px-3 text-sm font-medium text-ink-muted transition-colors duration-150 hover:text-ink aria-selected:border-accent aria-selected:text-ink">
                        <x-icon :name="$icon" class="size-4" /> {{ $label }}
                    </button>
                @endforeach
            </div>

            {{-- File upload --}}
            <form id="panel-file" role="tabpanel" aria-labelledby="tab-file" method="POST" action="{{ route('materials.store') }}"
                  enctype="multipart/form-data" novalidate class="space-y-5 p-5 sm:p-6"
                  x-show="tab === 'file'" @if ($tab !== 'file') x-cloak @endif
                  x-on:submit.prevent="submit($event)">
                @csrf

                <div>
                    <span class="block text-sm font-medium text-ink" id="file-label">File</span>
                    <label for="file"
                           x-on:dragover.prevent="dragging = true" x-on:dragleave.prevent="dragging = false" x-on:drop.prevent="drop($event)"
                           x-bind:class="dragging ? 'border-accent bg-accent-soft' : 'border-line-strong hover:border-ink-subtle hover:bg-surface-muted'"
                           x-show="! file"
                           class="mt-1.5 flex cursor-pointer flex-col items-center justify-center rounded-card border border-dashed border-line-strong px-6 py-10 text-center transition-colors duration-150 focus-within:border-accent focus-within:ring-3 focus-within:ring-accent/20">
                        <span class="grid size-11 place-items-center rounded-card bg-accent-soft text-accent-text">
                            <x-icon name="cloud-upload" />
                        </span>
                        <span class="mt-3 text-sm font-medium text-ink">
                            <span class="text-accent-text underline-offset-4">Choose a file</span><span class="max-sm:hidden"> or drag it here</span>
                        </span>
                        <span class="mt-1 text-xs text-ink-muted">{{ $typeLabel }}, up to {{ $limits['max_upload_mb'] }} MB</span>
                        <input id="file" name="file" type="file" accept="{{ $accept }}" class="sr-only" x-ref="file" x-on:change="pick($event)"
                               aria-describedby="file-error" @error('file') aria-invalid="true" @enderror>
                    </label>

                    {{-- Chosen file --}}
                    <div x-show="file" x-cloak class="mt-1.5 flex items-center gap-3 rounded-card border border-line bg-surface-muted px-4 py-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-control bg-surface text-accent-text">
                            <x-icon name="file-text" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-ink" x-text="file?.name"></p>
                            <p class="text-xs text-ink-muted" x-text="fileSize"></p>
                        </div>
                        <x-button variant="ghost" size="sm" square icon="x" x-on:click="clearFile()" x-bind:disabled="uploading">
                            <span class="sr-only">Remove file</span>
                        </x-button>
                    </div>

                    <p id="file-error" class="mt-1.5 text-sm text-error empty:hidden" role="alert" x-text="error('file')">{{ $errors->first('file') }}</p>
                </div>

                <x-input name="title" label="Title" optional maxlength="150" x-model="title" x-on:input="titleTouched = true"
                    hint="Leave empty to use the file name." client-error="error('title')" />

                <x-input name="subject" label="Subject" required maxlength="100" list="subject-options" autocomplete="off"
                    placeholder="e.g. Biology" client-error="error('subject')" />

                {{-- Progress --}}
                <div x-show="uploading" x-cloak class="space-y-2" aria-live="polite">
                    <div class="flex justify-between text-xs text-ink-muted">
                        <span x-text="processing ? 'Extracting text...' : 'Uploading...'"></span>
                        <span x-show="! processing" x-text="progress + '%'"></span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-surface-muted" role="progressbar" aria-label="Upload progress"
                         aria-valuemin="0" aria-valuemax="100" x-bind:aria-valuenow="progress">
                        <div class="h-full rounded-full bg-accent transition-[width] duration-200 ease-calm" x-bind:style="`width: ${progress}%`"></div>
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-2 border-t border-line pt-5 sm:flex-row sm:justify-end">
                    <x-button variant="secondary" :href="route('materials.index')">Cancel</x-button>
                    <x-button type="submit" icon="cloud-upload" :disabled="$limitReached" x-bind:disabled="uploading || {{ $limitReached ? 'true' : 'false' }}">
                        <span x-text="uploading ? 'Uploading...' : 'Upload'">Upload</span>
                    </x-button>
                </div>
            </form>

            {{-- Paste text --}}
            <form id="panel-text" role="tabpanel" aria-labelledby="tab-text" method="POST" action="{{ route('materials.store') }}"
                  novalidate class="space-y-5 p-5 sm:p-6"
                  x-show="tab === 'text'" @if ($tab !== 'text') x-cloak @endif
                  x-on:submit.prevent="submit($event)"
                  x-data="{ chars: @js(mb_strlen((string) old('text', ''))) }">
                @csrf

                <x-input name="title" id="text-title" label="Title" required maxlength="150" client-error="error('title')" />
                <x-input name="subject" id="text-subject" label="Subject" required maxlength="100" list="subject-options" autocomplete="off"
                    placeholder="e.g. Physics" client-error="error('subject')" />
                <div>
                    <x-textarea name="text" label="Text" rows="12" placeholder="Paste your notes here"
                        maxlength="{{ $limits['max_extracted_chars'] }}" x-on:input="chars = $event.target.value.length"
                        client-error="error('text')" />
                    <p class="mt-1 text-right text-xs tabular-nums text-ink-muted">
                        <span x-text="chars.toLocaleString()">0</span> / {{ number_format($limits['max_extracted_chars']) }} characters
                        (min. {{ $limits['min_text_chars'] }})
                    </p>
                </div>

                <div class="flex flex-col-reverse gap-2 border-t border-line pt-5 sm:flex-row sm:justify-end">
                    <x-button variant="secondary" :href="route('materials.index')">Cancel</x-button>
                    <x-button type="submit" icon="check" :disabled="$limitReached" x-bind:disabled="uploading || {{ $limitReached ? 'true' : 'false' }}">
                        <span x-text="uploading ? 'Saving...' : 'Save material'">Save material</span>
                    </x-button>
                </div>
            </form>

            <datalist id="subject-options">
                @foreach ($subjects as $subject)
                    <option value="{{ $subject }}"></option>
                @endforeach
            </datalist>
        </x-card>
    </div>
</x-layout.app>
