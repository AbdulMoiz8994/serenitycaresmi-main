@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb pageTitle="New Schedule Event" />

    <div class="rounded-xl border border-gray-100 bg-white p-6 shadow-[0_1px_3px_rgba(15,23,42,0.04)] border-gray-100 bg-white">
        <form method="POST" action="{{ route('schedule.store') }}" class="space-y-6">
            @csrf
            @include('pages.schedule._form', [
                'clients' => $clients,
                'employees' => $employees,
                'eventTypes' => $eventTypes,
                'preselectedClientId' => $preselectedClientId ?? null,
                'preselectedEmployeeId' => $preselectedEmployeeId ?? null,
                'preselectedClient' => $preselectedClient ?? null,
                'preselectedEmployee' => $preselectedEmployee ?? null,
                'suggestedCaregiver' => $suggestedCaregiver ?? null,
                'caregiverClients' => $caregiverClients ?? collect(),
            ])

            <div class="flex gap-3 border-t border-gray-100 pt-6 border-gray-100">
                <a href="{{ route('schedule.index') }}" class="rounded-xl border border-gray-200 px-5 py-3 text-sm font-bold text-gray-600">Cancel</a>
                <button type="submit" class="rounded-full bg-[#E569B6] px-6 py-3 text-sm font-black uppercase tracking-widest text-white hover:bg-[#A63A7F]">Create Event</button>
            </div>
        </form>
    </div>

    @include('partials.google-maps-autocomplete')
@endsection
