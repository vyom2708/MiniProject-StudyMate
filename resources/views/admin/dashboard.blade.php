<x-layout.app title="Admin">
    <x-page-header eyebrow="Admin" title="Admin overview" description="Accounts and AI usage across StudyMate." />

    <section class="mt-8 grid grid-cols-2 gap-4 lg:grid-cols-4" aria-label="Overview">
        <x-stat-card label="Students" icon="users" :value="$overview['students']" hint="Student accounts" />
        <x-stat-card label="Admins" icon="shield" :value="$overview['admins']" hint="Admin accounts" />
        <x-stat-card label="Suspended" icon="lock" :value="$overview['suspended']" hint="Accounts blocked from login" />
        <x-stat-card label="AI requests" icon="cpu" :value="$overview['ai_requests']" hint="Logged so far" />
    </section>

    <x-card :padding="false" class="mt-6">
        <x-empty-state icon="layers" title="More admin tools are on the way">
            Searching users, suspending accounts and AI usage reports arrive in a later milestone.
        </x-empty-state>
    </x-card>
</x-layout.app>
