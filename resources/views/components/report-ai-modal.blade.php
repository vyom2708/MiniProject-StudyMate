{{-- Report wrong AI output. Opened by <x-ai-disclaimer> and <x-ai-report-button>; once per page. --}}
@php($reportErrors = $errors->has('reason') || $errors->has('artifact_id') || $errors->has('artifact_type'))
<x-modal name="report-ai" title="Report an issue" :show="$reportErrors"
    description="Tell us what is wrong, for example a fact that is not in your material or a confusing answer.">
    <form method="POST" action="{{ route('ai.report') }}" class="space-y-5" novalidate
          x-data="{ type: @js(old('artifact_type', '')), id: @js(old('artifact_id', '')), label: @js(old('artifact_label', 'this AI output')) }"
          x-on:report-ai.window="type = $event.detail.type; id = $event.detail.id; label = $event.detail.label; $dispatch('open-modal', 'report-ai')">
        @csrf
        <input type="hidden" name="artifact_type" x-bind:value="type">
        <input type="hidden" name="artifact_id" x-bind:value="id">
        <input type="hidden" name="artifact_label" x-bind:value="label">
        <p class="text-sm text-ink">You are reporting <span class="font-medium" x-text="label"></span>.</p>
        <x-textarea name="reason" label="What is wrong?" rows="4" maxlength="1000" required />
        @error('artifact_id')<p class="text-sm text-error">{{ $message }}</p>@enderror
        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'report-ai')">Cancel</x-button>
            <x-button type="submit" icon="flag">Send report</x-button>
        </div>
    </form>
</x-modal>
