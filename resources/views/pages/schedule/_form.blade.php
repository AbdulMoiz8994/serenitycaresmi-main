@props([
    'schedule' => null,
    'clients',
    'employees',
    'eventTypes',
    'statuses' => null,
    'showStatus' => false,
    'preselectedClientId' => null,
    'preselectedEmployeeId' => null,
    'preselectedClient' => null,
    'preselectedEmployee' => null,
    'suggestedCaregiver' => null,
    'caregiverClients' => null,
])

@php
    use App\Models\Schedule;

    // Which "side" launched this form? Drives the include-the-other-party prompt.
    $mode = $preselectedClientId ? 'client' : ($preselectedEmployeeId ? 'caregiver' : 'both');

    $reminderEnabledInit = old('reminder_enabled', $schedule?->reminder_enabled) ? 'true' : 'false';
    $reminderRecipientInit = old('reminder_recipient', $schedule?->reminder_recipient);
@endphp

<div x-data="{
        mode: '{{ $mode }}',
        includeCaregiver: {{ $mode === 'client' && old('employee_id', $preselectedEmployeeId) ? 'true' : 'false' }},
        includeClient: {{ $mode === 'caregiver' && old('client_id', $preselectedClientId) ? 'true' : 'false' }},
        suggestedCaregiverId: '{{ $suggestedCaregiver?->id }}',
        reminderEnabled: {{ $reminderEnabledInit }},
        applySuggestedCaregiver() {
            if (this.includeCaregiver && this.suggestedCaregiverId) {
                this.$refs.employeeSelect.value = this.suggestedCaregiverId;
            }
        },
     }"
     class="space-y-6">

    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
        <div class="md:col-span-2">
            <label class="mb-2 block text-xs font-black uppercase tracking-widest text-gray-400">Title <span class="font-semibold normal-case tracking-normal text-gray-400">(optional)</span></label>
            <input type="text" name="title" value="{{ old('title', $schedule?->title) }}" maxlength="255" placeholder="Leave blank — we'll name it from the type and person (e.g. “Intake — John Doe”)"
                   class="w-full rounded-2xl border border-gray-100 bg-gray-50 px-4 py-3 font-bold outline-none transition-all focus:ring-2 focus:ring-[#E569B6]/10 dark:border-white/10 dark:bg-white/5 dark:text-white">
            @error('title')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="mb-2 block text-xs font-black uppercase tracking-widest text-gray-400">Event Type <span class="text-red-500">*</span></label>
            <select name="event_type" required class="w-full rounded-2xl border border-gray-100 bg-gray-50 px-4 py-3 font-bold outline-none dark:border-white/10 dark:bg-white/5 dark:text-white">
                @foreach ($eventTypes as $type)
                    <option value="{{ $type }}" @selected(old('event_type', $schedule?->event_type ?? 'care_visit') === $type)>{{ str_replace('_', ' ', ucfirst($type)) }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-gray-400">Care visit = EVV clock in/out. Everything else is a plain appointment.</p>
            @error('event_type')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        @if ($showStatus && $statuses)
            <div>
                <label class="mb-2 block text-xs font-black uppercase tracking-widest text-gray-400">Status <span class="text-red-500">*</span></label>
                <select name="status" required class="w-full rounded-2xl border border-gray-100 bg-gray-50 px-4 py-3 font-bold outline-none dark:border-white/10 dark:bg-white/5 dark:text-white">
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected(old('status', $schedule?->status) === $status)>{{ $status }}</option>
                    @endforeach
                </select>
                @error('status')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
        @endif
    </div>

    {{-- Who's on this appointment — with the include-the-other-party prompt --}}
    <div class="rounded-2xl border border-[#e6eef9] bg-[#f8fafc] p-4">
        <p class="mb-3 text-xs font-black uppercase tracking-widest text-gray-400">Who's on this appointment</p>

        @if ($mode === 'client' && $preselectedClient)
            <p class="mb-3 text-sm text-gray-600">Scheduling for <span class="font-bold text-[#0f172a]">{{ $preselectedClient->first_name }} {{ $preselectedClient->last_name }}</span>.</p>
        @elseif ($mode === 'caregiver' && $preselectedEmployee)
            <p class="mb-3 text-sm text-gray-600">Scheduling for <span class="font-bold text-[#0f172a]">{{ $preselectedEmployee->first_name }} {{ $preselectedEmployee->last_name }}</span>.</p>
        @endif

        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
            {{-- Client --}}
            <div x-show="mode !== 'caregiver' || includeClient" x-cloak>
                <label class="mb-2 block text-xs font-black uppercase tracking-widest text-gray-400">Client</label>
                <select name="client_id" x-ref="clientSelect" class="w-full rounded-2xl border border-gray-100 bg-white px-4 py-3 font-bold outline-none dark:border-white/10 dark:bg-white/5 dark:text-white">
                    <option value="">None</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}" @selected((string) old('client_id', $schedule?->client_id ?? $preselectedClientId) === (string) $client->id)>{{ $client->first_name }} {{ $client->last_name }}</option>
                    @endforeach
                </select>
                @error('client_id')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>

            {{-- Caregiver --}}
            <div x-show="mode !== 'client' || includeCaregiver" x-cloak>
                <label class="mb-2 block text-xs font-black uppercase tracking-widest text-gray-400">Caregiver / Employee</label>
                <select name="employee_id" x-ref="employeeSelect" class="w-full rounded-2xl border border-gray-100 bg-white px-4 py-3 font-bold outline-none dark:border-white/10 dark:bg-white/5 dark:text-white">
                    <option value="">None</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected((string) old('employee_id', $schedule?->employee_id ?? $preselectedEmployeeId) === (string) $employee->id)>{{ $employee->first_name }} {{ $employee->last_name }}</option>
                    @endforeach
                </select>
                @error('employee_id')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- Client-side: include this client's caregiver? --}}
        @if ($mode === 'client')
            <label class="mt-3 flex items-center gap-2 text-sm font-semibold text-[#334155]">
                <input type="checkbox" x-model="includeCaregiver" @change="applySuggestedCaregiver()" class="h-4 w-4 rounded border-gray-300 text-[#E569B6]">
                Also include a caregiver on this appointment
                @if ($suggestedCaregiver)
                    <span class="text-[#64748b]">— suggested: {{ $suggestedCaregiver->first_name }} {{ $suggestedCaregiver->last_name }}</span>
                @endif
            </label>
        @endif

        {{-- Caregiver-side: include a client? --}}
        @if ($mode === 'caregiver')
            <label class="mt-3 flex items-center gap-2 text-sm font-semibold text-[#334155]">
                <input type="checkbox" x-model="includeClient" class="h-4 w-4 rounded border-gray-300 text-[#E569B6]">
                Also include a client on this appointment (intake, assessment, etc.)
            </label>
            @if ($caregiverClients && $caregiverClients->isNotEmpty())
                <div class="mt-2 flex flex-wrap gap-1.5" x-show="includeClient" x-cloak>
                    <span class="text-xs text-gray-400">Their clients:</span>
                    @foreach ($caregiverClients as $cc)
                        <button type="button" @click="$refs.clientSelect.value = '{{ $cc->id }}'"
                            class="rounded-full border border-[#dbe6ff] bg-[#eff4ff] px-2.5 py-0.5 text-xs font-semibold text-[#E569B6]">{{ $cc->first_name }} {{ $cc->last_name }}</button>
                    @endforeach
                </div>
            @endif
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
        <div class="md:col-span-2">
            <x-form.date-picker name="date" label="Date" :defaultDate="old('date', $schedule?->date?->format('Y-m-d'))" placeholder="YYYY-MM-DD" required />
            @error('date')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        <div>
            <x-form.date-picker name="start_time" label="Start Time" :enableTime="true" :noCalendar="true" dateFormat="h:i K" placeholder="09:00 AM" :defaultDate="old('start_time', $schedule?->start_time)" required />
            @error('start_time')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        <div>
            <x-form.date-picker name="end_time" label="End Time" :enableTime="true" :noCalendar="true" dateFormat="h:i K" placeholder="05:00 PM" :defaultDate="old('end_time', $schedule?->end_time)" required />
            @error('end_time')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        <div class="md:col-span-2">
            <label class="mb-2 block text-xs font-black uppercase tracking-widest text-gray-400">Location / Address</label>
            <input type="text" name="address" data-gmaps value="{{ old('address', $schedule?->address) }}" maxlength="255" autocomplete="off" placeholder="Start typing an address…"
                   class="w-full rounded-2xl border border-gray-100 bg-gray-50 px-4 py-3 font-bold outline-none dark:border-white/10 dark:bg-white/5 dark:text-white">
            <p class="mt-1 text-xs text-gray-400">Google Maps address suggestions activate once the Maps API key is configured.</p>
            @error('address')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        <div class="md:col-span-2">
            <label class="mb-2 block text-xs font-black uppercase tracking-widest text-gray-400">Description / Notes</label>
            <textarea name="description" rows="4" maxlength="5000"
                      class="w-full rounded-2xl border border-gray-100 bg-gray-50 px-4 py-3 text-sm outline-none dark:border-white/10 dark:bg-white/5 dark:text-white">{{ old('description', $schedule?->description) }}</textarea>
            @error('description')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>
    </div>

    {{-- Automated SMS reminder --}}
    <div class="rounded-2xl border border-[#e6eef9] bg-[#f8fafc] p-4">
        <input type="hidden" name="reminder_enabled" :value="reminderEnabled ? 1 : 0">
        <label class="flex items-center gap-2 text-sm font-bold text-[#0f172a]">
            <input type="checkbox" x-model="reminderEnabled" class="h-4 w-4 rounded border-gray-300 text-[#E569B6]">
            Send an automated text reminder 1 day before
        </label>
        <div x-show="reminderEnabled" x-cloak class="mt-3">
            <label class="mb-2 block text-xs font-black uppercase tracking-widest text-gray-400">Text the reminder to</label>
            <select name="reminder_recipient" class="w-full max-w-xs rounded-2xl border border-gray-100 bg-white px-4 py-3 font-bold outline-none dark:border-white/10 dark:bg-white/5 dark:text-white">
                <option value="{{ Schedule::REMINDER_CLIENT }}" @selected($reminderRecipientInit === Schedule::REMINDER_CLIENT)>Client</option>
                <option value="{{ Schedule::REMINDER_CAREGIVER }}" @selected($reminderRecipientInit === Schedule::REMINDER_CAREGIVER)>Caregiver</option>
                <option value="{{ Schedule::REMINDER_BOTH }}" @selected($reminderRecipientInit === Schedule::REMINDER_BOTH)>Both</option>
            </select>
            <p class="mt-2 text-xs text-gray-400">Sends via RingCentral the day before. Reminders are staged and become active once RingCentral is connected in Integrations.</p>
        </div>
    </div>
</div>
